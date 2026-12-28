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

namespace Austral\ContentBlockBundle\Bridge\Mcp\Action;

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorBlock;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorState;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockField;
use Austral\ContentBlockBundle\Bridge\Mcp\Editor\EditorFormLocator;
use Austral\ContentBlockBundle\Bridge\Mcp\McpBlocksActionProvider;
use Austral\ContentBlockBundle\Bridge\Mcp\Read\BlocksReader;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ComponentsCatalogTool;
use Austral\ContentBlockBundle\Bridge\Mcp\Write\BlocksWriter;
use Austral\ContentBlockBundle\Bridge\Mcp\Write\EditorChanges;
use Austral\ContentBlockBundle\Bridge\Mcp\Write\EditorErrors;
use Austral\ContentBlockBundle\Bridge\Mcp\Write\ValueWriter;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Field\Type\ImageType;
use Austral\Contracts\File\FileInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityFileBundle\Exception\RemoteFileImportException;
use Austral\EntityFileBundle\File\Import\RemoteFileImporter;
use Austral\FormBundle\Handler\FormHandler;
use Austral\FormBundle\Handler\FormResult;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Module\Action\McpModuleActionInterface;
use Austral\McpBundle\Module\Action\McpModuleAwareActionInterface;
use Austral\McpBundle\Module\EntityLanguage;
use Austral\McpBundle\Module\ModuleContext;
use Austral\McpBundle\Module\ModuleEntities;
use Austral\McpBundle\Translation\McpTranslator;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Blocks Update Action.
 *
 * The tool <module>_blocks_update: changes the blocks of an area of an entity by operations applied in their order
 * (add, update, move, duplicate, remove: BlocksWriter), in the format read by <module>_blocks_get. The operations are
 * one submission of the editor of the form of the module of the admin (FormPage::createForm(), method PATCH, without
 * CSRF token, as the tools of the modules), with the data of every block of the area: the same rules (EditorValidator),
 * the same save (EditorSaver, with the entity, FormPage::save()) and the same cache as the admin. All or nothing: an
 * error of one operation, of the import of a file or of the validation, and nothing is saved; the errors are given by
 * operation, block and field. The files given by URL are imported (RemoteFileImporter of entity-file-bundle) into the
 * values of the forms before the submission, so that a required image is there when the editor is validated; a file
 * imported for a value that is never saved is removed by entity-file-bundle (PendingFileRegistry). After a failure,
 * the EntityManager is cleared: a later flush of the request saves nothing of the call. The blocks are read
 * again after the save (BlocksReader), with the id of the block of each operation (EditorState::savedComponent()).
 *
 * Needs the right "edit" of the module and on the entity (the rights by object of the module), and the scope mcp:write
 * of an OAuth token. For a translated entity, the argument "language" chooses the translation changed, an existing one
 * (EntityLanguage). Given by McpBlocksActionProvider, for the areas of the form that the MCP module does not exclude, as
 * <module>_blocks_get ("extra_actions": {blocks_update: false} removes it).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class BlocksUpdateAction implements McpModuleAwareActionInterface
{
  /**
   * Argument: the operations, applied in their order.
   */
  public const string ARGUMENT_OPERATIONS = 'operations';

  /**
   * Operations of a call, at most.
   */
  public const int MAX_OPERATIONS = 50;

  /**
   * Bytes of the texts of the operations of a call, at most (256 KiB: the HTML of the wysiwyg values included),
   * checked before anything is read or cleaned.
   */
  public const int MAX_TEXT_BYTES = 262144;

  /**
   * BlocksUpdateAction constructor
   *
   * @param ModuleEntities             $entities
   * @param EntityLanguage             $language
   * @param EditorFormLocator          $editors
   * @param BlocksReader               $reader
   * @param BlocksWriter               $writer
   * @param EditorErrors               $errors
   * @param FormHandler                $formHandler
   * @param RemoteFileImporter<object> $importer
   * @param EntityManagerInterface     $entityManager
   * @param McpTranslator              $translator
   * @param LoggerInterface|null       $logger
   * @param list<ResetInterface>       $resettables   the services of the request that keep entities, reset after a
   *                                                  failure (the EntityManager is cleared)
   * @param list<string>               $areas         areas of the editors of the form of the module that it does not
   *                                                  exclude, once known (forModule())
   * @param string                     $label         name of the module (plural), once known
   * @param bool                       $translated    the entities of the module are translated
   * @param string                     $getTool       name of the tool <module>_blocks_get, once known
   */
  public function __construct(
    private readonly ModuleEntities $entities,
    private readonly EntityLanguage $language,
    private readonly EditorFormLocator $editors,
    private readonly BlocksReader $reader,
    private readonly BlocksWriter $writer,
    private readonly EditorErrors $errors,
    private readonly FormHandler $formHandler,
    private readonly RemoteFileImporter $importer,
    private readonly EntityManagerInterface $entityManager,
    private readonly McpTranslator $translator,
    private readonly ?LoggerInterface $logger = null,
    private readonly array $resettables = [],
    private readonly array $areas = [],
    private readonly string $label = '',
    private readonly bool $translated = false,
    private readonly string $getTool = '',
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function forModule(ModuleContext $context): ?McpModuleActionInterface
  {
    $definition = $context->getDefinition();
    $areas = array_values(array_filter(
      $this->editors->areas($this->entities->form($context)),
      // An area whose editor is excluded by the MCP module ("fields.exclude": [contentBlocks_<area>])
      static fn (string $area): bool => !$definition->isExcluded(ContentBlockField::NAME_PREFIX.$area),
    ));
    if ([] === $areas)
    {
      return null;
    }

    return new self(
      $this->entities,
      $this->language,
      $this->editors,
      $this->reader,
      $this->writer,
      $this->errors,
      $this->formHandler,
      $this->importer,
      $this->entityManager,
      $this->translator,
      $this->logger,
      $this->resettables,
      $areas,
      $context->getLabel(),
      $context->isTranslated(),
      $context->getToolName(McpBlocksActionProvider::ACTION_GET),
    );
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    $description = $this->translator->trans('content_block.mcp.blocks_update.description', $this->parameters());
    if ($this->translated)
    {
      $description .= ' '.$this->translator->trans('content_block.mcp.blocks_update.description_translated', $this->parameters());
    }

    return $description;
  }

  /**
   * {@inheritDoc}
   */
  public function getInputSchema(): array
  {
    $parameters = $this->parameters();
    $properties = [
      'id' => ['type' => 'string', 'description' => $this->translator->trans('content_block.mcp.blocks_update.id', $parameters)],
      BlocksGetAction::ARGUMENT_AREA => ['type' => 'string', 'enum' => $this->areas, 'description' => $this->translator->trans('content_block.mcp.blocks_update.area', $parameters)],
    ];
    if ($this->translated)
    {
      $properties[EntityLanguage::ARGUMENT] = $this->language->argumentSchema('content_block.mcp.blocks_update.language', $parameters);
    }
    $properties[self::ARGUMENT_OPERATIONS] = [
      'type' => 'array',
      'minItems' => 1,
      'maxItems' => self::MAX_OPERATIONS,
      'description' => $this->translator->trans('content_block.mcp.blocks_update.operations', $parameters),
      'items' => $this->operationSchema($parameters),
    ];

    return ['type' => 'object', 'properties' => $properties, 'required' => ['id', self::ARGUMENT_OPERATIONS], 'additionalProperties' => false];
  }

  /**
   * {@inheritDoc}
   */
  public function getRequiredAction(): string
  {
    return ModuleAction::EDIT;
  }

  /**
   * {@inheritDoc}
   *
   * @return array<string, mixed>
   *
   * @throws McpToolException when the area is not one of the tool, there are too many operations, the entity has no
   *                          translation in the language requested, the area has no owner of blocks for it, or the
   *                          editor is not valid (the errors by operation, block and field)
   * @throws \LogicException  when the form was not submitted
   */
  public function execute(Module $module, Request $request, array $arguments): array
  {
    $id = \is_string($arguments['id'] ?? null) ? $arguments['id'] : '';
    $area = \is_string($arguments[BlocksGetAction::ARGUMENT_AREA] ?? null) && '' !== $arguments[BlocksGetAction::ARGUMENT_AREA] ? $arguments[BlocksGetAction::ARGUMENT_AREA] : $this->defaultArea();
    if (!\in_array($area, $this->areas, true))
    {
      // Only the areas of the tool: the ones of the form, less the areas excluded by the MCP module
      throw new McpToolException('content_block.mcp.errors.unknown_area', ['%area%' => $area, '%areas%' => implode(', ', $this->areas)]);
    }
    // The right "edit" on the entity (rights by object of the module)
    $object = $this->entities->findInModule($module, $request, $id, ModuleAction::EDIT);
    $translation = [];
    if ($this->translated && $object instanceof TranslateMasterInterface)
    {
      // Only an existing translation is changed
      $language = $this->language->resolve($object, EntityLanguage::requested($arguments)) ?? throw new McpToolException('mcp.errors.no_translation');
      $module = EntityLanguage::applyToModule($module, $object, $language);
      $translation = ['language' => $language, 'languages' => EntityLanguage::languages($object)];
    }
    $operations = \is_array($arguments[self::ARGUMENT_OPERATIONS] ?? null) ? array_values($arguments[self::ARGUMENT_OPERATIONS]) : [];
    if (\count($operations) > self::MAX_OPERATIONS)
    {
      throw new McpToolException('content_block.mcp.errors.operations_max', ['%max%' => (string) self::MAX_OPERATIONS]);
    }
    if ($this->textBytes($operations) > self::MAX_TEXT_BYTES)
    {
      throw new McpToolException('content_block.mcp.errors.text_max', ['%max%' => (string) (self::MAX_TEXT_BYTES / 1024)]);
    }
    $form = $this->entities->formInModule($module, $request, $object);
    $editor = $this->editors->editor($form, $area) ?? throw new McpToolException('content_block.mcp.errors.no_blocks', ['%area%' => $area]);
    $state = $editor->getData();
    $changes = $this->writer->write($editor, $operations, $request);

    try
    {
      $this->writer->attach($editor, $changes);
      // Before the validation: a required image is there; the files of a call that is not saved are removed by
      // entity-file-bundle (the files of a value that is never saved)
      $this->import($changes);
      $result = $this->formHandler->process($form, $this->submission($request, $form, $editor, $changes), function (FormInterface $form) use ($module, $request, $object): void {
        $this->entities->saveInModule($module, $request, $form, $object);
      });
      if (FormResult::STATUS_INVALID === $result->getStatus())
      {
        $this->errors->collect($form, $editor, $changes);
        throw BlocksWriter::failed($changes);
      }
      if (!$result->isSaved())
      {
        throw new \LogicException(\sprintf('The editor of the blocks of the area "%s" was not submitted.', $area));
      }
    }
    catch (\Throwable $exception)
    {
      // Nothing of the call stays in memory: a later flush of the request saves nothing
      $this->rollback();
      throw $exception;
    }

    $editor = $this->editors->editor($this->entities->formInModule($module, $request, $object), $area) ?? throw new McpToolException('content_block.mcp.errors.no_blocks', ['%area%' => $area]);
    $blocks = $this->reader->read($editor, $request);

    return ['id' => $id, 'label' => $this->entities->label($object)] + $translation + [
      'area' => $area,
      'operations' => $this->results($changes, $state),
      'blocks' => $blocks['blocks'],
      'allowed' => $blocks['allowed'],
    ];
  }

  /**
   * submission
   * The request read by the form (FormHandler::process()): the data of the editor only, method PATCH (the other
   * fields of the form keep their value); the rest is the request of the MCP call.
   *
   * @param Request              $request
   * @param FormInterface<mixed> $form
   * @param FormInterface<mixed> $editor
   * @param EditorChanges        $changes
   *
   * @return Request
   */
  private function submission(Request $request, FormInterface $form, FormInterface $editor, EditorChanges $changes): Request
  {
    $submission = $request->duplicate([], [$form->getName() => [$editor->getName() => $this->writer->submitted($changes)]], null, null, []);
    $submission->setMethod(ModuleEntities::FORM_METHOD);

    return $submission;
  }

  /**
   * import
   * The files given by URL imported into the values of their forms, before the submission; the inputs written by the
   * import (name of the file, alternative text) kept in the data submitted.
   *
   * @param EditorChanges $changes
   *
   * @return void
   *
   * @throws McpToolException when a file cannot be imported (the reason of RemoteFileImporter, translated)
   * @throws \LogicException  when the value of a file is not a file of entity-file-bundle
   */
  private function import(EditorChanges $changes): void
  {
    foreach ($changes->imports() as $import)
    {
      $form = $changes->form($import->block);
      foreach ($import->path as $name)
      {
        $form = $form->get($name);
      }
      $value = $form->getData();
      if (!$value instanceof ComponentValueInterface || !$value instanceof FileInterface)
      {
        throw new \LogicException(\sprintf('The value of the field "%s" has no file to import.', $import->field));
      }
      try
      {
        $this->importer->import($value, $import->fieldname, $import->url, $import->alt);
      }
      catch (RemoteFileImportException $exception)
      {
        // Only the reason of the refusal: never the cause (network, address)
        $changes->addMessage($changes->changedBy($import->block), $import->block, $import->field, $this->translator->trans($exception->getMessageKey(), $exception->getMessageParameters(), $exception->getTranslationDomain()));
        throw BlocksWriter::failed($changes);
      }
      $inputs = ImageType::getName() === $import->fieldname
        ? ['imageReelname' => (string) $value->getImageReelname(), ValueWriter::IMAGE_ALT => (string) $value->getImageAlt()]
        : ['fileReelname' => (string) $value->getFileReelname()];
      $this->writer->imported($changes, $import, array_filter($inputs, static fn (string $name): bool => $form->has($name), \ARRAY_FILTER_USE_KEY));
    }
  }

  /**
   * rollback
   * After a failure: the EntityManager is cleared, so nothing of the call (a block added, a value changed, a removal)
   * is saved by a later flush of the request, and the services that keep entities are reset; the entities are loaded
   * again from the database when they are needed.
   * A failure of the rollback is logged: the error of the call is the one given.
   *
   * @return void
   */
  private function rollback(): void
  {
    try
    {
      $this->entityManager->clear();
      // Their entities are no longer managed: the next call of the request loads them again
      foreach ($this->resettables as $resettable)
      {
        $resettable->reset();
      }
    }
    catch (\Throwable $exception)
    {
      $this->logger?->error('Content block: the EntityManager cannot be cleared after a failed MCP update of the blocks: {message}', ['message' => $exception->getMessage(), 'exception' => $exception]);
    }
  }

  /**
   * textBytes
   * The bytes of the strings of the operations sent (their values, the blocks added inside them).
   *
   * @param array<array-key, mixed> $value
   *
   * @return int
   */
  private function textBytes(array $value): int
  {
    $bytes = 0;
    foreach ($value as $item)
    {
      $bytes += \is_string($item) ? \strlen($item) : (\is_array($item) ? $this->textBytes($item) : 0);
    }

    return $bytes;
  }

  /**
   * results
   * The id of the block of each operation: the block changed or removed, the block added or the copy (its Component
   * once saved, EditorState::savedComponent()); null for a block added and removed by the call.
   *
   * @param EditorChanges $changes
   * @param mixed         $state   the EditorState of the editor
   *
   * @return list<array{op: string, id: string|null}>
   */
  private function results(EditorChanges $changes, mixed $state): array
  {
    $results = [];
    foreach ($changes->operations() as $index => $key)
    {
      $id = null !== $key && $state instanceof EditorState ? $state->savedComponent($key)?->getId() : null;
      // The key of a block loaded is its id
      $results[] = ['op' => $changes->opName($index), 'id' => $id ?? (null !== $key && 1 !== preg_match(EditorBlock::NEW_KEY_PATTERN, $key) ? $key : null)];
    }

    return $results;
  }

  /**
   * operationSchema
   * The JSON Schema of an operation: "op" and the properties of a block as <module>_blocks_get reads them; the
   * properties required by each operation. The properties that an operation does not take are refused by
   * BlocksWriter, with the properties it takes.
   *
   * @param array<string, string> $parameters
   *
   * @return array<string, mixed>
   */
  private function operationSchema(array $parameters): array
  {
    $text = fn (string $key): string => $this->translator->trans("content_block.mcp.blocks_update.{$key}", $parameters);
    $properties = [
      'op' => ['type' => 'string', 'enum' => array_keys(BlocksWriter::OPERATIONS), 'description' => $text('op')],
      'id' => ['type' => 'string', 'description' => $text('block')],
      'component' => ['type' => 'string', 'description' => $text('component')],
      'library' => ['type' => 'string', 'description' => $text('library')],
      'parent' => ['type' => ['string', 'null'], 'description' => $text('parent')],
      'slot' => ['type' => ['string', 'null'], 'description' => $text('slot')],
      'index' => ['type' => 'integer', 'minimum' => 0, 'description' => $text('index')],
      'enabled' => ['type' => 'boolean', 'description' => $text('enabled')],
      'fixed' => ['type' => 'boolean', 'description' => $text('fixed')],
      'variant' => ['type' => ['string', 'null'], 'description' => $text('variant')],
      'styles' => [
        'type' => 'object',
        'description' => $text('styles'),
        'additionalProperties' => ['type' => ['string', 'object', 'null'], 'required' => ['base'], 'additionalProperties' => ['type' => 'string']],
      ],
      'anchor' => ['type' => ['string', 'null'], 'description' => $text('anchor')],
      'cssClass' => ['type' => ['string', 'null'], 'description' => $text('css_class')],
      'values' => ['type' => 'object', 'description' => $text('values')],
      'blocks' => ['type' => 'array', 'items' => ['type' => 'object'], 'description' => $text('blocks')],
      'slots' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'object']], 'description' => $text('slots')],
    ];

    return [
      'type' => 'object',
      'properties' => $properties,
      'required' => ['op'],
      'additionalProperties' => false,
      'allOf' => [
        ['if' => ['properties' => ['op' => ['const' => BlocksWriter::OP_MOVE]]], 'then' => ['required' => ['id', 'parent']]],
        ['if' => ['properties' => ['op' => ['enum' => [BlocksWriter::OP_UPDATE, BlocksWriter::OP_DUPLICATE, BlocksWriter::OP_REMOVE]]]], 'then' => ['required' => ['id']]],
      ],
    ];
  }

  /**
   * parameters
   * The parameters of the texts of the tool.
   *
   * @return array<string, string>
   */
  private function parameters(): array
  {
    return [
      '%module%' => $this->label,
      '%areas%' => implode(', ', $this->areas),
      '%default%' => $this->defaultArea(),
      '%get%' => $this->getTool,
      '%components%' => ComponentsCatalogTool::NAME,
      '%max%' => (string) self::MAX_OPERATIONS,
      '%blocks%' => (string) BlocksWriter::MAX_BLOCKS,
      '%imports%' => (string) EditorChanges::MAX_IMPORTS,
      '%rows%' => (string) EditorChanges::MAX_ROWS,
      '%text%' => (string) (self::MAX_TEXT_BYTES / 1024),
    ];
  }

  /**
   * defaultArea
   * The area "master" when the form has it, else its first area.
   *
   * @return string
   */
  private function defaultArea(): string
  {
    return \in_array(ComponentsInterface::DEFAULT_AREA, $this->areas, true) ? ComponentsInterface::DEFAULT_AREA : ($this->areas[0] ?? ComponentsInterface::DEFAULT_AREA);
  }
}
