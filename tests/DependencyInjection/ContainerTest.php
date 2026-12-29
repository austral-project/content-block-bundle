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

namespace Austral\ContentBlockBundle\Tests\DependencyInjection;

use Austral\AdminBundle\AustralAdminBundle;
use Austral\AdminBundle\Twig\BuildExtension;
use Austral\CacheBundle\AustralCacheBundle;
use Austral\CacheBundle\Cache\RenderCache;
use Austral\CacheBundle\Event\CacheRebuildEvent;
use Austral\ContentBlockBundle\Area\AreaRegistry;
use Austral\ContentBlockBundle\AustralContentBlockBundle;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\ContentBlockCacheAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\ContentBlockPreviewAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\EditorComponentAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\LibraryAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\LinkSelectorAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\NavigationAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\RestrictionChoicesAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorStateFactory;
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\Builder\LinkFieldFormBuilder;
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\FieldFormBuilderInterface;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockBlockType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockEditorType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockRowsType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockRowType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockStylesType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\EditorComponentFieldType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\StyleAxesType;
use Austral\ContentBlockBundle\Bridge\Admin\Listener\AreasCheckListener;
use Austral\ContentBlockBundle\Bridge\Admin\Listener\DashboardListener;
use Austral\ContentBlockBundle\Bridge\Admin\Listener\EditorSaveListener;
use Austral\ContentBlockBundle\Bridge\Admin\Listener\InUseExceptionListener;
use Austral\ContentBlockBundle\Bridge\Admin\Restriction\RestrictionChoices;
use Austral\ContentBlockBundle\Bridge\Admin\Twig\ContentBlockAdminExtension;
use Austral\ContentBlockBundle\Bridge\Admin\Usage\UsageFinder;
use Austral\ContentBlockBundle\Bridge\Domain\ContentBlockVariantProvider;
use Austral\ContentBlockBundle\Bridge\Domain\DomainFilterListener;
use Austral\ContentBlockBundle\Bridge\Domain\DomainProvider;
use Austral\ContentBlockBundle\Bridge\Domain\DomainTargetScope;
use Austral\ContentBlockBundle\Bridge\GraphicItems\GraphicItem;
use Austral\ContentBlockBundle\Bridge\GraphicItems\GraphicItemFieldFormBuilder;
use Austral\ContentBlockBundle\Bridge\GraphicItems\GraphicItemPicto;
use Austral\ContentBlockBundle\Bridge\GraphicItems\GraphicItemType;
use Austral\ContentBlockBundle\Bridge\Mcp\Action\BlocksGetAction;
use Austral\ContentBlockBundle\Bridge\Mcp\Action\BlocksUpdateAction;
use Austral\ContentBlockBundle\Bridge\Mcp\Editor\EditorFormLocator;
use Austral\ContentBlockBundle\Bridge\Mcp\McpBlocksActionProvider;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelAccess;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelEditor;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelErrors;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelFormData;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelGuard;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelReader;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelSaver;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelSchema;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelUsage;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelValues;
use Austral\ContentBlockBundle\Bridge\Mcp\Read\BlocksReader;
use Austral\ContentBlockBundle\Bridge\Mcp\Read\ValueReader;
use Austral\ContentBlockBundle\Bridge\Mcp\Schema\ValueSchemaFactory;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ComponentsCatalogTool;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ModelCreateTool;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ModelGetTool;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ModelUpdateTool;
use Austral\ContentBlockBundle\Bridge\Mcp\Write\BlockSettingsWriter;
use Austral\ContentBlockBundle\Bridge\Mcp\Write\BlocksWriter;
use Austral\ContentBlockBundle\Bridge\Mcp\Write\EditorErrors;
use Austral\ContentBlockBundle\Bridge\Mcp\Write\TargetReferences;
use Austral\ContentBlockBundle\Bridge\Mcp\Write\ValueWriter;
use Austral\ContentBlockBundle\Bridge\Seo\ContentBlockFaqPageType;
use Austral\ContentBlockBundle\Bridge\Seo\ContentBlockItemListResolver;
use Austral\ContentBlockBundle\Bridge\Seo\ContentBlockJsonLdReader;
use Austral\ContentBlockBundle\Cache\ContentBlockCache;
use Austral\ContentBlockBundle\Cache\ContentBlockCacheListener;
use Austral\ContentBlockBundle\Cache\ContentBlockCacheTags;
use Austral\ContentBlockBundle\Cache\TreeSerializer;
use Austral\ContentBlockBundle\DataProvider\DataProviderInterface;
use Austral\ContentBlockBundle\DataProvider\DataProviderRegistry;
use Austral\ContentBlockBundle\DependencyInjection\AustralContentBlockExtension;
use Austral\ContentBlockBundle\DependencyInjection\Compiler\ValueClassesPass;
use Austral\ContentBlockBundle\DependencyInjection\Configuration;
use Austral\ContentBlockBundle\Domain\DomainProviderInterface;
use Austral\ContentBlockBundle\Domain\NoDomainProvider;
use Austral\ContentBlockBundle\Domain\OwnerDomainsInterface;
use Austral\ContentBlockBundle\Embed\EmbedUrlValidator;
use Austral\ContentBlockBundle\Entity\ContentBlockEntities;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Field\FieldTypeInterface;
use Austral\ContentBlockBundle\Field\FieldTypeRegistry;
use Austral\ContentBlockBundle\Field\Type\AddressType;
use Austral\ContentBlockBundle\Field\Type\ButtonType;
use Austral\ContentBlockBundle\Field\Type\ChoiceType;
use Austral\ContentBlockBundle\Field\Type\CodeType;
use Austral\ContentBlockBundle\Field\Type\ColorType;
use Austral\ContentBlockBundle\Field\Type\DateTimeType;
use Austral\ContentBlockBundle\Field\Type\DateType;
use Austral\ContentBlockBundle\Field\Type\EmailType;
use Austral\ContentBlockBundle\Field\Type\EmbedType;
use Austral\ContentBlockBundle\Field\Type\FileType;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\ContentBlockBundle\Field\Type\ImageType;
use Austral\ContentBlockBundle\Field\Type\ListType;
use Austral\ContentBlockBundle\Field\Type\NumberType;
use Austral\ContentBlockBundle\Field\Type\ObjectsType;
use Austral\ContentBlockBundle\Field\Type\ObjectType;
use Austral\ContentBlockBundle\Field\Type\PeriodType;
use Austral\ContentBlockBundle\Field\Type\PhoneType;
use Austral\ContentBlockBundle\Field\Type\SeparateType;
use Austral\ContentBlockBundle\Field\Type\SwitchType;
use Austral\ContentBlockBundle\Field\Type\TextareaType;
use Austral\ContentBlockBundle\Field\Type\TextType;
use Austral\ContentBlockBundle\Field\Type\TimeType;
use Austral\ContentBlockBundle\Field\Type\TitleType;
use Austral\ContentBlockBundle\Field\Type\UrlType;
use Austral\ContentBlockBundle\Field\Type\VideoType;
use Austral\ContentBlockBundle\Field\Type\WysiwygType;
use Austral\ContentBlockBundle\Html\WysiwygSanitizer;
use Austral\ContentBlockBundle\Link\LinkFactory;
use Austral\ContentBlockBundle\Link\LinkPlaceholderResolver;
use Austral\ContentBlockBundle\Link\LinkSigner;
use Austral\ContentBlockBundle\Link\Selector\LinkSelector;
use Austral\ContentBlockBundle\Link\Selector\LinkSelectorProviderInterface;
use Austral\ContentBlockBundle\Link\Selector\TargetLinkSelectorProvider;
use Austral\ContentBlockBundle\Listener\DoctrineListener;
use Austral\ContentBlockBundle\Listener\EntityManagerListener;
use Austral\ContentBlockBundle\Listener\EntityMappingListener;
use Austral\ContentBlockBundle\Listener\FileOwnerListener;
use Austral\ContentBlockBundle\Loader\ComponentLoader;
use Austral\ContentBlockBundle\Loader\LibraryLoader;
use Austral\ContentBlockBundle\Media\ImageUrlGenerator;
use Austral\ContentBlockBundle\Object\ObjectResolver;
use Austral\ContentBlockBundle\Owner\OwnerClassResolver;
use Austral\ContentBlockBundle\Owner\OwnerResolver;
use Austral\ContentBlockBundle\Placement\PlacementRules;
use Austral\ContentBlockBundle\Render\ContentBlockRenderer;
use Austral\ContentBlockBundle\Render\RenderContextFactory;
use Austral\ContentBlockBundle\Render\TemplateResolver;
use Austral\ContentBlockBundle\Style\StyleResolver;
use Austral\ContentBlockBundle\Target\ContentBlockTargets;
use Austral\ContentBlockBundle\Target\MappingTargetProvider;
use Austral\ContentBlockBundle\Target\TargetEntities;
use Austral\ContentBlockBundle\Target\TargetScopeInterface;
use Austral\ContentBlockBundle\Tests\Fixtures\CachedValue;
use Austral\ContentBlockBundle\Tests\Fixtures\ContentBlockKit;
use Austral\ContentBlockBundle\Tests\Fixtures\DoctrineExtensionStub;
use Austral\ContentBlockBundle\Tree\TreeBuilder;
use Austral\ContentBlockBundle\Twig\ContentBlockExtension;
use Austral\ContentBlockBundle\Twig\ContentBlockRuntime;
use Austral\ContentBlockBundle\Video\OEmbedResolver;
use Austral\ContentBlockBundle\Video\VideoUrlParser;
use Austral\DomainBundle\Scope\DomainScopeFilter;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\EntityBundle\Event\EntityManagerEvent;
use Austral\EntityBundle\Event\EntityMappingEvent;
use Austral\EntityBundle\Mapping\Mapping;
use Austral\EntityFileBundle\DependencyInjection\AustralEntityFileExtension;
use Austral\EntityFileBundle\DependencyInjection\Compiler\EntityFileCompiler;
use Austral\EntityFileBundle\Event\FileOwnerEvent;
use Austral\EntityFileBundle\File\Link\Generator;
use Austral\EntityFileBundle\File\Link\ThumbnailSigner;
use Austral\McpBundle\AustralMcpBundle;
use Austral\SeoBundle\AustralSeoBundle;
use Austral\SeoBundle\JsonLd\Mapping\ItemListResolverInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * The services are defined explicitly: a missing or misnamed argument only shows up when the container is compiled
 * or the service is created. This test loads the extension, compiles the container and creates every service of the
 * bundle, with and without the bridge of domain-bundle.
 */
