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

namespace Austral\ContentBlockBundle\Tests\Bridge\Seo;

use Austral\ContentBlockBundle\Area\AreaRegistry;
use Austral\ContentBlockBundle\Bridge\Seo\ContentBlockFaqPageType;
use Austral\ContentBlockBundle\Bridge\Seo\ContentBlockItemListResolver;
use Austral\ContentBlockBundle\Bridge\Seo\ContentBlockJsonLdReader;
use Austral\ContentBlockBundle\Cache\TreeSerializer;
use Austral\ContentBlockBundle\DataProvider\DataProviderRegistry;
use Austral\ContentBlockBundle\Field\JsonLdRole;
use Austral\ContentBlockBundle\Field\Type\ObjectsType;
use Austral\ContentBlockBundle\Field\Type\ObjectType;
use Austral\ContentBlockBundle\Owner\OwnerResolver;
use Austral\ContentBlockBundle\Render\RenderContextFactory;
use Austral\ContentBlockBundle\Target\Target;
use Austral\ContentBlockBundle\Tests\Fixtures\EngineKit;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeDataProvider;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeItemListDataProvider;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeMapping;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\ContentBlockBundle\Tree\TreeBuilder;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeGroup;
use Austral\SeoBundle\JsonLd\Catalog\PropertyType;
use Austral\SeoBundle\JsonLd\JsonLdContext;
use Austral\SeoBundle\JsonLd\Mapping\BuildContext;
use Austral\SeoBundle\JsonLd\Mapping\ItemListResolverInterface;
use Austral\SeoBundle\JsonLd\Mapping\ListSource;
use Austral\SeoBundle\JsonLd\Mapping\MappingRow;
use Austral\SeoBundle\JsonLd\Variable\VariableScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Yaml\Yaml;

/**
 * The JSON-LD of the blocks of a page (bridge of seo-bundle), by the roles JSON-LD of the fields of the components:
 * the roles copied in the tree of the blocks, the questions and answers of a FAQ (blocks, rows of a list, a library
 * placed in the page, every area; HTML removed, duplicates removed, 100 at most), the objects listed by the page
 * (ItemListResolverInterface): the objects chosen in the fields, then the objects of the data providers of list
 * (ItemListDataProviderInterface, never rendered), up to the limit left; read through the cache of the trees (no
 * query the second time, format v3), without rendering any block.
 */
#[CoversClass(ContentBlockJsonLdReader::class)]
#[CoversClass(ContentBlockFaqPageType::class)]
#[CoversClass(ContentBlockItemListResolver::class)]
#[CoversClass(DataProviderRegistry::class)]
#[CoversClass(JsonLdRole::class)]
#[CoversClass(TreeBuilder::class)]
#[CoversClass(Block::class)]
final class ContentBlockJsonLdTest extends TestCase
{
  /**
   * @var EngineKit
   */
  private EngineKit $engine;

  /**
   * @var EditorComponent the container of the first level of the areas
   */
  private EditorComponent $section;

  /**
   * @var Page the page with the blocks
   */
  private Page $page;

  /**
   * @var Page first object of the targets, listed by the page
   */
  private Page $first;

  /**
   * @var Page second object of the targets, listed by the page
   */
  private Page $second;

  /**
   * @var FakeItemListDataProvider the data provider of list of the reader ("latest-items")
   */
  private FakeItemListDataProvider $items;

  /**
   * The roles of the fields are copied in the tree by path of their keynames ("questions.question" for a field of the
   * list "questions"), without query, never written in the JSON of the block; a block without role has none; the role
   * is a nullable column of the fields.
   */
  public function testTheRolesInTheTree(): void
  {
    $this->engine();
    $tree = $this->engine->loader->loadArea($this->page());
    $blocks = $tree->blocks[0]->blocks;

    self::assertSame([], $tree->blocks[0]->jsonLdRoles, 'The section has no role.');
    self::assertSame(['questions.answer' => 'faq_answer', 'questions.question' => 'faq_question'], $blocks[0]->jsonLdRoles);
    self::assertSame(['a' => 'faq_answer', 'q' => 'faq_question'], $blocks[1]->jsonLdRoles);
    self::assertSame(['box.a' => 'faq_answer', 'box.q' => 'faq_question'], $blocks[2]->jsonLdRoles, 'A group.');
    self::assertSame(['pages' => 'item_list', 'single' => 'item_list'], $blocks[3]->jsonLdRoles);
    $json = json_decode((string) json_encode($blocks[0]), true);
    self::assertIsArray($json);
    self::assertArrayNotHasKey('jsonLdRoles', $json);
    self::assertSame($blocks[0]->jsonLdRoles, $blocks[0]->with(blocks: [])->jsonLdRoles, 'Kept by with().');

    // The column of the role (migration of the application: one column added)
    $metadata = $this->engine->kit->doctrine->getClassMetadata(EditorComponentType::class);
    self::assertSame('json_ld_role', $metadata->getColumnName('jsonLdRole'));
    self::assertSame(32, $metadata->getFieldMapping('jsonLdRole')->length);
    self::assertTrue($metadata->isNullable('jsonLdRole'));
  }

