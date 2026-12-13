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

namespace Austral\ContentBlockBundle\Bridge\Admin\Model;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Austral Keyname Generator.
 * The keyname of an entity saved without keyname (Library, Navigation): made from its name, unique among the
 * entities of its class (suffix -2, -3…).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class KeynameGenerator
{
  /**
   * KeynameGenerator constructor
   *
   * @param EntityManagerInterface $entityManager
   */
  public function __construct(private readonly EntityManagerInterface $entityManager)
  {
  }

  /**
   * generate
   * A keyname made from the name, unique among the entities of the class except the entity itself.
   *
   * @param class-string $class class or interface of the entities (resolved by Doctrine)
   * @param string       $name
   * @param string       $id    id of the entity itself
   *
   * @return string
   */
  public function generate(string $class, string $name, string $id): string
  {
    $base = Keyname::slug($name);
    $rows = $this->entityManager->createQueryBuilder()
      ->select('entity.keyname AS keyname')
      ->from($this->entityManager->getClassMetadata($class)->getName(), 'entity')
      ->where('entity.keyname = :base OR entity.keyname LIKE :prefix')
      ->andWhere('entity.id != :id')
      ->setParameter('base', $base)
      // "_" of the keyname is a wildcard of LIKE: more rows, the exact keynames are compared by Keyname::unique()
      ->setParameter('prefix', $base.'-%')
      ->setParameter('id', $id)
      ->getQuery()
      ->getArrayResult();

    return Keyname::unique($base, array_map(static fn (array $row): string => (string) $row['keyname'], $rows));
  }
}
