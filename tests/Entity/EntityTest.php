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

namespace Austral\ContentBlockBundle\Tests\Entity;

use Austral\ContentBlockBundle\Entity\Component as BaseComponent;
use Austral\ContentBlockBundle\Entity\ComponentValue as BaseComponentValue;
use Austral\ContentBlockBundle\Entity\EditorComponent as BaseEditorComponent;
use Austral\ContentBlockBundle\Entity\EditorComponentType as BaseEditorComponentType;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Traits\EntityComponentsTrait;
use Austral\ContentBlockBundle\Entity\Traits\EntityDomainTrait;
use Austral\ContentBlockBundle\Tests\Fixtures\ContentBlockKit;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Navigation;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\NavigationTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use Austral\Contracts\Domain\FilterByDomainInterface;
use Austral\EntityFileBundle\Attribute\UploadParameters;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The behaviour of the entities: the tree of the blocks and of their values, the styles, the templates by channel,
 * the variants and the owner of blocks.
 */
#[CoversClass(BaseComponent::class)]
#[CoversClass(BaseComponentValue::class)]
#[CoversClass(BaseEditorComponent::class)]
#[CoversClass(BaseEditorComponentType::class)]
#[CoversTrait(EntityComponentsTrait::class)]
#[CoversTrait(EntityDomainTrait::class)]
final class EntityTest extends TestCase
{
  /**
   * Pattern of an UUID v4.
   */
  private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

  /**
   * testEverySetterReturnsStatic
   * The setters of the entities return static (the entities of the application keep their own type).
   *
   * @return void
   */
  public function testEverySetterReturnsStatic(): void
  {
    $setters = 0;
    $source = (string) realpath(\dirname(__DIR__, 2).'/src').\DIRECTORY_SEPARATOR;
    foreach (ContentBlockKit::ENTITIES as $class)
    {
      foreach (new \ReflectionClass($class)->getMethods(\ReflectionMethod::IS_PUBLIC) as $method)
      {
        // The setters written by the bundle (not those of the traits of entity-bundle, entity-file-bundle…)
        if (!str_starts_with($method->getName(), 'set') || !str_starts_with((string) $method->getFileName(), $source))
        {
          continue;
        }
        $type = $method->getReturnType();
        self::assertInstanceOf(\ReflectionNamedType::class, $type, $class.'::'.$method->getName());
        self::assertSame('static', $type->getName(), $class.'::'.$method->getName());
        ++$setters;
      }
    }
    self::assertGreaterThan(50, $setters);

    $component = new Component();
    self::assertInstanceOf(Component::class, $component->setVariant('big')->setAnchor('intro'));
  }

  /**
   * testEveryEntityHasAnUuid
   *
   * @return void
   */
  public function testEveryEntityHasAnUuid(): void
  {
    foreach (ContentBlockKit::ENTITIES as $class)
    {
      $entity = new $class();

      self::assertMatchesRegularExpression(self::UUID, $entity->getId(), $class);
      self::assertNotSame($entity->getId(), new $class()->getId(), $class);
    }
  }

  /**
   * @return iterable<string, array{array<string, string|array<string, string>>, string, string|null, string|null}>
   */
  public static function styles(): iterable
  {
    $styles = ['align' => ['base' => 'center', 'lg' => 'left'], 'color' => 'primary', 'size' => ['lg' => 'xl']];

    yield 'single value' => [$styles, 'color', null, 'primary'];
    yield 'single value, whatever the breakpoint' => [$styles, 'color', 'lg', 'primary'];
    yield 'base value' => [$styles, 'align', null, 'center'];
    yield 'value of the breakpoint' => [$styles, 'align', 'lg', 'left'];
    yield 'unknown breakpoint: base value' => [$styles, 'align', 'xl', 'center'];
    yield 'base keyword' => [$styles, 'align', 'base', 'center'];
    yield 'no base value' => [$styles, 'size', null, null];
    yield 'breakpoint without base value' => [$styles, 'size', 'lg', 'xl'];
    yield 'unknown axis' => [$styles, 'spacing', 'lg', null];
    yield 'no style' => [[], 'align', null, null];
  }

