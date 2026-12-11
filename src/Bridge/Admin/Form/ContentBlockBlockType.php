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
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral ContentBlock Block Type.
 *
 * One block of an editor: its place (parent block, slot, position, written by the editor), its state (enabled), the
 * key of its EditorComponent or Library (for a new block), the block it is a copy of (duplication), its variant, its
 * settings (style axes, anchor, CSS class) and the forms of its values (ValueFormFactory). Every input is unmapped: the
 * editor is saved by EditorSaver.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends AbstractType<mixed>
 */
final class ContentBlockBlockType extends AbstractType
{
  public const string TYPE = 'type';
  public const string PARENT = 'parent';
  public const string SLOT = 'slot';
  public const string POSITION = 'position';
  public const string ENABLED = 'enabled';
  public const string SOURCE = 'source';
  public const string VARIANT = 'variant';
  public const string ANCHOR = 'anchor';
  public const string CSS_CLASS = 'cssClass';
  public const string STYLES = 'styles';
  public const string VALUES = 'values';

  /**
   * ContentBlockBlockType constructor
   *
   * @param ValueFormFactory $valueForms
   */
  public function __construct(private readonly ValueFormFactory $valueForms)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function buildForm(FormBuilderInterface $builder, array $options): void
  {
    /** @var EditorBlock $block */
    $block = $options['block'];
    /** @var EditorState $state */
    $state = $options['state'];
    $component = $block->component;
    self::addPlace($builder, $block);
    self::addVariant($builder, $block);
    $text = static fn (string $name, ?string $value): array => [
      'label' => "content_block.editor.{$name}",
      'help' => "content_block.editor.helpers.{$name}",
      'required' => false,
      'mapped' => false,
      'data' => $value,
    ];
    $builder
      ->add(self::ANCHOR, TextType::class, $text('anchor', $component?->getAnchor()))
      ->add(self::CSS_CLASS, TextType::class, $text('css_class', $component?->getCssClass()));
    $editorComponent = null === $block->library ? $block->editorComponent : null;
    if ([] !== ($editorComponent?->getStyleAxes() ?? []))
    {
      $builder->add(self::STYLES, ContentBlockStylesType::class, ['block' => $block, 'state' => $state]);
    }
    $values = $builder->create(self::VALUES, FormType::class, ['mapped' => false, 'label' => false, 'required' => false, 'error_bubbling' => false]);
    if (null !== $editorComponent)
    {
      $this->valueForms->addForms($values, array_values($editorComponent->getRootFields()), $block, $state);
    }
    $builder->add($values);
  }

  /**
   * addPlace
   * The hidden inputs written by the editor: candidate, parent, slot, position, state, source of a copy.
   *
   * @param FormBuilderInterface<mixed> $builder
   * @param EditorBlock                 $block
   *
   * @return void
   */
  private static function addPlace(FormBuilderInterface $builder, EditorBlock $block): void
  {
    $component = $block->component;
    $hidden = static fn (string $name, string $value): array => ['mapped' => false, 'data' => $value, 'attr' => ['data-content-block-input' => $name]];
    $builder
      ->add(self::TYPE, HiddenType::class, $hidden(self::TYPE, (string) $block->candidateKey()))
      ->add(self::PARENT, HiddenType::class, $hidden(self::PARENT, (string) $component?->getParent()?->getId()))
      ->add(self::SLOT, HiddenType::class, $hidden(self::SLOT, (string) $component?->getSlot()))
      ->add(self::POSITION, HiddenType::class, $hidden(self::POSITION, (string) ($component?->getPosition() ?? 0)))
      ->add(self::ENABLED, HiddenType::class, $hidden(self::ENABLED, null === $component || $component->getIsEnabled() ? '1' : '0'))
      ->add(self::SOURCE, HiddenType::class, $hidden(self::SOURCE, ''));
  }

  /**
   * addVariant
   * The variant of a block of an EditorComponent with variants (tabs of the editor).
   *
   * @param FormBuilderInterface<mixed> $builder
   * @param EditorBlock                 $block
   *
   * @return void
   */
  private static function addVariant(FormBuilderInterface $builder, EditorBlock $block): void
  {
    $editorComponent = null === $block->library ? $block->editorComponent : null;
    $variants = [];
    foreach ($editorComponent?->getVariants() ?? [] as $keyname => $variant)
    {
      $variants['' !== $variant['label'] ? $variant['label'] : (string) $keyname] = (string) $keyname;
    }
    if ([] === $variants)
    {
      return;
    }
    $current = $block->component?->getVariant();
    $builder->add(self::VARIANT, ChoiceType::class, [
      'label' => 'content_block.editor.variant',
      'choices' => $variants,
      'choice_translation_domain' => false,
      'expanded' => true,
      'required' => false,
      'placeholder' => false,
      'mapped' => false,
      'data' => null !== $current && \in_array($current, $variants, true) ? $current : ($editorComponent->getDefaultVariant() ?? array_values($variants)[0]),
      'attr' => ['data-content-block-variants' => ''],
    ]);
  }

  /**
   * {@inheritDoc}
   */
  public function buildView(FormView $view, FormInterface $form, array $options): void
  {
    $view->vars['content_block_block'] = $options['block'];
    $view->vars['content_block_state'] = $options['state'];
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setRequired(['block', 'state'])
      ->setDefaults(['mapped' => false, 'label' => false, 'required' => false, 'error_bubbling' => false])
      ->setAllowedTypes('block', EditorBlock::class)
      ->setAllowedTypes('state', EditorState::class);
  }

  /**
   * {@inheritDoc}
   */
  public function getBlockPrefix(): string
  {
    return 'austral_content_block_block';
  }

  /**
   * input
   * The submitted value of an input of a block form, a string ('' when it is missing).
   *
   * @param FormInterface<mixed> $form block form
   * @param string               $name
   *
   * @return string
   */
  public static function input(FormInterface $form, string $name): string
  {
    if (!$form->has($name))
    {
      return '';
    }
    $data = $form->get($name)->getData();

    return \is_scalar($data) ? trim((string) $data) : '';
  }
}
