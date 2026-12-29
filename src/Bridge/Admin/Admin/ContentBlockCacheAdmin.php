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
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\CsrfGuard;
use Austral\ContentBlockBundle\Bridge\Admin\Module\AdminModules;
use Austral\ContentBlockBundle\Cache\ContentBlockCache;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Austral ContentBlock Cache Admin.
 *
 * Page module content-block/cache by default (not in the navigation): the button "clear the cache of the blocks" of the
 * list of the components and the action of the dashboard (DashboardListener) send a POST with the CSRF token of the
 * admin; the trees and the renders of the blocks are cleared (ContentBlockCache::clear()), then back to the page of the
 * button (AdminUrlGenerator::back(): the list, the dashboard), to the list of the components without referer, with a
 * message. A GET is refused (405), a token not valid too (CsrfGuard). Without cache-bundle, or with the cache of the
 * blocks disabled, nothing is cleared.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ContentBlockCacheAdmin extends Admin
{
  /**
   * ContentBlockCacheAdmin constructor
   *
   * @param CsrfGuard              $csrf
   * @param ModuleRegistry         $modules
   * @param AdminUrlGenerator      $urls
   * @param ContentBlockCache|null $cache   null without cache-bundle
   */
  public function __construct(
    private readonly CsrfGuard $csrf,
    private readonly ModuleRegistry $modules,
    private readonly AdminUrlGenerator $urls,
    private readonly ?ContentBlockCache $cache = null,
  ) {
  }

  /**
   * clear
   *
   * @param PageAdminEvent $event
   *
   * @return void
   */
  public function clear(PageAdminEvent $event): void
  {
    $request = $event->getRequest();
    if (!$request->isMethod('POST'))
    {
      $event->setResponse(new Response('', Response::HTTP_METHOD_NOT_ALLOWED, ['Allow' => 'POST']));

      return;
    }
    $this->csrf->check($request);
    if (null !== $this->cache && $this->cache->isEnabled())
    {
      $this->cache->clear();
      FormPage::flash($request, 'success', 'content_block.cache.cleared');
    }
    else
    {
      FormPage::flash($request, 'error', 'content_block.cache.disabled');
    }
    // Back to the page of the button (a page of the site, else the dashboard); without referer, to the list of the
    // components (module found by its Admin: its path is built from its route)
    $components = AdminModules::byAdmin($this->modules, EditorComponentAdmin::class);
    $referer = $request->headers->get('referer');
    $back = match (true)
    {
      \is_string($referer) && '' !== $referer => $this->urls->back($request),
      null !== $components => $this->urls->definition($components),
      default => $this->urls->route('austral_admin_index'),
    };
    $event->setResponse(new RedirectResponse($back));
  }
}
