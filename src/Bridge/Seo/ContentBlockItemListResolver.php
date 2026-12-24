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

namespace Austral\ContentBlockBundle\Bridge\Seo;

use Austral\SeoBundle\JsonLd\JsonLdContext;
use Austral\SeoBundle\JsonLd\Mapping\ItemListResolverInterface;

/**
 * Austral Content Block Item List Resolver (bridge of seo-bundle).
 *
 * The objects listed by a page for its JSON-LD (ItemList of seo-bundle), read in the content blocks of the object of
 * the page before it is rendered (ContentBlockJsonLdReader), in the language of the context of the URL of the page
 * (UrlContext::$language), in the order of the page, at most $limit:
 * - the objects chosen in the fields "object" / "objects" whose role JSON-LD is "list of objects" (set on the fields
 *   of the components in the admin);
 * - the objects given, without rendering, by the data provider of a dynamic block when it implements the optional
 *   contract ItemListDataProviderInterface, asked for the limit left after the objects already read (a data provider
 *   that does not implement it is ignored).
 * Null when the page has no object or when its blocks list no object (no such block, or such blocks left empty):
 * seo-bundle then uses the next resolver or the source of list set on the mapping in the admin.
 *
 * The blocks read are the ones of the areas of the page, with the libraries placed in them; a library called by
 * austral_library() in a Twig template (a layout, the template of a block) is not read.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ContentBlockItemListResolver implements ItemListResolverInterface
{
  /**
   * ContentBlockItemListResolver constructor
   *
   * @param ContentBlockJsonLdReader $reader
   */
  public function __construct(private readonly ContentBlockJsonLdReader $reader)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function resolve(JsonLdContext $context, int $limit): ?iterable
  {
    $object = $context->getObject();

    return null !== $object && $limit > 0 ? $this->reader->objects($object, $context->urlContext->language, $limit) : null;
  }
}
