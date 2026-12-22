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
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Field\Type\ColorType;
use Austral\ContentBlockBundle\Field\Type\NumberType;
use Austral\ContentBlockBundle\Field\Type\TitleType;
use Austral\FormBundle\Field\ColorField;
use Austral\FormBundle\Field\NumberField;
use Austral\FormBundle\Field\PhoneField;
use Austral\FormBundle\Field\SwitcherField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\Validator\Constraints\Range;

/**
 * Austral Text Field Form Builder.
 *
 * The values stored as a text (column content): title (with the choice of its HTML tag among the tags of the field),
 * text, email, url, embed and video (their URL, checked and normalised by the field type when the form is submitted,
 * the oEmbed of a video read when it is saved), and with the fields of form-bundle made for them: phone (PhoneField,
 * the international number and its country in the data of the value), number (NumberField and its counter, with the
 * min, max and step of the field) and color (ColorField: the color picker, the palette of the field offered first).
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
  private const array INPUT_TYPES = ['email' => 'email', 'url' => 'url', 'embed' => 'url', 'video' => 'url'];

  /**
   * {@inheritDoc}
   */
  public function build(FormMapper $mapper, FieldFormContext $context): void
  {
    $type = $context->type::getName();
    if ('phone' === $type)
    {
      $mapper->add(PhoneField::create('content', $this->options($context, $this->phoneFields())));

      return;
    }
    if ('number' === $type)
    {
      $mapper->add($this->numberField($context));

      return;
    }
    if ('color' === $type)
    {
      $mapper->add($this->colorField($context));

      return;
    }
    $attr = isset(self::INPUT_TYPES[$type]) ? ['type' => self::INPUT_TYPES[$type]] : [];
    $helper = \in_array($type, ['video', 'embed'], true) ? "content_block.editor.helpers.{$type}" : null;

    if ('title' === $type)
    {
      /** @var list<string> $tags */
      $tags = (array) $context->option('tags', TitleType::DEFAULT_TAGS);
      if (\count($tags) > 1)
      {
        $mapper->add(SwitcherField::create('tag', array_combine($tags, $tags), $this->subOptions('content_block.editor.fields.title_tag', [
          'theme' => SwitcherField::THEME_UNDERLINE,
          'switcher_size' => SwitcherField::SIZE_COMPACT,
        ] + $this->dataAccessors('tag') + [
          'form_options' => ['choice_translation_domain' => false],
        ])));
      }
    }

    $mapper->add(TextField::create('content', $this->options($context, ['attr' => $attr, 'helper' => $helper, 'label_position' => 'default'])));
  }

  /**
   * numberField
   * The number of the value (its content, a text) in a NumberField with the min, max and step of the field.
   *
   * @param FieldFormContext $context
   *
   * @return NumberField
   */
  private function numberField(FieldFormContext $context): NumberField
  {
    $bounds = [];
    foreach (['min', 'max', 'step'] as $option)
    {
      $number = $context->option($option);
      if (\is_int($number) || \is_float($number))
      {
        $bounds[$option] = $number;
      }
    }
    $range = isset($bounds['min']) || isset($bounds['max']) ? [new Range(min: $bounds['min'] ?? null, max: $bounds['max'] ?? null)] : [];

    return NumberField::create('content', $this->options($context, $bounds + [
      'getter' => static fn (ComponentValueInterface $value): int|float|null => NumberType::number($value->getContent()),
      'setter' => static function (ComponentValueInterface $value, mixed $number): void {
        $value->setContent(\is_int($number) || \is_float($number) ? (string) $number : null);
      },
      'constraints' => $range,
    ]));
  }

  /**
   * colorField
   * The color of the value (its content, a hexadecimal code) in a ColorField, the palette of the field offered first.
   *
   * @param FieldFormContext $context
   *
   * @return ColorField
   */
  private function colorField(FieldFormContext $context): ColorField
  {
    $palette = ColorType::palette($context->option('palette', []));

    return ColorField::create('content', $this->options($context, [
      'setter' => static function (ComponentValueInterface $value, mixed $color): void {
        $value->setContent(ColorType::hex($color));
      },
    ] + ([] !== $palette ? ['colorpicker_options' => ['swatches' => $palette]] : [])));
  }
}