  /**
   * testTheStyleOfABreakpointFallsBackToTheBaseValue
   *
   * @param array<string, string|array<string, string>> $styles
   * @param string                                      $axis
   * @param string|null                                 $breakpoint
   * @param string|null                                 $expected
   *
   * @return void
   */
  #[DataProvider('styles')]
  public function testTheStyleOfABreakpointFallsBackToTheBaseValue(array $styles, string $axis, ?string $breakpoint, ?string $expected): void
  {
    self::assertSame($expected, new Component()->setStyles($styles)->getStyle($axis, $breakpoint));
  }

  /**
   * testTheStyleCascadesMobileFirstWhenTheBreakpointsAreGiven
   * With the configured breakpoints (in their order), a breakpoint without value takes the one of the nearest
   * lower breakpoint, then the base value.
   *
   * @return void
   */
  public function testTheStyleCascadesMobileFirstWhenTheBreakpointsAreGiven(): void
  {
    $breakpoints = ['sm', 'md', 'lg', 'xl'];
    $component = new Component()->setStyles(['align' => ['base' => 'center', 'md' => 'left', 'xl' => 'right'], 'color' => 'primary', 'size' => ['lg' => 'xl']]);

    self::assertSame('center', $component->getStyle('align', 'sm', $breakpoints));
    self::assertSame('left', $component->getStyle('align', 'md', $breakpoints));
    self::assertSame('left', $component->getStyle('align', 'lg', $breakpoints), 'The value of md, the nearest lower breakpoint.');
    self::assertSame('right', $component->getStyle('align', 'xl', $breakpoints));
    self::assertSame('center', $component->getStyle('align', null, $breakpoints));
    self::assertSame('center', $component->getStyle('align', 'xxl', $breakpoints), 'An unknown breakpoint: the base value.');
    self::assertSame('center', $component->getStyle('align', 'lg'), 'Without the order of the breakpoints, no cascade.');
    self::assertSame('primary', $component->getStyle('color', 'xl', $breakpoints));
    self::assertNull($component->getStyle('size', 'md', $breakpoints), 'No lower value and no base value.');
    self::assertSame('xl', $component->getStyle('size', 'xl', $breakpoints));
  }

  /**
   * testASingleStyleIsStoredAsAString
   * {"color": "primary"}, and {"align": {"base": "center", "lg": "left"}} as soon as a breakpoint has a value.
   *
   * @return void
   */
  public function testASingleStyleIsStoredAsAString(): void
  {
    $component = new Component();

    $component->setStyle('align', 'center');
    self::assertSame(['align' => 'center'], $component->getStyles());

    $component->setStyle('align', 'left', 'lg');
    self::assertSame(['align' => ['base' => 'center', 'lg' => 'left']], $component->getStyles());

    $component->setStyle('align', null);
    self::assertSame(['align' => ['lg' => 'left']], $component->getStyles(), 'Without base value, the breakpoint is kept.');
    self::assertNull($component->getStyle('align'));

    $component->setStyle('align', null, 'lg');
    self::assertSame([], $component->getStyles(), 'An axis without value is removed.');

    $component->setStyle('color', 'primary', 'base');
    self::assertSame(['color' => 'primary'], $component->getStyles());
    $component->setStyle('spacing', null);
    self::assertSame(['color' => 'primary'], $component->getStyles(), 'Removing an unknown axis changes nothing.');
  }

