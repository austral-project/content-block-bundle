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

namespace Austral\ContentBlockBundle\Html;

use Austral\ContentBlockBundle\Value\RichText;
use Austral\EntityBundle\Sanitizer\AustralHtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/**
 * Austral Wysiwyg Sanitizer.
 *
 * Cleans the HTML of the wysiwyg fields when it is saved (WysiwygType::normalize(), called by the admin) and when it is
 * rendered (symfony/html-sanitizer): the render does not trust the database. By default the rules are the ones
 * of the rule "html" of entity-bundle (AustralHtmlSanitizer); austral_content_block.wysiwyg.sanitizer gives the id of
 * another sanitizer (for example one of framework.html_sanitizer.sanitizers).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class WysiwygSanitizer
{
  /**
   * @var HtmlSanitizerInterface
   */
  private readonly HtmlSanitizerInterface $sanitizer;

  /**
   * WysiwygSanitizer constructor
   *
   * @param HtmlSanitizerInterface|null $sanitizer null: the rules of the rule "html" of entity-bundle
   */
  public function __construct(?HtmlSanitizerInterface $sanitizer = null)
  {
    $this->sanitizer = $sanitizer ?? new AustralHtmlSanitizer()->getSanitizer();
  }

  /**
   * sanitize
   *
   * @param RichText|string|null $html
   *
   * @return string
   */
  public function sanitize(RichText|string|null $html): string
  {
    $html = $html instanceof RichText ? $html->getUnsafeHtml() : (string) $html;

    return '' === trim($html) ? '' : $this->sanitizer->sanitize($html);
  }
}
