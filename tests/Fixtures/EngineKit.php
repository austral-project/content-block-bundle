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

namespace Austral\ContentBlockBundle\Tests\Fixtures;

use Austral\CacheBundle\Cache\RenderCache;
use Austral\ContentBlockBundle\Bridge\GraphicItems\GraphicItemType;
use Austral\ContentBlockBundle\Cache\ContentBlockCache;
use Austral\ContentBlockBundle\Cache\ContentBlockCacheListener;
use Austral\ContentBlockBundle\Cache\ContentBlockCacheTags;
use Austral\ContentBlockBundle\Cache\TreeSerializer;
use Austral\ContentBlockBundle\DataProvider\DataProviderRegistry;
use Austral\ContentBlockBundle\DependencyInjection\Configuration;
use Austral\ContentBlockBundle\Domain\DomainProviderInterface;
use Austral\ContentBlockBundle\Domain\NoDomainProvider;
use Austral\ContentBlockBundle\Embed\EmbedUrlValidator;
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
use Austral\ContentBlockBundle\Loader\ComponentLoader;
use Austral\ContentBlockBundle\Loader\LibraryLoader;
use Austral\ContentBlockBundle\Media\ImageUrlGenerator;
use Austral\ContentBlockBundle\Object\ObjectResolver;
use Austral\ContentBlockBundle\Owner\OwnerResolver;
use Austral\ContentBlockBundle\Render\ContentBlockRenderer;
use Austral\ContentBlockBundle\Render\RenderContextFactory;
use Austral\ContentBlockBundle\Render\TemplateResolver;
use Austral\ContentBlockBundle\Style\StyleResolver;
use Austral\ContentBlockBundle\Target\ContentBlockTargets;
use Austral\ContentBlockBundle\Target\Target;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use Austral\ContentBlockBundle\Tree\TreeBuilder;
use Austral\ContentBlockBundle\Twig\ContentBlockExtension;
use Austral\ContentBlockBundle\Twig\ContentBlockRuntime;
use Austral\ContentBlockBundle\Video\VideoUrlParser;
use Austral\EntityBundle\Mapping\Mapping;
use Doctrine\ORM\Events;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Cache\TagAwareCacheInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

