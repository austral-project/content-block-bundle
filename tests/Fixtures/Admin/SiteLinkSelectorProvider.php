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

namespace Austral\ContentBlockBundle\Tests\Fixtures\Admin;

use Austral\ContentBlockBundle\Link\Selector\LinkSelectorGroup;
use Austral\ContentBlockBundle\Link\Selector\LinkSelectorItem;
use Austral\ContentBlockBundle\Link\Selector\LinkSelectorProviderInterface;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\WebPage;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The pages of a site in the selector of the internal links, as website-bundle: the group "WebPage" of content-block
 * replaced by a tree (a page "A / B" is a child of the page "A"), with their URL, and a group of a key that is not an
 * internal link (dropped by the selector).
 */
final class SiteLinkSelectorProvider implements LinkSelectorProviderInterface
{
  /**
   * SiteLinkSelectorProvider constructor
   *
   * @param EntityManagerInterface $entityManager
   */
  public function __construct(private readonly EntityManagerInterface $entityManager)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function groups(): iterable
  {
    yield new LinkSelectorGroup('WebPage', 'Site', 'www.example.com');
    yield new LinkSelectorGroup('Other', 'Not a link', priority: -1);
  }

  /**
   * {@inheritDoc}
   */
  public function items(string $group, ?string $parent = null, ?string $search = null): iterable
  {
    if ('Other' === $group)
    {
      yield new LinkSelectorItem('Unknown:1', 'Unknown');

      return;
    }
    $pages = $this->entityManager->getRepository(WebPage::class)->findBy([], ['title' => 'ASC']);
    $titles = array_map(static fn (WebPage $page): string => (string) $page->getTitle(), $pages);
    $parentTitle = null !== $parent ? $this->describe($parent)?->label : null;
    foreach ($pages as $page)
    {
      $title = (string) $page->getTitle();
      $level = null === $search ? (null !== $parentTitle ? str_starts_with($title, $parentTitle.' / ') : !str_contains($title, ' / ')) : str_contains(mb_strtolower($title), mb_strtolower($search));
      if ($level)
      {
        yield $this->item($page, array_any($titles, static fn (string $other): bool => str_starts_with($other, $title.' / ')));
      }
    }
  }

  /**
   * {@inheritDoc}
   */
  public function describe(string $key): ?LinkSelectorItem
  {
    [$class, $id] = array_pad(explode(':', $key, 2), 2, '');
    $page = 'WebPage' === $class ? $this->entityManager->find(WebPage::class, $id) : null;

    return $page instanceof WebPage ? $this->item($page) : null;
  }

  /**
   * item
   *
   * @param WebPage $page
   * @param bool    $hasChildren
   *
   * @return LinkSelectorItem
   */
  private function item(WebPage $page, bool $hasChildren = false): LinkSelectorItem
  {
    return new LinkSelectorItem('WebPage:'.$page->getId(), (string) $page->getTitle(), '/'.strtolower(str_replace(' / ', '/', (string) $page->getTitle())), $hasChildren);
  }
}
