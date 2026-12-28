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

namespace Austral\ContentBlockBundle\Tests\Bridge\Admin\FieldForm;

use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\TargetChoices;
use Austral\ContentBlockBundle\Target\Target;
use Austral\ContentBlockBundle\Target\TargetEntities;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Article;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use Austral\ContentBlockBundle\Tests\Fixtures\TargetList;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * The choices of the fields "object" / "objects": the entities that the user may choose, and those already chosen.
 */
#[CoversClass(TargetChoices::class)]
final class TargetChoicesTest extends TestCase
{
  public function testTheEntitiesThatTheUserMayChoose(): void
  {
    $choices = $this->choices();

    self::assertSame(['Home' => 'p1'], $choices->objectChoices(Page::class));
    self::assertSame(['Home' => 'p1', 'Legal' => 'p3'], $choices->objectChoices(Page::class, ['p3']), 'Chosen: kept.');
  }

  public function testTheChoicesOfEveryTarget(): void
  {
    $choices = $this->choices();

    self::assertSame(['Pages' => ['Home' => 'Page:p1'], 'Article' => []], $choices->objectChoices(null));
    self::assertSame(['Pages' => ['Home' => 'Page:p1', 'Legal' => 'Page:p3'], 'Article' => []], $choices->objectChoices(null, ['Page:p3', 'Article:p3']), 'The value of its target only.');
  }

  private function choices(): TargetChoices
  {
    $targets = TargetList::targets([
      new Target(Page::class, 'page', label: 'Pages'),
      new Target(Article::class, 'article'),
    ]);
    $entities = new class($this->createStub(EntityManagerInterface::class)) extends TargetEntities {
      /**
       * {@inheritDoc}
       */
      public function labels(Target $target): array
      {
        return Page::class === $target->class ? ['p1' => 'Home', 'p2' => 'Contact', 'p3' => 'Legal'] : [];
      }

      /**
       * The user may choose "Home" only.
       *
       * {@inheritDoc}
       */
      public function choosable(Target $target, array $chosen = []): array
      {
        return array_filter($this->labels($target), static fn (string $label, int|string $id): bool => 'p1' === (string) $id || \in_array((string) $id, $chosen, true), \ARRAY_FILTER_USE_BOTH);
      }
    };

    return new TargetChoices($targets, $entities, new IdentityTranslator());
  }
}