#[CoversClass(AustralContentBlockExtension::class)]
#[CoversClass(AustralContentBlockBundle::class)]
final class ContainerTest extends TestCase
{
  /**
   * Class of domain-bundle in kernel.bundles.
   */
  private const string DOMAIN_BUNDLE = 'Austral\\DomainBundle\\AustralDomainBundle';

  /**
   * Class of graphic-items-bundle in kernel.bundles.
   */
  private const string GRAPHIC_ITEMS_BUNDLE = 'Austral\\GraphicItemsBundle\\AustralGraphicItemsBundle';

  /**
   * Services of the application and of the other bundles, set after the compilation.
   */
  private const array EXTERNAL_SERVICES = [
    'doctrine.orm.entity_manager' => EntityManagerInterface::class,
    'twig' => Environment::class,
    'request_stack' => RequestStack::class,
    Generator::class => Generator::class,
    ThumbnailSigner::class => ThumbnailSigner::class,
    'austral.entity.mapping' => Mapping::class,
  ];

  /**
   * Public aliases: the supported way to get a service from the container.
   */
  private const array PUBLIC_ALIASES = [
    'austral.content_block.library_loader' => LibraryLoader::class,
    'austral.content_block.loader' => ComponentLoader::class,
    'austral.content_block.renderer' => ContentBlockRenderer::class,
  ];

  /**
   * Services that keep values of a request (memoised): reset between two requests.
   */
  private const array RESET_SERVICES = [DoctrineListener::class, LinkPlaceholderResolver::class, ObjectResolver::class, ContentBlockRenderer::class, TargetEntities::class, LinkSelector::class];

  /**
   * Services that keep values read once for the whole application (the targets of the mapping of the entities, the
   * classes of the owners of blocks in the metadata of Doctrine): never reset, the only mutable properties allowed.
   */
  private const array MEMO_PROPERTIES = [ContentBlockTargets::class => ['targets'], OwnerClassResolver::class => ['classes']];

  /**
   * The built-in field types (tag austral_content_block.field_type).
   */
  private const array FIELD_TYPES = [
    AddressType::class, ButtonType::class, ChoiceType::class, CodeType::class, ColorType::class, DateTimeType::class, DateType::class,
    EmailType::class, EmbedType::class, FileType::class, GroupType::class, ImageType::class, ListType::class,
    NumberType::class, ObjectsType::class, ObjectType::class, PeriodType::class, PhoneType::class, SeparateType::class,
    SwitchType::class, TextareaType::class, TextType::class, TimeType::class, TitleType::class, UrlType::class,
    VideoType::class, WysiwygType::class,
  ];

  /**
   * @return iterable<string, array{class-string, bool}>
   */
  public static function serviceIds(): iterable
  {
    foreach ([false, true] as $withDomain)
    {
      foreach (self::bundleServices($withDomain, $withDomain) as $class)
      {
        yield ($withDomain ? 'with domain and graphic-items: ' : '').$class => [$class, $withDomain];
      }
    }
  }

  /**
   * testEveryServiceCanBeCreated
   *
   * @param class-string $class
   * @param bool         $withDomain
   *
   * @return void
   */
  #[DataProvider('serviceIds')]
  public function testEveryServiceCanBeCreated(string $class, bool $withDomain): void
  {
    self::assertInstanceOf($class, $this->compiledContainer(withDomain: $withDomain, withGraphicItems: $withDomain)->get($class));
  }

  /**
   * testTheBundleDefinesNoOtherService
   *
   * @return void
   */
  public function testTheBundleDefinesNoOtherService(): void
  {
    foreach ([false, true] as $withDomain)
    {
      $ids = [];
      foreach (self::loadExtension(withDomain: $withDomain, withGraphicItems: $withDomain)->getDefinitions() as $id => $definition)
      {
        if (str_starts_with($id, 'Austral\\ContentBlockBundle\\') || str_starts_with($id, 'austral.content_block.'))
        {
          $ids[] = $id;
        }
      }
      sort($ids);

      $expected = self::bundleServices($withDomain, $withDomain);
      sort($expected);

      self::assertSame($expected, $ids);
    }
  }

