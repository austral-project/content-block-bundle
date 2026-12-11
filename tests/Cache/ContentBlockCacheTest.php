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

namespace Austral\ContentBlockBundle\Tests\Cache;

use Austral\CacheBundle\Cache\CacheTag;
use Austral\CacheBundle\Cache\RenderCache;
use Austral\CacheBundle\Event\CacheRebuildEvent;
use Austral\ContentBlockBundle\Cache\ContentBlockCache;
use Austral\ContentBlockBundle\Cache\ContentBlockCacheListener;
use Austral\ContentBlockBundle\Cache\ContentBlockCacheTags;
use Austral\ContentBlockBundle\Cache\TreeSerializer;
use Austral\ContentBlockBundle\Render\ContentBlockRenderer;
use Austral\ContentBlockBundle\Render\RenderContext;
use Austral\ContentBlockBundle\Target\Target;
use Austral\ContentBlockBundle\Tests\Fixtures\EngineKit;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Navigation;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\NavigationTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeLinkResolver;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeMapping;
use Austral\ContentBlockBundle\Tree\Block;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\HttpFoundation\Request;

/**
 * The cache of the content blocks in the render pool of cache-bundle (TagAwareAdapter on an ArrayAdapter):
 * level 1 the trees and the libraries / navigations by keyname, level 2 the HTML of the blocks with the render cache
 * checkbox; invalidated by tags when the entities are saved.
 */
#[CoversClass(ContentBlockCache::class)]
#[CoversClass(ContentBlockCacheTags::class)]
#[CoversClass(ContentBlockCacheListener::class)]
#[CoversClass(TreeSerializer::class)]
#[CoversClass(ContentBlockRenderer::class)]
#[CoversClass(RenderContext::class)]
final class ContentBlockCacheTest extends TestCase
{
  /**
   * Templates of the test.
   */
  private const array TEMPLATES = [
    'content-block/section.html.twig' => '<section>{{ content }}</section>',
    'content-block/text.html.twig' => '<p>{{ values.title }}</p>{% if values.link %}<a href="{{ values.link.href }}"{% if values.link.isCurrent %} aria-current="page"{% endif %}>{{ values.link.label }}</a>{% endif %}',
    'content-block/email/text.html.twig' => '<td>{{ values.title }}</td>',
    'content-block/other.html.twig' => '<div>{{ values.title }}</div>',
    'content-block/news.html.twig' => '<ul data-call="{{ data.call ?? 0 }}"></ul>',
    'content-block/context.html.twig' => '<i>{{ context.owner ? context.owner.title : "no-owner" }}|{{ context.request ? "request" : "no-request" }}</i>',
    'content-block/functions.html.twig' => '<em>[{{ austral_library("contact") }}][{{ austral_navigation("main") }}][{{ austral_content_block(other) }}]</em>',
    'content-block/broken.html.twig' => '{{ values.missing.title }}',
    'content-block/object.html.twig' => '<b>{{ austral_content_block_object(values.object).title ?? "none" }}</b>',
  ];

  /**
   * @var ArrayAdapter
   */
  private ArrayAdapter $items;

  /**
   * @var EngineKit
   */
  private EngineKit $engine;

  /**
   * @var Page
   */
  private Page $page;

  /**
   * @var EditorComponent
   */
  private EditorComponent $section;

  /**
   * @var EditorComponent
   */
  private EditorComponent $text;

