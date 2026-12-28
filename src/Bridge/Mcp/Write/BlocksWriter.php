<?php

/*
 * This file is part of the Austral ContentBlock Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\ContentBlockBundle\Bridge\Mcp\Write;

use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorBlock;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorCandidate;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorState;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorSubmission;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockBlockType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockEditorType;
use Austral\ContentBlockBundle\Bridge\Mcp\Read\ValueReader;
use Austral\ContentBlockBundle\Placement\PlacementDecision;
use Austral\ContentBlockBundle\Placement\PlacementRules;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Translation\McpTranslator;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Blocks Writer.
 *
 * The operations of <module>_blocks_update turned into one submission of the editor of the blocks of an area, as the
 * editor of the admin submits it: the data of every block of the area (the data of its form as it is: a block missing
 * from the submission would be removed), changed by the operations, in their order:
 * - add: a block of a component or a library (its candidate in the editor), from the prototype of the editor, at a
 *   place (parent, slot, index), with its settings, values and, in the format read, its blocks ("blocks", "slots");
 * - update: the state (enabled), variant, styles, anchor, CSS class and values of a block;
 * - move: a block and its blocks to another place;
 * - duplicate: a copy of a block and of its blocks, their values and their files to import (the files of the blocks
 *   loaded are copied by EditorSaver);
 * - remove: a block and its blocks, and their files to import.
 * A block is given by its id, or by "@<n>": the block added or duplicated by the operation n of the call. The container
 * added by the area (fixed) is never removed, moved nor duplicated. A block placed (added, moved, duplicated) is
 * checked by the PlacementRules at once; the area has MAX_BLOCKS blocks at most. The rules of the editor (placement,
 * required values, settings) are checked again by the submission (EditorValidator). The errors found here are given by
 * operation, block and field, and nothing is submitted.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class BlocksWriter
{
  public const string OP_ADD = 'add';
  public const string OP_UPDATE = 'update';
  public const string OP_MOVE = 'move';
  public const string OP_DUPLICATE = 'duplicate';
  public const string OP_REMOVE = 'remove';

  /**
   * The operations and their properties.
   */
  public const array OPERATIONS = [
    self::OP_ADD => ['op', 'id', 'component', 'library', 'parent', 'slot', 'index', 'enabled', 'fixed', 'variant', 'styles', 'anchor', 'cssClass', 'values', 'blocks', 'slots'],
    self::OP_UPDATE => ['op', 'id', 'component', 'library', 'enabled', 'fixed', 'variant', 'styles', 'anchor', 'cssClass', 'values'],
    self::OP_MOVE => ['op', 'id', 'parent', 'slot', 'index'],
    self::OP_DUPLICATE => ['op', 'id', 'parent', 'slot', 'index'],
    self::OP_REMOVE => ['op', 'id'],
  ];

  /**
   * Properties of a block added inside a block added ("blocks", "slots"): a block as read ("id" is ignored).
   */
  public const array CHILD_PROPERTIES = ['id', 'component', 'library', 'enabled', 'fixed', 'variant', 'styles', 'anchor', 'cssClass', 'values', 'blocks', 'slots'];

  /**
   * Prefix of the reference to the block of an operation of the call ("@0").
   */
  public const string OPERATION_REFERENCE = '@';

  /**
   * Blocks of an area at most once the operations are applied: a block cannot be added or duplicated beyond.
   */
  public const int MAX_BLOCKS = 300;

  /**
   * BlocksWriter constructor
   *
   * @param ValueWriter          $valueWriter
   * @param BlockSettingsWriter  $settingsWriter
   * @param ValueReader          $valueReader
   * @param PlacementRules       $placementRules
   * @param FormFactoryInterface $formFactory
   * @param McpTranslator        $translator
   */
  public function __construct(
    private readonly ValueWriter $valueWriter,
    private readonly BlockSettingsWriter $settingsWriter,
    private readonly ValueReader $valueReader,
    private readonly PlacementRules $placementRules,
    private readonly FormFactoryInterface $formFactory,
    private readonly McpTranslator $translator,
  ) {
  }

  /**
   * write
   * The operations applied to the blocks of the editor.
   *
   * @param FormInterface<mixed> $editor     form of the editor of an area (ContentBlockEditorType), its data an
   *                                         EditorState
   * @param list<mixed>          $operations operations sent, checked against the schema of the tool
   * @param Request              $request    request of the MCP call (the URLs of the files read)
   *
   * @return EditorChanges
   *
   * @throws \LogicException  when the form is not an editor of blocks
   * @throws McpToolException when an operation cannot be applied: its errors by operation, block and field
   */
  public function write(FormInterface $editor, array $operations, Request $request): EditorChanges
  {
    $state = $editor->getData();
    if (!$state instanceof EditorState)
    {
      throw new \LogicException(\sprintf('The form "%s" is not an editor of blocks with its state.', $editor->getName()));
    }
    $changes = new EditorChanges($this->translator);
    $submission = EditorSubmission::fromForm($editor);
    $places = [EditorChanges::place('', null) => ['', null]];
    foreach ($submission->entries as $entry)
    {
      $places[EditorChanges::place($entry['parent'], $entry['slot'])] = [$entry['parent'], $entry['slot']];
    }
    foreach ($places as [$parent, $slot])
    {
      foreach ($submission->children($parent, $slot) as $key)
      {
        $entry = $submission->entries[$key];
        $changes->load($key, $entry['block'], $entry['form'], (array) FormData::submitted($entry['form']), $this->valueReader->blockValues($entry['form'], $entry['block'], $request) ?? [], $parent, $slot, $entry['enabled']);
      }
    }
    foreach ($operations as $index => $operation)
    {
      $operation = \is_array($operation) ? $operation : [];
      $op = \is_string($operation['op'] ?? null) ? $operation['op'] : '';
      $changes->track($index, $op, null);
      try
      {
        $this->operation($index, $op, $operation, $state, $changes, $request);
      }
      catch (McpToolException $exception)
      {
        // The next operations may need this one: nothing more is applied
        $changes->addError(null, $exception);
        break;
      }
    }
    if ([] !== $changes->errors())
    {
      throw self::failed($changes);
    }

    return $changes;
  }

  /**
   * attach
   * The forms of the new blocks added to the editor before its submission: the editor submits them as they are, with
   * their values (the files are imported into them before the submission).
   *
   * @param FormInterface<mixed> $editor
   * @param EditorChanges        $changes
   *
   * @return void
   */
  public function attach(FormInterface $editor, EditorChanges $changes): void
  {
    $blocks = $editor->get(ContentBlockEditorType::BLOCKS);
    foreach ($changes->places() as $keys)
    {
      foreach ($keys as $key)
      {
        if (!$blocks->has($key))
        {
          $blocks->add($changes->form($key));
        }
      }
    }
  }

  /**
   * submitted
   * The data submitted to the editor: every block of the area, with its place.
   *
   * @param EditorChanges $changes
   *
   * @return array<string, mixed>
   */
  public function submitted(EditorChanges $changes): array
  {
    $blocks = [];
    foreach ($changes->places() as $place => $keys)
    {
      [$parent, $slot] = explode("\0", $place, 2);
      foreach ($keys as $position => $key)
      {
        $blocks[$key] = [
          ContentBlockBlockType::PARENT => $parent,
          ContentBlockBlockType::SLOT => $slot,
          ContentBlockBlockType::POSITION => (string) $position,
          ContentBlockBlockType::ENABLED => $changes->isEnabled($key) ? '1' : '0',
          ContentBlockBlockType::SOURCE => $changes->source($key),
        ] + $changes->data($key);
      }
    }

    return [ContentBlockEditorType::BLOCKS => $blocks];
  }

  /**
   * imported
   * The inputs of a value written by the import of its file (its name, its alternative text): the data submitted to its
   * form keeps them.
   *
   * @param EditorChanges         $changes
   * @param PendingImport         $import
   * @param array<string, string> $inputs
   *
   * @return void
   */
  public function imported(EditorChanges $changes, PendingImport $import, array $inputs): void
  {
    $data = $changes->data($import->block);
    $value = &$data;
    foreach ($import->path as $name)
    {
      if (!\is_array($value[$name] ?? null))
      {
        $value[$name] = [];
      }
      $value = &$value[$name];
    }
    foreach ($inputs as $name => $input)
    {
      $value[$name] = $input;
    }
    unset($value);
    $changes->setData($import->block, $data);
  }

  /**
   * failed
   * The error of a call whose operations cannot be saved: nothing is saved.
   *
   * @param EditorChanges $changes
   *
   * @return McpToolException
   */
  public static function failed(EditorChanges $changes): McpToolException
  {
    return new McpToolException('content_block.mcp.errors.operations', ['%count%' => (string) \count($changes->errors())], ['errors' => $changes->errors()]);
  }

  /**
   * operation
   *
   * @param int                  $index
   * @param string               $op
   * @param array<string, mixed> $operation
   * @param EditorState          $state
   * @param EditorChanges        $changes
   * @param Request              $request
   *
   * @return void
   *
   * @throws McpToolException when the operation does not exist, or has a property that is not one of it
   */
  private function operation(int $index, string $op, array $operation, EditorState $state, EditorChanges $changes, Request $request): void
  {
    $properties = self::OPERATIONS[$op] ?? throw new McpToolException('content_block.mcp.errors.unknown_operation', ['%op%' => $op, '%operations%' => implode(', ', array_keys(self::OPERATIONS))]);
    $this->properties($operation, $properties, $op);
    switch ($op)
    {
      case self::OP_ADD:
        [$parent, $slot] = $this->place($operation, $changes);
        $key = $this->add($operation, $parent, $slot, $operation['index'] ?? null, $state, $changes, $request, '');
        $changes->track($index, $op, $key);
        break;
      case self::OP_UPDATE:
        $key = $this->key($operation['id'] ?? null, $changes);
        $changes->track($index, $op, $key);
        $this->update($operation, $key, $state, $changes, $request);
        break;
      case self::OP_MOVE:
        $key = $this->key($operation['id'] ?? null, $changes);
        $changes->track($index, $op, $key);
        $this->move($operation, $key, $state, $changes);
        break;
      case self::OP_DUPLICATE:
        $key = $this->key($operation['id'] ?? null, $changes);
        $changes->track($index, $op, $key);
        $changes->track($index, $op, $this->duplicate($operation, $key, $state, $changes));
        break;
      default:
        $key = $this->key($operation['id'] ?? null, $changes);
        $changes->track($index, $op, $key);
        $this->notFixed($key, $changes);
        $changes->remove($key);
    }
  }

  /**
   * add
   * A new block, its settings, its values and its blocks.
   *
   * @param array<string, mixed> $block   the block sent
   * @param string               $parent
   * @param string|null          $slot
   * @param mixed                $index
   * @param EditorState          $state
   * @param EditorChanges        $changes
   * @param Request              $request
   * @param string               $prefix  the block in the operation, as named in the errors ("blocks[0].")
   *
   * @return string key of the block
   *
   * @throws McpToolException when the area is full, the component or the library is not a candidate of the editor, both
   *                          or none are given, "fixed" is true, the block is not allowed at the place, or its blocks
   *                          are not in a container or in the slots of a layout block
   */
  private function add(array $block, string $parent, ?string $slot, mixed $index, EditorState $state, EditorChanges $changes, Request $request, string $prefix): string
  {
    $this->room($changes);
    $component = $block['component'] ?? null;
    $library = $block['library'] ?? null;
    if (null !== $component && null !== $library)
    {
      throw new McpToolException('content_block.mcp.errors.model_both');
    }
    $keyname = $library ?? $component;
    if (!\is_string($keyname))
    {
      throw new McpToolException('content_block.mcp.errors.model_missing');
    }
    $candidate = $this->candidate($state, $keyname, null !== $library) ?? throw new McpToolException(null !== $library ? 'content_block.mcp.errors.unknown_library' : 'content_block.mcp.errors.unknown_component', ['%keyname%' => $keyname]);
    if (true === ($block['fixed'] ?? false))
    {
      throw new McpToolException('content_block.mcp.errors.fixed_read_only');
    }
    $key = EditorChanges::newKey();
    $editorBlock = EditorBlock::fromCandidate($key, $candidate);
    $this->placement($editorBlock, $parent, $slot, $state, $changes);
    $form = $this->prototype($key, $editorBlock, $state);
    $changes->insert($key, $editorBlock, $form, (array) FormData::submitted($form), $this->valueReader->blockValues($form, $editorBlock, $request) ?? [], $parent, $slot, $index);
    $changes->focus($key, $prefix);
    $this->settings($block, $key, $state, $changes);
    $children = [];
    if (\array_key_exists('blocks', $block))
    {
      if (!$editorBlock->isContainer() || !\is_array($block['blocks']) || !array_is_list($block['blocks']))
      {
        throw new McpToolException('content_block.mcp.errors.children_blocks');
      }
      foreach ($block['blocks'] as $childIndex => $child)
      {
        $children[] = [$child, null, "{$prefix}blocks[{$childIndex}]."];
      }
    }
    if (\array_key_exists('slots', $block))
    {
      $slots = array_map('strval', array_keys($editorBlock->editorComponent?->getSlots() ?? []));
      if (!$editorBlock->isLayout() || !\is_array($block['slots']))
      {
        throw new McpToolException('content_block.mcp.errors.children_slots', ['%slots%' => implode(', ', $slots)]);
      }
      foreach ($block['slots'] as $childSlot => $slotBlocks)
      {
        $childSlot = (string) $childSlot;
        if (!\in_array($childSlot, $slots, true) || !\is_array($slotBlocks) || !array_is_list($slotBlocks))
        {
          throw new McpToolException('content_block.mcp.errors.children_slots', ['%slots%' => implode(', ', $slots)]);
        }
        foreach ($slotBlocks as $childIndex => $child)
        {
          $children[] = [$child, $childSlot, "{$prefix}slots.{$childSlot}[{$childIndex}]."];
        }
      }
    }
    foreach ($children as [$child, $childSlot, $childPrefix])
    {
      $changes->focus(null, $childPrefix);
      $child = \is_array($child) ? $child : [];
      $this->properties($child, self::CHILD_PROPERTIES, self::OP_ADD);
      $this->add($child, $key, $childSlot, null, $state, $changes, $request, $childPrefix);
    }
    $changes->focus($key, $prefix);

    return $key;
  }

  /**
   * update
   *
   * @param array<string, mixed> $operation
   * @param string               $key
   * @param EditorState          $state
   * @param EditorChanges        $changes
   * @param Request              $request
   *
   * @return void
   *
   * @throws McpToolException when the component, the library or "fixed" of the block would change
   */
  private function update(array $operation, string $key, EditorState $state, EditorChanges $changes, Request $request): void
  {
    $block = $changes->block($key);
    if (\array_key_exists('fixed', $operation) && $operation['fixed'] !== $block->fixed)
    {
      throw new McpToolException('content_block.mcp.errors.fixed_read_only');
    }
    foreach (['component' => null === $block->library ? $block->editorComponent?->getKeyname() : null, 'library' => $block->library?->getKeyname()] as $property => $keyname)
    {
      if (\array_key_exists($property, $operation) && $operation[$property] !== $keyname)
      {
        throw new McpToolException('content_block.mcp.errors.model_read_only', ['%property%' => $property]);
      }
    }
    $this->settings($operation, $key, $state, $changes);
  }

  /**
   * move
   *
   * @param array<string, mixed> $operation
   * @param string               $key
   * @param EditorState          $state
   * @param EditorChanges        $changes
   *
   * @return void
   *
   * @throws McpToolException when the block is fixed, or not allowed at the place
   */
  private function move(array $operation, string $key, EditorState $state, EditorChanges $changes): void
  {
    $this->notFixed($key, $changes);
    [$parent, $slot] = $this->place($operation, $changes);
    if (!$changes->isInside($parent, $key))
    {
      $this->placement($changes->block($key), $parent, $slot, $state, $changes, $key);
    }
    $changes->move($key, $parent, $slot, $operation['index'] ?? null);
  }

  /**
   * duplicate
   * A copy of the block and of its blocks: after it, or at the place given.
   *
   * @param array<string, mixed> $operation
   * @param string               $source
   * @param EditorState          $state
   * @param EditorChanges        $changes
   *
   * @return string key of the copy
   *
   * @throws McpToolException when the block is fixed, or the place is in the block
   */
  private function duplicate(array $operation, string $source, EditorState $state, EditorChanges $changes): string
  {
    $this->notFixed($source, $changes);
    if (\array_key_exists('parent', $operation) || \array_key_exists('slot', $operation))
    {
      [$parent, $slot] = $this->place($operation, $changes);
      if ($changes->isInside($parent, $source))
      {
        throw new McpToolException('content_block.mcp.errors.inside');
      }
      $position = $operation['index'] ?? null;
    }
    else
    {
      $parent = $changes->parent($source);
      $slot = $changes->slot($source);
      $position = $operation['index'] ?? (int) array_search($source, $changes->children($parent, $slot), true) + 1;
    }

    return $this->copy($source, $parent, $slot, $position, $state, $changes);
  }

  /**
   * copy
   * A copy of a block, its values, its files to import and its blocks.
   *
   * @param string        $source
   * @param string        $parent
   * @param string|null   $slot
   * @param mixed         $position index in the place, its end by default
   * @param EditorState   $state
   * @param EditorChanges $changes
   *
   * @return string key of the copy
   *
   * @throws McpToolException when the area is full, or the component or the library of the block is no longer a
   *                          candidate of the editor
   */
  private function copy(string $source, string $parent, ?string $slot, mixed $position, EditorState $state, EditorChanges $changes): string
  {
    $this->room($changes);
    $sourceBlock = $changes->block($source);
    $candidate = $state->candidate((string) $sourceBlock->candidateKey()) ?? throw new McpToolException('content_block.mcp.errors.unknown_component', ['%keyname%' => $sourceBlock->name()]);
    $key = EditorChanges::newKey();
    $block = EditorBlock::fromCandidate($key, $candidate);
    $this->placement($block, $parent, $slot, $state, $changes);
    $form = $this->prototype($key, $block, $state);
    $data = $changes->data($source);
    $names = [];
    if (null === $block->library && null !== $block->editorComponent && $form->has(ContentBlockBlockType::VALUES) && \is_array($data[ContentBlockBlockType::VALUES] ?? null))
    {
      // The rows of the copy are new rows, added to its form
      $data[ContentBlockBlockType::VALUES] = $this->valueWriter->copy($form->get(ContentBlockBlockType::VALUES), array_values($block->editorComponent->getRootFields()), $data[ContentBlockBlockType::VALUES], ContentBlockBlockType::VALUES, $changes, $names);
    }
    // The files of the values of a block loaded are copied by EditorSaver
    $changes->insert($key, $block, $form, $data, $changes->values($source), $parent, $slot, $position, $changes->isEnabled($source), $source);
    $changes->focus($key);
    foreach ($changes->imports($source) as $import)
    {
      $changes->addImport(new PendingImport($key, $this->copiedPath($import->path, $names), $import->fieldname, $import->url, $import->alt, $import->field));
    }
    foreach ($changes->slots($source) as $childSlot => $children)
    {
      foreach ($children as $child)
      {
        $this->copy($child, $key, '' !== $childSlot ? $childSlot : null, null, $state, $changes);
      }
    }

    return $key;
  }

  /**
   * copiedPath
   * The path of a value of a copy: the rows of the source replaced by the rows of the copy.
   *
   * @param list<string>          $path  path of the value in the source
   * @param array<string, string> $names paths of the rows of the source => paths of the rows of the copy
   *
   * @return list<string>
   */
  private function copiedPath(array $path, array $names): array
  {
    for ($length = \count($path); $length > 0; --$length)
    {
      $prefix = implode('/', \array_slice($path, 0, $length));
      if (isset($names[$prefix]))
      {
        return [...explode('/', $names[$prefix]), ...\array_slice($path, $length)];
      }
    }

    return $path;
  }

  /**
   * settings
   * The state, variant, styles, anchor, CSS class and values of a block; an error of one of them does not stop the
   * others.
   *
   * @param array<string, mixed> $operation
   * @param string               $key
   * @param EditorState          $state
   * @param EditorChanges        $changes
   *
   * @return void
   */
  private function settings(array $operation, string $key, EditorState $state, EditorChanges $changes): void
  {
    $block = $changes->block($key);
    $form = $changes->form($key);
    $data = $changes->data($key);
    if (\is_bool($operation['enabled'] ?? null))
    {
      $changes->setEnabled($key, $operation['enabled']);
    }
    foreach ([ContentBlockBlockType::ANCHOR, ContentBlockBlockType::CSS_CLASS] as $name)
    {
      if (\array_key_exists($name, $operation))
      {
        $data[$name] = \is_scalar($operation[$name]) ? (string) $operation[$name] : '';
      }
    }
    try
    {
      if (\array_key_exists(ContentBlockBlockType::VARIANT, $operation))
      {
        $this->settingsWriter->variant($block, $form, $data, $operation[ContentBlockBlockType::VARIANT]);
      }
    }
    catch (McpToolException $exception)
    {
      $changes->addError(ContentBlockBlockType::VARIANT, $exception);
    }
    if (\array_key_exists(ContentBlockBlockType::STYLES, $operation))
    {
      $this->settingsWriter->styles($block, $form, $data, $operation[ContentBlockBlockType::STYLES], $state, $changes);
    }
    if (\array_key_exists(ContentBlockBlockType::VALUES, $operation))
    {
      $this->values($operation[ContentBlockBlockType::VALUES], $key, $block, $form, $data, $changes);
    }
    $changes->setData($key, $data);
  }

  /**
   * values
   *
   * @param mixed                $values  values sent
   * @param string               $key
   * @param EditorBlock          $block
   * @param FormInterface<mixed> $form    form of the block
   * @param array<string, mixed> $data    data of the block, changed
   * @param EditorChanges        $changes
   *
   * @return void
   */
  private function values(mixed $values, string $key, EditorBlock $block, FormInterface $form, array &$data, EditorChanges $changes): void
  {
    if (null !== $block->library || null === $block->editorComponent || !$form->has(ContentBlockBlockType::VALUES))
    {
      $changes->addError(ContentBlockBlockType::VALUES, new McpToolException('content_block.mcp.errors.no_values'));

      return;
    }
    if (!\is_array($values) || ([] !== $values && array_is_list($values)))
    {
      $changes->addError(ContentBlockBlockType::VALUES, new McpToolException('content_block.mcp.errors.values_object'));

      return;
    }
    $valuesData = \is_array($data[ContentBlockBlockType::VALUES] ?? null) ? $data[ContentBlockBlockType::VALUES] : [];
    $current = $changes->values($key);
    $this->valueWriter->write($form->get(ContentBlockBlockType::VALUES), array_values($block->editorComponent->getRootFields()), $valuesData, $values, $current, new ValueContext($key, $block->isNew(), $changes), [ContentBlockBlockType::VALUES], '');
    $data[ContentBlockBlockType::VALUES] = $valuesData;
    $changes->setValues($key, $current);
  }

  /**
   * properties
   * The properties of an operation, or of a block added inside a block added, are the ones it has.
   *
   * @param array<array-key, mixed> $operation
   * @param list<string>            $properties
   * @param string                  $op
   *
   * @return void
   *
   * @throws McpToolException when a property is not one of the operation
   */
  private function properties(array $operation, array $properties, string $op): void
  {
    foreach (array_keys($operation) as $property)
    {
      if (!\in_array((string) $property, $properties, true))
      {
        throw new McpToolException('content_block.mcp.errors.property', ['%property%' => (string) $property, '%op%' => $op, '%properties%' => implode(', ', array_diff($properties, ['op']))]);
      }
    }
  }

  /**
   * placement
   * The block is allowed at the place by the PlacementRules (as EditorValidator checks it): the place from the first
   * level of the area through its ancestors, the containers of the first level of a limited area.
   *
   * @param EditorBlock   $block
   * @param string        $parent
   * @param string|null   $slot
   * @param EditorState   $state
   * @param EditorChanges $changes
   * @param string|null   $moved   key of the block when it is moved
   *
   * @return void
   *
   * @throws McpToolException when the block is not allowed at the place
   */
  private function placement(EditorBlock $block, string $parent, ?string $slot, EditorState $state, EditorChanges $changes, ?string $moved = null): void
  {
    $model = $block->library ?? $block->editorComponent;
    $context = $state->context;
    $ancestors = $changes->ancestors($parent);
    $reason = null === $model ? PlacementDecision::REASON_PARENT : null;
    foreach ($ancestors as $index => $ancestor)
    {
      $ancestorBlock = $changes->block($ancestor);
      if (null !== $ancestorBlock->library || null === $ancestorBlock->editorComponent)
      {
        $reason = PlacementDecision::REASON_PARENT;
        break;
      }
      $context = $context->withParent($ancestorBlock->editorComponent, isset($ancestors[$index + 1]) ? $changes->slot($ancestors[$index + 1]) : $slot);
    }
    if (null === $reason)
    {
      $decision = $this->placementRules->canPlace($model, $context);
      $reason = $decision->allowed ? null : (string) $decision->reason;
    }
    $siblings = array_diff($changes->children('', null), null !== $moved ? [$moved] : []);
    if (null === $reason && [] === $ancestors && null !== $state->maxContainers && \count($siblings) >= $state->maxContainers)
    {
      $reason = PlacementDecision::REASON_MAX_CONTAINERS;
    }
    if (null !== $reason)
    {
      throw new McpToolException('content_block.editor.errors.placement', ['%name%' => $block->name(), '%reason%' => $this->translator->trans("content_block.placement.{$reason}")]);
    }
  }

  /**
   * room
   *
   * @param EditorChanges $changes
   *
   * @return void
   *
   * @throws McpToolException when the area has MAX_BLOCKS blocks
   */
  private function room(EditorChanges $changes): void
  {
    if ($changes->count() >= self::MAX_BLOCKS)
    {
      throw new McpToolException('content_block.mcp.errors.blocks_max', ['%max%' => (string) self::MAX_BLOCKS]);
    }
  }

  /**
   * candidate
   * The candidate of the editor of a component or a library, by keyname.
   *
   * @param EditorState $state
   * @param string      $keyname
   * @param bool        $library
   *
   * @return EditorCandidate|null
   */
  private function candidate(EditorState $state, string $keyname, bool $library): ?EditorCandidate
  {
    foreach ($state->candidates as $candidate)
    {
      $model = $library ? $candidate->getLibrary() : $candidate->getEditorComponent();
      if (null !== $model && $keyname === $model->getKeyname())
      {
        return $candidate;
      }
    }

    return null;
  }

  /**
   * prototype
   * The form of a new block, as the prototype of the editor, a child of the editor once attached.
   *
   * @param string      $key
   * @param EditorBlock $block
   * @param EditorState $state
   *
   * @return FormInterface<mixed>
   */
  private function prototype(string $key, EditorBlock $block, EditorState $state): FormInterface
  {
    // Added to the editor before its submission (attach()): initialized there
    return $this->formFactory->createNamed($key, ContentBlockBlockType::class, null, ['block' => $block, 'state' => $state, 'auto_initialize' => false]);
  }

  /**
   * key
   * The key of a block of the area: its id, or "@<n>" for the block added or duplicated by the operation n.
   *
   * @param mixed         $id
   * @param EditorChanges $changes
   *
   * @return string
   *
   * @throws McpToolException when the block is not in the area
   */
  private function key(mixed $id, EditorChanges $changes): string
  {
    $id = \is_scalar($id) ? (string) $id : '';
    if (str_starts_with($id, self::OPERATION_REFERENCE))
    {
      $number = substr($id, \strlen(self::OPERATION_REFERENCE));
      $key = 1 === preg_match('/^(0|[1-9]\d{0,8})\z/', $number) ? $changes->operationBlock((int) $number) : null;

      return $key ?? throw new McpToolException('content_block.mcp.errors.operation_reference', ['%reference%' => $id]);
    }
    if (!$changes->has($id))
    {
      throw new McpToolException('content_block.mcp.errors.unknown_block', ['%block%' => $id]);
    }

    return $id;
  }

  /**
   * place
   * The parent ('' for the first level) and the slot of an operation: a container (no slot), or a layout block and one
   * of its slots.
   *
   * @param array<string, mixed> $operation
   * @param EditorChanges        $changes
   *
   * @return array{0: string, 1: string|null}
   *
   * @throws McpToolException when the parent cannot receive blocks, or the slot is not one of its slots
   */
  private function place(array $operation, EditorChanges $changes): array
  {
    $slot = $operation['slot'] ?? null;
    $slot = \is_scalar($slot) && '' !== (string) $slot ? (string) $slot : null;
    if (null === ($operation['parent'] ?? null))
    {
      return null === $slot ? ['', null] : throw new McpToolException('content_block.mcp.errors.slot_container');
    }
    $parent = $this->key($operation['parent'], $changes);
    $block = $changes->block($parent);
    if ($block->isLayout())
    {
      $slots = array_map('strval', array_keys($block->editorComponent?->getSlots() ?? []));
      if (null === $slot || !\in_array($slot, $slots, true))
      {
        throw new McpToolException('content_block.mcp.errors.slot', ['%slot%' => (string) $slot, '%slots%' => implode(', ', $slots)]);
      }

      return [$parent, $slot];
    }
    if (!$block->isContainer())
    {
      throw new McpToolException('content_block.mcp.errors.parent', ['%block%' => $block->name()]);
    }

    return null === $slot ? [$parent, null] : throw new McpToolException('content_block.mcp.errors.slot_container');
  }

  /**
   * notFixed
   *
   * @param string        $key
   * @param EditorChanges $changes
   *
   * @return void
   *
   * @throws McpToolException when the block is the container added by the area
   */
  private function notFixed(string $key, EditorChanges $changes): void
  {
    if ($changes->block($key)->fixed)
    {
      throw new McpToolException('content_block.mcp.errors.fixed', ['%block%' => $changes->block($key)->name()]);
    }
  }
}
