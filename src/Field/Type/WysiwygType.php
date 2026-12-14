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

namespace Austral\ContentBlockBundle\Field\Type;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Field\AbstractFieldType;
use Austral\ContentBlockBundle\Field\FieldContext;
use Austral\ContentBlockBundle\Html\WysiwygSanitizer;
use Austral\ContentBlockBundle\Link\LinkFactory;
use Austral\ContentBlockBundle\Value\RichText;

/**
 * Austral Wysiwyg Field Type.
 *
 * An HTML text (content of the value) given as a RichText: the template prints it through the filter
 * austral_content_block_wysiwyg, which cleans it (never |raw). The internal links of the stored text are unsigned
 * ("#INTERNAL_LINK_<classname>:<id>#", written by the admin or migrated from 3.x): they are signed here, when the tree
 * is built, only for the targets with link: true ("#" otherwise); the entity is checked (enabledProperty) when the
 * placeholder is resolved at render.
 *
 * The HTML is cleaned when it is saved (normalize(), the rules of WysiwygSanitizer): the other field types store their
 * text as it is (checked by their own rules, escaped by Twig), only the wysiwyg texts are HTML. The render cleans it
 * again (it does not trust the database).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class WysiwygType extends AbstractFieldType
{
  /**
   * @var WysiwygSanitizer cleans the HTML when it is saved
   */
  private readonly WysiwygSanitizer $sanitizer;

  /**
   * WysiwygType constructor
   *
   * @param LinkFactory           $linkFactory signs the internal links of the text
   * @param WysiwygSanitizer|null $sanitizer   the rules of the rule "html" of entity-bundle by default
   */
  public function __construct(private readonly LinkFactory $linkFactory, ?WysiwygSanitizer $sanitizer = null)
  {
    $this->sanitizer = $sanitizer ?? new WysiwygSanitizer();
  }

  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'wysiwyg';
  }

  /**
   * normalize
   * The HTML of the text cleaned before it is saved (null when nothing is left).
   *
   * {@inheritDoc}
   */
  public function normalize(ComponentValueInterface $value, FieldContext $context): void
  {
    $html = $this->sanitizer->sanitize($value->getContent());
    $value->setContent('' === trim($html) ? null : $html);
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): ?RichText
  {
    $html = $this->text($value);

    return null !== $html ? new RichText($this->linkFactory->signText($html)) : null;
  }
}