  /**
   * testTheAdminBridgeIsLoadedOnlyWithAdminBundle
   * The services of the administration with admin-bundle only; the builders of graphic-items-bundle with it too.
   *
   * @return void
   */
  public function testTheAdminBridgeIsLoadedOnlyWithAdminBundle(): void
  {
    $admins = [EditorComponentAdmin::class, LibraryAdmin::class, NavigationAdmin::class, ContentBlockCacheAdmin::class, ContentBlockPreviewAdmin::class, RestrictionChoicesAdmin::class, LinkSelectorAdmin::class];
    $without = self::loadExtension();
    foreach (array_keys($without->getDefinitions()) as $id)
    {
      self::assertStringStartsNotWith('Austral\\ContentBlockBundle\\Bridge\\Admin\\', $id);
      self::assertStringStartsNotWith('austral.entity_manager.content_block.', $id);
    }

    $with = self::loadExtension(withAdmin: true);
    foreach ($admins as $admin)
    {
      self::assertTrue($with->getDefinition($admin)->hasTag('austral.admin'), $admin);
    }
    foreach ([ContentBlockEditorType::class, ContentBlockBlockType::class, ContentBlockRowsType::class, ContentBlockRowType::class, ContentBlockStylesType::class, StyleAxesType::class, EditorComponentFieldType::class] as $formType)
    {
      self::assertTrue($with->getDefinition($formType)->hasTag('form.type'), $formType);
    }
    foreach (['editor_component', 'library', 'navigation'] as $name)
    {
      self::assertTrue($with->getDefinition("austral.entity_manager.content_block.{$name}")->isPublic(), 'Fetched by its name by the admin.');
    }
    foreach ([EditorStateFactory::class, RestrictionChoices::class] as $id)
    {
      self::assertSame([['method' => 'reset']], $with->getDefinition($id)->getTag('kernel.reset'), $id);
      self::assertContains(ResetInterface::class, class_implements($id), $id);
    }
    self::assertTrue($with->getDefinition(EditorSaveListener::class)->hasTag('kernel.event_listener'));
    self::assertTrue($with->getDefinition(InUseExceptionListener::class)->hasTag('kernel.event_listener'));
    self::assertSame([['event' => 'austral.admin.dashboard', 'method' => 'dashboard']], $with->getDefinition(DashboardListener::class)->getTag('kernel.event_listener'), 'The action "Add a navigation".');
    self::assertSame([['event' => 'austral.admin.configuration_check', 'method' => 'configurationCheck']], $with->getDefinition(AreasCheckListener::class)->getTag('kernel.event_listener'), 'The areas on the configuration page.');
    self::assertSame('%austral_content_block.areas%', $with->getDefinition(AreaRegistry::class)->getArgument('$areas'));
    self::assertSame('%austral_content_block.area_limits%', $with->getDefinition(AreaRegistry::class)->getArgument('$limits'));
    self::assertSame(AreaRegistry::class, (string) $with->getDefinition(PlacementRules::class)->getArgument('$areas'));
    self::assertSame('%kernel.debug%', $with->getDefinition(ContentBlockEditorType::class)->getArgument('$debug'), 'An area not declared: an exception in debug.');
    self::assertArrayHasKey(FieldFormBuilderInterface::class, $with->getAutoconfiguredInstanceof(), 'The builders of the application.');
    self::assertTrue($with->getAutoconfiguredInstanceof()[FieldFormBuilderInterface::class]->hasTag(FieldFormBuilderInterface::TAG));
    self::assertFalse($with->hasDefinition(GraphicItemFieldFormBuilder::class));
    self::assertSame(LinkFieldFormBuilder::class, $with->getDefinition(LinkFieldFormBuilder::class)->getClass() ?? LinkFieldFormBuilder::class);
    $admin = $with->getDefinition(EditorComponentAdmin::class);
    self::assertSame('%austral_content_block.categories%', $admin->getArgument('$categories'));
    self::assertSame('%austral_content_block.categories%', $with->getDefinition(EditorStateFactory::class)->getArgument('$categories'));
    self::assertSame(GraphicItemPicto::class, (string) $admin->getArgument('$graphicItemPicto'), 'Optional: the picto of the components with graphic-items-bundle only.');
    self::assertSame(GraphicItemPicto::class, (string) $with->getDefinition(LibraryAdmin::class)->getArgument('$graphicItemPicto'), 'Optional: the picto of the libraries too.');
    self::assertFalse($with->hasDefinition(GraphicItemPicto::class));
    self::assertSame(array_keys(Configuration::DEFAULT_CATEGORIES), array_keys($with->getParameter('austral_content_block.categories')));

    $withPictos = self::loadExtension(withGraphicItems: true, withAdmin: true);
    self::assertTrue($withPictos->hasDefinition(GraphicItemPicto::class));
    self::assertTrue($withPictos->hasDefinition(GraphicItemFieldFormBuilder::class));
    self::assertSame(LinkFieldFormBuilder::class, $withPictos->getDefinition(LinkFieldFormBuilder::class)->getClass() ?? LinkFieldFormBuilder::class, 'The link builder has no picto: the same with graphic-items-bundle.');
  }

  /**
   * testTheCacheIsLoadedOnlyWithCacheBundle
   * Without cache-bundle the renderer has no cache (behaviour of lot 2); with it, the services of cache.yaml, the
   * argument $cache of the renderer and the public alias of the button of the admin.
   *
   * @return void
   */
  public function testTheCacheIsLoadedOnlyWithCacheBundle(): void
  {
    $cacheServices = [ContentBlockCacheTags::class, TreeSerializer::class, ContentBlockCache::class, ContentBlockCacheListener::class];
    $without = self::loadExtension();
    foreach ($cacheServices as $id)
    {
      self::assertFalse($without->hasDefinition($id), $id);
    }
    self::assertFalse($without->hasAlias('austral.content_block.cache'));
    $arguments = $without->getDefinition(ContentBlockRenderer::class)->getArguments();
    self::assertNull($arguments['$cache'] ?? null);
    self::assertFalse($without->getParameter('austral_content_block.cache.enabled'));

    $with = self::loadExtension([['cache' => ['enabled' => true]]], withCache: true);
    foreach ($cacheServices as $id)
    {
      self::assertTrue($with->hasDefinition($id), $id);
    }
    self::assertTrue($with->getParameter('austral_content_block.cache.enabled'));
    self::assertSame(ContentBlockCache::class, (string) $with->getDefinition(ContentBlockRenderer::class)->getArgument('$cache'));
    self::assertSame(ContentBlockCache::class, (string) $with->getAlias('austral.content_block.cache'));
    self::assertTrue($with->getAlias('austral.content_block.cache')->isPublic());
    $cache = $with->getDefinition(ContentBlockCache::class);
    self::assertSame(RenderCache::class, (string) $cache->getArgument('$renderCache'));
    self::assertSame('austral_cache.render', (string) $cache->getArgument('$pool'));
    self::assertSame('%austral_content_block.cache.enabled%', $cache->getArgument('$enabled'));
    self::assertSame([['event' => CacheRebuildEvent::EVENT_REBUILD, 'method' => 'onRebuild']], $cache->getTag('kernel.event_listener'));
    $listener = $with->getDefinition(ContentBlockCacheListener::class);
    self::assertSame([['event' => 'onFlush'], ['event' => 'postFlush']], $listener->getTag('doctrine.event_listener'));
    self::assertSame([['method' => 'reset']], $listener->getTag('kernel.reset'));
    self::assertSame(ContentBlockTargets::class, (string) $with->getDefinition(ContentBlockCacheTags::class)->getArgument('$targets'));
    self::assertSame('%kernel.secret%', $cache->getArgument('$secret'));
    self::assertSame('%kernel.secret%', $with->getDefinition(TreeSerializer::class)->getArgument('$secret'));
    self::assertSame('%'.ValueClassesPass::PARAMETER.'%', $with->getDefinition(TreeSerializer::class)->getArgument('$valueClasses'));
    self::assertSame([], $with->getParameter(ValueClassesPass::PARAMETER));
    self::assertSame([GraphicItem::class], self::loadExtension(withGraphicItems: true, withCache: true)->getParameter(ValueClassesPass::PARAMETER), 'The value class of the bridge of graphic-items-bundle.');
    self::assertSame([], $without->getParameter(ValueClassesPass::PARAMETER));
    $with->setDefinition('app.value', new Definition(\stdClass::class)->addTag(ValueClassesPass::TAG, ['class' => CachedValue::class]));

    foreach ($with->getDefinitions() as $id => $definition)
    {
      if (str_starts_with($id, 'Austral\\ContentBlockBundle\\'))
      {
        $definition->setPublic(true);
      }
    }
    $with->compile();
    $with->set('doctrine.orm.entity_manager', $this->createStub(EntityManagerInterface::class));
    $with->set('twig', new Environment(new ArrayLoader()));
    $with->set('request_stack', new RequestStack());
    $with->set(Generator::class, new \ReflectionClass(Generator::class)->newInstanceWithoutConstructor());
    $with->set(ThumbnailSigner::class, new ThumbnailSigner('test-secret'));
    $with->set('austral.entity.mapping', new \ReflectionClass(Mapping::class)->newInstanceWithoutConstructor());
    $pool = new TagAwareAdapter(new ArrayAdapter());
    $with->set(RenderCache::class, new RenderCache($pool, 0));
    $with->set('austral_cache.render', $pool);
    $service = $with->get('austral.content_block.cache');
    self::assertInstanceOf(ContentBlockCache::class, $service);
    self::assertTrue($service->isEnabled());
    self::assertInstanceOf(ContentBlockRenderer::class, $with->get(ContentBlockRenderer::class));
    self::assertInstanceOf(ContentBlockCacheListener::class, $with->get(ContentBlockCacheListener::class));
    self::assertSame([CachedValue::class], $with->getParameter(ValueClassesPass::PARAMETER), 'Merged by ValueClassesPass (registered by the bundle).');
  }

