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

use Austral\FormBundle\Field\ChoiceField;
use Austral\FormBundle\Field\SwitchField;
use Austral\FormBundle\Field\SymfonyField;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Style Axes Type.
 *
 * The style axes of an EditorComponent in its admin form: for each axis of austral_content_block.style_axes, whether
 * the component uses it, its values allowed among the values of the axis, and ONE default value (radio buttons).
 * Data: {axis: {enabled: bool, values: list<string>, default: string|null}}; toStored() gives the JSON of
 * EditorComponent::styleAxes ({"align": {"values": {"left": "Left"}, "default": "left"}}), the labels translated in the
 * language of the admin. Each axis and its inputs are form-bundle fields of a FormMapper (FormMapperFields).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends AbstractType<mixed>
 */
final class StyleAxesType extends AbstractType
{
  /**
   * StyleAxesType constructor
   *
   * @param array<string, array<string, mixed>> $styleAxes  austral_content_block.style_axes
   * @param TranslatorInterface                 $translator
   */
  public function __construct(
    private readonly array $styleAxes,
    private readonly TranslatorInterface $translator,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function buildForm(FormBuilderInterface $builder, array $options): void
  {
    foreach ($this->styleAxes as $axis => $definition)
    {
      $choices = [];
      foreach (\is_array($definition['values'] ?? null) ? $definition['values'] : [] as $value)
      {
        $choices["content_block.style_axes.{$axis}.values.{$value}"] = (string) $value;
      }
      $axisField = SymfonyField::create((string) $axis, FormType::class, [
        'label' => "content_block.style_axes.{$axis}.label",
        'required' => false,
        'attr' => ['class' => 'content-block-style-axis'],
        'form_options' => ['property_path' => "[{$axis}]"],
      ]);
      FormMapperFields::addField($builder, $axisField);
      FormMapperFields::add($builder->get((string) $axis), FormMapperFields::mapper((string) $axis)
        ->add(SwitchField::create('enabled', [
          'label' => 'content_block.editor_component.styles.enabled',
          'required' => false,
          'form_options' => ['property_path' => '[enabled]'],
        ]))
        ->add(ChoiceField::create('values', $choices, [
          'label' => 'content_block.editor_component.styles.values',
          'required' => false,
          'multiple' => true,
          'form_options' => ['property_path' => '[values]'],
        ]))
        ->add(ChoiceField::create('default', $choices, [
          'label' => 'content_block.editor_component.styles.default',
          'required' => false,
          'form_options' => ['property_path' => '[default]', 'placeholder' => 'content_block.editor_component.styles.no_default'],
        ])));
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefaults(['label' => false, 'required' => false]);
  }

  /**
   * {@inheritDoc}
   */
  public function getBlockPrefix(): string
  {
    return 'austral_content_block_style_axes';
  }

  /**
   * fromStored
   * The data of the form from EditorComponent::getStyleAxes().
   *
   * @param array<string, mixed> $stored
   *
   * @return array<string, array{enabled: bool, values: list<string>, default: string|null}>
   */
  public function fromStored(array $stored): array
  {
    $data = [];
    foreach ($this->styleAxes as $axis => $definition)
    {
      $axisData = \is_array($stored[$axis] ?? null) ? $stored[$axis] : null;
      $values = \is_array($axisData['values'] ?? null) ? array_map('strval', array_keys($axisData['values'])) : [];
      $data[(string) $axis] = [
        'enabled' => null !== $axisData,
        'values' => $values,
        'default' => \is_string($axisData['default'] ?? null) ? $axisData['default'] : null,
      ];
    }

    return $data;
  }

  /**
   * toStored
   * The JSON of EditorComponent::styleAxes from the data of the form: the axes enabled with at least one value, their
   * default among their values; the axes stored that are not in the catalogue are kept.
   *
   * @param mixed                $data
   * @param array<string, mixed> $stored
   *
   * @return array<string, array{values: array<string, string>, default: string|null}>
   */
  public function toStored(mixed $data, array $stored): array
  {
    $axes = array_diff_key($stored, $this->styleAxes);
    foreach (\is_array($data) ? $data : [] as $axis => $axisData)
    {
      if (!\is_array($axisData) || !($axisData['enabled'] ?? false) || !isset($this->styleAxes[$axis]))
      {
        continue;
      }
      $allowed = array_map('strval', \is_array($this->styleAxes[$axis]['values'] ?? null) ? $this->styleAxes[$axis]['values'] : []);
      $values = [];
      foreach (\is_array($axisData['values'] ?? null) ? $axisData['values'] : [] as $value)
      {
        if (\in_array($value, $allowed, true))
        {
          $values[(string) $value] = $this->translator->trans("content_block.style_axes.{$axis}.values.{$value}", [], 'austral');
        }
      }
      if ([] === $values)
      {
        continue;
      }
      $default = \is_string($axisData['default'] ?? null) && isset($values[$axisData['default']]) ? $axisData['default'] : null;
      $axes[(string) $axis] = ['values' => $values, 'default' => $default];
    }

    return $axes;
  }
}
