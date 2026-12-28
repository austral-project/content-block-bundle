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

namespace Austral\ContentBlockBundle\Tests\Link\Selector;

use Austral\ContentBlockBundle\Link\LinkFactory;
use Austral\ContentBlockBundle\Link\LinkSigner;
use Austral\ContentBlockBundle\Link\Selector\LinkSelector;
use Austral\ContentBlockBundle\Link\Selector\LinkSelectorGroup;
use Austral\ContentBlockBundle\Link\Selector\LinkSelectorItem;
use Austral\ContentBlockBundle\Link\Selector\LinkSelectorProviderInterface;
use Austral\ContentBlockBundle\Link\Selector\TargetLinkSelectorProvider;
use Austral\ContentBlockBundle\Media\ImageUrlGenerator;
use Austral\ContentBlockBundle\Target\ContentBlockTargets;
use Austral\ContentBlockBundle\Target\Target;
use Austral\ContentBlockBundle\Target\TargetEntities;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Article;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeGenerator;
use Austral\ContentBlockBundle\Tests\Fixtures\TargetList;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The selector of the internal links: the groups of the providers by priority, a group replaced by a provider of a
 * higher priority, the items of a group from its provider, the keys that are not internal links dropped, the
 * description of a key; the groups of the targets given by content-block.
 */
#[CoversClass(LinkSelector::class)]
#[CoversClass(TargetLinkSelectorProvider::class)]
#[CoversClass(LinkSelectorGroup::class)]
#[CoversClass(LinkSelectorItem::class)]
final class LinkSelectorTest extends TestCase
{
  /**
   * @var ContentBlockTargets
   */
  private ContentBlockTargets $targets;

  /**
   * @var TargetLinkSelectorProvider
   */
  private TargetLinkSelectorProvider $targetProvider;

  /**
   * setUp
   * The targets Page (link) and Article (object only): the pages "Home" and "Contact".
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->targets = TargetList::targets([
      new Target(Page::class, 'page', label: 'Pages'),
      new Target(Article::class, 'article', link: false),
    ]);
    $entities = new class($this->createStub(EntityManagerInterface::class)) extends TargetEntities {
      /**
       * {@inheritDoc}
       */
      public function labels(Target $target): array
      {
        return Page::class === $target->class ? ['1' => 'Home', '2' => 'Contact'] : [];
      }

      /**
       * {@inheritDoc}
       */
      public function choosable(Target $target, array $chosen = []): array
      {
        return $this->labels($target);
      }
    };
    $this->targetProvider = new TargetLinkSelectorProvider($this->targets, $entities);
  }

  /**
   * testTheGroupsOfTheTargets
   * One group by target with link: true, its entities as a flat list, the search on the label.
   *
   * @return void
   */
  public function testTheGroupsOfTheTargets(): void
  {
    $selector = $this->selector([$this->targetProvider]);

    self::assertEquals([new LinkSelectorGroup('Page', 'Pages')], $selector->groups(), 'Not the target Article (no link).');
    self::assertEquals([new LinkSelectorItem('Page:1', 'Home'), new LinkSelectorItem('Page:2', 'Contact')], $selector->items('Page'));
    self::assertSame(['Page:2'], array_column($selector->items('Page', null, ' conT '), 'key'), 'The search, trimmed, any case.');
    self::assertSame([], $selector->items('Page', 'Page:1'), 'No children.');
    self::assertSame([], $selector->items('Article'));
    self::assertSame('Contact', $selector->describe('Page:2')?->label);
    self::assertNull($selector->describe('Page:3'));
    self::assertNull($selector->describe('Article:1'), 'Not a link.');
    self::assertNull($selector->describe(null));
  }

  /**
   * testAProviderOfAHigherPriorityReplacesAGroup
   * The group of the same id of a provider of a higher priority (given first) replaces the group of the targets; its
   * items come from it; the groups sorted by their priority; a key that is not an internal link is dropped.
   *
   * @return void
   */
  public function testAProviderOfAHigherPriorityReplacesAGroup(): void
  {
    $site = new class implements LinkSelectorProviderInterface {
      /**
       * {@inheritDoc}
       */
      public function groups(): iterable
      {
        yield new LinkSelectorGroup('Other', 'Other', priority: -1);
        yield new LinkSelectorGroup('Page', 'www.example.com');
      }

      /**
       * {@inheritDoc}
       */
      public function items(string $group, ?string $parent = null, ?string $search = null): iterable
      {
        yield new LinkSelectorItem('Page:1', 'Home', '/', true);
        yield new LinkSelectorItem('Unknown:1', 'Not a link');
        yield new LinkSelectorItem('Page:1:2', 'Not a key');
      }

      /**
       * {@inheritDoc}
       */
      public function describe(string $key): ?LinkSelectorItem
      {
        return 'Page:1' === $key ? new LinkSelectorItem('Page:1', 'Home (site)', '/') : null;
      }
    };
    $selector = $this->selector([$site, $this->targetProvider]);

    self::assertSame(['Page', 'Other'], array_column($selector->groups(), 'id'), 'One group "Page", the highest priority first.');
    self::assertSame('www.example.com', $selector->groups()[0]->label);
    self::assertEquals([new LinkSelectorItem('Page:1', 'Home', '/', true)], $selector->items('Page'), 'From the provider of the group; the other keys dropped.');
    self::assertSame('Home (site)', $selector->describe('Page:1')?->label, 'The first provider that knows the key.');
    self::assertSame('Contact', $selector->describe('Page:2')?->label, 'Then the next one.');
    self::assertSame([], $selector->items('Unknown'));
  }

  /**
   * testTheGroupsAreReadOnceByRequest
   *
   * @return void
   */
  public function testTheGroupsAreReadOnceByRequest(): void
  {
    $counter = new class implements LinkSelectorProviderInterface {
      /**
       * @var int
       */
      public int $calls = 0;

      /**
       * {@inheritDoc}
       */
      public function groups(): iterable
      {
        ++$this->calls;

        return [new LinkSelectorGroup('Page', 'Pages')];
      }

      /**
       * {@inheritDoc}
       */
      public function items(string $group, ?string $parent = null, ?string $search = null): iterable
      {
        return [];
      }

      /**
       * {@inheritDoc}
       */
      public function describe(string $key): ?LinkSelectorItem
      {
        return null;
      }
    };
    $selector = $this->selector([$counter]);
    $selector->groups();
    $selector->items('Page');
    self::assertSame(1, $counter->calls);
    $selector->reset();
    $selector->groups();
    self::assertSame(2, $counter->calls, 'Read again after kernel.reset.');
  }

  /**
   * selector
   *
   * @param list<LinkSelectorProviderInterface> $providers the highest priority first
   *
   * @return LinkSelector
   */
  private function selector(array $providers): LinkSelector
  {
    return new LinkSelector($providers, new LinkFactory(new ImageUrlGenerator(new FakeGenerator()), new LinkSigner('test-secret'), $this->targets));
  }
}
