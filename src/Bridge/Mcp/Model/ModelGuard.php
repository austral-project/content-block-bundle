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

namespace Austral\ContentBlockBundle\Bridge\Mcp\Model;

use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\ContentBlockBundle\Field\Type\ListType;

/**
 * Austral Model Guard.
 *
 * The changes of a model asked by content_block_model_update, compared with the model read before them:
 * - refused when blocks use the model, with the number of values or blocks concerned: a field removed that has values
 *   (a field removed with its parent included), a field that has values (or whose fields have some) moved to another
 *   parent, a variant removed that blocks use, a value of a style axis removed (or its axis) that blocks use, a slot
 *   that has blocks lost (the group removed, with its parent included, its keyname changed, no longer a slot, or put
 *   in a list): the blocks of a slot are placed by its keyname; "container" changed, either way: a container is at
 *   the first level of an area, and only there (TreeBuilder::isAtItsPlace()), the blocks of the model would no longer
 *   be shown, with the blocks placed in them; a container without slots that has blocks placed in its blocks given a
 *   slot (a layout block now: the blocks of a layout block are in its slots, TreeBuilder::children());
 * - warnings: a keyname of a field changed (the templates that use it are to be checked).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class ModelGuard
{
  /**
   * ModelGuard constructor
   *
   * @param ModelUsage $usage
   */
  public function __construct(private readonly ModelUsage $usage)
  {
  }

  /**
   * check
   *
   * @param EditorComponentInterface $component the model saved
   * @param array<string, mixed>     $before    the model read before the operations, with its usage (ModelReader)
   * @param array<string, mixed>     $after     the model asked (ModelEditor)
   * @param ModelChanges             $changes
   *
   * @return void
   */
  public function check(EditorComponentInterface $component, array $before, array $after, ModelChanges $changes): void
  {
    $beforeFields = ModelEditor::fieldIds(\is_array($before['fields'] ?? null) ? $before['fields'] : []);
    $afterFields = ModelEditor::fieldIds(\is_array($after['fields'] ?? null) ? $after['fields'] : []);
    $this->warnings($beforeFields, $afterFields, $changes);
    if (0 === (int) ($before['usage']['blocks'] ?? 0))
    {
      return;
    }
    $values = $this->values(\is_array($before['fields'] ?? null) ? $before['fields'] : []);
    foreach ($beforeFields as $id => $field)
    {
      if (!isset($afterFields[$id]))
      {
        if ($values[$id]['own'] > 0)
        {
          $changes->addError($field['path'], null, 'content_block.mcp.model_errors.field_removed', ['%field%' => $field['path'], '%values%' => (string) $values[$id]['own']]);
        }
      }
      elseif ($afterFields[$id]['parent'] !== $field['parent'] && $values[$id]['all'] > 0)
      {
        $changes->addError($field['path'], 'parent', 'content_block.mcp.model_errors.field_moved', ['%field%' => $field['path'], '%values%' => (string) $values[$id]['all']]);
      }
    }
    $this->variants($component, $before, $after, $changes);
    $this->styles($component, $before, $after, $changes);
    $this->children($component, $before, $after, $afterFields, $changes);
  }

  /**
   * children
   * A slot that has blocks lost (an error by slot), "container" changed (an error, with the blocks of the model and
   * the blocks placed in them), a container that has blocks placed in its blocks given a slot (an error on its first
   * slot). The blocks placed in the blocks of the model are counted only in these cases.
   *
   * @param EditorComponentInterface                                                 $component
   * @param array<string, mixed>                                                     $before
   * @param array<string, mixed>                                                     $after
   * @param array<string, array{path: string, parent: string|null, keyname: string}> $afterFields
   * @param ModelChanges                                                             $changes
   *
   * @return void
   */
  private function children(EditorComponentInterface $component, array $before, array $after, array $afterFields, ModelChanges $changes): void
  {
    $beforeSlots = [];
    $this->slots(\is_array($before['fields'] ?? null) ? $before['fields'] : [], $beforeSlots);
    $afterSlots = [];
    $this->slots(\is_array($after['fields'] ?? null) ? $after['fields'] : [], $afterSlots);
    $lost = array_diff_key($beforeSlots, $afterSlots);
    // A block is shown when it is a container at the first level of an area, or not a container below (TreeBuilder)
    $container = (true === ($before['container'] ?? false)) !== (true === ($after['container'] ?? false));
    // A container without slots that becomes a layout block: the blocks placed in its blocks are no longer shown
    $layout = !$container && true === ($before['container'] ?? false) && [] === $beforeSlots && [] !== $afterSlots;
    if ([] === $lost && !$container && !$layout)
    {
      return;
    }
    $children = $this->usage->children($component);
    foreach ($lost as $keyname => $slot)
    {
      $blocks = $children['slots'][$keyname] ?? 0;
      if ($blocks > 0)
      {
        $changes->addError($slot['path'], $this->slotProperty($keyname, $slot['id'], $afterFields, $after), 'content_block.mcp.model_errors.slot_blocks', ['%slot%' => $keyname, '%blocks%' => (string) $blocks]);
      }
    }
    if ($container)
    {
      $changes->addError(null, 'container', 'content_block.mcp.model_errors.container', ['%blocks%' => (string) (int) ($before['usage']['blocks'] ?? 0), '%children%' => (string) ($children['container'] + array_sum($children['slots']))]);
    }
    if ($layout && $children['container'] > 0)
    {
      $slot = array_key_first($afterSlots);
      $changes->addError($afterSlots[$slot]['path'], null, 'content_block.mcp.model_errors.container_layout', ['%slot%' => $slot, '%blocks%' => (string) $children['container']]);
    }
  }

  /**
   * slots
   * The slot groups of the fields, by keyname, as the model reads them (EditorComponent::getSlots()): not in a list,
   * the first group of a keyname.
   *
   * @param array<array-key, mixed>                             $fields
   * @param array<string, array{id: string|null, path: string}> $slots
   * @param string                                              $prefix the path of the parent, with the separator
   * @param bool                                                $inList
   *
   * @return void
   */
  private function slots(array $fields, array &$slots, string $prefix = '', bool $inList = false): void
  {
    foreach ($fields as $field)
    {
      if (!\is_array($field) || !\is_string($field['keyname'] ?? null) || '' === $field['keyname'])
      {
        continue;
      }
      $keyname = $field['keyname'];
      $type = $field['type'] ?? null;
      if (!$inList && GroupType::getName() === $type && true === ($field['options'][GroupType::OPTION_SLOT] ?? false) && !isset($slots[$keyname]))
      {
        $slots[$keyname] = ['id' => \is_string($field['id'] ?? null) ? $field['id'] : null, 'path' => $prefix.$keyname];
      }
      $this->slots(\is_array($field['fields'] ?? null) ? $field['fields'] : [], $slots, $prefix.$keyname.ModelEditor::PATH_SEPARATOR, $inList || ListType::getName() === $type);
    }
  }

  /**
   * slotProperty
   * Why a slot is lost: its group removed (null), its keyname changed, no longer a slot ("options.slot"), or put in a
   * list ("parent").
   *
   * @param string                                                                   $keyname     the keyname of the slot
   * @param string|null                                                              $id          the id of its group
   * @param array<string, array{path: string, parent: string|null, keyname: string}> $afterFields
   * @param array<string, mixed>                                                     $after
   *
   * @return string|null
   */
  private function slotProperty(string $keyname, ?string $id, array $afterFields, array $after): ?string
  {
    if (null === $id || !isset($afterFields[$id]))
    {
      return null;
    }
    if ($afterFields[$id]['keyname'] !== $keyname)
    {
      return 'keyname';
    }

    return $this->isSlot(\is_array($after['fields'] ?? null) ? $after['fields'] : [], $id) ? 'parent' : 'options.slot';
  }

  /**
   * isSlot
   * The field of an id is a slot group, wherever it is.
   *
   * @param array<array-key, mixed> $fields
   * @param string                  $id
   *
   * @return bool
   */
  private function isSlot(array $fields, string $id): bool
  {
    foreach ($fields as $field)
    {
      if (!\is_array($field))
      {
        continue;
      }
      if ($id === ($field['id'] ?? null))
      {
        return GroupType::getName() === ($field['type'] ?? null) && true === ($field['options'][GroupType::OPTION_SLOT] ?? false);
      }
      if ($this->isSlot(\is_array($field['fields'] ?? null) ? $field['fields'] : [], $id))
      {
        return true;
      }
    }

    return false;
  }

  /**
   * warnings
   * The keynames of the fields changed (the keyname of the model: ModelSaver, once it is saved).
   *
   * @param array<string, array{path: string, parent: string|null, keyname: string}> $beforeFields
   * @param array<string, array{path: string, parent: string|null, keyname: string}> $afterFields
   * @param ModelChanges                                                             $changes
   *
   * @return void
   */
  private function warnings(array $beforeFields, array $afterFields, ModelChanges $changes): void
  {
    foreach ($beforeFields as $id => $field)
    {
      if (isset($afterFields[$id]) && $afterFields[$id]['keyname'] !== $field['keyname'])
      {
        $changes->addWarning('content_block.mcp.model_warnings.field_keyname', ['%before%' => $field['path'], '%after%' => $afterFields[$id]['path']]);
      }
    }
  }

  /**
   * values
   * The values of each field read: its own, and with the ones of its fields.
   *
   * @param array<array-key, mixed> $fields
   *
   * @return array<string, array{own: int, all: int}>
   */
  private function values(array $fields): array
  {
    $values = [];
    foreach ($fields as $field)
    {
      if (!\is_array($field) || !\is_string($field['id'] ?? null))
      {
        continue;
      }
      $children = $this->values(\is_array($field['fields'] ?? null) ? $field['fields'] : []);
      $own = \is_int($field['values'] ?? null) ? $field['values'] : 0;
      $all = $own;
      foreach (\is_array($field['fields'] ?? null) ? $field['fields'] : [] as $child)
      {
        $all += \is_array($child) && \is_string($child['id'] ?? null) ? ($children[$child['id']]['all'] ?? 0) : 0;
      }
      $values[$field['id']] = ['own' => $own, 'all' => $all];
      $values += $children;
    }

    return $values;
  }

  /**
   * variants
   * A variant removed that blocks use.
   *
   * @param EditorComponentInterface $component
   * @param array<string, mixed>     $before
   * @param array<string, mixed>     $after
   * @param ModelChanges             $changes
   *
   * @return void
   */
  private function variants(EditorComponentInterface $component, array $before, array $after, ModelChanges $changes): void
  {
    $keynames = static fn (mixed $variants): array => array_map(static fn (mixed $variant): string => \is_array($variant) && \is_string($variant['keyname'] ?? null) ? $variant['keyname'] : '', \is_array($variants) ? $variants : []);
    $removed = array_diff($keynames($before['variants'] ?? []), $keynames($after['variants'] ?? []));
    if ([] === $removed)
    {
      return;
    }
    $counts = $this->usage->variants($component);
    foreach ($removed as $variant)
    {
      if (($counts[$variant] ?? 0) > 0)
      {
        $changes->addError(null, 'variants', 'content_block.mcp.model_errors.variant_removed', ['%variant%' => $variant, '%blocks%' => (string) $counts[$variant]]);
      }
    }
  }

  /**
   * styles
   * A value of a style axis removed (or its axis) that blocks use.
   *
   * @param EditorComponentInterface $component
   * @param array<string, mixed>     $before
   * @param array<string, mixed>     $after
   * @param ModelChanges             $changes
   *
   * @return void
   */
  private function styles(EditorComponentInterface $component, array $before, array $after, ModelChanges $changes): void
  {
    $removed = [];
    foreach (\is_array($before['styles'] ?? null) ? $before['styles'] : [] as $axis => $definition)
    {
      $values = array_map('strval', \is_array($definition['values'] ?? null) ? $definition['values'] : []);
      $kept = array_map('strval', \is_array($after['styles'][$axis]['values'] ?? null) ? $after['styles'][$axis]['values'] : []);
      if ([] !== ($gone = array_values(array_diff($values, $kept))))
      {
        $removed[(string) $axis] = $gone;
      }
    }
    foreach ($this->usage->styles($component, $removed) as $axis => $counts)
    {
      foreach ($counts as $value => $blocks)
      {
        $changes->addError(null, "styles.{$axis}", 'content_block.mcp.model_errors.style_removed', ['%axis%' => $axis, '%value%' => (string) $value, '%blocks%' => (string) $blocks]);
      }
    }
  }
}
