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

namespace Austral\ContentBlockBundle\Bridge\Domain;

use Austral\ContentBlockBundle\Entity\Interfaces\GuidelineInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\NavigationInterface;
use Austral\Contracts\Domain\FilterByDomainInterface;
use Austral\DomainBundle\Attribute\DomainFilter;
use Austral\EntityBundle\Event\EntityMappingEvent;

/**
 * Austral DomainFilter Listener (bridge of domain-bundle).
 *
 * The libraries, navigations and guidelines are multi-domain, as in 3.x: one by domain, with the same keyname, and
 * the ones without domain shared by all the domains. The entities of the bundle do not depend on domain-bundle:
 * this listener gives them the attribute DomainFilter before domain-bundle reads it (event
 * austral.event.entity.initialise.mapping, priority higher than the one of domain-bundle). An attribute written by
 * the application on its class is kept.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class DomainFilterListener
{
  /**
   * Interfaces of the entities filtered by domain.
   */
  public const array FILTERED_INTERFACES = [LibraryInterface::class, NavigationInterface::class, GuidelineInterface::class];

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
      $classname = $entityAttributes->getClassname();
      if (!self::isFiltered($classname) || \array_key_exists(DomainFilter::class, $entityAttributes->getClassAttributes()))
      {
        continue;
      }
      $domainFilter = new DomainFilter(autoDomainId: true, forAllDomainEnabled: true);
      $domainFilter->setKeyname($classname);
      $entityAttributes->addClassAttribute($domainFilter);
    }
  }

  /**
   * isFiltered
   *
   * @param string $classname
   *
   * @return bool
   */
  public static function isFiltered(string $classname): bool
  {
    if (!is_a($classname, FilterByDomainInterface::class, true))
    {
      return false;
    }
    foreach (self::FILTERED_INTERFACES as $interface)
    {
      if (is_a($classname, $interface, true))
      {
        return true;
      }
    }

    return false;
  }
}
