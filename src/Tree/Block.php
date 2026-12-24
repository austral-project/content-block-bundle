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

namespace Austral\ContentBlockBundle\Tree;

/**
 * Austral Block (node of the tree of the blocks).
 *
 * Immutable and serialisable: scalars, value objects (Austral\ContentBlockBundle\Value) and blocks, never an entity
 * nor a service, so that the tree can be kept in a cache (lot 3).
 *
 * - container: first level of an area, its blocks in $blocks.
 * - layout:    layout block, the blocks of each slot in $slots.
 * - block:     a block of content.
 * - library:   a Library placed in a container or called from a layout (austral_library), its blocks in $blocks.
 * - navigation: a Navigation called from a layout (austral_navigation), its blocks in $blocks.
 *
 * The roles JSON-LD of the fields of its EditorComponent ($jsonLdRoles) are read by the bridge of seo-bundle (FAQ,
 * list of objects of the page); they are not written in the json channels.
 *
 * Variables of the template of a block: block, values (block.values), data (data provider), classes (string),
 * styles (block.styles), anchor, channel, context (RenderContext), content (HTML of $blocks, safe) and slots (HTML
 * of each slot, safe).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Block implements \JsonSerializable
{
  /**
   * First level of an area, its blocks in $blocks.
   */
  public const string TYPE_CONTAINER = 'container';

  /**
   * Layout block, the blocks of each slot in $slots.
   */
  public const string TYPE_LAYOUT = 'layout';

  /**
   * A block of content.
   */
  public const string TYPE_BLOCK = 'block';

  /**
   * A Library, its blocks in $blocks.
   */
  public const string TYPE_LIBRARY = 'library';

  /**
   * A Navigation, its blocks in $blocks.
   */
  public const string TYPE_NAVIGATION = 'navigation';

  /**
   * Block constructor
   *
   * @param string                               $id                id of the Component (of the Library or the Navigation)
   * @param string                               $type              one of the TYPE_* constants
   * @param string|null                          $keyname           keyname of the EditorComponent, of the Library or of the Navigation
   * @param string|null                          $name              name of the EditorComponent or of the translation of the Library or the Navigation
   * @param string|null                          $category          category of the EditorComponent
   * @param array<string, string|true>           $templates         templates of the EditorComponent by channel (true: a json channel)
   * @param string|null                          $wrapperTemplate   template of a Library or a Navigation (its templatePath)
   * @param string|null                          $variant           variant of the block (or the default one of the EditorComponent)
   * @param array<string, mixed>                 $values            resolved values by keyname of the field
   * @param array<string, array<string, string>> $styles            style values by axis, by breakpoint ("base" first), cascaded
   * @param list<string>                         $classes           classes of the styles (align-center align-lg-left)
   * @param string|null                          $anchor            id attribute
   * @param string|null                          $cssClass          free CSS class
   * @param list<Block>                          $blocks            blocks of a container, a library or a navigation
   * @param array<string, list<Block>>           $slots             blocks of each slot of a layout block
   * @param string|null                          $dataProvider      name of the data provider called at each render
   * @param bool                                 $renderCache       the render cache checkbox of the EditorComponent or Library
   * @param bool                                 $dynamic           data fetched at each request (data provider, dynamic field type)
   * @param string|null                          $editorComponentId
   * @param string|null                          $owner             key of the owner of the block ("<short classname>:<id>"), for the cache tags
   * @param string|null                          $libraryId         id of the Library or the Navigation of a library or navigation block
   * @param array<string, string>                $jsonLdRoles       roles JSON-LD of the fields (JsonLdRole) by path of their keynames
   *                                                                ("questions.question" for a field of a list)
   */
  public function __construct(
    public string $id,
    public string $type,
    public ?string $keyname = null,
    public ?string $name = null,
    public ?string $category = null,
    public array $templates = [],
    public ?string $wrapperTemplate = null,
    public ?string $variant = null,
    public array $values = [],
    public array $styles = [],
    public array $classes = [],
    public ?string $anchor = null,
    public ?string $cssClass = null,
    public array $blocks = [],
    public array $slots = [],
    public ?string $dataProvider = null,
    public bool $renderCache = false,
    public bool $dynamic = false,
    public ?string $editorComponentId = null,
    public ?string $owner = null,
    public ?string $libraryId = null,
    public array $jsonLdRoles = [],
  ) {
  }

  /**
   * hasTemplate
   * A block is rendered on a channel only when its EditorComponent has a template for it; a library and a
   * navigation are rendered on every channel (their blocks are filtered).
   *
   * @param string $channel
   *
   * @return bool
   */
  public function hasTemplate(string $channel): bool
  {
    return $this->isLibrary() || $this->isNavigation() || isset($this->templates[$channel]);
  }

  /**
   * getTemplate
   * The path of the template of a channel, null without path (a json channel declared with true).
   *
   * @param string $channel
   *
   * @return string|null
   */
  public function getTemplate(string $channel): ?string
  {
    $template = $this->templates[$channel] ?? null;

    return \is_string($template) ? $template : null;
  }

  /**
   * style
   * Value of a style axis at a breakpoint, mobile first (the value of the lower breakpoints, then the base value).
   *
   *   {{ block.style('align') }}  {{ block.style('align', 'lg') }}
   *
   * @param string      $axis
   * @param string|null $breakpoint null for the base value
   *
   * @return string|null
   */
  public function style(string $axis, ?string $breakpoint = null): ?string
  {
    $values = $this->styles[$axis] ?? [];

    return $values[$breakpoint ?? 'base'] ?? $values['base'] ?? null;
  }

  /**
   * getClass
   * Classes of the styles and the free CSS class, separated by a space.
   *
   * @return string
   */
  public function getClass(): string
  {
    return trim(implode(' ', $this->classes).' '.($this->cssClass ?? ''));
  }

  /**
   * getSlot
   *
   * @param string $slot
   *
   * @return list<Block>
   */
  public function getSlot(string $slot): array
  {
    return $this->slots[$slot] ?? [];
  }

  /**
   * isContainer
   *
   * @return bool
   */
  public function isContainer(): bool
  {
    return self::TYPE_CONTAINER === $this->type;
  }

  /**
   * isLayout
   *
   * @return bool
   */
  public function isLayout(): bool
  {
    return self::TYPE_LAYOUT === $this->type;
  }

  /**
   * isLibrary
   *
   * @return bool
   */
  public function isLibrary(): bool
  {
    return self::TYPE_LIBRARY === $this->type;
  }

  /**
   * isNavigation
   *
   * @return bool
   */
  public function isNavigation(): bool
  {
    return self::TYPE_NAVIGATION === $this->type;
  }

  /**
   * isDynamic
   * Whether the block or one of the blocks it contains gets data at each request (data provider, dynamic field type).
   * The tree stays cacheable (lot 3: hydration cache): its values are the parameters of the data providers, called at
   * each render.
   *
   * @return bool
   */
  public function isDynamic(): bool
  {
    if ($this->dynamic)
    {
      return true;
    }
    foreach ($this->getChildren() as $child)
    {
      if ($child->isDynamic())
      {
        return true;
      }
    }

    return false;
  }

  /**
   * isRenderCacheable
   * Whether the HTML of the block can be kept in the render cache (lot 3): its render cache checkbox (EditorComponent
   * or Library) is checked, it is not a navigation (current link) and neither it nor a block it contains is dynamic.
   *
   * @return bool
   */
  public function isRenderCacheable(): bool
  {
    return $this->renderCache && !$this->isNavigation() && !$this->isDynamic();
  }

  /**
   * getChildren
   * The blocks of the block and of its slots.
   *
   * @return list<Block>
   */
  public function getChildren(): array
  {
    $children = $this->blocks;
    foreach ($this->slots as $blocks)
    {
      array_push($children, ...$blocks);
    }

    return $children;
  }

  /**
   * with
   * A copy of the block with other values, blocks and slots.
   *
   * @param array<string, mixed>|null       $values
   * @param list<Block>|null                $blocks
   * @param array<string, list<Block>>|null $slots
   *
   * @return self
   */
  public function with(?array $values = null, ?array $blocks = null, ?array $slots = null): self
  {
    return new self(
      id: $this->id,
      type: $this->type,
      keyname: $this->keyname,
      name: $this->name,
      category: $this->category,
      templates: $this->templates,
      wrapperTemplate: $this->wrapperTemplate,
      variant: $this->variant,
      values: $values ?? $this->values,
      styles: $this->styles,
      classes: $this->classes,
      anchor: $this->anchor,
      cssClass: $this->cssClass,
      blocks: $blocks ?? $this->blocks,
      slots: $slots ?? $this->slots,
      dataProvider: $this->dataProvider,
      renderCache: $this->renderCache,
      dynamic: $this->dynamic,
      editorComponentId: $this->editorComponentId,
      owner: $this->owner,
      libraryId: $this->libraryId,
      jsonLdRoles: $this->jsonLdRoles,
    );
  }

  /**
   * {@inheritDoc}
   *
   * @return array<string, mixed>
   */
  public function jsonSerialize(): array
  {
    return [
      'id' => $this->id,
      'type' => $this->type,
      'keyname' => $this->keyname,
      'variant' => $this->variant,
      'values' => $this->values,
      'styles' => $this->styles,
      'classes' => $this->classes,
      'anchor' => $this->anchor,
      'cssClass' => $this->cssClass,
      'blocks' => $this->blocks,
      'slots' => $this->slots,
    ];
  }
}
