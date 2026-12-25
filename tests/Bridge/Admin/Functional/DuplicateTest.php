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

namespace Austral\ContentBlockBundle\Tests\Bridge\Admin\Functional;

use Austral\ContentBlockBundle\Bridge\Admin\Admin\KeynameTrait;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Listener\DoctrineListener;
use Austral\ContentBlockBundle\Listener\EntityManagerListener;
use Austral\ContentBlockBundle\Repository\ComponentRepository;
use Austral\ContentBlockBundle\Repository\ComponentValueRepository;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\WebPage;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Navigation;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\NavigationTranslate;
use Austral\EntityBundle\EntityManager\EntityManager;
use Austral\EntityBundle\Mapping\Mapping;
use Austral\EntityFileBundle\File\Mapping\FieldFileMapping;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The duplication of the admin: the copies have their blocks, their values and their files, or their fields; the files
 * of the blocks deleted with their owner.
 */
#[CoversClass(EntityManagerListener::class)]
#[CoversClass(DoctrineListener::class)]
#[CoversClass(ComponentRepository::class)]
#[CoversClass(ComponentValueRepository::class)]
#[CoversTrait(KeynameTrait::class)]
final class DuplicateTest extends AdminTestCase
{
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
   * A container, and a block with a title, a document and a list of labels.
   *
   * @return void
   */
  protected function setUp(): void
  {
    parent::setUp();
    new Filesystem()->remove($this->storage());
    $this->section = $this->editorComponent('section', true);
    $this->text = $this->editorComponent('text', false, ['title' => 'title', 'document' => 'file', 'items' => 'list', 'label' => 'text']);
    $fields = [];
    foreach ($this->text->getFields() as $field)
    {
      $fields[(string) $field->getKeyname()] = $field;
    }
    $fields['items']->addChild($fields['label']);
  }

  /**
   * testTheCopyOfAnOwnerHasItsBlocks
   * Every block at its place (disabled ones included), the rows of the lists, and a copy of the files.
   *
   * @return void
   */
  public function testTheCopyOfAnOwnerHasItsBlocks(): void
  {
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $this->blocks($page);
    $this->save();
    $before = $this->blocksOf($page);
    self::assertCount(1, $this->files());

    $this->duplicate("pages/{$page->getId()}");

    self::assertCount(2, $this->doctrine()->getRepository(WebPage::class)->findAll());
    $copy = $this->copyOf(WebPage::class, $page->getId());
    self::assertSame($before, $this->blocksOf($copy));
    self::assertSame($before, $this->blocksOf($page), 'The original keeps its blocks.');
    self::assertCount(4, $this->doctrine()->getRepository(Component::class)->findAll());
    $names = array_unique(array_filter(array_map(static fn (ComponentValue $value): ?string => $value->getFile(), $this->doctrine()->getRepository(ComponentValue::class)->findAll())));
    self::assertCount(2, $names, 'The file is copied, not shared.');
    self::assertEqualsCanonicalizing($names, array_map(basename(...), $this->files()));
  }

  /**
   * modules
   *
   * @return iterable<string, array{string, class-string, class-string}>
   */
  public static function modules(): iterable
  {
    yield 'navigation' => ['navigation', Navigation::class, NavigationTranslate::class];
    yield 'library' => ['content-block/library', Library::class, LibraryTranslate::class];
  }

  /**
   * testTheCopyOfALibraryOrANavigation
   * A free keyname, every translation with its blocks, disabled.
   *
   * @param string                                             $path
   * @param class-string<Library|Navigation>                   $class
   * @param class-string<LibraryTranslate|NavigationTranslate> $translateClass
   *
   * @return void
   */
  #[DataProvider('modules')]
  public function testTheCopyOfALibraryOrANavigation(string $path, string $class, string $translateClass): void
  {
    $master = new $class();
    $master->setKeyname('header');
    foreach (['en', 'fr'] as $language)
    {
      $translation = new $translateClass();
      $translation->setMaster($master);
      $translation->setLanguage($language)->setIsReferent('en' === $language);
      $translation->setName("Header {$language}");
      $translation->setIsEnabled(true);
      $master->addTranslates($translation);
      $this->doctrine()->persist($translation);
      $this->blocks($translation);
    }
    $this->doctrine()->persist($master);
    $this->save();

    $this->duplicate("{$path}/{$master->getId()}");

    $copy = $this->copyOf($class, $master->getId());
    self::assertSame('header-2', $copy->getKeyname());
    self::assertCount(2, $copy->getTranslates());
    foreach ($copy->getTranslates() as $translation)
    {
      self::assertInstanceOf($translateClass, $translation);
      self::assertFalse($translation->getIsEnabled());
      self::assertCount(2, $this->blocksOf($translation));
    }
    self::assertCount(8, $this->doctrine()->getRepository(Component::class)->findAll());
    foreach ($this->doctrine()->find($class, $master->getId())?->getTranslates() ?? [] as $translation)
    {
      self::assertInstanceOf($translateClass, $translation);
      self::assertTrue($translation->getIsEnabled(), 'The original stays enabled.');
    }
  }

