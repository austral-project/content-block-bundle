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

namespace Austral\ContentBlockBundle\Area;

/**
 * Austral Area Limits.
 *
 * What an area accepts at its first level (austral_content_block.areas): the containers, by keyname, and their
 * maximum number. Without limit, every container, as many as wanted. A container can be added by the editor when the
 * area has none ("auto"): it cannot be removed or moved.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class AreaLimits
{
  /**
   * AreaLimits constructor
   *
   * @param list<string> $containers keynames of the containers accepted, every container when it is empty
   * @param int|null     $max        maximum number of containers, null without maximum
   * @param string|null  $auto       keyname of the container added by the editor when the area has none
   */
  public function __construct(
    public array $containers = [],
    public ?int $max = null,
    public ?string $auto = null,
  ) {
  }

  /**
   * accepts
   *
   * @param string|null $keyname keyname of a container
   *
   * @return bool
   */
  public function accepts(?string $keyname): bool
  {
    return [] === $this->containers || \in_array($keyname, $this->containers, true);
  }
}
