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

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\NavigationInterface;
use Austral\ContentBlockBundle\Field\FieldContext;
use Austral\ContentBlockBundle\Field\FieldTypeInterface;
use Austral\ContentBlockBundle\Field\FieldTypeRegistry;
use Austral\ContentBlockBundle\Link\LinkFactory;
use Austral\ContentBlockBundle\Loader\LoadedComponents;
use Austral\ContentBlockBundle\Style\StyleResolver;
use Psr\Log\LoggerInterface;

/**
 * Austral Tree Builder.
 *
 * Builds the tree of the blocks (value objects, no entity) from the entities read by the ComponentLoader, without any
 * query: one algorithm, the container mandatory.
 *
 * - First level of an area: containers only; a container elsewhere is ignored.
 * - Container → blocks, layout blocks and libraries; layout block → its declared slots → blocks and libraries. The
 *   layout blocks deeper than austral_content_block.layout_max_depth are ignored.
 * - The disabled blocks (unless the preview of the admin asks for them) and the blocks of a disabled EditorComponent
 *   are ignored, with their content.
 * - A Library placed in a container: its content loaded by the ComponentLoader, only when it is accessibleInContent.
 * - Values: every field of the EditorComponent gets its key (for strict_variables), resolved by its field type; null
 *   without value, for a field hidden by the variant of the block, for an unknown type or invalid options (logged).
 *   The fields without value (separate) have no key.
 * - Roles JSON-LD: the fields of the EditorComponent with a role (EditorComponentType::getJsonLdRole()), by path of
 *   their keynames ("questions.question"), read by the bridge of seo-bundle without rendering the blocks.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class TreeBuilder
{
  /**
   * Pattern of a class of the free CSS class of a block.
   */
  public const string CSS_CLASS_PATTERN = '/^-?[A-Za-z_][A-Za-z0-9_-]*\z/';

  /**
   * Most levels of fields read for the path of a role JSON-LD.
   */
  public const int JSON_LD_MAX_DEPTH = 10;

  /**
   * TreeBuilder constructor
   *
   * @param FieldTypeRegistry    $fieldTypes
   * @param StyleResolver        $styleResolver
   * @param int                  $layoutMaxDepth austral_content_block.layout_max_depth
   * @param LoggerInterface|null $logger
   */
  public function __construct(
    private readonly FieldTypeRegistry $fieldTypes,
    private readonly StyleResolver $styleResolver,
    private readonly int $layoutMaxDepth = 2,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * buildArea
   *
   * @param LoadedComponents $loaded
   * @param string           $ownerClass      short classname of the owner
   * @param string           $ownerId
   * @param string           $area
   * @param bool             $includeDisabled true to include the disabled blocks (preview of the admin)
   *
   * @return ContentBlockTree
   */
  public function buildArea(LoadedComponents $loaded, string $ownerClass, string $ownerId, string $area, bool $includeDisabled = false): ContentBlockTree
  {
    $blocks = [];
    foreach ($loaded->roots($ownerClass, $ownerId, $area) as $component)
    {
      $block = $this->block($component, $loaded, 0, true, $includeDisabled);
      if (null !== $block)
      {
        $blocks[] = $block;
      }
    }

    return new ContentBlockTree($ownerClass, $ownerId, $area, $blocks);
  }

  /**
   * libraryBlock
   * A Library called from a layout (austral_library) or placed in a container (the anchor and the CSS class of the
   * block placing it are added).
   *
   * @param LibraryInterface        $library
   * @param string|null             $name      name of its translation
   * @param list<Block>             $blocks    its content
   * @param ComponentInterface|null $placement block placing it in a container, null when it is called from a layout
   *
   * @return Block
   */
  public function libraryBlock(LibraryInterface $library, ?string $name, array $blocks, ?ComponentInterface $placement = null): Block
  {
    $cssClass = trim(($this->cssClass($library->getCssClass()) ?? '').' '.($this->cssClass($placement?->getCssClass()) ?? ''));

    return new Block(
      id: $placement?->getId() ?? $library->getId(),
      type: Block::TYPE_LIBRARY,
      keyname: $library->getKeyname(),
      name: $name,
      wrapperTemplate: $library->getTemplatePath(),
      anchor: LinkFactory::anchor($placement?->getAnchor()),
      cssClass: '' === $cssClass ? null : $cssClass,
      blocks: $blocks,
      renderCache: $library->getRenderCache(),
      libraryId: $library->getId(),
    );
  }

  /**
   * navigationBlock
   * A Navigation called from a layout (austral_navigation).
   *
   * @param NavigationInterface $navigation
   * @param string|null         $name       name of its translation
   * @param list<Block>         $blocks     its content
   *
   * @return Block
   */
  public function navigationBlock(NavigationInterface $navigation, ?string $name, array $blocks): Block
  {
    return new Block(
      id: $navigation->getId(),
      type: Block::TYPE_NAVIGATION,
      keyname: $navigation->getKeyname(),
      name: $name,
      wrapperTemplate: $navigation->getTemplatePath(),
      cssClass: $this->cssClass($navigation->getCssClass()),
      // Never in the render cache (Block::isRenderCacheable(): current link)
      blocks: $blocks,
      libraryId: $navigation->getId(),
    );
  }

  /**
   * block
   *
   * @param ComponentInterface $component
   * @param LoadedComponents   $loaded
   * @param int                $layoutDepth     number of layout blocks above the block
   * @param bool               $root            block of the first level of the area
   * @param bool               $includeDisabled
   *
   * @return Block|null null when the block is not rendered
   */
  private function block(ComponentInterface $component, LoadedComponents $loaded, int $layoutDepth, bool $root, bool $includeDisabled): ?Block
  {
    if (!$includeDisabled && !$component->getIsEnabled())
    {
      return null;
    }
    $library = $component->getLibrary();
    if (null !== $library)
    {
      return $root ? null : $this->placedLibrary($component, $library, $loaded);
    }
    $editorComponent = $component->getEditorComponent();
    if (null === $editorComponent || (!$includeDisabled && !$editorComponent->getIsEnabled()) || !$this->isAtItsPlace($component, $editorComponent, $root))
    {
      return null;
    }
    $children = $this->children($component, $editorComponent, $loaded, $layoutDepth, $includeDisabled);

    return null !== $children ? $this->editorBlock($component, $editorComponent, $loaded, $children[0], $children[1]) : null;
  }

  /**
   * isAtItsPlace
   * A container is at the first level of an area, and only there.
   *
   * @param ComponentInterface       $component
   * @param EditorComponentInterface $editorComponent
   * @param bool                     $root
   *
   * @return bool
   */
  private function isAtItsPlace(ComponentInterface $component, EditorComponentInterface $editorComponent, bool $root): bool
  {
    if ($root === $editorComponent->getIsContainer())
    {
      return true;
    }
    $this->logger?->notice('Content block: the block {id} ({keyname}) is ignored: '.($root ? 'the first level of an area is a container.' : 'a container is only at the first level of an area.'), ['id' => $component->getId(), 'keyname' => $editorComponent->getKeyname()]);

    return false;
  }

  /**
   * children
   * The blocks of a container and the slots of a layout block.
   *
   * @param ComponentInterface       $component
   * @param EditorComponentInterface $editorComponent
   * @param LoadedComponents         $loaded
   * @param int                      $layoutDepth
   * @param bool                     $includeDisabled
   *
   * @return array{0: list<Block>, 1: array<string, list<Block>>}|null null for a layout block too deep
   */
  private function children(ComponentInterface $component, EditorComponentInterface $editorComponent, LoadedComponents $loaded, int $layoutDepth, bool $includeDisabled): ?array
  {
    if ($editorComponent->isLayout())
    {
      $slots = $this->slots($component, $editorComponent, $loaded, $layoutDepth, $includeDisabled);

      return null !== $slots ? [[], $slots] : null;
    }
    $blocks = [];
    if ($editorComponent->getIsContainer())
    {
      foreach ($loaded->children($component->getId()) as $child)
      {
        if (null === $child->getSlot() && null !== ($block = $this->block($child, $loaded, $layoutDepth, false, $includeDisabled)))
        {
          $blocks[] = $block;
        }
      }
    }

    return [$blocks, []];
  }

  /**
   * slots
   * The blocks of the declared slots of a layout block.
   *
   * @param ComponentInterface       $component
   * @param EditorComponentInterface $editorComponent
   * @param LoadedComponents         $loaded
   * @param int                      $layoutDepth     number of layout blocks above the layout block
   * @param bool                     $includeDisabled
   *
   * @return array<string, list<Block>>|null null when the layout block is deeper than layout_max_depth
   */
  private function slots(ComponentInterface $component, EditorComponentInterface $editorComponent, LoadedComponents $loaded, int $layoutDepth, bool $includeDisabled): ?array
  {
    if ($layoutDepth + 1 > $this->layoutMaxDepth)
    {
      $this->logger?->notice('Content block: the layout block {id} is ignored: deeper than austral_content_block.layout_max_depth ({max}).', ['id' => $component->getId(), 'max' => $this->layoutMaxDepth]);

      return null;
    }
    $slots = array_fill_keys(array_map('strval', array_keys($editorComponent->getSlots())), []);
    foreach ($loaded->children($component->getId()) as $child)
    {
      $slot = $child->getSlot();
      if (null !== $slot && \array_key_exists($slot, $slots) && null !== ($block = $this->block($child, $loaded, $layoutDepth + 1, false, $includeDisabled)))
      {
        $slots[$slot][] = $block;
      }
    }

    return $slots;
  }

  /**
   * editorBlock
   * The Block of a container, a layout block or a block: variant, values, styles.
   *
   * @param ComponentInterface         $component
   * @param EditorComponentInterface   $editorComponent
   * @param LoadedComponents           $loaded
   * @param list<Block>                $blocks
   * @param array<string, list<Block>> $slots
   *
   * @return Block
   */
  private function editorBlock(ComponentInterface $component, EditorComponentInterface $editorComponent, LoadedComponents $loaded, array $blocks, array $slots): Block
  {
    $variant = $component->getVariant();
    if (null === $variant || !\array_key_exists($variant, $editorComponent->getVariants()))
    {
      $variant = $editorComponent->getDefaultVariant();
    }
    [$values, $dynamic] = $this->values($editorComponent, $loaded->values($component->getId()), $variant);
    $style = $this->styleResolver->resolve($component, $editorComponent);

    return new Block(
      id: $component->getId(),
      type: $editorComponent->getIsContainer() ? Block::TYPE_CONTAINER : ($editorComponent->isLayout() ? Block::TYPE_LAYOUT : Block::TYPE_BLOCK),
      keyname: $editorComponent->getKeyname(),
      name: $editorComponent->getName(),
      category: $editorComponent->getCategory(),
      templates: $editorComponent->getTemplates(),
      variant: $variant,
      values: $values,
      styles: $style['styles'],
      classes: $style['classes'],
      anchor: LinkFactory::anchor($component->getAnchor()),
      cssClass: $this->cssClass($component->getCssClass()),
      blocks: $blocks,
      slots: $slots,
      dataProvider: $editorComponent->getDataProvider(),
      renderCache: $editorComponent->getRenderCache(),
      dynamic: $dynamic || null !== $editorComponent->getDataProvider(),
      editorComponentId: $editorComponent->getId(),
      owner: "{$component->getObjectClassname()}:{$component->getObjectId()}",
      jsonLdRoles: $this->jsonLdRoles($editorComponent),
    );
  }

  /**
   * jsonLdRoles
   * The roles JSON-LD of the fields of a component by path of their keynames ("questions.question" for a field of the
   * list "questions"), sorted by path; a field without keyname (or below a field without keyname) is left out.
   *
   * @param EditorComponentInterface $editorComponent
   *
   * @return array<string, string>
   */
  private function jsonLdRoles(EditorComponentInterface $editorComponent): array
  {
    $roles = [];
    foreach ($editorComponent->getFields() as $field)
    {
      $role = $field->getJsonLdRole();
      if (null === $role || '' === $role)
      {
        continue;
      }
      $path = [];
      // The depth of the tree of the fields is bounded (admin): the loop stops on a cycle stored by mistake
      for ($level = $field; null !== $level && \count($path) <= self::JSON_LD_MAX_DEPTH; $level = $level->getParent())
      {
        $keyname = (string) $level->getKeyname();
        if ('' === $keyname)
        {
          continue 2;
        }
        array_unshift($path, $keyname);
      }
      if (null === $level)
      {
        $roles[implode('.', $path)] = $role;
      }
    }
    ksort($roles);

    return $roles;
  }

  /**
   * placedLibrary
   * A library placed in a container or a slot: its content when it is loaded and accessible in the content.
   *
   * @param ComponentInterface $component
   * @param LibraryInterface   $library
   * @param LoadedComponents   $loaded
   *
   * @return Block|null
   */
  private function placedLibrary(ComponentInterface $component, LibraryInterface $library, LoadedComponents $loaded): ?Block
  {
    $content = $loaded->isSkipped("{$component->getObjectClassname()}:{$component->getObjectId()}", $library->getId()) ? null : $loaded->library($library->getId());
    if (!$library->getAccessibleInContent() || null === $content)
    {
      $this->logger?->notice('Content block: the library {keyname} placed in the block {id} is ignored (not accessible in the content, disabled, without translation or placed in itself).', ['id' => $component->getId(), 'keyname' => $library->getKeyname()]);

      return null;
    }

    return $this->libraryBlock($library, $content['name'], $content['blocks'], $component);
  }

  /**
   * values
   * The values of a block by keyname of the fields, and whether one of its field types is dynamic.
   *
   * @param EditorComponentInterface                                                                 $editorComponent
   * @param list<array{value: ComponentValueInterface, parentId: string|null, fieldId: string|null}> $rows
   * @param string|null                                                                              $variant
   *
   * @return array{0: array<string, mixed>, 1: bool}
   */
  private function values(EditorComponentInterface $editorComponent, array $rows, ?string $variant): array
  {
    // Fields by parent field ("" for the first level), sorted by position
    $fields = [];
    foreach ($editorComponent->getFields() as $field)
    {
      $fields[$field->getParent()?->getId() ?? ''][] = $field;
    }
    foreach ($fields as &$children)
    {
      usort($children, static fn (EditorComponentTypeInterface $a, EditorComponentTypeInterface $b): int => [$a->getPosition(), $a->getId()] <=> [$b->getPosition(), $b->getId()]);
    }
    unset($children);

    // Values by parent value ("" for the first level), row and field
    $values = [];
    foreach ($rows as $row)
    {
      if (null !== $row['fieldId'])
      {
        $values[$row['parentId'] ?? ''][$row['value']->getRow()][$row['fieldId']][] = $row['value'];
      }
    }

    $dynamic = false;
    $resolved = $this->fields($fields, $values, '', $values[''][0] ?? [], $variant, $dynamic);

    return [$resolved, $dynamic];
  }

  /**
   * fields
   * The values of the fields of a level (first level, or a row of a list or a group).
   *
   * @param array<string, list<EditorComponentTypeInterface>>                       $fields      fields by parent field
   * @param array<string, array<int, array<string, list<ComponentValueInterface>>>> $values      values by parent value, row and field
   * @param string                                                                  $parentField id of the parent field, "" for the first level
   * @param array<string, list<ComponentValueInterface>>                            $level       values of the level by field
   * @param string|null                                                             $variant
   * @param bool                                                                    $dynamic     set to true when a field type is dynamic
   *
   * @return array<string, mixed>
   */
  private function fields(array $fields, array $values, string $parentField, array $level, ?string $variant, bool &$dynamic): array
  {
    $resolved = [];
    foreach ($fields[$parentField] ?? [] as $field)
    {
      $keyname = $field->getKeyname();
      if (null === $keyname || '' === $keyname || \array_key_exists($keyname, $resolved))
      {
        continue;
      }
      // A field hidden by the variant of the block, or of an unknown type: its key exists (strict_variables), null
      $type = $field->isVisibleInVariant($variant) ? $this->fieldType($field) : null;
      if (null !== $type && !$type->hasValue())
      {
        continue;
      }
      $dynamic = $dynamic || (null !== $type && $type->isDynamic());
      $resolved[$keyname] = null !== $type ? $this->fieldValue($type, $field, $fields, $values, $level, $variant, $dynamic) : null;
    }

    return $resolved;
  }

  /**
   * fieldType
   * The type of a field, null (logged) when it is unknown.
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return FieldTypeInterface|null
   */
  private function fieldType(EditorComponentTypeInterface $field): ?FieldTypeInterface
  {
    try
    {
      return $this->fieldTypes->get((string) $field->getType());
    }
    catch (\InvalidArgumentException $exception)
    {
      $this->logger?->error('Content block: the field {keyname} has no value: {message}', ['keyname' => $field->getKeyname(), 'message' => $exception->getMessage()]);

      return null;
    }
  }

  /**
   * fieldValue
   * The value of a field resolved by its type, null (logged) when its options are not valid.
   *
   * @param FieldTypeInterface                                                      $type
   * @param EditorComponentTypeInterface                                            $field
   * @param array<string, list<EditorComponentTypeInterface>>                       $fields
   * @param array<string, array<int, array<string, list<ComponentValueInterface>>>> $values
   * @param array<string, list<ComponentValueInterface>>                            $level
   * @param string|null                                                             $variant
   * @param bool                                                                    $dynamic
   *
   * @return mixed
   */
  private function fieldValue(FieldTypeInterface $type, EditorComponentTypeInterface $field, array $fields, array $values, array $level, ?string $variant, bool &$dynamic): mixed
  {
    try
    {
      $options = $this->fieldTypes->resolveOptions($type, $field);
    }
    catch (\Throwable $exception)
    {
      $this->logger?->error('Content block: the options of the field {keyname} are not valid, it has no value: {message}', ['keyname' => $field->getKeyname(), 'message' => $exception->getMessage()]);

      return null;
    }
    $fieldId = $field->getId();
    $rows = function (ComponentValueInterface $value) use ($fields, $values, $fieldId, $variant, &$dynamic): array {
      $valueRows = $values[$value->getId()] ?? [];
      ksort($valueRows);
      $resolved = [];
      foreach ($valueRows as $row)
      {
        $resolved[] = $this->fields($fields, $values, $fieldId, $row, $variant, $dynamic);
      }

      return $resolved;
    };

    return $type->resolve($level[$fieldId][0] ?? null, new FieldContext($field, $options, $variant, $rows));
  }

  /**
   * cssClass
   * The classes of a free CSS class that are valid class names, separated by a space; null without.
   *
   * @param string|null $cssClass
   *
   * @return string|null
   */
  private function cssClass(?string $cssClass): ?string
  {
    $classes = array_filter(preg_split('/\s+/', trim((string) $cssClass)) ?: [], static fn (string $class): bool => 1 === preg_match(self::CSS_CLASS_PATTERN, $class));

    return [] === $classes ? null : implode(' ', array_unique($classes));
  }
}
