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

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\EntityBundle\Repository\EntityRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Austral ComponentValue Repository.
 *
 * @extends EntityRepository<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ComponentValueRepository extends EntityRepository
{
  /**
   * Maximum number of ids in one IN (…) of findForComponents(): more ids are read in several queries.
   */
  public const int CHUNK_SIZE = 1000;

  /**
   * of
   * The repository of the ComponentValue class of the application, a ComponentValueRepository when it uses another
   * one.
   *
   * @param EntityManagerInterface $entityManager
   *
   * @return self
   */
  public static function of(EntityManagerInterface $entityManager): self
  {
    $metadata = $entityManager->getClassMetadata(ComponentValueInterface::class);
    $repository = $entityManager->getRepository($metadata->getName());

    return $repository instanceof self ? $repository : new self($entityManager, $metadata);
  }

  /**
   * findForComponents
   * The values of blocks, rows of the lists and groups included (component_id is set on every value): one query by
   * CHUNK_SIZE blocks, with the id of the field and of the parent value of each value, sorted by row and position.
   *
   * @param list<string> $componentIds
   *
   * @return list<array{value: ComponentValueInterface, componentId: string, parentId: string|null, fieldId: string|null}>
   */
  public function findForComponents(array $componentIds): array
  {
    $rows = [];
    foreach (array_chunk(array_values(array_unique($componentIds)), self::CHUNK_SIZE) as $ids)
    {
      $result = $this->getEntityManager()->createQueryBuilder()
        ->select('value', 'IDENTITY(value.component) AS componentId', 'IDENTITY(value.parent) AS parentId', 'IDENTITY(value.editorComponentType) AS fieldId')
        ->from($this->getEntityName(), 'value')
        ->where('IDENTITY(value.component) IN (:componentIds)')
        ->setParameter('componentIds', $ids)
        ->orderBy('value.row', 'ASC')
        ->addOrderBy('value.position', 'ASC')
        ->addOrderBy('value.id', 'ASC')
        ->getQuery()
        ->getResult();
      foreach ($result as $row)
      {
        if (\is_array($row) && ($row[0] ?? null) instanceof ComponentValueInterface)
        {
          $rows[] = [
            'value' => $row[0],
            'componentId' => (string) $row['componentId'],
            'parentId' => isset($row['parentId']) ? (string) $row['parentId'] : null,
            'fieldId' => isset($row['fieldId']) ? (string) $row['fieldId'] : null,
          ];
        }
      }
    }

    return $rows;
  }

  /**
   * findWithFilesByOwner
   * The values of the blocks of an owner that have a file in one of the fields, in one query.
   *
   * @param string       $objectClassname short classname of the owner
   * @param string       $objectId
   * @param list<string> $fieldnames      fields of the files (image, file)
   *
   * @return list<ComponentValueInterface>
   */
  public function findWithFilesByOwner(string $objectClassname, string $objectId, array $fieldnames): array
  {
    if ([] === $fieldnames)
    {
      return [];
    }
    $result = $this->getEntityManager()->createQueryBuilder()
      ->select('value')
      ->from($this->getEntityName(), 'value')
      ->innerJoin('value.component', 'component')
      ->where('component.objectClassname = :objectClassname AND component.objectId = :objectId')
      ->andWhere(implode(' OR ', array_map(static fn (string $fieldname): string => "value.{$fieldname} IS NOT NULL", $fieldnames)))
      ->setParameter('objectClassname', $objectClassname)
      ->setParameter('objectId', $objectId)
      ->getQuery()
      ->getResult();

    return array_values(array_filter($result, static fn (mixed $value): bool => $value instanceof ComponentValueInterface));
  }

  /**
   * findUsedFilenames
   * The names of files that a value has in a field, among $filenames: one query by CHUNK_SIZE names.
   *
   * @param string       $fieldname field of the file (image, file)
   * @param list<string> $filenames
   *
   * @return list<string>
   */
  public function findUsedFilenames(string $fieldname, array $filenames): array
  {
    $used = [];
    foreach (array_chunk(array_values(array_unique($filenames)), self::CHUNK_SIZE) as $names)
    {
      $rows = $this->getEntityManager()->createQueryBuilder()
        ->select("DISTINCT value.{$fieldname} AS filename")
        ->from($this->getEntityName(), 'value')
        ->where("value.{$fieldname} IN (:filenames)")
        ->setParameter('filenames', $names)
        ->getQuery()
        ->getArrayResult();
      array_push($used, ...array_map(static fn (array $row): string => (string) $row['filename'], $rows));
    }

    return $used;
  }
}
