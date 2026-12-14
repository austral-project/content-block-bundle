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
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Layout\Fieldset;
use Austral\FormBundle\Layout\Group;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Style Axes Type.
 *
 * The style axes of an EditorComponent in its admin form: for each axis of austral_content_block.style_axes, whether
 * the component uses it, its values allowed among the values of the axis, and ONE default value (radio buttons).
 * Data: {axis: {enabled: bool, values: list<string>, default: string|null}}; toStored() gives the JSON of
 * EditorComponent::styleAxes ({"align": {"values": {"left": "Left"}, "default": "left"}}), the labels translated in the
 * language of the admin. The axes are an Austral form (AustralFormType, option mapper, default mapper()): each axis is
 * an Austral form of its inputs, rendered by the layout of the mappers (form_widget()).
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
  public function getParent(): string
  {
    return AustralFormType::class;
  }

  /**
   * mapper
   * The FormMapper of the axes: for each axis of the catalogue, an Austral form of whether it is used, its values and
   * its default value.
   *
   * @return FormMapper
   */
  private function mapper(): FormMapper
  {
    $mapper = FormMapperFields::mapper('styleAxes');
    foreach ($this->styleAxes as $axis => $definition)
    {
      $choices = [];
      foreach (\is_array($definition['values'] ?? null) ? $definition['values'] : [] as $value)
      {
        $choices["content_block.style_axes.{$axis}.values.{$value}"] = (string) $value;
      }
      $axisMapper = FormMapperFields::mapper((string) $axis);
      $axisMapper->addFieldset("styles_choices_{$axis}", "content_block.style_axes.{$axis}.label")
        ->setTheme(Fieldset::THEME_PRIMARY)
        ->add(SwitchField::create('enabled', [
          'label' => 'content_block.editor_component.styles.enabled',
          'required' => false,
          'form_options' => ['property_path' => '[enabled]'],
          'attr' => [
            'data-view-by-choices-parent' => '.form-container',
            'data-view-by-choices-children' => "view-element-by-choices-styles-choices-{$axis}",
            'data-view-by-choices' => (string) json_encode([true => "styles-choices-{$axis}", false => '']),
          ],
        ]))
        ->addGroup("styles_choices_{$axis}")
        ->setDirection(Group::DIRECTION_ROW)
          ->setAttr(['class' => "view-element-by-choices-styles-choices-{$axis} styles-choices-{$axis}"])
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
          ]))
        ->end();
      $mapper->add(SymfonyField::create((string) $axis, AustralFormType::class, [
        'label' => false,
        'required' => false,
        'attr' => ['class' => 'content-block-style-axis'],
        'form_options' => ['property_path' => "[{$axis}]", 'mapper' => $axisMapper],
      ]));
    }

    return $mapper;
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefaults(['label' => false, 'required' => false])
      ->setDefault('mapper', fn (Options $options): FormMapper => $this->mapper());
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
