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

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Repository\ComponentRepository;
use Austral\ContentBlockBundle\Repository\ComponentValueRepository;
use Austral\Contracts\Entity\EntityInterface;
use Austral\EntityBundle\EntityManager\EntityManagerORMInterface;
use Austral\EntityBundle\Event\EntityManagerEvent;

/**
 * Austral EntityManager Listener.
 *
 * Listener of austral.entity_manager.duplicate:
 * - the copy of an owner of blocks (ComponentsInterface) has a copy of its blocks, in every area, disabled ones
 *   included. The translations of a translated entity are duplicated one by one (entity-translate-bundle), each one
 *   with its blocks;
 * - the copy of an EditorComponent has a copy of the tree of its fields.
 *
 * The blocks, their values and the fields are duplicated by the same entity manager, with their own event: the images
 * and the files of the values are copied by entity-file-bundle. The copies are saved by the flush of the copy.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class EntityManagerListener
{
  /**
   * duplicate
   *
   * @param EntityManagerEvent<object> $event
   *
   * @return void
   */
  public function duplicate(EntityManagerEvent $event): void
  {
    $copy = $event->getObject();
    $source = $event->getSourceObject();
    if ($copy instanceof ComponentsInterface && $source instanceof ComponentsInterface)
    {
      $this->copyComponents($event->getEntityManager(), $source, $copy);
    }
    if ($copy instanceof EditorComponentInterface && $source instanceof EditorComponentInterface)
    {
      $this->copyFields($event->getEntityManager(), $source, $copy);
    }
  }

  /**
   * copyComponents
   * The blocks of an owner and their values: two queries.
   *
   * @param EntityManagerORMInterface<object> $entityManager
   * @param ComponentsInterface               $source
   * @param ComponentsInterface               $copy
   *
   * @return void
   */
  private function copyComponents(EntityManagerORMInterface $entityManager, ComponentsInterface $source, ComponentsInterface $copy): void
  {
    // The clone has the blocks of its source
    $copy->setComponents([], false);
    $doctrine = $entityManager->getDoctrineEntityManager();
    $rows = ComponentRepository::of($doctrine)->findForOwners([[$source->getClassname(), $source->getId()]], null, true);
    if ([] === $rows)
    {
      return;
    }
    $components = [];
    foreach ($rows as $row)
    {
      /** @var ComponentInterface&EntityInterface<object> $component */
      $component = $entityManager->duplicate($this->entity($row['component']));
      $components[$row['component']->getId()] = $component;
      $copy->addComponent($component->getArea(), $component);
    }
    foreach ($rows as $row)
    {
      $component = $components[$row['component']->getId()];
      $component->setParent(null);
      if (null !== $row['parentId'] && isset($components[$row['parentId']]))
      {
        $components[$row['parentId']]->addChild($component, $component->getSlot());
      }
      $entityManager->update($this->entity($component), false);
    }

    $rows = ComponentValueRepository::of($doctrine)->findForComponents(array_map('strval', array_keys($components)));
    $values = [];
    foreach ($rows as $row)
    {
      /** @var ComponentValueInterface&EntityInterface<object> $value */
      $value = $entityManager->duplicate($this->entity($row['value']));
      $values[$row['value']->getId()] = $value;
      $components[$row['componentId']]->addComponentValue($value);
    }
    foreach ($rows as $row)
    {
      $value = $values[$row['value']->getId()];
      $value->setParent(null);
      if (null !== $row['parentId'] && isset($values[$row['parentId']]))
      {
        $values[$row['parentId']]->addChild($value, $value->getRow());
      }
      $entityManager->update($this->entity($value), false);
    }
  }

  /**
   * copyFields
   * The fields of an EditorComponent and their tree.
   *
   * @param EntityManagerORMInterface<object> $entityManager
   * @param EditorComponentInterface          $source
   * @param EditorComponentInterface          $copy
   *
   * @return void
   */
  private function copyFields(EntityManagerORMInterface $entityManager, EditorComponentInterface $source, EditorComponentInterface $copy): void
  {
    $fields = [];
    foreach ($source->getFields() as $sourceField)
    {
      /** @var EditorComponentTypeInterface&EntityInterface<object> $field */
      $field = $entityManager->duplicate($this->entity($sourceField));
      $fields[$sourceField->getId()] = $field;
      $copy->addField($field);
    }
    foreach ($source->getFields() as $sourceField)
    {
      $field = $fields[$sourceField->getId()];
      $field->setParent(null);
      ($fields[(string) $sourceField->getParent()?->getId()] ?? null)?->addChild($field);
      $entityManager->update($this->entity($field), false);
    }
  }

  /**
   * entity
   * The entities of the bundle extend the entity of entity-bundle, which its entity manager needs.
   *
   * @param object $object
   *
   * @return EntityInterface<object>
   *
   * @throws \LogicException when the class of the application is not an Austral entity
   */
  private function entity(object $object): EntityInterface
  {
    return $object instanceof EntityInterface ? $object : throw new \LogicException(\sprintf('The class "%s" must implement "%s" to be duplicated.', $object::class, EntityInterface::class));
  }
}
