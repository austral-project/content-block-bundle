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

namespace Austral\ContentBlockBundle\Bridge\Mcp\Tool;

use Austral\AdminBundle\Module\ModuleAction;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelAccess;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelEditor;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelSaver;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelSchema;
use Austral\McpBundle\Tool\McpToolInterface;
use Austral\McpBundle\Translation\McpTranslator;

/**
 * Austral Model Update Tool.
 *
 * The tool content_block_model_update: a component model (by its keyname or its id) changed by operations applied in
 * their order (ModelEditor: set, field_add, field_update, field_move, field_remove), in one save by the form of the
 * module of the components, all or nothing (ModelSaver). A model used by blocks keeps their content: a field that has
 * values is not removed nor moved to another parent, a variant or a value of a style axis that blocks use is not
 * removed (ModelGuard). The model is read again (the format of content_block_model_get), with the path of the field of
 * each operation and the warnings (a keyname changed, a template not found). The right "edit" of the module of the
 * components and the scope mcp:write. Declared only with the option austral_content_block.mcp.models.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ModelUpdateTool implements McpToolInterface
{
  /**
   * Name of the tool.
   */
  public const string NAME = 'content_block_model_update';

  /**
   * Argument: the operations, applied in their order.
   */
  public const string ARGUMENT_OPERATIONS = 'operations';

  /**
   * ModelUpdateTool constructor
   *
   * @param ModelAccess   $access
   * @param ModelSaver    $saver
   * @param ModelSchema   $schema
   * @param McpTranslator $translator
   */
  public function __construct(
    private readonly ModelAccess $access,
    private readonly ModelSaver $saver,
    private readonly ModelSchema $schema,
    private readonly McpTranslator $translator,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getName(): string
  {
    return self::NAME;
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    return $this->translator->trans('content_block.mcp.model_update.description', [
      '%get%' => ModelGetTool::NAME,
      '%max%' => (string) ModelSaver::MAX_OPERATIONS,
      '%fields%' => (string) ModelEditor::MAX_FIELDS,
      '%text%' => (string) (ModelSaver::MAX_TEXT_BYTES / 1024),
      '%separator%' => ModelEditor::PATH_SEPARATOR,
    ]);
  }

  /**
   * {@inheritDoc}
   */
  public function getInputSchema(): array
  {
    $properties = $this->schema->reference();
    $properties[self::ARGUMENT_OPERATIONS] = [
      'type' => 'array',
      'minItems' => 1,
      'maxItems' => ModelSaver::MAX_OPERATIONS,
      'items' => $this->schema->operation(),
      'description' => $this->translator->trans('content_block.mcp.model_update.operations', ['%max%' => (string) ModelSaver::MAX_OPERATIONS]),
    ];

    return ['type' => 'object', 'properties' => $properties, 'required' => [self::ARGUMENT_OPERATIONS], 'additionalProperties' => false, ModelSchema::DEFINITIONS => $this->schema->definitions()];
  }

  /**
   * {@inheritDoc}
   */
  public function getRequiredRole(): string
  {
    return $this->access->role(ModuleAction::EDIT);
  }

  /**
   * {@inheritDoc}
   *
   * @return array<string, mixed>
   */
  public function execute(array $arguments): array
  {
    return $this->saver->update($arguments);
  }
}