  /**
   * testTheBlocksOfAContainerAndOfTheSlotsOfALayout
   * A child takes the owner and the area of its parent.
   *
   * @return void
   */
  public function testTheBlocksOfAContainerAndOfTheSlotsOfALayout(): void
  {
    $page = new Page();
    $container = new Component();
    $page->addComponent('sidebar', $container);
    $layout = new Component();
    $block = new Component();

    $container->addChild($layout)->addChild($layout);
    $layout->addChild($block, 'left');

    self::assertSame([$layout], $container->getChildren()->toArray(), 'A child is added once.');
    self::assertSame($container, $layout->getParent());
    self::assertNull($layout->getSlot());
    self::assertSame($layout, $block->getParent());
    self::assertSame('left', $block->getSlot());
    foreach ([$layout, $block] as $child)
    {
      self::assertSame('sidebar', $child->getArea());
      self::assertSame('Page', $child->getObjectClassname());
      self::assertSame($page->getId(), $child->getObjectId());
    }

    $layout->removeChild($block);
    self::assertCount(0, $layout->getChildren());
    self::assertNull($block->getParent());
    self::assertNull($block->getSlot());
    $layout->removeChild($block);
    self::assertCount(0, $layout->getChildren(), 'Removing a block that is not a child changes nothing.');
  }

  /**
   * testTheTreeOfTheBlocksIsSavedAndReadAgain
   *
   * @return void
   */
  public function testTheTreeOfTheBlocksIsSavedAndReadAgain(): void
  {
    $kit = new ContentBlockKit();
    $page = new Page('Home');
    $kit->doctrine->persist($page);
    $section = $kit->component($page, $kit->editorComponent('section', true));
    $columns = $kit->editorComponent('columns');
    ContentBlockKit::slots($columns, ['left' => ['label' => 'Left'], 'right' => ['label' => 'Right']]);
    $layout = $kit->component($page, $columns);
    $section->addChild($layout);
    $text = $kit->editorComponent('text');
    $second = $kit->component($page, $text)->setPosition(2);
    $first = $kit->component($page, $text)->setPosition(1);
    $layout->addChild($second, 'right');
    $layout->addChild($first, 'left');
    $kit->save();

    $layout = $kit->doctrine->find(Component::class, $layout->getId());
    self::assertInstanceOf(Component::class, $layout);
    self::assertTrue($layout->getEditorComponent()?->isLayout());
    self::assertSame($section->getId(), $layout->getParent()?->getId());
    self::assertSame([$first->getId(), $second->getId()], array_map(static fn ($child): string => $child->getId(), $layout->getChildren()->toArray()), 'The children are sorted by position.');
    self::assertSame(['left', 'right'], array_map(static fn ($child): ?string => $child->getSlot(), $layout->getChildren()->toArray()));

    // Deleting a block deletes its children
    $kit->doctrine->remove($layout);
    $kit->save();
    self::assertSame(1, $kit->count('austral_content_block_component'), 'Only the section is left.');
  }

  /**
   * testTheValuesOfABlockAreAllAttachedToIt
   * The values of the rows of a list are attached to the block too: two queries load a whole page.
   *
   * @return void
   */
  public function testTheValuesOfABlockAreAllAttachedToIt(): void
  {
    $kit = new ContentBlockKit();
    $page = new Page();
    $kit->doctrine->persist($page);
    $editorComponent = $kit->editorComponent('faq');
    $list = $kit->field($editorComponent, 'questions', 'list');
    $question = $kit->field($editorComponent, 'question');
    $list->addChild($question);
    $title = $kit->field($editorComponent, 'title', 'title');
    $title->setPosition(-1);
    $component = $kit->component($page, $editorComponent);
    $listValue = $kit->value($component, $list)->setPosition(1);
    $titleValue = $kit->value($component, $title, 'FAQ');
    $rows = [];
    foreach ([1 => 'Why?', 0 => 'How?'] as $row => $content)
    {
      $rows[$row] = new ComponentValue()->setEditorComponentType($question)->setContent($content);
      $listValue->addChild($rows[$row], $row);
      $kit->doctrine->persist($rows[$row]);
    }
    $listValue->addChild($rows[0], 0);

    self::assertCount(4, $component->getComponentValues(), 'The values of the rows are attached to the block.');
    self::assertSame([$titleValue, $listValue], $component->getRootValues(), 'Only the values of the first level, by position.');
    self::assertSame([0 => [$question->getId() => $rows[0]], 1 => [$question->getId() => $rows[1]]], $listValue->getRows());
    self::assertSame($component, $rows[1]->getComponent());
    self::assertSame($listValue, $rows[1]->getParent());
    self::assertSame(1, $rows[1]->getRow());
    self::assertSame([$list], array_values(array_filter($editorComponent->getRootFields(), static fn ($field): bool => 'list' === $field->getType())));
    self::assertSame([$title, $list], $editorComponent->getRootFields(), 'Only the fields of the first level, by position.');
    self::assertSame($editorComponent, $question->getEditorComponent());
    $kit->save();

    $component = $kit->doctrine->find(Component::class, $component->getId());
    self::assertInstanceOf(Component::class, $component);
    self::assertCount(4, $component->getComponentValues());
    $listValue = $kit->doctrine->find(ComponentValue::class, $listValue->getId());
    self::assertInstanceOf(ComponentValue::class, $listValue);
    self::assertSame(['How?', 'Why?'], array_map(static fn ($child): ?string => $child->getContent(), $listValue->getChildren()->toArray()), 'The children are sorted by row.');
    self::assertSame(0, (int) $kit->connection->fetchOne('SELECT COUNT(*) FROM austral_content_block_component_value WHERE component_id IS NULL'));

    // Removing a value of a block deletes it (orphanRemoval) with its rows
    $component->removeComponentValue($listValue);
    foreach ($listValue->getChildren() as $child)
    {
      $component->removeComponentValue($child);
    }
    $kit->save();
    self::assertSame(1, $kit->count('austral_content_block_component_value'));
  }

