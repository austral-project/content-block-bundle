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

namespace Austral\ContentBlockBundle\Tests\Target;

use Austral\ContentBlockBundle\Target\Target;
use Austral\ContentBlockBundle\Target\TargetEntities;
use Austral\ContentBlockBundle\Target\TargetScopeInterface;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The entities of a target that the current user may choose: those that every scope allows, and those already chosen.
 */
#[CoversClass(TargetEntities::class)]
final class TargetEntitiesTest extends TestCase
{
  public function testWithoutScopeEveryEntityCanBeChosen(): void
  {
    $entities = $this->entities([]);

    self::assertSame(['home' => 'home', 'contact' => 'contact', 'legal' => 'legal'], $entities->choosable($this->target()));
  }

  public function testTheEntitiesThatEveryScopeAllows(): void
  {
    $entities = $this->entities([$this->scope(['home', 'contact']), $this->scope(['contact', 'legal'])]);
    $target = $this->target();

    self::assertSame(['contact' => 'contact'], $entities->choosable($target));
    self::assertSame(['home' => 'home', 'contact' => 'contact'], $entities->choosable($target, ['home']), 'Chosen: kept, the form does not lose it.');
    self::assertSame(['home' => 'home', 'contact' => 'contact', 'legal' => 'legal'], $entities->labels($target), 'The labels of the links of the website: every entity.');
    self::assertSame('legal', $entities->label($target, 'legal'));
  }

  public function testTheScopesAreReadAgainAfterReset(): void
  {
    $allowed = ['home'];
    $scope = new class($allowed) implements TargetScopeInterface {
      /**
       * @param list<string> $allowed
       */
      public function __construct(public array $allowed)
      {
      }

      public function isAllowed(object $entity): bool
      {
        return $entity instanceof Page && \in_array($entity->getId(), $this->allowed, true);
      }
    };
    $entities = $this->entities([$scope]);
    self::assertSame(['home' => 'home'], $entities->choosable($this->target()));

    $scope->allowed = ['legal'];
    $entities->reset();
    self::assertSame(['legal' => 'legal'], $entities->choosable($this->target()), 'Worker: another user.');
  }

  private function target(): Target
  {
    return new Target(Page::class, 'page');
  }

  /**
   * @param list<string> $allowed
   */
  private function scope(array $allowed): TargetScopeInterface
  {
    return new class($allowed) implements TargetScopeInterface {
      /**
       * @param list<string> $allowed
       */
      public function __construct(private readonly array $allowed)
      {
      }

      public function isAllowed(object $entity): bool
      {
        return $entity instanceof Page && \in_array($entity->getId(), $this->allowed, true);
      }
    };
  }

  /**
   * @param list<TargetScopeInterface> $scopes
   */
  private function entities(array $scopes): TargetEntities
  {
    $pages = [];
    foreach (['home', 'contact', 'legal'] as $id)
    {
      $page = new Page();
      $page->setId($id);
      $pages[] = $page;
    }
    $repository = $this->createStub(EntityRepository::class);
    $repository->method('findBy')->willReturn($pages);
    $entityManager = $this->createStub(EntityManagerInterface::class);
    $entityManager->method('getRepository')->willReturn($repository);

    return new TargetEntities($entityManager, null, $scopes);
  }
}
