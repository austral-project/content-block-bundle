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

namespace Austral\ContentBlockBundle\Tests\Render;

use Austral\ContentBlockBundle\DataProvider\DataProviderRegistry;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Exception\UnknownChannelException;
use Austral\ContentBlockBundle\Html\WysiwygSanitizer;
use Austral\ContentBlockBundle\Render\ContentBlockRenderer;
use Austral\ContentBlockBundle\Render\RenderContext;
use Austral\ContentBlockBundle\Render\RenderContextFactory;
use Austral\ContentBlockBundle\Target\Target;
use Austral\ContentBlockBundle\Tests\Fixtures\ContentBlockKit;
use Austral\ContentBlockBundle\Tests\Fixtures\EngineKit;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Navigation;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\NavigationTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Product;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeLinkResolver;
use Austral\ContentBlockBundle\Tree\Block;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The rendering of the blocks: Twig templates of the html channels, serialised tree of the json channels, the
 * template of the channel as permission, the wrappers and the fallback template, the data providers.
 */
#[CoversClass(ContentBlockRenderer::class)]
#[CoversClass(RenderContextFactory::class)]
#[CoversClass(RenderContext::class)]
#[CoversClass(DataProviderRegistry::class)]
#[CoversClass(WysiwygSanitizer::class)]
#[CoversClass(UnknownChannelException::class)]
final class RendererTest extends TestCase
{
  /**
   * Templates of the components of the test.
   */
  private const array TEMPLATES = [
    'content-block/section.html.twig' => '<section{% if anchor %} id="{{ anchor }}"{% endif %} class="{{ classes }}">{{ content }}</section>',
    'content-block/text.html.twig' => '<p class="{{ classes }}">{{ values.title }}</p>{% if values.body %}{{ values.body|austral_content_block_wysiwyg }}{% endif %}{% if values.link %}<a href="{{ values.link.href }}"{% if values.link.isCurrent %} aria-current="page"{% endif %}>{{ values.link.label }}</a>{% endif %}',
    'content-block/email/text.html.twig' => '<td>{{ values.title }}</td>',
    'content-block/columns.html.twig' => '<div class="columns">{{ slots.left }}|{{ slots.right }}</div>',
    'content-block/news.html.twig' => '<ul data-call="{{ data.call ?? 0 }}" data-recipient="{{ data.recipient ?? "" }}" data-locale="{{ data.locale ?? "" }}"></ul>',
    '@AustralContentBlock/area/area.email.html.twig' => '<table>{{ content }}</table>',
  ];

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
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->setUpEngine();
  }

  /**
   * testAnAreaIsRenderedWithItsTemplates
   *
   * @return void
   */
  public function testAnAreaIsRenderedWithItsTemplates(): void
  {
    $section = $this->block($this->section);
    $section->setAnchor('intro')->setStyles(['align' => ['base' => 'center', 'lg' => 'left']]);
    $text = $this->block($this->text, $section);
    $this->value($text, 'title', '<b>Hello</b>');
    $this->value($text, 'body', '<p onclick="x()">Body<script>alert(1)</script> <a href="#INTERNAL_LINK_Page:12#">contact</a> <a href="'.$this->engine->signer->placeholder('Page:12').'">signed</a></p>');
    $link = $this->value($text, 'link', 'Contact');
    $link->setLinkType('internal')->setLinkEntityKey('Page:12');

    $html = $this->render();

    self::assertSame(
      '<div class="content-block-area content-block-area--master"><section id="intro" class="align-center align-lg-left"><p class="">&lt;b&gt;Hello&lt;/b&gt;</p><p>Body <a href="/contact">contact</a> <a href="#">signed</a></p><a href="/contact">Contact</a></section></div>',
      $html,
      'Escaped texts, sanitised wysiwyg, internal links resolved: stored unsigned, signed at the build of the tree; a placeholder stored already signed is not trusted.'
    );
  }

  /**
   * testTheLinksAreResolvedInTheFinalOutput
   * A block keeps the signed placeholders (its HTML can be cached); the output of the area, of a library and of a JSON
   * channel has none.
   *
   * @return void
   */
  public function testTheLinksAreResolvedInTheFinalOutput(): void
  {
    $this->text->setTemplate('app', true);
    $this->section->setTemplate('app', true);
    $text = $this->block($this->text, $this->block($this->section));
    $this->value($text, 'link', 'Contact')->setLinkType('internal')->setLinkEntityKey('Page:12')->setDataValue('anchor', 'form');
    $this->value($text, 'title', 'Title');
    $placeholder = (string) $this->engine->signer->placeholder('Page:12');
    $this->render();

    $tree = $this->engine->loader->loadArea($this->page);
    $block = self::html($this->engine->renderer->renderBlock($tree->blocks[0], new RenderContext('web')));
    self::assertStringContainsString('<a href="'.$placeholder.'#form">Contact</a>', $block, 'renderBlock keeps the placeholders.');
    $area = self::html($this->engine->renderer->renderTree($tree, new RenderContext('web')));
    self::assertStringContainsString('<a href="/contact#form">Contact</a>', $area);
    self::assertStringNotContainsString('#INTERNAL_LINK_', $area);

    $json = $this->engine->renderer->renderTree($tree, new RenderContext('app', 'json'));
    self::assertStringNotContainsString('#INTERNAL_LINK_', $json, 'Replaced in the final JSON string.');
    $decoded = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
    self::assertIsArray($decoded);
    self::assertSame('/contact#form', $decoded['blocks'][0]['blocks'][0]['values']['link']['href']);
    $normalized = $this->engine->renderer->normalize($tree, new RenderContext('app', 'json'));
    self::assertStringNotContainsString('#INTERNAL_LINK_', (string) json_encode($normalized), 'The array of the API: resolved in the tree.');
  }

  /**
   * testAStoredSignedPlaceholderIsNeverALink
   * A signed placeholder stored in a wysiwyg text (any id, even with the signature of the real secret) is "#" in the
   * rendered page; an unsigned one next to it is a link.
   *
   * @return void
   */
  public function testAStoredSignedPlaceholderIsNeverALink(): void
  {
    $signer = $this->engine->signer;
    $stored = [
      '#INTERNAL_LINK_Page:0b8f2c1e-1a2b-4c3d-9e8f-123456789abc_'.str_repeat('a1', 16).'#',
      '#INTERNAL_LINK_Page:12_'.str_repeat('0', 32).'#',
      (string) $signer->placeholder('Page:12'),
      (string) $signer->placeholder('Page:0b8f2c1e-1a2b-4c3d-9e8f-123456789abc'),
    ];
    $body = '<p>';
    foreach ($stored as $index => $placeholder)
    {
      $body .= '<a href="'.$placeholder.'">'.$index.'</a>';
    }
    $this->value($this->block($this->text, $this->block($this->section)), 'body', $body.'<a href="#INTERNAL_LINK_Page:13#">news</a></p>');

    $html = $this->render();

    self::assertStringContainsString('<p><a href="#">0</a><a href="#">1</a><a href="#">2</a><a href="#">3</a><a href="/news">news</a></p>', $html);
    self::assertStringNotContainsString('#INTERNAL_LINK_', $html);
  }

  /**
   * testThePlaceholdersOutsideTheWysiwygStayTexts
   * Only the internal links of the values (button, wysiwyg) are signed: a placeholder in a text field or in the data
   * of a data provider is a text.
   *
   * @return void
   */
  public function testThePlaceholdersOutsideTheWysiwygStayTexts(): void
  {
    $news = $this->engine->kit->editorComponent('news');
    $news->setDataProvider('latest-news');
    $section = $this->block($this->section);
    $this->value($this->block($this->text, $section, position: 1), 'title', 'See #INTERNAL_LINK_Page:12# and #INTERNAL_LINK_Page::12#');
    $this->block($news, $section, position: 2);

    $html = $this->render(['extra' => ['recipient' => '#INTERNAL_LINK_Page:12#']]);

    self::assertStringContainsString('<p class="">See #INTERNAL_LINK_Page:12# and #INTERNAL_LINK_Page::12#</p>', $html);
    self::assertStringContainsString('data-recipient="#INTERNAL_LINK_Page:12#"', $html);
    self::assertStringNotContainsString('/contact', $html);
  }

  /**
   * testTheLinksThatCannotBeResolved
   * A link to an entity that is not a target of the links is not a link; a target without URL gives "#".
   *
   * @return void
   */
  public function testTheLinksThatCannotBeResolved(): void
  {
    $this->setUpEngine(targets: [new Target(Page::class, 'page'), new Target(Product::class, 'product', link: false)]);
    $section = $this->block($this->section);
    foreach (['Page:99' => 'Unknown', 'Product:1' => 'Product', 'Article:1' => 'Article'] as $key => $label)
    {
      $this->value($this->block($this->text, $section, position: \count($section->getChildren())), 'link', $label)->setLinkType('internal')->setLinkEntityKey($key);
    }

    $html = $this->render();

    self::assertStringContainsString('<a href="#">Unknown</a>', $html, 'A target that cannot be resolved.');
    self::assertStringNotContainsString('Product</a>', $html, 'Not a target of the links.');
    self::assertStringNotContainsString('Article</a>', $html, 'Not a target.');
    self::assertStringNotContainsString('#INTERNAL_LINK_', $html);
  }

  /**
   * testTheJsonChannelsWithoutTemplate
   * true as template: the block is in a JSON channel, without template; on an HTML channel, it is not a template
   * (fallback).
   *
   * @return void
   */
  public function testTheJsonChannelsWithoutTemplate(): void
  {
    $this->section->setTemplate('app', true)->setTemplate('web', true);
    $this->text->setTemplate('app', true);
    self::assertNull($this->text->getTemplate('app'));
    self::assertTrue($this->text->hasTemplate('app'));
    self::assertTrue($this->text->getTemplates()['app']);
    $this->value($this->block($this->text, $this->block($this->section)), 'title', 'Hello');

    $json = json_decode($this->render(['channel' => 'app']), true, 512, \JSON_THROW_ON_ERROR);
    self::assertIsArray($json);
    self::assertSame('text', $json['blocks'][0]['blocks'][0]['keyname']);
    self::assertSame('Hello', $json['blocks'][0]['blocks'][0]['values']['title']['text']);

    self::assertSame('', $this->render(), 'The fallback template of an HTML channel: nothing without kernel.debug.');
    self::assertStringContainsString('is rendered with the fallback template', implode("\n", $this->engine->logger->messages('error')));

    $tree = $this->engine->loader->loadArea($this->page);
    self::assertNull($tree->blocks[0]->getTemplate('web'));
    self::assertTrue($tree->blocks[0]->hasTemplate('web'));

    $this->text->setTemplate('app', false);
    self::assertFalse($this->text->hasTemplate('app'), 'false removes the channel.');
    $this->text->setTemplate('app', '  ');
    self::assertFalse($this->text->hasTemplate('app'), 'An empty template removes the channel.');
    $this->text->setTemplate('app', null);
    self::assertFalse($this->text->hasTemplate('app'));
  }

  /**
   * testTheSlotsOfALayout
   *
   * @return void
   */
  public function testTheSlotsOfALayout(): void
  {
    $columns = $this->engine->kit->editorComponent('columns');
    ContentBlockKit::slots($columns, ['left' => ['label' => 'Left'], 'right' => ['label' => 'Right']]);
    $layout = $this->block($columns, $this->block($this->section));
    $this->value($this->block($this->text, $layout, 'left'), 'title', 'Left');

    self::assertStringContainsString('<div class="columns"><div class="content-block-slot content-block-slot--left"><p class="">Left</p></div>|</div>', $this->render(), 'An empty slot: nothing.');
  }

  /**
   * testTheTemplateOfTheChannelIsThePermission
   *
   * @return void
   */
  public function testTheTemplateOfTheChannelIsThePermission(): void
  {
    $this->text->setTemplate('email', 'email/text.html.twig');
    $this->section->setTemplate('email', 'section.html.twig');
    $quote = $this->engine->kit->editorComponent('quote');
    $section = $this->block($this->section);
    $this->value($this->block($this->text, $section), 'title', 'Hello');
    $this->block($quote, $section);

    self::assertSame('<table><section class=""><td>Hello</td></section></table>', $this->render(['channel' => 'email']), 'The wrapper of the channel; the quote has no email template.');
    $this->expectException(UnknownChannelException::class);
    $this->expectExceptionMessage('sms');
    $this->render(['channel' => 'sms']);
  }

  /**
   * testTheJsonChannel
   * No template: the tree serialised, with the data of the providers and the wysiwyg sanitised; a block without an
   * entry for the channel in its templates is not included.
   *
   * @return void
   */
  public function testTheJsonChannel(): void
  {
    $this->section->setTemplate('app', 'none');
    $this->text->setTemplate('app', 'none');
    $news = $this->engine->kit->editorComponent('news');
    $news->setDataProvider('latest-news')->setTemplate('app', 'none');
    $section = $this->block($this->section);
    $text = $this->block($this->text, $section, position: 1);
    $this->value($text, 'title', '<b>Hello</b>');
    $this->value($text, 'body', '<p>Body<script>alert(1)</script></p>');
    $link = $this->value($text, 'link', 'Contact');
    $link->setLinkType('internal')->setLinkEntityKey('Page:12');
    $this->block($news, $section, position: 2);
    $this->block($this->engine->kit->editorComponent('quote'), $section, position: 3);

    $json = json_decode($this->render(['channel' => 'app', 'extra' => ['recipient' => 'r@example.com']]), true, 512, \JSON_THROW_ON_ERROR);

    self::assertIsArray($json);
    self::assertSame('master', $json['area']);
    $blocks = $json['blocks'][0]['blocks'];
    self::assertSame(['text', 'news'], array_column($blocks, 'keyname'), 'The quote has no entry for the channel app.');
    self::assertSame(['text' => '<b>Hello</b>', 'tag' => 'h2'], $blocks[0]['values']['title']);
    self::assertSame('<p>Body</p>', $blocks[0]['values']['body'], 'Sanitised.');
    self::assertSame('/contact', $blocks[0]['values']['link']['href']);
    self::assertSame(['call' => 1, 'block' => 'news', 'channel' => 'app', 'locale' => 'fr', 'recipient' => 'r@example.com'], $blocks[1]['data']);
    self::assertArrayNotHasKey('templates', $blocks[0]);
  }

  /**
   * testTheBlocksOfAnObjectAsAnArray
   * normalizeObject(): the blocks of an area of an object as an array (the API), with the same owner and the same
   * blocks as renderObject() on a json channel, the links resolved in the tree; null for an object without blocks.
   *
   * @return void
   */
  public function testTheBlocksOfAnObjectAsAnArray(): void
  {
    $this->section->setTemplate('app', 'none');
    $this->text->setTemplate('app', 'none');
    $section = $this->block($this->section);
    $text = $this->block($this->text, $section, position: 1);
    $this->value($text, 'title', 'Hello');
    $link = $this->value($text, 'link', 'Contact');
    $link->setLinkType('internal')->setLinkEntityKey('Page:12');
    $this->block($this->engine->kit->editorComponent('quote'), $section, position: 2);
    $rendered = json_decode($this->render(['channel' => 'app']), true, 512, \JSON_THROW_ON_ERROR);
    $page = $this->engine->kit->doctrine->find(Page::class, $this->page->getId());
    self::assertInstanceOf(Page::class, $page);

    $normalized = $this->engine->renderer->normalizeObject($page, 'master', ['channel' => 'app']);

    self::assertNotNull($normalized);
    self::assertSame('master', $normalized['area']);
    self::assertSame(['text'], array_column($normalized['blocks'][0]['blocks'], 'keyname'), 'The quote has no entry for the channel app.');
    // The values are the value objects of the blocks, encoded by the caller
    $decoded = json_decode(json_encode($normalized, \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR);
    self::assertIsArray($decoded);
    self::assertSame('/contact', $decoded['blocks'][0]['blocks'][0]['values']['link']['href'], 'Resolved in the tree.');
    self::assertSame($rendered, $decoded, 'The same owner and the same blocks as the render of the json channel.');
    self::assertNull($this->engine->renderer->normalizeObject(new \stdClass(), 'master', ['channel' => 'app']), 'No owner of blocks.');
  }

  /**
   * testTheDatesOfTheJsonChannel
   * Every date is in ISO 8601 (DATE_ATOM), as the dates of a period, in the rows of a list and the data of a provider.
   *
   * @return void
   */
  public function testTheDatesOfTheJsonChannel(): void
  {
    $kit = $this->engine->kit;
    $event = $kit->editorComponent('event');
    $event->setTemplate('app', 'none');
    $kit->field($event, 'day', 'date');
    $dates = $kit->field($event, 'dates', 'list');
    $dates->addChild($kit->field($event, 'hour', 'datetime'));
    $this->section->setTemplate('app', 'none');
    $block = $this->block($event, $this->block($this->section));
    $this->value($block, 'day', null)->setDate(new \DateTime('2026-05-01 00:00:00', new \DateTimeZone('UTC')));
    $list = $this->value($block, 'dates', null);
    $hour = $this->value($block, 'hour', null);
    $hour->setDate(new \DateTime('2026-05-02 10:30:00', new \DateTimeZone('UTC')));
    $list->addChild($hour);

    $values = json_decode($this->render(['channel' => 'app']), true, 512, \JSON_THROW_ON_ERROR)['blocks'][0]['blocks'][0]['values'];

    self::assertSame('2026-05-01T00:00:00+00:00', $values['day']);
    self::assertSame('2026-05-02T10:30:00+00:00', $values['dates'][0]['hour']);
  }

  /**
   * testTheMissingAndTheInvalidTemplates
   * The fallback template of the bundle: a comment with kernel.debug, nothing otherwise; the error is logged.
   *
   * @return void
   */
  public function testTheMissingAndTheInvalidTemplates(): void
  {
    $missing = $this->engine->kit->editorComponent('missing');
    $invalid = $this->engine->kit->editorComponent('invalid');
    $invalid->setTemplate('web', '../../config/secrets.twig');
    $section = $this->block($this->section);
    $this->block($missing, $section, position: 1);
    $this->block($invalid, $section, position: 2);

    self::assertSame('<div class="content-block-area content-block-area--master"><section class=""></section></div>', $this->render());
    $errors = implode("\n", $this->engine->logger->messages('error'));
    self::assertStringContainsString('the template "content-block/missing.html.twig" of the block', $errors);
    self::assertStringContainsString('(invalid) is rendered with the fallback template', $errors);

    $this->setUpEngine(debug: true);
    $missing = $this->engine->kit->editorComponent('missing');
    $this->block($missing, $this->block($this->section));
    self::assertStringContainsString('<!-- content block "missing": no valid template for the channel "web" -->', $this->render());
  }

  /**
   * testTheDataProviders
   * Called at every render, with the context (channel, locale, recipient); an unknown provider gives no data.
   *
   * @return void
   */
  public function testTheDataProviders(): void
  {
    $news = $this->engine->kit->editorComponent('news');
    $news->setDataProvider('latest-news');
    $unknown = $this->engine->kit->editorComponent('news-unknown');
    $unknown->setDataProvider('unknown')->setTemplate('web', 'news.html.twig');
    $section = $this->block($this->section);
    $this->block($news, $section, position: 1);
    $this->block($unknown, $section, position: 2);

    $html = $this->render(['locale' => 'en', 'extra' => ['recipient' => 'r@example.com']]);
    self::assertStringContainsString('<ul data-call="1" data-recipient="r@example.com" data-locale="en"></ul><ul data-call="0" data-recipient="" data-locale=""></ul>', $html);
    self::assertStringContainsString('data-call="2"', $this->render(), 'Never cached.');
    self::assertStringContainsString('the data provider "unknown" of the block', implode("\n", $this->engine->logger->messages('warning')));
    self::assertSame(['latest-news'], $this->engine->dataProviders->getNames());
    self::assertTrue($this->engine->dataProviders->has('latest-news'));
    self::assertSame([], $this->engine->dataProviders->provide(new Block(id: 'x', type: Block::TYPE_BLOCK), new RenderContext('web')));

    $this->engine->requestStack->push(Request::create('/'));
    $this->engine->requestStack->getCurrentRequest()?->setLocale('de');
    $this->render();
    $context = end($this->engine->dataProvider->contexts);
    self::assertInstanceOf(RenderContext::class, $context);
    self::assertSame('de', $context->locale, 'The locale of the request.');
    self::assertSame($this->engine->requestStack->getCurrentRequest(), $context->request);
    self::assertInstanceOf(Page::class, $context->owner);
    self::assertSame('html', $context->format);
    self::assertFalse($context->debug);
  }

  /**
   * testTheLibraries
   *
   * @return void
   */
  public function testTheLibraries(): void
  {
    $library = $this->library(new Library(), 'contact', 'Contact');
    $library->setCssClass('lib');
    $translate = $library->getTranslates()->first();
    self::assertInstanceOf(LibraryTranslate::class, $translate);
    $this->value($this->block($this->text, $this->block($this->section, owner: $translate), owner: $translate), 'title', 'In the library');
    $this->library(new Library(), 'empty', 'Empty');
    $this->save();

    self::assertSame('<div class="content-block-library content-block-library--contact lib"><section class=""><p class="">In the library</p></section></div>', self::html($this->engine->renderer->renderLibrary('contact')));
    self::assertSame('', $this->engine->renderer->renderLibrary('empty'), 'A library without blocks.');
    self::assertSame('', $this->engine->renderer->renderLibrary('unknown'));
    self::assertStringContainsString('the library "unknown" does not exist', implode("\n", $this->engine->logger->messages('notice')));
    $json = json_decode($this->engine->renderer->renderLibrary('contact', ['channel' => 'app']), true);
    self::assertIsArray($json);
    self::assertSame('library', $json['type']);
  }

  /**
   * testTheNavigations
   * The link of the current page is marked (aria-current) at render.
   *
   * @return void
   */
  public function testTheNavigations(): void
  {
    $navigation = $this->library(new Navigation(), 'main', 'Main menu');
    $translate = $navigation->getTranslates()->first();
    self::assertInstanceOf(NavigationTranslate::class, $translate);
    $section = $this->block($this->section, owner: $translate);
    foreach (['Page:12' => 'Contact', 'Page:13' => 'News'] as $key => $label)
    {
      $link = $this->value($this->block($this->text, $section, owner: $translate, position: (int) substr($key, -1)), 'link', $label);
      $link->setLinkType('internal')->setLinkEntityKey($key);
    }
    $this->engine->requestStack->push(Request::create('https://www.example.com/news'));
    $this->save();

    $html = self::html($this->engine->renderer->renderNavigation('main'));

    self::assertStringStartsWith('<nav class="content-block-navigation content-block-navigation--main" aria-label="Main menu">', $html);
    self::assertStringContainsString('<a href="/contact">Contact</a>', $html);
    self::assertStringContainsString('<a href="/news" aria-current="page">News</a>', $html);
    self::assertSame('', $this->engine->renderer->renderNavigation('unknown'));

    // In the content, a link is never current
    $this->setUpEngine();
    $this->engine->requestStack->push(Request::create('https://www.example.com/news'));
    $this->value($this->block($this->text, $this->block($this->section)), 'link', 'News')->setLinkType('internal')->setLinkEntityKey('Page:13');
    self::assertStringNotContainsString('aria-current', $this->render());
  }

  /**
   * testTheContextOfTheRender
   *
   * @return void
   */
  public function testTheContextOfTheRender(): void
  {
    $factory = new RenderContextFactory($this->engine->requestStack, EngineKit::CHANNELS, 'en', true);

    self::assertTrue($factory->hasChannel('email'));
    self::assertFalse($factory->hasChannel('sms'));
    $context = $factory->create('app', $this->page, ['recipient' => 'r@example.com']);
    self::assertSame('json', $context->format);
    self::assertSame('en', $context->locale, 'Without request: the default locale.');
    self::assertNull($context->request);
    self::assertTrue($context->debug);
    self::assertSame('r@example.com', $context->getRecipient());
    self::assertSame('de', $factory->create('web', null, [], 'de')->locale);
    $other = new Page();
    self::assertSame($other, $context->withOwner($other)->owner);
    self::assertSame('app', $context->withOwner($other)->channel);
    self::assertNull(new RenderContext('web')->getRecipient());
  }

  /**
   * setUpEngine
   *
   * @param bool               $debug
   * @param array<Target>|null $targets
   *
   * @return void
   */
  private function setUpEngine(bool $debug = false, ?array $targets = null): void
  {
    $this->engine = new EngineKit(self::TEMPLATES, new FakeLinkResolver(['Page:12' => ['/contact', 'Contact'], 'Page:13' => ['/news', 'News'], 'Product:1' => ['/product'], 'Article:1' => ['/article']]), debug: $debug, targets: $targets);
    $kit = $this->engine->kit;
    $this->page = new Page('Home');
    $kit->doctrine->persist($this->page);
    $this->section = $kit->editorComponent('section', true);
    $this->text = $kit->editorComponent('text');
    $kit->field($this->text, 'title', 'title')->setPosition(1);
    $kit->field($this->text, 'body', 'wysiwyg')->setPosition(2);
    $kit->field($this->text, 'link', 'button')->setPosition(3);
    $kit->editorComponent('news');
  }

  /**
   * render
   * Saves, then renders the page.
   *
   * @param array<string, mixed> $options
   *
   * @return string
   */
  private function render(array $options = []): string
  {
    $this->engine->kit->doctrine->flush();
    $this->engine->kit->doctrine->clear();
    $page = $this->engine->kit->doctrine->find(Page::class, $this->page->getId());
    self::assertInstanceOf(Page::class, $page);

    return self::html($this->engine->renderer->renderObject($page, 'master', $options));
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
   * html
   * The HTML without the new lines of the end of the templates of the bundle.
   *
   * @param string $html
   *
   * @return string
   */
  private static function html(string $html): string
  {
    return str_replace("\n", '', $html);
  }

  /**
   * block
   *
   * @param EditorComponent          $editorComponent
   * @param Component|null           $parent
   * @param string|null              $slot
   * @param ComponentsInterface|null $owner
   * @param int                      $position
   *
   * @return Component
   */
  private function block(EditorComponent $editorComponent, ?Component $parent = null, ?string $slot = null, ?ComponentsInterface $owner = null, int $position = 0): Component
  {
    $component = new Component();
    $component->setEditorComponent($editorComponent)->setPosition($position);
    ($owner ?? $this->page)->addComponent('master', $component);
    $parent?->addChild($component, $slot);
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
   * @return \Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue
   */
  private function value(Component $block, string $keyname, ?string $content): \Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue
  {
    $field = $block->getEditorComponent()?->getFields()->filter(static fn ($field): bool => $keyname === $field->getKeyname())->first();
    self::assertInstanceOf(EditorComponentType::class, $field);

    return $this->engine->kit->value($block, $field, $content);
  }

  /**
   * library
   * A library or a navigation with a french translation.
   *
   * @template L of Library|Navigation
   *
   * @param L      $library
   * @param string $keyname
   * @param string $name
   *
   * @return L
   */
  private function library(Library|Navigation $library, string $keyname, string $name): Library|Navigation
  {
    $library->setKeyname($keyname);
    $translate = $library instanceof Library ? new LibraryTranslate() : new NavigationTranslate();
    $translate->setMaster($library);
    $translate->setLanguage('fr');
    $translate->setIsReferent(true);
    $translate->setName($name);
    $library->addTranslates($translate);
    $this->engine->kit->doctrine->persist($library);
    $this->engine->kit->doctrine->persist($translate);

    return $library;
  }
}