  /**
   * testAChildIsAttachedToTheBlockOfItsParentLater
   * A row of a value that has no block yet keeps its parent and its row.
   *
   * @return void
   */
  public function testAChildIsAttachedToTheBlockOfItsParentLater(): void
  {
    $parent = new ComponentValue();
    $child = new ComponentValue();
    $parent->addChild($child, 3);
    self::assertSame(3, $child->getRow());
    self::assertSame($parent, $child->getParent());

    $parent->removeChild($child);
    self::assertCount(0, $parent->getChildren());
  }

  /**
   * testTheStructuredValuesOfAValue
   * The names of the files and the alt of the image are in data.
   *
   * @return void
   */
  public function testTheStructuredValuesOfAValue(): void
  {
    $value = new ComponentValue();
    $value->setImage('photo.jpg')->setImageReelname('my-photo.jpg')->setImageAlt('A photo')->setFile('cv.pdf')->setFileReelname('my-cv.pdf');

    self::assertSame('photo.jpg', $value->getImage());
    self::assertSame('my-photo.jpg', $value->getImageReelname());
    self::assertSame('A photo', $value->getImageAlt());
    self::assertSame('cv.pdf', $value->getFile());
    self::assertSame('my-cv.pdf', $value->getFileReelname());
    self::assertSame(['imageReelname' => 'my-photo.jpg', 'imageAlt' => 'A photo', 'fileReelname' => 'my-cv.pdf'], $value->getData());

    $value->setImageAlt(null);
    self::assertNull($value->getImageAlt());
    self::assertArrayNotHasKey('imageAlt', $value->getData(), 'A null value is removed.');
    self::assertSame('default', $value->getDataValue('imageAlt', 'default'));

    $value->setDataValue('imageAlt', ['not', 'a', 'string']);
    self::assertNull($value->getImageAlt(), 'A structured value is not read as a string.');
    $value->setDataValue('imageAlt', 12);
    self::assertSame('12', $value->getImageAlt());
  }

  /**
   * testTheLinkTypeIsReadAsStored
   * The French types of 3.x (interne, externe) are converted by the migration only (LegacyDataConverterTest).
   *
   * @return void
   */
  public function testTheLinkTypeIsReadAsStored(): void
  {
    foreach (['internal', 'external', 'file', 'phone', 'email', 'interne'] as $linkType)
    {
      self::assertSame($linkType, new ComponentValue()->setLinkType($linkType)->getLinkType());
    }
    self::assertNull(new ComponentValue()->setLinkType(null)->getLinkType());
    self::assertNull(new ComponentValue()->getLinkType());
  }

