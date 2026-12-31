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

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\AdminKernel;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\Group;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\Role;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\ErrorHandler\ErrorHandler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionFactoryInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Functional tests of the admin of the content blocks, on AdminKernel (SQLite in memory): requests handled by the
 * kernel (no browser-kit in the dependencies), a session cookie, the HTML read with \Dom\HTMLDocument.
 */
abstract class AdminTestCase extends KernelTestCase
{
  /**
   * @var array<string, string> cookies of the "browser"
   */
  private array $cookies = [];

  /**
   * {@inheritDoc}
   *
   * @param array<string, mixed> $options
   */
  protected static function createKernel(array $options = []): KernelInterface
  {
    return new AdminKernel('test', false);
  }

  /**
   * setUp
   * The schema, the users "root", "editor" (roles of editorRoles()) and "visitor" (admin access only).
   *
   * @return void
   */
  protected function setUp(): void
  {
    self::bootKernel();
    $doctrine = $this->doctrine();
    $schemaTool = new SchemaTool($doctrine);
    $metadata = $doctrine->getMetadataFactory()->getAllMetadata();
    $schemaTool->createSchema($metadata);
    $this->user('root', UserInterface::USER_TYPE_ROOT);
    $this->user('editor', UserInterface::USER_TYPE_ADMIN, static::editorRoles());
    $this->user('visitor', UserInterface::USER_TYPE_ADMIN, []);
    $doctrine->flush();
    $doctrine->clear();
    $this->cookies = [];
    // The render pool of cache-bundle (filesystem: the array pools are reset between two requests) starts empty
    $pool = static::getContainer()->get('austral_cache.render');
    self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
    $pool->clear();
  }

  /**
   * editorRoles
   * Roles of the user "editor".
   *
   * @return list<string>
   */
  protected static function editorRoles(): array
  {
    return ['ROLE_PAGES', 'ROLE_PAGES_EDIT', 'ROLE_CONTENT_BLOCK_PREVIEW'];
  }

  /**
   * doctrine
   *
   * @return EntityManagerInterface
   */
  protected function doctrine(): EntityManagerInterface
  {
    $doctrine = static::getContainer()->get('doctrine.orm.entity_manager');
    self::assertInstanceOf(EntityManagerInterface::class, $doctrine);

    return $doctrine;
  }

  /**
   * user
   *
   * @param string       $username
   * @param string       $type
   * @param list<string> $roles
   *
   * @return User
   */
  protected function user(string $username, string $type, array $roles = []): User
  {
    $doctrine = $this->doctrine();
    $user = new User();
    $user->setUsername($username)->setEmail("{$username}@austral.dev")->setIsActive(true)->setTypeUser($type)->setLanguage('en');
    $user->setPassword('secret');
    if ([] !== $roles)
    {
      $group = new Group();
      $group->setName("Group {$username}")->setKeyname("group-{$username}");
      foreach ($roles as $name)
      {
        $role = $doctrine->getRepository(Role::class)->findOneBy(['role' => $name]);
        if (!$role instanceof Role)
        {
          $role = new Role();
          $role->setRole($name)->setName($name);
          $doctrine->persist($role);
        }
        $group->addRole($role);
      }
      $doctrine->persist($group);
      $user->addGroup($group);
    }
    $doctrine->persist($user);
    $doctrine->flush();

    return $user;
  }

  /**
   * editorComponent
   *
   * @param string                $keyname
   * @param bool                  $isContainer
   * @param array<string, string> $fields      types by keyname
   *
   * @return EditorComponent
   */
  protected function editorComponent(string $keyname, bool $isContainer = false, array $fields = []): EditorComponent
  {
    $editorComponent = new EditorComponent();
    $editorComponent->setKeyname($keyname)->setName(ucfirst($keyname))->setIsContainer($isContainer)->setIsEnabled(true);
    $editorComponent->setTemplate('web', "{$keyname}.html.twig");
    $this->doctrine()->persist($editorComponent);
    $position = 0;
    foreach ($fields as $fieldKeyname => $type)
    {
      $field = new EditorComponentType();
      $field->setKeyname($fieldKeyname)->setName(ucfirst($fieldKeyname))->setType($type)->setPosition(++$position);
      $editorComponent->addField($field);
      $this->doctrine()->persist($field);
    }

    return $editorComponent;
  }

  /**
   * component
   *
   * @param ComponentsInterface $owner
   * @param EditorComponent     $editorComponent
   * @param Component|null      $parent
   * @param int                 $position
   *
   * @return Component
   */
  protected function component(ComponentsInterface $owner, EditorComponent $editorComponent, ?Component $parent = null, int $position = 0): Component
  {
    $component = new Component();
    $component->setEditorComponent($editorComponent)->setPosition($position);
    $owner->addComponent('master', $component);
    $parent?->addChild($component);
    $this->doctrine()->persist($component);

    return $component;
  }

  /**
   * value
   *
   * @param Component   $component
   * @param string      $keyname
   * @param string|null $content
   *
   * @return ComponentValue
   */
  protected function value(Component $component, string $keyname, ?string $content): ComponentValue
  {
    $field = $component->getEditorComponent()?->getFields()->filter(static fn ($field): bool => $keyname === $field->getKeyname())->first();
    self::assertInstanceOf(EditorComponentType::class, $field);
    $value = new ComponentValue();
    $value->setEditorComponentType($field)->setContent($content);
    $component->addComponentValue($value);
    $this->doctrine()->persist($value);

    return $value;
  }

