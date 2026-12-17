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

namespace Austral\ContentBlockBundle\Bridge\Admin\Restriction;

use Austral\ContentBlockBundle\Area\AreaRegistry;
use Austral\ContentBlockBundle\Bridge\Admin\Model\RestrictionModel;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Restriction Choices.
 *
 * The choices of the restrictions of an EditorComponent or a Library ("where this component can be placed"), by
 * label: the owner classes (the Doctrine entities that implement ComponentsInterface, by short classname), the
 * objects of an owner class, the areas of an owner class (AreaRegistry) and the containers (the EditorComponents that
 * are containers, by keyname). The value "all" is not in these choices. The entities are read once by request.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class RestrictionChoices implements ResetInterface
{
  /**
   * The owner classes, by short classname (null: not read yet).
   *
   * @var array<string, class-string>|null
   */
  private ?array $owners = null;

  /**
   * The objects of the owner classes already read: label by id, by short classname.
   *
   * @var array<string, array<string, string>>
   */
  private array $objects = [];

  /**
   * RestrictionChoices constructor
   *
   * @param EntityManagerInterface $entityManager
   * @param AreaRegistry           $areas
   * @param LoggerInterface|null   $logger
   */
  public function __construct(
    private readonly EntityManagerInterface $entityManager,
    private readonly AreaRegistry $areas,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * owners
   * The owner classes: short classname => short classname, sorted.
   *
   * @return array<string, string>
   */
  public function owners(): array
  {
    $owners = array_keys($this->ownerClasses());

    return array_combine($owners, $owners);
  }

  /**
   * objects
   * The objects of an owner class: label => id (none for an unknown class or "all").
   *
   * @param string|null $owner short classname
   *
   * @return array<string, string>
   */
  public function objects(?string $owner): array
  {
    $class = $this->ownerClasses()[(string) $owner] ?? null;
    if (null === $class)
    {
      return [];
    }
    $choices = [];
    foreach ($this->labels((string) $owner, $class) as $id => $label)
    {
      // Two objects with the same label stay two choices
      $choices[isset($choices[$label]) ? "{$label} ({$id})" : $label] = (string) $id;
    }

    return $choices;
  }

  /**
   * areas
   * The areas of an owner class (all the areas declared for "all" or an empty class): area => area.
   *
   * @param string|null $owner short classname
   *
   * @return array<string, string>
   */
  public function areas(?string $owner): array
  {
    $areas = null === $owner || '' === $owner || RestrictionModel::ALL === $owner ? $this->areas->all() : $this->areas->areas($owner);

    return array_combine($areas, $areas);
  }

  /**
   * containers
   * The EditorComponents that are containers: name => keyname, sorted by name.
   *
   * @return array<string, string>
   */
  public function containers(): array
  {
    $rows = $this->entityManager->createQueryBuilder()
      ->select('component.name AS name', 'component.keyname AS keyname')
      ->from($this->entityManager->getClassMetadata(EditorComponentInterface::class)->getName(), 'component')
      ->where('component.isContainer = true')
      ->orderBy('component.name', 'ASC')
      ->getQuery()
      ->getArrayResult();
    $choices = [];
    foreach ($rows as $row)
    {
      $keyname = (string) $row['keyname'];
      if ('' !== $keyname)
      {
        $choices["{$row['name']} ({$keyname})"] = $keyname;
      }
    }

    return $choices;
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->owners = null;
    $this->objects = [];
  }

  /**
   * ownerClasses
   * The Doctrine entities that implement ComponentsInterface, by short classname (sorted).
   *
   * @return array<string, class-string>
   */
  private function ownerClasses(): array
  {
    if (null !== $this->owners)
    {
      return $this->owners;
    }
    $owners = [];
    foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata)
    {
      $reflection = $metadata->getReflectionClass();
      if (!$metadata->isMappedSuperclass && !$reflection->isAbstract() && $reflection->implementsInterface(ComponentsInterface::class))
      {
        $owners[$reflection->getShortName()] = $metadata->getName();
      }
    }
    ksort($owners);

    return $this->owners = $owners;
  }

  /**
   * labels
   * The objects of an owner class, label by id: one query, kept for the request.
   *
   * @param string       $owner short classname
   * @param class-string $class
   *
   * @return array<string, string>
   */
  private function labels(string $owner, string $class): array
  {
    if (isset($this->objects[$owner]))
    {
      return $this->objects[$owner];
    }
    $labels = [];
    try
    {
      foreach ($this->entityManager->getRepository($class)->findAll() as $object)
      {
        if (method_exists($object, 'getId'))
        {
          $id = (string) $object->getId();
          $labels[$id] = $object instanceof \Stringable && '' !== (string) $object ? (string) $object : $id;
        }
      }
    }
    catch (\Throwable $exception)
    {
      $this->logger?->warning('Content block: the objects of the owner {owner} cannot be listed: {message}', ['owner' => $owner, 'message' => $exception->getMessage()]);
    }
    asort($labels);

    return $this->objects[$owner] = $labels;
  }
}
