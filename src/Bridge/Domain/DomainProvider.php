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
use Austral\ContentBlockBundle\Domain\OwnerDomainsInterface;
use Austral\Contracts\Domain\FilterByDomainInterface;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\DomainBundle\Entity\Interfaces\DomainInterface;
use Austral\DomainBundle\Services\DomainsManagement;

/**
 * Austral Domain Provider (bridge of domain-bundle).
 *
 * The libraries and navigations of the current domain of the request (a virtual domain uses the ones of its master),
 * then the ones of its site when it is the domain of a language, then the ones shared by all the domains
 * ("for-all-domains"), then the ones without domain. The ones attached to "master" (saved before the first domain) are
 * those of the main site.
 *
 * The editor of the blocks offers the libraries of the domain of the owner by the same rule.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DomainProvider implements DomainProviderInterface, OwnerDomainsInterface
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
    return $this->domainIds($this->domainsManagement->getCurrentDomain());
  }

  /**
   * {@inheritDoc}
   */
  public function getOwnerDomainIds(object $owner): ?array
  {
    $entity = $owner instanceof TranslateChildInterface ? $owner->getMaster() : $owner;
    $domainId = $entity instanceof FilterByDomainInterface ? $entity->getDomainId() : null;
    if (null === $domainId || '' === $domainId)
    {
      return null;
    }

    return array_values(array_unique([$domainId, ...$this->domainIds($this->domainsManagement->getDomainById($domainId))]));
  }

  /**
   * domainIds
   * The values of domainId used by a domain, by order of preference.
   *
   * @param DomainInterface<object>|null $domain
   *
   * @return list<string>
   */
  private function domainIds(?DomainInterface $domain): array
  {
    $domainIds = [];
    if (null !== $domain)
    {
      $site = $domain->getIsTranslate() ? $domain->getMaster() ?? $domain : $domain;
      $domainIds = [$domain->getId(), $site->getId()];
      if ($site->getId() === $this->domainsManagement->getDomainMaster()?->getId())
      {
        $domainIds[] = DomainsManagement::DOMAIN_ID_MASTER;
      }
    }
    $domainIds[] = DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS;

    return array_values(array_unique($domainIds));
  }
}
