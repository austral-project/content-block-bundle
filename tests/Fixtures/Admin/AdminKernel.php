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

namespace Austral\ContentBlockBundle\Tests\Fixtures\Admin;

use Austral\AdminBundle\AustralAdminBundle;
use Austral\CacheBundle\AustralCacheBundle;
use Austral\ContentBlockBundle\AustralContentBlockBundle;
use Austral\ContentBlockBundle\Link\Selector\LinkSelectorProviderInterface;
use Austral\ContentBlockBundle\Target\TargetScopeInterface;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Domain\Domain;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\Group;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\Role;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\WebPage;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity;
use Austral\DesignBundle\AustralDesignBundle;
use Austral\DomainBundle\AustralDomainBundle;
use Austral\EntityBundle\AustralEntityBundle;
use Austral\EntityBundle\EntityManager\EntityManager;
use Austral\EntityFileBundle\AustralEntityFileBundle;
use Austral\EntityFileBundle\File\Import\RemoteFileImporter;
use Austral\EntityTranslateBundle\AustralEntityTranslateBundle;
use Austral\FilterBundle\AustralFilterBundle;
use Austral\FormBundle\AustralFormBundle;
use Austral\HttpBundle\AustralHttpBundle;
use Austral\ListBundle\AustralListBundle;
use Austral\McpBundle\AustralMcpBundle;
use Austral\SecurityBundle\AustralSecurityBundle;
use Austral\SecurityBundle\Entity\Interfaces\GroupInterface;
use Austral\SecurityBundle\Entity\Interfaces\RoleInterface;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\ToolsBundle\AustralToolsBundle;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Psr\Log\LogLevel;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\HttpKernel\Log\Logger;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\TwigComponent\TwigComponentBundle;

/**
 * Application of the functional tests of the admin of the content blocks: admin-bundle on SQLite, the module "pages"
 * (Page, editor of the area "master") and the modules of content-block-bundle, with the cache of cache-bundle
 * (filesystem pool in the cache directory). With $withDomain, domain-bundle too (entity Domain/Domain); with $withMcp,
 * mcp-bundle too (the MCP modules of the pages, of the articles and of the titles of the pages, the pages with rights
 * by object, a scope of the targets; the remote file importer public, to be replaced by a double, its downloads
 * answered by the MockHttpClient "test.remote_file_client"). The tools of the component models with $mcpModels:
 * MCP_MODELS (enabled), MCP_MODELS_OFF (the option austral_content_block.mcp.models false), MCP_MODELS_READ (enabled,
 * the actions "create" and "edit" of the module of the components disabled).
 */
final class AdminKernel extends Kernel
{
  use MicroKernelTrait;

  /**
   * The tools of the component models enabled.
   */
  public const string MCP_MODELS = 'models';

  /**
   * The tools of the component models disabled (the option austral_content_block.mcp.models false).
   */
  public const string MCP_MODELS_OFF = 'models-off';

  /**
   * The tools of the component models enabled, the actions "create" and "edit" of the module of the components
   * disabled.
   */
  public const string MCP_MODELS_READ = 'models-read';

  /**
   * AdminKernel constructor
   *
   * @param string $environment
   * @param bool   $debug
   * @param bool   $withDomain  registers domain-bundle
   * @param bool   $withMcp     registers mcp-bundle
   * @param string $mcpModels   with mcp-bundle: the tools of the component models (MCP_MODELS, MCP_MODELS_OFF, MCP_MODELS_READ)
   */
  public function __construct(string $environment, bool $debug, private readonly bool $withDomain = false, private readonly bool $withMcp = false, private readonly string $mcpModels = self::MCP_MODELS)
  {
    parent::__construct($environment, $debug);
  }

  /**
   * {@inheritDoc}
   */
  public function registerBundles(): iterable
  {
    yield new FrameworkBundle();
    yield new SecurityBundle();
    yield new TwigBundle();
    yield new TwigComponentBundle();
    yield new DoctrineBundle();
    yield new AustralToolsBundle();
    yield new AustralEntityBundle();
    yield new AustralHttpBundle();
    yield new AustralEntityFileBundle();
    yield new AustralEntityTranslateBundle();
    yield new AustralFormBundle();
    yield new AustralListBundle();
    yield new AustralFilterBundle();
    yield new AustralSecurityBundle();
    yield new AustralDesignBundle();
    yield new AustralAdminBundle();
    yield new AustralCacheBundle();
    yield new AustralContentBlockBundle();
    if ($this->withDomain)
    {
      yield new AustralDomainBundle();
    }
    if ($this->withMcp)
    {
      yield new AustralMcpBundle();
    }
  }

  /**
   * {@inheritDoc}
   */
  public function getProjectDir(): string
  {
    return \dirname(__DIR__, 3);
  }

  /**
   * {@inheritDoc}
   */
  public function getCacheDir(): string
  {
    return sys_get_temp_dir().'/austral-content-block-admin-tests/cache'.($this->withDomain ? '-domain' : '').($this->withMcp ? '-mcp' : '').($this->withMcp && self::MCP_MODELS !== $this->mcpModels ? "-{$this->mcpModels}" : '');
  }

