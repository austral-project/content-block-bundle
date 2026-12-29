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
 * Austral Link Value.
 *
 * A link of a block, its type from the closed list internal, external, file, phone, email. An internal link keeps the
 * key of the linked entity ("<classname>:<id>", a target with link: true) and its url is the SIGNED placeholder
 * "#INTERNAL_LINK_<key>_<signature>#" (LinkSigner): the template prints it and the renderer replaces it in the final
 * HTML or JSON (LinkPlaceholderResolver::replace()), so that the HTML of a block can be kept in cache with its
 * placeholders. An internal link that cannot be resolved there becomes "#". A navigation resolves its links in the
 * tree instead (url, default label, isCurrent): it is never cached.
 *
 * The key of a placeholder is "<short classname of the target>:<id>" (never a "\\": it survives the JSON encoding).
 * Stored values keep UNSIGNED keys (link_entity_key, "#INTERNAL_LINK_<key>#" in a wysiwyg text): they are signed when
 * the tree is built (LinkFactory), so that rotating kernel.secret or copying a database never breaks a link. Only the
 * default "html" escape of Twig keeps a placeholder intact in a template (not url_encode, nor the js / url
 * strategies).
 *
 * Templates: {% if link.href %}<a href="{{ link.href }}"{% if link.target %} target="{{ link.target }}" rel="{{ link.rel }}"{% endif %}>{{ link.label }}</a>{% endif %}
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Link implements \JsonSerializable
{
  /**
   * Link to an entity of the application (a target with link: true).
   */
  public const string TYPE_INTERNAL = 'internal';

  /**
   * Link to an URL.
   */
  public const string TYPE_EXTERNAL = 'external';

  /**
   * Link to the file of the value.
   */
  public const string TYPE_FILE = 'file';

  /**
   * Link "tel:".
   */
  public const string TYPE_PHONE = 'phone';

  /**
   * Link "mailto:".
   */
  public const string TYPE_EMAIL = 'email';

  /**
   * The closed list of the link types: any other type is never rendered as a link.
   */
  public const array TYPES = [self::TYPE_INTERNAL, self::TYPE_EXTERNAL, self::TYPE_FILE, self::TYPE_PHONE, self::TYPE_EMAIL];

  /**
   * Pattern of the key of an internal link: "<classname>:<id>".
   */
  public const string ENTITY_KEY_PATTERN = '/^([A-Za-z][A-Za-z0-9_]*(?:\\\\[A-Za-z][A-Za-z0-9_]*)*):([A-Za-z0-9_-]{1,64})\z/';

  /**
   * Pattern of the key of a placeholder: "<short classname>:<id>", without namespace.
   */
  public const string PLACEHOLDER_KEY_PATTERN = '/^([A-Za-z][A-Za-z0-9_]*):([A-Za-z0-9_-]{1,64})\z/';

  /**
   * Pattern of a signed placeholder of an internal link (key, signature) in the tree and in a rendered text.
   */
  public const string PLACEHOLDER_PATTERN = '/#INTERNAL_LINK_([A-Za-z][A-Za-z0-9_]*:[A-Za-z0-9_-]{1,64})_([a-f0-9]{32})#/';

  /**
   * Pattern of an unsigned placeholder stored in a wysiwyg text ("#INTERNAL_LINK_<classname>:<id>#"): the key,
   * signed when the tree is built (WysiwygType). A key with "::" is found too, not to stay in the page: it is not valid
   * (LinkFactory::targetKey()) and becomes "#".
   */
  public const string STORED_PLACEHOLDER_PATTERN = '/#INTERNAL_LINK_([A-Za-z][A-Za-z0-9_]*(?:\\\\[A-Za-z][A-Za-z0-9_]*)*::?[A-Za-z0-9_-]{1,64})#/';

  /**
   * Link constructor
   *
   * @param string      $type      one of TYPES
   * @param string|null $url       URL, placeholder of an internal link not resolved yet, null when there is no URL
   * @param string|null $label     text of the link
   * @param string|null $target    "_blank" or null
   * @param string|null $title     title attribute
   * @param string|null $anchor    fragment added to the URL, without "#"
   * @param string|null $entityKey key of the linked entity of an internal link
   * @param string|null $picto     keyname of the picto of the link (graphic-items-bundle)
   * @param bool        $isCurrent the link targets the current page (navigation)
   */
  public function __construct(
    public string $type,
    public ?string $url,
    public ?string $label = null,
    public ?string $target = null,
    public ?string $title = null,
    public ?string $anchor = null,
    public ?string $entityKey = null,
    public ?string $picto = null,
    public bool $isCurrent = false,
  ) {
  }

  /**
   * getHref
   * URL of the link with its anchor (an internal link: its signed placeholder, replaced in the final output), null
   * when the link has no URL.
   *
   * @return string|null
   */
  public function getHref(): ?string
  {
    if (null === $this->url || '' === $this->url)
    {
      // An external link reduced to an anchor of the page
      return self::TYPE_EXTERNAL === $this->type && null !== $this->anchor ? '#'.$this->anchor : null;
    }

    if (null === $this->anchor || (str_contains($this->url, '#') && !$this->isPlaceholder()))
    {
      return $this->url;
    }

    // The placeholder ends with "#": "#INTERNAL_LINK_…#" + "#anchor" becomes "<url>#anchor" once replaced
    return "{$this->url}#{$this->anchor}";
  }

  /**
   * getRel
   * rel attribute of a link opened in a new window.
   *
   * @return string|null
   */
  public function getRel(): ?string
  {
    return '_blank' === $this->target ? 'noopener noreferrer' : null;
  }

  /**
   * isInternal
   *
   * @return bool
   */
  public function isInternal(): bool
  {
    return self::TYPE_INTERNAL === $this->type;
  }

  /**
   * isPlaceholder
   * Whether the url is still the signed placeholder of an internal link (not resolved in the tree).
   *
   * @return bool
   */
  public function isPlaceholder(): bool
  {
    return null !== $this->url && 1 === preg_match(self::PLACEHOLDER_PATTERN, $this->url);
  }

  /**
   * withResolution
   * The link with its URL resolved (null when it cannot be resolved), its default label and its current state.
   *
   * @param string|null $url
   * @param string|null $label     label used when the link has none
   * @param bool        $isCurrent
   *
   * @return self
   */
  public function withResolution(?string $url, ?string $label, bool $isCurrent): self
  {
    return new self(
      type: $this->type,
      url: $url,
      label: null !== $this->label && '' !== $this->label ? $this->label : $label,
      target: $this->target,
      title: $this->title,
      anchor: $this->anchor,
      entityKey: $this->entityKey,
      picto: $this->picto,
      isCurrent: $isCurrent,
    );
  }

  /**
   * {@inheritDoc}
   *
   * @return array<string, mixed>
   */
  public function jsonSerialize(): array
  {
    return [
      'type' => $this->type,
      'href' => $this->getHref(),
      'label' => $this->label,
      'target' => $this->target,
      'title' => $this->title,
      'picto' => $this->picto,
      'isCurrent' => $this->isCurrent,
    ];
  }
}
