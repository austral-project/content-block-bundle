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
 * Austral Color Value.
 *
 * A color of the palette of the design system, by its name (used in a CSS class: color-primary).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Color implements \JsonSerializable, \Stringable
{
  /**
   * Color constructor
   *
   * @param string $name name of the color, letters, digits, "_" and "-"
   */
  public function __construct(public string $name)
  {
  }

  /**
   * getClass
   *
   * @return string
   */
  public function getClass(): string
  {
    return "color-{$this->name}";
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return $this->name;
  }

  /**
   * {@inheritDoc}
   */
  public function jsonSerialize(): string
  {
    return $this->name;
  }
}
