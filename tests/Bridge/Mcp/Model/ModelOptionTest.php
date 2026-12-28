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

namespace Austral\ContentBlockBundle\Tests\Bridge\Mcp\Model;

use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ComponentsCatalogTool;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ModelCreateTool;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ModelGetTool;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ModelUpdateTool;
use Austral\ContentBlockBundle\Tests\Bridge\Mcp\McpTestCase;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\AdminKernel;
use Austral\McpBundle\Server\Handler\CallToolRequestHandler;
use Austral\McpBundle\Server\Handler\ListToolsRequestHandler;
use Austral\McpBundle\Tool\ToolRegistry;
use Austral\McpBundle\Translation\McpTranslator;
use Mcp\Schema\JsonRpc\Error;
use Mcp\Schema\JsonRpc\Response;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Request\ListToolsRequest;
use Mcp\Schema\Result\ListToolsResult;
use Mcp\Schema\Tool;
use Mcp\Server\Capability\Discovery\SchemaValidator;
use Mcp\Server\Session\EphemeralSession;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The option austral_content_block.mcp.models false (the default): no tool of the models on the MCP server, even for
 * a root user; the other tools of the blocks stay.
 */
#[CoversNothing]
final class ModelOptionTest extends McpTestCase
{
  /**
   * {@inheritDoc}
   *
   * @param array<string, mixed> $options
   */
  protected static function createKernel(array $options = []): KernelInterface
  {
    return new AdminKernel('test', false, withMcp: true, mcpModels: AdminKernel::MCP_MODELS_OFF);
  }

  /**
   * testNoToolOfTheModels
   *
   * @return void
   */
  public function testNoToolOfTheModels(): void
  {
    $this->mcpLogin('root');
    $registry = $this->service(ToolRegistry::class);
    $names = array_keys($registry->all());
    self::assertContains(ComponentsCatalogTool::NAME, $names);
    self::assertSame([], array_values(array_intersect([ModelGetTool::NAME, ModelCreateTool::NAME, ModelUpdateTool::NAME], $names)));
    self::assertFalse(static::getContainer()->has(ModelGetTool::class));

    // As the server lists and calls them: unknown
    $response = new ListToolsRequestHandler($registry, $this->service(McpTranslator::class))->handle(new ListToolsRequest()->withId(1), new EphemeralSession());
    self::assertInstanceOf(Response::class, $response);
    self::assertInstanceOf(ListToolsResult::class, $response->result);
    $listed = array_map(static fn (Tool $tool): string => $tool->name, $response->result->tools);
    self::assertContains(ComponentsCatalogTool::NAME, $listed);
    self::assertSame([], array_values(array_filter($listed, static fn (string $name): bool => str_starts_with($name, 'content_block_model_'))));
    $handler = new CallToolRequestHandler($registry, new SchemaValidator(), $this->service(McpTranslator::class));
    $error = $handler->handle(new CallToolRequest(ModelGetTool::NAME, ['keyname' => 'text'])->withId(1), new EphemeralSession());
    self::assertInstanceOf(Error::class, $error);
  }
}
