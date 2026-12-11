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

namespace Austral\ContentBlockBundle\Listener;

use Austral\ContentBlockBundle\Attribute\ContentBlockTarget;
use Austral\ContentBlockBundle\Mapping\ContentBlockTargetMapping;
use Austral\EntityBundle\Event\EntityMappingEvent;
use Austral\EntityBundle\Mapping\EntityMapping;

/**
 * Austral EntityMapping Listener.
 *
 * Reads the attribute ContentBlockTarget of the entities when entity-bundle builds its mapping (once): it is kept in
 * the mapping of the entity (ContentBlockTargetMapping), read by ContentBlockTargets.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class EntityMappingListener
{
  /**
   * mapping
   *
   * @param EntityMappingEvent<object> $event
   *
   * @return void
   */
  public function mapping(EntityMappingEvent $event): void
  {
    foreach ($event->getEntitiesAttributes()->all() as $entityAttributes)
    {
      $target = $entityAttributes->getClassAttributes()[ContentBlockTarget::class] ?? null;
      if (!$target instanceof ContentBlockTarget)
      {
        continue;
      }
      $classname = $entityAttributes->getClassname();
      $entityMapping = $event->getMapping()->getEntityMapping($classname) ?? new EntityMapping($classname, $entityAttributes->getSlugger());
      $entityMapping->addEntityClassMapping(new ContentBlockTargetMapping($target));
      $event->getMapping()->addEntityMapping($classname, $entityMapping);
    }
  }
}
