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

namespace Austral\ContentBlockBundle\Tests;

use Austral\ContentBlockBundle\AustralContentBlockBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;

/**
 * Smoke test: the bundle can be loaded.
 */
#[CoversClass(AustralContentBlockBundle::class)]
final class BundleTest extends TestCase
{
  /**
   * testBundleCanBeInstantiated
   *
   * @return void
   */
  public function testBundleCanBeInstantiated(): void
  {
    self::assertInstanceOf(BundleInterface::class, new AustralContentBlockBundle());
  }
}