  /**
   * testANewTranslationHasTheBlocksOfTheReferenceOne
   * As the action "Translate" of admin-bundle: the reference translation is duplicated in another language.
   *
   * @return void
   */
  public function testANewTranslationHasTheBlocksOfTheReferenceOne(): void
  {
    $library = new Library();
    $library->setKeyname('footer');
    $translation = new LibraryTranslate();
    $translation->setMaster($library);
    $translation->setLanguage('en')->setIsReferent(true);
    $translation->setName('Footer');
    $library->addTranslates($translation);
    $this->doctrine()->persist($library);
    $this->doctrine()->persist($translation);
    $this->blocks($translation);
    $this->save();
    $entityManager = static::getContainer()->get('austral.entity_manager.content_block.library');
    self::assertInstanceOf(EntityManager::class, $entityManager);
    $library = $this->doctrine()->find(Library::class, $library->getId());
    self::assertInstanceOf(Library::class, $library);

    $copy = $entityManager->duplicate($library->getTranslateReferent() ?? self::fail('No translation.'));
    self::assertInstanceOf(LibraryTranslate::class, $copy);
    $copy->setLanguage('fr')->setIsReferent(false);
    $library->addTranslateByLanguage($copy);
    $entityManager->update($library);

    self::assertSame($this->blocksOf($translation), $this->blocksOf($copy));
    self::assertCount(2, $this->files());
  }

  /**
   * testTheCopyOfAnEditorComponent
   * Its tree of fields, a free keyname, disabled.
   *
   * @return void
   */
  public function testTheCopyOfAnEditorComponent(): void
  {
    $this->save();

    $this->duplicate("content-block/editor/{$this->text->getId()}");

    $copy = $this->copyOf(EditorComponent::class, $this->text->getId(), ['name' => 'Text']);
    self::assertSame('text-2', $copy->getKeyname());
    self::assertFalse($copy->getIsEnabled());
    $source = $this->doctrine()->find(EditorComponent::class, $this->text->getId());
    self::assertInstanceOf(EditorComponent::class, $source);
    self::assertTrue($source->getIsEnabled());
    self::assertSame(['title' => null, 'document' => null, 'items' => null, 'label' => 'items'], $this->fieldsOf($source));
    self::assertSame($this->fieldsOf($source), $this->fieldsOf($copy));
    foreach ($copy->getFields() as $field)
    {
      self::assertTrue(null === $field->getParent() || $field->getParent()->getEditorComponent() === $copy);
    }
  }

  /**
   * testAKeynameAlreadyUsed
   * Without domain-bundle, a keyname is unique among the libraries: a message in the form.
   *
   * @return void
   */
  public function testAKeynameAlreadyUsed(): void
  {
    $library = new Library();
    $library->setKeyname('footer');
    $this->doctrine()->persist($library);
    $this->save();
    $this->login('root');
    $url = '/austral-admin/content-block/library/new';
    $form = self::html($this->request('GET', $url))->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    $values = array_map(static fn (array $value): array => [$value[0], match ($value[0])
    {
      'form[name]' => 'Footer',
      'form[keyname]' => 'footer',
      default => $value[1],
    }], self::formValues($form));

    $response = $this->request('POST', $url, self::parameters([...$values, ['_save', '']]));

    self::assertSame(422, $response->getStatusCode());
    self::assertStringContainsString('The keyname "footer" is already used on this domain.', html_entity_decode((string) $response->getContent()));
  }

  /**
   * testTheFilesOfTheBlocksAreDeletedWithTheirOwner
   * After the flush only; a file that another value uses is kept.
   *
   * @return void
   */
  public function testTheFilesOfTheBlocksAreDeletedWithTheirOwner(): void
  {
    $page = new WebPage('Home');
    $sharing = new WebPage('Data of 3.1');
    $deleted = [];
    foreach ([$page, $sharing] as $owner)
    {
      $this->doctrine()->persist($owner);
      $deleted[] = $this->blocks($owner);
    }
    $shared = $this->value($this->component($page, $this->text), 'document', null);
    $this->document($shared);
    $this->value($this->component($sharing, $this->text), 'document', null)->setFile($shared->getFile());
    $this->save();
    self::assertCount(3, $this->files());
    $names = array_map(basename(...), $this->files());

    $this->doctrine()->remove($this->page($page->getId()));
    self::assertCount(3, $this->files(), 'Nothing is deleted before the flush.');
    $this->save();
    self::assertEqualsCanonicalizing(array_diff($names, [$deleted[0]]), array_map(basename(...), $this->files()));

    $this->doctrine()->remove($this->page($sharing->getId()));
    $this->save();
    self::assertSame([], $this->files());
    self::assertSame([], $this->doctrine()->getRepository(ComponentValue::class)->findAll());
  }

