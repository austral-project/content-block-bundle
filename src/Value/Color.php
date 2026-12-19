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
 * A color chosen in the color picker of the editor, by its hexadecimal code (lowercase, with "#": #rgb, #rrggbb or
 * #rrggbbaa with its opacity), for a style of the template (style="color: {{ values.color }}").
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Color implements \JsonSerializable, \Stringable
{
  /**
   * Color constructor
   *
   * @param string $hex hexadecimal code of the color (ColorType::hex())
   */
  public function __construct(public string $hex)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return $this->hex;
  }

  /**
   * {@inheritDoc}
   */
  public function jsonSerialize(): string
  {
    return $this->hex;
  }
}
