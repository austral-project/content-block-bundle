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
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\OAuth\Scope;
use Austral\McpBundle\Tool\ToolRegistry;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * The rights of the tools of the models: the actions of the module of the components ("list" to read, "create",
 * "edit"), the access to the admin, the scopes mcp:read and mcp:write.
 */
#[CoversClass(ModelAccess::class)]
#[CoversClass(ModelGetTool::class)]
#[CoversClass(ModelCreateTool::class)]
#[CoversClass(ModelUpdateTool::class)]
final class ModelRightsTest extends ModelTestCase
{
  /**
   * The tools of the models.
   */
  private const array TOOLS = [ModelGetTool::NAME, ModelCreateTool::NAME, ModelUpdateTool::NAME];

  /**
   * testTheToolsOfEachUser
   * A tool by action of the module granted: none without the module, get with "list", update with "edit", create with
   * "create"; the roles of the tools are the roles of the actions of the module.
   *
   * @return void
   */
  public function testTheToolsOfEachUser(): void
  {
    $this->text();
    $this->user('reader', UserInterface::USER_TYPE_ADMIN, ['ROLE_CONTENT_BLOCK_EDITOR']);
    $this->user('designer', UserInterface::USER_TYPE_ADMIN, ['ROLE_CONTENT_BLOCK_EDITOR', 'ROLE_CONTENT_BLOCK_EDITOR_EDIT']);
    $this->user('creator', UserInterface::USER_TYPE_ADMIN, ['ROLE_CONTENT_BLOCK_EDITOR', 'ROLE_CONTENT_BLOCK_EDITOR_CREATE']);
    $this->user('orphan', UserInterface::USER_TYPE_ADMIN, ['ROLE_CONTENT_BLOCK_EDITOR_EDIT']);
    $this->save();
    $registry = $this->service(ToolRegistry::class);
    $tools = fn (): array => array_values(array_intersect(self::TOOLS, array_keys($registry->all())));

    $this->mcpLogin('visitor');
    self::assertSame([], $tools());
    $this->mcpLogin('editor');
    self::assertSame([], $tools(), 'The rights of the pages only.');
    $this->mcpLogin('orphan');
    self::assertSame([ModelUpdateTool::NAME], $tools(), 'Listed by the role of the action.');
    self::assertSame('content_block.mcp.model_errors.forbidden', $this->failure(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => []])->getMessageKey(), 'The action "edit" needs the role "list" of the module.');
    $this->mcpLogin('reader');
    self::assertSame([ModelGetTool::NAME], $tools());
    self::assertSame('text', $this->call(ModelGetTool::NAME, ['keyname' => 'text'])['keyname']);
    $this->mcpLogin('designer');
    self::assertSame([ModelGetTool::NAME, ModelUpdateTool::NAME], $tools());
    self::assertSame('Text 3', $this->call(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [['op' => 'set', 'properties' => ['name' => 'Text 3']]]])['model']['name']);
    $this->mcpLogin('creator');
    self::assertSame([ModelGetTool::NAME, ModelCreateTool::NAME], $tools());
    self::assertSame('new', $this->call(ModelCreateTool::NAME, ['model' => ['keyname' => 'new', 'name' => 'New', 'category' => 'text']])['model']['keyname']);
    $this->mcpLogin('root');
    self::assertSame(self::TOOLS, $tools());
  }

  /**
   * testTheRightCheckedByTheCall
   * A tool kept from a call of a user with the right, called for a user without it: refused by the call itself
   * (Module::isGranted() and the access to the admin), nothing saved.
   *
   * @return void
   */
  public function testTheRightCheckedByTheCall(): void
  {
    $text = $this->text();
    $this->user('reader', UserInterface::USER_TYPE_ADMIN, ['ROLE_CONTENT_BLOCK_EDITOR']);
    $this->save();
    $this->mcpLogin('root');
    $get = $this->tool(ModelGetTool::NAME);
    $create = $this->tool(ModelCreateTool::NAME);
    $update = $this->tool(ModelUpdateTool::NAME);

    $this->token('reader');
    foreach ([[$create, ['model' => ['name' => 'New', 'category' => 'text']], 'create'], [$update, ['keyname' => 'text', 'operations' => [['op' => 'set', 'properties' => ['name' => 'No']]]], 'edit']] as [$tool, $arguments, $action])
    {
      try
      {
        $tool->execute($arguments);
        self::fail("The action {$action} is refused.");
      }
      catch (McpToolException $exception)
      {
        self::assertSame('content_block.mcp.model_errors.forbidden', $exception->getMessageKey());
        self::assertSame(['%action%' => $action], $exception->getParameters());
      }
    }
    self::assertSame('text', $get->execute(['keyname' => 'text'])['keyname'] ?? null);

    $this->token('visitor');
    try
    {
      $get->execute(['keyname' => 'text']);
      self::fail('The action list is refused.');
    }
    catch (McpToolException $exception)
    {
      self::assertSame('content_block.mcp.model_errors.forbidden', $exception->getMessageKey());
    }
    self::assertSame('Text', $this->reload($text->getId())->getName());
    self::assertSame(1, $this->rows(EditorComponent::class));
  }

  /**
   * testTheScopes
   * content_block_model_get with the scope mcp:read; content_block_model_create and content_block_model_update need
   * mcp:write.
   *
   * @return void
   */
  public function testTheScopes(): void
  {
    $this->text();
    $this->save();
    $registry = $this->service(ToolRegistry::class);
    self::assertSame(Scope::READ, $registry->requiredScope(ModelGetTool::NAME));
    self::assertSame(Scope::WRITE, $registry->requiredScope(ModelCreateTool::NAME));
    self::assertSame(Scope::WRITE, $registry->requiredScope(ModelUpdateTool::NAME));

    $this->mcpLogin('root');
    $request = $this->service(RequestStack::class)->getMainRequest();
    self::assertNotNull($request);
    $request->attributes->set(Scope::ATTRIBUTE, [Scope::READ]);
    $registry->reset();
    self::assertSame([ModelGetTool::NAME], array_values(array_intersect(self::TOOLS, array_keys($registry->all()))));
    self::assertNull($registry->get(ModelUpdateTool::NAME));
    self::assertNull($registry->get(ModelCreateTool::NAME));
    self::assertSame('text', $this->call(ModelGetTool::NAME, ['keyname' => 'text'])['keyname']);

    $request->attributes->set(Scope::ATTRIBUTE, [Scope::READ, Scope::WRITE]);
    $registry->reset();
    self::assertSame(self::TOOLS, array_values(array_intersect(self::TOOLS, array_keys($registry->all()))));
  }

  /**
   * token
   * The user of the request changed, the tools kept.
   *
   * @param string $username
   *
   * @return void
   */
  private function token(string $username): void
  {
    $user = $this->doctrine()->getRepository(User::class)->findOneBy(['username' => $username]);
    self::assertInstanceOf(User::class, $user);
    $this->service(TokenStorageInterface::class)->setToken(new UsernamePasswordToken($user, 'austral_mcp', $user->getRoles()));
  }
}
