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
 * first time it is asked during a request (kept until kernel.reset). Never at construction. The entities that the current
 * user may choose (choosable()) are those that every scope allows (TargetScopeInterface).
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
   * @var array<class-string, array<string, true>> ids of the entities that the current user may choose, by class of target
   */
  private array $choosable = [];

  /**
   * TargetEntities constructor
   *
   * @param EntityManagerInterface         $entityManager
   * @param LoggerInterface|null           $logger
   * @param iterable<TargetScopeInterface> $scopes        Services tagged "austral_content_block.target_scope"
   */
  public function __construct(
    private readonly EntityManagerInterface $entityManager,
    private readonly ?LoggerInterface $logger = null,
    private readonly iterable $scopes = [],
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
    $choosable = [];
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
          if ($this->isAllowed($entity))
          {
            $choosable[$id] = true;
          }
        }
      }
    }
    catch (\Throwable $exception)
    {
      $this->logger?->warning('Content block: the entities of the target {class} cannot be listed: {message}', ['class' => $target->class, 'message' => $exception->getMessage()]);
    }

    $this->choosable[$target->class] = $choosable;

    return $this->labels[$target->class] = $labels;
  }

  /**
   * choosable
   * The enabled entities of a target that the current user may choose: label by id.
   *
   * @param Target       $target
   * @param list<string> $chosen Ids of the entities already chosen, kept whatever the scopes
   *
   * @return array<string, string>
   */
  public function choosable(Target $target, array $chosen = []): array
  {
    $labels = $this->labels($target);
    $choosable = $this->choosable[$target->class] ?? [];

    return array_filter($labels, static fn (string $label, int|string $id): bool => isset($choosable[$id]) || \in_array((string) $id, $chosen, true), \ARRAY_FILTER_USE_BOTH);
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
   * isAllowed
   *
   * @param object $entity
   *
   * @return bool True when every scope allows the entity
   */
  private function isAllowed(object $entity): bool
  {
    foreach ($this->scopes as $scope)
    {
      if (!$scope->isAllowed($entity))
      {
        return false;
      }
    }

    return true;
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->labels = [];
    $this->choosable = [];
  }
}
