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

use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\ContentBlockBundle\DependencyInjection\AustralContentBlockExtension;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Yaml\Yaml;

/**
 * The bridge with admin-bundle in an application: its services, its modules and its form theme.
 */
#[CoversNothing]
final class AdminServicesTest extends AdminTestCase
{
  /**
   * testEveryServiceOfTheBridgeCanBeCreated
   *
   * @return void
   */
  public function testEveryServiceOfTheBridgeCanBeCreated(): void
  {
    $services = Yaml::parseFile(\dirname(__DIR__, 4).'/config/bridge/admin.yaml', Yaml::PARSE_CUSTOM_TAGS);
    self::assertIsArray($services);
    $container = static::getContainer();
    $created = 0;
    foreach (array_keys((array) $services['services']) as $id)
    {
      $id = (string) $id;
      if (!$container->has($id))
      {
        continue;
      }
      $container->get($id);
      ++$created;
    }
    self::assertGreaterThan(20, $created);
  }

  /**
   * testTheModulesAndTheFormThemeArePrepended
   *
   * @return void
   */
  public function testTheModulesAndTheFormThemeArePrepended(): void
  {
    $modules = static::getContainer()->get(ModuleRegistry::class);
    self::assertInstanceOf(ModuleRegistry::class, $modules);
    foreach (['pages', 'navigation', 'content-block', 'content-block/editor', 'content-block/library', 'content-block/cache', 'content-block-preview'] as $path)
    {
      self::assertTrue($modules->has($path), $path);
    }
    $themes = static::getContainer()->getParameter('twig.form.resources');
    self::assertIsArray($themes);
    self::assertContains(AustralContentBlockExtension::ADMIN_FORM_THEME, $themes);

    $this->login('root');
    foreach (['/austral-admin/navigation', '/austral-admin/content-block/editor', '/austral-admin/content-block/library', '/austral-admin/content-block/editor/new', '/austral-admin/content-block/library/new'] as $url)
    {
      self::assertSame(200, $this->request('GET', $url)->getStatusCode(), $url);
    }
  }

  /**
   * testTheModulesHaveTheirNames
   * The names of the modules (menu, breadcrumb, roles) in every language.
   *
   * @return void
   */
  public function testTheModulesHaveTheirNames(): void
  {
    $modules = static::getContainer()->get(ModuleRegistry::class);
    self::assertInstanceOf(ModuleRegistry::class, $modules);
    $keys = [];
    foreach ($modules->all() as $definition)
    {
      if (str_starts_with($definition->getPath(), 'content-block') || 'navigation' === $definition->getPath())
      {
        $keys[] = $definition->getTranslationKey();
      }
    }
    self::assertContains('contentBlockLinkSelector', $keys);
    self::assertContains('contentBlockRestrictionChoices', $keys);
    foreach (['en', 'fr'] as $language)
    {
      $names = Yaml::parseFile(\dirname(__DIR__, 4)."/translations/austral.{$language}.yaml")['pages']['names'];
      foreach ($keys as $key)
      {
        self::assertNotSame('', $names[$key]['singular'] ?? '', "pages.names.{$key}.singular in austral.{$language}");
        self::assertNotSame('', $names[$key]['plural'] ?? '', "pages.names.{$key}.plural in austral.{$language}");
      }
    }
  }

  /**
   * testTheActionOfTheDashboard
   * "Add a navigation" of 3.1, an action of the dashboard of the admin.
   *
   * @return void
   */
  public function testTheActionOfTheDashboard(): void
  {
    $this->login('root');
    $response = $this->request('GET', '/austral-admin/');
    self::assertSame(200, $response->getStatusCode());

    $crawler = new Crawler((string) $response->getContent());
    // XPath: symfony/css-selector is not a dependency of the bundle
    $action = $crawler->filterXPath('//section[contains(@class, "austral-admin-dashboard-block--actions")]//a[contains(@class, "austral-admin-dashboard-action--navigation")]');
    self::assertCount(1, $action);
    self::assertSame('/austral-admin/navigation/new', $action->attr('href'));
    self::assertSame('Add a navigation', $action->filterXPath('descendant::*[contains(@class, "entitled")]')->text());
  }
}
