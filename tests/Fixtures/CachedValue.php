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

namespace Austral\ContentBlockBundle\Tests\Fixtures;

/**
 * A value class of an application, declared for the cache (tag austral_content_block.value_class), with a private
 * property.
 */
final class CachedValue
{
  /**
   * CachedValue constructor
   *
   * @param string $label
   * @param mixed  $inner
   */
  public function __construct(public string $label, private mixed $inner = null)
  {
  }

  /**
   * getInner
   *
   * @return mixed
   */
  public function getInner(): mixed
  {
    return $this->inner;
  }
}