  /**
   * {@inheritDoc}
   */
  public function getLogDir(): string
  {
    return sys_get_temp_dir().'/austral-content-block-admin-tests/logs';
  }

  /**
   * {@inheritDoc}
   */
  protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
  {
    $loader->load(function (ContainerBuilder $container): void {
      $container->loadFromExtension('framework', [
        'secret' => 'test-secret',
        'test' => true,
        'http_method_override' => false,
        'handle_all_throwables' => true,
        'php_errors' => ['log' => true],
        'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
        'csrf_protection' => true,
        'form' => true,
        'validation' => ['email_validation_mode' => 'html5'],
        'translator' => ['default_path' => '%kernel.project_dir%/translations', 'fallbacks' => ['en']],
        'default_locale' => 'en',
        'property_access' => true,
        'router' => ['utf8' => true],
      ]);
      $container->loadFromExtension('twig', ['strict_variables' => true]);
      $container->loadFromExtension('twig_component', ['anonymous_template_directory' => 'components/']);
      $container->loadFromExtension('doctrine', [
        'dbal' => ['driver' => 'pdo_sqlite', 'memory' => true],
        'orm' => [
          'mappings' => [
            'ContentBlockTest' => ['type' => 'attribute', 'dir' => \dirname(__DIR__).'/Entity', 'prefix' => 'Austral\ContentBlockBundle\Tests\Fixtures\Entity', 'is_bundle' => false],
            'AdminTest' => ['type' => 'attribute', 'dir' => __DIR__.'/Entity', 'prefix' => 'Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity', 'is_bundle' => false],
          ],
          'resolve_target_entities' => [UserInterface::class => User::class, RoleInterface::class => Role::class, GroupInterface::class => Group::class],
        ],
      ]);
      // The documents of the blocks are private (rule content_block_file): their folder, outside of the public folder
      $container->loadFromExtension('austral_entity_file', ['private' => ['path' => sys_get_temp_dir().'/austral-content-block-admin-tests/storage']]);
      $container->loadFromExtension('austral_cache', []);
      $container->loadFromExtension('austral_content_block', [
        'entities' => [
          'component' => Entity\Component::class,
          'component_value' => Entity\ComponentValue::class,
          'editor_component' => Entity\EditorComponent::class,
          'editor_component_type' => Entity\EditorComponentType::class,
          'library' => Entity\Library::class,
          'library_translate' => Entity\LibraryTranslate::class,
          'navigation' => Entity\Navigation::class,
          'navigation_translate' => Entity\NavigationTranslate::class,
        ],
        'cache' => ['enabled' => true],
        'areas' => ['WebPage' => ['sidebar' => null, 'hero' => ['containers' => ['hero'], 'max' => 1], 'banner' => ['containers' => ['hero'], 'max' => 1, 'auto' => 'hero']]],
      ]);
      $container->loadFromExtension('austral_security', [
        'entities' => ['user' => User::class, 'role' => Role::class, 'group' => Group::class],
      ]);
      $container->loadFromExtension('security', [
        'role_hierarchy' => ['ROLE_ROOT' => ['ROLE_ADMIN_ACCESS', 'ROLE_USER_ACCESS']],
        'password_hashers' => [UserInterface::class => 'plaintext'],
        'providers' => ['austral_security_user' => ['id' => 'austral.security.user_provider']],
        'firewalls' => [
          'austral_admin' => [
            'pattern' => '^%austral_admin.path%',
            'host' => '%austral_admin.host%',
            'lazy' => true,
            'provider' => 'austral_security_user',
            'user_checker' => 'austral.security.user_checker',
            'form_login' => [
              'login_path' => 'austral_admin_security_login',
              'check_path' => 'austral_admin_security_login',
              'default_target_path' => 'austral_admin_index',
              'enable_csrf' => true,
            ],
            'logout' => ['path' => 'austral_admin_security_logout', 'target' => 'austral_admin_security_login'],
          ],
        ],
        'access_control' => [
          ['path' => '^%austral_admin.path%/(login|logout|password)', 'host' => '%austral_admin.host%', 'roles' => 'PUBLIC_ACCESS'],
          ['path' => '^%austral_admin.path%', 'host' => '%austral_admin.host%', 'roles' => 'ROLE_ADMIN_ACCESS'],
        ],
      ]);
      $container->loadFromExtension('austral_admin', [
        'build' => __DIR__.'/build/entrypoints.json',
        'languages' => ['content' => []],
        'modules' => [
          'pages' => [
            'name' => 'Pages',
            'class' => PageAdmin::class,
            'entity_manager' => 'test.entity_manager.page',
            'navigation' => ['position' => 10],
          ],
        ],
      ]);

      if ($this->withDomain)
      {
        $container->setParameter('austral.entity.domain.class', Domain::class);
        $container->loadFromExtension('doctrine', ['orm' => ['mappings' => [
          'DomainTest' => ['type' => 'attribute', 'dir' => __DIR__.'/Domain', 'prefix' => 'Austral\ContentBlockBundle\Tests\Fixtures\Admin\Domain', 'is_bundle' => false],
        ]]]);
        $container->loadFromExtension('austral_domain', ['cache' => false]);
      }

      if ($this->withMcp)
      {
        // The pages, the articles (translated, their translations carry the blocks), the pages without the editor of
        // their blocks in their form, the pages with the rights by object
        $container->loadFromExtension('austral_admin', ['modules' => [
          'articles' => ['name' => 'Articles', 'class' => ArticleAdmin::class, 'entity_manager' => 'test.entity_manager.article'],
          'page-titles' => ['name' => 'Page titles', 'class' => PageTitleAdmin::class, 'entity_manager' => 'test.entity_manager.page'],
          'locked-pages' => ['name' => 'Locked pages', 'class' => PageAdmin::class, 'entity_manager' => 'test.entity_manager.page', 'objectRights' => true],
        ]]);
        // "pages-master": the area "master" only; "pages-hidden": every area excluded; "pages-off": the tool of the blocks
        // disabled; "pages-read": the tool that changes the blocks disabled
        $container->loadFromExtension('austral_mcp', ['modules' => [
          'pages' => ['admin_module' => 'pages'],
          'articles' => ['admin_module' => 'articles'],
          'titles' => ['admin_module' => 'page-titles'],
          'pages-master' => ['admin_module' => 'pages', 'fields' => ['exclude' => ['contentBlocks_hero', 'contentBlocks_banner']]],
          'pages-hidden' => ['admin_module' => 'pages', 'fields' => ['exclude' => ['contentBlocks_master', 'contentBlocks_hero', 'contentBlocks_banner']]],
          'pages-off' => ['admin_module' => 'pages', 'extra_actions' => ['blocks_get' => false]],
          'pages-read' => ['admin_module' => 'pages', 'extra_actions' => ['blocks_update' => false]],
          'locked' => ['admin_module' => 'locked-pages'],
        ]]);
        // The tools of the component models
        $container->loadFromExtension('austral_content_block', ['mcp' => ['models' => self::MCP_MODELS_OFF !== $this->mcpModels]]);
        if (self::MCP_MODELS_READ === $this->mcpModels)
        {
          $container->loadFromExtension('austral_admin', ['modules' => ['content-block' => ['children' => ['editor-component' => ['disabledActions' => ['create', 'edit']]]]]]);
        }
        $container->register(LockedPageObjectRight::class, LockedPageObjectRight::class)->addTag('austral.admin.object_right');
        $container->register(PrivateTargetScope::class, PrivateTargetScope::class)->addTag(TargetScopeInterface::TAG);
        // The files given by URL to the MCP tools: downloaded by a MockHttpClient (its responses set by the tests), or
        // the importer replaced by a double
        $container->register('test.remote_file_client', MockHttpClient::class)->setPublic(true);
        $container->addCompilerPass(new class implements CompilerPassInterface {
          public function process(ContainerBuilder $container): void
          {
            $container->getDefinition(RemoteFileImporter::class)->setArgument('$httpClient', new Reference('test.remote_file_client'))->setPublic(true);
          }
        });
        $container->register('test.entity_manager.article', EntityManager::class)
          ->setArguments([new Reference('doctrine.orm.entity_manager'), new Reference('event_dispatcher'), Entity\Article::class])
          ->setPublic(true);
        $container->register(ArticleAdmin::class, ArticleAdmin::class)->addTag('austral.admin')->setPublic(true);
        $container->register(PageTitleAdmin::class, PageTitleAdmin::class)->addTag('austral.admin')->setPublic(true);
      }

      // The critical errors only (a 500) on the output of the tests
      $container->register('logger', Logger::class)->setArguments([LogLevel::CRITICAL, 'php://stderr']);
      $container->register('test.entity_manager.page', EntityManager::class)
        ->setArguments([new Reference('doctrine.orm.entity_manager'), new Reference('event_dispatcher'), WebPage::class])
        ->setPublic(true);
      $container->register(PageAdmin::class, PageAdmin::class)->addTag('austral.admin')->setPublic(true);
      // The pages of a site in the selector of the internal links (a tree, as website-bundle), instead of the group of
      // the target WebPage of content-block
      $container->register(SiteLinkSelectorProvider::class, SiteLinkSelectorProvider::class)
        ->setArgument('$entityManager', new Reference('doctrine.orm.entity_manager'))
        ->addTag(LinkSelectorProviderInterface::TAG, ['priority' => 10]);
    });
  }

  /**
   * {@inheritDoc}
   */
  protected function configureRoutes(RoutingConfigurator $routes): void
  {
    $routes->import('.', 'austral_admin');
    $routes->import('@AustralEntityFileBundle/config/routes.yaml');
  }
}
