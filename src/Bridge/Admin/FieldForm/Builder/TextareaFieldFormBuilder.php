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
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\TargetChoices;
use Austral\FormBundle\Field\TemplateField;
use Austral\FormBundle\Field\TextareaField;
use Austral\FormBundle\Field\WysiwygField;
use Austral\FormBundle\Mapper\FormMapper;

/**
 * Austral Textarea Field Form Builder.
 *
 * textarea (a text on several lines) and wysiwyg (rich text of design-bundle). A wysiwyg field has the tool of the
 * internal links: the placeholder #INTERNAL_LINK_<class>:<id># of a target with link: true, copied and pasted as the
 * URL of a link of the text (stored unsigned, signed and resolved at render).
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
   * Template of the tool of the internal links.
   */
  public const string INTERNAL_LINKS_TEMPLATE = '@AustralContentBlock/admin/internal-links/internal-links.html.twig';

  /**
   * TextareaFieldFormBuilder constructor
   *
   * @param TargetChoices $targetChoices
   */
  public function __construct(private readonly TargetChoices $targetChoices)
  {
  }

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
    // The choices are read when the tool is rendered (TargetChoices::linkChoices(): one query by class of target for
    // the whole page)
    $mapper->add(TemplateField::create('internalLinks', self::INTERNAL_LINKS_TEMPLATE, [], ['targets' => $this->targetChoices]));
  }
}
