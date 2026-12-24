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

use Austral\SeoBundle\JsonLd\Catalog\AbstractJsonLdType;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdProperty;
use Austral\SeoBundle\JsonLd\Catalog\JsonLdTypeGroup;
use Austral\SeoBundle\JsonLd\Catalog\PropertyType;
use Austral\SeoBundle\JsonLd\Mapping\BuildContext;
use Austral\SeoBundle\JsonLd\Mapping\ListSource;

/**
 * Austral Content Block Faq Page Type (bridge of seo-bundle).
 *
 * FAQPage (schema.org) built from the content blocks of the page, a type of the catalog of seo-bundle (key
 * content_block_faq_page, group "read by Bing and the AI engines"): its mainEntity is automatic, a Question by
 * question of the blocks of the object of the page whose fields have the roles JSON-LD "question" and "answer" of a
 * FAQ (set on the fields of the components in the admin, ContentBlockJsonLdReader), in the order of the page, its
 * answer in acceptedAnswer. The texts are written without HTML, their white spaces reduced (PropertyType::Text); a
 * question already written is not repeated; ListSource::MAX_LIMIT questions at most. Nothing without question: the
 * FAQPage is not written. Disabled like the other types: austral_seo.json_ld.types: { content_block_faq_page: false }.
 * The blocks read are the ones of the areas of the page, in the language of the context of its URL, with the
 * libraries placed in them; a library called by austral_library() in a Twig template (a layout, the template of a
 * block) is not read.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ContentBlockFaqPageType extends AbstractJsonLdType
{
  /**
   * ContentBlockFaqPageType constructor
   *
   * @param ContentBlockJsonLdReader $reader
   */
  public function __construct(private readonly ContentBlockJsonLdReader $reader)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function getKey(): string
  {
    return 'content_block_faq_page';
  }

  /**
   * {@inheritDoc}
   */
  public function getSchemaType(): string
  {
    return 'FAQPage';
  }

  /**
   * {@inheritDoc}
   */
  public function getGroup(): JsonLdTypeGroup
  {
    return JsonLdTypeGroup::Ai;
  }

  /**
   * {@inheritDoc}
   */
  public function automaticValue(JsonLdProperty $property, BuildContext $context): mixed
  {
    $page = $context->getPage();
    $object = $page->getObject();
    if ('mainEntity' !== $property->name || null === $object)
    {
      return null;
    }
    $questions = [];
    foreach ($this->reader->questions($object, $page->urlContext->language, ListSource::MAX_LIMIT) as $row)
    {
      $question = PropertyType::Text->normalize($row['question']);
      $answer = PropertyType::Text->normalize($row['answer']);
      if (!\is_string($question) || !\is_string($answer) || isset($questions[$question]))
      {
        continue;
      }
      $questions[$question] = [
        '@type' => 'Question',
        'name' => $question,
        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $answer],
      ];
    }

    return [] !== $questions ? array_values($questions) : null;
  }

  /**
   * {@inheritDoc}
   */
  protected function properties(): array
  {
    return [
      JsonLdProperty::automatic('mainEntity', PropertyType::List, required: true),
    ];
  }
}
