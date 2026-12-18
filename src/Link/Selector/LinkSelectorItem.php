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
 * Austral Link Selector Item.
 *
 * An item of the selector of the internal links (right column): its key is the key of the internal link stored in the
 * value, "<short classname of a target with link: true>:<id>".
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class LinkSelectorItem implements \JsonSerializable
{
  /**
   * LinkSelectorItem constructor
   *
   * @param string      $key         key of the internal link
   * @param string      $label       label shown
   * @param string|null $url         URL shown under the label (a page of a site), null when unknown
   * @param bool        $hasChildren children asked to the provider when the item is opened (a tree of pages)
   * @param bool        $enabled     false: shown, not selectable (a page offline that has children online…)
   */
  public function __construct(
    public string $key,
    public string $label,
    public ?string $url = null,
    public bool $hasChildren = false,
    public bool $enabled = true,
  ) {
  }

  /**
   * {@inheritDoc}
   *
   * @return array{key: string, label: string, url: string|null, hasChildren: bool, enabled: bool}
   */
  public function jsonSerialize(): array
  {
    return ['key' => $this->key, 'label' => $this->label, 'url' => $this->url, 'hasChildren' => $this->hasChildren, 'enabled' => $this->enabled];
  }
}
