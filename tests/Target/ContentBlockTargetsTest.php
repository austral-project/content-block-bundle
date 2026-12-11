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

namespace Austral\ContentBlockBundle\Tests\Target;

use Austral\ContentBlockBundle\Attribute\ContentBlockTarget;
use Austral\ContentBlockBundle\Listener\EntityMappingListener;
use Austral\ContentBlockBundle\Mapping\ContentBlockTargetMapping;
use Austral\ContentBlockBundle\Object\ObjectResolver;
use Austral\ContentBlockBundle\Target\ContentBlockTargets;
use Austral\ContentBlockBundle\Target\MappingTargetProvider;
use Austral\ContentBlockBundle\Target\Target;
use Austral\ContentBlockBundle\Tests\Fixtures\ArrayLogger;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Article;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Product;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ProductTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeMapping;
use Austral\ContentBlockBundle\Tests\Fixtures\TargetList;
use Austral\ContentBlockBundle\Value\ObjectRef;
use Austral\EntityBundle\EntityAttributes\EntitiesAttributes;
use Austral\EntityBundle\EntityAttributes\EntityAttributes;
use Austral\EntityBundle\EntityManager\EntityManager;
use Austral\EntityBundle\Event\EntityMappingEvent;
use Austral\EntityBundle\Mapping\Mapping;
use Austral\ToolsBundle\Services\Debug;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * The targets of the content blocks: the entities opted in with the attribute ContentBlockTarget (closed by default),
 * for the fields "object" / "objects" and the internal links.
 */
#[CoversClass(ContentBlockTargets::class)]
#[CoversClass(MappingTargetProvider::class)]
#[CoversClass(Target::class)]
#[CoversClass(ContentBlockTarget::class)]
#[CoversClass(ContentBlockTargetMapping::class)]
#[CoversClass(EntityMappingListener::class)]
#[CoversClass(ObjectResolver::class)]
#[CoversClass(ObjectRef::class)]
final class ContentBlockTargetsTest extends TestCase
{
  /**
   * testTheAttributeAddsTheTargetToTheMapping
   * EntityMappingListener keeps the attribute in the mapping of entity-bundle; only these classes are targets.
   *
   * @return void
   */
  public function testTheAttributeAddsTheTargetToTheMapping(): void
  {
    $mapping = self::mapping([
      Page::class => new ContentBlockTarget(label: 'pages', link: true, orderBy: 'title', orderType: 'desc', enabledProperty: 'title'),
      Article::class => new ContentBlockTarget(object: false),
      Product::class => null,
    ]);
    $targets = new ContentBlockTargets(new MappingTargetProvider($mapping));

    $page = $targets->get(Page::class);
    self::assertNotNull($page);
    self::assertSame('pages', $page->label);
    self::assertSame('title', $page->orderBy);
    self::assertSame('DESC', $page->orderType);
    self::assertSame('title', $page->enabledProperty);
    self::assertSame('page', $page->slugger);
    self::assertSame($page, $targets->get('Page'), 'By its short name (keys of 3.x).');
    self::assertSame($page, $targets->get('page'), 'By its slugger.');
    self::assertSame($page, $targets->forObject('Page'));
    self::assertSame($page, $targets->forLink('Page'));
    self::assertNull($targets->forObject(Article::class), 'object: false.');
    self::assertNotNull($targets->forLink(Article::class));
    self::assertNull($targets->get(Product::class), 'Without the attribute: closed.');
    self::assertNull($targets->get('Unknown'));
    self::assertSame([Page::class, Article::class], array_map(static fn (Target $target): string => $target->class, $targets->all()));
    $entityMapping = $mapping->getEntityMapping(Page::class);
    self::assertNotNull($entityMapping);
    self::assertInstanceOf(ContentBlockTargetMapping::class, $entityMapping->getEntityClassMapping(ContentBlockTargetMapping::class));
    self::assertSame('ASC', Target::fromAttribute(Page::class, 'page', new ContentBlockTarget(orderType: 'other'))->orderType);
  }

