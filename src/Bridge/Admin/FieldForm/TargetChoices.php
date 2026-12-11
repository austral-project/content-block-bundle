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

namespace Austral\ContentBlockBundle\Bridge\Admin\FieldForm;

use Austral\ContentBlockBundle\Target\ContentBlockTargets;
use Austral\ContentBlockBundle\Target\Target;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Target Choices.
 *
 * The entities offered by the pickers of the admin: the targets with object: true (fields "object" and "objects") and
 * the targets with link: true (internal links of the fields "button" and of the wysiwyg texts), only the enabled ones
 * (enabledProperty of the attribute ContentBlockTarget), sorted by orderBy or given by repositoryMethod.
 *
 * One query by class of target, the first time it is asked during a request: the many pickers of a page share it
 * (kept until kernel.reset). Never at construction.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class TargetChoices implements ResetInterface
{
  /**
   * @var array<class-string, array<string, string>> labels of the enabled entities by id, by class of target
   */
  private array $entities = [];

  /**
   * TargetChoices constructor
   *
   * @param ContentBlockTargets    $targets
   * @param EntityManagerInterface $entityManager
   * @param TranslatorInterface    $translator
   * @param LoggerInterface|null   $logger
   */
  public function __construct(
    private readonly ContentBlockTargets $targets,
    private readonly EntityManagerInterface $entityManager,
    private readonly TranslatorInterface $translator,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * objectTargets
   * The targets with object: true, by class: the label of their entity in the admin.
   *
   * @return array<class-string, string>
   */
  public function objectTargets(): array
  {
    $targets = [];
    foreach ($this->targets->all() as $target)
    {
      if ($target->object)
      {
        $targets[$target->class] = $this->label($target);
      }
    }

    return $targets;
  }

  /**
   * objectChoices
   * The entities of the fields "object" / "objects": label => id when the field has an entityClass, else
   * label of the target => [label => "<short classname>:<id>"].
   *
   * @param string|null $entityClass option entityClass of the field (class, short name or slugger)
   *
   * @return array<string, string|array<string, string>>
   */
  public function objectChoices(?string $entityClass): array
  {
    if (null !== $entityClass && '' !== $entityClass)
    {
      $target = $this->targets->forObject($entityClass);

      return null !== $target ? array_flip($this->entities($target)) : [];
    }
    $choices = [];
    foreach ($this->targets->all() as $target)
    {
      if ($target->object)
      {
        $choices[$this->label($target)] = $this->keyedChoices($target);
      }
    }

    return $choices;
  }

  /**
   * linkChoices
   * The entities that can be the target of an internal link: label of the target => [label => "<short classname>:<id>"]
   * (the key stored unsigned in ComponentValue::linkEntityKey).
   *
   * @return array<string, array<string, string>>
   */
  public function linkChoices(): array
  {
    $choices = [];
    foreach ($this->targets->all() as $target)
    {
      if ($target->link)
      {
        $choices[$this->label($target)] = $this->keyedChoices($target);
      }
    }

    return $choices;
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->entities = [];
  }

  /**
   * keyedChoices
   *
   * @param Target $target
   *
   * @return array<string, string> label => "<short classname>:<id>"
   */
  private function keyedChoices(Target $target): array
  {
    $choices = [];
    foreach ($this->entities($target) as $id => $label)
    {
      // Two entities with the same label stay two choices
      $choices[isset($choices[$label]) ? "{$label} ({$id})" : $label] = "{$target->getShortName()}:{$id}";
    }

    return $choices;
  }

  /**
   * entities
   * The enabled entities of a target, by id: one query, kept for the request.
   *
   * @param Target $target
   *
   * @return array<string, string> label by id
   */
  private function entities(Target $target): array
  {
    if (isset($this->entities[$target->class]))
    {
      return $this->entities[$target->class];
    }
    $labels = [];
    try
    {
      $repository = $this->entityManager->getRepository($target->class);
      if (null !== $target->repositoryMethod && '' !== $target->repositoryMethod && method_exists($repository, $target->repositoryMethod))
      {
        $entities = $repository->{$target->repositoryMethod}();
      }
      else
      {
        $entities = $repository->findBy([], null !== $target->orderBy && '' !== $target->orderBy ? [$target->orderBy => 'DESC' === $target->orderType ? 'DESC' : 'ASC'] : []);
      }
      foreach (is_iterable($entities) ? $entities : [] as $entity)
      {
        if (\is_object($entity) && method_exists($entity, 'getId') && $target->isEnabled($entity))
        {
          $id = (string) $entity->getId();
          $labels[$id] = $entity instanceof \Stringable ? (string) $entity : $id;
        }
      }
    }
    catch (\Throwable $exception)
    {
      $this->logger?->warning('Content block: the entities of the target {class} cannot be listed: {message}', ['class' => $target->class, 'message' => $exception->getMessage()]);
    }

    return $this->entities[$target->class] = $labels;
  }

  /**
   * label
   *
   * @param Target $target
   *
   * @return string
   */
  private function label(Target $target): string
  {
    return null !== $target->label && '' !== $target->label ? $this->translator->trans($target->label, [], 'austral') : $target->getShortName();
  }
}
