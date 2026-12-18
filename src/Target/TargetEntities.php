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

namespace Austral\ContentBlockBundle\Target;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Target Entities.
 *
 * The enabled entities of a target (enabledProperty of the attribute ContentBlockTarget), sorted by orderBy or given
 * by repositoryMethod, by id with their label (their string, their id otherwise). One query by class of target, the
 * first time it is asked during a request (kept until kernel.reset). Never at construction.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class TargetEntities implements ResetInterface
{
  /**
   * @var array<class-string, array<string, string>> labels of the enabled entities by id, by class of target
   */
  private array $labels = [];

  /**
   * TargetEntities constructor
   *
   * @param EntityManagerInterface $entityManager
   * @param LoggerInterface|null   $logger
   */
  public function __construct(
    private readonly EntityManagerInterface $entityManager,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * labels
   * The enabled entities of a target: label by id.
   *
   * @param Target $target
   *
   * @return array<string, string>
   */
  public function labels(Target $target): array
  {
    if (isset($this->labels[$target->class]))
    {
      return $this->labels[$target->class];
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

    return $this->labels[$target->class] = $labels;
  }

  /**
   * label
   * The label of an enabled entity of a target, null when it is not one.
   *
   * @param Target $target
   * @param string $id
   *
   * @return string|null
   */
  public function label(Target $target, string $id): ?string
  {
    return $this->labels($target)[$id] ?? null;
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->labels = [];
  }
}
