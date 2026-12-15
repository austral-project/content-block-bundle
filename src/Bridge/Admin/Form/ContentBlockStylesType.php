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

use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorBlock;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorState;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Field\SwitchField;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral ContentBlock Styles Type.
 *
 * The style axes of the EditorComponent of a block, in the panel of its settings: for each axis, its value among the
 * values allowed by the EditorComponent (its default value selected for a new block); for a responsive axis
 * (austral_content_block.style_axes), for each breakpoint, a box "different on <breakpoint>" and its value (mobile
 * first: the base value applies to every width, the value of a breakpoint from its width).
 *
 * The values are read back by styles(): the axes of the EditorComponent are replaced, the other axes stored on the
 * block (imported from 3.x) are kept. The styles are an Austral form (AustralFormType) whose FormMapper is built from
 * the block (option mapper, default mapper()): its inputs are rendered by the layout of the mapper (form_widget()).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends AbstractType<mixed>
 */
final class ContentBlockStylesType extends AbstractType
{
  /**
   * Separator of the name of the axis and of the breakpoint in the names of the inputs.
   */
  public const string SEPARATOR = '__';

  /**
   * Suffix of the box "different on <breakpoint>".
   */
  public const string ENABLED = 'on';

  /**
   * ContentBlockStylesType constructor
   *
   * @param TranslatorInterface $translator
   */
  public function __construct(private readonly TranslatorInterface $translator)
  {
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
   * The FormMapper of the styles of a block: for each axis, its value and, for a responsive axis, its values by
   * breakpoint.
   *
   * @param EditorBlock $block
   * @param EditorState $state
   *
   * @return FormMapper
   */
  private function mapper(EditorBlock $block, EditorState $state): FormMapper
  {
    $component = $block->component;
    $mapper = FormMapperFields::mapper('styles');
    foreach ($block->editorComponent?->getStyleAxes() ?? [] as $axis => $definition)
    {
      $axis = (string) $axis;
      $choices = $this->choices($definition);
      if ([] === $choices)
      {
        continue;
      }
      $default = \is_string($definition['default'] ?? null) && \in_array($definition['default'], $choices, true) ? $definition['default'] : null;
      $mapper
          ->add(SelectField::create($axis, $choices, [
            'label' => "content_block.style_axes.{$axis}.label",
            'required' => false,
            'mapped' => false,
            'form_options' => [
              'choice_translation_domain' => false,
              'placeholder' => null === $default ? 'content_block.editor.styles.none' : false,
              'data' => null !== $component ? $this->stored($component, $axis, ComponentInterface::BASE_BREAKPOINT) ?? $default : $default,
            ],
          ]));
      if ($state->isResponsive($axis))
      {
        $this->addBreakpoints($mapper, $axis, $choices, $default, $component, $state);
      }
    }

    return $mapper;
  }

  /**
   * addBreakpoints
   * For each breakpoint, the box "different on <breakpoint>" and the value of the axis from this breakpoint.
   *
   * @param FormMapper              $mapper
   * @param string                  $axis
   * @param array<string, string>   $choices   values of the axis, label => value
   * @param string|null             $default
   * @param ComponentInterface|null $component null for a new block
   * @param EditorState             $state
   *
   * @return void
   */
  private function addBreakpoints(FormMapper $mapper, string $axis, array $choices, ?string $default, ?ComponentInterface $component, EditorState $state): void
  {
    foreach ($state->breakpoints as $breakpoint => $label)
    {
      $value = null !== $component ? $this->stored($component, $axis, $breakpoint) : null;
      $mapper->add(SwitchField::create($axis.self::SEPARATOR.$breakpoint.self::SEPARATOR.self::ENABLED, [
        'label' => 'content_block.editor.styles.different',
        'required' => false,
        'mapped' => false,
        'attr' => ['data-content-block-style-toggle' => $axis.self::SEPARATOR.$breakpoint],
        'form_options' => [
          'label_translation_parameters' => ['%breakpoint%' => $this->translator->trans($label, [], 'austral')],
          'data' => null !== $value,
        ],
      ]));
      $mapper->add(SelectField::create($axis.self::SEPARATOR.$breakpoint, $choices, [
        'label' => "content_block.style_axes.{$axis}.label",
        'required' => false,
        'mapped' => false,
        'row_attr' => ['data-content-block-style-breakpoint' => $axis.self::SEPARATOR.$breakpoint],
        'form_options' => [
          'choice_translation_domain' => false,
          'placeholder' => false,
          'data' => $value ?? $default,
        ],
      ]));
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setRequired(['block', 'state'])
      ->setDefaults(['mapped' => false, 'label' => false, 'required' => false])
      ->setDefault('mapper', fn (Options $options): FormMapper => $this->mapper($options['block'], $options['state']))
      ->setAllowedTypes('block', EditorBlock::class)
      ->setAllowedTypes('state', EditorState::class);
  }

  /**
   * {@inheritDoc}
   */
  public function getBlockPrefix(): string
  {
    return 'austral_content_block_styles';
  }

  /**
   * styles
   * The styles of a block from its submitted form: the axes of its EditorComponent replaced in $stored.
   *
   * @param FormInterface<mixed> $form        form of this type
   * @param array<string, mixed> $stored      styles stored on the block
   * @param list<string>         $breakpoints
   *
   * @return array<string, mixed>
   */
  public static function styles(FormInterface $form, array $stored, array $breakpoints): array
  {
    $styles = $stored;
    foreach ($form as $name => $child)
    {
      $axis = (string) $name;
      if (str_contains($axis, self::SEPARATOR))
      {
        continue;
      }
      unset($styles[$axis]);
      $base = $child->getData();
      $values = \is_string($base) && '' !== $base ? [ComponentInterface::BASE_BREAKPOINT => $base] : [];
      foreach ($breakpoints as $breakpoint)
      {
        $prefix = $axis.self::SEPARATOR.$breakpoint;
        if ($form->has($prefix) && $form->has($prefix.self::SEPARATOR.self::ENABLED) && true === $form->get($prefix.self::SEPARATOR.self::ENABLED)->getData())
        {
          $value = $form->get($prefix)->getData();
          if (\is_string($value) && '' !== $value)
          {
            $values[$breakpoint] = $value;
          }
        }
      }
      if ([] === $values)
      {
        continue;
      }
      $styles[$axis] = [ComponentInterface::BASE_BREAKPOINT] === array_keys($values) ? $values[ComponentInterface::BASE_BREAKPOINT] : $values;
    }

    return $styles;
  }

  /**
   * choices
   * The values of an axis of an EditorComponent as label => value.
   *
   * @param mixed $definition
   *
   * @return array<string, string>
   */
  private function choices(mixed $definition): array
  {
    $choices = [];
    $values = \is_array($definition) && \is_array($definition['values'] ?? null) ? $definition['values'] : [];
    foreach ($values as $value => $label)
    {
      $choices[\is_scalar($label) && '' !== (string) $label ? (string) $label : (string) $value] = (string) $value;
    }

    return $choices;
  }

  /**
   * stored
   * The value stored for an axis and a breakpoint, without inheritance.
   *
   * @param ComponentInterface $component
   * @param string             $axis
   * @param string             $breakpoint
   *
   * @return string|null
   */
  private function stored(ComponentInterface $component, string $axis, string $breakpoint): ?string
  {
    $value = $component->getStyles()[$axis] ?? null;
    if (\is_array($value))
    {
      $value = $value[$breakpoint] ?? null;
    }
    elseif (ComponentInterface::BASE_BREAKPOINT !== $breakpoint)
    {
      $value = null;
    }

    return \is_scalar($value) && '' !== (string) $value ? (string) $value : null;
  }
}
