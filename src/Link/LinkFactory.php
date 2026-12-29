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

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Field\Type\PhoneType;
use Austral\ContentBlockBundle\Media\ImageUrlGenerator;
use Austral\ContentBlockBundle\Target\ContentBlockTargets;
use Austral\ContentBlockBundle\Value\Link;
use Psr\Log\LoggerInterface;

/**
 * Austral Link Factory.
 *
 * Builds the Link of a value from its columns link_* and its data (target, title, anchor). The type is checked
 * against the closed list of Link::TYPES: an unknown type gives no link. The URLs are checked when the tree is built:
 * an external URL is http(s), protocol relative, a path or an anchor (never javascript:, data:…), an internal link
 * keeps the key of its entity, stored unsigned ("<classname>:<id>"), and becomes a signed placeholder with the short
 * classname of the target ("<short classname>:<id>", LinkSigner) resolved at render, only when its class is a target
 * with link: true (ContentBlockTarget); otherwise it has no URL. The signature is never stored: the database keeps the
 * unsigned keys (link_entity_key, "#INTERNAL_LINK_<key>#" in the wysiwyg texts, signed by signText()).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class LinkFactory
{
  /**
   * Pattern of an anchor (id attribute).
   */
  public const string ANCHOR_PATTERN = '/^[A-Za-z][A-Za-z0-9_:.-]{0,127}\z/';

  /**
   * Pattern of an international phone number (E.164): "+" then 2 to 15 digits, the first one not 0.
   */
  public const string PHONE_FULL_PATTERN = '/^\+[1-9]\d{1,14}\z/';

  /**
   * LinkFactory constructor
   *
   * @param ImageUrlGenerator    $imageUrlGenerator URLs of the files of entity-file-bundle
   * @param LinkSigner           $linkSigner        signed placeholders of the internal links
   * @param ContentBlockTargets  $targets           entities that can be the target of an internal link
   * @param LoggerInterface|null $logger
   */
  public function __construct(
    private readonly ImageUrlGenerator $imageUrlGenerator,
    private readonly LinkSigner $linkSigner,
    private readonly ContentBlockTargets $targets,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * fromValue
   * The link of a value (field "button"), null without link type or with a type out of the closed list.
   *
   * @param ComponentValueInterface $value
   * @param string|null             $label text of the link, the content of the value by default
   *
   * @return Link|null
   */
  public function fromValue(ComponentValueInterface $value, ?string $label = null): ?Link
  {
    $type = $value->getLinkType();
    if (null === $type || !\in_array($type, Link::TYPES, true))
    {
      return null;
    }
    $label ??= $this->nonEmpty($value->getContent());
    $entityKey = null;
    $url = match ($type)
    {
      Link::TYPE_INTERNAL => null !== ($entityKey = $this->targetKey($value->getLinkEntityKey())) ? $this->linkSigner->placeholder($entityKey) : null,
      Link::TYPE_EXTERNAL => self::externalUrl($value->getLinkUrl()),
      Link::TYPE_FILE => $this->imageUrlGenerator->file($value)?->url,
      Link::TYPE_PHONE => self::phoneLinkUrl($value->getLinkPhone(), $value->getDataValue(PhoneType::DATA_FULL)),
      default => self::emailUrl($value->getLinkEmail()),
    };
    $anchor = self::anchor($value->getDataValue('anchor'));
    if (null === $url && null === $anchor)
    {
      return null;
    }

    return new Link(
      type: $type,
      url: $url,
      label: $label,
      target: '_blank' === $value->getDataValue('target') ? '_blank' : null,
      title: $this->nonEmpty($value->getDataValue('title')),
      anchor: $anchor,
      entityKey: $entityKey,
      picto: $this->nonEmpty($value->getLinkPicto()),
    );
  }

  /**
   * targetKey
   * The key of an internal link stored unsigned ("<classname>:<id>", a namespace accepted) as the key of a placeholder: "<short classname of the target>:<id>". Null when the key is not valid or
   * its class is not a target with link: true; a key that is not valid is in the logs.
   *
   * @param string|null $entityKey
   *
   * @return string|null
   */
  public function targetKey(?string $entityKey): ?string
  {
    if (1 !== preg_match(Link::ENTITY_KEY_PATTERN, self::entityKey($entityKey) ?? '', $parts))
    {
      if ('' !== trim((string) $entityKey))
      {
        $this->logger?->warning('Content block: the internal link "{key}" is ignored, "<Class>:<id>" is expected.', ['key' => $entityKey]);
      }

      return null;
    }
    $target = $this->targets->forLink($parts[1]);

    return null !== $target ? "{$target->getShortName()}:{$parts[2]}" : null;
  }

  /**
   * placeholder
   * The signed placeholder of an internal link stored unsigned, null when its class is not a target with link: true.
   * Only for the keys read in stored values (fields, wysiwyg texts): never for another text.
   *
   * @param string $entityKey
   *
   * @return string|null
   */
  public function placeholder(string $entityKey): ?string
  {
    $key = $this->targetKey($entityKey);

    return null !== $key ? $this->linkSigner->placeholder($key) : null;
  }

  /**
   * signText
   * The unsigned placeholders of a stored wysiwyg text signed ("#" for a key that is not a link target). A placeholder
   * already signed (stored by mistake or forged, whatever the length of its id) is never trusted: it becomes "#".
   *
   * @param string $html
   *
   * @return string
   */
  public function signText(string $html): string
  {
    if (!str_contains($html, '#INTERNAL_LINK_'))
    {
      return $html;
    }

    // A placeholder already signed in a stored text is never trusted: it becomes "#" before the unsigned ones are signed
    $html = (string) preg_replace(Link::PLACEHOLDER_PATTERN, '#', $html);

    return (string) preg_replace_callback(Link::STORED_PLACEHOLDER_PATTERN, fn (array $match): string => $this->placeholder($match[1]) ?? '#', $html);
  }

  /**
   * entityKey
   * The key of an internal link "<classname>:<id>", null when it is not valid.
   *
   * @param string|null $entityKey
   *
   * @return string|null
   */
  public static function entityKey(?string $entityKey): ?string
  {
    $entityKey = trim((string) $entityKey);

    return 1 === preg_match(Link::ENTITY_KEY_PATTERN, $entityKey) ? $entityKey : null;
  }

  /**
   * externalUrl
   * An http(s) URL, a protocol relative URL (made https), a path, a query or an anchor of the site. A host without
   * scheme ("www.example.com/page") becomes https. Null for any other scheme (javascript:, data:, vbscript:…), for a
   * URL with a user or a password, a space, a quote, an angle bracket or a control character.
   *
   * @param string|null $url
   *
   * @return string|null
   */
  public static function externalUrl(?string $url): ?string
  {
    $url = trim((string) $url);
    if ('' === $url || 1 === preg_match('/[\s"\'`<>\\\\\x00-\x1F\x7F]/u', $url))
    {
      return null;
    }
    if (1 === preg_match('/^[\/?#]/', $url) && !str_starts_with($url, '//'))
    {
      return $url;
    }
    if (str_starts_with($url, '//'))
    {
      $url = 'https:'.$url;
    }
    elseif (1 !== preg_match('/^[a-z][a-z0-9+.-]*:/i', $url))
    {
      // No scheme: a host and its path ("www.example.com/page")
      $url = 'https://'.$url;
    }
    $parts = parse_url($url);
    if (!\is_array($parts) || !\in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
      || !isset($parts['host']) || isset($parts['user']) || isset($parts['pass']) || false === filter_var($url, \FILTER_VALIDATE_URL))
    {
      return null;
    }

    return $url;
  }

  /**
   * phoneUrl
   * "tel:" and the digits of the number (a leading "+" kept), null without digit.
   *
   * @param string|null $phone
   *
   * @return string|null
   */
  public static function phoneUrl(?string $phone): ?string
  {
    $phone = trim((string) $phone);
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if ('' === $digits || \strlen($digits) > 20)
    {
      return null;
    }

    return 'tel:'.(str_starts_with($phone, '+') ? '+' : '').$digits;
  }

  /**
   * phoneLinkUrl
   * "tel:" and the international number (E.164, data "phoneFull" of the PhoneField of the editor) when it is the number
   * typed: its digits end with the digits of the number typed, without its leading zeros (a number edited without the
   * phone script keeps an old international number, which is then ignored). Otherwise the number typed (phoneUrl()).
   * Null without number typed.
   *
   * @param string|null $phone     number typed (column link_phone)
   * @param mixed       $fullPhone international number (data of the value)
   *
   * @return string|null
   */
  public static function phoneLinkUrl(?string $phone, mixed $fullPhone): ?string
  {
    $url = self::phoneUrl($phone);
    if (null === $url || !\is_string($fullPhone) || 1 !== preg_match(self::PHONE_FULL_PATTERN, $fullPhone = trim($fullPhone)))
    {
      return $url;
    }
    $national = ltrim(substr($url, \strlen('tel:')), '+0');

    return '' !== $national && str_ends_with($fullPhone, $national) ? 'tel:'.$fullPhone : $url;
  }

  /**
   * emailUrl
   * "mailto:" and a valid email address, null otherwise.
   *
   * @param string|null $email
   *
   * @return string|null
   */
  public static function emailUrl(?string $email): ?string
  {
    $email = trim((string) $email);

    return '' !== $email && false !== filter_var($email, \FILTER_VALIDATE_EMAIL) ? 'mailto:'.$email : null;
  }

  /**
   * anchor
   * An anchor without "#", null when it is not a valid id.
   *
   * @param mixed $anchor
   *
   * @return string|null
   */
  public static function anchor(mixed $anchor): ?string
  {
    $anchor = \is_string($anchor) ? ltrim(trim($anchor), '#') : '';

    return 1 === preg_match(self::ANCHOR_PATTERN, $anchor) ? $anchor : null;
  }

  /**
   * nonEmpty
   *
   * @param mixed $value
   *
   * @return string|null
   */
  private function nonEmpty(mixed $value): ?string
  {
    if (!\is_scalar($value) || \is_bool($value))
    {
      return null;
    }
    $value = trim((string) $value);

    return '' === $value ? null : $value;
  }
}
