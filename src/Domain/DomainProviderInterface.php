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
 * Austral Domain Provider Interface.
 *
 * The domains whose libraries and navigations are used by the current request, by order of preference. Implemented
 * by the bridge of domain-bundle (Bridge/Domain/DomainProvider); without domain-bundle, NoDomainProvider.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface DomainProviderInterface
{
  /**
   * getDomainIds
   * Ids of the domains, by order of preference (the current domain first). The libraries and navigations without
   * domain are used after them. Null: no filter by domain (the one without domain first, then the first one found).
   *
   * @return list<string>|null
   */
  public function getDomainIds(): ?array;
}
