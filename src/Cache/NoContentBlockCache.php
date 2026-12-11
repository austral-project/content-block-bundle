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

namespace Austral\ContentBlockBundle\Cache;

use Austral\ContentBlockBundle\Render\RenderContext;
use Austral\ContentBlockBundle\Tree\Block;

/**
 * Austral No ContentBlock Cache.
 *
 * No cache: the trees are loaded and the blocks rendered at each call (without cache-bundle, preview of the admin).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class NoContentBlockCache implements ContentBlockCacheInterface
{
  /**
   * {@inheritDoc}
   */
  public function trees(array $owners, string $area, ?string $locale, \Closure $load): array
  {
    return $load($owners);
  }

  /**
   * {@inheritDoc}
   */
  public function keyname(string $type, string $keyname, ?string $locale, \Closure $load): ?Block
  {
    return $load();
  }

  /**
   * {@inheritDoc}
   */
  public function renderBlock(Block $block, RenderContext $context, \Closure $render): string
  {
    return $render($context);
  }
}