  /**
   * testTheTargetsGiven
   * By a provider (the mapping in production); the first target of a name wins (same short name); read once by
   * request (the targets do not change while the application runs).
   *
   * @return void
   */
  public function testTheTargetsGiven(): void
  {
    $provider = new TargetList([new Target('App\Entity\Page', 'page'), new Target('App\Other\Page', 'other-page', object: false, link: false)]); // @phpstan-ignore argument.type, argument.type (classes that are not loaded)
    $targets = new ContentBlockTargets($provider);

    self::assertSame('App\Entity\Page', $targets->get('Page')?->class, 'The first target of a short name.');
    self::assertSame('App\Other\Page', $targets->get('App\Other\Page')?->class);
    self::assertSame('App\Other\Page', $targets->get('other-page')?->class);
    self::assertNull($targets->forObject('other-page'));
    self::assertNull($targets->forLink('other-page'));
    self::assertCount(2, $targets->all());
    self::assertSame(['App\Entity\Page', 'Page', 'page'], new Target('App\Entity\Page', 'page')->getNames()); // @phpstan-ignore argument.type (a class that is not loaded)
    self::assertSame(['Page', 'page'], new Target('Page', 'page')->getNames(), 'Each name once.'); // @phpstan-ignore argument.type (a class that is not loaded)
    self::assertSame('Page', new Target('Page', 'page')->getShortName()); // @phpstan-ignore argument.type (a class that is not loaded)

    self::assertSame(1, $provider->calls, 'The provider is read once.');
    self::assertNull(new ContentBlockTargets(new TargetList())->get('Page'), 'No target: closed.');

    $mapping = self::mapping([Page::class => new ContentBlockTarget(), Product::class => new ContentBlockTarget(link: false), Article::class => null]);
    $targets = new MappingTargetProvider($mapping)->getTargets();
    self::assertSame([Page::class, Product::class], array_map(static fn (Target $target): string => $target->class, $targets), 'Only the classes with the attribute.');
    self::assertSame(['page', 'product'], array_map(static fn (Target $target): string => $target->slugger, $targets));
    self::assertFalse($targets[1]->link);
    self::assertSame([], new MappingTargetProvider(self::mapping([Page::class => null]))->getTargets());
  }

  /**
   * testAnEnabledEntity
   * enabledProperty read by its getter (get, is or the property), on the entity, then on the translation of a master;
   * a property that cannot be read is disabled.
   *
   * @return void
   */
  public function testAnEnabledEntity(): void
  {
    $entity = new class {
      /**
       * getPublished
       *
       * @return bool
       */
      public function getPublished(): bool
      {
        return true;
      }

      /**
       * isVisible
       *
       * @return int
       */
      public function isVisible(): int
      {
        return 0;
      }

      /**
       * active
       *
       * @return string
       */
      public function active(): string
      {
        return '1';
      }

      /**
       * isHidden
       *
       * @return string
       */
      public function isHidden(): string
      {
        return 'yes';
      }
    };

    $class = $entity::class;
    self::assertTrue(new Target('X', 'x')->isEnabled($entity), 'Without enabledProperty.'); // @phpstan-ignore argument.type (a class that is not loaded)
    self::assertTrue(new Target('X', 'x', enabledProperty: '')->isEnabled($entity)); // @phpstan-ignore argument.type (a class that is not loaded)
    self::assertTrue(new Target($class, 'x', enabledProperty: 'published')->isEnabled($entity), 'get<Property>().');
    self::assertFalse(new Target($class, 'x', enabledProperty: 'visible')->isEnabled($entity), 'is<Property>().');
    self::assertTrue(new Target($class, 'x', enabledProperty: 'active')->isEnabled($entity), '<property>().');
    self::assertFalse(new Target($class, 'x', enabledProperty: 'hidden')->isEnabled($entity), 'Only true, 1 or "1".');
    self::assertFalse(new Target($class, 'x', enabledProperty: 'published')->isEnabled(new \stdClass()), 'Another object, the property cannot be read: disabled.');

    $target = new Target(Product::class, 'product', enabledProperty: 'isReferent');
    self::assertTrue($target->isEnabled(self::product(true)), 'Read on the translation of the master.');
    self::assertFalse($target->isEnabled(self::product(false)));
    self::assertFalse($target->isEnabled(new Product()), 'No translation: disabled.');
  }

