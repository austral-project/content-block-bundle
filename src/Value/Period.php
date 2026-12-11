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

namespace Austral\ContentBlockBundle\Value;

/**
 * Austral Period Value.
 *
 * Two dates: the start is the date of the value, the end is in its data (key "dateEnd", ISO 8601).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Period implements \JsonSerializable
{
  /**
   * Period constructor
   *
   * @param \DateTimeImmutable|null $start
   * @param \DateTimeImmutable|null $end
   */
  public function __construct(
    public ?\DateTimeImmutable $start = null,
    public ?\DateTimeImmutable $end = null,
  ) {
  }

  /**
   * {@inheritDoc}
   *
   * @return array{start: string|null, end: string|null}
   */
  public function jsonSerialize(): array
  {
    return ['start' => $this->start?->format(\DATE_ATOM), 'end' => $this->end?->format(\DATE_ATOM)];
  }
}
