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
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorTexts;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\FormBundle\Field\SwitcherField;
use Austral\FormBundle\Field\SymfonyField;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Layout\Fieldset;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral ContentBlock Block Type.
 *
 * One block of an editor: its place (parent block, slot, position, written by the editor), its state (enabled), the
 * key of its EditorComponent or Library (for a new block), the block it is a copy of (duplication), its variant, its
 * settings (style axes, anchor, CSS class) and the forms of its values (ValueFormFactory). Every input is unmapped: the
 * editor is saved by EditorSaver. The block is an Austral form (AustralFormType) whose FormMapper is built from the
 * block (option mapper, default mapper()): its inputs and its values are rendered by the layout of the mapper
 * (form_widget() with austral_part "main"), its settings are the fieldset "settings" (position right), rendered by the
 * form theme of the bundle in the panel of the settings of the block.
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
   * Name of the fieldset of the settings of the block.
   */
  public const string SETTINGS = 'settings';

  /**
   * Block prefix of the form of the values of a block (its row in the form theme of the bundle).
   */
  public const string VALUES_BLOCK_PREFIX = 'austral_content_block_values';

  /**
   * ContentBlockBlockType constructor
   *
   * @param ValueFormFactory $valueForms
   * @param EditorTexts      $texts      labels of the variants in the language of the interface
   */
  public function __construct(
    private readonly ValueFormFactory $valueForms,
    private readonly EditorTexts $texts,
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
   * The forms of the values are built by AustralFormType (the parent type): the normalisation of each value is added
   * to its form.
   *
   * {@inheritDoc}
   */
  public function buildForm(FormBuilderInterface $builder, array $options): void
  {
    $editorComponent = $this->editorComponent($options['block']);
    if (null !== $editorComponent && $builder->has(self::VALUES))
    {
      $this->valueForms->listen($builder->get(self::VALUES), array_values($editorComponent->getRootFields()));
    }
  }

  /**
   * mapper
   * The FormMapper of a block: its place and its variant, its values (an Austral form of the fields of the values),
   * and the fieldset of its settings.
   *
   * @param EditorBlock $block
   * @param EditorState $state
   *
   * @return FormMapper
   */
  private function mapper(EditorBlock $block, EditorState $state): FormMapper
  {
    $component = $block->component;
    $editorComponent = $this->editorComponent($block);
    $mapper = FormMapperFields::mapper('block');
    $this->addPlace($mapper, $block);
    $this->addVariant($mapper, $block);
    $values = FormMapperFields::mapper(self::VALUES);
    if (null !== $editorComponent)
    {
      $this->valueForms->addFields($values, array_values($editorComponent->getRootFields()), $block, $state);
    }
    $mapper->add(SymfonyField::create(self::VALUES, AustralFormType::class, [
      'label' => false,
      'mapped' => false,
      'attr' => ['class' => 'content-block-values'],
      'form_options' => ['mapper' => $values, 'error_bubbling' => false, 'block_prefix' => self::VALUES_BLOCK_PREFIX],
    ]));
    $text = static fn (string $name, ?string $value): array => [
      'label' => "content_block.editor.{$name}",
      'helper' => "content_block.editor.helpers.{$name}",
      'required' => false,
      'mapped' => false,
      'form_options' => ['data' => $value],
    ];
    $settings = $mapper->addFieldset(self::SETTINGS, false, Fieldset::POSITION_RIGHT)->setTheme(Fieldset::THEME_PRIMARY);
    if ([] !== ($editorComponent?->getStyleAxes() ?? []))
    {
      $settings->add(SymfonyField::create(self::STYLES, ContentBlockStylesType::class, [
        'label' => false,
        'mapped' => false,
        'attr' => ['class' => 'content-block-styles'],
        'form_options' => ['block' => $block, 'state' => $state],
      ]));
    }
    $settings
      ->add(TextField::create(self::ANCHOR, $text('anchor', $component?->getAnchor())))
      ->add(TextField::create(self::CSS_CLASS, $text('css_class', $component?->getCssClass())));

    return $mapper;
  }

  /**
   * editorComponent
   * The EditorComponent of a block, null for a block of a Library.
   *
   * @param EditorBlock $block
   *
   * @return EditorComponentInterface|null
   */
  private function editorComponent(EditorBlock $block): ?EditorComponentInterface
  {
    return null === $block->library ? $block->editorComponent : null;
  }

  /**
   * addPlace
   * The hidden inputs written by the editor: candidate, parent, slot, position, state, source of a copy.
   *
   * @param FormMapper  $mapper
   * @param EditorBlock $block
   *
   * @return void
   */
  private function addPlace(FormMapper $mapper, EditorBlock $block): void
  {
    $component = $block->component;
    $hidden = static fn (string $name, string $value): SymfonyField => SymfonyField::create($name, HiddenType::class, [
      'label' => false,
      'mapped' => false,
      'attr' => ['data-content-block-input' => $name],
      'form_options' => ['data' => $value],
    ]);
    $mapper
      ->add($hidden(self::TYPE, (string) $block->candidateKey()))
      ->add($hidden(self::PARENT, (string) $component?->getParent()?->getId()))
      ->add($hidden(self::SLOT, (string) $component?->getSlot()))
      ->add($hidden(self::POSITION, (string) ($component?->getPosition() ?? 0)))
      ->add($hidden(self::ENABLED, null === $component || $component->getIsEnabled() ? '1' : '0'))
      ->add($hidden(self::SOURCE, ''));
  }

  /**
   * addVariant
   * The variant of a block of an EditorComponent with variants (tabs of the editor).
   *
   * @param FormMapper  $mapper
   * @param EditorBlock $block
   *
   * @return void
   */
  private function addVariant(FormMapper $mapper, EditorBlock $block): void
  {
    $editorComponent = $this->editorComponent($block);
    $variants = [];
    foreach (null !== $editorComponent ? $this->texts->variants($editorComponent) : [] as $keyname => $label)
    {
      $variants[$label] = $keyname;
    }
    if ([] === $variants)
    {
      return;
    }
    $current = $block->component?->getVariant();
    $mapper->add(SwitcherField::create(self::VARIANT, $variants, [
      'theme' => SwitcherField::THEME_UNDERLINE,
      'switcher_size' => SwitcherField::SIZE_COMPACT,
      'label' => 'content_block.editor.variant',
      'required' => false,
      'mapped' => false,
      'row_attr' => ['data-content-block-variant' => ''],
      'form_options' => [
        'choice_translation_domain' => false,
        'data' => null !== $current && \in_array($current, $variants, true) ? $current : ($editorComponent->getDefaultVariant() ?? array_values($variants)[0]),
      ],
    ]));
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
      ->setDefault('mapper', fn (Options $options): FormMapper => $this->mapper($options['block'], $options['state']))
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
