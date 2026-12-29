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

namespace Austral\ContentBlockBundle\Bridge\Admin\Listener;

use Austral\AdminBundle\Dashboard\Action;
use Austral\AdminBundle\Event\DashboardEvent;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\CacheBundle\Cache\CacheTag;
use Austral\CacheBundle\Inspector\CacheInspector;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\ContentBlockCacheAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\EditorComponentAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\NavigationAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Module\AdminModules;
use Austral\ContentBlockBundle\Cache\ContentBlockCache;

/**
 * Austral Dashboard Listener.
 *
 * Actions of the dashboard:
 * - "navigation": the button "Add a navigation" of 3.1, for the users who can create a navigation. The module is found
 *   by its Admin (the application can change its route); on a site with several domains, the button opens the choice
 *   of the domain of the module;
 * - "content_block_cache": "Clear the cache of the blocks", a POST action with the CSRF token of the admin and a
 *   confirmation, sent to the page module content-block/cache (ContentBlockCacheAdmin: ContentBlockCache::clear(),
 *   only the entries of the content blocks), when the cache of the blocks is enabled, for the users who can edit the
 *   components (EditorComponentAdmin) and have the role of the module of the cache (the one that clears). Its text has
 *   the number of entries of the content blocks (trees, libraries and navigations, renders of the blocks) read by the
 *   CacheInspector of cache-bundle, without number when the pool cannot be read.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DashboardListener
{
  /**
   * Key of the action of the dashboard.
   */
  public const string ACTION = 'navigation';

  /**
   * Key of the action of the dashboard that clears the cache of the blocks.
   */
  public const string ACTION_CACHE = 'content_block_cache';

  /**
   * DashboardListener constructor
   *
   * @param ModuleRegistry         $moduleRegistry
   * @param ModuleAccess           $moduleAccess
   * @param AdminUrlGenerator      $adminUrls
   * @param ContentBlockCache|null $cache          null without cache-bundle
   * @param CacheInspector|null    $inspector      The reading of the pools of cache-bundle
   */
  public function __construct(
    private readonly ModuleRegistry $moduleRegistry,
    private readonly ModuleAccess $moduleAccess,
    private readonly AdminUrlGenerator $adminUrls,
    private readonly ?ContentBlockCache $cache = null,
    private readonly ?CacheInspector $inspector = null,
  ) {
  }

  /**
   * cachePrefixes
   * The beginnings of the keys of the entries of the content blocks in the pool of the renders (RenderCache::key()).
   *
   * @return list<string>
   */
  public static function cachePrefixes(): array
  {
    return array_map(static fn (string $name): string => CacheTag::forRender($name).'.', [ContentBlockCache::TREE, ContentBlockCache::KEYNAME, ContentBlockCache::BLOCK]);
  }

  /**
   * dashboard
   * Listener of austral.admin.dashboard.
   *
   * @param DashboardEvent $event
   *
   * @return void
   */
  public function dashboard(DashboardEvent $event): void
  {
    $this->navigation($event);
    $this->cache($event);
  }

  /**
   * navigation
   * The action "Add a navigation".
   *
   * @param DashboardEvent $event
   *
   * @return void
   */
  private function navigation(DashboardEvent $event): void
  {
    foreach ($this->moduleRegistry->all() as $definition)
    {
      if (NavigationAdmin::class !== $definition->getAdminId() || !$this->moduleAccess->isGranted($definition, ModuleAction::CREATE))
      {
        continue;
      }
      $url = $definition->hasVariants() ? $this->adminUrls->definition($definition) : $this->adminUrls->definition($definition, ModuleAction::CREATE);
      $event->addAction(new Action(self::ACTION, 'dashboard.actions.navigation.entitled', $url, $definition->getPicto(), [], 20));

      return;
    }
  }

  /**
   * cache
   * The action "Clear the cache of the blocks", with the number of entries of the content blocks.
   *
   * @param DashboardEvent $event
   *
   * @return void
   */
  private function cache(DashboardEvent $event): void
  {
    if (null === $this->cache || !$this->cache->isEnabled())
    {
      return;
    }
    $components = AdminModules::byAdmin($this->moduleRegistry, EditorComponentAdmin::class);
    $cacheModule = AdminModules::byAdmin($this->moduleRegistry, ContentBlockCacheAdmin::class);
    if (null === $components || null === $cacheModule || !$this->moduleAccess->isGranted($components, ModuleAction::EDIT) || !$this->moduleAccess->isGranted($cacheModule, ModuleAction::LIST))
    {
      return;
    }
    $count = $this->inspector?->inspect(CacheInspector::RENDER, self::cachePrefixes())?->getCount();
    $event->addAction(new Action(
      self::ACTION_CACHE,
      null !== $count ? 'dashboard.actions.content_block_cache.count' : 'dashboard.actions.content_block_cache.entitled',
      $this->adminUrls->definition($cacheModule),
      'austral-picto/refresh',
      null !== $count ? ['%count%' => $count] : [],
      30,
      Action::METHOD_POST,
      'content_block.cache.confirm',
    ));
  }
}
