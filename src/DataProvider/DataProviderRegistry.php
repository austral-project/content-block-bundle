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

namespace Austral\ContentBlockBundle\DataProvider;

use Austral\ContentBlockBundle\Render\RenderContext;
use Austral\ContentBlockBundle\Tree\Block;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ServiceProviderInterface;

/**
 * Austral Data Provider Registry.
 *
 * The data providers by name (services tagged austral_content_block.data_provider, created only when used). A block
 * whose EditorComponent declares an unknown data provider gets empty data and a warning in the logs. items(): the
 * objects listed by a dynamic block without rendering it, only when its data provider implements the optional
 * contract ItemListDataProviderInterface (structured data of the page).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class DataProviderRegistry
{
  /**
   * DataProviderRegistry constructor
   *
   * @param ServiceProviderInterface<DataProviderInterface> $providers
   * @param LoggerInterface|null                            $logger
   */
  public function __construct(
    private readonly ServiceProviderInterface $providers,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * has
   *
   * @param string $name
   *
   * @return bool
   */
  public function has(string $name): bool
  {
    return $this->providers->has($name);
  }

  /**
   * getNames
   *
   * @return list<string>
   */
  public function getNames(): array
  {
    $names = array_map('strval', array_keys($this->providers->getProvidedServices()));
    sort($names);

    return $names;
  }

  /**
   * provide
   * The data of a block: empty without data provider or with an unknown one.
   *
   * @param Block         $block
   * @param RenderContext $context
   *
   * @return array<string, mixed>
   */
  public function provide(Block $block, RenderContext $context): array
  {
    $name = $block->dataProvider;
    if (null === $name)
    {
      return [];
    }
    if (!$this->providers->has($name))
    {
      $this->logger?->warning('Content block: the data provider "{name}" of the block {id} ({keyname}) does not exist, its data are empty.', ['name' => $name, 'id' => $block->id, 'keyname' => $block->keyname]);

      return [];
    }

    return $this->providers->get($name)->provide($block, $context);
  }

  /**
   * items
   * The objects listed by a block, given by its data provider without rendering the block: null without data
   * provider, with an unknown one (the render logs it) or with one that does not implement
   * ItemListDataProviderInterface.
   *
   * @param Block         $block
   * @param RenderContext $context
   * @param int           $limit   the most objects used (for the JSON-LD: the limit left on the page)
   *
   * @return iterable<object>|null
   */
  public function items(Block $block, RenderContext $context, int $limit): ?iterable
  {
    $name = $block->dataProvider;
    if (null === $name || !$this->providers->has($name))
    {
      return null;
    }
    $provider = $this->providers->get($name);

    return $provider instanceof ItemListDataProviderInterface ? $provider->items($block, $context, $limit) : null;
  }
}