  /**
   * testAValueWithoutBlockHasNoComponent
   *
   * @return void
   */
  public function testAValueWithoutBlockHasNoComponent(): void
  {
    $value = new ComponentValue();

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage(\sprintf('The value "%s" is not attached to a block.', $value->getId()));
    $value->getComponent();
  }

  /**
   * testTheLinkAndTheDateOfAValue
   *
   * @return void
   */
  public function testTheLinkAndTheDateOfAValue(): void
  {
    $value = new ComponentValue();
    $value->setLinkUrl('https://example.com')->setLinkEmail('contact@example.com')->setLinkPhone('+33100000000')->setLinkPicto('arrow')->setLinkEntityKey('Page:1');
    $value->setDate(new \DateTimeImmutable('2026-01-02 03:04:05'));

    self::assertSame('https://example.com', $value->getLinkUrl());
    self::assertSame('contact@example.com', $value->getLinkEmail());
    self::assertSame('+33100000000', $value->getLinkPhone());
    self::assertSame('arrow', $value->getLinkPicto());
    self::assertSame('Page:1', $value->getLinkEntityKey());
    self::assertInstanceOf(\DateTime::class, $value->getDate(), 'The column "datetime" stores a mutable date.');
    self::assertSame('2026-01-02 03:04:05', $value->getDate()->format('Y-m-d H:i:s'));
    self::assertNull($value->setDate(null)->getDate());
  }

  /**
   * testOneTemplateByChannel
   * The template of a channel is the permission to use the block on this channel.
   *
   * @return void
   */
  public function testOneTemplateByChannel(): void
  {
    $editorComponent = new EditorComponent();
    $editorComponent->setTemplate('web', '  text.html.twig ');
    $editorComponent->setTemplate('email', 'email/text.html.twig');

    self::assertSame('text.html.twig', $editorComponent->getTemplate('web'), 'The template is trimmed.');
    self::assertTrue($editorComponent->hasTemplate('email'));
    self::assertFalse($editorComponent->hasTemplate('app'));
    self::assertNull($editorComponent->getTemplate('app'));

    $editorComponent->setTemplate('email', ' ');
    self::assertFalse($editorComponent->hasTemplate('email'), 'An empty template removes the channel.');
    $editorComponent->setTemplate('web', null);
    self::assertSame([], $editorComponent->getTemplates());
  }

  /**
   * testTheDescriptionOfAnEditorComponent
   * Optional: trimmed, an empty text is null.
   *
   * @return void
   */
  public function testTheDescriptionOfAnEditorComponent(): void
  {
    $editorComponent = new EditorComponent();
    self::assertNull($editorComponent->getDescription());

    self::assertSame('A title of a section.', $editorComponent->setDescription("  A title of a section.\n")->getDescription());
    self::assertNull($editorComponent->setDescription('  ')->getDescription());
    self::assertNull($editorComponent->setDescription('A title.')->setDescription(null)->getDescription());
  }

  /**
   * testTheDefaultVariant
   *
   * @return void
   */
  public function testTheDefaultVariant(): void
  {
    $editorComponent = new EditorComponent();
    self::assertNull($editorComponent->getDefaultVariant(), 'No variant.');

    $editorComponent->setVariants(['small' => ['label' => 'Small', 'default' => false], 'big' => ['label' => 'Big', 'default' => true]]);
    self::assertSame('big', $editorComponent->getDefaultVariant());

    $editorComponent->setVariants(['small' => ['label' => 'Small', 'default' => false], 'big' => ['label' => 'Big', 'default' => false]]);
    self::assertSame('small', $editorComponent->getDefaultVariant(), 'Without default: the first one.');
  }

  /**
   * testTheFieldsVisibleInAVariant
   *
   * @return void
   */
  public function testTheFieldsVisibleInAVariant(): void
  {
    $field = new EditorComponentType();
    self::assertTrue($field->isVisibleInVariant(null), 'A field without variant is always shown.');
    self::assertTrue($field->isVisibleInVariant('big'));

    $field->setVariants(['big', 'big', 'huge']);
    self::assertSame(['big', 'huge'], $field->getVariants());
    self::assertTrue($field->isVisibleInVariant('huge'));
    self::assertFalse($field->isVisibleInVariant('small'));
    self::assertFalse($field->isVisibleInVariant(null));
  }

