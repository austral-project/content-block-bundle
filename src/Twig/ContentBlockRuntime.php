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

namespace Austral\ContentBlockBundle\Twig;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Html\WysiwygSanitizer;
use Austral\ContentBlockBundle\Link\LinkPlaceholderResolver;
use Austral\ContentBlockBundle\Media\ImageUrlGenerator;
use Austral\ContentBlockBundle\Object\ObjectResolver;
use Austral\ContentBlockBundle\Render\ContentBlockRenderer;
use Austral\ContentBlockBundle\Value\Image;
use Austral\ContentBlockBundle\Value\ObjectRef;
use Austral\ContentBlockBundle\Value\RichText;
use Austral\Contracts\Entity\EntityInterface;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * Austral ContentBlock Twig Runtime.
 *
 * The work of the functions and the filter of ContentBlockExtension.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ContentBlockRuntime implements RuntimeExtensionInterface
{
  /**
   * ContentBlockRuntime constructor
   *
   * @param ContentBlockRenderer    $renderer
   * @param WysiwygSanitizer        $wysiwygSanitizer
   * @param LinkPlaceholderResolver $linkResolver
   * @param ImageUrlGenerator       $imageUrlGenerator
   * @param ObjectResolver          $objectResolver
   */
  public function __construct(
    private readonly ContentBlockRenderer $renderer,
    private readonly WysiwygSanitizer $wysiwygSanitizer,
    private readonly LinkPlaceholderResolver $linkResolver,
    private readonly ImageUrlGenerator $imageUrlGenerator,
    private readonly ObjectResolver $objectResolver,
  ) {
  }

  /**
   * renderObject
   * austral_content_block(object, area = 'master', options = {}): nothing when the object is null.
   *
   * @param object|null          $object
   * @param string               $area
   * @param array<string, mixed> $options channel, locale, extra
   *
   * @return string
   */
  public function renderObject(?object $object, string $area = ComponentsInterface::DEFAULT_AREA, array $options = []): string
  {
    return null !== $object ? $this->renderer->renderObject($object, $area, $options) : '';
  }

  /**
   * renderLibrary
   * austral_library(keyname, options = {})
   *
   * @param string               $keyname
   * @param array<string, mixed> $options channel, locale, extra
   *
   * @return string
   */
  public function renderLibrary(string $keyname, array $options = []): string
  {
    return $this->renderer->renderLibrary($keyname, $options);
  }

  /**
   * renderNavigation
   * austral_navigation(keyname, options = {})
   *
   * @param string               $keyname
   * @param array<string, mixed> $options channel, locale, extra
   *
   * @return string
   */
  public function renderNavigation(string $keyname, array $options = []): string
  {
    return $this->renderer->renderNavigation($keyname, $options);
  }

  /**
   * wysiwyg
   * |austral_content_block_wysiwyg: a wysiwyg text cleaned, its signed internal links resolved (a RichText of the
   * tree); the unsigned placeholders of a string given by the template stay text.
   *
   * @param RichText|string|null $html
   *
   * @return string
   */
  public function wysiwyg(RichText|string|null $html): string
  {
    return $this->linkResolver->replace($this->wysiwygSanitizer->sanitize($html));
  }

  /**
   * imageUrl
   * austral_content_block_image_url(image, type = 'original', mode = 'resize', width = null, height = null)
   *
   * @param Image|null $image
   * @param string     $type
   * @param string     $mode
   * @param int|null   $width
   * @param int|null   $height
   *
   * @return string|null null without image
   */
  public function imageUrl(?Image $image, string $type = 'original', string $mode = 'resize', ?int $width = null, ?int $height = null): ?string
  {
    return null !== $image ? $this->imageUrlGenerator->url($image, $type, $mode, $width, $height) : null;
  }

  /**
   * object
   * austral_content_block_object(reference): the entity of a field "object".
   *
   * @param ObjectRef|null $reference
   *
   * @return EntityInterface<object>|null
   */
  public function object(?ObjectRef $reference): ?EntityInterface
  {
    return $this->objectResolver->resolve($reference);
  }

  /**
   * objects
   * austral_content_block_objects(references): the entities of a field "objects", in their order.
   *
   * @param iterable<mixed>|null $references
   *
   * @return list<EntityInterface<object>>
   */
  public function objects(?iterable $references): array
  {
    return null !== $references ? $this->objectResolver->resolveAll($references) : [];
  }
}
