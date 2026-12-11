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

use Austral\ContentBlockBundle\Entity\Interfaces\NavigationInterface;
use Austral\EntityBundle\Repository\EntityRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Austral Navigation Repository.
 *
 * @extends EntityRepository<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class NavigationRepository extends EntityRepository
{
  /**
   * of
   * The repository of the Navigation class of the application, a NavigationRepository when it uses another one.
   *
   * @param EntityManagerInterface $entityManager
   *
   * @return self
   */
  public static function of(EntityManagerInterface $entityManager): self
  {
    $metadata = $entityManager->getClassMetadata(NavigationInterface::class);
    $repository = $entityManager->getRepository($metadata->getName());

    return $repository instanceof self ? $repository : new self($entityManager, $metadata);
  }

  /**
   * findByKeynameWithTranslates
   * The navigations with this keyname (one by domain) and their translations, in one query.
   *
   * @param string $keyname
   *
   * @return list<NavigationInterface>
   */
  public function findByKeynameWithTranslates(string $keyname): array
  {
    $result = $this->getEntityManager()->createQueryBuilder()
      ->select('navigation', 'translate')
      ->from($this->getEntityName(), 'navigation')
      ->leftJoin('navigation.translates', 'translate')
      ->where('navigation.keyname = :keyname')
      ->setParameter('keyname', $keyname)
      ->orderBy('navigation.id', 'ASC')
      ->getQuery()
      ->getResult();

    return array_values(array_filter($result, static fn (mixed $navigation): bool => $navigation instanceof NavigationInterface));
  }
}
