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

namespace Austral\ContentBlockBundle\Listener;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryTranslateInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\NavigationInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\NavigationTranslateInterface;
use Austral\ContentBlockBundle\Owner\OwnerClassResolver;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\EntityFileBundle\Event\FileOwnerEvent;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\Persistence\Mapping\MappingException as PersistenceMappingException;
use Psr\Log\LoggerInterface;

/**
 * Austral File Owner Listener.
 *
 * Answers the FileOwnerEvent of entity-file-bundle ("which objects hold this file?") for the image and the file of a
 * value of a block (ComponentValue): the owner of the block (objectClassname + objectId of its Component), and the
 * master of this owner when it is a translation (the URL of a translated entity is on its master). The values of the
 * lists and groups and the blocks placed in containers or layouts carry the owner of their block of the first level:
 * no climbing is needed.
 *
 * Nothing is done (no query) for a file of another entity. The owners of the pages (an object with a URL and its
 * translation) are given as private (public: false): the URL decides. The blocks of a Library (owner LibraryTranslate)
 * and of a Navigation (owner NavigationTranslate) answer with the translation and the library or the navigation, given
 * as public (public: true): they have no URL and are shown on several pages, their files are open to everyone, like a
 * public file. The objects where the library is placed are not given.
 *
 * Only the file of a value is private by default (rule content_block_file); its image is public (default_image).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class FileOwnerListener
{
  /**
   * FileOwnerListener constructor
   *
   * @param EntityManagerInterface $entityManager
   * @param OwnerClassResolver     $ownerClassResolver
   * @param LoggerInterface|null   $logger
   */
  public function __construct(
    private readonly EntityManagerInterface $entityManager,
    private readonly OwnerClassResolver $ownerClassResolver,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * fileOwner
   *
   * @param FileOwnerEvent<object> $event
   *
   * @return void
   */
  public function fileOwner(FileOwnerEvent $event): void
  {
    $value = $event->getPrivateFile()->object;
    if (!$value instanceof ComponentValueInterface)
    {
      return;
    }
    $owner = $this->findOwner($value);
    if (null === $owner)
    {
      return;
    }
    $public = $this->isPublicOwner($owner);
    $event->addOwner($owner, $public);
    if ($owner instanceof TranslateChildInterface)
    {
      $event->addOwner($owner->getMaster(), $public);
    }
  }

  /**
   * isPublicOwner
   * Whether the files of the blocks of an owner are open to everyone: a library or a navigation (or their translation).
   *
   * @param ComponentsInterface $owner
   *
   * @return bool
   */
  private function isPublicOwner(ComponentsInterface $owner): bool
  {
    return $owner instanceof LibraryTranslateInterface || $owner instanceof NavigationTranslateInterface
      || $owner instanceof LibraryInterface || $owner instanceof NavigationInterface;
  }

  /**
   * findOwner
   * The owner of the block of a value, null when the value is not attached to a block or the owner is not found.
   *
   * @param ComponentValueInterface $value
   *
   * @return ComponentsInterface|null
   */
  private function findOwner(ComponentValueInterface $value): ?ComponentsInterface
  {
    try
    {
      $component = $value->getComponent();
    }
    catch (\LogicException)
    {
      // The value is not attached to a block yet
      return null;
    }
    $classname = $component->getObjectClassname();
    $id = $component->getObjectId();
    if (null === $classname || null === $id)
    {
      return null;
    }
    try
    {
      $class = $this->ownerClassResolver->resolve($classname);
      $owner = null !== $class ? $this->entityManager->find($class, $id) : null;
    }
    catch (ORMException|DBALException|PersistenceMappingException $exception)
    {
      $this->logger?->warning('Content block: the owner of the file of the value {value} cannot be loaded: {message}', ['value' => $value->getId(), 'message' => $exception->getMessage()]);

      return null;
    }

    return $owner instanceof ComponentsInterface ? $owner : null;
  }
}
