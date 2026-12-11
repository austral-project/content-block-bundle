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

namespace Austral\ContentBlockBundle\Loader;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\ContentBlockBundle\Tree\Block;

/**
 * Austral Loaded Components.
 *
 * The blocks and values read by the ComponentLoader (two queries), indexed for the TreeBuilder: blocks by owner and
 * area, children by parent, values by block, the content of the libraries placed in the blocks. Internal: used during
 * one load, never kept.
 *
 * @internal
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class LoadedComponents
{
  /**
   * @var array<string, list<ComponentInterface>> blocks of the first level by key "<owner key>|<area>"
   */
  private array $roots = [];

  /**
   * @var array<string, list<ComponentInterface>> blocks by id of their parent block
   */
  private array $children = [];

  /**
   * @var array<string, list<array{value: ComponentValueInterface, parentId: string|null, fieldId: string|null}>> values by block id
   */
  private array $values = [];

  /**
   * @var array<string, array{library: LibraryInterface, name: string|null, blocks: list<Block>}> content of the libraries by id
   */
  private array $libraries = [];

  /**
   * @var array<string, true> placements skipped (a library in itself), by "<owner key>|<library id>"
   */
  private array $skipped = [];

  /**
   * LoadedComponents constructor
   *
   * @param list<array{component: ComponentInterface, parentId: string|null}>                                             $components
   * @param list<array{value: ComponentValueInterface, componentId: string, parentId: string|null, fieldId: string|null}> $values
   */
  public function __construct(array $components = [], array $values = [])
  {
    $ids = [];
    foreach ($components as $row)
    {
      $ids[$row['component']->getId()] = true;
    }
    foreach ($components as $row)
    {
      $component = $row['component'];
      $parentId = $row['parentId'];
      if (null === $parentId)
      {
        $this->roots[self::areaKey((string) $component->getObjectClassname(), (string) $component->getObjectId(), $component->getArea())][] = $component;
      }
      elseif (isset($ids[$parentId]))
      {
        // A block whose parent is not loaded (disabled, other area) is not rendered
        $this->children[$parentId][] = $component;
      }
    }
    foreach ($values as $row)
    {
      $this->values[$row['componentId']][] = ['value' => $row['value'], 'parentId' => $row['parentId'], 'fieldId' => $row['fieldId']];
    }
  }

  /**
   * areaKey
   *
   * @param string $ownerClass
   * @param string $ownerId
   * @param string $area
   *
   * @return string
   */
  public static function areaKey(string $ownerClass, string $ownerId, string $area): string
  {
    return "{$ownerClass}:{$ownerId}|{$area}";
  }

  /**
   * roots
   * Blocks of the first level of an area of an owner, sorted by position.
   *
   * @param string $ownerClass
   * @param string $ownerId
   * @param string $area
   *
   * @return list<ComponentInterface>
   */
  public function roots(string $ownerClass, string $ownerId, string $area): array
  {
    return self::sorted($this->roots[self::areaKey($ownerClass, $ownerId, $area)] ?? []);
  }

  /**
   * areas
   * Areas of an owner that have blocks.
   *
   * @param string $ownerClass
   * @param string $ownerId
   *
   * @return list<string>
   */
  public function areas(string $ownerClass, string $ownerId): array
  {
    $prefix = "{$ownerClass}:{$ownerId}|";
    $areas = [];
    foreach (array_keys($this->roots) as $key)
    {
      if (str_starts_with($key, $prefix))
      {
        $areas[] = substr($key, \strlen($prefix));
      }
    }

    return $areas;
  }

  /**
   * children
   * Blocks of a container or a layout block, sorted by position.
   *
   * @param string $componentId
   *
   * @return list<ComponentInterface>
   */
  public function children(string $componentId): array
  {
    return self::sorted($this->children[$componentId] ?? []);
  }

  /**
   * values
   *
   * @param string $componentId
   *
   * @return list<array{value: ComponentValueInterface, parentId: string|null, fieldId: string|null}>
   */
  public function values(string $componentId): array
  {
    return $this->values[$componentId] ?? [];
  }

  /**
   * placedLibraries
   * The libraries placed in the loaded blocks, by key of the owner of the blocks ("<short classname>:<id>").
   *
   * @return array<string, array<string, LibraryInterface>>
   */
  public function placedLibraries(): array
  {
    $libraries = [];
    foreach ([...array_values($this->roots), ...array_values($this->children)] as $components)
    {
      foreach ($components as $component)
      {
        $library = $component->getLibrary();
        if (null !== $library)
        {
          $libraries["{$component->getObjectClassname()}:{$component->getObjectId()}"][$library->getId()] = $library;
        }
      }
    }

    return $libraries;
  }

  /**
   * setLibrary
   * The content of a library placed in the blocks.
   *
   * @param LibraryInterface $library
   * @param string|null      $name    name of its translation
   * @param list<Block>      $blocks
   *
   * @return void
   */
  public function setLibrary(LibraryInterface $library, ?string $name, array $blocks): void
  {
    $this->libraries[$library->getId()] = ['library' => $library, 'name' => $name, 'blocks' => $blocks];
  }

  /**
   * skip
   * A library placed by an owner in itself (directly or not): this placement is not rendered, the library may be
   * rendered by the other owners of the same level.
   *
   * @param string $ownerKey  "<short classname>:<id>"
   * @param string $libraryId
   *
   * @return void
   */
  public function skip(string $ownerKey, string $libraryId): void
  {
    $this->skipped["{$ownerKey}|{$libraryId}"] = true;
  }

  /**
   * isSkipped
   *
   * @param string $ownerKey
   * @param string $libraryId
   *
   * @return bool
   */
  public function isSkipped(string $ownerKey, string $libraryId): bool
  {
    return isset($this->skipped["{$ownerKey}|{$libraryId}"]);
  }

  /**
   * library
   *
   * @param string $libraryId
   *
   * @return array{library: LibraryInterface, name: string|null, blocks: list<Block>}|null null when the library is not loaded (loop, disabled)
   */
  public function library(string $libraryId): ?array
  {
    return $this->libraries[$libraryId] ?? null;
  }

  /**
   * sorted
   *
   * @param list<ComponentInterface> $components
   *
   * @return list<ComponentInterface>
   */
  private static function sorted(array $components): array
  {
    usort($components, static fn (ComponentInterface $a, ComponentInterface $b): int => [$a->getPosition(), $a->getId()] <=> [$b->getPosition(), $b->getId()]);

    return $components;
  }
}
