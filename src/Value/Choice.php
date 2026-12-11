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
 * Austral Choice Value.
 *
 * The values chosen in a field "choice" (one or several) and their labels.
 *
 *   {% if values.color.has('primary') %}…{% endif %}  {{ values.color.value }}
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Choice implements \JsonSerializable, \Stringable
{
  /**
   * Choice constructor
   *
   * @param list<string>          $values chosen values
   * @param array<string, string> $labels labels of the chosen values
   */
  public function __construct(
    public array $values,
    public array $labels = [],
  ) {
  }

  /**
   * getValue
   * The first chosen value (single choice).
   *
   * @return string|null
   */
  public function getValue(): ?string
  {
    return $this->values[0] ?? null;
  }

  /**
   * getLabel
   * Label of the first chosen value.
   *
   * @return string|null
   */
  public function getLabel(): ?string
  {
    $value = $this->getValue();

    return null !== $value ? $this->labels[$value] ?? $value : null;
  }

  /**
   * has
   *
   * @param string $value
   *
   * @return bool
   */
  public function has(string $value): bool
  {
    return \in_array($value, $this->values, true);
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return implode(', ', $this->values);
  }

  /**
   * {@inheritDoc}
   *
   * @return array{values: list<string>, labels: array<string, string>}
   */
  public function jsonSerialize(): array
  {
    return ['values' => $this->values, 'labels' => $this->labels];
  }
}