  /**
   * testTheFieldsOfAnEditorComponent
   *
   * @return void
   */
  public function testTheFieldsOfAnEditorComponent(): void
  {
    $editorComponent = new EditorComponent();
    $editorComponent->setName('Text')->setKeyname('text');
    $group = new EditorComponentType();
    $group->setName('Group')->setType('group')->setOptions(['collapsed' => true]);
    $child = new EditorComponentType()->setName('Child');
    $editorComponent->addField($group)->addField($group);
    $group->addChild($child)->addChild($child);

    self::assertSame('Text', (string) $editorComponent);
    self::assertSame('Group', (string) $group);
    self::assertCount(2, $editorComponent->getFields(), 'The children of a group are fields of the component.');
    self::assertSame([$group], $editorComponent->getRootFields());
    self::assertSame([$child], $group->getChildren()->toArray());
    self::assertTrue($group->getOption('collapsed'));
    self::assertSame('none', $group->getOption('unknown', 'none'));
    self::assertFalse($editorComponent->isLayout());
    self::assertFalse($group->getIsRequired());

    $group->removeChild($child);
    self::assertNull($child->getParent());
    $editorComponent->removeField($group);
    self::assertCount(1, $editorComponent->getFields());
    self::assertSame('', (string) new EditorComponent());
  }

  /**
   * testTheOwnerOfBlocks
   *
   * @return void
   */
  public function testTheOwnerOfBlocks(): void
  {
    $page = new Page();
    $header = new Component();
    $text = new Component();

    self::assertSame('web', $page->getContentBlockChannel(), 'The website by default.');
    self::assertNull($page->getComponentsUpdated());
    self::assertSame([], $page->getComponentsByArea());

    $page->addComponent(ComponentsInterface::DEFAULT_AREA, $text)->addComponent('header', $header);
    self::assertSame(['master', 'header'], $page->getComponentsAreas());
    self::assertSame([$text->getId() => $text], $page->getComponentsByArea());
    self::assertSame('master', $text->getArea());
    self::assertSame('Page', $text->getObjectClassname());
    self::assertSame($page->getId(), $text->getObjectId());
    self::assertInstanceOf(\DateTimeInterface::class, $page->getComponentsUpdated());

    $page->removeComponent('header', $header)->removeComponent('header', $text);
    self::assertSame([$header->getId() => $header], $page->getComponentsRemoved(), 'Only a block of the area is removed.');
    self::assertSame([], $page->getComponentsByArea('header'));

    $page->addComponent('footer', $header);
    self::assertSame([], $page->getComponentsRemoved(), 'A block added again is no more removed.');

    $date = new \DateTime('2020-01-01');
    $page->setComponentsUpdated($date);
    $page->setComponents(['master' => []], false);
    self::assertSame($date, $page->getComponentsUpdated(), 'Loading the blocks does not change the date.');
    self::assertSame(['master' => []], $page->getComponents());
    $page->setComponents([]);
    self::assertNotSame($date, $page->getComponentsUpdated());
  }

  /**
   * testTheOtherValuesOfABlock
   *
   * @return void
   */
  public function testTheOtherValuesOfABlock(): void
  {
    $library = new Library();
    $component = new Component();
    $component->setVariant('big')->setAnchor('intro')->setCssClass('my-class')->setIsEnabled(false)->setPosition(4);

    self::assertSame('master', $component->getArea());
    self::assertSame(0, new Component()->getPosition());
    self::assertSame('big', $component->getVariant());
    self::assertSame('intro', $component->getAnchor());
    self::assertSame('my-class', $component->getCssClass());
    self::assertFalse($component->getIsEnabled());
    self::assertSame(4, $component->getPosition());
    self::assertFalse($component->isLibraryBlock());
    self::assertTrue($component->setLibrary($library)->isLibraryBlock());
    self::assertSame($library, $component->getLibrary());
  }

