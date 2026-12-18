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

namespace Austral\ContentBlockBundle\Link\Selector;

use Austral\ContentBlockBundle\Link\LinkFactory;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Link Selector.
 *
 * The selector of the internal links: the groups of the providers (LinkSelectorProviderInterface, the highest
 * priority first; a group replaces the groups with the same id of the providers of lower priority), the items of a
 * group from the provider that gives it, and the description of a stored key (the first provider that knows it). An
 * item whose key is not the key of an internal link (a target with link: true, LinkFactory::targetKey()) is dropped.
 *
 * The groups are read once by request (kept until kernel.reset), never at construction.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class LinkSelector implements ResetInterface
{
  /**
   * The groups and the provider of each one, by id (null: not read yet).
   *
   * @var array<string, array{group: LinkSelectorGroup, provider: LinkSelectorProviderInterface}>|null
   */
  private ?array $groups = null;

  /**
   * LinkSelector constructor
   *
   * @param iterable<LinkSelectorProviderInterface> $providers   the highest priority first
   * @param LinkFactory                             $linkFactory
   */
  public function __construct(
    private readonly iterable $providers,
    private readonly LinkFactory $linkFactory,
  ) {
  }

  /**
   * groups
   * The groups of the selector, by priority (the highest first), then in the order of their providers.
   *
   * @return list<LinkSelectorGroup>
   */
  public function groups(): array
  {
    $groups = array_column($this->groupsById(), 'group');
    // Stable: the groups of the same priority keep the order of their providers
    usort($groups, static fn (LinkSelectorGroup $a, LinkSelectorGroup $b): int => $b->priority <=> $a->priority);

    return $groups;
  }

  /**
   * items
   * The items of a group (its first level, the children of an item, or a search), from the provider that gives it;
   * none for an unknown group.
   *
   * @param string      $group
   * @param string|null $parent key of the item whose children are asked
   * @param string|null $search
   *
   * @return list<LinkSelectorItem>
   */
  public function items(string $group, ?string $parent = null, ?string $search = null): array
  {
    $provider = $this->groupsById()[$group]['provider'] ?? null;
    if (null === $provider)
    {
      return [];
    }
    $search = null !== $search ? trim($search) : null;
    $items = [];
    foreach ($provider->items($group, $parent, '' !== $search ? $search : null) as $item)
    {
      if ($this->isLink($item->key))
      {
        $items[] = $item;
      }
    }

    return $items;
  }

  /**
   * describe
   * The item of a stored key, from the first provider that knows it (the highest priority first); null when no
   * provider knows it or it is not the key of an internal link.
   *
   * @param string|null $key
   *
   * @return LinkSelectorItem|null
   */
  public function describe(?string $key): ?LinkSelectorItem
  {
    if (null === $key || !$this->isLink($key))
    {
      return null;
    }
    foreach ($this->providers as $provider)
    {
      $item = $provider->describe($key);
      if (null !== $item && $item->key === $key)
      {
        return $item;
      }
    }

    return null;
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->groups = null;
  }

  /**
   * groupsById
   * The first group of each id, the providers in the order of their priority.
   *
   * @return array<string, array{group: LinkSelectorGroup, provider: LinkSelectorProviderInterface}>
   */
  private function groupsById(): array
  {
    if (null !== $this->groups)
    {
      return $this->groups;
    }
    $groups = [];
    foreach ($this->providers as $provider)
    {
      foreach ($provider->groups() as $group)
      {
        $groups[$group->id] ??= ['group' => $group, 'provider' => $provider];
      }
    }

    return $this->groups = $groups;
  }

  /**
   * isLink
   *
   * @param string $key
   *
   * @return bool
   */
  private function isLink(string $key): bool
  {
    return $this->linkFactory->targetKey($key) === $key;
  }
}
