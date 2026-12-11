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
use Austral\CacheBundle\Cache\RenderCache;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\NavigationInterface;
use Austral\Contracts\Translate\TranslateChildInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\UnitOfWork;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral ContentBlock Cache Listener.
 *
 * Invalidates the cached trees and renders of the content blocks when the entities of the bundle are saved, by the tags
 * of ContentBlockCacheTags (onFlush notes them, postFlush invalidates them once the data is in the database):
 * - a Component, or a ComponentValue (through its Component): the tag of the owner of the block;
 * - an owner (ComponentsInterface: page, translation of a library or a navigation…): its owner tag; for a translation
 *   of a Library or a Navigation, also the tags of its master;
 * - an EditorComponent or one of its fields (EditorComponentType): the tag of the EditorComponent;
 * - a Library or a Navigation: its tag and the tag of its keyname (also the previous keyname when it changes);
 * - any translation (TranslateChildInterface): the entity tag of cache-bundle of its master, so that a render showing
 *   an object of a field "object" / "objects" (tagged with the entity of the master) follows its translations.
 * The entities of the fields "object" / "objects" themselves are invalidated by the EntityCacheListener of
 * cache-bundle (their entity tags). The other entities shown by a cached template (relations of an object) are not
 * followed. Deletions made outside Doctrine (DQL, SQL) are not seen: clear the cache (ContentBlockCache::clear()).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ContentBlockCacheListener implements ResetInterface
{
  /**
   * @var array<string, true> tags to invalidate after the flush
   */
  private array $tags = [];

  /**
   * ContentBlockCacheListener constructor
   *
   * @param RenderCache $renderCache
   */
  public function __construct(private readonly RenderCache $renderCache)
  {
  }

  /**
   * onFlush
   *
   * @param OnFlushEventArgs $args
   *
   * @return void
   */
  public function onFlush(OnFlushEventArgs $args): void
  {
    $unitOfWork = $args->getObjectManager()->getUnitOfWork();
    foreach ([$unitOfWork->getScheduledEntityInsertions(), $unitOfWork->getScheduledEntityUpdates(), $unitOfWork->getScheduledEntityDeletions()] as $entities)
    {
      foreach ($entities as $entity)
      {
        foreach ($this->tagsOf($entity, $unitOfWork) as $tag)
        {
          $this->tags[$tag] = true;
        }
      }
    }
  }

  /**
   * postFlush
   *
   * @param PostFlushEventArgs $args
   *
   * @return void
   */
  public function postFlush(PostFlushEventArgs $args): void
  {
    if ([] === $this->tags)
    {
      return;
    }
    $tags = array_keys($this->tags);
    $this->reset();
    $this->renderCache->invalidateTags($tags);
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->tags = [];
  }

  /**
   * tagsOf
   * The tags of an entity saved or deleted.
   *
   * @param object     $entity
   * @param UnitOfWork $unitOfWork
   *
   * @return list<string>
   */
  private function tagsOf(object $entity, UnitOfWork $unitOfWork): array
  {
    $tags = [];
    if ($entity instanceof TranslateChildInterface)
    {
      $tags[] = CacheTag::ofEntity($entity->getMaster());
    }
    $component = $entity instanceof ComponentValueInterface ? self::componentOf($entity) : $entity;
    if ($component instanceof ComponentInterface && null !== $component->getObjectClassname() && null !== $component->getObjectId())
    {
      $tags[] = ContentBlockCacheTags::owner($component->getObjectClassname(), $component->getObjectId());
    }
    if ($entity instanceof ComponentsInterface)
    {
      $tags[] = ContentBlockCacheTags::owner($entity->getClassname(), $entity->getId());
      if ($entity instanceof TranslateChildInterface)
      {
        array_push($tags, ...$this->tagsOf($entity->getMaster(), $unitOfWork));
      }
    }
    $editorComponent = $entity instanceof EditorComponentTypeInterface ? $entity->getEditorComponent() : $entity;
    if ($editorComponent instanceof EditorComponentInterface)
    {
      $tags[] = ContentBlockCacheTags::editorComponent($editorComponent->getId());
    }
    if ($entity instanceof LibraryInterface || $entity instanceof NavigationInterface)
    {
      $type = $entity instanceof LibraryInterface ? 'library' : 'navigation';
      $tags[] = ContentBlockCacheTags::library($entity->getId());
      $keynames = [$entity->getKeyname(), $unitOfWork->getEntityChangeSet($entity)['keyname'][0] ?? null];
      foreach (array_unique(array_filter($keynames, \is_string(...))) as $keyname)
      {
        $tags[] = ContentBlockCacheTags::keyname($type, $keyname);
      }
    }

    return $tags;
  }

  /**
   * componentOf
   * The block of a value, null when it is not attached.
   *
   * @param ComponentValueInterface $value
   *
   * @return ComponentInterface|null
   */
  private static function componentOf(ComponentValueInterface $value): ?ComponentInterface
  {
    try
    {
      return $value->getComponent();
    }
    catch (\LogicException)
    {
      return null;
    }
  }
}