  /**
   * testTheLibrariesAndNavigationsAreFilteredByDomain
   *
   * @return void
   */
  public function testTheLibrariesAndNavigationsAreFilteredByDomain(): void
  {
    foreach ([new Library(), new Navigation()] as $entity)
    {
      self::assertInstanceOf(FilterByDomainInterface::class, $entity);
      self::assertNull($entity->getDomainId(), $entity::class);
      self::assertSame(FilterByDomainInterface::DOMAIN_ID_MASTER, $entity->setDomainId()->getDomainId(), $entity::class);
      self::assertSame('other', $entity->setDomainId('other')->getDomainId(), $entity::class);
    }
  }

  /**
   * testTheTranslationsAreOwnersOfBlocks
   * The blocks of a library or of a navigation are attached to its translation.
   *
   * @return void
   */
  public function testTheTranslationsAreOwnersOfBlocks(): void
  {
    $kit = new ContentBlockKit();
    $library = new Library();
    $library->setKeyname('footer')->setAccessibleInContent(true);
    $library->setCurrentLanguage('fr');
    $libraryTranslate = $library->createNewTranslateByLanguage();
    self::assertInstanceOf(LibraryTranslate::class, $libraryTranslate);
    $libraryTranslate->setName('Pied de page');
    $navigation = new Navigation();
    $navigation->setKeyname('main');
    $navigation->setCurrentLanguage('fr');
    $navigationTranslate = $navigation->createNewTranslateByLanguage();
    self::assertInstanceOf(NavigationTranslate::class, $navigationTranslate);
    $navigationTranslate->setName('Menu');
    $kit->doctrine->persist($library);
    $kit->doctrine->persist($libraryTranslate);
    $kit->doctrine->persist($navigation);
    $kit->doctrine->persist($navigationTranslate);
    $text = $kit->editorComponent('text');
    foreach ([$libraryTranslate, $navigationTranslate] as $owner)
    {
      self::assertInstanceOf(ComponentsInterface::class, $owner);
      $kit->component($owner, $text);
    }
    $kit->save();

    self::assertSame(
      [['LibraryTranslate', $libraryTranslate->getId()], ['NavigationTranslate', $navigationTranslate->getId()]],
      array_map(static fn (array $row): array => array_values($row), $kit->connection->fetchAllAssociative('SELECT object_classname, object_id FROM austral_content_block_component ORDER BY object_classname'))
    );
    $library = $kit->doctrine->find(Library::class, $library->getId());
    self::assertInstanceOf(Library::class, $library);
    self::assertTrue($library->getAccessibleInContent());
    self::assertCount(1, $library->getTranslates());
    self::assertTrue($libraryTranslate->getIsReferent());
  }

  /**
   * testTheNameAndTheAlternativeTextOfTheFilesAreInTheEditor
   * entity-file-bundle adds to the modal of the editor of a file the name of the file (virtualNameField) and, for the
   * image, its alternative text (altField): properties of the value, stored in its data.
   *
   * @return void
   */
  public function testTheNameAndTheAlternativeTextOfTheFilesAreInTheEditor(): void
  {
    $image = self::uploadParameters('image');
    self::assertSame('imageReelname', $image->virtualNameField);
    self::assertSame('imageAlt', $image->altField);
    $file = self::uploadParameters('file');
    self::assertSame('fileReelname', $file->virtualNameField);
    self::assertNull($file->altField, 'No alternative text for a file.');

    $value = new ComponentValue();
    $value->setImageAlt('A photo')->setImageReelname('my-photo.jpg');
    self::assertSame('A photo', $value->getImageAlt());
    self::assertSame('my-photo.jpg', $value->getImageReelname());
  }

  /**
   * uploadParameters
   * The attribute UploadParameters of a property of ComponentValue.
   *
   * @param string $property
   *
   * @return UploadParameters
   */
  private static function uploadParameters(string $property): UploadParameters
  {
    $attributes = new \ReflectionProperty(BaseComponentValue::class, $property)->getAttributes(UploadParameters::class);
    self::assertCount(1, $attributes);

    return $attributes[0]->newInstance();
  }
}