  /**
   * save
   *
   * @return void
   */
  protected function save(): void
  {
    $this->doctrine()->flush();
    $this->doctrine()->clear();
  }

  /**
   * login
   * The token of the user in the session of the firewall "austral_admin".
   *
   * @param string $username
   *
   * @return void
   */
  protected function login(string $username): void
  {
    $user = $this->doctrine()->getRepository(User::class)->findOneBy(['username' => $username]);
    self::assertInstanceOf(User::class, $user);
    $factory = static::getContainer()->get('session.factory');
    self::assertInstanceOf(SessionFactoryInterface::class, $factory);
    $session = $factory->createSession();
    $token = new UsernamePasswordToken($user, 'austral_admin', $user->getRoles());
    $session->set('_security_austral_admin', serialize($token));
    $session->save();
    $this->cookies[$session->getName()] = $session->getId();
  }

  /**
   * request
   *
   * @param string               $method
   * @param string               $uri
   * @param array<string, mixed> $parameters
   * @param array<string, mixed> $files
   * @param array<string, mixed> $server
   *
   * @return Response
   */
  protected function request(string $method, string $uri, array $parameters = [], array $files = [], array $server = []): Response
  {
    $this->doctrine()->clear();
    $request = Request::create($uri, $method, $parameters, $this->cookies, $files, $server);
    $kernel = self::$kernel;
    self::assertNotNull($kernel);
    $response = $kernel->handle($request);
    foreach ($response->headers->getCookies() as $cookie)
    {
      $this->cookies[$cookie->getName()] = (string) $cookie->getValue();
    }
    $this->doctrine()->clear();

    return $response;
  }

  /**
   * csrfToken
   * The CSRF token of the admin, read from a page of the admin.
   *
   * @param string $url
   *
   * @return string
   */
  protected function csrfToken(string $url = '/austral-admin/'): string
  {
    $meta = self::html($this->request('GET', $url))->querySelector('meta[name="austral-admin-csrf-token"]');
    self::assertNotNull($meta, "No CSRF token on {$url}.");

    return (string) $meta->getAttribute('content');
  }

  /**
   * flashes
   * The texts of the flash messages of a page.
   *
   * @param Response $response
   *
   * @return string
   */
  protected static function flashes(Response $response): string
  {
    $texts = [];
    foreach (self::html($response)->querySelectorAll('[data-notification] .notification-text, [class*="flash"], [role="alert"], [data-flash], .toast, .message') as $flash)
    {
      $texts[] = trim((string) $flash->textContent);
    }

    return implode(' | ', $texts);
  }

  /**
   * html
   *
   * @param Response $response
   *
   * @return \Dom\HTMLDocument
   */
  protected static function html(Response $response): \Dom\HTMLDocument
  {
    return \Dom\HTMLDocument::createFromString((string) $response->getContent(), \LIBXML_NOERROR);
  }

  /**
   * formValues
   * The values a browser sends for a form (without the inputs of the <template>): name => value, in their order.
   *
   * @param \Dom\Element $form
   *
   * @return list<array{string, string}>
   */
  protected static function formValues(\Dom\Element $form): array
  {
    $values = [];
    foreach ($form->querySelectorAll('input[name], select[name], textarea[name]') as $input)
    {
      if (null !== $input->closest('template') || $input->hasAttribute('disabled'))
      {
        continue;
      }
      $name = (string) $input->getAttribute('name');
      $type = strtolower((string) $input->getAttribute('type'));
      if ('select' === strtolower($input->localName))
      {
        $selected = $input->querySelector('option[selected]') ?? $input->querySelector('option');
        $values[] = [$name, null === $selected ? '' : (string) ($selected->getAttribute('value') ?? $selected->textContent)];
        continue;
      }
      if ('textarea' === strtolower($input->localName))
      {
        $values[] = [$name, (string) $input->textContent];
        continue;
      }
      if (\in_array($type, ['checkbox', 'radio'], true) && !$input->hasAttribute('checked'))
      {
        continue;
      }
      if (\in_array($type, ['submit', 'button', 'file', 'image', 'reset'], true))
      {
        continue;
      }
      $values[] = [$name, (string) $input->getAttribute('value')];
    }

    return $values;
  }

  /**
   * parameters
   * name => value pairs as the parameters of a POST (names with brackets).
   *
   * @param list<array{string, string}> $values
   *
   * @return array<string, mixed>
   */
  protected static function parameters(array $values): array
  {
    $query = implode('&', array_map(static fn (array $value): string => rawurlencode($value[0]).'='.rawurlencode($value[1]), $values));
    parse_str($query, $parameters);

    /* @var array<string, mixed> $parameters */
    return $parameters;
  }

  /**
   * tearDown
   * FrameworkBundle registers the ErrorHandler of Symfony as exception handler: removed after the test.
   *
   * @return void
   */
  protected function tearDown(): void
  {
    parent::tearDown();
    while (true)
    {
      $handler = set_exception_handler(static fn (\Throwable $exception) => null);
      restore_exception_handler();
      if (!\is_array($handler) || !$handler[0] instanceof ErrorHandler)
      {
        return;
      }
      restore_exception_handler();
    }
  }
}
