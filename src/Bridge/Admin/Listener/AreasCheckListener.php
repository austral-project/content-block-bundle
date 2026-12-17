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

namespace Austral\ContentBlockBundle\Bridge\Admin\Listener;

use Austral\AdminBundle\Configuration\ConfigurationCheck;
use Austral\AdminBundle\Event\ConfigurationCheckEvent;
use Austral\ContentBlockBundle\Area\AreaRegistry;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Placement\ParentContext;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Austral Areas Check Listener.
 *
 * Category "content_block" of the configuration page of the admin: the areas declared for each owner class
 * (austral_content_block.areas, "master" always), and a warning for each area that has blocks but is not declared
 * for the class of their owner (an area renamed or removed from the configuration: blocks no longer edited).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AreasCheckListener
{
  public const string CATEGORY = 'content_block';

  /**
   * AreasCheckListener constructor
   *
   * @param AreaRegistry           $areas
   * @param EntityManagerInterface $entityManager
   */
  public function __construct(
    private readonly AreaRegistry $areas,
    private readonly EntityManagerInterface $entityManager,
  ) {
  }

  /**
   * configurationCheck
   *
   * @param ConfigurationCheckEvent $event
   *
   * @return void
   */
  public function configurationCheck(ConfigurationCheckEvent $event): void
  {
    $event->add(new ConfigurationCheck(self::CATEGORY, 'areas.master', null, ComponentsInterface::DEFAULT_AREA, 'configuration.check.content_block.areas.master', null, false, 'configuration.check.content_block.areas.title'));
    foreach ($this->areas->owners() as $owner => $areas)
    {
      $event->add(new ConfigurationCheck(self::CATEGORY, "areas.{$owner}", ConfigurationCheck::STATUS_SUCCESS, $owner, null, $areas, false, 'configuration.check.content_block.areas.title'));
    }
    foreach ($this->usedAreas() as ['owner' => $owner, 'area' => $area, 'classes' => $classes])
    {
      if (!$this->areas->isDeclared($classes, $area))
      {
        $event->add(new ConfigurationCheck(self::CATEGORY, "undeclared.{$owner}.{$area}", ConfigurationCheck::STATUS_WARNING, "{$owner} · {$area}", 'configuration.check.content_block.areas.undeclared', null, false, 'configuration.check.content_block.areas.title'));
      }
    }
  }

  /**
   * usedAreas
   * The areas that have blocks, by owner class (one query), with the classes of an owner of each class (its class
   * and the class of its master).
   *
   * @return list<array{owner: string, area: string, classes: list<string>}>
   */
  private function usedAreas(): array
  {
    $rows = $this->entityManager->createQueryBuilder()
      ->select('component.objectClassname AS owner', 'component.area AS area', 'MIN(component.objectId) AS id')
      ->from($this->entityManager->getClassMetadata(ComponentInterface::class)->getName(), 'component')
      ->where('component.objectClassname IS NOT NULL')
      ->groupBy('component.objectClassname', 'component.area')
      ->getQuery()
      ->getArrayResult();
    $used = [];
    foreach ($rows as $row)
    {
      $owner = (string) $row['owner'];
      $area = (string) $row['area'];
      $object = $this->owner($owner, (string) $row['id']);
      $used[] = ['owner' => $owner, 'area' => $area, 'classes' => null !== $object ? ParentContext::forOwner($object, $area)->ownerClasses : [$owner]];
    }

    return $used;
  }

  /**
   * owner
   * An owner of a class by short classname, null when it does not exist.
   *
   * @param string $owner short classname
   * @param string $id
   *
   * @return ComponentsInterface|null
   */
  private function owner(string $owner, string $id): ?ComponentsInterface
  {
    foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata)
    {
      if (!$metadata->isMappedSuperclass && $metadata->getReflectionClass()->getShortName() === $owner && is_a($metadata->getName(), ComponentsInterface::class, true))
      {
        $object = $this->entityManager->find($metadata->getName(), $id);

        return $object instanceof ComponentsInterface ? $object : null;
      }
    }

    return null;
  }
}
