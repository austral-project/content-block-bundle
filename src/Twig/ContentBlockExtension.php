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

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Austral ContentBlock Twig Extension.
 *
 * Functions (their work is done by ContentBlockRuntime, created only when a template uses them):
 *
 *   {{ austral_content_block(page) }}                       blocks of the area "master" of an object
 *   {{ austral_content_block(page, 'description', {channel: 'email', extra: {recipient: user}}) }}
 *   {{ austral_library('footer') }}                         a library by its keyname
 *   {{ austral_navigation('header') }}                      a navigation by its keyname (current link marked)
 *   {{ austral_content_block_image_url(values.image, 'original', 'resize', 800) }}
 *   {% set service = austral_content_block_object(values.service) %}
 *   {% for member in austral_content_block_objects(values.members) %}…{% endfor %}
 *
 * Filter: {{ values.text|austral_content_block_wysiwyg }} prints a wysiwyg text cleaned by the HTML sanitizer.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ContentBlockExtension extends AbstractExtension
{
  /**
   * {@inheritDoc}
   */
  public function getFunctions(): array
  {
    return [
      new TwigFunction('austral_content_block', [ContentBlockRuntime::class, 'renderObject'], ['is_safe' => ['html']]),
      new TwigFunction('austral_library', [ContentBlockRuntime::class, 'renderLibrary'], ['is_safe' => ['html']]),
      new TwigFunction('austral_navigation', [ContentBlockRuntime::class, 'renderNavigation'], ['is_safe' => ['html']]),
      new TwigFunction('austral_content_block_image_url', [ContentBlockRuntime::class, 'imageUrl']),
      new TwigFunction('austral_content_block_object', [ContentBlockRuntime::class, 'object']),
      new TwigFunction('austral_content_block_objects', [ContentBlockRuntime::class, 'objects']),
    ];
  }

  /**
   * {@inheritDoc}
   */
  public function getFilters(): array
  {
    return [
      new TwigFilter('austral_content_block_wysiwyg', [ContentBlockRuntime::class, 'wysiwyg'], ['is_safe' => ['html']]),
    ];
  }
}
