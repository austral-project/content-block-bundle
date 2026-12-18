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
use Austral\ContentBlockBundle\Field\Type\TitleType;
use Austral\FormBundle\Field\ChoiceField;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Mapper\FormMapper;

/**
 * Austral Text Field Form Builder.
 *
 * The values stored as a text (column content): title (with the choice of its HTML tag among the tags of the field),
 * text, email, phone, url, number, color (a select of the palette when the field has one), embed and video (their URL,
 * checked and normalised by the field type when the form is submitted, the oEmbed of a video read when it is saved).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class TextFieldFormBuilder extends AbstractFieldFormBuilder
{
  /**
   * {@inheritDoc}
   */
  protected const array TYPES = ['title', 'text', 'email', 'phone', 'url', 'number', 'color', 'embed', 'video'];

  /**
   * HTML type of the input by field type.
   */
  private const array INPUT_TYPES = ['email' => 'email', 'phone' => 'tel', 'url' => 'url', 'embed' => 'url', 'video' => 'url'];

  /**
   * {@inheritDoc}
   */
  public function build(FormMapper $mapper, FieldFormContext $context): void
  {
    $type = $context->type::getName();
    if ('color' === $type && [] !== (array) $context->option('palette', []))
    {
      $mapper->add(SelectField::create('content', $this->paletteChoices((array) $context->option('palette', [])), $this->options($context, [
        'placeholder' => 'content_block.editor.choose',
        'form_options' => ['choice_translation_domain' => false],
      ])));

      return;
    }
    $attr = isset(self::INPUT_TYPES[$type]) ? ['type' => self::INPUT_TYPES[$type]] : [];
    if ('number' === $type)
    {
      $attr = ['inputmode' => 'decimal'];
    }
    $helper = \in_array($type, ['video', 'embed'], true) ? "content_block.editor.helpers.{$type}" : null;
    $mapper->add(TextField::create('content', $this->options($context, ['attr' => $attr, 'helper' => $helper])));
    if ('title' === $type)
    {
      /** @var list<string> $tags */
      $tags = (array) $context->option('tags', TitleType::DEFAULT_TAGS);
      if (\count($tags) > 1)
      {
        $mapper->add(ChoiceField::create('tag', array_combine($tags, $tags), $this->subOptions('content_block.editor.fields.title_tag', $this->dataAccessors('tag') + [
          'form_options' => ['choice_translation_domain' => false],
          'direction' => ChoiceField::DIRECTION_VERTICAL,
        ])));
      }
    }
  }

  /**
   * paletteChoices
   * The palette of a field "color" (a list of names, or names => labels) as label => name.
   *
   * @param array<array-key, mixed> $palette
   *
   * @return array<string, string>
   */
  private function paletteChoices(array $palette): array
  {
    $choices = [];
    foreach ($palette as $name => $label)
    {
      $name = array_is_list($palette) ? (string) $label : (string) $name;
      $choices[\is_scalar($label) ? (string) $label : $name] = $name;
    }

    return $choices;
  }
}
