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

/**
 * Austral Data Provider Interface.
 *
 * Feeds a dynamic block (latest articles, contact form, list of the members…) at EVERY render, never cached: the
 * values of the block are its parameters ($block->values), the context gives the channel, the language, the owner,
 * the request (null for an email) and the extra values of the caller. Its result is the variable "data" of the
 * template. Replaces the listeners of ComponentEvent of the 3.x projects.
 *
 * Found by its name, the data provider of the EditorComponent (EditorComponent::getDataProvider()). Tagged
 * austral_content_block.data_provider (automatic for the classes of the application implementing this interface).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface DataProviderInterface
{
  /**
   * Tag of the data providers.
   */
  public const string TAG = 'austral_content_block.data_provider';

  /**
   * getName
   * Name given to the EditorComponents (keyname of the component by convention: "list-services").
   *
   * @return string
   */
  public static function getName(): string;

  /**
   * provide
   *
   * @param Block         $block
   * @param RenderContext $context
   *
   * @return array<string, mixed>
   */
  public function provide(Block $block, RenderContext $context): array;
}