  /**
   * testTheDomainBridgeIsLoadedOnlyWithDomainBundle
   * The filter by domain is given before the listener of domain-bundle (priority 0) reads it.
   *
   * @return void
   */
  public function testTheDomainBridgeIsLoadedOnlyWithDomainBundle(): void
  {
    self::assertFalse(self::loadExtension()->hasDefinition(DomainFilterListener::class));
    self::assertSame(
      [['event' => EntityMappingEvent::EVENT_AUSTRAL_ENTITY_INITIALISE_MAPPING, 'method' => 'mapping', 'priority' => 100]],
      self::loadExtension(withDomain: true)->getDefinition(DomainFilterListener::class)->getTag('kernel.event_listener')
    );
    self::assertFalse(self::loadExtension(withAdmin: true)->hasDefinition(ContentBlockVariantProvider::class));
    self::assertFalse(self::loadExtension(withDomain: true)->hasDefinition(ContentBlockVariantProvider::class));
    self::assertTrue(self::loadExtension(withDomain: true, withAdmin: true)->getDefinition(ContentBlockVariantProvider::class)->hasTag('austral.admin.module_variants'));
  }

  /**
   * testTheSeoBridgeIsLoadedOnlyWithSeoBundle
   * The JSON-LD of the blocks (bridge of seo-bundle) only when AustralSeoBundle is enabled: the reader of the blocks
   * (reset between two requests, the cache of the trees and the logger optional), the type FAQPage of the catalog and
   * the resolver of the lists of the pages, tagged for seo-bundle; the parameter austral_content_block.json_ld tells
   * the admin to offer the role JSON-LD of the fields.
   *
   * @return void
   */
  public function testTheSeoBridgeIsLoadedOnlyWithSeoBundle(): void
  {
    $services = [ContentBlockJsonLdReader::class, ContentBlockFaqPageType::class, ContentBlockItemListResolver::class];
    $without = self::loadExtension();
    foreach ($services as $id)
    {
      self::assertFalse($without->hasDefinition($id), $id);
    }
    self::assertFalse($without->getParameter('austral_content_block.json_ld'));

    $with = self::loadExtension(withSeo: true);
    self::assertTrue($with->getParameter('austral_content_block.json_ld'));
    self::assertSame($services, array_values(array_diff(array_keys($with->getDefinitions()), array_keys($without->getDefinitions()))), 'Only the services of the bridge.');
    $reader = $with->getDefinition(ContentBlockJsonLdReader::class);
    self::assertSame([['method' => 'reset']], $reader->getTag('kernel.reset'));
    self::assertContains(ResetInterface::class, class_implements(ContentBlockJsonLdReader::class));
    // The data providers (ItemListDataProviderInterface) and the factory of their context: required references
    foreach (['$componentLoader' => ComponentLoader::class, '$ownerResolver' => OwnerResolver::class, '$areaRegistry' => AreaRegistry::class, '$objectResolver' => ObjectResolver::class, '$dataProviders' => DataProviderRegistry::class, '$contextFactory' => RenderContextFactory::class] as $argument => $id)
    {
      $reference = $reader->getArgument($argument);
      self::assertInstanceOf(Reference::class, $reference, $argument);
      self::assertSame($id, (string) $reference, $argument);
      self::assertSame(ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, $reference->getInvalidBehavior(), "{$argument}: required.");
      self::assertTrue($with->hasDefinition($id) || $with->hasAlias($id), "{$argument}: {$id} exists.");
    }
    $parameters = array_map(static fn (\ReflectionParameter $parameter): string => $parameter->getName(), new \ReflectionMethod(ContentBlockJsonLdReader::class, '__construct')->getParameters());
    self::assertSame(['componentLoader', 'ownerResolver', 'areaRegistry', 'objectResolver', 'dataProviders', 'contextFactory', 'cache', 'logger'], $parameters, 'The required arguments before the optional ones.');
    foreach (new \ReflectionMethod(ContentBlockJsonLdReader::class, '__construct')->getParameters() as $parameter)
    {
      self::assertSame(\in_array($parameter->getName(), ['cache', 'logger'], true), $parameter->isOptional(), $parameter->getName());
    }
    foreach (['$cache' => ContentBlockCache::class, '$logger' => 'logger'] as $argument => $id)
    {
      $reference = $reader->getArgument($argument);
      self::assertInstanceOf(Reference::class, $reference);
      self::assertSame($id, (string) $reference);
      self::assertSame(ContainerInterface::IGNORE_ON_INVALID_REFERENCE, $reference->getInvalidBehavior(), "{$argument}: optional.");
    }
    self::assertTrue($with->getDefinition(ContentBlockFaqPageType::class)->hasTag('austral_seo.json_ld_type'));
    self::assertTrue($with->getDefinition(ContentBlockItemListResolver::class)->hasTag(ItemListResolverInterface::TAG));
    self::assertSame(ContentBlockJsonLdReader::class, (string) $with->getDefinition(ContentBlockFaqPageType::class)->getArgument('$reader'));
    self::assertSame(ContentBlockJsonLdReader::class, (string) $with->getDefinition(ContentBlockItemListResolver::class)->getArgument('$reader'));
    foreach ($services as $id)
    {
      self::assertFalse($with->getDefinition($id)->isPublic(), $id);
    }

    // The role JSON-LD in the admin of the components
    self::assertSame('%austral_content_block.json_ld%', self::loadExtension(withAdmin: true)->getDefinition(EditorComponentAdmin::class)->getArgument('$jsonLd'));
    self::assertSame('%austral_content_block.json_ld%', self::loadExtension(withAdmin: true, withSeo: true)->getDefinition(EditorComponentAdmin::class)->getArgument('$jsonLd'));

    // The services can be created
    $compiled = $this->compiledContainer(withSeo: true);
    foreach ($services as $id)
    {
      self::assertInstanceOf($id, $compiled->get($id));
    }
  }

  /**
   * testTheMcpBridgeIsLoadedOnlyWithMcpBundleAndAdminBundle
   * The MCP tools of the blocks (bridge of mcp-bundle) only when AustralMcpBundle and AustralAdminBundle are enabled:
   * they read the blocks through the editor of the admin. The provider of the module actions and the catalogue are
   * tagged for mcp-bundle; every service is private and explicit.
   *
   * @return void
   */
  public function testTheMcpBridgeIsLoadedOnlyWithMcpBundleAndAdminBundle(): void
  {
    $services = [
      McpBlocksActionProvider::class, BlocksGetAction::class, BlocksUpdateAction::class, ComponentsCatalogTool::class, EditorFormLocator::class, BlocksReader::class, ValueReader::class,
      ValueSchemaFactory::class, BlocksWriter::class, BlockSettingsWriter::class, ValueWriter::class, TargetReferences::class, EditorErrors::class,
    ];
    foreach ([self::loadExtension(), self::loadExtension(withAdmin: true), self::loadExtension(withMcp: true)] as $without)
    {
      foreach ($services as $id)
      {
        self::assertFalse($without->hasDefinition($id), $id);
      }
    }

    $withAdmin = self::loadExtension(withAdmin: true);
    $with = self::loadExtension(withAdmin: true, withMcp: true);
    self::assertSame($services, array_values(array_diff(array_keys($with->getDefinitions()), array_keys($withAdmin->getDefinitions()))), 'Only the services of the bridge.');
    foreach ($services as $id)
    {
      $definition = $with->getDefinition($id);
      self::assertFalse($definition->isPublic(), $id);
      self::assertFalse($definition->isAutowired(), $id);
      self::assertFalse($definition->isAutoconfigured(), $id);
    }
    self::assertTrue($with->getDefinition(McpBlocksActionProvider::class)->hasTag('austral.mcp.module_action_provider'));
    self::assertTrue($with->getDefinition(ComponentsCatalogTool::class)->hasTag('austral.mcp.tool'));
  }

