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

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Tests\Bridge\Admin\Functional\AdminTestCase;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\AdminKernel;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use Austral\Contracts\File\FileInterface;
use Austral\EntityFileBundle\Exception\RemoteFileImportException;
use Austral\EntityFileBundle\File\Import\RemoteFileImporter;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Tool\RegisteredTool;
use Austral\McpBundle\Tool\ToolRegistry;
use Austral\McpBundle\Translation\McpTranslator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Tests of the MCP tools of the blocks, on AdminKernel with mcp-bundle: the MCP modules "pages" (editors of the areas
 * "master", "hero" and "banner"), "articles" (translated, the translations carry the blocks), "titles" (the pages
 * without editor in their form) and "locked" (the pages with rights by object). The tools are called as the MCP server calls them, for the user of the request.
 */
abstract class McpTestCase extends AdminTestCase
{
  /**
   * @var list<array{fieldname: string, url: string, alt: string|null}> files imported by the double of the importer
   */
  protected array $imports = [];

  /**
   * {@inheritDoc}
   *
   * @param array<string, mixed> $options
   */
  protected static function createKernel(array $options = []): KernelInterface
  {
    return new AdminKernel('test', false, withMcp: true);
  }

  /**
   * mcpLogin
   * The user becomes the user of a request of the MCP server.
   *
   * @param string $username
   *
   * @return void
   */
  protected function mcpLogin(string $username): void
  {
    $user = $this->doctrine()->getRepository(User::class)->findOneBy(['username' => $username]);
    self::assertInstanceOf(User::class, $user);
    $this->service(TokenStorageInterface::class)->setToken(new UsernamePasswordToken($user, 'austral_mcp', $user->getRoles()));
    $requestStack = $this->service(RequestStack::class);
    while (null !== $requestStack->pop())
    {
      continue;
    }
    $requestStack->push(Request::create('https://www.austral.test/mcp', 'POST'));
    $this->service(ToolRegistry::class)->reset();
  }

  /**
   * tool
   * A tool granted to the user logged in.
   *
   * @param string $name
   *
   * @return RegisteredTool
   */
  protected function tool(string $name): RegisteredTool
  {
    $tool = $this->service(ToolRegistry::class)->get($name);
    self::assertNotNull($tool, "The tool {$name} is not granted.");

    return $tool;
  }

  /**
   * call
   * The result of a tool, an object.
   *
   * @param string               $name
   * @param array<string, mixed> $arguments
   *
   * @return array<string, mixed>
   */
  protected function call(string $name, array $arguments = []): array
  {
    $result = $this->tool($name)->execute($arguments);
    self::assertIsArray($result);

    return $result;
  }

  /**
   * failure
   * The error of a tool that the AI reads.
   *
   * @param string               $name
   * @param array<string, mixed> $arguments
   *
   * @return McpToolException
   */
  protected function failure(string $name, array $arguments = []): McpToolException
  {
    try
    {
      $this->call($name, $arguments);
    }
    catch (McpToolException $exception)
    {
      return $exception;
    }
    self::fail("The tool {$name} did not fail.");
  }

  /**
   * message
   * A message as the AI reads it: translated by the MCP translator.
   *
   * @param string                $key
   * @param array<string, string> $parameters
   * @param string|null           $domain     the domain of the admin by default
   *
   * @return string
   */
  protected function message(string $key, array $parameters = [], ?string $domain = null): string
  {
    return $this->service(McpTranslator::class)->trans($key, $parameters, $domain);
  }

  /**
   * importer
   * The remote file importer replaced by a double: the files given by URL are imported without network nor disk, their
   * name written into the value (imports()); an address with "refused" is refused, as RemoteFileImporter refuses a
   * type. Call it before the first call of a tool.
   *
   * @return void
   */
  protected function importer(): void
  {
    $this->imports = [];
    $importer = $this->createMock(RemoteFileImporter::class);
    $importer->method('import')->willReturnCallback(function (FileInterface $object, string $fieldname, string $url, ?string $alt = null): string {
      if (str_contains($url, 'refused'))
      {
        throw new RemoteFileImportException(RemoteFileImportException::MIME_TYPE, ['%mimeType%' => 'text/html', '%accepted%' => 'JPEG, PNG']);
      }
      $this->imports[] = ['fieldname' => $fieldname, 'url' => $url, 'alt' => $alt];
      $name = basename((string) parse_url($url, \PHP_URL_PATH));
      if ($object instanceof ComponentValueInterface && 'image' === $fieldname)
      {
        $object->setImage($name)->setImageReelname($name)->setImageAlt($alt);
      }
      elseif ($object instanceof ComponentValueInterface)
      {
        $object->setFile($name)->setFileReelname($name);
      }

      return $name;
    });
    static::getContainer()->set(RemoteFileImporter::class, $importer);
  }

  /**
   * json
   * A result as the AI reads it: decoded from its JSON.
   *
   * @param array<string, mixed> $result
   *
   * @return array<string, mixed>
   */
  protected static function json(array $result): array
  {
    $decoded = json_decode((string) json_encode($result), true);
    self::assertIsArray($decoded);

    return $decoded;
  }

  /**
   * service
   *
   * @template T of object
   *
   * @param class-string<T> $id
   *
   * @return T
   */
  protected function service(string $id): object
  {
    $service = static::getContainer()->get($id);
    self::assertInstanceOf($id, $service);

    return $service;
  }

  /**
   * field
   * A field of a component.
   *
   * @param EditorComponent          $editorComponent
   * @param string                   $keyname
   * @param string                   $type
   * @param array<string, mixed>     $options
   * @param EditorComponentType|null $parent          list or group
   *
   * @return EditorComponentType
   */
  protected function field(EditorComponent $editorComponent, string $keyname, string $type, array $options = [], ?EditorComponentType $parent = null): EditorComponentType
  {
    $field = new EditorComponentType();
    $field->setKeyname($keyname)->setName(ucfirst($keyname))->setType($type)->setOptions($options)->setPosition($editorComponent->getFields()->count() + 1);
    $editorComponent->addField($field);
    $parent?->addChild($field);
    $this->doctrine()->persist($field);

    return $field;
  }

  /**
   * block
   * A block of an area of an owner.
   *
   * @param ComponentsInterface $owner
   * @param EditorComponent     $editorComponent
   * @param Component|null      $parent
   * @param int                 $position
   * @param string              $area
   * @param string|null         $slot            slot of a layout block
   *
   * @return Component
   */
  protected function block(ComponentsInterface $owner, EditorComponent $editorComponent, ?Component $parent = null, int $position = 0, string $area = ComponentsInterface::DEFAULT_AREA, ?string $slot = null): Component
  {
    $component = new Component();
    $component->setEditorComponent($editorComponent)->setPosition($position);
    $owner->addComponent($area, $component);
    $parent?->addChild($component, $slot);
    $this->doctrine()->persist($component);

    return $component;
  }
}
