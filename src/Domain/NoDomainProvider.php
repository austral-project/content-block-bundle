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

namespace Austral\ContentBlockBundle\Domain;

/**
 * Austral No Domain Provider.
 *
 * Without domain-bundle: no filter by domain.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class NoDomainProvider implements DomainProviderInterface
{
  /**
   * {@inheritDoc}
   */
  public function getDomainIds(): ?array
  {
    return null;
  }
}
