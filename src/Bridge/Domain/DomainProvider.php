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

namespace Austral\ContentBlockBundle\Bridge\Domain;

use Austral\ContentBlockBundle\Domain\DomainProviderInterface;
use Austral\DomainBundle\Services\DomainsManagement;

/**
 * Austral Domain Provider (bridge of domain-bundle).
 *
 * The libraries and navigations of the current domain of the request (a virtual domain uses the ones of its master),
 * then the ones shared by all the domains ("for-all-domains"), then the ones without domain.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DomainProvider implements DomainProviderInterface
{
  /**
   * DomainProvider constructor
   *
   * @param DomainsManagement<object> $domainsManagement
   */
  public function __construct(private readonly DomainsManagement $domainsManagement)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function getDomainIds(): array
  {
    $domainIds = [];
    $current = $this->domainsManagement->getCurrentDomain()?->getId();
    if (null !== $current && '' !== $current)
    {
      $domainIds[] = $current;
    }
    $domainIds[] = DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS;

    return $domainIds;
  }
}
