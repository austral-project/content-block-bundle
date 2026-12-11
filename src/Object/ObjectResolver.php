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

namespace Austral\ContentBlockBundle\Object;

use Austral\ContentBlockBundle\Target\ContentBlockTargets;
use Austral\ContentBlockBundle\Target\Target;
use Austral\ContentBlockBundle\Value\ObjectRef;
use Austral\Contracts\Entity\EntityInterface;
use Austral\EntityBundle\Mapping\Mapping;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Object Resolver.
 *
 * Loads the entity of an ObjectRef (fields "object" and "objects") when a template or a data provider asks for it.
 * Closed by default: only an entity whose class is a target with object: true (attribute ContentBlockTarget), loaded
 * by the mapping of entity-bundle, and enabled (enabledProperty of the target). The entities read are kept until the
 * end of the request (reset()).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ObjectResolver implements ResetInterface
{
  /**
   * @var array<string, EntityInterface<object>|null> entities of the request by "<class>:<id>"
   */
  private array $objects = [];

  /**
   * ObjectResolver constructor
   *
   * @param Mapping<object>      $mapping
   * @param ContentBlockTargets  $targets
   * @param LoggerInterface|null $logger
   */
  public function __construct(
    private readonly Mapping $mapping,
    private readonly ContentBlockTargets $targets,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * resolve
   *
   * @param ObjectRef|null $reference
   *
   * @return EntityInterface<object>|null null when the class is not an object target, the entity does not exist or is
   *                                      disabled
   */
  public function resolve(?ObjectRef $reference): ?EntityInterface
  {
    if (null === $reference)
    {
      return null;
    }
    $target = $this->targets->forObject($reference->class);

    return null !== $target ? $this->find($target, $reference->id) : null;
  }

  /**
   * resolveAll
   * The entities of references, in their order, each one once, without the ones that cannot be resolved.
   *
   * @param iterable<mixed> $references
   *
   * @return list<EntityInterface<object>>
   */
  public function resolveAll(iterable $references): array
  {
    $objects = [];
    foreach ($references as $reference)
    {
      if ($reference instanceof ObjectRef && null !== ($object = $this->resolve($reference)))
      {
        $objects[spl_object_id($object)] = $object;
      }
    }

    return array_values($objects);
  }

  /**
   * find
   * An enabled entity of a target by its id (used for the internal links too).
   *
   * @param Target $target
   * @param string $id
   *
   * @return EntityInterface<object>|null
   */
  public function find(Target $target, string $id): ?EntityInterface
  {
    $key = "{$target->class}:{$id}";
    if (!\array_key_exists($key, $this->objects))
    {
      try
      {
        $object = $this->mapping->getObject($target->class, $id);
        $this->objects[$key] = null !== $object && $target->isEnabled($object) ? $object : null;
      }
      catch (\Throwable $exception)
      {
        $this->logger?->warning('Content block: the object {reference} cannot be loaded: {message}', ['reference' => $key, 'message' => $exception->getMessage()]);
        $this->objects[$key] = null;
      }
    }

    return $this->objects[$key];
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->objects = [];
  }
}