  /**
   * testTheToolsOfTheModelsAreLoadedOnlyWithTheirOption
   * The MCP tools of the component models only with the option austral_content_block.mcp.models (false by default),
   * with mcp-bundle and admin-bundle; tagged for mcp-bundle, every service private and explicit.
   *
   * @return void
   */
  public function testTheToolsOfTheModelsAreLoadedOnlyWithTheirOption(): void
  {
    $services = [
      ModelGetTool::class, ModelCreateTool::class, ModelUpdateTool::class, ModelAccess::class, ModelReader::class, ModelSchema::class, ModelEditor::class,
      ModelValues::class, ModelUsage::class, ModelGuard::class, ModelSaver::class, ModelFormData::class, ModelErrors::class,
    ];
    $option = [['entities' => ContentBlockKit::ENTITIES, 'mcp' => ['models' => true]]];
    foreach ([self::loadExtension(withAdmin: true, withMcp: true), self::loadExtension($option, withAdmin: true), self::loadExtension($option, withMcp: true)] as $without)
    {
      foreach ($services as $id)
      {
        self::assertFalse($without->hasDefinition($id), $id);
      }
    }

    $withoutOption = self::loadExtension(withAdmin: true, withMcp: true);
    $with = self::loadExtension($option, withAdmin: true, withMcp: true);
    self::assertSame($services, array_values(array_diff(array_keys($with->getDefinitions()), array_keys($withoutOption->getDefinitions()))), 'Only the services of the tools of the models.');
    foreach ($services as $id)
    {
      $definition = $with->getDefinition($id);
      self::assertFalse($definition->isPublic(), $id);
      self::assertFalse($definition->isAutowired(), $id);
      self::assertFalse($definition->isAutoconfigured(), $id);
      self::assertFalse($definition->hasTag('kernel.reset'), $id);
      foreach (new \ReflectionClass($id)->getProperties() as $property)
      {
        self::assertTrue($property->isReadOnly() || $property->isStatic(), \sprintf('%s::$%s', $id, $property->getName()));
      }
    }
    foreach ([ModelGetTool::class, ModelCreateTool::class, ModelUpdateTool::class] as $tool)
    {
      self::assertTrue($with->getDefinition($tool)->hasTag('austral.mcp.tool'), $tool);
    }
    self::assertFalse(self::loadExtension(withAdmin: true, withMcp: true)->hasDefinition(ModelGetTool::class), 'Disabled by default.');
  }

  /**
   * testTheDoctrineListener
   *
   * @return void
   */
  public function testTheDoctrineListener(): void
  {
    self::assertSame(
      [['event' => 'preRemove'], ['event' => 'postRemove'], ['event' => 'postFlush']],
      self::loadExtension()->getDefinition(DoctrineListener::class)->getTag('doctrine.event_listener')
    );
    self::assertSame(
      [['event' => EntityManagerEvent::EVENT_DUPLICATE, 'method' => 'duplicate']],
      self::loadExtension()->getDefinition(EntityManagerListener::class)->getTag('kernel.event_listener')
    );
  }

  /**
   * testTheUpgradeFrom31IsNotInTheBundle
   * The migration of the data of 3.1 is in austral/upgrade-bundle (development tool).
   *
   * @return void
   */
  public function testTheUpgradeFrom31IsNotInTheBundle(): void
  {
    $container = self::loadExtension(withDomain: true);

    self::assertSame([], $container->findTaggedServiceIds('console.command'));
    self::assertDirectoryDoesNotExist(\dirname(__DIR__, 2).'/src/Migration');
    self::assertDirectoryDoesNotExist(\dirname(__DIR__, 2).'/src/Command');
  }

  /**
   * testOnlyTheDocumentedAliasesArePublic
   *
   * @return void
   */
  public function testOnlyTheDocumentedAliasesArePublic(): void
  {
    $container = self::loadExtension(withDomain: true, withGraphicItems: true);

    foreach ($container->getDefinitions() as $id => $definition)
    {
      if (str_starts_with($id, 'Austral\\ContentBlockBundle\\'))
      {
        self::assertFalse($definition->isPublic(), \sprintf('The service "%s" must be private.', $id));
        self::assertFalse($definition->isAutowired(), $id);
        self::assertFalse($definition->isAutoconfigured(), $id);
      }
    }

    $aliases = [];
    foreach ($container->getAliases() as $id => $alias)
    {
      if (str_starts_with((string) $alias, 'Austral\\ContentBlockBundle\\'))
      {
        if ($alias->isPublic())
        {
          $aliases[$id] = (string) $alias;
        }
        else
        {
          self::assertContains($id, [DomainProviderInterface::class, OwnerDomainsInterface::class], 'The only private aliases: the provider of the domain.');
        }
      }
    }
    ksort($aliases);

    self::assertSame(self::PUBLIC_ALIASES, $aliases);
  }

  /**
   * testNoServiceReadsTheDatabaseWhenItIsCreated
   *
   * @return void
   */
  public function testNoServiceReadsTheDatabaseWhenItIsCreated(): void
  {
    $entityManager = $this->createMock(EntityManagerInterface::class);
    $entityManager->expects(self::never())->method(self::anything());
    $container = $this->compiledContainer(withDomain: true, withGraphicItems: true, entityManager: $entityManager);

    foreach (self::bundleServices(true, true) as $class)
    {
      self::assertInstanceOf($class, $container->get($class));
    }
  }

  /**
   * testTheServicesKeepNoStateBetweenTwoRequests
   * A service that keeps values of a request is reset (kernel.reset, ResetInterface); the other ones have only
   * read-only properties.
   *
   * @return void
   */
  public function testTheServicesKeepNoStateBetweenTwoRequests(): void
  {
    $container = self::loadExtension(withDomain: true, withGraphicItems: true);

    foreach (self::bundleServices(true, true) as $class)
    {
      if (\in_array($class, self::RESET_SERVICES, true))
      {
        self::assertSame([['method' => 'reset']], $container->getDefinition($class)->getTag('kernel.reset'), $class);
        self::assertContains(ResetInterface::class, class_implements($class), $class);
        continue;
      }
      self::assertFalse($container->getDefinition($class)->hasTag('kernel.reset'), $class);
      foreach (new \ReflectionClass($class)->getProperties() as $property)
      {
        if ($property->getDeclaringClass()->getName() === $class && !$property->isStatic() && !\in_array($property->getName(), self::MEMO_PROPERTIES[$class] ?? [], true))
        {
          self::assertTrue($property->isReadOnly(), \sprintf('%s::$%s', $class, $property->getName()));
        }
      }
    }
  }

  /**
   * testTheFieldTypesAndTheDataProviders
   * The built-in field types are tagged; those of the application are tagged by autoconfiguration.
   *
   * @return void
   */
  public function testTheFieldTypesAndTheDataProviders(): void
  {
    $container = self::loadExtension(withGraphicItems: true);

    $tagged = array_keys($container->findTaggedServiceIds(FieldTypeInterface::TAG));
    sort($tagged);
    $expected = [...self::FIELD_TYPES, GraphicItemType::class];
    sort($expected);
    self::assertSame($expected, $tagged);
    self::assertSame('austral_content_block.field_type', FieldTypeInterface::TAG);
    self::assertSame('austral_content_block.data_provider', DataProviderInterface::TAG);
    foreach ([FieldTypeInterface::class => FieldTypeInterface::TAG, DataProviderInterface::class => DataProviderInterface::TAG] as $interface => $tag)
    {
      $instanceof = $container->getAutoconfiguredInstanceof()[$interface] ?? null;
      self::assertNotNull($instanceof, $interface);
      self::assertSame([$tag => [[]]], $instanceof->getTags());
    }

    $registry = $this->compiledContainer(withGraphicItems: true)->get(FieldTypeRegistry::class);
    self::assertInstanceOf(FieldTypeRegistry::class, $registry);
    foreach ([...self::FIELD_TYPES, GraphicItemType::class] as $class)
    {
      self::assertTrue($registry->has($class::getName()), $class);
      self::assertInstanceOf($class, $registry->get($class::getName()));
    }
  }

