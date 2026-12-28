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
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelReader;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelSchema;
use Austral\McpBundle\Tool\McpReadOnlyToolInterface;
use Austral\McpBundle\Translation\McpTranslator;

/**
 * Austral Model Get Tool.
 *
 * The tool content_block_model_get: a component model by its keyname or its id, in the format that
 * content_block_model_create accepts and that content_block_model_update changes (ModelReader): its general
 * properties, its fields with their ids, the number of blocks that use it and the number of values of each field.
 * Read only (scope mcp:read); the right "list" of the module of the components (ModelAccess). Declared only with the
 * option austral_content_block.mcp.models.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ModelGetTool implements McpReadOnlyToolInterface
{
  /**
   * Name of the tool.
   */
  public const string NAME = 'content_block_model_get';

  /**
   * ModelGetTool constructor
   *
   * @param ModelAccess   $access
   * @param ModelReader   $reader
   * @param ModelSchema   $schema
   * @param McpTranslator $translator
   */
  public function __construct(
    private readonly ModelAccess $access,
    private readonly ModelReader $reader,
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
    return $this->translator->trans('content_block.mcp.model_get.description', ['%create%' => ModelCreateTool::NAME, '%update%' => ModelUpdateTool::NAME, '%components%' => ComponentsCatalogTool::NAME]);
  }

  /**
   * {@inheritDoc}
   */
  public function getInputSchema(): array
  {
    return ['type' => 'object', 'properties' => $this->schema->reference(), 'additionalProperties' => false];
  }

  /**
   * {@inheritDoc}
   */
  public function getRequiredRole(): string
  {
    return $this->access->role(ModuleAction::LIST);
  }

  /**
   * {@inheritDoc}
   *
   * @return array<string, mixed>
   */
  public function execute(array $arguments): array
  {
    $module = $this->access->module(ModuleAction::LIST);

    return $this->reader->read($this->access->find($module, $arguments, ModuleAction::LIST));
  }
}
