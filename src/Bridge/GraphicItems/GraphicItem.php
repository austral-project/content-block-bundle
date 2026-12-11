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

namespace Austral\ContentBlockBundle\Bridge\GraphicItems;

/**
 * Austral GraphicItem Value (bridge of graphic-items-bundle).
 *
 * A picto of graphic-items-bundle by its keyname ("library/name"), rendered by the component of graphic-items-bundle:
 *
 *   <twig:Austral:GraphicItem keyname="{{ values.picto.keyname }}"/>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class GraphicItem implements \JsonSerializable, \Stringable
{
  /**
   * GraphicItem constructor
   *
   * @param string $keyname
   */
  public function __construct(public string $keyname)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return $this->keyname;
  }

  /**
   * {@inheritDoc}
   */
  public function jsonSerialize(): string
  {
    return $this->keyname;
  }
}
