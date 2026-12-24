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

namespace Austral\ContentBlockBundle\DataProvider;

use Austral\ContentBlockBundle\Render\RenderContext;
use Austral\ContentBlockBundle\Tree\Block;

/**
 * Austral Item List Data Provider Interface.
 *
 * Optional contract of a data provider of a dynamic block that lists objects (latest articles, events of a
 * category…): it gives these objects WITHOUT rendering the block, for the structured data of the page (ItemList of
 * the JSON-LD of seo-bundle, read before the page is rendered, in its <head>). Implementing it is the opt-in: every
 * block rendered on the page whose data provider implements it gives its objects, even without a field with the role
 * "list of objects" (give an empty iterable for a block that must not count). A data provider that does not
 * implement it is ignored by the JSON-LD: only the objects chosen in the fields of its block are read.
 *
 * items() receives what provide() receives: the block (its values are the parameters of the data provider) and the
 * context (channel, language of the page, owner of the blocks, request), plus the most objects used: for the
 * JSON-LD, the limit left after the objects already read on the page (the objects chosen by hand in the previous
 * blocks and in this block, the objects of the previous data providers), at least 1. It must give the objects the
 * block shows on the page, in the same order, without rendering anything, and should not throw (an exception is
 * logged, the block is then ignored). An empty iterable: the block lists nothing.
 *
 *   final class LatestNewsDataProvider implements ItemListDataProviderInterface
 *   {
 *     public static function getName(): string { return 'latest-news'; }
 *     public function provide(Block $block, RenderContext $context): array { return ['news' => $this->items($block, $context, 10)]; }
 *     public function items(Block $block, RenderContext $context, int $limit): iterable { return $this->repository->latest($context->locale, $limit); }
 *   }
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface ItemListDataProviderInterface extends DataProviderInterface
{
  /**
   * items
   * The objects listed by the block, in the order of the page, at most $limit (the following ones are ignored).
   *
   * @param Block         $block
   * @param RenderContext $context
   * @param int           $limit   the most objects used (for the JSON-LD: the limit left on the page, at least 1)
   *
   * @return iterable<object>
   */
  public function items(Block $block, RenderContext $context, int $limit): iterable;
}
