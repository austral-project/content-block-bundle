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

namespace Austral\ContentBlockBundle\Tests\Tree;

use Austral\ContentBlockBundle\Tree\Block;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The flags of a block for the caches (lot 3): the tree is cacheable when it has dynamic blocks (data at each
 * request); the HTML of a block only when its checkbox is checked, without dynamic block nor navigation.
 */
#[CoversClass(Block::class)]
final class BlockTest extends TestCase
{
  /**
   * testTheRenderCache
   *
   * @return void
   */
  public function testTheRenderCache(): void
  {
    self::assertTrue(new Block('1', Block::TYPE_BLOCK, renderCache: true)->isRenderCacheable());
    self::assertFalse(new Block('1', Block::TYPE_BLOCK)->isRenderCacheable(), 'Not checked.');
    self::assertFalse(new Block('1', Block::TYPE_BLOCK, renderCache: true, dynamic: true)->isRenderCacheable(), 'Dynamic.');
    self::assertTrue(new Block('1', Block::TYPE_LIBRARY, renderCache: true)->isRenderCacheable(), 'The checkbox of the library.');
    self::assertFalse(new Block('1', Block::TYPE_NAVIGATION, renderCache: true)->isRenderCacheable(), 'A navigation: current link.');
    self::assertFalse(new Block('1', Block::TYPE_NAVIGATION, renderCache: true)->isDynamic(), 'Its tree can be cached.');

    $dynamic = new Block('3', Block::TYPE_BLOCK, renderCache: true, dynamic: true);
    $container = new Block('2', Block::TYPE_CONTAINER, renderCache: true, blocks: [new Block('4', Block::TYPE_BLOCK, renderCache: true), $dynamic]);
    $layout = new Block('1', Block::TYPE_LAYOUT, renderCache: true, slots: ['main' => [$container]]);
    self::assertTrue($layout->isDynamic(), 'A dynamic block in a slot.');
    self::assertFalse($layout->isRenderCacheable());
    self::assertFalse($container->isRenderCacheable(), 'A dynamic block in the subtree.');
    self::assertTrue($container->blocks[0]->isRenderCacheable());
    self::assertSame([$container], $layout->getChildren());
  }

  /**
   * testTheTemplatesOfTheChannels
   * true: a JSON channel without template.
   *
   * @return void
   */
  public function testTheTemplatesOfTheChannels(): void
  {
    $block = new Block('1', Block::TYPE_BLOCK, templates: ['web' => 'text.html.twig', 'app' => true]);

    self::assertSame('text.html.twig', $block->getTemplate('web'));
    self::assertNull($block->getTemplate('app'));
    self::assertTrue($block->hasTemplate('app'));
    self::assertFalse($block->hasTemplate('email'));
    self::assertNull($block->getTemplate('email'));
    self::assertTrue(new Block('2', Block::TYPE_LIBRARY)->hasTemplate('email'), 'A library on every channel.');
  }
}
