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

namespace Austral\ContentBlockBundle\Tests\Fixtures;

use Austral\ContentBlockBundle\Target\ContentBlockTargets;
use Austral\ContentBlockBundle\Target\Target;
use Austral\ContentBlockBundle\Target\TargetProviderInterface;

/**
 * Targets given by a test, without the mapping of entity-bundle. Counts the calls (the targets are read once).
 */
final class TargetList implements TargetProviderInterface
{
  /**
   * @var int
   */
  public int $calls = 0;

  /**
   * TargetList constructor
   *
   * @param list<Target> $targets
   */
  public function __construct(private readonly array $targets = [])
  {
  }

  /**
   * targets
   * The registry of the targets of a test.
   *
   * @param list<Target> $targets
   *
   * @return ContentBlockTargets
   */
  public static function targets(array $targets): ContentBlockTargets
  {
    return new ContentBlockTargets(new self($targets));
  }

  /**
   * {@inheritDoc}
   */
  public function getTargets(): array
  {
    ++$this->calls;

    return $this->targets;
  }
}
