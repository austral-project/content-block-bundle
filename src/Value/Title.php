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
 * Austral Title Value.
 *
 * A title and its HTML tag, chosen in the tags allowed by the field (always one of TAGS).
 *
 *   <{{ title.tag }}>{{ title.text }}</{{ title.tag }}>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Title implements \JsonSerializable, \Stringable
{
  /**
   * The tags a title can have.
   */
  public const array TAGS = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'span', 'div', 'strong'];

  /**
   * Title constructor
   *
   * @param string $text
   * @param string $tag  one of TAGS
   */
  public function __construct(
    public string $text,
    public string $tag = 'h2',
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return $this->text;
  }

  /**
   * {@inheritDoc}
   *
   * @return array{text: string, tag: string}
   */
  public function jsonSerialize(): array
  {
    return ['text' => $this->text, 'tag' => $this->tag];
  }
}
