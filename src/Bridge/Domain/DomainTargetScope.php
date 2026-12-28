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

use Austral\ContentBlockBundle\Target\TargetScopeInterface;
use Austral\DomainBundle\Scope\DomainScopeFilter;

/**
 * Austral Domain Target Scope (bridge of domain-bundle).
 *
 * The entities of the targets filtered by domain that the current user may choose: those of his domains and those for
 * all the domains (DomainScopeFilter of domain-bundle, shared: they can be chosen).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DomainTargetScope implements TargetScopeInterface
{
  /**
   * DomainTargetScope constructor
   *
   * @param DomainScopeFilter $domainScopeFilter
   */
  public function __construct(private readonly DomainScopeFilter $domainScopeFilter)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function isAllowed(object $entity): bool
  {
    return $this->domainScopeFilter->isAllowed($entity, true);
  }
}
