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

namespace Austral\ContentBlockBundle\Tests\Placement;

use Austral\ContentBlockBundle\Area\AreaRegistry;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\ContentBlockBundle\Placement\ParentContext;
use Austral\ContentBlockBundle\Placement\PlacementDecision;
use Austral\ContentBlockBundle\Placement\PlacementRules;
use Austral\ContentBlockBundle\Tests\Fixtures\ContentBlockKit;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Article;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ArticleTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * What can be placed where (used by the admin): structure, accepts of the parent, restrictions of the block,
 * channel, layouts, depth and loops of libraries. Each refusal gives a translated reason.
 */
#[CoversClass(PlacementRules::class)]
#[CoversClass(ParentContext::class)]
#[CoversClass(PlacementDecision::class)]
final class PlacementRulesTest extends TestCase
{
  /**
   * @var PlacementRules
   */
  private PlacementRules $rules;

  /**
   * @var Page
   */
  private Page $page;

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->rules = new PlacementRules(2);
    $this->page = new Page();
  }

  /**
   * testTheFirstLevelOfAnAreaIsAContainer
   *
   * @return void
   */
  public function testTheFirstLevelOfAnAreaIsAContainer(): void
  {
    $root = ParentContext::forOwner($this->page);

    self::assertTrue($this->decide(self::component('section', container: true), $root)->allowed);
    self::assertSame(PlacementDecision::REASON_CONTAINER_REQUIRED, $this->decide(self::component('text'), $root)->reason);
    self::assertSame(PlacementDecision::REASON_CONTAINER_REQUIRED, $this->decide(self::library(), $root)->reason);
  }

  /**
   * testTheContainersOfAnArea
   * An area with limits accepts its containers only at its first level; the other areas are not limited.
   *
   * @return void
   */
  public function testTheContainersOfAnArea(): void
  {
    $rules = new PlacementRules(2, new AreaRegistry(['Page' => ['hero']], ['Page' => ['hero' => ['containers' => ['hero-banner'], 'max' => 1]]]));
    $hero = ParentContext::forOwner($this->page, 'hero');
    $banner = self::component('hero-banner', container: true);
    $section = self::component('section', container: true);

    self::assertTrue($rules->canPlace($banner, $hero)->allowed);
    self::assertSame(PlacementDecision::REASON_NOT_ACCEPTED, $rules->canPlace($section, $hero)->reason);
    self::assertSame(PlacementDecision::REASON_CONTAINER_REQUIRED, $rules->canPlace(self::component('text'), $hero)->reason);
    self::assertTrue($rules->canPlace(self::component('text'), $hero->withParent($banner))->allowed, 'The limits are those of the first level.');
    self::assertTrue($rules->canPlace($section, ParentContext::forOwner($this->page))->allowed);
    self::assertSame(1, $rules->maxContainers($hero));
    self::assertNull($rules->maxContainers(ParentContext::forOwner($this->page)));
  }

  /**
   * testTheStructureInsideAContainer
   *
   * @return void
   */
  public function testTheStructureInsideAContainer(): void
  {
    $section = self::component('section', container: true);
    $inSection = ParentContext::forOwner($this->page)->withParent($section);

    self::assertSame('section', $inSection->containerKeyname);
    self::assertTrue($this->decide(self::component('text'), $inSection)->allowed);
    self::assertTrue($this->decide(self::library(), $inSection)->allowed);
    self::assertSame(PlacementDecision::REASON_CONTAINER_NOT_ALLOWED, $this->decide(self::component('section', container: true), $inSection)->reason);
    self::assertSame(PlacementDecision::REASON_SLOT, $this->decide(self::component('text'), ParentContext::forOwner($this->page)->withParent($section, 'left'))->reason, 'A container has no slot.');
    self::assertSame(PlacementDecision::REASON_PARENT, $this->decide(self::component('text'), ParentContext::forOwner($this->page)->withParent(self::component('text')))->reason, 'A simple block has no children.');
  }

  /**
   * testTheSlotsOfALayout
   *
   * @return void
   */
  public function testTheSlotsOfALayout(): void
  {
    $columns = self::component('columns', slots: ['left' => ['label' => 'Left', 'accepts' => ['components' => ['text']]], 'right' => ['label' => 'Right']]);
    $inSection = ParentContext::forOwner($this->page)->withParent(self::component('section', container: true));

    self::assertTrue($this->decide($columns, $inSection)->allowed, 'A layout in a container.');
    $left = $inSection->withParent($columns, 'left');
    self::assertSame(1, $left->layoutDepth);
    self::assertSame('section', $left->containerKeyname, 'The container of the layout.');
    self::assertTrue($this->decide(self::component('text'), $left)->allowed);
    self::assertSame(PlacementDecision::REASON_NOT_ACCEPTED, $this->decide(self::component('quote'), $left)->reason);
    self::assertTrue($this->decide(self::component('quote'), $inSection->withParent($columns, 'right'))->allowed, 'A slot without accepts accepts everything.');
    self::assertSame(PlacementDecision::REASON_SLOT, $this->decide(self::component('text'), $inSection->withParent($columns, 'middle'))->reason);
    self::assertSame(PlacementDecision::REASON_SLOT, $this->decide(self::component('text'), $inSection->withParent($columns))->reason);
    self::assertSame(PlacementDecision::REASON_LAYOUT, $this->decide($columns, $inSection->withParent($columns, 'right'))->reason, 'No layout in a slot by default.');
  }

  /**
   * testTheSlotGroupsInAGroup
   * "Two columns": a group laid out in a row with two slot groups; each slot accepts what its group field says, the
   * dropped component still says where it can go (its restrictions); a group that does not receive blocks and a group
   * in a list are not slots.
   *
   * @return void
   */
  public function testTheSlotGroupsInAGroup(): void
  {
    $columns = self::component('columns');
    $container = new EditorComponentType();
    $container->setKeyname('groupContainer')->setName('Container')->setType('group')->setOptions([GroupType::OPTION_DIRECTION => GroupType::DIRECTION_ROW]);
    $columns->addField($container);
    $left = new EditorComponentType();
    $left->setKeyname('colonneGauche')->setName('Left')->setType('group')->setPosition(0)
      ->setOptions([GroupType::OPTION_SLOT => true, GroupType::OPTION_ACCEPTS => ['categories' => ['text']]]);
    $right = new EditorComponentType();
    $right->setKeyname('colonneDroite')->setName('Right')->setType('group')->setPosition(1)
      ->setOptions([GroupType::OPTION_SLOT => true, GroupType::OPTION_ACCEPTS => ['components' => ['quote'], 'libraries' => false]]);
    $container->addChild($right);
    $container->addChild($left);
    $list = new EditorComponentType();
    $list->setKeyname('items')->setName('Items')->setType('list')->setPosition(1);
    $columns->addField($list);
    $inList = new EditorComponentType();
    $inList->setKeyname('inList')->setName('In list')->setType('group')->setOptions([GroupType::OPTION_SLOT => true]);
    $list->addChild($inList);

    self::assertTrue($columns->isLayout());
    self::assertSame(['colonneGauche', 'colonneDroite'], array_keys($columns->getSlots()), 'The slot groups, in the order of the fields; not the group of the list.');
    self::assertSame(['label' => 'Left', 'accepts' => ['categories' => ['text'], 'components' => [], 'layout' => false, 'libraries' => true]], $columns->getSlots()['colonneGauche']);
    self::assertFalse(self::component('text')->isLayout(), 'No slot group.');

    $inSection = ParentContext::forOwner($this->page)->withParent(self::component('section', container: true));
    $leftContext = $inSection->withParent($columns, 'colonneGauche');
    $rightContext = $inSection->withParent($columns, 'colonneDroite');
    self::assertTrue($this->decide(self::component('title', category: 'text'), $leftContext)->allowed, 'A category accepted by the slot.');
    self::assertSame(PlacementDecision::REASON_NOT_ACCEPTED, $this->decide(self::component('picture', category: 'media'), $leftContext)->reason);
    self::assertTrue($this->decide(self::component('quote'), $rightContext)->allowed, 'A component accepted by the slot.');
    self::assertSame(PlacementDecision::REASON_NOT_ACCEPTED, $this->decide(self::component('title', category: 'text'), $rightContext)->reason);
    self::assertSame(PlacementDecision::REASON_NOT_ACCEPTED, $this->decide(self::library(), $rightContext)->reason, 'No library in this slot.');
    $notInColumns = self::component('title', category: 'text', restrictions: [['value' => 'all:all', 'condition' => 'include', 'area' => 'all', 'container' => 'hero']]);
    self::assertSame(PlacementDecision::REASON_RESTRICTION, $this->decide($notInColumns, $leftContext)->reason, 'Accepted by the slot, refused by its own restrictions.');
    self::assertSame(PlacementDecision::REASON_SLOT, $this->decide(self::component('title', category: 'text'), $inSection->withParent($columns, 'groupContainer'))->reason, 'A group that does not receive blocks.');
    self::assertSame(PlacementDecision::REASON_SLOT, $this->decide(self::component('title', category: 'text'), $inSection->withParent($columns, 'inList'))->reason, 'A group in a list.');
  }

  /**
   * testTheLayoutsAndTheMaximumDepth
   *
   * @return void
   */
  public function testTheLayoutsAndTheMaximumDepth(): void
  {
    $nested = self::component('nested', slots: ['main' => ['label' => 'Main', 'accepts' => ['layout' => true]]]);
    $inSection = ParentContext::forOwner($this->page)->withParent(self::component('section', container: true));
    $level1 = $inSection->withParent($nested, 'main');

    self::assertTrue($this->decide($nested, $level1)->allowed, 'Depth 2: allowed when the slot accepts layouts.');
    $level2 = $level1->withParent($nested, 'main');
    self::assertSame(2, $level2->layoutDepth);
    self::assertSame(PlacementDecision::REASON_MAX_DEPTH, $this->decide($nested, $level2)->reason);
    self::assertTrue(new PlacementRules(3)->canPlace($nested, $level2)->allowed, 'layout_max_depth: 3.');

    $noLayout = self::component('section', container: true, accepts: ['layout' => false]);
    self::assertSame(PlacementDecision::REASON_LAYOUT, $this->decide($nested, ParentContext::forOwner($this->page)->withParent($noLayout))->reason);
  }

  /**
   * testTheAcceptsOfAContainer
   *
   * @return void
   */
  public function testTheAcceptsOfAContainer(): void
  {
    $byCategory = ParentContext::forOwner($this->page)->withParent(self::component('section', container: true, accepts: ['categories' => ['media']]));
    $byComponent = ParentContext::forOwner($this->page)->withParent(self::component('section', container: true, accepts: ['components' => ['quote'], 'libraries' => false]));

    self::assertTrue($this->decide(self::component('video', category: 'media'), $byCategory)->allowed);
    self::assertSame(PlacementDecision::REASON_NOT_ACCEPTED, $this->decide(self::component('text'), $byCategory)->reason);
    self::assertTrue($this->decide(self::library(), $byCategory)->allowed, 'Libraries accepted by default.');
    self::assertTrue($this->decide(self::component('quote'), $byComponent)->allowed);
    self::assertSame(PlacementDecision::REASON_NOT_ACCEPTED, $this->decide(self::component('video', category: 'media'), $byComponent)->reason);
    self::assertSame(PlacementDecision::REASON_NOT_ACCEPTED, $this->decide(self::library(), $byComponent)->reason);

    // A container without blocks (a banner at the root): nothing, whatever its other accepts
    $closed = ParentContext::forOwner($this->page)->withParent(self::component('hero', container: true, accepts: ['blocks' => false, 'components' => ['quote']]));
    self::assertSame(PlacementDecision::REASON_NOT_ACCEPTED, $this->decide(self::component('quote'), $closed)->reason);
    self::assertSame(PlacementDecision::REASON_NOT_ACCEPTED, $this->decide(self::library(), $closed)->reason);
  }

  /**
   * testTheDisabledComponentsAndTheChannel
   * The template of the channel of the owner is the permission to place a block there.
   *
   * @return void
   */
  public function testTheDisabledComponentsAndTheChannel(): void
  {
    $inSection = ParentContext::forOwner($this->page)->withParent(self::component('section', container: true));
    $disabled = self::component('text');
    $disabled->setIsEnabled(false);
    $emailOnly = self::component('text');
    $emailOnly->setTemplates(['email' => 'email/text.html.twig']);

    self::assertSame(PlacementDecision::REASON_DISABLED, $this->decide($disabled, $inSection)->reason);
    self::assertSame(PlacementDecision::REASON_CHANNEL, $this->decide($emailOnly, $inSection)->reason);
    self::assertSame('web', $inSection->channel);
  }

  /**
   * testTheLibraries
   *
   * @return void
   */
  public function testTheLibraries(): void
  {
    $library = self::library();
    $inSection = ParentContext::forOwner($this->page)->withParent(self::component('section', container: true));
    $notInContent = self::library();
    $notInContent->setAccessibleInContent(false);

    self::assertSame(PlacementDecision::REASON_LIBRARY_NOT_IN_CONTENT, $this->decide($notInContent, $inSection)->reason);
    self::assertSame(PlacementDecision::REASON_LOOP, $this->decide($library, $inSection->withLibrary($library->getId()))->reason, 'A library in itself.');

    // The blocks of a translation of the library: the library cannot be placed in itself
    $translate = new LibraryTranslate();
    $translate->setMaster($library);
    $inItself = ParentContext::forOwner($translate)->withParent(self::component('section', container: true));
    self::assertSame([$library->getId()], $inItself->libraryIds);
    self::assertSame(PlacementDecision::REASON_LOOP, $this->decide($library, $inItself)->reason);
    self::assertTrue($this->decide(self::library(), $inItself)->allowed);
  }

  /**
   * testTheRestrictions
   * include / exclude, on the class of the owner (or of its master), one owner, an area, a container.
   *
   * @return void
   */
  public function testTheRestrictions(): void
  {
    $article = new Article();
    $translate = new ArticleTranslate();
    $translate->setMaster($article);
    $section = self::component('section', container: true);
    $inPage = ParentContext::forOwner($this->page)->withParent($section);
    $inArticle = ParentContext::forOwner($translate)->withParent($section);

    self::assertSame(['ArticleTranslate', 'Article'], $inArticle->ownerClasses, 'The class of the master too.');
    self::assertSame([$translate->getId(), $article->getId()], $inArticle->ownerIds);

    $onlyPages = self::component('text', restrictions: [['value' => 'Page:all', 'condition' => 'include', 'area' => 'all']]);
    self::assertTrue($this->decide($onlyPages, $inPage)->allowed);
    self::assertSame(PlacementDecision::REASON_RESTRICTION, $this->decide($onlyPages, $inArticle)->reason);

    $notArticles = self::component('text', restrictions: [['value' => 'Article:all', 'condition' => 'exclude', 'area' => 'all']]);
    self::assertTrue($this->decide($notArticles, $inPage)->allowed);
    self::assertSame(PlacementDecision::REASON_RESTRICTION, $this->decide($notArticles, $inArticle)->reason, 'The master alias of a translation.');

    $oneArticle = self::component('text', restrictions: [['value' => "Article:{$article->getId()}", 'condition' => 'include', 'area' => 'all']]);
    self::assertTrue($this->decide($oneArticle, $inArticle)->allowed);
    $otherTranslate = new ArticleTranslate();
    $otherTranslate->setMaster(new Article());
    self::assertSame(PlacementDecision::REASON_RESTRICTION, $this->decide($oneArticle, ParentContext::forOwner($otherTranslate)->withParent($section))->reason);

    $onlyFooter = self::component('text', restrictions: [['value' => 'all', 'condition' => 'include', 'area' => 'footer']]);
    self::assertSame(PlacementDecision::REASON_RESTRICTION, $this->decide($onlyFooter, $inPage)->reason);
    self::assertTrue($this->decide($onlyFooter, ParentContext::forOwner($this->page, 'footer')->withParent($section))->allowed);

    $onlyHero = self::component('text', restrictions: [['value' => 'all:all', 'condition' => 'include', 'area' => 'all', 'container' => 'hero']]);
    self::assertSame(PlacementDecision::REASON_RESTRICTION, $this->decide($onlyHero, $inPage)->reason);
    self::assertTrue($this->decide($onlyHero, ParentContext::forOwner($this->page)->withParent(self::component('hero', container: true)))->allowed);

    $includeAndExclude = self::component('text', restrictions: [
      ['value' => 'all', 'condition' => 'include', 'area' => 'all'],
      ['value' => 'Page:all', 'condition' => 'exclude', 'area' => 'footer'],
    ]);
    self::assertTrue($this->decide($includeAndExclude, $inPage)->allowed);
    self::assertSame(PlacementDecision::REASON_RESTRICTION, $this->decide($includeAndExclude, ParentContext::forOwner($this->page, 'footer')->withParent($section))->reason, 'An exclusion wins.');

    $library = self::library();
    $library->setRestrictions([['value' => 'Navigation:all', 'condition' => 'exclude', 'area' => 'all']]);
    self::assertTrue($this->decide($library, $inPage)->allowed);
  }

  /**
   * testTheFilterAndTheMessages
   *
   * @return void
   */
  public function testTheFilterAndTheMessages(): void
  {
    $inSection = ParentContext::forOwner($this->page)->withParent(self::component('section', container: true));
    $text = self::component('text');
    $section = self::component('section', container: true);

    self::assertSame([$text], $this->rules->filter([$text, $section], $inSection));
    self::assertNull(PlacementDecision::allow()->getMessageKey());
    self::assertSame('content_block.placement.loop', PlacementDecision::refuse(PlacementDecision::REASON_LOOP)->getMessageKey());

    $reasons = new \ReflectionClass(PlacementDecision::class)->getConstants();
    self::assertCount(13, $reasons);
    foreach (['en', 'fr'] as $locale)
    {
      $translations = Yaml::parseFile(\dirname(__DIR__, 2)."/translations/austral.{$locale}.yaml");
      self::assertIsArray($translations);
      foreach ($reasons as $reason)
      {
        self::assertIsString($translations['content_block']['placement'][$reason] ?? null, "{$locale}: {$reason}");
      }
    }
  }

  /**
   * decide
   *
   * @param EditorComponent|Library $candidate
   * @param ParentContext           $context
   *
   * @return PlacementDecision
   */
  private function decide(EditorComponent|Library $candidate, ParentContext $context): PlacementDecision
  {
    return $this->rules->canPlace($candidate, $context);
  }

  /**
   * component
   *
   * @param string                                                               $keyname
   * @param bool                                                                 $container
   * @param string                                                               $category
   * @param array<string, array{label?: string, accepts?: array<string, mixed>}> $slots
   * @param array<string, mixed>                                                 $accepts
   * @param array<int, array{value: string, condition: string, area: string}>    $restrictions
   *
   * @return EditorComponent
   */
  private static function component(string $keyname, bool $container = false, string $category = 'default', array $slots = [], array $accepts = [], array $restrictions = []): EditorComponent
  {
    $component = new EditorComponent();
    $component->setKeyname($keyname)->setName($keyname)->setIsContainer($container)->setCategory($category)
      ->setAccepts($accepts)->setRestrictions($restrictions)->setTemplate('web', "{$keyname}.html.twig");
    // The slots: group fields that can receive blocks
    ContentBlockKit::slots($component, $slots);

    return $component;
  }

  /**
   * library
   *
   * @return Library
   */
  private static function library(): Library
  {
    $library = new Library();
    $library->setKeyname('contact')->setAccessibleInContent(true);

    return $library;
  }
}
