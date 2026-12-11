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

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;

/**
 * The extension "doctrine" of DoctrineBundle, without its services: only its configuration is read.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DoctrineExtensionStub extends Extension
{
  /**
   * {@inheritDoc}
   */
  public function load(array $configs, ContainerBuilder $container): void
  {
  }

  /**
   * {@inheritDoc}
   */
  public function getAlias(): string
  {
    return 'doctrine';
  }
}
