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

use Psr\Log\AbstractLogger;

/**
 * Logger of the DBAL logging middleware: keeps the SQL of the queries sent to the database.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class QueryCounter extends AbstractLogger
{
  /**
   * SQL of the queries, in their order.
   *
   * @var array<int, string>
   */
  public array $sql = [];

  /**
   * {@inheritDoc}
   *
   * @param array<array-key, mixed> $context
   */
  public function log($level, \Stringable|string $message, array $context = []): void
  {
    if (\is_string($context['sql'] ?? null))
    {
      $this->sql[] = $context['sql'];
    }
  }

  /**
   * selects
   * The SELECT queries.
   *
   * @return array<int, string>
   */
  public function selects(): array
  {
    return array_values(array_filter($this->sql, static fn (string $sql): bool => str_starts_with(ltrim($sql), 'SELECT')));
  }

  /**
   * reset
   *
   * @return void
   */
  public function reset(): void
  {
    $this->sql = [];
  }
}
