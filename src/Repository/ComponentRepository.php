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

namespace Austral\ContentBlockBundle\Repository;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\EntityBundle\Repository\EntityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * Austral Component Repository.
 *
 * @extends EntityRepository<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ComponentRepository extends EntityRepository
{
  /**
   * of
   * The repository of the Component class of the application, a ComponentRepository when it uses another one.
   *
   * @param EntityManagerInterface $entityManager
   *
   * @return self
   */
  public static function of(EntityManagerInterface $entityManager): self
  {
    $metadata = $entityManager->getClassMetadata(ComponentInterface::class);
    $repository = $entityManager->getRepository($metadata->getName());

    return $repository instanceof self ? $repository : new self($entityManager, $metadata);
  }

  /**
   * findForOwners
   * The blocks of several owners (one query, whatever their number and depth): each block with its EditorComponent
   * and all its fields, its Library, and the id of its parent block. Sorted by position. The translations of the
   * libraries are read apart, only when libraries are placed (LibraryRepository::loadTranslates()): one collection
   * fetched by query.
   *
   * @param list<array{0: string, 1: string}> $owners          short classname and id of each owner
   * @param list<string>|null                 $areas           null: every area
   * @param bool                              $includeDisabled true to include the disabled blocks (preview of the admin)
   *
   * @return list<array{component: ComponentInterface, parentId: string|null}>
   */
  public function findForOwners(array $owners, ?array $areas = null, bool $includeDisabled = false): array
  {
    if ([] === $owners || [] === $areas)
    {
      return [];
    }
    $queryBuilder = $this->getEntityManager()->createQueryBuilder()
      ->select('component', 'editorComponent', 'field', 'library', 'IDENTITY(component.parent) AS parentId')
      ->from($this->getEntityName(), 'component')
      ->leftJoin('component.editorComponent', 'editorComponent')
      ->leftJoin('editorComponent.fields', 'field')
      ->leftJoin('component.library', 'library')
      ->orderBy('component.position', 'ASC')
      ->addOrderBy('component.id', 'ASC');
    self::whereOwners($queryBuilder, $owners, $areas, $includeDisabled);

    $rows = [];
    foreach ($queryBuilder->getQuery()->getResult() as $row)
    {
      if (\is_array($row) && ($row[0] ?? null) instanceof ComponentInterface)
      {
        $rows[$row[0]->getId()] = ['component' => $row[0], 'parentId' => isset($row['parentId']) ? (string) $row['parentId'] : null];
      }
    }

    return array_values($rows);
  }

  /**
   * whereOwners
   * The conditions of findForOwners(): the owners, the areas, the enabled blocks.
   *
   * @param QueryBuilder                      $queryBuilder
   * @param list<array{0: string, 1: string}> $owners
   * @param list<string>|null                 $areas
   * @param bool                              $includeDisabled
   *
   * @return void
   */
  private static function whereOwners(QueryBuilder $queryBuilder, array $owners, ?array $areas, bool $includeDisabled): void
  {
    $conditions = [];
    foreach ($owners as $index => [$classname, $id])
    {
      $conditions[] = "(component.objectClassname = :classname{$index} AND component.objectId = :id{$index})";
      $queryBuilder->setParameter("classname{$index}", $classname)->setParameter("id{$index}", $id);
    }
    $queryBuilder->andWhere(implode(' OR ', $conditions));
    if (null !== $areas)
    {
      $queryBuilder->andWhere('component.area IN (:areas)')->setParameter('areas', $areas);
    }
    if (!$includeDisabled)
    {
      $queryBuilder->andWhere('component.isEnabled = :enabled')->setParameter('enabled', true);
    }
  }

  /**
   * countByEditorComponent
   * Number of blocks of an EditorComponent, on every owner.
   *
   * @param string $editorComponentId
   *
   * @return int
   */
  public function countByEditorComponent(string $editorComponentId): int
  {
    return (int) $this->getEntityManager()->createQueryBuilder()
      ->select('COUNT(component.id)')
      ->from($this->getEntityName(), 'component')
      ->where('IDENTITY(component.editorComponent) = :editorComponentId')
      ->setParameter('editorComponentId', $editorComponentId)
      ->getQuery()
      ->getSingleScalarResult();
  }

  /**
   * countByLibrary
   * Number of blocks placing a Library, on every owner.
   *
   * @param string $libraryId
   *
   * @return int
   */
  public function countByLibrary(string $libraryId): int
  {
    return (int) $this->getEntityManager()->createQueryBuilder()
      ->select('COUNT(component.id)')
      ->from($this->getEntityName(), 'component')
      ->where('IDENTITY(component.library) = :libraryId')
      ->setParameter('libraryId', $libraryId)
      ->getQuery()
      ->getSingleScalarResult();
  }

  /**
   * deleteByOwner
   * Deletes the blocks of an owner and their values, without loading them (two DELETE queries).
   *
   * @param string $objectClassname short classname of the owner
   * @param string $objectId
   *
   * @return int number of blocks deleted
   */
  public function deleteByOwner(string $objectClassname, string $objectId): int
  {
    $entityManager = $this->getEntityManager();
    $entityManager->createQuery(\sprintf(
      'DELETE FROM %s value WHERE value.component IN (SELECT component.id FROM %s component WHERE component.objectClassname = :objectClassname AND component.objectId = :objectId)',
      $entityManager->getClassMetadata(ComponentValueInterface::class)->getName(),
      $this->getEntityName(),
    ))
      ->setParameter('objectClassname', $objectClassname)
      ->setParameter('objectId', $objectId)
      ->execute();

    $deleted = $entityManager->createQuery(\sprintf(
      'DELETE FROM %s component WHERE component.objectClassname = :objectClassname AND component.objectId = :objectId',
      $this->getEntityName(),
    ))
      ->setParameter('objectClassname', $objectClassname)
      ->setParameter('objectId', $objectId)
      ->execute();

    return \is_int($deleted) ? $deleted : 0;
  }
}
