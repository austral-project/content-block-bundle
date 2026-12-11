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

namespace Austral\ContentBlockBundle\Value;

/**
 * Austral Embed Value.
 *
 * A page embedded in an iframe by its URL, on a host of austral_content_block.embed.allowed_hosts (checked when the
 * tree is built). Never raw HTML.
 *
 *   <iframe src="{{ embed.url }}" title="{{ embed.title }}" loading="lazy"></iframe>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Embed implements \JsonSerializable
{
  /**
   * Embed constructor
   *
   * @param string      $url
   * @param string      $host
   * @param string|null $title title of the iframe (accessibility)
   * @param string|null $ratio value of the style axis "ratio" given by the field
   */
  public function __construct(
    public string $url,
    public string $host,
    public ?string $title = null,
    public ?string $ratio = null,
  ) {
  }

  /**
   * {@inheritDoc}
   *
   * @return array<string, string|null>
   */
  public function jsonSerialize(): array
  {
    return ['url' => $this->url, 'host' => $this->host, 'title' => $this->title, 'ratio' => $this->ratio];
  }
}
