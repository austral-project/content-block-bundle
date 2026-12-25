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
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\ContentBlockBundle\Exception\EditorComponentInUseException;
use Austral\ContentBlockBundle\Exception\LibraryInUseException;
use Austral\ContentBlockBundle\Repository\ComponentRepository;
use Austral\ContentBlockBundle\Repository\ComponentValueRepository;
use Austral\Contracts\File\FileInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Mapping\Mapping;
use Austral\EntityFileBundle\File\Mapping\FieldFileMapping;
use Austral\EntityFileBundle\File\Upload\FileUploader;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Doctrine Listener.
 *
 * - An owner of blocks (ComponentsInterface) is deleted: its blocks and their values are deleted too (the link to
 *   the owner is polymorphic, without foreign key), by queries: their images and files are deleted after the flush
 *   (postFlush), except the ones that another value uses.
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
   * Values of the blocks deleted by the flush that have an image or a file.
   *
   * @var list<ComponentValueInterface&FileInterface<object>>
   */
  private array $pendingFiles = [];

  /**
   * DoctrineListener constructor
   *
   * @param Mapping<object>|null      $mapping      mapping of the files of the values (entity-file-bundle)
   * @param FileUploader<object>|null $fileUploader deletes the files of the values
   * @param LoggerInterface|null      $logger
   */
  public function __construct(
    private readonly ?Mapping $mapping = null,
    private readonly ?FileUploader $fileUploader = null,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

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
      $this->keepFiles($args->getObjectManager(), $classname, $id);
      $repository->deleteByOwner($classname, $id);
    }
  }

  /**
   * postFlush
   * The images and the files of the blocks deleted by the flush are deleted from the disk (croppings and thumbnails
   * included). A file used by another value, which does not have its own copy, is kept.
   *
   * @param PostFlushEventArgs $args
   *
   * @return void
   */
  public function postFlush(PostFlushEventArgs $args): void
  {
    $values = $this->pendingFiles;
    $this->pendingFiles = [];
    if ([] === $values || null === $this->fileUploader)
    {
      return;
    }
    $repository = ComponentValueRepository::of($args->getObjectManager());
    foreach ($this->fileMappings($args->getObjectManager()) as $fieldname => $fieldMapping)
    {
      $used = $repository->findUsedFilenames($fieldname, array_values(array_filter(array_map(static fn (FileInterface $value): ?string => $fieldMapping->getObjectValue($value), $values))));
      foreach ($values as $value)
      {
        try
        {
          if (!\in_array($fieldMapping->getObjectValue($value), $used, true))
          {
            $this->fileUploader->deleteFileByFieldname($fieldMapping, $value);
          }
          $this->fileUploader->deleteThumbnails($fieldMapping, $value);
        }
        catch (\Throwable $exception)
        {
          $this->logger?->warning('Content block: the {field} of the deleted value {id} cannot be deleted: {message}', ['field' => $fieldname, 'id' => $value->getId(), 'message' => $exception->getMessage()]);
        }
      }
    }
  }

  /**
   * keepFiles
   * Keeps the values of the blocks of a deleted owner that have an image or a file (one query, only these values) until
   * the end of the flush.
   *
   * @param EntityManagerInterface $entityManager
   * @param string                 $objectClassname short classname of the owner
   * @param string                 $objectId
   *
   * @return void
   */
  private function keepFiles(EntityManagerInterface $entityManager, string $objectClassname, string $objectId): void
  {
    if (null === $this->fileUploader)
    {
      return;
    }
    foreach (ComponentValueRepository::of($entityManager)->findWithFilesByOwner($objectClassname, $objectId, array_keys($this->fileMappings($entityManager))) as $value)
    {
      if ($value instanceof FileInterface)
      {
        // Deleted by a query: no longer managed, its fields are emptied with its files
        $entityManager->detach($value);
        $this->pendingFiles[] = $value;
      }
    }
  }

  /**
   * fileMappings
   * The files of the values (image, file), by name of field.
   *
   * @param EntityManagerInterface $entityManager
   *
   * @return array<string, FieldFileMapping<object>>
   */
  private function fileMappings(EntityManagerInterface $entityManager): array
  {
    $fieldMappings = [];
    foreach ($this->mapping?->getFieldsMappingByClass($entityManager->getClassMetadata(ComponentValueInterface::class)->getName(), FieldFileMapping::class) ?? [] as $fieldMapping)
    {
      if ($fieldMapping instanceof FieldFileMapping && null !== $fieldMapping->getFieldname())
      {
        $fieldMappings[$fieldMapping->getFieldname()] = $fieldMapping;
      }
    }

    return $fieldMappings;
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->pendingTranslations = [];
    $this->pendingFiles = [];
  }
}