/**
 * The engine of the bundle built by hand, as in the container: Doctrine on SQLite (ContentBlockKit), the field
 * types, the loaders, the renderer and a Twig environment with the templates of the bundle and those of the test
 * (strict_variables).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EngineKit
{
  /**
   * Channels of the tests: the website, the emails and a JSON channel for the apps.
   */
  public const array CHANNELS = [
    'web' => ['format' => 'html', 'label' => null],
    'email' => ['format' => 'html', 'label' => null],
    'app' => ['format' => 'json', 'label' => null],
  ];

  /**
   * Breakpoints of the tests, mobile first.
   */
  public const array BREAKPOINTS = ['md' => ['label' => null], 'lg' => ['label' => null]];

  /**
   * kernel.secret of the tests.
   */
  public const string SECRET = 'test-secret';

  /**
   * @var LinkSigner
   */
  public readonly LinkSigner $signer;

  /**
   * @var ContentBlockTargets
   */
  public readonly ContentBlockTargets $targets;

  /**
   * @var ObjectResolver
   */
  public readonly ObjectResolver $objectResolver;

  /**
   * @var ContentBlockKit
   */
  public readonly ContentBlockKit $kit;

  /**
   * @var ArrayLogger
   */
  public readonly ArrayLogger $logger;

  /**
   * @var RequestStack
   */
  public readonly RequestStack $requestStack;

  /**
   * @var FakeGenerator
   */
  public readonly FakeGenerator $generator;

  /**
   * @var FakeDataProvider
   */
  public readonly FakeDataProvider $dataProvider;

  /**
   * @var ArrayLoader
   */
  public readonly ArrayLoader $templates;

  /**
   * @var Environment
   */
  public readonly Environment $twig;

  /**
   * @var FieldTypeRegistry
   */
  public readonly FieldTypeRegistry $fieldTypes;

  /**
   * @var ImageUrlGenerator
   */
  public readonly ImageUrlGenerator $imageUrlGenerator;

  /**
   * @var LinkPlaceholderResolver
   */
  public readonly LinkPlaceholderResolver $linkResolver;

  /**
   * @var StyleResolver
   */
  public readonly StyleResolver $styleResolver;

  /**
   * @var TreeBuilder
   */
  public readonly TreeBuilder $treeBuilder;

  /**
   * @var ComponentLoader
   */
  public readonly ComponentLoader $loader;

  /**
   * @var LibraryLoader
   */
  public readonly LibraryLoader $libraryLoader;

  /**
   * @var DataProviderRegistry
   */
  public readonly DataProviderRegistry $dataProviders;

  /**
   * @var WysiwygSanitizer
   */
  public readonly WysiwygSanitizer $wysiwygSanitizer;

  /**
   * @var ContentBlockRenderer
   */
  public readonly ContentBlockRenderer $renderer;

  /**
   * @var RenderCache|null render cache of cache-bundle, with the pool of the test
   */
  public readonly ?RenderCache $renderCache;

  /**
   * @var ContentBlockCache|null
   */
  public readonly ?ContentBlockCache $cache;

  /**
   * @var ContentBlockCacheListener|null listener of the entity manager of the test
   */
  public readonly ?ContentBlockCacheListener $cacheListener;

  /**
   * EngineKit constructor
   *
   * @param array<string, string>        $templates        templates of the test, by name (content-block/<keyname>.html.twig…)
   * @param FakeLinkResolver|null        $fakeLinkResolver link resolver of the application, none by default
   * @param DomainProviderInterface|null $domainProvider   without domain-bundle by default
   * @param bool                         $debug            kernel.debug
   * @param array<int, Target>|null      $targets          targets of the links and the objects (Page by default)
   * @param Mapping<object>|null         $mapping          mapping of entity-bundle (objects)
   * @param bool                         $foreignKeys      SQLite checks the foreign keys
   * @param array<int, string>           $namespaces       template_namespaces
   * @param TagAwareCacheInterface|null  $cachePool        render pool of cache-bundle: the cache of the content blocks
   *                                                       (none by default)
   * @param bool                         $cacheEnabled     austral_content_block.cache.enabled
   * @param string                       $cacheSecret      kernel.secret of the cache (keys and serialisation)
   * @param array<int, class-string>     $valueClasses     austral_content_block.cache.value_classes
   */
  public function __construct(
    array $templates = [],
    public readonly ?FakeLinkResolver $fakeLinkResolver = null,
    ?DomainProviderInterface $domainProvider = null,
    bool $debug = false,
    ?array $targets = null,
    ?Mapping $mapping = null,
    bool $foreignKeys = false,
    array $namespaces = [TemplateResolver::BUNDLE_NAMESPACE],
    ?TagAwareCacheInterface $cachePool = null,
    bool $cacheEnabled = true,
    string $cacheSecret = self::SECRET,
    array $valueClasses = [],
  ) {
    $this->kit = new ContentBlockKit(foreignKeys: $foreignKeys);
    $this->logger = new ArrayLogger();
    $this->requestStack = new RequestStack();
    $this->generator = new FakeGenerator();
    $this->dataProvider = new FakeDataProvider();
    $this->imageUrlGenerator = new ImageUrlGenerator($this->generator, $this->logger);
    $embed = new EmbedUrlValidator(Configuration::DEFAULT_EMBED_HOSTS);
    $this->signer = new LinkSigner(self::SECRET);
    $this->targets = TargetList::targets($targets ?? [new Target(Page::class, 'page')]);
    $this->objectResolver = new ObjectResolver($mapping ?? new FakeMapping(), $this->targets, $this->logger);
    $this->fieldTypes = self::fieldTypes($this->imageUrlGenerator, $embed, $this->targets, $this->signer);
    $this->linkResolver = new LinkPlaceholderResolver($this->requestStack, $this->signer, $this->targets, $this->objectResolver, $fakeLinkResolver);
    $this->styleResolver = new StyleResolver(self::BREAKPOINTS, Configuration::DEFAULT_STYLE_AXES);
    $this->treeBuilder = new TreeBuilder($this->fieldTypes, $this->styleResolver, 2, $this->logger);
    $this->loader = new ComponentLoader($this->kit->doctrine, $this->treeBuilder, $this->logger);
    $this->libraryLoader = new LibraryLoader($this->kit->doctrine, $this->loader, $this->treeBuilder, $domainProvider ?? new NoDomainProvider());
    $this->dataProviders = new DataProviderRegistry(new ServiceLocator([FakeDataProvider::getName() => fn (): FakeDataProvider => $this->dataProvider]), $this->logger);
    $this->wysiwygSanitizer = new WysiwygSanitizer();

    $this->templates = new ArrayLoader($templates);
    $filesystem = new FilesystemLoader();
    $filesystem->addPath(\dirname(__DIR__, 2).'/templates', 'AustralContentBlock');
    $this->twig = new Environment(new ChainLoader([$this->templates, $filesystem]), ['strict_variables' => true, 'autoescape' => 'html', 'cache' => false]);
    $this->renderCache = null !== $cachePool ? new RenderCache($cachePool, 0) : null;
    $this->cache = null !== $this->renderCache ? new ContentBlockCache($this->renderCache, $cachePool, new ContentBlockCacheTags($this->targets), new TreeSerializer($valueClasses, $cacheSecret), $cacheEnabled, $this->logger, $cacheSecret) : null;
    $this->cacheListener = null !== $this->renderCache ? new ContentBlockCacheListener($this->renderCache) : null;
    if (null !== $this->cacheListener)
    {
      $this->kit->doctrine->getEventManager()->addEventListener([Events::onFlush, Events::postFlush], $this->cacheListener);
    }
    $this->renderer = new ContentBlockRenderer(
      $this->twig,
      $this->loader,
      $this->libraryLoader,
      new OwnerResolver(),
      new TemplateResolver($this->twig, 'content-block/', $namespaces),
      new RenderContextFactory($this->requestStack, self::CHANNELS, 'fr', $debug),
      $this->dataProviders,
      $this->linkResolver,
      $this->wysiwygSanitizer,
      $this->logger,
      $this->cache,
    );
    $runtime = new ContentBlockRuntime($this->renderer, $this->wysiwygSanitizer, $this->linkResolver, $this->imageUrlGenerator, $this->objectResolver);
    $this->twig->addExtension(new ContentBlockExtension());
    $this->twig->addRuntimeLoader(new FactoryRuntimeLoader([ContentBlockRuntime::class => static fn (): ContentBlockRuntime => $runtime]));
  }

  /**
   * fieldTypes
   * The built-in field types and the one of the bridge of graphic-items-bundle.
   *
   * @param ImageUrlGenerator   $imageUrlGenerator
   * @param EmbedUrlValidator   $embed
   * @param ContentBlockTargets $targets
   * @param LinkSigner          $signer
   *
   * @return FieldTypeRegistry
   */
  public static function fieldTypes(ImageUrlGenerator $imageUrlGenerator, EmbedUrlValidator $embed, ContentBlockTargets $targets, LinkSigner $signer): FieldTypeRegistry
  {
    $types = [
      new TitleType(), new TextType(), new TextareaType(), new WysiwygType(new LinkFactory($imageUrlGenerator, $signer, $targets)), new EmailType(), new PhoneType(), new UrlType(),
      new NumberType(), new DateType(), new TimeType(), new DateTimeType(), new PeriodType(), new CodeType(), new ColorType(), new ChoiceType(),
      new SwitchType(), new ImageType($imageUrlGenerator), new FileType($imageUrlGenerator), new VideoType(new VideoUrlParser($embed)),
      new EmbedType($embed), new ObjectType($targets), new ObjectsType($targets), new ButtonType(new LinkFactory($imageUrlGenerator, $signer, $targets)),
      new AddressType(), new ListType(), new GroupType(), new SeparateType(), new GraphicItemType(),
    ];
    $factories = [];
    foreach ($types as $type)
    {
      $factories[$type::getName()] = static fn (): FieldTypeInterface => $type;
    }

    return new FieldTypeRegistry(new ServiceLocator($factories));
  }

  /**
   * renderSource
   * Renders a template of the test given by its source.
   *
   * @param string               $source
   * @param array<string, mixed> $variables
   *
   * @return string
   */
  public function renderSource(string $source, array $variables = []): string
  {
    $name = 'test-'.md5($source).'.html.twig';
    $this->templates->setTemplate($name, $source);

    return $this->twig->render($name, $variables);
  }
}
