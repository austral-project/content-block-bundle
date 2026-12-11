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
 * Logger of the tests: keeps the messages, with their context interpolated.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ArrayLogger extends AbstractLogger
{
  /**
   * Messages by level.
   *
   * @var array<string, array<int, string>>
   */
  public array $records = [];

  /**
   * {@inheritDoc}
   *
   * @param array<array-key, mixed> $context
   */
  public function log($level, \Stringable|string $message, array $context = []): void
  {
    $replacements = [];
    foreach ($context as $key => $value)
    {
      $replacements['{'.$key.'}'] = \is_scalar($value) || $value instanceof \Stringable ? (string) $value : get_debug_type($value);
    }
    $this->records[(string) $level][] = strtr((string) $message, $replacements);
  }

  /**
   * messages
   * The messages of a level, or of every level.
   *
   * @param string|null $level
   *
   * @return array<int, string>
   */
  public function messages(?string $level = null): array
  {
    return null !== $level ? $this->records[$level] ?? [] : array_merge(...array_values($this->records));
  }
}
