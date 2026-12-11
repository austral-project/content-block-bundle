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

namespace Austral\ContentBlockBundle\Bridge\Admin\Usage;

use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\Contracts\Translate\TranslateChildInterface;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Austral Usage Finder.
 *
 * Where the EditorComponents and the Libraries are used, for the admin, in grouped queries:
 * - the number of blocks of every EditorComponent (column "used by" of the list, one query);
 * - the owners of the blocks of one EditorComponent or Library: name, area, number of blocks and the URL of its edit
 *   page when the user can edit it (one query for the blocks, one query by class of owner);
 * - the number of values of each field of an EditorComponent (warning before a field is deleted, one query).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class UsageFinder
{
  /**
   * Most owners listed.
   */
  public const int MAX_OWNERS = 200;

  /**
   * UsageFinder constructor
   *
   * @param EntityManagerInterface $entityManager
   * @param ModuleRegistry         $modules
   * @param ModuleAccess           $moduleAccess
   * @param AdminUrlGenerator      $urls
   * @param LoggerInterface|null   $logger
   */
  public function __construct(
    private readonly EntityManagerInterface $entityManager,
    private readonly ModuleRegistry $modules,
    private readonly ModuleAccess $moduleAccess,
    private readonly AdminUrlGenerator $urls,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * countsByEditorComponent
   * The number of blocks by id of EditorComponent.
   *
   * @return array<string, int>
   */
  public function countsByEditorComponent(): array
  {
    $rows = $this->entityManager->createQueryBuilder()
      ->select('IDENTITY(component.editorComponent) AS id', 'COUNT(component.id) AS total')
      ->from($this->entityManager->getClassMetadata(ComponentInterface::class)->getName(), 'component')
      ->where('component.editorComponent IS NOT NULL')
      ->groupBy('component.editorComponent')
      ->getQuery()
      ->getArrayResult();
    $counts = [];
    foreach ($rows as $row)
    {
      $counts[(string) $row['id']] = (int) $row['total'];
    }

    return $counts;
  }

  /**
   * valuesByField
   * The number of values of each field of an EditorComponent, by id of field.
   *
   * @param EditorComponentInterface $editorComponent
   *
   * @return array<string, int>
   */
  public function valuesByField(EditorComponentInterface $editorComponent): array
  {
    $ids = array_map(static fn (object $field): string => (string) $field->getId(), $editorComponent->getFields()->toArray());
    if ([] === $ids)
    {
      return [];
    }
    $rows = $this->entityManager->createQueryBuilder()
      ->select('IDENTITY(value.editorComponentType) AS id', 'COUNT(value.id) AS total')
      ->from($this->entityManager->getClassMetadata(ComponentValueInterface::class)->getName(), 'value')
      ->where('IDENTITY(value.editorComponentType) IN (:ids)')
      ->setParameter('ids', array_values($ids))
      ->groupBy('value.editorComponentType')
      ->getQuery()
      ->getArrayResult();
    $counts = [];
    foreach ($rows as $row)
    {
      $counts[(string) $row['id']] = (int) $row['total'];
    }

    return $counts;
  }

  /**
   * owners
   * The owners of the blocks of an EditorComponent or a Library.
   *
   * @param EditorComponentInterface|LibraryInterface $model
   *
   * @return list<array{name: string, area: string, count: int, url: string|null}>
   */
  public function owners(EditorComponentInterface|LibraryInterface $model): array
  {
    $property = $model instanceof LibraryInterface ? 'library' : 'editorComponent';
    $rows = $this->entityManager->createQueryBuilder()
      ->select('component.objectClassname AS classname', 'component.objectId AS id', 'component.area AS area', 'COUNT(component.id) AS total')
      ->from($this->entityManager->getClassMetadata(ComponentInterface::class)->getName(), 'component')
      ->where("IDENTITY(component.{$property}) = :model")
      ->setParameter('model', $model->getId())
      ->groupBy('component.objectClassname', 'component.objectId', 'component.area')
      ->orderBy('component.objectClassname', 'ASC')
      ->setMaxResults(self::MAX_OWNERS)
      ->getQuery()
      ->getArrayResult();
    $ids = [];
    foreach ($rows as $row)
    {
      $ids[(string) $row['classname']][] = (string) $row['id'];
    }
    $owners = $this->loadOwners($ids);
    $usages = [];
    foreach ($rows as $row)
    {
      $owner = $owners[(string) $row['classname']][(string) $row['id']] ?? null;
      $usages[] = [
        'name' => null !== $owner ? self::name($owner) : "{$row['classname']} {$row['id']}",
        'area' => (string) $row['area'],
        'count' => (int) $row['total'],
        'url' => null !== $owner ? $this->editUrl($owner) : null,
      ];
    }

    return $usages;
  }

  /**
   * loadOwners
   * The owners by short classname and id: one query by class.
   *
   * @param array<string, list<string>> $ids ids by short classname
   *
   * @return array<string, array<string, object>>
   */
  private function loadOwners(array $ids): array
  {
    $classes = [];
    foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata)
    {
      if (!$metadata->isMappedSuperclass)
      {
        $classes[$metadata->getReflectionClass()->getShortName()] ??= $metadata->getName();
      }
    }
    $owners = [];
    foreach ($ids as $shortName => $classIds)
    {
      if (!isset($classes[$shortName]))
      {
        continue;
      }
      try
      {
        foreach ($this->entityManager->getRepository($classes[$shortName])->findBy(['id' => $classIds]) as $owner)
        {
          if (method_exists($owner, 'getId'))
          {
            $owners[$shortName][(string) $owner->getId()] = $owner;
          }
        }
      }
      catch (\Throwable $exception)
      {
        $this->logger?->warning('Content block: the owners {class} cannot be loaded: {message}', ['class' => $classes[$shortName], 'message' => $exception->getMessage()]);
      }
    }

    return $owners;
  }

  /**
   * editUrl
   * The edit page of an owner (of the master of a translation) in the first module the user can edit it in.
   *
   * @param object $owner
   *
   * @return string|null
   */
  private function editUrl(object $owner): ?string
  {
    $entity = $owner instanceof TranslateChildInterface ? $owner->getMaster() : $owner;
    if (!method_exists($entity, 'getId'))
    {
      return null;
    }
    foreach ($this->modules->findByEntity($entity) as $definition)
    {
      if (!$definition->hasVariants() && $this->moduleAccess->isGranted($definition, ModuleAction::EDIT))
      {
        try
        {
          return $this->urls->definition($definition, ModuleAction::EDIT, ['id' => (string) $entity->getId()]);
        }
        catch (\Throwable)
        {
          return null;
        }
      }
    }

    return null;
  }

  /**
   * name
   *
   * @param object $owner
   *
   * @return string
   */
  private static function name(object $owner): string
  {
    $entity = $owner instanceof TranslateChildInterface ? $owner->getMaster() : $owner;

    return $entity instanceof \Stringable ? (string) $entity : (method_exists($entity, 'getId') ? (string) $entity->getId() : $entity::class);
  }
}