  /**
   * testTheGraphicItemsBridgeIsLoadedOnlyWithGraphicItemsBundle
   *
   * @return void
   */
  public function testTheGraphicItemsBridgeIsLoadedOnlyWithGraphicItemsBundle(): void
  {
    self::assertFalse(self::loadExtension()->hasDefinition(GraphicItemType::class));
    self::assertTrue(self::loadExtension(withGraphicItems: true)->getDefinition(GraphicItemType::class)->hasTag(FieldTypeInterface::TAG));
    $registry = $this->compiledContainer()->get(FieldTypeRegistry::class);
    self::assertInstanceOf(FieldTypeRegistry::class, $registry);
    self::assertFalse($registry->has(GraphicItemType::getName()));
  }

  /**
   * testTheDomainProvider
   * Without domain-bundle the libraries and navigations are not filtered by domain.
   *
   * @return void
   */
  public function testTheDomainProvider(): void
  {
    self::assertSame(NoDomainProvider::class, (string) self::loadExtension()->getAlias(DomainProviderInterface::class));
    $withDomain = self::loadExtension(withDomain: true);
    self::assertSame(DomainProvider::class, (string) $withDomain->getAlias(DomainProviderInterface::class));
    self::assertSame(DomainsManagement::class, (string) $withDomain->getDefinition(DomainProvider::class)->getArgument('$domainsManagement'));
    self::assertTrue($withDomain->getDefinition(DomainTargetScope::class)->hasTag(TargetScopeInterface::TAG), 'The targets that the user may choose: those of his domains.');
    self::assertSame(DomainProviderInterface::class, (string) $withDomain->getDefinition(LibraryLoader::class)->getArgument('$domainProvider'));
  }

  /**
   * testTheSanitizerOfTheWysiwyg
   *
   * @return void
   */
  public function testTheSanitizerOfTheWysiwyg(): void
  {
    self::assertNull(self::loadExtension()->getDefinition(WysiwygSanitizer::class)->getArgument('$sanitizer'), 'The rule "html" of entity-bundle by default.');
    $argument = self::loadExtension([['wysiwyg' => ['sanitizer' => 'html_sanitizer.sanitizer.app.content']]])->getDefinition(WysiwygSanitizer::class)->getArgument('$sanitizer');
    self::assertInstanceOf(Reference::class, $argument);
    self::assertSame('html_sanitizer.sanitizer.app.content', (string) $argument);
  }

  /**
   * testTheTwigExtension
   *
   * @return void
   */
  public function testTheTwigExtension(): void
  {
    $container = self::loadExtension();

    self::assertTrue($container->getDefinition(ContentBlockExtension::class)->hasTag('twig.extension'));
    self::assertTrue($container->getDefinition(ContentBlockRuntime::class)->hasTag('twig.runtime'));
    self::assertSame('@AustralContentBlock/container/default.html.twig', EditorComponentInterface::DEFAULT_CONTAINER_TEMPLATE);
    self::assertFileExists(\dirname(__DIR__, 2).'/templates/container/default.html.twig', 'The template of the default container created by the upgrade.');
  }

  /**
   * testTheExternalServices
   * The optional services of the application are optional references.
   *
   * @return void
   */
  public function testTheExternalServices(): void
  {
    $container = self::loadExtension();

    self::assertFalse($container->hasParameter('austral_content_block.links.allowed_entities'), 'Replaced by the attribute ContentBlockTarget.');
    self::assertSame(LinkSigner::class, (string) $container->getDefinition(LinkPlaceholderResolver::class)->getArgument('$linkSigner'));
    self::assertSame(ContentBlockTargets::class, (string) $container->getDefinition(LinkPlaceholderResolver::class)->getArgument('$targets'));
    self::assertSame(ObjectResolver::class, (string) $container->getDefinition(LinkPlaceholderResolver::class)->getArgument('$objectResolver'));
    self::assertSame('%kernel.secret%', $container->getDefinition(LinkSigner::class)->getArgument('$secret'));
    self::assertSame(ThumbnailSigner::class, (string) $container->getDefinition(ImageUrlGenerator::class)->getArgument('$thumbnailSigner'), 'The signer of entity-file-bundle, checked by its controller.');
    self::assertSame(MappingTargetProvider::class, (string) $container->getDefinition(ContentBlockTargets::class)->getArgument('$provider'));
    self::assertSame('austral.entity.mapping', (string) $container->getDefinition(MappingTargetProvider::class)->getArgument('$mapping'));
    self::assertSame(['$embedUrlValidator' => EmbedUrlValidator::class], array_map('strval', $container->getDefinition(VideoUrlParser::class)->getArguments()), 'No request stack: the host of the request is never trusted.');
    self::assertSame(LinkFactory::class, (string) $container->getDefinition(WysiwygType::class)->getArgument('$linkFactory'));
    self::assertFalse($container->getDefinition(ContentBlockTargets::class)->hasTag('kernel.reset'), 'Read once for the application.');
    self::assertSame([['priority' => 0]], $container->getDefinition(TargetLinkSelectorProvider::class)->getTag(LinkSelectorProviderInterface::TAG), 'The targets: the lowest priority, replaced by website-bundle and the application.');
    self::assertInstanceOf(TaggedIteratorArgument::class, $container->getDefinition(LinkSelector::class)->getArgument('$providers'));
    self::assertSame(LinkSelectorProviderInterface::TAG, $container->getDefinition(LinkSelector::class)->getArgument('$providers')->getTag());
    self::assertArrayHasKey(LinkSelectorProviderInterface::class, $container->getAutoconfiguredInstanceof(), 'The providers of the application are found by their interface.');
    self::assertSame('%austral_content_block.template_namespaces%', $container->getDefinition(TemplateResolver::class)->getArgument('$namespaces'));
    self::assertSame(['AustralContentBlock'], $container->getParameter('austral_content_block.template_namespaces'));
    self::assertSame(
      [['event' => EntityMappingEvent::EVENT_AUSTRAL_ENTITY_INITIALISE_MAPPING, 'method' => 'mapping']],
      $container->getDefinition(EntityMappingListener::class)->getTag('kernel.event_listener'),
      'The attribute ContentBlockTarget is read with the mapping of entity-bundle.'
    );
    self::assertSame('%austral_content_block.embed.allowed_hosts%', $container->getDefinition(EmbedUrlValidator::class)->getArgument('$allowedHosts'));
    foreach ([[LinkPlaceholderResolver::class, '$linkResolver'], [OEmbedResolver::class, '$httpClient'], [ComponentLoader::class, '$logger']] as [$class, $argument])
    {
      $reference = $container->getDefinition($class)->getArgument($argument);
      self::assertInstanceOf(Reference::class, $reference, $class);
      self::assertSame(ContainerInterface::IGNORE_ON_INVALID_REFERENCE, $reference->getInvalidBehavior(), $class.' '.$argument);
    }
  }