  /**
   * blocks
   * A container and a disabled block in it, with a title, a document and two rows.
   *
   * @param ComponentsInterface $owner
   *
   * @return string the name of the file
   */
  private function blocks(ComponentsInterface $owner): string
  {
    $root = $this->component($owner, $this->section);
    $block = $this->component($owner, $this->text, $root, 3);
    $block->setIsEnabled(false)->setAnchor('contact')->setStyle('align', 'left', 'lg');
    $this->value($block, 'title', 'Hello');
    $list = $this->value($block, 'items', null);
    foreach (['One', 'Two'] as $row => $label)
    {
      $list->addChild($this->value($block, 'label', $label), $row);
    }

    return $this->document($this->value($block, 'document', null));
  }

  /**
   * document
   * Gives a private file to a value.
   *
   * @param ComponentValue $value
   *
   * @return string the name of the file
   */
  private function document(ComponentValue $value): string
  {
    $name = uniqid('doc__UNIQID__', true).'.pdf';
    $value->setFile($name)->setFileReelname('My document');
    new Filesystem()->dumpFile("{$this->folder()}/{$name}", '%PDF');

    return $name;
  }

  /**
   * folder
   * The folder of the documents of the blocks, read from the mapping.
   *
   * @return string
   */
  private function folder(): string
  {
    $mapping = static::getContainer()->get('austral.entity.mapping');
    self::assertInstanceOf(Mapping::class, $mapping);
    $fieldMapping = $mapping->getFieldsMappingByFieldname(ComponentValue::class, FieldFileMapping::class, 'file');
    self::assertInstanceOf(FieldFileMapping::class, $fieldMapping);
    self::assertTrue($fieldMapping->isPrivate());

    return "{$fieldMapping->path->upload}/file";
  }

  /**
   * storage
   *
   * @return string
   */
  private function storage(): string
  {
    return sys_get_temp_dir().'/austral-content-block-admin-tests/storage';
  }

  /**
   * files
   * The files of the blocks on the disk.
   *
   * @return list<string>
   */
  private function files(): array
  {
    self::assertStringStartsWith($this->storage(), $this->folder());

    return glob("{$this->folder()}/*.pdf") ?: [];
  }

  /**
   * duplicate
   *
   * @param string $path path of the entity in the admin
   *
   * @return void
   */
  private function duplicate(string $path): void
  {
    $this->login('root');
    $response = $this->request('POST', "/austral-admin/{$path}/duplicate", ['_token' => $this->csrfToken()]);
    self::assertSame(302, $response->getStatusCode());
    self::assertSame(200, $this->request('GET', (string) $response->headers->get('location'))->getStatusCode(), 'The form of the copy.');
  }

  /**
   * copyOf
   *
   * @template T of object
   *
   * @param class-string<T>      $class
   * @param string               $id
   * @param array<string, mixed> $criteria
   *
   * @return T
   */
  private function copyOf(string $class, string $id, array $criteria = []): object
  {
    $copies = array_values(array_filter($this->doctrine()->getRepository($class)->findBy($criteria), static fn (object $entity): bool => method_exists($entity, 'getId') && $id !== $entity->getId()));
    self::assertCount(1, $copies);

    return $copies[0];
  }

  /**
   * page
   *
   * @param string $id
   *
   * @return WebPage
   */
  private function page(string $id): WebPage
  {
    $page = $this->doctrine()->find(WebPage::class, $id);
    self::assertInstanceOf(WebPage::class, $page);

    return $page;
  }

  /**
   * blocksOf
   * The blocks of an owner without their ids: component, parent, place, settings, values with their row and parent.
   *
   * @param ComponentsInterface $owner
   *
   * @return list<array<string, mixed>>
   */
  private function blocksOf(ComponentsInterface $owner): array
  {
    $this->doctrine()->clear();
    $blocks = [];
    foreach (ComponentRepository::of($this->doctrine())->findForOwners([[$owner->getClassname(), $owner->getId()]], null, true) as $row)
    {
      $component = $row['component'];
      $values = [];
      foreach ($component->getComponentValues() as $value)
      {
        $values[] = implode('|', [$value->getEditorComponentType()?->getKeyname(), $value->getRow(), $value->getParent()?->getEditorComponentType()?->getKeyname(), $value->getContent(), $value->getFileReelname(), null !== $value->getFile() ? 'file' : '']);
      }
      sort($values);
      $blocks[] = [
        'component' => $component->getEditorComponent()?->getKeyname(),
        'parent' => $component->getParent()?->getEditorComponent()?->getKeyname(),
        'sameOwner' => null === $component->getParent() || $component->getParent()->getObjectId() === $owner->getId(),
        'place' => [$component->getArea(), $component->getPosition(), $component->getIsEnabled(), $component->getAnchor(), $component->getStyles()],
        'values' => $values,
      ];
    }

    return $blocks;
  }

  /**
   * fieldsOf
   * The keyname of the parent of each field, by keyname.
   *
   * @param EditorComponent $editorComponent
   *
   * @return array<string, string|null>
   */
  private function fieldsOf(EditorComponent $editorComponent): array
  {
    $fields = [];
    foreach ($editorComponent->getFields() as $field)
    {
      self::assertInstanceOf(EditorComponentType::class, $field);
      $fields[(string) $field->getKeyname()] = $field->getParent()?->getKeyname();
    }

    return $fields;
  }
}
