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

use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\FieldFormBuilderInterface;
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\FieldFormContext;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Field\Type\PhoneType;

/**
 * Austral Abstract Field Form Builder.
 *
 * Base of the builders of the bundle: the types supported (TYPES), the options common to the fields of a value (the
 * name of the field as label, required, no automatic constraint: the field type checks the value) and the accessors of
 * the data of a value (JSON column "data").
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
abstract class AbstractFieldFormBuilder implements FieldFormBuilderInterface
{
  /**
   * Names of the field types supported.
   *
   * @var list<string>
   */
  protected const array TYPES = [];

  /**
   * {@inheritDoc}
   */
  public function supports(string $type): bool
  {
    return \in_array($type, static::TYPES, true);
  }

  /**
   * options
   * The options of the main field of a value: its label is the name of the field of the EditorComponent, only read by
   * the screen readers when the field does not show it (class visually-hidden of design-bundle).
   *
   * @param FieldFormContext     $context
   * @param array<string, mixed> $options
   *
   * @return array<string, mixed>
   */
  protected function options(FieldFormContext $context, array $options = []): array
  {
    $options += [
      'label' => $context->label(),
      'required' => $context->isRequired(),
      'auto_constraints' => false,
    ];
    if (!$context->showsLabel())
    {
      $formOptions = \is_array($options['form_options'] ?? null) ? $options['form_options'] : [];
      $labelAttr = \is_array($formOptions['label_attr'] ?? null) ? $formOptions['label_attr'] : [];
      $labelAttr['class'] = trim(((string) ($labelAttr['class'] ?? '')).' visually-hidden');
      $formOptions['label_attr'] = $labelAttr;
      $options['form_options'] = $formOptions;
    }

    return $options;
  }

  /**
   * subOptions
   * The options of a field that completes the main one (label: a translation key of the bundle).
   *
   * @param string               $label   translation key (domain austral)
   * @param array<string, mixed> $options
   *
   * @return array<string, mixed>
   */
  protected function subOptions(string $label, array $options = []): array
  {
    return $options + [
      'label' => $label,
      'required' => false,
      'auto_constraints' => false,
    ];
  }

  /**
   * dataAccessors
   * The getter and the setter of a key of the data of the value (a string, null when empty).
   *
   * @param string $key
   *
   * @return array{getter: \Closure(ComponentValueInterface): ?string, setter: \Closure(ComponentValueInterface, mixed): void}
   */
  protected function dataAccessors(string $key): array
  {
    return [
      'getter' => static function (ComponentValueInterface $value) use ($key): ?string {
        $data = $value->getDataValue($key);

        return \is_scalar($data) && !\is_bool($data) ? (string) $data : null;
      },
      'setter' => static function (ComponentValueInterface $value, mixed $data) use ($key): void {
        $data = \is_scalar($data) ? trim((string) $data) : '';
        $value->setDataValue($key, '' === $data ? null : $data);
      },
    ];
  }

  /**
   * dataValueAccessors
   * The getter and the setter of a key of the data of the value, any JSON value (a list of choices…).
   *
   * @param string $key
   *
   * @return array{getter: \Closure(ComponentValueInterface): mixed, setter: \Closure(ComponentValueInterface, mixed): void}
   */
  protected function dataValueAccessors(string $key): array
  {
    return [
      'getter' => static fn (ComponentValueInterface $value): mixed => $value->getDataValue($key),
      'setter' => static function (ComponentValueInterface $value, mixed $data) use ($key): void {
        $value->setDataValue($key, [] === $data || '' === $data ? null : $data);
      },
    ];
  }

  /**
   * phoneFields
   * Options of a PhoneField: its hidden fields of the international number and of its country, filled by the phone
   * script of design-bundle, stored in the data of the value (PhoneType::DATA_FULL, PhoneType::DATA_COUNTRY: no column).
   *
   * @return array<string, mixed>
   */
  protected function phoneFields(): array
  {
    return [
      'full_field' => PhoneType::DATA_FULL,
      'full_field_options' => $this->dataAccessors(PhoneType::DATA_FULL),
      'country_field' => PhoneType::DATA_COUNTRY,
      'country_field_options' => $this->dataAccessors(PhoneType::DATA_COUNTRY),
    ];
  }
}