  /**
   * testTheParameters
   *
   * @return void
   */
  public function testTheParameters(): void
  {
    $default = self::loadExtension();
    $container = self::loadExtension([[
      'entities' => ContentBlockKit::ENTITIES,
      'channels' => ['email' => ['label' => 'Email']],
      'template_root' => 'blocks',
      'breakpoints' => ['md' => ['label' => 'Tablet']],
      'layout_max_depth' => 3,
      'cache' => ['enabled' => true],
      'embed' => ['allowed_hosts' => ['maps.example.com']],
    ]]);

    self::assertSame('App\Entity\Austral\ContentBlockBundle\Component', $default->getParameter('austral.entity.content_block.component.class'));
    foreach (ContentBlockKit::ENTITIES as $name => $class)
    {
      self::assertSame($class, $container->getParameter("austral.entity.content_block.{$name}.class"), $name);
    }
    self::assertEquals(['web' => ['format' => 'html', 'label' => 'content_block.channels.web'], 'email' => ['format' => 'html', 'label' => 'Email']], $container->getParameter('austral_content_block.channels'));
    self::assertSame('blocks/', $container->getParameter('austral_content_block.template_root'));
    self::assertSame(['md' => ['label' => 'Tablet'], 'lg' => ['label' => 'content_block.breakpoints.lg']], $container->getParameter('austral_content_block.breakpoints'));
    self::assertSame(Configuration::DEFAULT_STYLE_AXES, $container->getParameter('austral_content_block.style_axes'));
    self::assertSame(3, $container->getParameter('austral_content_block.layout_max_depth'));
    self::assertTrue($container->getParameter('austral_content_block.cache.enabled'));
    self::assertFalse($default->getParameter('austral_content_block.cache.enabled'));
    self::assertSame(['maps.example.com'], $container->getParameter('austral_content_block.embed.allowed_hosts'));
  }

  /**
   * testTheRuleOfTheUploadsOfTheImagesOfTheComponents
   *
   * @return void
   */
  public function testTheRuleOfTheUploadsOfTheImagesOfTheComponents(): void
  {
    $uploads = self::loadExtension()->getParameter('austral_entity_file.uploads.content_block_bundle');

    self::assertIsArray($uploads);
    self::assertSame('8M', $uploads['editor_component']['size']['max']);
    self::assertSame(['image/jpg', 'image/jpeg', 'image/png', 'image/gif', 'image/svg', 'image/svg+xml'], $uploads['editor_component']['mimeTypes']);
  }

  /**
   * testTheOwnerOfTheFilesOfTheBlocksIsGivenToTheVoters
   * The listener answers the FileOwnerEvent of entity-file-bundle (asked by the voter AUSTRAL_FILE_ACCESS of seo-bundle).
   *
   * @return void
   */
  public function testTheOwnerOfTheFilesOfTheBlocksIsGivenToTheVoters(): void
  {
    $container = self::loadExtension();

    $listener = $container->getDefinition(FileOwnerListener::class);
    self::assertSame([['event' => FileOwnerEvent::NAME, 'method' => 'fileOwner']], $listener->getTag('kernel.event_listener'));
    self::assertSame('austral.entity_file.file_owner', FileOwnerEvent::NAME);
    self::assertSame('doctrine.orm.entity_manager', (string) $listener->getArgument('$entityManager'));
    self::assertSame(OwnerClassResolver::class, (string) $listener->getArgument('$ownerClassResolver'));
    $logger = $listener->getArgument('$logger');
    self::assertInstanceOf(Reference::class, $logger);
    self::assertSame(ContainerInterface::IGNORE_ON_INVALID_REFERENCE, $logger->getInvalidBehavior());
    self::assertSame('doctrine.orm.entity_manager', (string) $container->getDefinition(OwnerClassResolver::class)->getArgument('$entityManager'));
    self::assertFalse($container->getDefinition(OwnerClassResolver::class)->hasTag('kernel.reset'), 'The metadata of Doctrine do not change.');

    $admin = self::loadExtension(withAdmin: true);
    self::assertSame(OwnerClassResolver::class, (string) $admin->getDefinition(ContentBlockPreviewAdmin::class)->getArgument('$ownerClassResolver'));
    self::assertSame('%austral_content_block.preview.entries%', $admin->getDefinition(ContentBlockPreviewAdmin::class)->getArgument('$previewEntries'));
    self::assertSame('%austral_content_block.preview.scripts%', $admin->getDefinition(ContentBlockPreviewAdmin::class)->getArgument('$previewScripts'));
    self::assertSame('%austral_content_block.preview.scripts%', $admin->getDefinition(ContentBlockAdminExtension::class)->getArgument('$previewScripts'), 'The sandbox of the frame of the preview.');
    self::assertSame(BuildExtension::class, (string) $admin->getDefinition(ContentBlockPreviewAdmin::class)->getArgument('$build'), 'The build of the administration by default.');
    self::assertFalse($admin->hasDefinition(AustralContentBlockExtension::PREVIEW_BUILD));
    $site = self::loadExtension([['preview' => ['build' => '/app/public/build/site/entrypoints.json', 'entries' => ['site']]]], withAdmin: true);
    self::assertSame(AustralContentBlockExtension::PREVIEW_BUILD, (string) $site->getDefinition(ContentBlockPreviewAdmin::class)->getArgument('$build'), 'The build of the site.');
    self::assertSame(BuildExtension::class, $site->getDefinition(AustralContentBlockExtension::PREVIEW_BUILD)->getClass());
    self::assertSame('/app/public/build/site/entrypoints.json', $site->getDefinition(AustralContentBlockExtension::PREVIEW_BUILD)->getArgument('$entrypointsPath'));
    self::assertFalse($site->getDefinition(AustralContentBlockExtension::PREVIEW_BUILD)->hasTag('twig.extension'), 'Not a Twig extension.');
    self::assertTrue($site->getDefinition(AustralContentBlockExtension::PREVIEW_BUILD)->hasTag('kernel.reset'));
    self::assertFalse(self::loadExtension([['preview' => ['build' => '/app/x.json']]])->hasDefinition(AustralContentBlockExtension::PREVIEW_BUILD), 'Without admin-bundle: no preview.');
    self::assertSame([], $admin->getParameter('austral_content_block.preview.entries'));
    self::assertFalse($admin->getParameter('austral_content_block.preview.scripts'));
    self::assertSame(OwnerClassResolver::class, (string) $admin->getDefinition(UsageFinder::class)->getArgument('$ownerClassResolver'));
  }

  /**
   * testTheDocumentsOfTheBlocksArePrivateByDefault
   * The rule content_block_file (file of the values of the blocks) is private, with the size and the types of
   * default_file; the application can set it back to public.
   *
   * @return void
   */
  public function testTheDocumentsOfTheBlocksArePrivateByDefault(): void
  {
    $uploads = self::uploads([]);
    $rule = $uploads['content_block_file'] ?? null;
    self::assertIsArray($rule);
    self::assertSame('private', $rule['visibility']);
    self::assertSame($uploads['default_file']['size'], $rule['size']);
    self::assertSame(array_values(array_unique($uploads['default_file']['mimeTypes'])), $rule['mimeTypes'], 'The types of default_file.');
    self::assertArrayNotHasKey('visibility', $uploads['default_image'], 'The images stay public.');

    $public = self::uploads([['uploads' => ['content_block_file' => ['visibility' => 'public']]]])['content_block_file'];
    self::assertSame('public', $public['visibility'], 'The configuration of the application wins.');
    self::assertSame($rule['size'], $public['size']);
    self::assertSame($rule['mimeTypes'], $public['mimeTypes'], 'Only the visibility changes.');
  }

  /**
   * testTheInterfacesOfTheAssociationsAreResolvedToTheEntitiesOfTheApplication
   *
   * @return void
   */
  public function testTheInterfacesOfTheAssociationsAreResolvedToTheEntitiesOfTheApplication(): void
  {
    $container = new ContainerBuilder();
    new AustralContentBlockExtension()->prepend($container);
    self::assertSame([], $container->getExtensionConfig('doctrine'), 'Without DoctrineBundle: nothing.');

    $container->registerExtension(new DoctrineExtensionStub());
    new AustralContentBlockExtension()->prepend($container);
    $expected = [];
    foreach (ContentBlockEntities::INTERFACES as $name => $interface)
    {
      $expected[$interface] = Configuration::DEFAULT_ENTITIES[$name];
    }
    self::assertSame([['orm' => ['resolve_target_entities' => $expected]]], $container->getExtensionConfig('doctrine'));
    self::assertCount(8, $expected);

    $configured = new ContainerBuilder();
    $configured->registerExtension(new DoctrineExtensionStub());
    $configured->registerExtension($extension = new AustralContentBlockExtension());
    $configured->loadFromExtension('austral_content_block', ['entities' => ContentBlockKit::ENTITIES]);
    $extension->prepend($configured);
    $expected = [];
    foreach (ContentBlockEntities::INTERFACES as $name => $interface)
    {
      $expected[$interface] = ContentBlockKit::ENTITIES[$name];
    }
    self::assertSame($expected, $configured->getExtensionConfig('doctrine')[0]['orm']['resolve_target_entities']);
  }

