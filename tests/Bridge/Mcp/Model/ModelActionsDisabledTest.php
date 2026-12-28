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

use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelAccess;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ModelCreateTool;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ModelGetTool;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ModelUpdateTool;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\AdminKernel;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Tool\ToolRegistry;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The actions "create" and "edit" of the module of the components disabled (disabledActions): the tools that create
 * and change the models not listed for a user with the roles of the actions, refused by the call even for a root user
 * (mcp-bundle lists a tool by its role, and a root user has every role); the model still read.
 */
#[CoversClass(ModelAccess::class)]
final class ModelActionsDisabledTest extends ModelTestCase
{
  /**
   * {@inheritDoc}
   *
   * @param array<string, mixed> $options
   */
  protected static function createKernel(array $options = []): KernelInterface
  {
    return new AdminKernel('test', false, withMcp: true, mcpModels: AdminKernel::MCP_MODELS_READ);
  }

  /**
   * testTheActionsDisabled
   *
   * @return void
   */
  public function testTheActionsDisabled(): void
  {
    $text = $this->text();
    $this->save();
    $this->mcpLogin('root');
    $registry = $this->service(ToolRegistry::class);

    self::assertSame('text', $this->call(ModelGetTool::NAME, ['keyname' => 'text'])['keyname']);
    foreach ([ModelCreateTool::NAME => ['model' => ['name' => 'New', 'category' => 'text']], ModelUpdateTool::NAME => ['keyname' => 'text', 'operations' => [['op' => 'set', 'properties' => ['name' => 'No']]]]] as $name => $arguments)
    {
      $tool = $registry->get($name);
      // Listed by the role of the action (a root user has every role), refused by the call
      self::assertNotNull($tool, $name);
      try
      {
        $tool->execute($arguments);
        self::fail("The tool {$name} is refused.");
      }
      catch (McpToolException $exception)
      {
        self::assertSame('content_block.mcp.model_errors.forbidden', $exception->getMessageKey(), $name);
      }
    }
    self::assertSame('Text', $this->reload($text->getId())->getName());
    self::assertSame(1, $this->rows($text::class));
  }

  /**
   * testTheToolsNotListed
   * A user with the roles of the actions disabled: the tools that create and change the models are not listed.
   *
   * @return void
   */
  public function testTheToolsNotListed(): void
  {
    $this->text();
    $this->user('designer', UserInterface::USER_TYPE_ADMIN, ['ROLE_CONTENT_BLOCK_EDITOR', 'ROLE_CONTENT_BLOCK_EDITOR_EDIT', 'ROLE_CONTENT_BLOCK_EDITOR_CREATE']);
    $this->save();
    $this->mcpLogin('designer');
    $registry = $this->service(ToolRegistry::class);

    self::assertNotNull($registry->get(ModelGetTool::NAME));
    self::assertNull($registry->get(ModelCreateTool::NAME));
    self::assertNull($registry->get(ModelUpdateTool::NAME));
  }
}
