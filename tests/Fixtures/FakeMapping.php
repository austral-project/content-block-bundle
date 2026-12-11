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

use Austral\Contracts\Entity\EntityInterface;
use Austral\EntityBundle\Mapping\Mapping;

/**
 * Mapping of entity-bundle of the tests: only the given entities are mapped (getObject() of entity-bundle loads an
 * object of a mapped entity only).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Mapping<object>
 */
final class FakeMapping extends Mapping
{
  /**
   * Keys "<class>:<id>" asked, in their order.
   *
   * @var array<int, string>
   */
  public array $calls = [];

  /**
   * FakeMapping constructor
   *
   * @param array<string, EntityInterface<object>> $objects objects by "<class>:<id>"
   */
  public function __construct(private readonly array $objects = [])
  {
  }

  /**
   * {@inheritDoc}
   */
  public function getObject(string $classOrSlugger, string $id): ?EntityInterface
  {
    $this->calls[] = "{$classOrSlugger}:{$id}";
    if ('Broken' === $classOrSlugger)
    {
      throw new \RuntimeException('Database error.');
    }

    return $this->objects["{$classOrSlugger}:{$id}"] ?? null;
  }
}
