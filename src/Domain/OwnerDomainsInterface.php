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
 * Austral Owner Domains Interface.
 *
 * The domains whose libraries can be placed in the content of an owner of blocks: the editor offers only these
 * libraries. Implemented by the bridge of domain-bundle (Bridge/Domain/DomainProvider); without domain-bundle, every
 * library is offered.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface OwnerDomainsInterface
{
  /**
   * getOwnerDomainIds
   * Ids of the domains of the libraries that an owner can place. The libraries without domain can always be placed.
   * Null: no filter by domain.
   *
   * @param object $owner owner of blocks: an entity or its translation
   *
   * @return list<string>|null
   */
  public function getOwnerDomainIds(object $owner): ?array;
}
