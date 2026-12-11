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

use Austral\ContentBlockBundle\Object\ObjectResolver;
use Austral\ContentBlockBundle\Target\ContentBlockTargets;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\ContentBlockBundle\Value\Link;
use Austral\Contracts\Link\LinkResolverInterface;
use Austral\Contracts\Link\ResolvedLink;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Link Placeholder Resolver.
 *
 * Resolves at render the internal links, kept in the tree and in the rendered HTML as SIGNED placeholders
 * "#INTERNAL_LINK_<classname>:<id>_<signature>#" (LinkSigner), so that the tree and the HTML of a block can be cached
 * with them (lot 3):
 * - replace(): in the final HTML or JSON, only the placeholders whose signature is valid are replaced (by the URL, or
 *   "#" when it cannot be resolved); a forged placeholder (written in a text, given by a data provider) stays text;
 * - a key is resolved through the LinkResolverInterface of contracts (seo-bundle) only when its class is a target with
 *   link: true (attribute ContentBlockTarget) and the entity is enabled (enabledProperty of the target): closed by
 *   default, nothing is resolved without the attribute or without link resolver;
 * - a navigation resolves its links in the tree (resolveBlock()): url, default label and isCurrent (the URL of the
 *   current request, path without query nor fragment). It is never cached.
 *
 * The resolutions are kept until the end of the request (reset()).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class LinkPlaceholderResolver implements ResetInterface
{
  /**
   * @var array<string, ResolvedLink|null> resolutions of the request by key
   */
  private array $resolved = [];

  /**
   * LinkPlaceholderResolver constructor
   *
   * @param RequestStack               $requestStack
   * @param LinkSigner                 $linkSigner
   * @param ContentBlockTargets        $targets
   * @param ObjectResolver             $objectResolver entities of the targets with an enabledProperty
   * @param LinkResolverInterface|null $linkResolver   null: the internal links are not resolved
   */
  public function __construct(
    private readonly RequestStack $requestStack,
    private readonly LinkSigner $linkSigner,
    private readonly ContentBlockTargets $targets,
    private readonly ObjectResolver $objectResolver,
    private readonly ?LinkResolverInterface $linkResolver = null,
  ) {
  }

  /**
   * resolveKey
   * The resolution of the key of an internal link, null when it cannot be resolved (class not a link target, entity
   * disabled or without public URL, no link resolver).
   *
   * @param string $entityKey "<classname>:<id>"
   *
   * @return ResolvedLink|null
   */
  public function resolveKey(string $entityKey): ?ResolvedLink
  {
    if (\array_key_exists($entityKey, $this->resolved))
    {
      return $this->resolved[$entityKey];
    }
    $resolved = null;
    $target = 1 === preg_match(Link::ENTITY_KEY_PATTERN, $entityKey, $parts) ? $this->targets->forLink($parts[1]) : null;
    if (null !== $this->linkResolver && null !== $target)
    {
      $resolved = $this->linkResolver->resolve($parts[1], $parts[2]);
      // The resolver gives a URL, never a script
      if (null !== $resolved && (null === $resolved->url || null === LinkFactory::externalUrl($resolved->url)))
      {
        $resolved = null;
      }
      if (null !== $resolved && null !== $target->enabledProperty)
      {
        $object = $resolved->object ?? $this->objectResolver->find($target, $parts[2]);
        $resolved = null !== $object && $target->isEnabled($object) ? $resolved : null;
      }
    }

    return $this->resolved[$entityKey] = $resolved;
  }

  /**
   * resolveLink
   *
   * @param Link $link
   * @param bool $withCurrent true to compute isCurrent (navigation)
   *
   * @return Link
   */
  public function resolveLink(Link $link, bool $withCurrent = false): Link
  {
    if (!$link->isInternal() && !$withCurrent)
    {
      return $link;
    }
    $url = $link->url;
    $label = null;
    if ($link->isInternal())
    {
      $resolved = null !== $link->entityKey ? $this->resolveKey($link->entityKey) : null;
      $url = $resolved?->url;
      $label = $resolved?->label;
    }

    return $link->withResolution($url, $label, $withCurrent && $this->isCurrent($url));
  }

  /**
   * resolveValues
   * The values with their links resolved (lists and groups included).
   *
   * @param array<array-key, mixed> $values
   * @param bool                    $withCurrent
   *
   * @return array<array-key, mixed>
   */
  public function resolveValues(array $values, bool $withCurrent = false): array
  {
    foreach ($values as $key => $value)
    {
      if ($value instanceof Link)
      {
        $values[$key] = $this->resolveLink($value, $withCurrent);
      }
      elseif (\is_array($value))
      {
        $values[$key] = $this->resolveValues($value, $withCurrent);
      }
    }

    return $values;
  }

  /**
   * resolveBlock
   * The block and the blocks it contains with their links resolved.
   *
   * @param Block $block
   * @param bool  $withCurrent
   *
   * @return Block
   */
  public function resolveBlock(Block $block, bool $withCurrent = false): Block
  {
    $slots = [];
    foreach ($block->slots as $slot => $blocks)
    {
      $slots[$slot] = array_map(fn (Block $child): Block => $this->resolveBlock($child, $withCurrent), $blocks);
    }

    return $block->with(
      values: $this->resolveValues($block->values, $withCurrent),
      blocks: array_map(fn (Block $child): Block => $this->resolveBlock($child, $withCurrent), $block->blocks),
      slots: $slots,
    );
  }

  /**
   * replace
   * The signed placeholders of a text (final HTML or JSON of a render, wysiwyg) replaced by the URLs of their entities
   * ("#" when it cannot be resolved), escaped for an HTML attribute or for a JSON string. A placeholder whose signature
   * is not valid is left as it is (text, never a link).
   *
   * @param string $text
   * @param bool   $json true for a JSON text
   *
   * @return string
   */
  public function replace(string $text, bool $json = false): string
  {
    if (!str_contains($text, '#INTERNAL_LINK_'))
    {
      return $text;
    }

    return (string) preg_replace_callback(Link::PLACEHOLDER_PATTERN, function (array $match) use ($json): string {
      if (!$this->linkSigner->verify($match[1], $match[2]))
      {
        return $match[0];
      }
      $url = $this->resolveKey($match[1])->url ?? '#';

      return $json ? substr((string) json_encode($url, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_APOS | \JSON_HEX_QUOT), 1, -1) : htmlspecialchars($url, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }, $text);
  }

  /**
   * isCurrent
   * Whether a URL is the one of the current request (its path).
   *
   * @param string|null $url
   *
   * @return bool
   */
  public function isCurrent(?string $url): bool
  {
    $request = $this->requestStack->getMainRequest();
    if (null === $request || null === $url || '' === $url || str_starts_with($url, '#'))
    {
      return false;
    }
    $parts = parse_url($url);
    if (!\is_array($parts) || (isset($parts['host']) && strtolower($parts['host']) !== strtolower($request->getHost())))
    {
      return false;
    }
    $path = rtrim($parts['path'] ?? '/', '/');

    return $path === rtrim($request->getBaseUrl().$request->getPathInfo(), '/');
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->resolved = [];
  }
}
