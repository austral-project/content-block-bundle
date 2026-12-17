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

namespace Austral\ContentBlockBundle\Tests\Listener;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Field\Type\FileType;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\ContentBlockBundle\Field\Type\ListType;
use Austral\ContentBlockBundle\Listener\FileOwnerListener;
use Austral\ContentBlockBundle\Owner\OwnerClassResolver;
use Austral\ContentBlockBundle\Tests\Fixtures\ArrayLogger;
use Austral\ContentBlockBundle\Tests\Fixtures\ContentBlockKit;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Article;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ArticleTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Navigation;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\NavigationTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Product;
use Austral\Contracts\File\FileInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityFileBundle\Event\FileOwnerEvent;
use Austral\EntityFileBundle\File\Mapping\FieldFileMapping;
use Austral\EntityFileBundle\Security\PrivateFile;
use Doctrine\DBAL\ConnectionException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityNotFoundException;
use Doctrine\Persistence\Mapping\MappingException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The owners of the image and the file of a value of a block (FileOwnerEvent of entity-file-bundle): the owner of the
 * block of the first level and its master, private; a library or a navigation and its translation, public.
 */
#[CoversClass(FileOwnerListener::class)]
final class FileOwnerListenerTest extends TestCase
{
  /**
   * @var ContentBlockKit
   */
  private ContentBlockKit $kit;

  /**
   * @var ArrayLogger
   */
  private ArrayLogger $logger;

  /**
   * @var EditorComponent
   */
  private EditorComponent $section;

  /**
   * @var EditorComponent
   */
  private EditorComponent $document;

  /**
   * @var EditorComponentType
   */
  private EditorComponentType $file;

  /**
   * @var EditorComponentType
   */
  private EditorComponentType $list;

