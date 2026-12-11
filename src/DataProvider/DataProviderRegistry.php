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
 * whose EditorComponent declares an unknown data provider gets empty data and a warning in the logs.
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
}