  /**
   * @return iterable<string, array{class-string, string}>
   */
  public static function unreadableProperties(): iterable
  {
    yield 'no getter' => [Page::class, 'isPublished'];
    yield 'not on the translation' => [Product::class, 'unknown'];
    yield 'unknown class' => ['App\Entity\Unknown', 'isPublished']; // @phpstan-ignore generator.valueType (a class that is not loaded)
  }

  /**
   * testAnEnabledPropertyThatCannotBeRead
   * A configuration error, at the first use of the targets: never a target that is silently always disabled.
   *
   * @param class-string $class
   * @param string       $property
   *
   * @return void
   */
  #[DataProvider('unreadableProperties')]
  public function testAnEnabledPropertyThatCannotBeRead(string $class, string $property): void
  {
    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage("The enabledProperty \"{$property}\" of the attribute ContentBlockTarget of \"{$class}\" cannot be read");
    new Target($class, 'x', enabledProperty: $property);
  }

  /**
   * testAnEnabledPropertyOfTheTranslation
   * A property readable only on the translation class (getTranslateClassname()) is accepted.
   *
   * @return void
   */
  public function testAnEnabledPropertyOfTheTranslation(): void
  {
    self::assertFalse(method_exists(Product::class, 'getIsReferent'));
    self::assertSame('isReferent', new Target(Product::class, 'product', enabledProperty: 'isReferent')->enabledProperty);
    $mapping = self::mapping([Page::class => new ContentBlockTarget(enabledProperty: 'isPublished')]);
    $this->expectException(\LogicException::class);
    new ContentBlockTargets(new MappingTargetProvider($mapping))->get('Page');
  }

  /**
   * testTheObjectsOfTheTargets
   * Closed to the targets with object: true; a disabled entity is not given; each entity once by request.
   *
   * @return void
   */
  public function testTheObjectsOfTheTargets(): void
  {
    $logger = new ArrayLogger();
    $enabled = self::product(true);
    $disabled = self::product(false);
    $page = new Page('Contact');
    $mapping = new FakeMapping([Page::class.':1' => $page, Product::class.':1' => $enabled, Product::class.':2' => $disabled, Article::class.':1' => new Page('Article')]);
    $targets = TargetList::targets([
      new Target(Page::class, 'page'),
      new Target(Product::class, 'product', enabledProperty: 'isReferent'),
      new Target(Article::class, 'article', object: false),
      new Target('Broken', 'broken'), // @phpstan-ignore argument.type (a class that is not loaded)
    ]);
    $resolver = new ObjectResolver($mapping, $targets, $logger);

    self::assertSame($page, $resolver->resolve(new ObjectRef('Page', '1')));
    self::assertSame($page, $resolver->resolve(new ObjectRef(Page::class, '1')), 'Short name or class: the same entity.');
    self::assertSame($page, $resolver->resolve(new ObjectRef('page', '1')), 'Its slugger.');
    self::assertSame($enabled, $resolver->resolve(new ObjectRef('Product', '1')));
    self::assertNull($resolver->resolve(new ObjectRef('Product', '2')), 'Disabled.');
    self::assertNull($resolver->resolve(new ObjectRef('Article', '1')), 'Not a target of the objects.');
    self::assertNull($resolver->resolve(new ObjectRef('ProductTranslate', '1')), 'Not a target.');
    self::assertNull($resolver->resolve(new ObjectRef('Broken', '1')));
    self::assertNull($resolver->resolve(null));
    self::assertSame([Page::class.':1', Product::class.':1', Product::class.':2', 'Broken:1'], $mapping->calls, 'Never a class that is not a target; each key once.');
    self::assertStringContainsString('the object Broken:1 cannot be loaded: Database error.', implode("\n", $logger->messages('warning')));

    self::assertSame([$page, $enabled], $resolver->resolveAll([new ObjectRef('Page', '1'), new ObjectRef(Page::class, '1'), 'Page:1', new ObjectRef('Product', '2'), new ObjectRef('Product', '1')]), 'In their order, each one once.');

    $article = $targets->get('Article');
    self::assertNotNull($article);
    self::assertInstanceOf(Page::class, $resolver->find($article, '1'), 'find(): a target found for a link too.');
  }

