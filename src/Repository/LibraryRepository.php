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

use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Repository\EntityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;

/**
 * Austral Library Repository.
 *
 * @extends EntityRepository<object>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class LibraryRepository extends EntityRepository
{
  /**
   * of
   * The repository of the Library class of the application, a LibraryRepository when it uses another one.
   *
   * @param EntityManagerInterface $entityManager
   *
   * @return self
   */
  public static function of(EntityManagerInterface $entityManager): self
  {
    $metadata = $entityManager->getClassMetadata(LibraryInterface::class);
    $repository = $entityManager->getRepository($metadata->getName());

    return $repository instanceof self ? $repository : new self($entityManager, $metadata);
  }

  /**
   * findByKeynameWithTranslates
   * The libraries with this keyname (one by domain) and their translations, in one query.
   *
   * @param string $keyname
   *
   * @return list<LibraryInterface>
   */
  public function findByKeynameWithTranslates(string $keyname): array
  {
    $result = $this->getEntityManager()->createQueryBuilder()
      ->select('library', 'translate')
      ->from($this->getEntityName(), 'library')
      ->leftJoin('library.translates', 'translate')
      ->where('library.keyname = :keyname')
      ->setParameter('keyname', $keyname)
      ->orderBy('library.id', 'ASC')
      ->getQuery()
      ->getResult();

    return array_values(array_filter($result, static fn (mixed $library): bool => $library instanceof LibraryInterface));
  }

  /**
   * loadTranslates
   * Reads the translations of libraries whose translations are not read yet, in one query.
   *
   * @param list<LibraryInterface> $libraries
   *
   * @return void
   */
  public function loadTranslates(array $libraries): void
  {
    $ids = [];
    foreach ($libraries as $library)
    {
      $translates = $library instanceof TranslateMasterInterface ? $library->getTranslates() : null;
      if ($translates instanceof PersistentCollection && !$translates->isInitialized())
      {
        $ids[] = $library->getId();
      }
    }
    if ([] === $ids)
    {
      return;
    }
    $this->getEntityManager()->createQueryBuilder()
      ->select('library', 'translate')
      ->from($this->getEntityName(), 'library')
      ->leftJoin('library.translates', 'translate')
      ->where('library.id IN (:ids)')
      ->setParameter('ids', $ids)
      ->getQuery()
      ->getResult();
  }
}
