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

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;

/**
 * Austral Area Registry.
 *
 * The areas of the owners declared in the configuration (austral_content_block.areas), by short classname of the
 * owner. The area "master" (ComponentsInterface::DEFAULT_AREA) is always declared. An area can limit the containers of
 * its first level (AreaLimits).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class AreaRegistry
{
  /**
   * AreaRegistry constructor
   *
   * @param array<string, list<string>>                                                                      $areas  areas by short classname of the owner (configuration)
   * @param array<string, array<string, array{containers: list<string>, max: int|null, auto?: string|null}>> $limits limits of the areas that have some, by short classname of the owner and area
   */
  public function __construct(
    private readonly array $areas = [],
    private readonly array $limits = [],
  ) {
  }

  /**
   * areas
   * The areas of an owner class: "master", then those of the configuration.
   *
   * @param string $owner short classname of the owner
   *
   * @return list<string>
   */
  public function areas(string $owner): array
  {
    return array_values(array_unique([ComponentsInterface::DEFAULT_AREA, ...($this->areas[$owner] ?? [])]));
  }

  /**
   * all
   * The areas of every owner class of the configuration, and "master".
   *
   * @return list<string>
   */
  public function all(): array
  {
    return array_values(array_unique([ComponentsInterface::DEFAULT_AREA, ...array_merge([], ...array_values($this->areas))]));
  }

  /**
   * owners
   * The owner classes of the configuration and their areas ("master" first).
   *
   * @return array<string, list<string>>
   */
  public function owners(): array
  {
    $owners = [];
    foreach (array_keys($this->areas) as $owner)
    {
      $owners[$owner] = $this->areas($owner);
    }

    return $owners;
  }

  /**
   * isDeclared
   * An area is declared for one of the classes of an owner (its class, the class of its master).
   *
   * @param list<string> $owners short classnames
   * @param string       $area
   *
   * @return bool
   */
  public function isDeclared(array $owners, string $area): bool
  {
    if (ComponentsInterface::DEFAULT_AREA === $area)
    {
      return true;
    }
    foreach ($owners as $owner)
    {
      if (\in_array($area, $this->areas[$owner] ?? [], true))
      {
        return true;
      }
    }

    return false;
  }

  /**
   * limits
   * The limits of an area: those of the first class of the owner that has some (its class, the class of its master).
   *
   * @param list<string> $owners short classnames
   * @param string       $area
   *
   * @return AreaLimits
   */
  public function limits(array $owners, string $area): AreaLimits
  {
    foreach ($owners as $owner)
    {
      $limits = $this->limits[$owner][$area] ?? null;
      if (null !== $limits)
      {
        return new AreaLimits($limits['containers'], $limits['max'], $limits['auto'] ?? null);
      }
    }

    return new AreaLimits();
  }
}
