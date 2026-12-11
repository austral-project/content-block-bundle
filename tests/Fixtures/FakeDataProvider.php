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

use Austral\ContentBlockBundle\DataProvider\DataProviderInterface;
use Austral\ContentBlockBundle\Render\RenderContext;
use Austral\ContentBlockBundle\Tree\Block;

/**
 * Data provider of the tests ("latest-news"): gives the parameters it received, counts its calls.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FakeDataProvider implements DataProviderInterface
{
  /**
   * Contexts of the calls.
   *
   * @var array<int, RenderContext>
   */
  public array $contexts = [];

  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'latest-news';
  }

  /**
   * {@inheritDoc}
   */
  public function provide(Block $block, RenderContext $context): array
  {
    $this->contexts[] = $context;

    return ['call' => \count($this->contexts), 'block' => $block->keyname, 'channel' => $context->channel, 'locale' => $context->locale, 'recipient' => $context->getRecipient()];
  }
}
