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
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\ContentBlockBundle\Exception\EditorComponentInUseException;
use Austral\ContentBlockBundle\Exception\LibraryInUseException;
use Austral\ContentBlockBundle\Repository\ComponentRepository;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Doctrine Listener.
 *
 * - An owner of blocks (ComponentsInterface) is deleted: its blocks and their values are deleted too (the link to
 *   the owner is polymorphic, without foreign key).
 * - A translated entity (TranslateMasterInterface) is deleted: the blocks of its translations that are owners are
 *   deleted too, even when the translations are deleted by the database (ON DELETE CASCADE, no Doctrine event): the
 *   translations are read when the master is removed (preRemove), their blocks deleted with the master (postRemove).
 * - An EditorComponent still used by blocks is not deleted: EditorComponentInUseException.
 * - A Library placed as a block is not deleted: LibraryInUseException.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class DoctrineListener implements ResetInterface
{
  /**
   * Owners of blocks among the translations of the masters being removed, by object id of the master.
   *
   * @var array<int, list<array{0: string, 1: string}>>
   */
  private array $pendingTranslations = [];

  /**
   * preRemove
   *
   * @param PreRemoveEventArgs $args
   *
   * @return void
   *
   * @throws EditorComponentInUseException when the EditorComponent is used by blocks
   * @throws LibraryInUseException         when the Library is placed as a block
   */
  public function preRemove(PreRemoveEventArgs $args): void
  {
    $object = $args->getObject();
    if ($object instanceof EditorComponentInterface)
    {
      $count = ComponentRepository::of($args->getObjectManager())->countByEditorComponent($object->getId());
      if ($count > 0)
      {
        throw new EditorComponentInUseException($object->getName() ?? $object->getKeyname() ?? $object->getId(), $count);
      }
    }
    elseif ($object instanceof LibraryInterface)
    {
      $count = ComponentRepository::of($args->getObjectManager())->countByLibrary($object->getId());
      if ($count > 0)
      {
        throw new LibraryInUseException($object->getKeyname() ?? $object->getId(), $count);
      }
    }
    if ($object instanceof TranslateMasterInterface)
    {
      $owners = [];
      foreach ($object->getTranslates() as $translate)
      {
        if ($translate instanceof ComponentsInterface)
        {
          $owners[] = [$translate->getClassname(), $translate->getId()];
        }
      }
      $this->pendingTranslations[spl_object_id($object)] = $owners;
    }
  }

  /**
   * postRemove
   * The owner is deleted in the transaction of the flush: its blocks (and the ones of its translations) are deleted
   * in the same transaction.
   *
   * @param PostRemoveEventArgs $args
   *
   * @return void
   */
  public function postRemove(PostRemoveEventArgs $args): void
  {
    $object = $args->getObject();
    $owners = $this->pendingTranslations[spl_object_id($object)] ?? [];
    unset($this->pendingTranslations[spl_object_id($object)]);
    if ($object instanceof ComponentsInterface)
    {
      $owners[] = [$object->getClassname(), $object->getId()];
    }
    if ([] === $owners)
    {
      return;
    }
    $repository = ComponentRepository::of($args->getObjectManager());
    foreach ($owners as [$classname, $id])
    {
      $repository->deleteByOwner($classname, $id);
    }
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->pendingTranslations = [];
  }
}