  /**
   * testTheSameClass
   * The class of a key and the class of a field: equal, or one is the short name of the other.
   *
   * @return void
   */
  public function testTheSameClass(): void
  {
    self::assertTrue(ObjectRef::sameClass('App\Entity\Page', 'App\Entity\Page'));
    self::assertTrue(ObjectRef::sameClass('App\Entity\Page', 'Page'));
    self::assertTrue(ObjectRef::sameClass('Page', 'App\Entity\Page'));
    self::assertTrue(ObjectRef::sameClass('Page', 'Page'));
    self::assertFalse(ObjectRef::sameClass('App\Entity\Page', 'App\Other\Page'), 'Two classes of the same short name.');
    self::assertFalse(ObjectRef::sameClass('Page', 'News'));
    self::assertEquals(new ObjectRef('Page', '1'), ObjectRef::fromKey('Page:1', 'App\Entity\Page'));
    self::assertNull(ObjectRef::fromKey('News:1', 'App\Entity\Page'));
    self::assertEquals(new ObjectRef('App\Entity\Page', '1'), ObjectRef::fromKey('1', 'App\Entity\Page'));
  }

  /**
   * mapping
   * A mapping of entity-bundle initialised with EntityMappingListener, from the attributes of the classes.
   *
   * @param array<class-string, ContentBlockTarget|null> $classes
   *
   * @return Mapping<object>
   */
  private static function mapping(array $classes): Mapping
  {
    $all = [];
    foreach ($classes as $class => $attribute)
    {
      $metadata = new ClassMetadata($class);
      $metadata->initializeReflection(new RuntimeReflectionService());
      $entityAttributes = new EntityAttributes($metadata);
      if (null !== $attribute)
      {
        $entityAttributes->addClassAttribute($attribute);
      }
      $all[$class] = $entityAttributes;
    }
    $entitiesAttributes = new \ReflectionClass(EntitiesAttributes::class)->newInstanceWithoutConstructor();
    new \ReflectionProperty(EntitiesAttributes::class, 'entitiesAttributes')->setValue($entitiesAttributes, $all);
    $dispatcher = new EventDispatcher();
    $listener = new EntityMappingListener();
    $dispatcher->addListener(EntityMappingEvent::EVENT_AUSTRAL_ENTITY_INITIALISE_MAPPING, $listener->mapping(...));
    $entityManager = new \ReflectionClass(EntityManager::class)->newInstanceWithoutConstructor();

    return new Mapping($entityManager, new Debug(), $dispatcher, static fn (): EntitiesAttributes => $entitiesAttributes);
  }

  /**
   * product
   * A product with one translation, referent or not.
   *
   * @param bool $referent
   *
   * @return Product
   */
  private static function product(bool $referent): Product
  {
    $product = new Product();
    $translate = new ProductTranslate();
    $translate->setMaster($product);
    $translate->setLanguage('fr');
    $translate->setIsReferent($referent);
    $product->addTranslates($translate);
    $product->setCurrentLanguage('fr');

    return $product;
  }
}
