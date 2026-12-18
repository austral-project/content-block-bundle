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

namespace Austral\ContentBlockBundle\Bridge\Admin\Admin;

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\PageAdminEvent;
use Austral\ContentBlockBundle\Link\Selector\LinkSelector;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Austral Link Selector Admin.
 *
 * Page module of the selector of the internal links of the editor (GET, JSON): without "group", the groups
 * ({"groups": [{id, label, description}]}); with "group", its items ({"items": [{key, label, url, hasChildren,
 * enabled}]}): its first level, the children of the item "parent", or the items that match "search". The module is
 * reached with its role (module content-block-link-selector).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class LinkSelectorAdmin extends Admin
{
  /**
   * LinkSelectorAdmin constructor
   *
   * @param LinkSelector $linkSelector
   */
  public function __construct(private readonly LinkSelector $linkSelector)
  {
  }

  /**
   * selector
   *
   * @param PageAdminEvent $event
   *
   * @return void
   */
  public function selector(PageAdminEvent $event): void
  {
    $query = $event->getRequest()->query;
    $group = $query->get('group');
    if (!\is_string($group) || '' === $group)
    {
      $json = ['groups' => $this->linkSelector->groups()];
    }
    else
    {
      $parent = $query->get('parent');
      $search = $query->get('search');
      $json = ['items' => $this->linkSelector->items($group, \is_string($parent) && '' !== $parent ? $parent : null, \is_string($search) ? $search : null)];
    }
    $response = new JsonResponse($json);
    $response->headers->set('Cache-Control', 'no-store, private');
    $event->setResponse($response);
  }
}