  /**
   * @var array<string, Page>
   */
  private array $objects = [];

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->setUpEngine();
  }

  /**
   * testTheCacheIsUsedOnlyWhenItIsEnabled
   * Without the option of the bundle, without pool, with RenderCache::disable() or with the render option
   * cache: false, every render loads the blocks (the behaviour of lot 2).
   *
   * @return void
   */
  public function testTheCacheIsUsedOnlyWhenItIsEnabled(): void
  {
    $this->content();
    self::assertTrue($this->engine->cache->isEnabled());
    self::assertSame(5, $this->queries(fn (): string => $this->render()), 'Cold: the page, then its library.');
    self::assertSame(0, $this->queries(fn (): string => $this->render()), 'Warm.');
    self::assertSame(4, $this->queries(fn (): string => $this->render(['cache' => false])), 'cache: false (preview).');
    $this->engine->renderCache?->disable();
    self::assertFalse($this->engine->cache->isEnabled());
    self::assertSame(4, $this->queries(fn (): string => $this->render()), 'RenderCache::disable().');
    $this->engine->renderCache?->reset();
    self::assertSame(0, $this->queries(fn (): string => $this->render()), 'Enabled again after a reset of RenderCache.');

    $this->setUpEngine(cacheEnabled: false);
    $this->content();
    self::assertFalse($this->engine->cache?->isEnabled(), 'austral_content_block.cache.enabled: false.');
    $html = $this->render();
    self::assertSame(4, $this->queries(fn (): string => $this->render()));
    self::assertSame([], $this->items->getValues(), 'Nothing in the pool.');
    self::assertStringContainsString('<p>Hello</p>', $html);

    $renderCache = new RenderCache(null, 0);
    self::assertFalse($renderCache->isEnabled(), 'austral_cache.enabled: false (no pool).');
    $tags = new ContentBlockCacheTags($this->engine->targets);
    self::assertFalse(new ContentBlockCache($renderCache, null, $tags, new TreeSerializer(), true)->isEnabled());
    self::assertFalse(new ContentBlockCache(new RenderCache(new TagAwareAdapter(new ArrayAdapter()), 0), null, $tags, new TreeSerializer(), true)->isEnabled(), 'No render pool.');
    self::assertTrue(new ContentBlockCache(new RenderCache(new TagAwareAdapter(new ArrayAdapter()), 0), new TagAwareAdapter(new ArrayAdapter()), $tags, new TreeSerializer(), true)->isEnabled());
  }

  /**
   * testAWarmCacheReadsNothing
   * A warm tree, library or navigation reads no row, also after the entity manager is cleared; the data providers
   * are called at each render and the current link of a navigation is marked for each request.
   *
   * @return void
   */
  public function testAWarmCacheReadsNothing(): void
  {
    $news = $this->engine->kit->editorComponent('news');
    $news->setDataProvider('latest-news')->setRenderCache(true);
    $this->content(function () use ($news): void {
      $this->block($news, $this->root, position: 9);
      $this->navigation('main', ['Page:12' => 'Contact', 'Page:13' => 'News']);
    });

    $cold = $this->render();
    self::assertStringContainsString('<ul data-call="1"></ul>', $cold);
    $this->engine->kit->doctrine->clear();
    self::assertSame(0, $this->queries(fn (): string => $warm = $this->render()));
    self::assertStringContainsString('<ul data-call="3"></ul>', $this->render(), 'The data provider is called at each render (also the warm one above).');

    self::assertSame(3, $this->queries(fn (): string => $this->engine->renderer->renderLibrary('contact')), 'Cold library.');
    self::assertSame(0, $this->queries(fn (): string => $this->engine->renderer->renderLibrary('contact')), 'Warm library.');
    self::assertSame(1, $this->queries(fn (): string => $this->engine->renderer->renderLibrary('missing')), 'A missing library is cached too.');
    self::assertSame(0, $this->queries(fn (): string => $this->engine->renderer->renderLibrary('missing')));

    $this->engine->requestStack->push(Request::create('https://www.example.com/news'));
    $first = $this->engine->renderer->renderNavigation('main');
    self::assertStringContainsString('<a href="/news" aria-current="page">News</a>', $first);
    $this->engine->requestStack->pop();
    $this->engine->requestStack->push(Request::create('https://www.example.com/contact'));
    $second = '';
    self::assertSame(0, $this->queries(function () use (&$second): string {
      return $second = $this->engine->renderer->renderNavigation('main');
    }));
    self::assertStringContainsString('<a href="/contact" aria-current="page">Contact</a>', $second, 'The current link of each request.');
    self::assertStringContainsString('<a href="/news">News</a>', $second);
  }

  /**
   * testTheCacheIsInvalidatedWhenTheContentIsSaved
   *
   * @return void
   */
  public function testTheCacheIsInvalidatedWhenTheContentIsSaved(): void
  {
    $this->content();
    $this->render();

    // A value of the page
    $this->update(ComponentValue::class, $this->ids['title'], static fn (ComponentValue $value): ComponentValue => $value->setContent('Hello again'));
    self::assertSame(5, $this->queries(fn (): string => $html = $this->render()));
    self::assertStringContainsString('<p>Hello again</p>', $this->render());
    self::assertSame(0, $this->queries(fn (): string => $this->render()));

    // A block of the page
    $this->update(Component::class, $this->ids['text'], static fn (Component $component): Component => $component->setIsEnabled(false));
    self::assertStringNotContainsString('Hello again', $this->render());

    // A value of the placed library (owner: its translation)
    $this->update(ComponentValue::class, $this->ids['libraryTitle'], static fn (ComponentValue $value): ComponentValue => $value->setContent('Write to us'));
    self::assertStringContainsString('<p>Write to us</p>', $this->render());
    self::assertStringContainsString('<p>Write to us</p>', $this->engine->renderer->renderLibrary('contact'));

    // The EditorComponent and its fields
    $this->update(EditorComponent::class, (string) $this->text->getId(), static fn (EditorComponent $text): EditorComponent => $text->setTemplate('web', 'other.html.twig'));
    self::assertStringContainsString('<div>Write to us</div>', $this->render());
    $this->render();
    $this->update(EditorComponentType::class, $this->ids['titleField'], static fn (EditorComponentType $field): EditorComponentType => $field->setName('Heading'));
    self::assertSame(5, $this->queries(fn (): string => $this->render()), 'A field of the EditorComponent.');

    // The translation of the library disabled
    $this->update(LibraryTranslate::class, $this->ids['libraryTranslate'], static fn (LibraryTranslate $translate): LibraryTranslate => $translate->setIsEnabled(false));
    self::assertStringNotContainsString('Write to us', $this->render());
    self::assertSame('', $this->engine->renderer->renderLibrary('contact'));
  }

  /**
   * testTheKeynamesOfTheLibraries
   * A new keyname invalidates the old and the new one; a library created after a miss is found.
   *
   * @return void
   */
  public function testTheKeynamesOfTheLibraries(): void
  {
    $this->content();
    self::assertStringContainsString('Hello library', $this->engine->renderer->renderLibrary('contact'));
    self::assertSame('', $this->engine->renderer->renderLibrary('contact-us'));

    $this->update(Library::class, $this->ids['library'], static fn (Library $library): Library => $library->setKeyname('contact-us'));
    self::assertSame('', $this->engine->renderer->renderLibrary('contact'), 'The old keyname.');
    self::assertStringContainsString('Hello library', $this->engine->renderer->renderLibrary('contact-us'), 'The new keyname.');

    self::assertSame('', $this->engine->renderer->renderLibrary('footer'));
    $footer = new Library();
    $footer->setKeyname('footer');
    $translate = new LibraryTranslate();
    $translate->setMaster($footer);
    $translate->setLanguage('fr');
    $translate->setIsReferent(true);
    $translate->setName('Footer');
    $footer->addTranslates($translate);
    $this->engine->kit->doctrine->persist($footer);
    $this->engine->kit->doctrine->persist($translate);
    $this->text = $this->find(EditorComponent::class, (string) $this->text->getId());
    $this->section = $this->find(EditorComponent::class, (string) $this->section->getId());
    $this->value($this->block($this->text, $this->block($this->section, owner: $translate), owner: $translate), 'title', 'In the footer');
    $this->save();
    self::assertStringContainsString('In the footer', $this->engine->renderer->renderLibrary('footer'), 'Created after a miss.');
  }

  /**
   * testTheRendersOfTheBlocks
   * Level 2: the HTML of a block with the render cache checkbox, by channel and locale, with its signed placeholders
   * (a new URL of the target needs no invalidation); never for a navigation, a dynamic block, an unchecked block or a
   * render with extra values.
   *
   * @return void
   */
  public function testTheRendersOfTheBlocks(): void
  {
    $this->text->setRenderCache(true);
    $this->content();
    $this->render();
    self::assertCount(2, $this->entries(ContentBlockCache::BLOCK), 'The text of the page and the one of the library (the section is not checked, the library neither).');

    $resolver = $this->engine->fakeLinkResolver;
    self::assertNotNull($resolver);
    $resolver->links['Page:12'] = ['/contact-us', 'Contact'];
    $this->engine->linkResolver->reset();
    self::assertStringContainsString('<a href="/contact-us">Contact</a>', $this->render(), 'The placeholder is in the cached HTML: replaced at each render.');
    $cached = implode("\n", array_map(static fn (mixed $value): string => \is_string($value) ? $value : (string) serialize($value), $this->entries(ContentBlockCache::BLOCK)));
    self::assertStringContainsString('#INTERNAL_LINK_Page:12_', $cached);
    self::assertStringNotContainsString('/contact', $cached);

    $this->render(['locale' => 'en']);
    $this->render(['channel' => 'email']);
    self::assertCount(4, $this->entries(ContentBlockCache::BLOCK), 'One entry by channel and by locale.');
    $this->render(['extra' => ['recipient' => 'r@example.com'], 'channel' => 'email', 'locale' => 'de']);
    $this->render(['cache' => false, 'locale' => 'de']);
    self::assertCount(4, $this->entries(ContentBlockCache::BLOCK), 'Not with extra values (email), not with cache: false.');

    $this->engine->renderCache?->invalidateTags([CacheTag::forRender(ContentBlockCache::BLOCK)]);
    $html = $this->render();
    self::assertStringContainsString('<p>Hello</p>', $html);
  }

  /**
   * testTheRenderCacheIsNotForTheDynamicBlocks
   *
   * @return void
   */
  public function testTheRenderCacheIsNotForTheDynamicBlocks(): void
  {
    $news = $this->engine->kit->editorComponent('news');
    $news->setDataProvider('latest-news')->setRenderCache(true);
    $this->section->setRenderCache(true);
    $this->content(function () use ($news): void {
      $this->block($news, $this->root, position: 9);
      $this->navigation('main', ['Page:12' => 'Contact']);
    });

    $this->render();
    self::assertCount(1, $this->entries(ContentBlockCache::BLOCK), 'Only the section of the library: not the section with a dynamic block, not the unchecked texts.');
    self::assertStringContainsString('<p>Hello library</p>', implode('', array_map('strval', $this->entries(ContentBlockCache::BLOCK))));
    self::assertStringContainsString('<ul data-call="2"></ul>', $this->render());
  }

  /**
   * testTheBlocksOfANavigationAreNotCached
   * The links of a navigation are resolved in its tree with the current link of the request: the HTML of the blocks
   * it contains cannot be kept (render cache checkbox of their EditorComponent checked).
   *
   * @return void
   */
  public function testTheBlocksOfANavigationAreNotCached(): void
  {
    $this->section->setRenderCache(true);
    $this->text->setRenderCache(true);
    $this->content(function (): void {
      $this->navigation('main', ['Page:12' => 'Contact', 'Page:13' => 'News']);
    });

    $this->engine->requestStack->push(Request::create('https://www.example.com/news'));
    self::assertStringContainsString('<a href="/news" aria-current="page">News</a>', $this->engine->renderer->renderNavigation('main'));
    $this->engine->requestStack->pop();
    $this->engine->requestStack->push(Request::create('https://www.example.com/contact'));
    $html = $this->engine->renderer->renderNavigation('main');

    self::assertStringContainsString('<a href="/contact" aria-current="page">Contact</a>', $html, 'The current link of the second request.');
    self::assertStringNotContainsString('<a href="/news" aria-current="page">', $html);
    $resolver = $this->engine->fakeLinkResolver;
    self::assertNotNull($resolver);
    $resolver->links['Page:12'] = ['/contact-us', 'Contact'];
    $this->engine->linkResolver->reset();
    self::assertStringContainsString('/contact-us', $this->engine->renderer->renderNavigation('main'), 'A new URL of a target.');
    self::assertSame([], $this->entries(ContentBlockCache::BLOCK), 'No block under a navigation at level 2.');
    self::assertSame(0, $this->queries(fn (): string => $this->engine->renderer->renderNavigation('main')), 'The navigation itself is cached at level 1 (keyname).');
  }

  /**
   * testACachedRenderHasNoOwnerNorRequest
   * The HTML kept at level 2 is shared by every owner and request: its template sees context.owner and context.request
   * null; the same block of a library placed on two pages gives the same HTML. Without the cache, the full context.
   *
   * @return void
   */
  public function testACachedRenderHasNoOwnerNorRequest(): void
  {
    foreach ([true, false] as $cacheEnabled)
    {
      $this->setUpEngine(cacheEnabled: $cacheEnabled);
      $kit = $this->engine->kit;
      $context = $kit->editorComponent('context');
      $context->setRenderCache(true);
      $other = new Page('Other');
      $kit->doctrine->persist($other);
      $library = new Library();
      $library->setKeyname('shared')->setAccessibleInContent(true);
      $translate = new LibraryTranslate();
      $translate->setMaster($library);
      $translate->setLanguage('fr');
      $translate->setIsReferent(true);
      $translate->setName('Shared');
      $library->addTranslates($translate);
      $kit->doctrine->persist($library);
      $kit->doctrine->persist($translate);
      $this->block($context, $this->block($this->section, owner: $translate), owner: $translate);
      foreach ([$this->page, $other] as $owner)
      {
        $root = $this->block($this->section, owner: $owner);
        $this->block($context, $root, owner: $owner, position: 1);
        $placed = new Component();
        $placed->setLibrary($library)->setPosition(2);
        $owner->addComponent('master', $placed);
        $root->addChild($placed);
        $kit->doctrine->persist($placed);
      }
      $this->save();
      $this->engine->requestStack->push(Request::create('https://www.example.com/'));

      $home = $this->render();
      $otherHtml = str_replace("\n", '', $this->engine->renderer->renderObject($this->find(Page::class, $other->getId())));
      $preview = $this->render(['cache' => false]);

      if ($cacheEnabled)
      {
        self::assertSame(2, substr_count($home, '<i>no-owner|no-request</i>'), 'Level 2: neither owner nor request.');
        self::assertStringContainsString('<div class="content-block-library content-block-library--shared"><section><i>no-owner|no-request</i></section></div>', $otherHtml, 'The same HTML on the other page.');
      }
      else
      {
        self::assertSame(2, substr_count($home, '<i>Home|request</i>'), 'No cache: the full context.');
        self::assertSame(2, substr_count($otherHtml, '<i>Other|request</i>'));
      }
      self::assertSame(2, substr_count($preview, '<i>Home|request</i>'), 'cache: false: the full context.');
    }
  }

  /**
   * testTheFunctionsOfTheBundleInACachedBlock
   * austral_content_block(), austral_library() and austral_navigation() render nothing in the template of a block
   * kept in the render cache (their links and current link would be frozen), with a warning each; they render
   * without the render cache.
   *
   * @return void
   */
  public function testTheFunctionsOfTheBundleInACachedBlock(): void
  {
    $empty = '<em>[][][]</em>';
    foreach (['cached' => [true, true, true], 'nested in a cached section' => [true, true, true], 'cache off' => [false, true, false], 'not cacheable' => [true, false, false]] as $case => [$cacheEnabled, $cacheable, $blocked])
    {
      $this->setUpEngine(cacheEnabled: $cacheEnabled);
      $functions = $this->engine->kit->editorComponent('functions');
      $functions->setRenderCache($cacheable);
      $this->section->setRenderCache('nested in a cached section' === $case);
      $other = new Page('Other');
      $this->content(function () use ($functions, $other): void {
        $this->engine->kit->doctrine->persist($other);
        $this->value($this->block($this->text, $this->block($this->section, owner: $other), owner: $other), 'title', 'Other text');
        $this->block($functions, $this->root, position: 5);
        $this->navigation('main', ['Page:13' => 'News']);
      });
      $this->engine->twig->addGlobal('other', $other);

      $html = $this->render();
      $warnings = $this->engine->logger->messages('warning');
      if ($blocked)
      {
        self::assertStringContainsString($empty, $html, $case);
        self::assertCount(3, $warnings, $case.': one warning by function.');
        foreach (['austral_content_block', 'austral_library', 'austral_navigation'] as $function)
        {
          self::assertStringContainsString("{$function}() is not rendered in the template of a block kept in the render cache", implode("\n", $warnings), $case);
        }
      }
      else
      {
        self::assertStringNotContainsString($empty, $html, $case);
        self::assertStringContainsString('Hello library', $html, $case);
        self::assertStringContainsString('<a href="/news">News</a>', $html, $case);
        self::assertStringContainsString('<p>Other text</p>', $html, $case);
        self::assertSame([], $warnings, $case);
      }
      $full = $this->render(['cache' => false]);
      self::assertStringContainsString('<p>Other text</p>', $full, $case.': cache: false.');
      self::assertStringContainsString('<a href="/news">News</a>', $full, $case.': cache: false.');
      $extra = $this->render(['extra' => ['recipient' => 'r@example.com']]);
      self::assertStringContainsString('<p>Other text</p>', $extra, $case.': extra values.');
      self::assertSame(0, $this->depth(), $case);
    }
  }

  /**
   * testTheDepthOfTheRenderCacheIsRestored
   * Back to 0 after a template that throws, and by reset() (kernel.reset).
   *
   * @return void
   */
  public function testTheDepthOfTheRenderCacheIsRestored(): void
  {
    $broken = $this->engine->kit->editorComponent('broken');
    $broken->setRenderCache(true);
    $this->content(function () use ($broken): void {
      $this->block($broken, $this->root, position: 5);
    });

    try
    {
      $this->render();
    }
    catch (\Throwable)
    {
      // The error of the template, if the renderer lets it through
    }
    self::assertSame(0, $this->depth(), 'Restored after an error of the template.');

    new \ReflectionProperty(ContentBlockRenderer::class, 'renderCacheDepth')->setValue($this->engine->renderer, 3);
    $this->engine->renderer->reset();
    self::assertSame(0, $this->depth());
  }

  /**
   * testTheContextOfTheRenderCache
   *
   * @return void
   */
  public function testTheContextOfTheRenderCache(): void
  {
    $context = new RenderContext('web', owner: new Page(), request: Request::create('/'));
    self::assertFalse($context->inRenderCache);
    $cached = $context->forRenderCache();
    self::assertTrue($cached->inRenderCache);
    self::assertTrue($cached->withOwner(new Page())->inRenderCache, 'Kept by withOwner().');
    self::assertTrue($cached->withCache(false)->inRenderCache, 'Kept by withCache().');
    self::assertFalse($context->withOwner(new Page())->inRenderCache);
    self::assertFalse($context->withCache(false)->inRenderCache);
  }

  /**
   * testSavingATranslationInvalidatesTheRendersOfItsMaster
   * A render of cache-bundle tagged with the entity of a master is invalidated when one of its translations is saved.
   *
   * @return void
   */
  public function testSavingATranslationInvalidatesTheRendersOfItsMaster(): void
  {
    $this->content();
    $library = $this->find(Library::class, $this->ids['library']);
    $calls = 0;
    $render = static function () use (&$calls): string {
      ++$calls;

      return 'probe';
    };
    $renderCache = $this->engine->renderCache;
    self::assertNotNull($renderCache);
    $renderCache->get('probe', 'library', $render, [$library]);
    $renderCache->get('probe', 'library', $render, [$library]);
    self::assertSame(1, $calls);

    $this->update(LibraryTranslate::class, $this->ids['libraryTranslate'], static fn (LibraryTranslate $translate): LibraryTranslate => $translate->setName('Contact us'));
    $renderCache->get('probe', 'library', $render, [$library]);
    self::assertSame(2, $calls, 'The entity tag of the master (cache-bundle).');
  }

  /**
   * testTheObjectsOfTheRenders
   * The HTML of a block that shows an object is tagged with the tag of the entity of cache-bundle.
   *
   * @return void
   */
  public function testTheObjectsOfTheRenders(): void
  {
    $target = new Page('Our offices');
    $this->objects[Page::class.':'.$target->getId()] = $target;
    $this->setUpEngine();
    $object = $this->engine->kit->editorComponent('object');
    $object->setRenderCache(true);
    $this->engine->kit->field($object, 'object', 'object');
    $root = $this->block($this->section);
    $this->value($this->block($object, $root), 'object', null)->setDataValue('objectId', 'Page:'.$target->getId());
    $this->save();

    self::assertStringContainsString('<b>Our offices</b>', $this->render());
    new \ReflectionProperty(Page::class, 'title')->setValue($target, 'Our new offices');
    self::assertStringContainsString('<b>Our offices</b>', $this->render(), 'Cached.');
    $this->engine->renderCache?->invalidateTags([CacheTag::forClassAndId(Page::class, $target->getId())]);
    self::assertStringContainsString('<b>Our new offices</b>', $this->render(), 'The tag of the entity (cache-bundle).');
  }

  /**
   * testTheSerializer
   *
   * @return void
   */
  public function testTheSerializer(): void
  {
    $serializer = new TreeSerializer();
    $this->content();
    $tree = $this->engine->loader->loadArea($this->find(Page::class, $this->page->getId()));

    $serialized = $serializer->serialize($tree);
    self::assertIsString($serialized);
    self::assertStringStartsWith(TreeSerializer::VERSION.':', $serialized);
    self::assertEquals([true, $tree], $serializer->unserialize($serialized));
    self::assertSame([true, null], $serializer->unserialize((string) $serializer->serialize(null)), 'A missing library.');
    self::assertSame([false, null], $serializer->unserialize('austral_content_block.tree.v0:'.serialize($tree)), 'Another version.');
    self::assertSame([false, null], $serializer->unserialize('garbage'));

    $foreign = $tree->blocks[0]->with(values: ['object' => new \ArrayObject()]);
    self::assertNull($serializer->serialize($foreign), 'A class that is not a value of the bundle.');
    $injected = TreeSerializer::VERSION.':'.serialize($tree->blocks[0]->with(values: ['x' => new \SplObjectStorage()]));
    [$valid, $block] = $serializer->unserialize($injected);
    self::assertTrue($valid);
    self::assertNotNull($block);
    self::assertInstanceOf(\__PHP_Incomplete_Class::class, $block->values['x'], 'Never another class.');
  }

  /**
   * testAForeignObjectIsNotCached
   * A tree holding an object that cannot be cached is built at each request (notice).
   *
   * @return void
   */
  public function testAForeignObjectIsNotCached(): void
  {
    $cache = $this->engine->cache;
    self::assertNotNull($cache);
    $calls = 0;
    $load = static function () use (&$calls): Block {
      ++$calls;

      return new Block('1', Block::TYPE_LIBRARY, values: ['x' => new \ArrayObject()]);
    };
    $cache->keyname('library', 'foreign', 'fr', $load);
    $cache->keyname('library', 'foreign', 'fr', $load);
    self::assertSame(2, $calls);
    self::assertStringContainsString('an entry of the cache "content_block_keyname" holds an object that cannot be cached', implode("\n", $this->engine->logger->messages('notice')));

    // An entry of another version of the format (here: another secret of the serialisation) is rebuilt
    $pool = new TagAwareAdapter(new ArrayAdapter());
    $renderCache = new RenderCache($pool, 0);
    $tags = new ContentBlockCacheTags($this->engine->targets);
    $old = new ContentBlockCache($renderCache, $pool, $tags, new TreeSerializer([], 'old-secret'), true, null, 'secret');
    $new = new ContentBlockCache($renderCache, $pool, $tags, new TreeSerializer([], 'new-secret'), true, null, 'secret');
    $old->keyname('library', 'old', 'fr', static fn (): Block => new Block('1', Block::TYPE_LIBRARY));
    self::assertSame('2', $new->keyname('library', 'old', 'fr', static fn (): Block => new Block('2', Block::TYPE_LIBRARY))?->id, 'Rebuilt.');
    $calls = 0;
    self::assertSame('2', $new->keyname('library', 'old', 'fr', $load)?->id, 'Saved in the current format.');
    self::assertSame(0, $calls);
  }

  /**
   * testTheWholeCacheIsCleared
   * clear() (button of the admin) and the rebuild of cache-bundle invalidate the trees, the keynames and the renders.
   *
   * @return void
   */
  public function testTheWholeCacheIsCleared(): void
  {
    $this->text->setRenderCache(true);
    $this->content();
    $cache = $this->engine->cache;
    self::assertNotNull($cache);
    $warm = function (): void {
      $this->render();
      $this->engine->renderer->renderLibrary('contact');
    };

    $warm();
    $cache->clear();
    self::assertSame(7, $this->queries(fn (): string => $this->render().$this->engine->renderer->renderLibrary('contact')));
    $cache->onRebuild(new CacheRebuildEvent(true, false));
    self::assertSame(0, $this->queries(fn (): string => $this->render().$this->engine->renderer->renderLibrary('contact')), 'A rebuild of the results only.');
    $cache->onRebuild(new CacheRebuildEvent(false, true));
    self::assertSame(7, $this->queries(fn (): string => $this->render().$this->engine->renderer->renderLibrary('contact')), 'A rebuild of the renders.');
    $warm();
    self::assertNotSame([], $this->entries(ContentBlockCache::BLOCK));
    $cache->clear();
    self::assertSame(7, $this->queries(fn (): string => $this->render().$this->engine->renderer->renderLibrary('contact')));
  }

  /**
   * testTheListenerKeepsNothingBetweenTwoRequests
   *
   * @return void
   */
  public function testTheListenerKeepsNothingBetweenTwoRequests(): void
  {
    $this->content();
    $this->render();
    $listener = $this->engine->cacheListener;
    self::assertNotNull($listener);
    $value = $this->find(ComponentValue::class, $this->ids['title']);
    $value->setContent('Not flushed');
    $this->engine->kit->doctrine->getUnitOfWork()->computeChangeSets();
    $listener->onFlush(new \Doctrine\ORM\Event\OnFlushEventArgs($this->engine->kit->doctrine));
    $listener->reset();
    $listener->postFlush(new \Doctrine\ORM\Event\PostFlushEventArgs($this->engine->kit->doctrine));
    $this->engine->kit->doctrine->clear();
    self::assertSame(0, $this->queries(fn (): string => $this->render()), 'The tags collected before the reset are forgotten.');

    $tags = ContentBlockCacheTags::owner(Page::class, 'a:b');
    self::assertSame('austral.content_block.owner.'.CacheTag::sanitize(Page::class).'.'.CacheTag::sanitize('a:b'), $tags);
    self::assertSame(ContentBlockCacheTags::owner('Page', '1'), ContentBlockCacheTags::ownerKey('Page:1'));
    self::assertSame('austral.content_block.keyname.library.contact', ContentBlockCacheTags::keyname('library', 'contact'));
  }

  /**
   * @var array<string, string> ids of the content
   */
  private array $ids = [];

  /**
   * @var Component root section of the page
   */
  private Component $root;

  /**
   * setUpEngine
   *
   * @param bool $cacheEnabled
   *
   * @return void
   */
  private function setUpEngine(bool $cacheEnabled = true): void
  {
    $this->items = new ArrayAdapter();
    $this->engine = new EngineKit(
      self::TEMPLATES,
      new FakeLinkResolver(['Page:12' => ['/contact', 'Contact'], 'Page:13' => ['/news', 'News']]),
      targets: [new Target(Page::class, 'page')],
      mapping: new FakeMapping($this->objects),
      cachePool: new TagAwareAdapter($this->items),
      cacheEnabled: $cacheEnabled,
    );
    $kit = $this->engine->kit;
    $this->page = new Page('Home');
    $kit->doctrine->persist($this->page);
    $this->section = $kit->editorComponent('section', true);
    $this->text = $kit->editorComponent('text');
    $this->text->setTemplate('email', 'email/text.html.twig');
    $kit->field($this->text, 'title', 'title')->setPosition(1);
    $kit->field($this->text, 'link', 'button')->setPosition(2);
  }

  /**
   * content
   * The page: a section with a text (title and link to Page:12) and the library "contact" (a section with a text).
   *
   * @param callable(): mixed|null $more more content, saved with it
   *
   * @return void
   */
  private function content(?callable $more = null): void
  {
    $kit = $this->engine->kit;
    $library = new Library();
    $library->setKeyname('contact')->setAccessibleInContent(true);
    $translate = new LibraryTranslate();
    $translate->setMaster($library);
    $translate->setLanguage('fr');
    $translate->setIsReferent(true);
    $translate->setName('Contact');
    $library->addTranslates($translate);
    $kit->doctrine->persist($library);
    $kit->doctrine->persist($translate);
    $libraryText = $this->block($this->text, $this->block($this->section, owner: $translate), owner: $translate);
    $libraryTitle = $this->value($libraryText, 'title', 'Hello library');

    $this->root = $this->block($this->section);
    $text = $this->block($this->text, $this->root, position: 1);
    $title = $this->value($text, 'title', 'Hello');
    $this->value($text, 'link', 'Contact')->setLinkType('internal')->setLinkEntityKey('Page:12');
    $placed = new Component();
    $placed->setLibrary($library)->setPosition(2);
    $this->page->addComponent('master', $placed);
    $this->root->addChild($placed);
    $kit->doctrine->persist($placed);
    $titleField = $title->getEditorComponentType();
    self::assertNotNull($titleField);
    if (null !== $more)
    {
      $more();
    }
    $this->save();
    $this->ids = [
      'title' => $title->getId(),
      'text' => $text->getId(),
      'libraryTitle' => $libraryTitle->getId(),
      'library' => $library->getId(),
      'libraryTranslate' => $translate->getId(),
      'titleField' => $titleField->getId(),
    ];
  }

  /**
   * navigation
   *
   * @param string                $keyname
   * @param array<string, string> $links   labels by entity key
   *
   * @return Navigation
   */
  private function navigation(string $keyname, array $links): Navigation
  {
    $kit = $this->engine->kit;
    $navigation = new Navigation();
    $navigation->setKeyname($keyname);
    $translate = new NavigationTranslate();
    $translate->setMaster($navigation);
    $translate->setLanguage('fr');
    $translate->setIsReferent(true);
    $translate->setName('Menu');
    $navigation->addTranslates($translate);
    $kit->doctrine->persist($navigation);
    $kit->doctrine->persist($translate);
    $section = $this->block($this->section, owner: $translate);
    $position = 0;
    foreach ($links as $key => $label)
    {
      $this->value($this->block($this->text, $section, owner: $translate, position: ++$position), 'link', $label)->setLinkType('internal')->setLinkEntityKey($key);
    }

    return $navigation;
  }

  /**
   * render
   * The page, rendered.
   *
   * @param array<string, mixed> $options
   *
   * @return string
   */
  private function render(array $options = []): string
  {
    return str_replace("\n", '', $this->engine->renderer->renderObject($this->page, 'master', $options));
  }

  /**
   * queries
   * The number of SELECT of a callback.
   *
   * @param callable(): mixed $callback
   *
   * @return int
   */
  private function queries(callable $callback): int
  {
    $this->engine->kit->queries->reset();
    $callback();

    return \count($this->engine->kit->queries->selects());
  }

  /**
   * depth
   * The depth of the renders kept in the render cache, in progress.
   *
   * @return int
   */
  private function depth(): int
  {
    $depth = new \ReflectionProperty(ContentBlockRenderer::class, 'renderCacheDepth')->getValue($this->engine->renderer);
    self::assertIsInt($depth);

    return $depth;
  }

  /**
   * entries
   * The entries of the pool of a cache name.
   *
   * @param string $name
   *
   * @return array<string, mixed>
   */
  private function entries(string $name): array
  {
    return array_filter($this->items->getValues(), static fn (string $key): bool => str_starts_with($key, CacheTag::forRender($name).'.') && !str_contains($key, "\0") && !str_contains($key, "\1"), \ARRAY_FILTER_USE_KEY);
  }

  /**
   * update
   * Changes a saved entity and flushes (the listener invalidates its tags).
   *
   * @template T of object
   *
   * @param class-string<T> $class
   * @param string          $id
   * @param callable(T): T  $change
   *
   * @return void
   */
  private function update(string $class, string $id, callable $change): void
  {
    $change($this->find($class, $id));
    $this->save();
  }

  /**
   * find
   *
   * @template T of object
   *
   * @param class-string<T> $class
   * @param string          $id
   *
   * @return T
   */
  private function find(string $class, string $id): object
  {
    $entity = $this->engine->kit->doctrine->find($class, $id);
    self::assertInstanceOf($class, $entity);

    return $entity;
  }

  /**
   * save
   *
   * @return void
   */
  private function save(): void
  {
    $this->engine->kit->doctrine->flush();
    $this->engine->kit->doctrine->clear();
  }

  /**
   * block
   *
   * @param EditorComponent $editorComponent
   * @param Component|null  $parent
   * @param object|null     $owner           the page by default
   * @param int             $position
   *
   * @return Component
   */
  private function block(EditorComponent $editorComponent, ?Component $parent = null, ?object $owner = null, int $position = 0): Component
  {
    $owner ??= $this->page;
    self::assertInstanceOf(\Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface::class, $owner);
    $component = new Component();
    $component->setEditorComponent($editorComponent)->setPosition($position);
    $owner->addComponent('master', $component);
    $parent?->addChild($component);
    $this->engine->kit->doctrine->persist($component);

    return $component;
  }

  /**
   * value
   *
   * @param Component   $block
   * @param string      $keyname
   * @param string|null $content
   *
   * @return ComponentValue
   */
  private function value(Component $block, string $keyname, ?string $content): ComponentValue
  {
    $field = $block->getEditorComponent()?->getFields()->filter(static fn ($field): bool => $keyname === $field->getKeyname())->first();
    self::assertInstanceOf(EditorComponentType::class, $field);

    return $this->engine->kit->value($block, $field, $content);
  }
}
