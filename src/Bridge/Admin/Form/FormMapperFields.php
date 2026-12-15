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

namespace Austral\ContentBlockBundle\Bridge\Admin\Form;

use Austral\FormBundle\Field\Field;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;

/**
 * Austral Form Mapper Fields.
 *
 * The children of the form types of the editor that are added after the form is built (rows and fields added in the
 * browser, listeners PRE_SET_DATA / PRE_SUBMIT): their inputs are form-bundle fields of a FormMapper, added the way
 * AustralFormType::buildForm() adds them, with their presentation (option "austral", form.vars.austral) so that the
 * form theme of design-bundle styles them; the names of the inputs stay the names of the fields. The forms that render
 * them are Austral forms: their layout is the layout of the mapper (e.g. EditorComponentFieldType).
 *
 *   $mapper = FormMapperFields::mapper('block')->add(TextField::create('anchor', ['mapped' => false]));
 *   FormMapperFields::add($builder, $mapper);
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FormMapperFields
{
  /**
   * mapper
   * A FormMapper of the inputs of a form type of the editor (no data class: the inputs are unmapped or read arrays). Its
   * fields added without fieldset are rendered without the frame of a fieldset: the forms of the editor are nested
   * (block, values, value, row), a fieldset by level would only add elements.
   *
   * @param string $name
   *
   * @return FormMapper
   */
  public static function mapper(string $name): FormMapper
  {
    return new FormMapper($name)->setDefaultFieldsetWrapped(false);
  }

  /**
   * add
   * Adds the visible fields of $mapper to a form being built or to a form (in a listener), with their presentation.
   *
   * @param FormBuilderInterface<mixed>|FormInterface<mixed> $parent
   * @param FormMapper                                       $mapper
   *
   * @return void
   *
   * @throws \LogicException when a field has no Symfony form type
   */
  public static function add(FormBuilderInterface|FormInterface $parent, FormMapper $mapper): void
  {
    foreach ($mapper->getFields() as $field)
    {
      if (!$field->isVisible() || $field->isDisplayOnly())
      {
        continue;
      }
      self::addField($parent, $field);
    }
  }

  /**
   * addField
   * Adds one field to a form being built or to a form, with its presentation.
   *
   * @param FormBuilderInterface<mixed>|FormInterface<mixed> $parent
   * @param Field                                            $field
   *
   * @return void
   *
   * @throws \LogicException when the field has no Symfony form type
   */
  public static function addField(FormBuilderInterface|FormInterface $parent, Field $field): void
  {
    $type = $field->getSymfonyType();
    if (null === $type)
    {
      throw new \LogicException(\sprintf('The field "%s" (%s) has no Symfony form type.', $field->getName(), $field::class));
    }
    $options = self::options($field);
    if ($parent instanceof FormBuilderInterface)
    {
      $field->addToForm($parent, $options);

      return;
    }
    $parent->add($field->getName(), $type, $options);
  }

  /**
   * options
   * The options of the Symfony type of a field, with its presentation (as AustralFormType gives them).
   *
   * @param Field $field
   *
   * @return array<string, mixed>
   */
  public static function options(Field $field): array
  {
    return $field->getSymfonyOptions() + ['austral' => $field->getPresentation()];
  }
}
