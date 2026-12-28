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
 * Austral Model Create Tool.
 *
 * The tool content_block_model_create: a new component model, whole (its general properties and the tree of its
 * fields), in the format read by content_block_model_get (its read only properties ignored). Saved by the form of the
 * module of the components, as the admin saves it (ModelSaver); the model saved is read again, with the warnings
 * (a template not found). The right "create" of the module of the components and the scope mcp:write. Declared only
 * with the option austral_content_block.mcp.models.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ModelCreateTool implements McpToolInterface
{
  /**
   * Name of the tool.
   */
  public const string NAME = 'content_block_model_create';

  /**
   * Argument: the model.
   */
  public const string ARGUMENT_MODEL = 'model';

  /**
   * ModelCreateTool constructor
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
    return $this->translator->trans('content_block.mcp.model_create.description', [
      '%get%' => ModelGetTool::NAME,
      '%fields%' => (string) ModelEditor::MAX_FIELDS,
      '%text%' => (string) (ModelSaver::MAX_TEXT_BYTES / 1024),
    ]);
  }

  /**
   * {@inheritDoc}
   */
  public function getInputSchema(): array
  {
    return [
      'type' => 'object',
      'properties' => [self::ARGUMENT_MODEL => $this->schema->model()],
      'required' => [self::ARGUMENT_MODEL],
      'additionalProperties' => false,
      ModelSchema::DEFINITIONS => $this->schema->definitions(),
    ];
  }

  /**
   * {@inheritDoc}
   */
  public function getRequiredRole(): string
  {
    return $this->access->role(ModuleAction::CREATE);
  }

  /**
   * {@inheritDoc}
   *
   * @return array<string, mixed>
   */
  public function execute(array $arguments): array
  {
    return $this->saver->create($arguments[self::ARGUMENT_MODEL] ?? null);
  }
}
