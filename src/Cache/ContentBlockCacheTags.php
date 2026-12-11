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

namespace Austral\ContentBlockBundle\Cache;

use Austral\CacheBundle\Cache\CacheTag;
use Austral\ContentBlockBundle\Target\ContentBlockTargets;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\ContentBlockBundle\Value\ObjectRef;

/**
 * Austral ContentBlock Cache Tags.
 *
 * The tags of the cached trees and renders of the content blocks, invalidated by ContentBlockCacheListener when the
 * entities of the bundle are saved:
 * - owner:            "austral.content_block.owner.<short classname>.<id>": its blocks and their values changed (a
 *                     Component, a ComponentValue, the owner itself), also the owners of the content of the libraries
 *                     and navigations of the tree;
 * - editor component: "austral.content_block.editor_component.<id>": the EditorComponent or one of its fields changed;
 * - library:          "austral.content_block.library.<id>": a Library or a Navigation (or its translations) changed;
 * - keyname:          "austral.content_block.keyname.<library|navigation>.<keyname>": a library or navigation with
 *                     this keyname was created, changed or deleted (austral_library / austral_navigation);
 * - objects of the fields "object" / "objects" of a render: the tag of the entity of cache-bundle
 *   (austral.entity.<class>.<id>), invalidated by its EntityCacheListener. The internal links are placeholders
 *   resolved after the cache: their entities are not tags.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ContentBlockCacheTags
{
  /**
   * Prefix of the tags of the bundle.
   */
  public const string PREFIX = 'austral.content_block.';

  /**
   * ContentBlockCacheTags constructor
   *
   * @param ContentBlockTargets $targets classes of the objects of the fields "object" / "objects"
   */
  public function __construct(private readonly ContentBlockTargets $targets)
  {
  }

  /**
   * owner
   *
   * @param string $ownerClass short classname of the owner (Component::objectClassname)
   * @param string $ownerId
   *
   * @return string
   */
  public static function owner(string $ownerClass, string $ownerId): string
  {
    return self::tag('owner', $ownerClass, $ownerId);
  }

  /**
   * ownerKey
   * The tag of an owner given by its key "<short classname>:<id>".
   *
   * @param string $ownerKey
   *
   * @return string
   */
  public static function ownerKey(string $ownerKey): string
  {
    [$class, $id] = array_pad(explode(':', $ownerKey, 2), 2, '');

    return self::owner($class, $id);
  }

  /**
   * editorComponent
   *
   * @param string $editorComponentId
   *
   * @return string
   */
  public static function editorComponent(string $editorComponentId): string
  {
    return self::tag('editor_component', $editorComponentId);
  }

  /**
   * library
   * The tag of a Library or a Navigation.
   *
   * @param string $libraryId
   *
   * @return string
   */
  public static function library(string $libraryId): string
  {
    return self::tag('library', $libraryId);
  }

  /**
   * keyname
   *
   * @param string $type    "library" or "navigation"
   * @param string $keyname
   *
   * @return string
   */
  public static function keyname(string $type, string $keyname): string
  {
    return self::tag('keyname', $type, $keyname);
  }

  /**
   * forBlocks
   * The tags of blocks and of the blocks they contain: owners, EditorComponents, libraries and navigations.
   *
   * @param iterable<Block> $blocks
   *
   * @return list<string>
   */
  public function forBlocks(iterable $blocks): array
  {
    $tags = [];
    foreach ($blocks as $block)
    {
      if (null !== $block->owner)
      {
        $tags[] = self::ownerKey($block->owner);
      }
      if (null !== $block->editorComponentId)
      {
        $tags[] = self::editorComponent($block->editorComponentId);
      }
      if (null !== $block->libraryId)
      {
        $tags[] = self::library($block->libraryId);
      }
      array_push($tags, ...$this->forBlocks($block->getChildren()));
    }

    return array_values(array_unique($tags));
  }

  /**
   * forRender
   * The tags of the HTML of a block: the ones of its blocks and the entities of its fields "object" / "objects".
   *
   * @param Block $block
   *
   * @return list<string>
   */
  public function forRender(Block $block): array
  {
    return array_values(array_unique([...$this->forBlocks([$block]), ...$this->forObjects([$block])]));
  }

  /**
   * forObjects
   * The tags of cache-bundle of the entities of the fields "object" / "objects" of blocks (targets only).
   *
   * @param iterable<Block> $blocks
   *
   * @return list<string>
   */
  private function forObjects(iterable $blocks): array
  {
    $tags = [];
    foreach ($blocks as $block)
    {
      array_push($tags, ...$this->forValues($block->values), ...$this->forObjects($block->getChildren()));
    }

    return $tags;
  }

  /**
   * forValues
   *
   * @param array<array-key, mixed> $values
   *
   * @return list<string>
   */
  private function forValues(array $values): array
  {
    $tags = [];
    foreach ($values as $value)
    {
      if ($value instanceof ObjectRef && null !== ($target = $this->targets->forObject($value->class)))
      {
        $tags[] = CacheTag::forClassAndId($target->class, $value->id);
      }
      elseif (\is_array($value))
      {
        array_push($tags, ...$this->forValues($value));
      }
    }

    return $tags;
  }

  /**
   * tag
   *
   * @param string $type
   * @param string ...$parts
   *
   * @return string
   */
  private static function tag(string $type, string ...$parts): string
  {
    return self::PREFIX.$type.'.'.implode('.', array_map(CacheTag::sanitize(...), $parts));
  }
}
