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

namespace Austral\ContentBlockBundle\Tests\Bridge\Mcp;

use Austral\ContentBlockBundle\Bridge\Mcp\Action\BlocksGetAction;
use Austral\ContentBlockBundle\Bridge\Mcp\Action\BlocksUpdateAction;
use Austral\ContentBlockBundle\Bridge\Mcp\McpBlocksActionProvider;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ComponentsCatalogTool;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\WebPage;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Article;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Product;
use Austral\McpBundle\Module\McpModuleDefinition;
use Symfony\Component\Yaml\Yaml;

/**
 * The tools of the blocks are given to the MCP modules whose entities, or their translations, carry blocks; the
 * services of the bridge with mcp-bundle.
 */
final class McpBlocksActionProviderTest extends McpTestCase
{
  public function testTheModulesWhoseEntitiesCarryBlocks(): void
  {
    $provider = $this->service(McpBlocksActionProvider::class);
    $definition = new McpModuleDefinition('test', 'test');

    $actions = [McpBlocksActionProvider::ACTION_GET, McpBlocksActionProvider::ACTION_UPDATE];
    self::assertSame($actions, array_keys($provider->getActions($definition, WebPage::class)), 'The entity carries blocks.');
    self::assertSame($actions, array_keys($provider->getActions($definition, Article::class)), 'Its translations carry blocks.');
    self::assertSame($actions, array_keys($provider->getActions($definition, Product::class)), 'Both.');
    self::assertInstanceOf(BlocksGetAction::class, $provider->getActions($definition, WebPage::class)[McpBlocksActionProvider::ACTION_GET]);
    self::assertInstanceOf(BlocksUpdateAction::class, $provider->getActions($definition, WebPage::class)[McpBlocksActionProvider::ACTION_UPDATE]);
    self::assertSame([], $provider->getActions($definition, User::class), 'A module without blocks: no tool.');
    self::assertSame([], $provider->getActions($definition, \stdClass::class), 'A class that is not an entity.');
  }

  public function testEveryServiceOfTheBridgeCanBeCreated(): void
  {
    $services = Yaml::parseFile(\dirname(__DIR__, 3).'/config/bridge/admin_mcp.yaml', Yaml::PARSE_CUSTOM_TAGS);
    self::assertIsArray($services);
    $ids = array_map('strval', array_keys((array) $services['services']));
    self::assertCount(13, $ids);
    foreach ($ids as $id)
    {
      self::assertTrue(static::getContainer()->has($id), $id);
      static::getContainer()->get($id);
      self::assertStringStartsWith('Austral\\ContentBlockBundle\\Bridge\\Mcp\\', $id);
    }
    self::assertSame([['name' => 'austral.mcp.module_action_provider']], $services['services'][McpBlocksActionProvider::class]['tags']);
    self::assertSame([['name' => 'austral.mcp.tool']], $services['services'][ComponentsCatalogTool::class]['tags']);
  }
}