  /**
   * The questions of the FAQ, in the order of the page: a list (a question by row), a block (its first level), a
   * group, a library placed in the page, a block of another area; never a block without template for the channel nor
   * a row without question; at most the limit. The FAQPage: HTML and internal links removed, white spaces reduced,
   * a question once; nothing without question. The page is read in two queries, once by request; no block is
   * rendered, no data provider called.
   */
  public function testTheQuestionsOfTheFaq(): void
  {
    $this->engine();
    $reader = $this->reader();
    $page = $this->page();
    $this->engine->kit->queries->reset();

    $questions = $reader->questions($page, 'fr', 100);

    self::assertSame(['<b>What?</b>', 'How?', 'What?', 'Single?', 'Grouped?', 'Library?', 'Footer?'], array_column($questions, 'question'));
    self::assertSame('<p>An <a href="">answer</a> &amp; more</p>', $questions[0]['answer'], 'The placeholders of the internal links removed.');
    // Without cache, every area in one load: the blocks and their values (2 queries), the children of the group field
    // (1, as the render loads them), the placed library (3: its translations, their blocks, their values)
    self::assertCount(6, $this->engine->kit->queries->selects(), 'Every area in one load (without cache).');
    self::assertSame([], $this->engine->dataProvider->contexts, 'No data provider called.');
    $this->engine->kit->queries->reset();
    self::assertCount(2, $reader->questions($page, 'fr', 2), 'At most the limit.');
    self::assertSame([], $this->engine->kit->queries->selects(), 'Read once by request.');
    $reader->reset();
    $reader->questions($page, 'fr', 100);
    self::assertNotSame([], $this->engine->kit->queries->selects(), 'Read again after kernel.reset.');

    $type = new ContentBlockFaqPageType($reader);
    self::assertSame([
      ['@type' => 'Question', 'name' => 'What?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'An answer & more']],
      ['@type' => 'Question', 'name' => 'How?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Like this']],
      ['@type' => 'Question', 'name' => 'Single?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Yes.']],
      ['@type' => 'Question', 'name' => 'Grouped?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'In a group.']],
      ['@type' => 'Question', 'name' => 'Library?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'From the library.']],
      ['@type' => 'Question', 'name' => 'Footer?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'In the footer.']],
    ], $this->mainEntity($type, $page), 'The second "What?" is a duplicate.');
    self::assertNull($this->mainEntity($type, new Page('Without blocks')), 'No question: no FAQPage.');
    self::assertNull($this->mainEntity($type, null), 'No object.');
  }

  /**
   * The type of the catalog: FAQPage, its key (disabled in the configuration of seo-bundle by it), the group of the
   * types read by Bing and the AI engines, its automatic required list; 100 questions at most.
   */
  public function testTheTypeFaqPage(): void
  {
    $this->engine();
    $type = new ContentBlockFaqPageType($this->reader());

    self::assertSame('content_block_faq_page', $type->getKey());
    self::assertSame('FAQPage', $type->getSchemaType());
    self::assertSame(JsonLdTypeGroup::Ai, $type->getGroup());
    self::assertSame('json_ld.types.content_block_faq_page', $type->getLabel());
    $property = $type->getProperty('mainEntity');
    self::assertNotNull($property);
    self::assertTrue($property->automatic);
    self::assertTrue($property->required);
    self::assertSame(PropertyType::List, $property->type);
    self::assertCount(1, $type->getProperties());

    // 105 different questions in a list: 100 at most
    $kit = $this->engine->kit;
    $many = $kit->editorComponent('many');
    $list = $kit->field($many, 'rows', 'list');
    $question = $kit->field($many, 'question', 'textarea')->setJsonLdRole(JsonLdRole::FaqQuestion->value);
    $answer = $kit->field($many, 'answer', 'text')->setJsonLdRole(JsonLdRole::FaqAnswer->value);
    $list->addChild($question);
    $list->addChild($answer);
    $owner = new Page('Many questions');
    $kit->doctrine->persist($owner);
    $block = $this->place($owner, $many);
    $listValue = $kit->value($block, $list);
    for ($row = 0; $row < 105; ++$row)
    {
      $this->row($listValue, $row, [[$question, "Question {$row}?"], [$answer, "Answer {$row}."]]);
    }
    $kit->save();
    $owner = $kit->doctrine->find(Page::class, $owner->getId());
    self::assertInstanceOf(Page::class, $owner);

    self::assertCount(ListSource::MAX_LIMIT, $this->mainEntity($type, $owner) ?? []);
  }

  /**
   * The objects listed by the page (ItemListResolverInterface): the objects chosen in the fields "object" and
   * "objects" with the role "list of objects", in the order of the page, each one once, the unknown ones left out, at
   * most the limit; null without object or without such a block (the next resolver, or the source of the admin, is
   * used).
   */
  public function testTheObjectsListedByThePage(): void
  {
    $this->engine();
    $reader = $this->reader();
    $resolver = new ContentBlockItemListResolver($reader);
    $page = $this->page();
    self::assertInstanceOf(ItemListResolverInterface::class, $resolver);

    self::assertSame([$this->second, $this->first], $reader->objects($page, 'fr', 10));
    self::assertSame([$this->second, $this->first], $resolver->resolve($this->context($page), 10));
    self::assertSame([$this->second], $resolver->resolve($this->context($page), 1), 'At most the limit.');
    self::assertNull($resolver->resolve($this->context($page), 0));
    self::assertNull($resolver->resolve($this->context(null), 10), 'No object.');
    self::assertNull($resolver->resolve($this->context(new Page('Without blocks')), 10), 'No block of list.');
    self::assertSame([], $this->engine->dataProvider->contexts, 'No data provider called.');
  }

  /**
   * A block with the role "list of objects" whose fields are empty gives null (not an empty list): the next
   * resolver, or the source of the admin, is used.
   */
  public function testABlockOfListWithoutObjectGivesNull(): void
  {
    $this->engine();
    $kit = $this->engine->kit;
    $objects = $kit->editorComponent('empty-objects');
    $field = $kit->field($objects, 'pages', 'objects')->setJsonLdRole(JsonLdRole::ItemList->value);
    $owner = new Page('Empty list');
    $kit->doctrine->persist($owner);
    $kit->value($this->place($owner, $objects), $field);
    $kit->save();
    $owner = $kit->doctrine->find(Page::class, $owner->getId());
    self::assertInstanceOf(Page::class, $owner);

    self::assertNull(new ContentBlockItemListResolver($this->reader())->resolve($this->context($owner), 10));
    self::assertNull($this->reader()->objects($owner, 'fr', 10));
  }

  /**
   * A dynamic block whose data provider implements ItemListDataProviderInterface gives its objects, read without
   * rendering (its provide() never called), after the objects chosen by hand in the blocks of the page, each object
   * once; the provider receives the block, a context of the page (channel of the owner, the owner, the language of
   * the page) and the limit left; it is called once by request. A data provider of data only is never called.
   */
  public function testTheObjectsOfADataProviderOfList(): void
  {
    $owner = $this->latest();
    $this->items->items = [$this->second, $this->first, $this->second];
    $reader = $this->reader();
    $resolver = new ContentBlockItemListResolver($reader);

    self::assertSame([$this->first, $this->second], $resolver->resolve($this->context($owner), 10), 'The object chosen by hand first, then the provider, each object once.');
    self::assertCount(1, $this->items->calls);
    $call = $this->items->calls[0];
    self::assertSame('latest', $call['block']->keyname);
    self::assertSame(FakeItemListDataProvider::getName(), $call['block']->dataProvider);
    self::assertSame('fr', $call['context']->locale, 'The language of the page.');
    self::assertSame('web', $call['context']->channel);
    self::assertSame($owner, $call['context']->owner);
    self::assertSame([], $call['context']->extra);
    self::assertSame(9, $call['limit'], 'The limit left after the object chosen by hand.');
    self::assertSame(0, $this->items->provided, 'Never rendered.');
    self::assertSame([], $this->engine->dataProvider->contexts, 'A data provider of data only is never called.');

    $resolver->resolve($this->context($owner), 10);
    self::assertCount(1, $this->items->calls, 'Once by request.');
    $reader->reset();
    $resolver->resolve($this->context($owner), 10);
    self::assertCount(2, $this->items->calls, 'Again after kernel.reset.');
  }

  /**
   * The limit is shared by the whole page: the provider receives what the list can still take; it is not called when
   * the list is full; an object it gives again (already read) counts once, so the list can be shorter than the
   * limit, never longer; its surplus is left out.
   */
  public function testTheLimitLeftToTheDataProvider(): void
  {
    $owner = $this->latest();
    $third = new Page('Third');
    $this->engine->kit->doctrine->persist($third);
    $this->engine->kit->save();

    $this->items->items = [$this->second, $third];
    self::assertSame([$this->first], $this->reader()->objects($owner, 'fr', 1), 'Full with the object chosen by hand.');
    self::assertCount(0, $this->items->calls, 'Not called when the list is full.');

    self::assertSame([$this->first, $this->second], $this->reader()->objects($owner, 'fr', 2));
    self::assertSame(1, $this->items->calls[0]['limit']);

    $this->items->items = [$this->first, $this->second, $third];
    self::assertSame([$this->first, $this->second], $this->reader()->objects($owner, 'fr', 3), 'The duplicate counted in the limit of the provider: shorter than the limit.');
    self::assertSame(2, $this->items->calls[1]['limit']);

    // A provider that ignores its limit: the surplus left out
    $this->items->items = [$this->second, $third, new Page('Fourth')];
    self::assertSame([$this->first, $this->second, $third], $this->reader()->objects($owner, 'fr', 3));
  }

  /**
   * A data provider is read ITEMS_READ_MAX values at most, the objects given again included (the same bound as
   * seo-bundle): an endless generator of the same object does not hold the page; an object given within the bound is
   * kept, beyond the bound it is not.
   */
  public function testTheValuesOfADataProviderAreReadUpToABound(): void
  {
    self::assertSame(1000, ContentBlockJsonLdReader::ITEMS_READ_MAX, 'The bound of seo-bundle (ItemListLoader::ITEMS_READ_MAX).');
    $owner = $this->latest();
    $third = new Page('Third');
    $this->engine->kit->doctrine->persist($third);
    $this->engine->kit->save();

    $read = 0;
    $second = $this->second;
    $this->items->items = (static function () use (&$read, $second): \Generator {
      while (true)
      {
        ++$read;
        yield $second;
      }
    })();
    self::assertSame([$this->first, $this->second], $this->reader()->objects($owner, 'fr', 10), 'An endless generator: stopped.');
    self::assertSame(ContentBlockJsonLdReader::ITEMS_READ_MAX + 1, $read, 'ITEMS_READ_MAX values read; foreach advances the generator once more before the bound stops it.');

    $this->items->items = [...array_fill(0, ContentBlockJsonLdReader::ITEMS_READ_MAX - 1, $this->second), $third];
    self::assertSame([$this->first, $this->second, $third], $this->reader()->objects($owner, 'fr', 10), 'The last value within the bound: kept.');
    $this->items->items = [...array_fill(0, ContentBlockJsonLdReader::ITEMS_READ_MAX, $this->second), $third];
    self::assertSame([$this->first, $this->second], $this->reader()->objects($owner, 'fr', 10), 'Beyond the bound: not read.');
    self::assertSame(9, $this->items->calls[0]['limit'], 'The bound does not change the limit given to the provider.');
  }

  /**
   * A data provider that fails or breaks its contract (a value that is not an object) is logged and ignored, nothing
   * is thrown to the <head>; a provider that gives nothing and no object chosen by hand: null. Without the provider
   * in the registry, the block of list is ignored.
   */
  public function testADataProviderThatFailsIsLogged(): void
  {
    $this->engine();
    $kit = $this->engine->kit;
    $dynamic = $kit->editorComponent('dynamic');
    $dynamic->setDataProvider(FakeItemListDataProvider::getName());
    $owner = new Page('Dynamic');
    $kit->doctrine->persist($owner);
    $this->place($owner, $dynamic);
    $kit->save();
    $owner = $kit->doctrine->find(Page::class, $owner->getId());
    self::assertInstanceOf(Page::class, $owner);

    $this->items->items = [];
    self::assertNull($this->reader()->objects($owner, 'fr', 10), 'Nothing given.');
    $this->items->items = [$this->second];
    self::assertSame([$this->second], $this->reader()->objects($owner, 'fr', 10), 'A dynamic block without field "objects".');

    $this->items->fails = true;
    $this->engine->logger->records = [];
    self::assertNull($this->reader()->objects($owner, 'fr', 10));
    self::assertCount(1, $this->engine->logger->records);
    self::assertStringContainsString('cannot give its objects to the JSON-LD', (string) json_encode($this->engine->logger->records));

    $this->items->fails = false;
    $this->items->items = ['not an object', $this->second];
    $this->engine->logger->records = [];
    self::assertNull($this->reader()->objects($owner, 'fr', 10), 'A value that is not an object: the provider ignored.');
    self::assertCount(1, $this->engine->logger->records);

    $empty = new ContentBlockJsonLdReader($this->engine->loader, new OwnerResolver(), new AreaRegistry(['Page' => ['footer']]), $this->engine->objectResolver, new DataProviderRegistry(new ServiceLocator([])), new RenderContextFactory($this->engine->requestStack, EngineKit::CHANNELS, 'en'), $this->engine->cache, $this->engine->logger);
    self::assertNull($empty->objects($owner, 'fr', 10), 'The provider unknown: ignored.');
  }

  /**
   * With the cache of the trees: the blocks are read through the entries of the render (format v3 of the
   * serializer), no query the second time (a new request); the same questions and objects.
   */
  public function testTheCacheOfTheTrees(): void
  {
    $this->engine(cache: true);
    self::assertNotNull($this->engine->cache);
    self::assertTrue($this->engine->cache->isEnabled());
    $reader = $this->reader();
    $page = $this->page();

    $questions = $reader->questions($page, 'fr', 100);
    $objects = $reader->objects($page, 'fr', 10);
    self::assertCount(7, $questions);
    $reader->reset();
    $this->engine->kit->queries->reset();

    self::assertSame($questions, $reader->questions($page, 'fr', 100));
    self::assertCount(2, $reader->objects($page, 'fr', 10) ?? []);
    self::assertSame(array_map(static fn (Page $object): string => $object->getId(), $objects ?? []), array_map(static fn (object $object): string => $object instanceof Page ? $object->getId() : '', $reader->objects($page, 'fr', 10) ?? []));
    self::assertSame([], array_values(array_filter($this->engine->kit->queries->selects(), static fn (string $sql): bool => str_contains($sql, 'content_block'))), 'From the cache of the trees: no query of the blocks.');

    self::assertSame('austral_content_block.tree.v3', TreeSerializer::VERSION, 'The signed URLs of the images in the trees: the entries of v1 and v2 are built again.');
    $serializer = new TreeSerializer([], EngineKit::SECRET);
    $tree = $this->engine->loader->loadArea($page);
    [$valid, $read] = $serializer->unserialize((string) $serializer->serialize($tree));
    self::assertTrue($valid);
    self::assertSame($tree->blocks[0]->blocks[0]->jsonLdRoles, $read->blocks[0]->blocks[0]->jsonLdRoles ?? null, 'The roles kept in the cache.');
    foreach (['v1', 'v2'] as $version)
    {
      self::assertSame([false, null], $serializer->unserialize(str_replace(TreeSerializer::VERSION, "austral_content_block.tree.{$version}", (string) $serializer->serialize($tree))), "An entry of {$version}: not read.");
    }
  }

  /**
   * The roles of the fields: the types of field each one accepts, the choices offered to a type of field, a role
   * kept only for a type that accepts it.
   */
  public function testTheRolesOfTheFields(): void
  {
    self::assertSame(['title', 'text', 'textarea'], JsonLdRole::FaqQuestion->fieldTypes());
    self::assertSame(['text', 'textarea', 'wysiwyg'], JsonLdRole::FaqAnswer->fieldTypes());
    self::assertSame(['object', 'objects'], JsonLdRole::ItemList->fieldTypes());
    self::assertSame(['content_block.editor_component.json_ld_roles.faq_question' => 'faq_question', 'content_block.editor_component.json_ld_roles.faq_answer' => 'faq_answer'], JsonLdRole::choices('text'));
    self::assertSame(['content_block.editor_component.json_ld_roles.faq_question' => 'faq_question'], JsonLdRole::choices('title'));
    self::assertSame(['content_block.editor_component.json_ld_roles.faq_answer' => 'faq_answer'], JsonLdRole::choices('wysiwyg'));
    self::assertSame(['content_block.editor_component.json_ld_roles.item_list' => 'item_list'], JsonLdRole::choices(ObjectType::getName()));
    self::assertSame([], JsonLdRole::choices('image'));
    self::assertSame([], JsonLdRole::choices('list'));
    self::assertSame(JsonLdRole::FaqAnswer, JsonLdRole::forField('faq_answer', 'wysiwyg'));
    self::assertNull(JsonLdRole::forField('faq_answer', 'title'));
    self::assertNull(JsonLdRole::forField('item_list', 'text'));
    self::assertNull(JsonLdRole::forField('unknown', 'text'));
    self::assertNull(JsonLdRole::forField(['faq_question'], 'text'));
    self::assertNull(JsonLdRole::forField('faq_question', null));
    foreach (JsonLdRole::cases() as $role)
    {
      foreach (['en', 'fr'] as $language)
      {
        self::assertNotNull($this->translation($language, $role->label()), "{$language}: {$role->label()}");
      }
    }
    foreach (['en', 'fr'] as $language)
    {
      self::assertNotNull($this->translation($language, 'json_ld.types.content_block_faq_page'), $language);
      self::assertNotNull($this->translation($language, 'content_block.editor_component.errors.json_ld_faq'), $language);
    }
  }

  /**
   * The page, its blocks and the objects of the targets:
   * - area "master": a section with a FAQ (a list of rows question/answer: HTML, an internal link, a duplicate, a row
   *   without question), a block with a question and an answer at its first level, a block with a group, a block of
   *   objects (field "objects" with duplicates and an unknown object, field "object"), a block without template for
   *   the channel (never read), a library placed in the section;
   * - area "footer": a block with a question and an answer.
   */
  private function engine(bool $cache = false): void
  {
    $this->items = new FakeItemListDataProvider();
    $this->first = new Page('First');
    $this->second = new Page('Second');
    $this->engine = new EngineKit(
      targets: [new Target(Page::class, 'page')],
      mapping: new FakeMapping([Page::class.':'.$this->first->getId() => $this->first, Page::class.':'.$this->second->getId() => $this->second]),
      cachePool: $cache ? new TagAwareAdapter(new ArrayAdapter()) : null,
      cacheEnabled: $cache,
    );
    $kit = $this->engine->kit;
    $this->page = new Page('Home');
    $kit->doctrine->persist($this->page);
    $section = $this->section = $kit->editorComponent('section', true);

    $faq = $kit->editorComponent('faq');
    $list = $kit->field($faq, 'questions', 'list');
    $question = $kit->field($faq, 'question', 'title')->setJsonLdRole(JsonLdRole::FaqQuestion->value);
    $answer = $kit->field($faq, 'answer', 'wysiwyg')->setJsonLdRole(JsonLdRole::FaqAnswer->value);
    $list->addChild($question);
    $list->addChild($answer);

    $single = $kit->editorComponent('single');
    $singleQuestion = $kit->field($single, 'q', 'text')->setJsonLdRole(JsonLdRole::FaqQuestion->value);
    $singleAnswer = $kit->field($single, 'a', 'textarea')->setJsonLdRole(JsonLdRole::FaqAnswer->value)->setPosition(1);

    $grouped = $kit->editorComponent('grouped');
    $box = $kit->field($grouped, 'box', 'group');
    $boxQuestion = $kit->field($grouped, 'q', 'text')->setJsonLdRole(JsonLdRole::FaqQuestion->value);
    $boxAnswer = $kit->field($grouped, 'a', 'text')->setJsonLdRole(JsonLdRole::FaqAnswer->value)->setPosition(1);
    $box->addChild($boxQuestion);
    $box->addChild($boxAnswer);

    $objects = $kit->editorComponent('objects');
    $pages = $kit->field($objects, 'pages', 'objects')->setJsonLdRole(JsonLdRole::ItemList->value);
    $one = $kit->field($objects, 'single', 'object')->setJsonLdRole(JsonLdRole::ItemList->value)->setPosition(1);

    $hidden = $kit->editorComponent('hidden');
    $hidden->setTemplate('web', null);
    $hiddenQuestion = $kit->field($hidden, 'q', 'text')->setJsonLdRole(JsonLdRole::FaqQuestion->value);
    $hiddenAnswer = $kit->field($hidden, 'a', 'text')->setJsonLdRole(JsonLdRole::FaqAnswer->value)->setPosition(1);

    $container = $this->block($section, null, 0);
    $faqBlock = $this->block($faq, $container, 0);
    $listValue = $kit->value($faqBlock, $list);
    $rows = [
      ['<b>What?</b>', '<p>An <a href="#INTERNAL_LINK_Page:12#">answer</a> &amp; more</p>'],
      ['How?', '<p>Like   this</p>'],
      ['What?', 'Duplicate'],
      ['', 'No question'],
    ];
    foreach ($rows as $row => [$questionText, $answerText])
    {
      $this->row($listValue, $row, [[$question, $questionText], [$answer, $answerText]]);
    }
    $singleBlock = $this->block($single, $container, 1);
    $kit->value($singleBlock, $singleQuestion, 'Single?');
    $kit->value($singleBlock, $singleAnswer, 'Yes.');
    $groupedBlock = $this->block($grouped, $container, 2);
    $this->row($kit->value($groupedBlock, $box), 0, [[$boxQuestion, 'Grouped?'], [$boxAnswer, 'In a group.']]);
    $objectsBlock = $this->block($objects, $container, 3);
    $kit->value($objectsBlock, $pages)->setDataValue(ObjectsType::DATA_OBJECTS, ['Page:'.$this->second->getId(), 'Page:'.$this->second->getId(), 'Page:unknown']);
    $kit->value($objectsBlock, $one)->setDataValue(ObjectType::DATA_OBJECT, 'Page:'.$this->first->getId());
    $hiddenBlock = $this->block($hidden, $container, 4);
    $kit->value($hiddenBlock, $hiddenQuestion, 'Hidden?');
    $kit->value($hiddenBlock, $hiddenAnswer, 'Hidden.');

    // A library placed in the section, with a FAQ block
    $library = new Library();
    $library->setKeyname('faq-library')->setAccessibleInContent(true);
    $kit->doctrine->persist($library);
    $translate = new LibraryTranslate();
    $translate->setMaster($library);
    $translate->setLanguage('fr');
    $translate->setIsReferent(true);
    $translate->setName('FAQ library')->setIsEnabled(true);
    $library->addTranslates($translate);
    $kit->doctrine->persist($translate);
    $libraryContainer = $this->block($section, null, 0, $translate);
    $libraryBlock = $this->block($single, $libraryContainer, 0, $translate);
    $kit->value($libraryBlock, $singleQuestion, 'Library?');
    $kit->value($libraryBlock, $singleAnswer, 'From the library.');
    $this->block(null, $container, 5)->setLibrary($library);

    // Another area of the page
    $footer = $this->place($this->page, $single, 'footer');
    $kit->value($footer, $singleQuestion, 'Footer?');
    $kit->value($footer, $singleAnswer, 'In the footer.');
    $kit->save();
  }

  /**
   * A block of an owner (the page by default) in the area "master", in a container.
   */
  private function block(?EditorComponent $editorComponent, ?Component $parent, int $position, ?object $owner = null): Component
  {
    $owner ??= $this->page;
    $component = new Component();
    $component->setEditorComponent($editorComponent)->setPosition($position);
    $owner->addComponent('master', $component);
    $parent?->addChild($component);
    $this->engine->kit->doctrine->persist($component);

    return $component;
  }

  /**
   * A block placed in a section (the first level of an area is a container) of an area of an owner.
   */
  private function place(Page $owner, EditorComponent $editorComponent, string $area = 'master'): Component
  {
    $kit = $this->engine->kit;
    $section = $kit->doctrine->contains($this->section) ? $this->section : $kit->doctrine->find(EditorComponent::class, $this->section->getId());
    self::assertInstanceOf(EditorComponent::class, $section);
    $container = $kit->component($owner, $section, $area);
    $block = $kit->component($owner, $editorComponent, $area);
    $container->addChild($block);

    return $block;
  }

  /**
   * The values of a row of a list (or of a group).
   *
   * @param list<array{EditorComponentType, string}> $values
   */
  private function row(ComponentValue $parent, int $row, array $values): void
  {
    foreach ($values as [$field, $content])
    {
      $value = new ComponentValue()->setEditorComponentType($field)->setContent($content);
      $parent->addChild($value, $row);
      $this->engine->kit->doctrine->persist($value);
    }
  }

  /**
   * The reader of the blocks, with the area "footer" of the pages.
   */
  private function reader(): ContentBlockJsonLdReader
  {
    $items = $this->items;
    $data = $this->engine->dataProvider;
    $dataProviders = new DataProviderRegistry(new ServiceLocator([
      FakeItemListDataProvider::getName() => static fn (): FakeItemListDataProvider => $items,
      FakeDataProvider::getName() => static fn (): FakeDataProvider => $data,
    ]), $this->engine->logger);

    return new ContentBlockJsonLdReader($this->engine->loader, new OwnerResolver(), new AreaRegistry(['Page' => ['footer']]), $this->engine->objectResolver, $dataProviders, new RenderContextFactory($this->engine->requestStack, EngineKit::CHANNELS, 'en'), $this->engine->cache, $this->engine->logger);
  }

  /**
   * A page with a block "latest" whose data provider gives a list ("latest-items") and the first object chosen by
   * hand in its field "objects", and a block of a data provider of data only ("latest-news").
   */
  private function latest(): Page
  {
    $this->engine();
    $kit = $this->engine->kit;
    $latest = $kit->editorComponent('latest');
    $latest->setDataProvider(FakeItemListDataProvider::getName());
    $field = $kit->field($latest, 'pinned', 'objects')->setJsonLdRole(JsonLdRole::ItemList->value);
    $plain = $kit->editorComponent('plain');
    $plain->setDataProvider(FakeDataProvider::getName());
    $owner = new Page('Latest news');
    $kit->doctrine->persist($owner);
    $kit->value($this->place($owner, $latest), $field)->setDataValue(ObjectsType::DATA_OBJECTS, ['Page:'.$this->first->getId()]);
    $this->place($owner, $plain);
    $kit->save();
    $owner = $kit->doctrine->find(Page::class, $owner->getId());
    self::assertInstanceOf(Page::class, $owner);

    return $owner;
  }

  /**
   * The page read again from the database.
   */
  private function page(): Page
  {
    $page = $this->engine->kit->doctrine->find(Page::class, $this->page->getId());
    self::assertInstanceOf(Page::class, $page);

    return $page;
  }

  /**
   * The JSON-LD context of a page in French with its object.
   */
  private function context(?object $object): JsonLdContext
  {
    return new JsonLdContext(new UrlContext(null, 'fr'), url: 'https://www.site.test/faq', objectLoader: static fn (): ?object => $object);
  }

  /**
   * The automatic value "mainEntity" of the FAQPage of the page of an object.
   *
   * @return list<array<string, mixed>>|null
   */
  private function mainEntity(ContentBlockFaqPageType $type, ?object $object): ?array
  {
    $property = $type->getProperty('mainEntity');
    self::assertNotNull($property);
    $context = $this->context($object);
    $value = $type->automaticValue($property, new BuildContext(new VariableScope($context, $object, null !== $object ? $object::class : null), new MappingRow('content_block_faq_page'), static fn (): array => []));
    self::assertTrue(null === $value || \is_array($value));

    return $value;
  }

  /**
   * A translation of the bundle (domain austral) by its key, null when it does not exist.
   */
  private function translation(string $language, string $key): ?string
  {
    $value = Yaml::parseFile(\dirname(__DIR__, 3)."/translations/austral.{$language}.yaml");
    foreach (explode('.', $key) as $segment)
    {
      $value = \is_array($value) ? $value[$segment] ?? null : null;
    }

    return \is_string($value) && '' !== trim($value) ? $value : null;
  }
}
