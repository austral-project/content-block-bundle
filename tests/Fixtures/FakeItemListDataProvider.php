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

namespace Austral\ContentBlockBundle\Tests\Fixtures;

use Austral\ContentBlockBundle\DataProvider\ItemListDataProviderInterface;
use Austral\ContentBlockBundle\Render\RenderContext;
use Austral\ContentBlockBundle\Tree\Block;

/**
 * Data provider of the tests ("latest-items") of a dynamic block of list, which gives its objects to the JSON-LD
 * without rendering: the objects decided by the test, the calls kept (block, context, limit); it fails when the test
 * asks it; provide() is never expected.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FakeItemListDataProvider implements ItemListDataProviderInterface
{
  /**
   * Calls of items(), in their order.
   *
   * @var list<array{block: Block, context: RenderContext, limit: int}>
   */
  public array $calls = [];

  /**
   * Calls of provide().
   *
   * @var int
   */
  public int $provided = 0;

  /**
   * true: items() throws an exception.
   *
   * @var bool
   */
  public bool $fails = false;

  /**
   * FakeItemListDataProvider constructor
   *
   * @param iterable<mixed> $items The values given by items() (a generator: read once)
   */
  public function __construct(
    public iterable $items = [],
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'latest-items';
  }

  /**
   * {@inheritDoc}
   */
  public function provide(Block $block, RenderContext $context): array
  {
    ++$this->provided;

    return [];
  }

  /**
   * {@inheritDoc}
   */
  public function items(Block $block, RenderContext $context, int $limit): iterable
  {
    $this->calls[] = ['block' => $block, 'context' => $context, 'limit' => $limit];
    if ($this->fails)
    {
      throw new \RuntimeException('The provider fails.');
    }

    yield from $this->items;
  }
}
