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
use Austral\ContentBlockBundle\Field\Type\ChoiceType;
use Austral\FormBundle\Field\ChoiceField;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Field\SwitchField;
use Austral\FormBundle\Mapper\FormMapper;

/**
 * Austral Choice Field Form Builder.
 *
 * choice: the choices of the field (value => label) as a select or as buttons (option expanded), simple or multiple,
 * stored in the data ("choice"); switch: a switch stored as "1" / "0" in the content.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ChoiceFieldFormBuilder extends AbstractFieldFormBuilder
{
  /**
   * {@inheritDoc}
   */
  protected const array TYPES = ['choice', 'switch'];

  /**
   * {@inheritDoc}
   */
  public function build(FormMapper $mapper, FieldFormContext $context): void
  {
    if ('switch' === $context->type::getName())
    {
      $mapper->add(SwitchField::create('content', $this->options($context, [
        'required' => false,
        'getter' => static fn (ComponentValueInterface $value): bool => \in_array(strtolower((string) $value->getContent()), ['1', 'true', 'on', 'yes'], true),
        'setter' => static function (ComponentValueInterface $value, mixed $checked): void {
          $value->setContent($checked ? '1' : '0');
        },
      ])));

      return;
    }
    $choices = [];
    foreach ((array) $context->option('choices', []) as $choice => $label)
    {
      $choices[\is_scalar($label) ? (string) $label : (string) $choice] = (string) $choice;
    }
    $multiple = (bool) $context->option('multiple', false);
    $options = $this->options($context, [
      'getter' => static function (ComponentValueInterface $value) use ($multiple): mixed {
        $chosen = $value->getDataValue(ChoiceType::DATA_CHOICE);
        $chosen = array_values(array_map('strval', array_filter(\is_array($chosen) ? $chosen : [$chosen], is_scalar(...))));

        return $multiple ? $chosen : ($chosen[0] ?? null);
      },
      'setter' => static function (ComponentValueInterface $value, mixed $chosen): void {
        $chosen = array_values(array_map('strval', array_filter(\is_array($chosen) ? $chosen : [$chosen], static fn (mixed $choice): bool => \is_scalar($choice) && '' !== (string) $choice)));
        $value->setDataValue(ChoiceType::DATA_CHOICE, [] === $chosen ? null : $chosen);
      },
      'form_options' => ['choice_translation_domain' => false, 'multiple' => $multiple],
    ]);
    if ((bool) $context->option('expanded', false))
    {
      $mapper->add(ChoiceField::create('choice', $choices, $options + ['multiple' => $multiple]));

      return;
    }
    $mapper->add(SelectField::create('choice', $choices, $options + ['placeholder' => 'content_block.editor.choose']));
  }
}
