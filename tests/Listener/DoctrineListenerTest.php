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

use Austral\ContentBlockBundle\Exception\EditorComponentInUseException;
use Austral\ContentBlockBundle\Exception\LibraryInUseException;
use Austral\ContentBlockBundle\Listener\DoctrineListener;
use Austral\ContentBlockBundle\Repository\ComponentRepository;
use Austral\ContentBlockBundle\Tests\Fixtures\ContentBlockKit;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The blocks of a deleted owner are deleted with it, a used EditorComponent cannot be deleted.
 */
#[CoversClass(DoctrineListener::class)]
#[CoversClass(EditorComponentInUseException::class)]
#[CoversClass(LibraryInUseException::class)]
#[CoversClass(ComponentRepository::class)]
final class DoctrineListenerTest extends TestCase
{
  /**
   * Tables of the blocks and of their values.
   */
  private const string COMPONENTS = 'austral_content_block_component';
  private const string VALUES = 'austral_content_block_component_value';

  /**
   * @var ContentBlockKit
   */
  private ContentBlockKit $kit;

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->kit = new ContentBlockKit();
  }

  /**
   * testAnUnusedEditorComponentIsDeleted
   *
   * @return void
   */
  public function testAnUnusedEditorComponentIsDeleted(): void
  {
    $editorComponent = $this->kit->editorComponent('text');
    $this->kit->field($editorComponent, 'title');
    $this->kit->save();

    $this->kit->doctrine->remove($this->find(EditorComponent::class, $editorComponent->getId()));
    $this->kit->save();

    self::assertSame(0, $this->kit->count('austral_content_block_editor_component'));
    self::assertSame(0, $this->kit->count('austral_content_block_editor_component_type'), 'Its fields are deleted with it.');
  }

  /**
   * testAUsedEditorComponentIsRefused
   *
   * @return void
   */
  public function testAUsedEditorComponentIsRefused(): void
  {
    $editorComponent = $this->kit->editorComponent('text');
    $editorComponent->setName('Text block');
    foreach ([new Page('One'), new Page('Two')] as $page)
    {
      $this->kit->doctrine->persist($page);
      $this->kit->component($page, $editorComponent);
    }
    $this->kit->save();

    try
    {
      $this->kit->doctrine->remove($this->find(EditorComponent::class, $editorComponent->getId()));
      self::fail('A used EditorComponent cannot be deleted.');
    }
    catch (EditorComponentInUseException $exception)
    {
      self::assertSame('Text block', $exception->getEditorComponentName());
      self::assertSame(2, $exception->getCount());
      self::assertSame('The component "Text block" cannot be deleted: it is used by 2 block(s).', $exception->getMessage());
      self::assertInstanceOf(\DomainException::class, $exception);
    }
    $this->kit->doctrine->clear();
    self::assertSame(1, $this->kit->count('austral_content_block_editor_component'));
    self::assertSame(2, $this->kit->count(self::COMPONENTS));
  }

  /**
   * testTheMessageOfTheExceptionIsTranslated
   *
   * @return void
   */
  public function testTheMessageOfTheExceptionIsTranslated(): void
  {
    $exception = new EditorComponentInUseException('Text', 3);
    $translator = $this->createMock(TranslatorInterface::class);
    $translator->expects(self::once())
      ->method('trans')
      ->with(EditorComponentInUseException::MESSAGE_KEY, ['%name%' => 'Text', '%count%' => 3], 'austral', 'fr')
      ->willReturn('Traduit');

    self::assertSame('Traduit', $exception->trans($translator, 'fr'));
    foreach (['en', 'fr'] as $locale)
    {
      $translations = Yaml::parseFile(\dirname(__DIR__, 2)."/translations/austral.{$locale}.yaml");
      self::assertIsArray($translations);
      $message = $translations['content_block']['errors']['editor_component_in_use'] ?? null;
      self::assertIsString($message, $locale);
      self::assertStringContainsString('%name%', $message, $locale);
      self::assertStringContainsString('%count%', $message, $locale);
    }
  }

  /**
   * testTheBlocksOfADeletedOwnerAreDeleted
   * The blocks of every area, their children and all their values; the blocks of the other owners are kept.
   *
   * @return void
   */
  public function testTheBlocksOfADeletedOwnerAreDeleted(): void
  {
    $text = $this->kit->editorComponent('text');
    $field = $this->kit->field($text, 'title');
    $list = $this->kit->field($text, 'items', 'list');
    $page = new Page('Deleted');
    $other = new Page('Kept');
    $this->kit->doctrine->persist($page);
    $this->kit->doctrine->persist($other);
    $section = $this->kit->component($page, $this->kit->editorComponent('section', true));
    $child = $this->kit->component($page, $text);
    $section->addChild($child);
    $this->kit->value($child, $field, 'Hello');
    $listValue = $this->kit->value($child, $list);
    $row = new ComponentValue()->setEditorComponentType($field)->setContent('Row');
    $listValue->addChild($row);
    $this->kit->doctrine->persist($row);
    $this->kit->value($this->kit->component($page, $text, 'footer'), $field, 'Footer');
    $kept = $this->kit->component($other, $text);
    $this->kit->value($kept, $field, 'Kept');
    $this->kit->save();
    self::assertSame(4, $this->kit->count(self::COMPONENTS));
    self::assertSame(5, $this->kit->count(self::VALUES));

    $this->kit->doctrine->remove($this->find(Page::class, $page->getId()));
    $this->kit->save();

    self::assertSame([$kept->getId()], $this->kit->connection->fetchFirstColumn('SELECT id FROM '.self::COMPONENTS));
    self::assertSame(['Kept'], $this->kit->connection->fetchFirstColumn('SELECT content FROM '.self::VALUES));
    self::assertSame(1, $this->kit->count('test_page'));
  }

  /**
   * testTheBlocksOfADeletedTranslationAreDeleted
   *
   * @return void
   */
  public function testTheBlocksOfADeletedTranslationAreDeleted(): void
  {
    $library = new Library();
    $library->setKeyname('footer');
    $library->setCurrentLanguage('fr');
    $translate = $library->createNewTranslateByLanguage();
    self::assertInstanceOf(LibraryTranslate::class, $translate);
    $translate->setName('Pied de page');
    $this->kit->doctrine->persist($library);
    $this->kit->doctrine->persist($translate);
    $this->kit->component($translate, $this->kit->editorComponent('text'));
    $this->kit->save();

    $translate = $this->find(LibraryTranslate::class, $translate->getId());
    $this->kit->doctrine->remove($translate);
    $this->kit->save();

    self::assertSame(0, $this->kit->count(self::COMPONENTS));
  }

  /**
   * testAnUnusedLibraryIsDeleted
   *
   * @return void
   */
  public function testAnUnusedLibraryIsDeleted(): void
  {
    $library = $this->library('contact');
    $this->kit->save();

    $this->kit->doctrine->remove($this->find(Library::class, $library->getId()));
    $this->kit->save();

    self::assertSame(0, $this->kit->count('austral_content_block_library'));
  }

  /**
   * testAUsedLibraryIsRefused
   * A library placed as a block cannot be deleted (Component.library ON DELETE RESTRICT).
   *
   * @return void
   */
  public function testAUsedLibraryIsRefused(): void
  {
    $library = $this->library('contact');
    $page = new Page();
    $this->kit->doctrine->persist($page);
    foreach ([1, 2, 3] as $position)
    {
      $this->kit->component($page, $this->kit->editorComponent("block-{$position}"))->setLibrary($library)->setPosition($position);
    }
    $this->kit->save();

    try
    {
      $this->kit->doctrine->remove($this->find(Library::class, $library->getId()));
      self::fail('A used library cannot be deleted.');
    }
    catch (LibraryInUseException $exception)
    {
      self::assertSame('contact', $exception->getLibraryName());
      self::assertSame(3, $exception->getCount());
      self::assertSame('The library "contact" cannot be deleted: it is placed in 3 block(s).', $exception->getMessage());
      self::assertInstanceOf(\DomainException::class, $exception);
    }
    $this->kit->doctrine->clear();
    self::assertSame(1, $this->kit->count('austral_content_block_library'));
    self::assertSame(3, $this->kit->count(self::COMPONENTS));
  }

  /**
   * testTheMessageOfTheLibraryExceptionIsTranslated
   *
   * @return void
   */
  public function testTheMessageOfTheLibraryExceptionIsTranslated(): void
  {
    $exception = new LibraryInUseException('contact', 2);
    $translator = $this->createMock(TranslatorInterface::class);
    $translator->expects(self::once())
      ->method('trans')
      ->with(LibraryInUseException::MESSAGE_KEY, ['%name%' => 'contact', '%count%' => 2], 'austral', null)
      ->willReturn('Traduit');

    self::assertSame('Traduit', $exception->trans($translator));
    foreach (['en', 'fr'] as $locale)
    {
      $translations = Yaml::parseFile(\dirname(__DIR__, 2)."/translations/austral.{$locale}.yaml");
      self::assertIsArray($translations);
      $message = $translations['content_block']['errors']['library_in_use'] ?? null;
      self::assertIsString($message, $locale);
      self::assertStringContainsString('%name%', $message, $locale);
      self::assertStringContainsString('%count%', $message, $locale);
      self::assertIsString($translations['content_block']['default_container']['name'] ?? null, $locale);
    }
  }

  /**
   * testTheOtherEntitiesAreIgnored
   *
   * @return void
   */
  public function testTheOtherEntitiesAreIgnored(): void
  {
    $page = new Page();
    $this->kit->doctrine->persist($page);
    $component = $this->kit->component($page, $this->kit->editorComponent('text'));
    $this->kit->component($page, $this->kit->editorComponent('quote'));
    $this->kit->save();

    $this->kit->doctrine->remove($this->find(Component::class, $component->getId()));
    $this->kit->save();

    self::assertSame(1, $this->kit->count(self::COMPONENTS), 'Deleting a block deletes only this block.');
    self::assertSame(1, $this->kit->count('test_page'));
  }

  /**
   * testTheRepositoryCountsAndDeletes
   *
   * @return void
   */
  public function testTheRepositoryCountsAndDeletes(): void
  {
    $page = new Page();
    $this->kit->doctrine->persist($page);
    $text = $this->kit->editorComponent('text');
    $this->kit->value($this->kit->component($page, $text), $this->kit->field($text, 'title'), 'Hello');
    $this->kit->component($page, $this->kit->editorComponent('quote'));
    $this->kit->save();

    $repository = $this->kit->doctrine->getRepository(Component::class);
    self::assertInstanceOf(ComponentRepository::class, $repository);
    self::assertSame(1, $repository->countByEditorComponent($text->getId()));
    self::assertSame(0, $repository->countByEditorComponent('unknown'));
    self::assertSame(0, $repository->countByLibrary('unknown'));
    self::assertSame(0, $repository->deleteByOwner('Page', 'unknown'));
    self::assertSame(0, $repository->deleteByOwner('Other', $page->getId()), 'The short classname is part of the owner.');
    self::assertSame(2, $repository->deleteByOwner('Page', $page->getId()));
    self::assertSame(0, $this->kit->count(self::VALUES));
  }

  /**
   * library
   *
   * @param string $keyname
   *
   * @return Library
   */
  private function library(string $keyname): Library
  {
    $library = new Library();
    $library->setKeyname($keyname);
    $this->kit->doctrine->persist($library);

    return $library;
  }

  /**
   * find
   *
   * @template E of object
   *
   * @param class-string<E> $class
   * @param string          $id
   *
   * @return E
   */
  private function find(string $class, string $id): object
  {
    $entity = $this->kit->doctrine->find($class, $id);
    self::assertInstanceOf($class, $entity);

    return $entity;
  }
}
