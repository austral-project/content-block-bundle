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

namespace Austral\ContentBlockBundle\Bridge\Admin\Editor;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Placement\ParentContext;

/**
 * Austral Editor State.
 *
 * The editor of one area of an owner, as loaded for its form (EditorStateFactory): the blocks of the area, the
 * candidates (EditorComponents and Libraries that can be added), the places where each candidate can go, the style
 * axes, the breakpoints and the labels of the categories. The data of the form of the editor (ContentBlockEditorType), read again when it is saved.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EditorState
{
  /**
   * Key of the place of the first level of the area in getPlacements().
   */
  public const string ROOT = 'root';

  /**
   * @var array<string, ?string> content of the values loaded, by id (a video changed is resolved again by oEmbed)
   */
  private array $originalContents = [];

  /**
   * @var array<string, ComponentInterface> Components of the blocks saved (EditorSaver), by key of block
   */
  private array $savedComponents = [];

  /**
   * EditorState constructor
   *
   * @param ComponentsInterface                   $owner
   * @param string                                $area
   * @param ParentContext                         $context        first level of the area
   * @param array<string, EditorBlock>            $blocks         blocks loaded, by key (id of the Component)
   * @param array<string, EditorCandidate>        $candidates     by key
   * @param array<string, list<string>>           $placements     keys of the candidates allowed by place
   *                                                              (placeKey())
   * @param array<string, array<string, mixed>>   $styleAxes      catalogue of the style axes (configuration)
   * @param array<string, string>                 $breakpoints    labels (translation keys) by name
   * @param class-string                          $componentClass class of the Components of the application
   * @param class-string<ComponentValueInterface> $valueClass     class of the ComponentValues of the application
   * @param array<string, string>                 $categories     labels (translation keys or texts) of the categories
   *                                                              of the EditorComponents, by name
   * @param int|null                              $maxContainers  maximum number of containers of the area, null
   *                                                              without maximum
   */
  public function __construct(
    public readonly ComponentsInterface $owner,
    public readonly string $area,
    public readonly ParentContext $context,
    public readonly array $blocks,
    public readonly array $candidates,
    public readonly array $placements,
    public readonly array $styleAxes,
    public readonly array $breakpoints,
    public readonly string $componentClass,
    public readonly string $valueClass,
    public readonly array $categories = [],
    public readonly ?int $maxContainers = null,
  ) {
    foreach ($blocks as $block)
    {
      foreach ($block->allValues() as $value)
      {
        $this->originalContents[$value->getId()] = $value->getContent();
      }
    }
  }

  /**
   * placeKey
   * The key of a place in getPlacements(): the keyname of the container above it, the id of the EditorComponent of
   * its parent, the slot, the number of layout blocks above it (the editor builds the same key in the browser).
   *
   * @param ParentContext $context
   *
   * @return string
   */
  public static function placeKey(ParentContext $context): string
  {
    if ($context->isRoot())
    {
      return self::ROOT;
    }

    return implode('|', [(string) $context->containerKeyname, (string) $context->parent?->getId(), (string) $context->slot, (string) $context->layoutDepth]);
  }

  /**
   * candidate
   *
   * @param string $key
   *
   * @return EditorCandidate|null
   */
  public function candidate(string $key): ?EditorCandidate
  {
    return $this->candidates[$key] ?? null;
  }

  /**
   * block
   *
   * @param string $key
   *
   * @return EditorBlock|null
   */
  public function block(string $key): ?EditorBlock
  {
    return $this->blocks[$key] ?? null;
  }

  /**
   * originalContent
   * The content of a value when it was loaded, null for a new value.
   *
   * @param ComponentValueInterface $value
   *
   * @return string|null
   */
  public function originalContent(ComponentValueInterface $value): ?string
  {
    return $this->originalContents[$value->getId()] ?? null;
  }

  /**
   * saved
   * The Components of the blocks of the editor once saved (EditorSaver): a new block gets the id of its Component.
   *
   * @param array<string, ComponentInterface> $components by key of block
   *
   * @return void
   */
  public function saved(array $components): void
  {
    $this->savedComponents = $components;
  }

  /**
   * savedComponent
   * The Component of a block of the editor once saved, null for a block that was not saved.
   *
   * @param string $key
   *
   * @return ComponentInterface|null
   */
  public function savedComponent(string $key): ?ComponentInterface
  {
    return $this->savedComponents[$key] ?? null;
  }

  /**
   * isLoaded
   *
   * @param ComponentValueInterface $value
   *
   * @return bool
   */
  public function isLoaded(ComponentValueInterface $value): bool
  {
    return \array_key_exists($value->getId(), $this->originalContents);
  }

  /**
   * categoryLabel
   * The label of a category of the EditorComponents (austral_content_block.categories), its name when it is not
   * configured.
   *
   * @param string $category
   *
   * @return string
   */
  public function categoryLabel(string $category): string
  {
    return $this->categories[$category] ?? $category;
  }

  /**
   * isResponsive
   *
   * @param string $axis
   *
   * @return bool
   */
  public function isResponsive(string $axis): bool
  {
    return (bool) ($this->styleAxes[$axis]['responsive'] ?? false);
  }
}
