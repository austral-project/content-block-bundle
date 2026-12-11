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

use Austral\CacheBundle\Cache\RenderCache;
use Austral\ContentBlockBundle\Bridge\GraphicItems\GraphicItem;
use Austral\ContentBlockBundle\Cache\ContentBlockCache;
use Austral\ContentBlockBundle\Cache\ContentBlockCacheTags;
use Austral\ContentBlockBundle\Cache\NoContentBlockCache;
use Austral\ContentBlockBundle\Cache\TreeSerializer;
use Austral\ContentBlockBundle\DependencyInjection\Compiler\ValueClassesPass;
use Austral\ContentBlockBundle\Render\RenderContext;
use Austral\ContentBlockBundle\Target\Target;
use Austral\ContentBlockBundle\Tests\Fixtures\CachedValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use Austral\ContentBlockBundle\Tests\Fixtures\TargetList;
use Austral\ContentBlockBundle\Tests\Fixtures\Value\DestructValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Value\UnserializeValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Value\WakeupValue;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\ContentBlockBundle\Tree\ContentBlockTree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\HttpFoundation\Request;

/**
 * The entries of the cache cannot collide (keys hashed, signed with kernel.secret) and hold only the value classes of
 * the bundle and of the application.
 */
#[CoversClass(ContentBlockCache::class)]
#[CoversClass(TreeSerializer::class)]
#[CoversClass(ValueClassesPass::class)]
#[CoversClass(NoContentBlockCache::class)]
#[CoversClass(RenderContext::class)]
final class CacheIsolationTest extends TestCase
{
  /**
   * @var TagAwareAdapter
   */
  private TagAwareAdapter $pool;

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->pool = new TagAwareAdapter(new ArrayAdapter());
  }

  /**
   * testTheKeysDoNotCollide
   * Owners "A:B_1" and "A_B:1", keynames "menu:main" and "menu_main": distinct entries.
   *
   * @return void
   */
  public function testTheKeysDoNotCollide(): void
  {
    $cache = $this->cache('secret');
    $calls = [];
    foreach (['menu:main', 'menu_main', 'menu.main', 'menu:main'] as $keyname)
    {
      $block = $cache->keyname('navigation', $keyname, 'fr', static function () use (&$calls, $keyname): Block {
        $calls[] = $keyname;

        return new Block($keyname, Block::TYPE_NAVIGATION);
      });
      self::assertSame($keyname, $block?->id);
    }
    self::assertSame(['menu:main', 'menu_main', 'menu.main'], $calls);
    self::assertNull($cache->keyname('navigation', 'menu', null, static fn (): ?Block => null));
    self::assertSame('x', $cache->keyname('navigation', 'menu', 'fr', static fn (): Block => new Block('x', Block::TYPE_NAVIGATION))?->id, 'Locale null and "fr": distinct.');

    $loaded = [];
    $load = static function (array $owners) use (&$loaded): array {
      $trees = [];
      foreach ($owners as $owner)
      {
        \assert($owner instanceof Page);
        $loaded[] = $owner->getClassname().':'.$owner->getId();
        $trees[$owner->getClassname().':'.$owner->getId()]['master'] = new ContentBlockTree($owner->getClassname(), $owner->getId(), 'master', [new Block($owner->getId(), Block::TYPE_BLOCK)]);
      }

      return $trees;
    };
    $first = self::page('B_1', 'A');
    $second = self::page('1', 'A_B');
    $cache->trees([$first], 'master', 'fr', $load);
    $trees = $cache->trees([$second], 'master', 'fr', $load);
    self::assertSame(['A:B_1', 'A_B:1'], $loaded, 'Two owners, two entries.');
    self::assertSame('1', $trees['A_B:1']['master']->blocks[0]->id);
    $cache->trees([$first, $second], 'master', 'fr', $load);
    self::assertCount(2, $loaded, 'Both warm.');
  }

  /**
   * testAnotherSecretIsAMiss
   * The keys and the serialised entries are signed with kernel.secret: an entry of another secret is never read.
   *
   * @return void
   */
  public function testAnotherSecretIsAMiss(): void
  {
    $a = $this->cache('secret-a');
    $b = $this->cache('secret-b');
    $calls = 0;
    $load = static function () use (&$calls): Block {
      ++$calls;

      return new Block((string) $calls, Block::TYPE_LIBRARY);
    };
    $a->keyname('library', 'contact', 'fr', $load);
    $a->keyname('library', 'contact', 'fr', $load);
    $b->keyname('library', 'contact', 'fr', $load);
    self::assertSame(2, $calls, 'Keyname: a miss with another secret.');

    $page = self::page('1');
    $trees = static fn (array $owners): array => [];
    $a->trees([$page], 'master', 'fr', $trees);
    self::assertCount(3, $this->entries(), 'The keyname of each secret and the tree.');

    $renders = 0;
    $render = static function (RenderContext $context) use (&$renders): string {
      ++$renders;

      return "html {$renders}";
    };
    $block = new Block('b1', Block::TYPE_BLOCK, renderCache: true);
    $context = new RenderContext('web', locale: 'fr');
    $miss = $a->renderBlock($block, $context, $render);
    $hit = $a->renderBlock($block, $context, $render);
    self::assertSame('html 1', $miss);
    self::assertSame('html 1', $hit, 'Block render: a hit with the same secret.');
    self::assertSame('html 2', $b->renderBlock($block, $context, $render), 'Block render: a miss with another secret.');
    self::assertSame(ContentBlockCache::fingerprint('secret-a'), ContentBlockCache::fingerprint('secret-a'));
    self::assertNotSame(ContentBlockCache::fingerprint('secret-a'), ContentBlockCache::fingerprint('secret-b'));
    self::assertSame(8, \strlen(ContentBlockCache::fingerprint('')));
    foreach (array_keys($this->entries()) as $key)
    {
      self::assertStringNotContainsString('contact', $key, 'The variable parts are hashed.');
    }

    $tree = new ContentBlockTree(Page::class, '1', 'master');
    $serialized = (string) new TreeSerializer([], 'secret-a')->serialize($tree);
    self::assertStringStartsWith(TreeSerializer::VERSION.'.'.ContentBlockCache::fingerprint('secret-a').':', $serialized);
    self::assertSame([false, null], new TreeSerializer([], 'secret-b')->unserialize($serialized), 'Another fingerprint.');
    self::assertSame([false, null], new TreeSerializer()->unserialize($serialized));
    self::assertStringStartsWith(TreeSerializer::VERSION.':', (string) new TreeSerializer()->serialize($tree), 'Without secret.');
    self::assertEquals([true, $tree], new TreeSerializer([], 'secret-a')->unserialize($serialized));
  }

  /**
   * testTheValueClasses
   * The classes of the bundle and the declared ones; never another class, even in a private property.
   *
   * @return void
   */
  public function testTheValueClasses(): void
  {
    $declared = new Block('1', Block::TYPE_BLOCK, values: ['value' => new CachedValue('Hello', ['nested' => new CachedValue('Inner')])]);
    $foreignInside = new Block('1', Block::TYPE_BLOCK, values: ['value' => new CachedValue('Hello', new \ArrayObject())]);
    $graphicItem = new Block('1', Block::TYPE_BLOCK, values: ['picto' => new GraphicItem('arrow')]);

    self::assertNull(new TreeSerializer()->serialize($declared), 'Not declared.');
    $serializer = new TreeSerializer([CachedValue::class]);
    $serialized = $serializer->serialize($declared);
    self::assertIsString($serialized);
    [$valid, $block] = $serializer->unserialize($serialized);
    self::assertTrue($valid);
    self::assertInstanceOf(Block::class, $block);
    $value = $block->values['value'];
    self::assertInstanceOf(CachedValue::class, $value);
    self::assertSame('Hello', $value->label);
    self::assertNull($serializer->serialize($foreignInside), 'A foreign class in a private property.');
    self::assertNull(new TreeSerializer()->serialize($graphicItem), 'GraphicItem only with the bridge of graphic-items-bundle.');
    self::assertIsString(new TreeSerializer([GraphicItem::class])->serialize($graphicItem));

    [$valid, $block] = new TreeSerializer()->unserialize((string) $serializer->serialize($declared));
    self::assertTrue($valid);
    self::assertInstanceOf(Block::class, $block);
    self::assertInstanceOf(\__PHP_Incomplete_Class::class, $block->values['value'], 'A class that is not declared is never created.');
  }

  /**
   * testACorruptEntryIsAMiss
   * Without PHP warning.
   *
   * @return void
   */
  public function testACorruptEntryIsAMiss(): void
  {
    $errors = [];
    set_error_handler(static function (int $level, string $message) use (&$errors): bool {
      $errors[] = $message;

      return true;
    });
    try
    {
      $serializer = new TreeSerializer();
      self::assertSame([false, null], $serializer->unserialize(TreeSerializer::VERSION.':a:1:{garbage'));
      self::assertSame([false, null], $serializer->unserialize(TreeSerializer::VERSION.':'.serialize(['not a tree'])));
      self::assertSame([false, null], $serializer->unserialize(TreeSerializer::VERSION.':'.serialize(new \ArrayObject())));
    }
    finally
    {
      restore_error_handler();
    }
    self::assertSame([], $errors, 'No warning.');
  }

  /**
   * testTheValueClassesOfTheApplication
   * Declared with the tag austral_content_block.value_class (attribute class): merged, each one once.
   *
   * @return void
   */
  public function testTheValueClassesOfTheApplication(): void
  {
    $container = new ContainerBuilder();
    $container->setParameter(ValueClassesPass::PARAMETER, [GraphicItem::class]);
    $container->setDefinition('app.value', new Definition(\stdClass::class)->addTag(ValueClassesPass::TAG, ['class' => CachedValue::class])->addTag(ValueClassesPass::TAG, ['class' => '\\'.GraphicItem::class]));
    $container->setDefinition('app.other', new Definition(\stdClass::class)->addTag(ValueClassesPass::TAG, ['class' => CachedValue::class]));
    new ValueClassesPass()->process($container);
    self::assertSame([GraphicItem::class, CachedValue::class], $container->getParameter(ValueClassesPass::PARAMETER));

    $empty = new ContainerBuilder();
    new ValueClassesPass()->process($empty);
    self::assertSame([], $empty->getParameter(ValueClassesPass::PARAMETER), 'No parameter, no tag.');

    foreach ([[], ['class' => 'App\\Value\\Unknown'], ['class' => 12]] as $attributes)
    {
      $invalid = new ContainerBuilder();
      $invalid->setDefinition('app.invalid', new Definition(\stdClass::class)->addTag(ValueClassesPass::TAG, $attributes));
      try
      {
        new ValueClassesPass()->process($invalid);
        self::fail('An invalid tag: '.json_encode($attributes));
      }
      catch (InvalidArgumentException $exception)
      {
        self::assertStringContainsString('The tag "austral_content_block.value_class" of the service "app.invalid" needs the attribute "class"', $exception->getMessage());
      }
    }
  }

  /**
   * @return iterable<string, array{class-string}>
   */
  public static function refusedValueClasses(): iterable
  {
    yield 'not final (DateTime)' => [\DateTime::class];
    yield 'not final, Serializable (ArrayObject)' => [\ArrayObject::class];
    yield 'not final' => [Page::class];
    yield '__wakeup' => [WakeupValue::class];
    yield '__unserialize' => [UnserializeValue::class];
    yield '__destruct' => [DestructValue::class];
  }

  /**
   * testAValueClassMustBeSafeToUnserialize
   * Only final classes without __wakeup(), __unserialize(), __destruct() nor Serializable: unserialize() runs no code.
   *
   * @param class-string $class
   *
   * @return void
   */
  #[DataProvider('refusedValueClasses')]
  public function testAValueClassMustBeSafeToUnserialize(string $class): void
  {
    $container = new ContainerBuilder();
    $container->setDefinition('app.value', new Definition(\stdClass::class)->addTag(ValueClassesPass::TAG, ['class' => $class]));

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage(\sprintf('The value class "%s" (tag "austral_content_block.value_class" of the service "app.value") must be final, without __wakeup(), __unserialize() nor __destruct(), and must not implement Serializable.', $class));
    new ValueClassesPass()->process($container);
  }

  /**
   * testTheAcceptedValueClasses
   * A final value class of the application; GraphicItem given by the parameter of the bridge (not checked).
   *
   * @return void
   */
  public function testTheAcceptedValueClasses(): void
  {
    $container = new ContainerBuilder();
    $container->setParameter(ValueClassesPass::PARAMETER, [GraphicItem::class]);
    $container->setDefinition('app.value', new Definition(\stdClass::class)->addTag(ValueClassesPass::TAG, ['class' => CachedValue::class]));
    new ValueClassesPass()->process($container);

    self::assertSame([GraphicItem::class, CachedValue::class], $container->getParameter(ValueClassesPass::PARAMETER));
  }

  /**
   * testWithoutCache
   * NoContentBlockCache: every call loads or renders, with the context given.
   *
   * @return void
   */
  public function testWithoutCache(): void
  {
    $cache = new NoContentBlockCache();
    $calls = 0;
    $tree = new ContentBlockTree(Page::class, '1', 'master');
    self::assertSame(['k' => ['master' => $tree]], $cache->trees([self::page('1')], 'master', 'fr', static function () use (&$calls, $tree): array {
      ++$calls;

      return ['k' => ['master' => $tree]];
    }));
    $cache->keyname('library', 'contact', 'fr', static function () use (&$calls): ?Block {
      ++$calls;

      return null;
    });
    $context = new RenderContext('web', owner: new Page(), request: Request::create('/'), extra: ['recipient' => 'r']);
    self::assertSame('html', $cache->renderBlock(new Block('1', Block::TYPE_BLOCK, renderCache: true), $context, static function (RenderContext $given) use (&$calls, $context): string {
      ++$calls;
      self::assertSame($context, $given, 'The full context.');

      return 'html';
    }));
    self::assertSame(3, $calls);

    $cached = $context->forRenderCache();
    self::assertNull($cached->owner);
    self::assertNull($cached->request);
    self::assertSame([], $cached->extra);
    self::assertSame(['web', 'html', null, false, true], [$cached->channel, $cached->format, $cached->locale, $cached->debug, $cached->cache]);
    self::assertFalse($context->withCache(false)->cache);
    self::assertSame($context->owner, $context->withCache(false)->owner);
  }

  /**
   * cache
   *
   * @param string $secret
   *
   * @return ContentBlockCache
   */
  private function cache(string $secret): ContentBlockCache
  {
    $targets = TargetList::targets([new Target(Page::class, 'page')]);

    return new ContentBlockCache(new RenderCache($this->pool, 0), $this->pool, new ContentBlockCacheTags($targets), new TreeSerializer([], $secret), true, null, $secret);
  }

  /**
   * page
   * An owner of a class name and an id given.
   *
   * @param string $id
   * @param string $classname
   *
   * @return Page
   */
  private static function page(string $id, string $classname = 'Page'): Page
  {
    $page = new class($classname) extends Page {
      /**
       * constructor
       *
       * @param string $name
       */
      public function __construct(private readonly string $name)
      {
        parent::__construct();
      }

      /**
       * {@inheritDoc}
       */
      public function getClassname(): string
      {
        return $this->name;
      }
    };
    $page->setId($id);

    return $page;
  }

  /**
   * entries
   * The entries of the pool (without the entries of the tags).
   *
   * @return array<string, mixed>
   */
  private function entries(): array
  {
    $items = new \ReflectionProperty(TagAwareAdapter::class, 'pool')->getValue($this->pool);
    self::assertInstanceOf(ArrayAdapter::class, $items);

    return array_filter($items->getValues(), static fn (string $key): bool => !str_contains($key, "\0") && !str_contains($key, "\1"), \ARRAY_FILTER_USE_KEY);
  }
}
