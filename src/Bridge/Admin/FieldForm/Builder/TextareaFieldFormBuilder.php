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

namespace Austral\ContentBlockBundle\Bridge\Admin\FieldForm\Builder;

use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\FieldFormContext;
use Austral\FormBundle\Field\TemplateField;
use Austral\FormBundle\Field\TextareaField;
use Austral\FormBundle\Field\WysiwygField;
use Austral\FormBundle\Mapper\FormMapper;

/**
 * Austral Textarea Field Form Builder.
 *
 * textarea (a text on several lines) and wysiwyg (rich text of design-bundle). A wysiwyg field has the button of the
 * internal links: the item chosen in the selector of the internal links is inserted as a link in the text, its URL the
 * placeholder #INTERNAL_LINK_<class>:<id># (stored unsigned, signed and resolved at render).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class TextareaFieldFormBuilder extends AbstractFieldFormBuilder
{
  /**
   * {@inheritDoc}
   */
  protected const array TYPES = ['textarea', 'wysiwyg'];

  /**
   * Template of the button of the internal links.
   */
  public const string INTERNAL_LINKS_TEMPLATE = '@AustralContentBlock/admin/internal-links/internal-links.html.twig';

  /**
   * {@inheritDoc}
   */
  public function build(FormMapper $mapper, FieldFormContext $context): void
  {
    if ('textarea' === $context->type::getName())
    {
      $mapper->add(TextareaField::create('content', TextareaField::HEIGHT_MIDDLE, $this->options($context)));

      return;
    }
    $mapper->add(WysiwygField::create('content', $this->options($context)));
    $mapper->add(TemplateField::create('internalLinks', self::INTERNAL_LINKS_TEMPLATE));
  }
}
