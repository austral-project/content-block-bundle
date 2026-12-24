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

namespace Austral\ContentBlockBundle\Tests\Area;

use Austral\ContentBlockBundle\Area\AreaLimits;
use Austral\ContentBlockBundle\Area\AreaRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The limits of the areas: containers accepted, maximum number, read for the classes of an owner.
 */
#[CoversClass(AreaRegistry::class)]
#[CoversClass(AreaLimits::class)]
final class AreaRegistryTest extends TestCase
{
  /**
   * testTheLimitsOfAnArea
   *
   * @return void
   */
  public function testTheLimitsOfAnArea(): void
  {
    $registry = new AreaRegistry(['Page' => ['hero', 'sidebar']], ['Page' => ['hero' => ['containers' => ['hero-banner'], 'max' => 1]]]);

    $limits = $registry->limits(['Page'], 'hero');
    self::assertSame(1, $limits->max);
    self::assertTrue($limits->accepts('hero-banner'));
    self::assertFalse($limits->accepts('section'));
    self::assertFalse($limits->accepts(null), 'A container without keyname.');
    self::assertSame(1, $registry->limits(['PageTranslate', 'Page'], 'hero')->max, 'A translation has the limits of its master.');
  }

  /**
   * testTheContainerAddedToAnArea
   *
   * @return void
   */
  public function testTheContainerAddedToAnArea(): void
  {
    $registry = new AreaRegistry(['Page' => ['hero', 'sidebar']], ['Page' => ['hero' => ['containers' => ['hero-banner'], 'max' => 1, 'auto' => 'hero-banner'], 'sidebar' => ['containers' => [], 'max' => 2]]]);

    self::assertSame('hero-banner', $registry->limits(['Page'], 'hero')->auto);
    self::assertNull($registry->limits(['Page'], 'sidebar')->auto, 'Limits without "auto".');
    self::assertNull($registry->limits(['Page'], 'master')->auto);
  }

  /**
   * testWithoutLimits
   *
   * @return void
   */
  public function testWithoutLimits(): void
  {
    $registry = new AreaRegistry(['Page' => ['hero', 'sidebar']], ['Page' => ['hero' => ['containers' => ['hero-banner'], 'max' => 1]]]);

    foreach ([['Page', 'sidebar'], ['Page', 'master'], ['Service', 'hero']] as [$owner, $area])
    {
      $limits = $registry->limits([$owner], $area);
      self::assertNull($limits->max, "{$owner} {$area}");
      self::assertTrue($limits->accepts('section'), "{$owner} {$area}");
    }
  }
}
