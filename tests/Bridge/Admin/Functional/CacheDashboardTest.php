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

namespace Austral\ContentBlockBundle\Tests\Bridge\Admin\Functional;

use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Security\ModuleRoles;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\ContentBlockCacheAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\EditorComponentAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Listener\DashboardListener;
use Austral\ContentBlockBundle\Bridge\Admin\Module\AdminModules;
use Austral\ContentBlockBundle\Cache\ContentBlockCache;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The action "Clear the cache of the blocks" of the dashboard: a POST with the CSRF token of the admin to the module of
 * the cache of the blocks, with the number of entries of the content blocks (the inspector of cache-bundle), for the
 * users who can edit the components; the page of the caches of cache-bundle names the types of the content blocks.
 */
#[CoversClass(DashboardListener::class)]
#[CoversClass(ContentBlockCacheAdmin::class)]
final class CacheDashboardTest extends AdminTestCase
{
  private const string BUTTON = 'button.austral-admin-dashboard-action--content_block_cache';
  private const string FORM = 'form#austral-admin-dashboard-action-content_block_cache';

  /**
   * testTheActionHasTheNumberOfEntriesAndClearsThem
   *
   * @return void
   */
  public function testTheActionHasTheNumberOfEntriesAndClearsThem(): void
  {
    $this->login('root');
    $page = self::html($this->request('GET', '/austral-admin/'));
    $button = $page->querySelector(self::BUTTON);
    self::assertNotNull($button);
    self::assertSame('Clear the cache of the blocks (empty)', trim((string) $button->querySelector('.entitled')?->textContent));

    $this->keep('probe');
    $this->keep('contact');
    $page = self::html($this->request('GET', '/austral-admin/'));
    self::assertSame('Clear the cache of the blocks (2 entries)', trim((string) $page->querySelector(self::BUTTON.' .entitled')?->textContent));
    $form = $page->querySelector(self::FORM);
    self::assertNotNull($form);
    self::assertSame('/austral-admin/content-block/cache', $form->getAttribute('action'));
    self::assertSame('Clear the cache of all the content blocks?', $form->getAttribute('data-confirm'));
    $token = $form->querySelector('input[name="_token"]')?->getAttribute('value');
    self::assertNotEmpty($token, 'The CSRF token of the admin, checked by the module of the cache.');

    $response = $this->request('POST', '/austral-admin/content-block/cache', ['_token' => (string) $token], [], ['HTTP_REFERER' => 'http://localhost/austral-admin/']);
    self::assertSame(302, $response->getStatusCode());
    self::assertSame('http://localhost/austral-admin/', $response->headers->get('Location'), 'Back to the dashboard.');
    self::assertSame('Clear the cache of the blocks (empty)', trim((string) self::html($this->request('GET', '/austral-admin/'))->querySelector(self::BUTTON.' .entitled')?->textContent), 'Invalidated: not counted any more.');
  }

  /**
   * testOnlyForTheUsersWhoCanEditTheComponents
   *
   * @return void
   */
  public function testOnlyForTheUsersWhoCanEditTheComponents(): void
  {
    $modules = static::getContainer()->get(ModuleRegistry::class);
    self::assertInstanceOf(ModuleRegistry::class, $modules);
    $components = AdminModules::byAdmin($modules, EditorComponentAdmin::class);
    $cache = AdminModules::byAdmin($modules, ContentBlockCacheAdmin::class);
    self::assertNotNull($components);
    self::assertNotNull($cache);
    $this->user('reader', UserInterface::USER_TYPE_ADMIN, [ModuleRoles::role($components, ModuleAction::LIST), ModuleRoles::role($cache, ModuleAction::LIST)]);
    $this->user('cleaner', UserInterface::USER_TYPE_ADMIN, [ModuleRoles::role($components, ModuleAction::LIST), ModuleRoles::role($components, ModuleAction::EDIT), ModuleRoles::role($cache, ModuleAction::LIST)]);
    $this->doctrine()->flush();

    $this->login('editor');
    self::assertNull(self::html($this->request('GET', '/austral-admin/'))->querySelector(self::BUTTON), 'No right on the components.');
    $this->login('reader');
    self::assertNull(self::html($this->request('GET', '/austral-admin/'))->querySelector(self::BUTTON), 'The components can be listed, not edited.');
    $this->login('cleaner');
    self::assertNotNull(self::html($this->request('GET', '/austral-admin/'))->querySelector(self::BUTTON));
  }

  /**
   * testThePageOfTheCachesNamesTheTypesOfTheContentBlocks
   *
   * @return void
   */
  public function testThePageOfTheCachesNamesTheTypesOfTheContentBlocks(): void
  {
    $this->keep('probe');
    $this->login('root');

    $page = self::html($this->request('GET', '/austral-admin/cache'));

    $group = $page->querySelector('.austral-cache-pool--render [data-cache-type="'.ContentBlockCache::KEYNAME.'"]');
    self::assertNotNull($group);
    self::assertSame('Content blocks: libraries and navigations', trim((string) $group->querySelector('.card-title')?->textContent));
    self::assertSame('1 entry', trim((string) $group->querySelector('.card-actions .status-neutral')?->textContent));
    self::assertNotNull($group->querySelector('.card-area.is-collapsible'));
    self::assertNull($group->querySelector('.card-area.is-open'), 'The details are closed by default.');
  }

  /**
   * keep
   * A library of the keyname in the cache of the blocks.
   *
   * @param string $keyname
   *
   * @return void
   */
  private function keep(string $keyname): void
  {
    $cache = static::getContainer()->get('austral.content_block.cache');
    self::assertInstanceOf(ContentBlockCache::class, $cache);
    $cache->keyname('library', $keyname, 'en', static fn (): Block => new Block('1', Block::TYPE_LIBRARY));
  }
}
