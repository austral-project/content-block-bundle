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
 * Austral RichText Value.
 *
 * The HTML of a wysiwyg field as stored (its internal links signed by WysiwygType), NOT cleaned: it is private, so
 * that a template cannot print it by mistake.
 * The template prints it with the filter austral_content_block_wysiwyg, which cleans it with the HTML sanitizer of
 * the bundle (WysiwygSanitizer) and replaces the signed placeholders of the internal links. The JSON channels receive
 * the cleaned HTML.
 *
 *   {{ values.text|austral_content_block_wysiwyg }}
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class RichText
{
  /**
   * RichText constructor
   *
   * @param string $html HTML as stored, not cleaned
   */
  public function __construct(private string $html)
  {
  }

  /**
   * getUnsafeHtml
   * The HTML as stored, NOT cleaned: only for the sanitizer (WysiwygSanitizer), never printed as is.
   *
   * @return string
   */
  public function getUnsafeHtml(): string
  {
    return $this->html;
  }
}
