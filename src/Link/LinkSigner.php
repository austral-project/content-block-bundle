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

namespace Austral\ContentBlockBundle\Link;

use Austral\ContentBlockBundle\Value\Link;

/**
 * Austral Link Signer.
 *
 * Signs the placeholders of the internal links: "#INTERNAL_LINK_<classname>:<id>_<signature>#", the signature an
 * HMAC-SHA256 of the key with kernel.secret (32 hexadecimal characters). Only a signed placeholder is resolved at
 * render (LinkPlaceholderResolver::replace()): a placeholder written by a visitor or an editor in a text, or produced
 * by a data provider, stays plain text. The wysiwyg links of the admin (lot 4) use placeholder().
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class LinkSigner
{
  /**
   * Length of the signature (hexadecimal characters).
   */
  public const int SIGNATURE_LENGTH = 32;

  /**
   * LinkSigner constructor
   *
   * @param string $secret kernel.secret
   */
  public function __construct(#[\SensitiveParameter] private readonly string $secret)
  {
  }

  /**
   * sign
   *
   * @param string $entityKey "<classname>:<id>"
   *
   * @return string
   */
  public function sign(string $entityKey): string
  {
    return substr(hash_hmac('sha256', 'austral_content_block.link|'.$entityKey, $this->secret), 0, self::SIGNATURE_LENGTH);
  }

  /**
   * placeholder
   * The signed placeholder of the key of an internal link, null when the key is not valid (a namespace is refused:
   * LinkFactory gives the short classname of the target). Only for a key read in a stored value.
   *
   * @param string $entityKey "<short classname>:<id>"
   *
   * @return string|null
   */
  public function placeholder(string $entityKey): ?string
  {
    return 1 === preg_match(Link::PLACEHOLDER_KEY_PATTERN, $entityKey) ? "#INTERNAL_LINK_{$entityKey}_{$this->sign($entityKey)}#" : null;
  }

  /**
   * verify
   * Whether the signature of a placeholder is the one of its key.
   *
   * @param string $entityKey
   * @param string $signature
   *
   * @return bool
   */
  public function verify(string $entityKey, string $signature): bool
  {
    return hash_equals($this->sign($entityKey), $signature);
  }
}
