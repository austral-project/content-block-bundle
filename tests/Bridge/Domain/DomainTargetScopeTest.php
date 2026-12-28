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

namespace Austral\ContentBlockBundle\Tests\Bridge\Domain;

use Austral\ContentBlockBundle\Bridge\Domain\DomainTargetScope;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\DomainBundle\Mapping\DomainFilterMapping;
use Austral\DomainBundle\Scope\DomainScopeFilter;
use Austral\DomainBundle\Scope\DomainScopeInterface;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\EntityBundle\Mapping\Mapping;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The libraries that a user restricted to some domains may choose: those of his domains and the shared ones.
 */
#[CoversClass(DomainTargetScope::class)]
final class DomainTargetScopeTest extends TestCase
{
  public function testTheEntitiesOfHisDomainsAndTheSharedOnes(): void
  {
    $scope = $this->scope(['b-id']);

    self::assertTrue($scope->isAllowed($this->library('b-id')));
    self::assertTrue($scope->isAllowed($this->library(DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS)), 'Shared: it can be chosen.');
    self::assertFalse($scope->isAllowed($this->library('c-id')));
    self::assertTrue($scope->isAllowed(new \stdClass()), 'Not filtered by domain.');
  }

  public function testAUserWhoIsNotRestricted(): void
  {
    self::assertTrue($this->scope(null)->isAllowed($this->library('c-id')));
  }

  private function library(string $domainId): Library
  {
    $library = new Library();
    $library->setDomainId($domainId);

    return $library;
  }

  /**
   * @param list<string>|null $domainIds
   */
  private function scope(?array $domainIds): DomainTargetScope
  {
    $domainScope = $this->createStub(DomainScopeInterface::class);
    $domainScope->method('domainIds')->willReturn($domainIds);
    $mapping = $this->createStub(Mapping::class);
    $mapping->method('getEntityClassMapping')->willReturn(new DomainFilterMapping()->setForAllDomainEnabled(true));

    return new DomainTargetScope(new DomainScopeFilter($domainScope, $this->createStub(DomainsManagement::class), $mapping));
  }
}
