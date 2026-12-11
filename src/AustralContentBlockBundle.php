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

namespace Austral\ContentBlockBundle;

use Austral\ContentBlockBundle\DependencyInjection\Compiler\ValueClassesPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Austral ContentBlock Bundle.
 *
 * Its resources follow the structure recommended by Symfony, at the root of the package: config/ and translations/.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class AustralContentBlockBundle extends Bundle
{
  /**
   * {@inheritDoc}
   */
  public function build(ContainerBuilder $container): void
  {
    parent::build($container);
    // The value classes of the application allowed in the cached trees (tag austral_content_block.value_class)
    $container->addCompilerPass(new ValueClassesPass());
  }

  /**
   * {@inheritDoc}
   */
  public function getPath(): string
  {
    // Modern structure: config/ and translations/ are at the root of the bundle
    return \dirname(__DIR__);
  }
}
