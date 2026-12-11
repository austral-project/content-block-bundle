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

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Render\RenderContext;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\ContentBlockBundle\Tree\ContentBlockTree;

/**
 * Austral ContentBlock Cache Interface.
 *
 * What the renderer asks to the cache of the content blocks: ContentBlockCache, or NoContentBlockCache (no cache:
 * without cache-bundle, or for a render with the option cache: false).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface ContentBlockCacheInterface
{
  /**
   * trees
   * The trees of an area of owners, the missing ones loaded by $load.
   *
   * @param list<ComponentsInterface>                                                           $owners
   * @param string                                                                              $area
   * @param string|null                                                                         $locale
   * @param \Closure(list<ComponentsInterface>): array<string, array<string, ContentBlockTree>> $load
   *
   * @return array<string, array<string, ContentBlockTree>> trees by owner key, then area
   */
  public function trees(array $owners, string $area, ?string $locale, \Closure $load): array;

  /**
   * keyname
   * A library or a navigation by its keyname, loaded by $load when it is not in the cache.
   *
   * @param string                   $type    "library" or "navigation"
   * @param string                   $keyname
   * @param string|null              $locale
   * @param \Closure(): (Block|null) $load
   *
   * @return Block|null
   */
  public function keyname(string $type, string $keyname, ?string $locale, \Closure $load): ?Block;

  /**
   * renderBlock
   * The HTML of a block (with the placeholders of its internal links), rendered by $render with the context given to
   * it when it is not in the cache.
   *
   * @param Block                           $block
   * @param RenderContext                   $context
   * @param \Closure(RenderContext): string $render
   *
   * @return string
   */
  public function renderBlock(Block $block, RenderContext $context, \Closure $render): string;
}
