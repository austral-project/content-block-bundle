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

namespace Austral\ContentBlockBundle\Owner;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Austral Owner Class Resolver.
 *
 * The entity class of an owner of blocks from its short classname (Component::objectClassname): the entities mapped
 * by Doctrine (not the mapped superclasses) that implement ComponentsInterface. When two of them share a short name,
 * the first one found in the metadata wins.
 *
 * The classes are read once from the metadata of Doctrine, which do not change while the application runs: no state
 * of the request, no kernel.reset.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class OwnerClassResolver
{
  /**
   * Classes of the owners by short classname, null until they are read.
   *
   * @var array<string, class-string<ComponentsInterface>>|null
   */
  private ?array $classes = null;

  /**
   * OwnerClassResolver constructor
   *
   * @param EntityManagerInterface $entityManager
   */
  public function __construct(private readonly EntityManagerInterface $entityManager)
  {
  }

  /**
   * resolve
   * The entity class of an owner of blocks by its short classname.
   *
   * @param string $shortName
   *
   * @return class-string<ComponentsInterface>|null null when no entity owner of blocks has this short name
   */
  public function resolve(string $shortName): ?string
  {
    return $this->getClasses()[$shortName] ?? null;
  }

  /**
   * getClasses
   * The classes of the owners of blocks by short classname, read once.
   *
   * @return array<string, class-string<ComponentsInterface>>
   */
  private function getClasses(): array
  {
    if (null === $this->classes)
    {
      $classes = [];
      foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata)
      {
        $class = $metadata->getName();
        if (!$metadata->isMappedSuperclass && is_a($class, ComponentsInterface::class, true))
        {
          $classes[$metadata->getReflectionClass()->getShortName()] ??= $class;
        }
      }
      $this->classes = $classes;
    }

    return $this->classes;
  }
}
