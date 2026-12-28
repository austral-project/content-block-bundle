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
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockField;
use Austral\ContentBlockBundle\Bridge\Mcp\Editor\EditorFormLocator;
use Austral\ContentBlockBundle\Bridge\Mcp\Read\BlocksReader;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ComponentsCatalogTool;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Module\Action\McpModuleActionInterface;
use Austral\McpBundle\Module\Action\McpModuleAwareActionInterface;
use Austral\McpBundle\Module\Action\McpReadOnlyModuleActionInterface;
use Austral\McpBundle\Module\EntityLanguage;
use Austral\McpBundle\Module\ModuleContext;
use Austral\McpBundle\Module\ModuleEntities;
use Austral\McpBundle\Translation\McpTranslator;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Blocks Get Action.
 *
 * The tool <module>_blocks_get: the blocks of an area of an entity, read from the editor of the form of the module of
 * the admin (FormPage::createForm(), without CSRF token, as the tools of the modules): the blocks as the editor loads
 * them, disabled ones included, and what can be added at each place (BlocksReader). Needs the right "list" of the
 * module; the rights by object of the module apply. For a translated entity, the argument "language" chooses the
 * translation read, an existing one (EntityLanguage).
 *
 * Given by McpBlocksActionProvider; the tool exists only for an MCP module whose form has an editor of blocks that it
 * does not exclude (forModule(): the areas of the form, less the ones excluded by "fields.exclude":
 * [contentBlocks_<area>], are the values of the argument "area", the only ones read).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class BlocksGetAction implements McpReadOnlyModuleActionInterface, McpModuleAwareActionInterface
{
  /**
   * Argument: the area read.
   */
  public const string ARGUMENT_AREA = 'area';

  /**
   * BlocksGetAction constructor
   *
   * @param ModuleEntities    $entities
   * @param EntityLanguage    $language
   * @param EditorFormLocator $editors
   * @param BlocksReader      $reader
   * @param McpTranslator     $translator
   * @param list<string>      $areas      areas of the editors of the form of the module that it does not exclude, once
   *                                      known (forModule())
   * @param string            $label      name of the module (plural), once known
   * @param bool              $translated the entities of the module are translated
   */
  public function __construct(
    private readonly ModuleEntities $entities,
    private readonly EntityLanguage $language,
    private readonly EditorFormLocator $editors,
    private readonly BlocksReader $reader,
    private readonly McpTranslator $translator,
    private readonly array $areas = [],
    private readonly string $label = '',
    private readonly bool $translated = false,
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

    return new self($this->entities, $this->language, $this->editors, $this->reader, $this->translator, $areas, $context->getLabel(), $context->isTranslated());
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    $description = $this->translator->trans('content_block.mcp.blocks_get.description', $this->parameters());
    if ($this->translated)
    {
      $description .= ' '.$this->translator->trans('content_block.mcp.blocks_get.description_translated', $this->parameters());
    }

    return $description;
  }

  /**
   * {@inheritDoc}
   */
  public function getInputSchema(): array
  {
    $properties = [
      'id' => ['type' => 'string', 'description' => $this->translator->trans('content_block.mcp.blocks_get.id', $this->parameters())],
      self::ARGUMENT_AREA => ['type' => 'string', 'enum' => $this->areas, 'description' => $this->translator->trans('content_block.mcp.blocks_get.area', $this->parameters())],
    ];
    if ($this->translated)
    {
      $properties[EntityLanguage::ARGUMENT] = $this->language->argumentSchema('content_block.mcp.blocks_get.language', $this->parameters());
    }

    return ['type' => 'object', 'properties' => $properties, 'required' => ['id'], 'additionalProperties' => false];
  }

  /**
   * {@inheritDoc}
   */
  public function getRequiredAction(): string
  {
    return ModuleAction::LIST;
  }

  /**
   * {@inheritDoc}
   *
   * @return array<string, mixed>
   *
   * @throws McpToolException when the area is not one of the tool, the entity does not exist, has no translation in
   *                          the language requested, or the area has no owner of blocks for it
   */
  public function execute(Module $module, Request $request, array $arguments): array
  {
    $id = \is_string($arguments['id'] ?? null) ? $arguments['id'] : '';
    $area = \is_string($arguments[self::ARGUMENT_AREA] ?? null) && '' !== $arguments[self::ARGUMENT_AREA] ? $arguments[self::ARGUMENT_AREA] : $this->defaultArea($this->areas);
    if (!\in_array($area, $this->areas, true))
    {
      // Only the areas of the tool: the ones of the form, less the areas excluded by the MCP module
      throw new McpToolException('content_block.mcp.errors.unknown_area', ['%area%' => $area, '%areas%' => implode(', ', $this->areas)]);
    }
    $object = $this->entities->findInModule($module, $request, $id);
    $translation = [];
    if ($this->translated && $object instanceof TranslateMasterInterface)
    {
      // Only an existing translation is read
      $language = $this->language->resolve($object, EntityLanguage::requested($arguments)) ?? throw new McpToolException('mcp.errors.no_translation');
      $module = EntityLanguage::applyToModule($module, $object, $language);
      $translation = ['language' => $language, 'languages' => EntityLanguage::languages($object)];
    }
    $editor = $this->editors->editor($this->entities->formInModule($module, $request, $object), $area)
      ?? throw new McpToolException('content_block.mcp.errors.no_blocks', ['%area%' => $area]);
    $blocks = $this->reader->read($editor, $request);

    return ['id' => $id, 'label' => $this->entities->label($object)] + $translation + ['area' => $area, 'blocks' => $blocks['blocks'], 'allowed' => $blocks['allowed']];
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
      '%default%' => $this->defaultArea($this->areas),
      '%components%' => ComponentsCatalogTool::NAME,
    ];
  }

  /**
   * defaultArea
   * The area "master" when the form has it, else its first area.
   *
   * @param list<string> $areas
   *
   * @return string
   */
  private function defaultArea(array $areas): string
  {
    return \in_array(ComponentsInterface::DEFAULT_AREA, $areas, true) ? ComponentsInterface::DEFAULT_AREA : ($areas[0] ?? ComponentsInterface::DEFAULT_AREA);
  }
}
