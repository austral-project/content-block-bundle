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

namespace Austral\ContentBlockBundle\Bridge\Mcp\Model;

use Austral\ContentBlockBundle\Bridge\Admin\Usage\UsageFinder;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Austral Model Usage.
 *
 * How a component model is used by the blocks, in grouped queries: the number of its blocks, the values of each field
 * (UsageFinder of the admin), the blocks of each variant, the blocks that use a value of a style axis, and the blocks
 * placed in its blocks (by slot, or in a container). The tool content_block_model_update refuses the changes that
 * would lose or break the content of a used model (ModelGuard).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class ModelUsage
{
  /**
   * ModelUsage constructor
   *
   * @param EntityManagerInterface $entityManager
   * @param UsageFinder            $usageFinder
   */
  public function __construct(
    private readonly EntityManagerInterface $entityManager,
    private readonly UsageFinder $usageFinder,
  ) {
  }

  /**
   * blocks
   * The number of blocks of the model (one query).
   *
   * @param EditorComponentInterface $component
   *
   * @return int
   */
  public function blocks(EditorComponentInterface $component): int
  {
    return (int) $this->entityManager->createQueryBuilder()
      ->select('COUNT(component.id)')
      ->from($this->entityManager->getClassMetadata(ComponentInterface::class)->getName(), 'component')
      ->where('IDENTITY(component.editorComponent) = :model')
      ->setParameter('model', $component->getId())
      ->getQuery()
      ->getSingleScalarResult();
  }

  /**
   * values
   * The number of values of each field of the model, by id of field (one query).
   *
   * @param EditorComponentInterface $component
   *
   * @return array<string, int>
   */
  public function values(EditorComponentInterface $component): array
  {
    return $this->usageFinder->valuesByField($component);
  }

  /**
   * variants
   * The number of blocks of the model by variant chosen (one query); the blocks of its default variant (null) are
   * left out.
   *
   * @param EditorComponentInterface $component
   *
   * @return array<string, int>
   */
  public function variants(EditorComponentInterface $component): array
  {
    $rows = $this->entityManager->createQueryBuilder()
      ->select('component.variant AS variant', 'COUNT(component.id) AS total')
      ->from($this->entityManager->getClassMetadata(ComponentInterface::class)->getName(), 'component')
      ->where('IDENTITY(component.editorComponent) = :model')
      ->andWhere('component.variant IS NOT NULL')
      ->setParameter('model', $component->getId())
      ->groupBy('component.variant')
      ->getQuery()
      ->getArrayResult();
    $counts = [];
    foreach ($rows as $row)
    {
      $counts[(string) $row['variant']] = (int) $row['total'];
    }

    return $counts;
  }

  /**
   * children
   * The blocks placed in the blocks of the model (one query): by slot (Component::slot, the keyname of a slot group),
   * and in a container (without slot).
   *
   * @param EditorComponentInterface $component
   *
   * @return array{container: int, slots: array<string, int>}
   */
  public function children(EditorComponentInterface $component): array
  {
    $rows = $this->entityManager->createQueryBuilder()
      ->select('child.slot AS slot', 'COUNT(child.id) AS total')
      ->from($this->entityManager->getClassMetadata(ComponentInterface::class)->getName(), 'child')
      ->innerJoin('child.parent', 'parent')
      ->where('IDENTITY(parent.editorComponent) = :model')
      ->setParameter('model', $component->getId())
      ->groupBy('child.slot')
      ->getQuery()
      ->getArrayResult();
    $children = ['container' => 0, 'slots' => []];
    foreach ($rows as $row)
    {
      if (null === $row['slot'])
      {
        $children['container'] = (int) $row['total'];
      }
      else
      {
        $children['slots'][(string) $row['slot']] = (int) $row['total'];
      }
    }

    return $children;
  }

  /**
   * styles
   * The number of blocks of the model that use each value asked of a style axis, at the base or at a breakpoint (one
   * query on the blocks that have styles, read row by row).
   *
   * @param EditorComponentInterface    $component
   * @param array<string, list<string>> $values    the values asked, by axis
   *
   * @return array<string, array<string, int>> by axis and value, the values used only
   */
  public function styles(EditorComponentInterface $component, array $values): array
  {
    if ([] === $values)
    {
      return [];
    }
    $rows = $this->entityManager->createQueryBuilder()
      ->select('component.styles AS styles')
      ->from($this->entityManager->getClassMetadata(ComponentInterface::class)->getName(), 'component')
      ->where('IDENTITY(component.editorComponent) = :model')
      ->andWhere('component.styles IS NOT NULL')
      ->setParameter('model', $component->getId())
      ->getQuery()
      ->toIterable([], AbstractQuery::HYDRATE_ARRAY);
    $counts = [];
    foreach ($rows as $row)
    {
      $styles = \is_array($row['styles'] ?? null) ? $row['styles'] : [];
      foreach ($values as $axis => $axisValues)
      {
        // A value, or the values by breakpoint ({"base": …, "<breakpoint>": …})
        $used = \is_array($styles[$axis] ?? null) ? array_map('strval', array_filter($styles[$axis], 'is_scalar')) : (\is_scalar($styles[$axis] ?? null) ? [(string) $styles[$axis]] : []);
        foreach (array_intersect($axisValues, $used) as $value)
        {
          $counts[$axis][$value] = ($counts[$axis][$value] ?? 0) + 1;
        }
      }
    }

    return $counts;
  }
}
