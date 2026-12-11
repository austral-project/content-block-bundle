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

/**
 * Austral ContentBlock Targets.
 *
 * The entities opted in as targets of the content blocks (attribute ContentBlockTarget), given by a
 * TargetProviderInterface (MappingTargetProvider: the mapping of entity-bundle). Closed by default: a class that is
 * not a target is never loaded for a field "object" / "objects" and never resolved as an internal link. A target is
 * found by its class, its short name or its slugger (the first target wins when two have the same short name).
 *
 * The targets are read on first use and kept for the life of the service: the mapping of the entities does not change
 * while the application runs (no kernel.reset needed, nothing of a request is kept).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ContentBlockTargets
{
  /**
   * @var array<string, Target>|null targets by name (class, short name, slugger), read on first use
   */
  private ?array $targets = null;

  /**
   * ContentBlockTargets constructor
   *
   * @param TargetProviderInterface $provider
   */
  public function __construct(private readonly TargetProviderInterface $provider)
  {
  }

  /**
   * get
   *
   * @param string $name class, short name or slugger
   *
   * @return Target|null
   */
  public function get(string $name): ?Target
  {
    return $this->targets()[$name] ?? null;
  }

  /**
   * forObject
   * The target of a field "object" / "objects", null when the class is not a target with object: true.
   *
   * @param string $name
   *
   * @return Target|null
   */
  public function forObject(string $name): ?Target
  {
    $target = $this->get($name);

    return null !== $target && $target->object ? $target : null;
  }

  /**
   * forLink
   * The target of an internal link, null when the class is not a target with link: true.
   *
   * @param string $name
   *
   * @return Target|null
   */
  public function forLink(string $name): ?Target
  {
    $target = $this->get($name);

    return null !== $target && $target->link ? $target : null;
  }

  /**
   * all
   *
   * @return list<Target>
   */
  public function all(): array
  {
    $targets = [];
    foreach ($this->targets() as $target)
    {
      $targets[$target->class] = $target;
    }

    return array_values($targets);
  }

  /**
   * targets
   *
   * @return array<string, Target>
   */
  private function targets(): array
  {
    if (null !== $this->targets)
    {
      return $this->targets;
    }
    $byName = [];
    foreach ($this->provider->getTargets() as $target)
    {
      foreach ($target->getNames() as $name)
      {
        $byName[$name] ??= $target;
      }
    }

    return $this->targets = $byName;
  }
}
