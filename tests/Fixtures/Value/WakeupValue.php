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

namespace Austral\ContentBlockBundle\Tests\Fixtures\Value;

/**
 * A final value class with __wakeup(): refused as a value class of the cache.
 */
final class WakeupValue
{
  /**
   * __wakeup
   *
   * @return void
   */
  public function __wakeup(): void
  {
  }
}
