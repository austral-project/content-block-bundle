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

namespace Austral\ContentBlockBundle\Tests\Loader;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Loader\ComponentLoader;
use Austral\ContentBlockBundle\Loader\LoadedComponents;
use Austral\ContentBlockBundle\Repository\ComponentRepository;
use Austral\ContentBlockBundle\Repository\ComponentValueRepository;
use Austral\ContentBlockBundle\Tests\Fixtures\EngineKit;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Guideline;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\ContentBlockBundle\Tree\ContentBlockTree;
use Austral\ContentBlockBundle\Tree\TreeBuilder;
use Austral\ContentBlockBundle\Value\Title;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The blocks of the owners in two queries (components, then values), the tree rebuilt in PHP: containers,
 * layouts and slots, libraries placed as blocks, disabled blocks, depth and loops.
 */
#[CoversClass(ComponentLoader::class)]
#[CoversClass(LoadedComponents::class)]
#[CoversClass(TreeBuilder::class)]
#[CoversClass(ComponentRepository::class)]
#[CoversClass(ComponentValueRepository::class)]
#[CoversClass(Block::class)]
#[CoversClass(ContentBlockTree::class)]
final class ComponentLoaderTest extends TestCase
{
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
    $this->engine = new EngineKit();
    $kit = $this->engine->kit;
    $this->page = new Page('Home');
    $kit->doctrine->persist($this->page);
    $this->section = $kit->editorComponent('section', true);
    $this->text = $kit->editorComponent('text');
    $kit->field($this->text, 'title', 'title');
  }

  /**
   * testTheBlocksOfAPageInTwoQueries
   *
   * @return void
   */
  public function testTheBlocksOfAPageInTwoQueries(): void
  {
    $kit = $this->engine->kit;
    $list = $kit->field($this->text, 'items', 'list');
    $list->setPosition(1);
    $item = $kit->field($this->text, 'item');
    $list->addChild($item);
    $section = $this->block($this->section);
    $text = $this->block($this->text, $section, position: 1);
    $title = $kit->value($text, $this->text->getFields()->first() ?: throw new \LogicException(), 'Hello');
    $listValue = $kit->value($text, $list);
    foreach ([1 => 'Two', 0 => 'One'] as $row => $content)
    {
      $value = new ComponentValue()->setEditorComponentType($item)->setContent($content);
      $listValue->addChild($value, $row);
      $kit->doctrine->persist($value);
    }
    $second = $this->block($this->text, $section, position: 0);
    $this->block($this->section, area: 'footer');
    $other = new Page('Other');
    $kit->doctrine->persist($other);
    $this->block($this->section, owner: $other);
    $kit->save();
    $kit->queries->reset();

    $trees = $this->engine->loader->load([$this->page, $other]);

    self::assertCount(2, $kit->queries->selects(), 'One query for the blocks of every owner, one for their values.');
    self::assertSame(['Page:'.$this->page->getId(), 'Page:'.$other->getId()], array_keys($trees));
    self::assertEqualsCanonicalizing(['master', 'footer'], array_keys($trees['Page:'.$this->page->getId()]), 'Every area of the owner.');
    $tree = $trees['Page:'.$this->page->getId()]['master'];
    self::assertSame('Page', $tree->ownerClass);
    self::assertSame($this->page->getId(), $tree->ownerId);
    self::assertCount(1, $tree->blocks);
    $container = $tree->blocks[0];
    self::assertTrue($container->isContainer());
    self::assertSame($section->getId(), $container->id);
    self::assertSame([$second->getId(), $text->getId()], array_map(static fn (Block $block): string => $block->id, $container->blocks), 'By position.');
    $block = $container->blocks[1];
    self::assertSame(Block::TYPE_BLOCK, $block->type);
    self::assertSame('text', $block->keyname);
    self::assertSame(['web' => 'text.html.twig'], $block->templates);
    self::assertInstanceOf(Title::class, $block->values['title']);
    self::assertSame('Hello', (string) $block->values['title']);
    self::assertSame([['item' => 'One'], ['item' => 'Two']], $block->values['items'], 'The rows of the list in their order.');
    self::assertSame(['title' => null, 'items' => []], $container->blocks[0]->values, 'A block without values: every key.');
    self::assertSame($text->getEditorComponent()?->getId(), $block->editorComponentId);
    self::assertFalse($tree->isEmpty());
    self::assertFalse($tree->isDynamic());
    self::assertSame($title->getComponent(), $text);

    // Only some areas
    $kit->doctrine->clear();
    $kit->queries->reset();
    $footer = $this->engine->loader->loadArea($this->page, 'footer');
    self::assertCount(2, $kit->queries->selects());
    self::assertSame('footer', $footer->area);
    self::assertCount(1, $footer->blocks);
    self::assertTrue($this->engine->loader->loadArea($this->page, 'unknown')->isEmpty());
    $empty = new Page();
    self::assertSame(['Page:'.$empty->getId() => []], $this->engine->loader->load([$empty]), 'An owner without blocks.');
  }

  /**
   * testTheTreeIsSerialisable
   * The tree has no entity: it can be cached (lot 3) and given as JSON.
   *
   * @return void
   */
  public function testTheTreeIsSerialisable(): void
  {
    $section = $this->block($this->section);
    $text = $this->block($this->text, $section);
    $this->engine->kit->value($text, $this->text->getFields()->first() ?: throw new \LogicException(), 'Hello');
    $this->engine->kit->save();

    $tree = $this->engine->loader->loadArea($this->page);
    $copy = unserialize(serialize($tree));

    self::assertEquals($tree, $copy);
    $json = json_decode((string) json_encode($tree), true);
    self::assertIsArray($json);
    self::assertSame(['class' => 'Page', 'id' => $this->page->getId()], $json['owner']);
    self::assertSame('master', $json['area']);
    self::assertSame('container', $json['blocks'][0]['type']);
    self::assertSame(['text' => 'Hello', 'tag' => 'h2'], $json['blocks'][0]['blocks'][0]['values']['title']);
    self::assertArrayNotHasKey('templates', $json['blocks'][0], 'The templates stay out of the JSON.');
  }

  /**
   * testTheDisabledBlocks
   *
   * @return void
   */
  public function testTheDisabledBlocks(): void
  {
    $section = $this->block($this->section);
    $disabled = $this->block($this->text, $section);
    $disabled->setIsEnabled(false);
    $quote = $this->engine->kit->editorComponent('quote');
    $quote->setIsEnabled(false);
    $this->block($quote, $section);
    $enabled = $this->block($this->text, $section);
    $this->engine->kit->save();

    $tree = $this->engine->loader->loadArea($this->page);
    self::assertSame([$enabled->getId()], array_map(static fn (Block $block): string => $block->id, $tree->blocks[0]->blocks));

    $preview = $this->engine->loader->loadArea($this->page, includeDisabled: true);
    self::assertCount(3, $preview->blocks[0]->blocks, 'The preview of the admin shows them.');
  }

  /**
   * testTheStructureOfTheTree
   * The first level of an area is a container (except in a guideline), a container is only at the first level,
   * the blocks of a layout are in its slots.
   *
   * @return void
   */
  public function testTheStructureOfTheTree(): void
  {
    $kit = $this->engine->kit;
    $columns = $kit->editorComponent('columns');
    $columns->setSlots(['left' => ['label' => 'Left'], 'right' => ['label' => 'Right']]);
    $section = $this->block($this->section);
    $this->block($this->text);
    $this->block($this->section, $section);
    $layout = $this->block($columns, $section);
    $left = $this->block($this->text, $layout, 'left');
    $right = $this->block($this->text, $layout, 'right', 1);
    $this->block($this->text, $layout, 'middle');
    $this->block($this->text, $layout);
    $this->block($this->text, $section, 'left');
    $kit->save();

    $tree = $this->engine->loader->loadArea($this->page);

    self::assertCount(1, $tree->blocks, 'A block at the first level is ignored.');
    $container = $tree->blocks[0];
    self::assertCount(1, $container->blocks, 'A container in a container and a block with a slot are ignored.');
    $layoutBlock = $container->blocks[0];
    self::assertTrue($layoutBlock->isLayout());
    self::assertSame(['left', 'right'], array_keys($layoutBlock->slots), 'Only the slots of the component.');
    self::assertSame([$left->getId()], array_map(static fn (Block $block): string => $block->id, $layoutBlock->getSlot('left')));
    self::assertSame([$right->getId()], array_map(static fn (Block $block): string => $block->id, $layoutBlock->getSlot('right')));
    self::assertSame([], $layoutBlock->getSlot('middle'));
    self::assertSame([], $layoutBlock->blocks);
    self::assertCount(2, $layoutBlock->getChildren());
    self::assertNotEmpty($this->engine->logger->messages('notice'));

    // A guideline has blocks without container
    $guideline = new Guideline();
    $guideline->setName('Buttons');
    $kit->doctrine->persist($guideline);
    $block = $this->block($kit->editorComponent('button'), owner: $guideline);
    $kit->save();
    $tree = $this->engine->loader->loadArea($kit->doctrine->find(Guideline::class, $guideline->getId()) ?? throw new \LogicException());
    self::assertSame([$block->getId()], array_map(static fn (Block $block): string => $block->id, $tree->blocks));
  }

  /**
   * testTheMaximumDepthOfTheLayouts
   *
   * @return void
   */
  public function testTheMaximumDepthOfTheLayouts(): void
  {
    $kit = $this->engine->kit;
    $columns = $kit->editorComponent('columns');
    $columns->setSlots(['main' => ['label' => 'Main']]);
    $section = $this->block($this->section);
    $level1 = $this->block($columns, $section);
    $level2 = $this->block($columns, $level1, 'main');
    $level3 = $this->block($columns, $level2, 'main');
    $this->block($this->text, $level3, 'main');
    $kit->save();

    $layout = $this->engine->loader->loadArea($this->page)->blocks[0]->blocks[0];

    self::assertSame($level1->getId(), $layout->id);
    self::assertSame($level2->getId(), $layout->getSlot('main')[0]->id, 'layout_max_depth 2.');
    self::assertSame([], $layout->getSlot('main')[0]->getSlot('main'), 'Deeper: ignored.');
  }

  /**
   * testTheVariantsAndTheFieldsTheyHide
   *
   * @return void
   */
  public function testTheVariantsAndTheFieldsTheyHide(): void
  {
    $kit = $this->engine->kit;
    $hero = $kit->editorComponent('hero');
    $hero->setVariants(['image' => ['label' => 'Image', 'default' => true], 'video' => ['label' => 'Video', 'default' => false]]);
    $image = $kit->field($hero, 'picture', 'text')->setVariants(['image'])->setPosition(1);
    $video = $kit->field($hero, 'movie', 'text')->setVariants(['video'])->setPosition(2);
    $kit->field($hero, 'unknown', 'password')->setPosition(3);
    $kit->field($hero, 'separator', 'separate')->setPosition(4);
    $kit->field($hero, 'number', 'number')->setOptions(['min' => 'not a number'])->setPosition(5);
    $section = $this->block($this->section);
    $withVideo = $this->block($hero, $section, position: 1);
    $withVideo->setVariant('video');
    $unknownVariant = $this->block($hero, $section, position: 2);
    $unknownVariant->setVariant('gone');
    foreach ([$withVideo, $unknownVariant] as $block)
    {
      $kit->value($block, $image, 'image.jpg');
      $kit->value($block, $video, 'movie.mp4');
    }
    $kit->save();

    $blocks = $this->engine->loader->loadArea($this->page)->blocks[0]->blocks;

    self::assertSame('video', $blocks[0]->variant);
    self::assertSame(['picture' => null, 'movie' => 'movie.mp4', 'unknown' => null, 'number' => null], $blocks[0]->values, 'A hidden field has its key; a separate has none; an unknown type or invalid options: null.');
    self::assertSame('image', $blocks[1]->variant, 'An unknown variant: the default one.');
    self::assertSame('image.jpg', $blocks[1]->values['picture']);
    self::assertNull($blocks[1]->values['movie']);
    $errors = implode("\n", $this->engine->logger->messages('error'));
    self::assertStringContainsString('the field unknown has no value', $errors);
    self::assertStringContainsString('the options of the field number are not valid', $errors);
  }

  /**
   * testTheOtherDataOfABlock
   *
   * @return void
   */
  public function testTheOtherDataOfABlock(): void
  {
    $kit = $this->engine->kit;
    $this->text->setDataProvider('latest-news')->setRenderCache(true)->setCategory('news');
    $section = $this->block($this->section);
    $section->setAnchor('#intro')->setCssClass('my-class  my-class other" onclick="x')->setStyles(['align' => ['base' => 'center', 'lg' => 'left']]);
    $this->block($this->text, $section);
    $kit->save();

    $tree = $this->engine->loader->loadArea($this->page);
    $container = $tree->blocks[0];

    self::assertSame('intro', $container->anchor);
    self::assertSame('my-class', $container->cssClass, 'Valid class names only, once.');
    self::assertSame(['align-center', 'align-lg-left'], $container->classes);
    self::assertSame('left', $container->style('align', 'lg'));
    $block = $container->blocks[0];
    self::assertSame('latest-news', $block->dataProvider);
    self::assertTrue($block->renderCache);
    self::assertSame('news', $block->category);
    self::assertTrue($block->isDynamic(), 'A data provider is called at every render.');
    self::assertTrue($container->isDynamic(), 'Its container too.');
    self::assertFalse($block->isRenderCacheable(), 'Checked, but dynamic.');
    self::assertTrue($tree->isDynamic());
  }

  /**
   * testTheLibrariesPlacedAsBlocks
   * The library is loaded with the blocks (3 more queries by level of libraries: its translations, their blocks, their
   * values), in the language asked.
   *
   * @return void
   */
  public function testTheLibrariesPlacedAsBlocks(): void
  {
    $kit = $this->engine->kit;
    $contact = $this->library('contact', ['fr' => 'Contact FR', 'en' => 'Contact EN']);
    $section = $this->block($this->section);
    $placed = $this->block(null, $section, library: $contact);
    $placed->setAnchor('contact')->setCssClass('placed');
    foreach ($contact->getTranslates() as $translate)
    {
      self::assertInstanceOf(LibraryTranslate::class, $translate);
      $libraryContainer = $this->block($this->section, owner: $translate);
      $this->block($this->text, $libraryContainer)->setAnchor("text-{$translate->getLanguage()}");
    }
    $kit->save();
    $kit->queries->reset();

    $tree = $this->engine->loader->loadArea($this->page, locale: 'en');

    self::assertCount(5, $kit->queries->selects(), 'The page, then its library.');
    $library = $tree->blocks[0]->blocks[0];
    self::assertTrue($library->isLibrary());
    self::assertSame($placed->getId(), $library->id);
    self::assertSame('contact', $library->keyname);
    self::assertSame('Contact EN', $library->name);
    self::assertSame('contact', $library->anchor);
    self::assertSame('library-class placed', $library->cssClass);
    self::assertSame('text-en', $library->blocks[0]->blocks[0]->anchor);
    self::assertSame('text-fr', $this->engine->loader->loadArea($this->page, locale: 'fr')->blocks[0]->blocks[0]->blocks[0]->blocks[0]->anchor);
    self::assertSame('text-fr', $this->engine->loader->loadArea($this->page, locale: 'de')->blocks[0]->blocks[0]->blocks[0]->blocks[0]->anchor, 'No translation: the referent one.');
    self::assertTrue($library->hasTemplate('email'), 'A library is rendered on every channel.');
  }

  /**
   * testTheQueriesOfTheLibraries
   * The translations of the libraries are queried only when libraries are placed, once by level for all of them.
   *
   * @return void
   */
  public function testTheQueriesOfTheLibraries(): void
  {
    $kit = $this->engine->kit;
    $a = $this->library('a', ['fr' => 'A']);
    $b = $this->library('b', ['fr' => 'B']);
    $c = $this->library('c', ['fr' => 'C']);
    $a->setRenderCache(true);
    $translateA = $a->getTranslates()->first();
    self::assertInstanceOf(LibraryTranslate::class, $translateA);
    $this->block(null, $this->block($this->section, owner: $translateA), library: $c);
    foreach ([$b, $c] as $library)
    {
      $translate = $library->getTranslates()->first();
      self::assertInstanceOf(LibraryTranslate::class, $translate);
      $this->block($this->text, $this->block($this->section, owner: $translate));
    }
    $section = $this->block($this->section);
    $this->block(null, $section, position: 1, library: $a);
    $this->block(null, $section, position: 2, library: $b);
    $other = new Page('Other');
    $kit->doctrine->persist($other);
    $this->block($this->text, $this->block($this->section, owner: $other), owner: $other);
    $kit->save();
    $otherId = $other->getId();

    $kit->queries->reset();
    $blocks = $this->engine->loader->loadArea($this->page, locale: 'fr')->blocks[0]->blocks;
    self::assertSame(['a', 'b'], self::names($blocks));
    self::assertSame(['c'], self::names($blocks[0]->blocks[0]->blocks));
    self::assertCount(8, $kit->queries->selects(), 'The page (2), then 3 by level of libraries (A and B, then C).');

    // The render cache checkbox of the library
    self::assertTrue($blocks[0]->renderCache);
    self::assertTrue($blocks[0]->isRenderCacheable(), 'Checked, no dynamic block.');
    self::assertFalse($blocks[1]->isRenderCacheable(), 'Not checked.');

    $other = $kit->doctrine->find(Page::class, $otherId);
    self::assertInstanceOf(Page::class, $other);
    $kit->queries->reset();
    self::assertCount(1, $this->engine->loader->loadArea($other)->blocks);
    self::assertCount(2, $kit->queries->selects(), 'No library: no query of their translations.');
  }

  /**
   * testALibraryNeedsToBeAccessibleInTheContentAndEnabled
   *
   * @return void
   */
  public function testALibraryNeedsToBeAccessibleInTheContentAndEnabled(): void
  {
    $kit = $this->engine->kit;
    $hidden = $this->library('hidden', ['fr' => 'Hidden'], accessible: false);
    $disabled = $this->library('disabled', ['fr' => 'Disabled'], enabled: false);
    $section = $this->block($this->section);
    $this->block(null, $section, library: $hidden);
    $this->block(null, $section, library: $disabled);
    foreach ([$hidden, $disabled] as $library)
    {
      $translate = $library->getTranslates()->first();
      self::assertInstanceOf(LibraryTranslate::class, $translate);
      $this->block($this->text, $this->block($this->section, owner: $translate));
    }
    $kit->save();

    self::assertSame([], $this->engine->loader->loadArea($this->page, locale: 'fr')->blocks[0]->blocks);
  }

  /**
   * testALibraryIsNeverRenderedInItself
   * A library placed in its own translation is ignored there; the blocks of the translation of the library
   * rendered by themselves do not contain it either.
   *
   * @return void
   */
  public function testALibraryIsNeverRenderedInItself(): void
  {
    $kit = $this->engine->kit;
    $a = $this->library('a', ['fr' => 'A']);
    $translateA = $a->getTranslates()->first();
    self::assertInstanceOf(LibraryTranslate::class, $translateA);
    $inA = $this->block($this->section, owner: $translateA);
    $this->block($this->text, $inA, position: 1)->setAnchor('in-a');
    $this->block(null, $inA, position: 2, library: $a);
    $this->block(null, $this->block($this->section), library: $a);
    $kit->save();

    $library = $this->engine->loader->loadArea($this->page, locale: 'fr')->blocks[0]->blocks[0];

    self::assertSame('a', $library->keyname);
    self::assertSame(['in-a'], self::names($library->blocks[0]->blocks), 'A is not in A.');
    self::assertStringContainsString('the library a is placed in itself', implode("\n", $this->engine->logger->messages('warning')));
    $translateA = $kit->doctrine->find(LibraryTranslate::class, $translateA->getId());
    self::assertInstanceOf(LibraryTranslate::class, $translateA);
    self::assertSame(['in-a'], self::names($this->engine->loader->loadArea($translateA, locale: 'fr')->blocks[0]->blocks), 'The translation by itself.');
  }

  /**
   * testALibraryInALibraryOfTheSameLevel
   * A contains A and B, B contains A, the page contains A and B. A placed in B (on the page) is rendered; A is never
   * rendered in A, directly or through B.
   *
   * @return void
   */
  public function testALibraryInALibraryOfTheSameLevel(): void
  {
    $kit = $this->engine->kit;
    $a = $this->library('a', ['fr' => 'A']);
    $b = $this->library('b', ['fr' => 'B']);
    $translateA = $a->getTranslates()->first();
    $translateB = $b->getTranslates()->first();
    self::assertInstanceOf(LibraryTranslate::class, $translateA);
    self::assertInstanceOf(LibraryTranslate::class, $translateB);
    $inA = $this->block($this->section, owner: $translateA);
    $this->block($this->text, $inA, position: 1)->setAnchor('in-a');
    $this->block(null, $inA, position: 2, library: $a);
    $this->block(null, $inA, position: 3, library: $b);
    $inB = $this->block($this->section, owner: $translateB);
    $this->block($this->text, $inB, position: 1)->setAnchor('in-b');
    $this->block(null, $inB, position: 2, library: $a);
    $section = $this->block($this->section);
    $this->block(null, $section, position: 1, library: $a);
    $this->block(null, $section, position: 2, library: $b);
    $kit->save();

    $blocks = $this->engine->loader->loadArea($this->page, locale: 'fr')->blocks[0]->blocks;

    self::assertSame(['a', 'b'], self::names($blocks));
    self::assertSame(['in-b', 'a'], self::names($blocks[1]->blocks[0]->blocks), 'B on the page contains A.');
    $contentOfA = $blocks[0]->blocks[0]->blocks;
    self::assertSame(['in-a', 'b'], self::names($contentOfA), 'A is not in A (A is loaded at the same level for B).');
    self::assertSame(['in-b'], self::names($contentOfA[1]->blocks[0]->blocks ?? []), 'A is not in B in A.');
  }

  /**
   * names
   * The anchor of the blocks, the keyname of the libraries.
   *
   * @param array<int, Block> $blocks
   *
   * @return array<int, string|null>
   */
  private static function names(array $blocks): array
  {
    return array_map(static fn (Block $block): ?string => $block->anchor ?? $block->keyname, $blocks);
  }

  /**
   * library
   *
   * @param string                $keyname
   * @param array<string, string> $names      name by language (the first is the referent one)
   * @param bool                  $accessible accessibleInContent
   * @param bool                  $enabled    translations enabled
   *
   * @return Library
   */
  private function library(string $keyname, array $names, bool $accessible = true, bool $enabled = true): Library
  {
    $library = new Library();
    $library->setKeyname($keyname)->setAccessibleInContent($accessible)->setCssClass('library-class');
    $this->engine->kit->doctrine->persist($library);
    $referent = true;
    foreach ($names as $language => $name)
    {
      $translate = new LibraryTranslate();
      $translate->setMaster($library);
      $translate->setLanguage($language);
      $translate->setIsReferent($referent);
      $translate->setName($name)->setIsEnabled($enabled);
      $library->addTranslates($translate);
      $this->engine->kit->doctrine->persist($translate);
      $referent = false;
    }

    return $library;
  }

  /**
   * block
   *
   * @param EditorComponent|null $editorComponent
   * @param Component|null       $parent
   * @param string|null          $slot
   * @param int                  $position
   * @param string               $area
   * @param object|null          $owner           the page by default
   * @param Library|null         $library         a library placed as a block
   *
   * @return Component
   */
  private function block(?EditorComponent $editorComponent, ?Component $parent = null, ?string $slot = null, int $position = 0, string $area = 'master', ?object $owner = null, ?Library $library = null): Component
  {
    $owner ??= $this->page;
    self::assertInstanceOf(ComponentsInterface::class, $owner);
    $component = new Component();
    $component->setEditorComponent($editorComponent)->setLibrary($library)->setPosition($position);
    $owner->addComponent($area, $component);
    $parent?->addChild($component, $slot);
    $this->engine->kit->doctrine->persist($component);

    return $component;
  }
}