  /**
   * @var EditorComponentType
   */
  private EditorComponentType $group;

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->kit = new ContentBlockKit();
    $this->logger = new ArrayLogger();
    $this->section = $this->kit->editorComponent('section', true);
    $this->document = $this->kit->editorComponent('document');
    $this->file = $this->kit->field($this->document, 'file', FileType::getName());
    $this->list = $this->kit->field($this->document, 'files', ListType::getName());
    $this->group = $this->kit->field($this->document, 'download', GroupType::getName());
    $this->kit->doctrine->flush();
  }

  /**
   * testTheFileOfAnotherEntityIsNotAnswered
   * No query: the file of an entity that is not a value of a block.
   *
   * @return void
   */
  public function testTheFileOfAnotherEntityIsNotAnswered(): void
  {
    $entityManager = $this->createMock(EntityManagerInterface::class);
    $entityManager->expects(self::never())->method(self::anything());
    $event = $this->event(new EditorComponent());

    new FileOwnerListener($entityManager, new OwnerClassResolver($entityManager), $this->logger)->fileOwner($event);

    self::assertSame([], $event->getOwners());
  }

  /**
   * testAValueNotAttachedToABlockHasNoOwner
   *
   * @return void
   */
  public function testAValueNotAttachedToABlockHasNoOwner(): void
  {
    $entityManager = $this->createMock(EntityManagerInterface::class);
    $entityManager->expects(self::never())->method(self::anything());
    $event = $this->event(new ComponentValue());

    new FileOwnerListener($entityManager, new OwnerClassResolver($entityManager), $this->logger)->fileOwner($event);

    self::assertSame([], $event->getOwners());
    self::assertSame([], $this->logger->messages(), 'Not an error.');
  }

  /**
   * testTheOwnerOfAPage
   * An owner that is not a translation: one owner, private (its URL decides).
   *
   * @return void
   */
  public function testTheOwnerOfAPage(): void
  {
    $page = new Page('Home');
    $this->kit->doctrine->persist($page);
    $value = $this->fileValue($page);

    $event = $this->owners($value);

    self::assertSame([[Page::class, $page->getId()]], self::ids($event->getOwners()));
    self::assertFalse($event->isPublicOwner($event->getOwners()[0]));
  }

  /**
   * testAMasterThatIsAnOwnerIsTheOnlyOwner
   * A master (not a translation) owner of blocks: no other owner.
   *
   * @return void
   */
  public function testAMasterThatIsAnOwnerIsTheOnlyOwner(): void
  {
    $product = new Product();
    $this->kit->doctrine->persist($product);
    $value = $this->fileValue($product);

    $event = $this->owners($value);

    self::assertSame([[Product::class, $product->getId()]], self::ids($event->getOwners()));
  }

  /**
   * testATranslationAndItsMasterArePrivateOwners
   * The URL of a translated entity is on its master: both are given, private, in at most two queries.
   *
   * @return void
   */
  public function testATranslationAndItsMasterArePrivateOwners(): void
  {
    $article = new Article();
    $translate = $this->translate($article, 'fr');
    $value = $this->fileValue($translate);
    $this->kit->save();
    $value = $this->kit->doctrine->find(ComponentValue::class, $value->getId());
    self::assertInstanceOf(ComponentValue::class, $value);
    $this->kit->queries->reset();

    $event = $this->owners($value, reload: false);

    self::assertSame([[ArticleTranslate::class, $translate->getId()], [Article::class, $article->getId()]], self::ids($event->getOwners()));
    foreach ($event->getOwners() as $owner)
    {
      self::assertFalse($event->isPublicOwner($owner), $owner::class);
    }
    self::assertLessThanOrEqual(2, \count($this->kit->queries->selects()), 'The block and the owner.');
  }

  /**
   * testTheValuesOfTheChildBlocksAndOfTheListsAndGroupsHaveTheOwnerOfTheBlockOfTheFirstLevel
   *
   * @return void
   */
  public function testTheValuesOfTheChildBlocksAndOfTheListsAndGroupsHaveTheOwnerOfTheBlockOfTheFirstLevel(): void
  {
    $page = new Page('Documents');
    $this->kit->doctrine->persist($page);
    $container = $this->kit->component($page, $this->section);
    $block = new Component();
    $block->setEditorComponent($this->document);
    $page->addComponent(ComponentsInterface::DEFAULT_AREA, $block);
    $container->addChild($block);
    $this->kit->doctrine->persist($block);

    $inChildBlock = $this->kit->value($block, $this->file);
    $list = $this->kit->value($block, $this->list);
    $inList = $this->child($list, 1);
    $group = $this->kit->value($block, $this->group);
    $inGroup = $this->child($group);
    $this->kit->save();

    foreach (['child block' => $inChildBlock, 'list' => $inList, 'group' => $inGroup] as $case => $value)
    {
      self::assertSame([[Page::class, $page->getId()]], self::ids($this->owners($value)->getOwners()), $case);
    }
  }

  /**
   * testTheOwnersOfTheBlocksOfALibraryOrANavigationArePublic
   * A library or a navigation has no URL and is shown on several pages: its translation and itself are public owners.
   *
   * @param class-string<Library|Navigation> $class
   *
   * @return void
   */
  #[DataProvider('publicOwners')]
  public function testTheOwnersOfTheBlocksOfALibraryOrANavigationArePublic(string $class): void
  {
    $master = new $class();
    $master->setKeyname('footer');
    $translate = Library::class === $class ? new LibraryTranslate() : new NavigationTranslate();
    $translate->setMaster($master);
    $translate->setLanguage('fr');
    $translate->setIsReferent(true);
    $translate->setName('Footer');
    $master->addTranslates($translate);
    $this->kit->doctrine->persist($master);
    $this->kit->doctrine->persist($translate);
    $value = $this->fileValue($translate);

    $event = $this->owners($value);

    self::assertSame([[$translate::class, $translate->getId()], [$class, $master->getId()]], self::ids($event->getOwners()));
    foreach ($event->getOwners() as $owner)
    {
      self::assertTrue($event->isPublicOwner($owner), $owner::class);
    }
  }

  /**
   * publicOwners
   *
   * @return iterable<string, array{class-string<Library|Navigation>}>
   */
  public static function publicOwners(): iterable
  {
    yield 'library' => [Library::class];
    yield 'navigation' => [Navigation::class];
  }

  /**
   * testAnUnknownOrMissingOwnerHasNoOwner
   *
   * @return void
   */
  public function testAnUnknownOrMissingOwnerHasNoOwner(): void
  {
    $page = new Page();
    $this->kit->doctrine->persist($page);
    $value = $this->fileValue($page);
    $value->getComponent()->setObjectClassname('Unknown');
    $this->kit->save();
    $this->kit->queries->reset();

    self::assertSame([], $this->owners($value)->getOwners(), 'Unknown class.');
    self::assertSame([], preg_grep('/test_page/', $this->kit->queries->selects()), 'No query of the owner.');

    $value = $this->kit->doctrine->find(ComponentValue::class, $value->getId());
    self::assertInstanceOf(ComponentValue::class, $value);
    $value->getComponent()->setObjectClassname('Page')->setObjectId('missing-id');
    $this->kit->save();
    self::assertSame([], $this->owners($value)->getOwners(), 'Owner deleted.');
    self::assertSame([], $this->logger->messages());
  }

  /**
   * testAnErrorOfDoctrineGivesAWarningAndNoOwner
   *
   * @param \Throwable $exception
   *
   * @return void
   */
  #[DataProvider('doctrineErrors')]
  public function testAnErrorOfDoctrineGivesAWarningAndNoOwner(\Throwable $exception): void
  {
    $event = $this->event($this->detachedValue());

    $this->failingListener($exception)->fileOwner($event);

    self::assertSame([], $event->getOwners());
    self::assertCount(1, $this->logger->messages('warning'));
    self::assertStringContainsString($exception->getMessage(), $this->logger->messages('warning')[0]);
  }

  /**
   * doctrineErrors
   *
   * @return iterable<string, array{\Throwable}>
   */
  public static function doctrineErrors(): iterable
  {
    yield 'ORM' => [EntityNotFoundException::fromClassNameAndIdentifier(Page::class, ['page-id'])];
    yield 'DBAL' => [new ConnectionException('Connection lost.')];
    yield 'Persistence' => [MappingException::nonExistingClass('Page')];
  }

  /**
   * testAnotherErrorIsNotCaught
   *
   * @return void
   */
  public function testAnotherErrorIsNotCaught(): void
  {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unexpected.');

    $this->failingListener(new \RuntimeException('Unexpected.'))->fileOwner($this->event($this->detachedValue()));
  }

  /**
   * failingListener
   * A listener whose query of the owner throws an exception.
   *
   * @param \Throwable $exception
   *
   * @return FileOwnerListener
   */
  private function failingListener(\Throwable $exception): FileOwnerListener
  {
    $entityManager = $this->createStub(EntityManagerInterface::class);
    $entityManager->method('find')->willThrowException($exception);
    $resolver = $this->createStub(OwnerClassResolver::class);
    $resolver->method('resolve')->willReturn(Page::class);

    return new FileOwnerListener($entityManager, $resolver, $this->logger);
  }

  /**
   * detachedValue
   * A value of a block of a page, not saved.
   *
   * @return ComponentValue
   */
  private function detachedValue(): ComponentValue
  {
    $component = new Component();
    $component->setObjectClassname('Page')->setObjectId('page-id');
    $value = new ComponentValue();
    $value->setComponent($component);

    return $value;
  }

  /**
   * translate
   *
   * @param TranslateMasterInterface<object> $master
   * @param string                           $language
   *
   * @return ArticleTranslate
   */
  private function translate(TranslateMasterInterface $master, string $language): ArticleTranslate
  {
    $this->kit->doctrine->persist($master);
    $translate = $master->createNewTranslateByLanguage();
    self::assertInstanceOf(ArticleTranslate::class, $translate);
    $translate->setLanguage($language);
    $translate->setIsReferent(true);
    $master->addTranslateByLanguage($translate);
    $this->kit->doctrine->persist($translate);

    return $translate;
  }

  /**
   * fileValue
   * The value of the file of a block of the first level of an owner, saved.
   *
   * @param ComponentsInterface $owner
   *
   * @return ComponentValue
   */
  private function fileValue(ComponentsInterface $owner): ComponentValue
  {
    $value = $this->kit->value($this->kit->component($owner, $this->document), $this->file);
    $this->kit->doctrine->flush();

    return $value;
  }

  /**
   * child
   * A value of a row of a list or of a group.
   *
   * @param ComponentValue $parent
   * @param int            $row
   *
   * @return ComponentValue
   */
  private function child(ComponentValue $parent, int $row = 0): ComponentValue
  {
    $child = new ComponentValue();
    $child->setEditorComponentType($this->file);
    $parent->addChild($child, $row);
    $this->kit->doctrine->persist($child);

    return $child;
  }

  /**
   * owners
   * Asks the owners of the file of a value, read again from the database.
   *
   * @param ComponentValue $value
   * @param bool           $reload
   *
   * @return FileOwnerEvent<object>
   */
  private function owners(ComponentValue $value, bool $reload = true): FileOwnerEvent
  {
    if ($reload)
    {
      $this->kit->save();
      $value = $this->kit->doctrine->find(ComponentValue::class, $value->getId());
      self::assertInstanceOf(ComponentValue::class, $value);
    }
    $event = $this->event($value);
    new FileOwnerListener($this->kit->doctrine, new OwnerClassResolver($this->kit->doctrine), $this->logger)->fileOwner($event);

    return $event;
  }

  /**
   * event
   *
   * @param FileInterface<object> $object
   *
   * @return FileOwnerEvent<object>
   */
  private function event(FileInterface $object): FileOwnerEvent
  {
    // FieldFileMapping is final and not read by the listener
    $mapping = new \ReflectionClass(FieldFileMapping::class)->newInstanceWithoutConstructor();

    return new FileOwnerEvent(new PrivateFile($object, 'file', $mapping));
  }

  /**
   * ids
   *
   * @param list<object> $owners
   *
   * @return list<array{class-string, string}>
   */
  private static function ids(array $owners): array
  {
    return array_map(static fn (object $owner): array => [$owner::class, method_exists($owner, 'getId') ? (string) $owner->getId() : ''], $owners);
  }
}
