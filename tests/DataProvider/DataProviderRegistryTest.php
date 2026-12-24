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

namespace Austral\ContentBlockBundle\Tests\DataProvider;

use Austral\ContentBlockBundle\DataProvider\DataProviderRegistry;
use Austral\ContentBlockBundle\Render\RenderContext;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeDataProvider;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeItemListDataProvider;
use Austral\ContentBlockBundle\Tree\Block;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * DataProviderRegistry::items(): the objects of the data provider of a block for the JSON-LD, only when the provider
 * implements ItemListDataProviderInterface (never its provide(), no rendering); null without provider, with an
 * unknown one or with a provider of data only.
 */
#[CoversClass(DataProviderRegistry::class)]
final class DataProviderRegistryTest extends TestCase
{
  public function testTheItemsOfAProviderOfList(): void
  {
    $items = new FakeItemListDataProvider([new \stdClass(), new \stdClass()]);
    $data = new FakeDataProvider();
    $registry = new DataProviderRegistry(new ServiceLocator([
      FakeItemListDataProvider::getName() => static fn (): FakeItemListDataProvider => $items,
      FakeDataProvider::getName() => static fn (): FakeDataProvider => $data,
    ]));
    $context = new RenderContext('web', 'html', 'fr');

    $block = new Block('1', Block::TYPE_BLOCK, 'latest', dataProvider: FakeItemListDataProvider::getName());
    $given = $registry->items($block, $context, 5);
    self::assertNotNull($given);
    self::assertSame($items->items, iterator_to_array($given, false));
    self::assertCount(1, $items->calls);
    self::assertSame($block, $items->calls[0]['block']);
    self::assertSame($context, $items->calls[0]['context']);
    self::assertSame(5, $items->calls[0]['limit']);
    self::assertSame(0, $items->provided, 'provide() is never called.');

    self::assertNull($registry->items(new Block('2', Block::TYPE_BLOCK), $context, 5), 'No provider.');
    self::assertNull($registry->items(new Block('3', Block::TYPE_BLOCK, dataProvider: 'unknown'), $context, 5), 'An unknown provider.');
    self::assertNull($registry->items(new Block('4', Block::TYPE_BLOCK, dataProvider: FakeDataProvider::getName()), $context, 5), 'A provider of data only.');
    self::assertSame([], $data->contexts, 'Never rendered.');
    self::assertCount(1, $items->calls);
  }
}
