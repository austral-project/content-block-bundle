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

namespace Austral\ContentBlockBundle\Link\Selector;

/**
 * Austral Link Selector Provider Interface.
 *
 * Feeds the selector of the internal links of the admin (field "button", type "internal"): its groups (left column: a
 * site, a type of content…), their items (right column), the children of an item (a tree of pages) and the search.
 * The key of an item is the key of an internal link, "<short classname of a target with link: true>:<id>": a key
 * that is not one is never offered nor stored.
 *
 * Content-block gives the groups of the targets (TargetLinkSelectorProvider, a flat list by target, priority 0). A
 * provider with a higher priority replaces a group with the same id (website-bundle: the pages of each site, as a
 * tree, with their URL) and a project adds its own groups. Tagged austral_content_block.link_selector_provider
 * (automatic for the classes of the application implementing this interface), with its priority.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface LinkSelectorProviderInterface
{
  /**
   * Tag of the providers.
   */
  public const string TAG = 'austral_content_block.link_selector_provider';

  /**
   * groups
   * The groups of this provider (left column of the selector).
   *
   * @return iterable<LinkSelectorGroup>
   */
  public function groups(): iterable;

  /**
   * items
   * The items of one of its groups: the first level, the children of an item (parent: its key), or the items that
   * match a search (every level).
   *
   * @param string      $group  id of one of its groups
   * @param string|null $parent key of the item whose children are asked
   * @param string|null $search text typed in the search (trimmed, not empty)
   *
   * @return iterable<LinkSelectorItem>
   */
  public function items(string $group, ?string $parent = null, ?string $search = null): iterable;

  /**
   * describe
   * The item of a stored key (its label and URL, for the summary of a link), null when the key is not one of its items.
   *
   * @param string $key "<short classname>:<id>"
   *
   * @return LinkSelectorItem|null
   */
  public function describe(string $key): ?LinkSelectorItem;
}