  /**
   * testTheXmlNamespace
   *
   * @return void
   */
  public function testTheXmlNamespace(): void
  {
    self::assertSame('https://austral.dev/schema/dic/austral_content_block', new AustralContentBlockExtension()->getNamespace());
    self::assertSame('austral_content_block', new AustralContentBlockExtension()->getAlias());
  }

  /**
   * testTheBundleHasTheModernStructure
   *
   * @return void
   */
  public function testTheBundleHasTheModernStructure(): void
  {
    $bundle = new AustralContentBlockBundle();

    self::assertSame(realpath(__DIR__.'/../..'), realpath($bundle->getPath()));
    self::assertInstanceOf(AustralContentBlockExtension::class, $bundle->getContainerExtension());
    foreach (['config/services.yaml', 'config/bridge/domain.yaml', 'config/austral_entity_file.yaml', 'translations/austral.en.yaml', 'translations/austral.fr.yaml'] as $file)
    {
      self::assertFileExists($bundle->getPath().'/'.$file);
    }
  }

  /**
   * bundleServices
   *
   * @param bool $withDomain
   *
   * @return list<class-string>
   */
  private static function bundleServices(bool $withDomain, bool $withGraphicItems = false): array
  {
    $services = [
      DoctrineListener::class,
      EntityManagerListener::class,
      FieldTypeRegistry::class,
      ...self::FIELD_TYPES,
      ImageUrlGenerator::class,
      LinkFactory::class,
      TargetEntities::class,
      TargetLinkSelectorProvider::class,
      LinkSelector::class,
      LinkPlaceholderResolver::class,
      EmbedUrlValidator::class,
      VideoUrlParser::class,
      OEmbedResolver::class,
      WysiwygSanitizer::class,
      ObjectResolver::class,
      EntityMappingListener::class,
      ContentBlockTargets::class,
      MappingTargetProvider::class,
      LinkSigner::class,
      StyleResolver::class,
      TreeBuilder::class,
      ComponentLoader::class,
      NoDomainProvider::class,
      LibraryLoader::class,
      OwnerResolver::class,
      OwnerClassResolver::class,
      FileOwnerListener::class,
      DataProviderRegistry::class,
      AreaRegistry::class,
      PlacementRules::class,
      TemplateResolver::class,
      RenderContextFactory::class,
      ContentBlockRenderer::class,
      ContentBlockExtension::class,
      ContentBlockRuntime::class,
    ];
    if ($withDomain)
    {
      $services[] = DomainFilterListener::class;
      $services[] = DomainProvider::class;
      $services[] = DomainTargetScope::class;
    }
    if ($withGraphicItems)
    {
      $services[] = GraphicItemType::class;
    }

    return $services;
  }

  /**
   * loadExtension
   * The services that the bundle needs from the application are added as minimal definitions.
   *
   * @param list<array<string, mixed>> $configs
   * @param bool                       $withDomain
   * @param bool                       $withGraphicItems
   * @param bool                       $withCache
   * @param bool                       $withAdmin
   * @param bool                       $withSeo
   * @param bool                       $withMcp
   *
   * @return ContainerBuilder
   */
  private static function loadExtension(array $configs = [], bool $withDomain = false, bool $withGraphicItems = false, bool $withCache = false, bool $withAdmin = false, bool $withSeo = false, bool $withMcp = false): ContainerBuilder
  {
    $container = new ContainerBuilder();
    $bundles = [];
    if ($withMcp)
    {
      $bundles['AustralMcpBundle'] = AustralMcpBundle::class;
    }
    if ($withSeo)
    {
      $bundles['AustralSeoBundle'] = AustralSeoBundle::class;
    }
    if ($withAdmin)
    {
      $bundles['AustralAdminBundle'] = AustralAdminBundle::class;
    }
    if ($withCache)
    {
      $bundles['AustralCacheBundle'] = AustralCacheBundle::class;
      // Services of cache-bundle used by the cache of the content blocks
      $container->setDefinition(RenderCache::class, new Definition(RenderCache::class)->setSynthetic(true)->setPublic(true));
      $container->setDefinition('austral_cache.render', new Definition(TagAwareAdapter::class)->setSynthetic(true)->setPublic(true));
    }
    if ($withDomain)
    {
      $bundles['AustralDomainBundle'] = self::DOMAIN_BUNDLE;
    }
    if ($withGraphicItems)
    {
      $bundles['AustralGraphicItemsBundle'] = self::GRAPHIC_ITEMS_BUNDLE;
    }
    $container->setParameter('kernel.bundles', $bundles);
    $container->setParameter('kernel.project_dir', \dirname(__DIR__, 2));
    $container->setParameter('kernel.default_locale', 'fr');
    $container->setParameter('kernel.debug', false);
    $container->setParameter('kernel.secret', 'test-secret');
    $external = self::EXTERNAL_SERVICES;
    if ($withDomain)
    {
      $external[DomainsManagement::class] = DomainsManagement::class;
      $external[DomainScopeFilter::class] = DomainScopeFilter::class;
    }
    foreach ($external as $id => $class)
    {
      $container->setDefinition($id, new Definition($class)->setSynthetic(true)->setPublic(true));
    }

    new AustralContentBlockBundle()->build($container);
    new AustralContentBlockExtension()->load($configs, $container);

    return $container;
  }

  /**
   * uploads
   * The rules of the uploads after the merge of entity-file-bundle (EntityFileCompiler): the rules of the bundles, then
   * the configuration of the application.
   *
   * @param list<array<string, mixed>> $entityFileConfigs
   *
   * @return array<string, array<string, mixed>>
   */
  private static function uploads(array $entityFileConfigs): array
  {
    $container = self::loadExtension();
    new AustralEntityFileExtension()->load($entityFileConfigs, $container);
    new EntityFileCompiler()->process($container);
    $uploads = $container->getParameter('austral_entity_file.uploads');
    self::assertIsArray($uploads);

    return $uploads;
  }

  /**
   * compiledContainer
   *
   * @param bool                        $withDomain
   * @param bool                        $withGraphicItems
   * @param EntityManagerInterface|null $entityManager
   * @param bool                        $withSeo
   *
   * @return ContainerBuilder
   */
  private function compiledContainer(bool $withDomain = false, bool $withGraphicItems = false, ?EntityManagerInterface $entityManager = null, bool $withSeo = false): ContainerBuilder
  {
    $container = self::loadExtension([], $withDomain, $withGraphicItems, withSeo: $withSeo);
    foreach ($container->getDefinitions() as $id => $definition)
    {
      if (str_starts_with($id, 'Austral\\'))
      {
        $definition->setPublic(true);
      }
    }
    $container->compile();
    $container->set('doctrine.orm.entity_manager', $entityManager ?? $this->createStub(EntityManagerInterface::class));
    // Only stored by the services of the bundle: no real instance is needed
    $container->set('twig', new Environment(new ArrayLoader()));
    $container->set('request_stack', new RequestStack());
    $container->set(Generator::class, new \ReflectionClass(Generator::class)->newInstanceWithoutConstructor());
    $container->set(ThumbnailSigner::class, new ThumbnailSigner('test-secret'));
    $container->set('austral.entity.mapping', new \ReflectionClass(Mapping::class)->newInstanceWithoutConstructor());
    if ($withDomain)
    {
      $container->set(DomainsManagement::class, new \ReflectionClass(DomainsManagement::class)->newInstanceWithoutConstructor());
      $container->set(DomainScopeFilter::class, new \ReflectionClass(DomainScopeFilter::class)->newInstanceWithoutConstructor());
    }

    return $container;
  }
}
