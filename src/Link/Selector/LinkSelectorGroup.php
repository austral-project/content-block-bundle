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

/**
 * Austral Link Selector Group.
 *
 * A group of the selector of the internal links (left column): a site, a type of content… The groups are sorted by
 * priority (the highest first), then in the order of their providers.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class LinkSelectorGroup implements \JsonSerializable
{
  /**
   * LinkSelectorGroup constructor
   *
   * @param string      $id          id of the group, unique in the selector (a provider with a higher priority replaces a group with the same id)
   * @param string      $label       label shown, already translated
   * @param string|null $description second line (the host of a site…)
   * @param int         $priority    order of the groups, the highest first
   */
  public function __construct(
    public string $id,
    public string $label,
    public ?string $description = null,
    public int $priority = 0,
  ) {
  }

  /**
   * {@inheritDoc}
   *
   * @return array{id: string, label: string, description: string|null}
   */
  public function jsonSerialize(): array
  {
    return ['id' => $this->id, 'label' => $this->label, 'description' => $this->description];
  }
}
