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
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\FormBundle\Field\SymfonyField;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral ContentBlock Row Type.
 *
 * One row of a list or a group: its position (written by the editor when the rows are sorted) and the forms of the
 * values of the children of the field. The row is an Austral form (AustralFormType) whose FormMapper is built from the
 * field (option mapper, default mapper()): its inputs are rendered by the layout of the mapper (form_widget()), the
 * form theme of the bundle renders only its frame (the toolbar of the row).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends AbstractType<mixed>
 */
final class ContentBlockRowType extends AbstractType
{
  /**
   * Name of the input of the position of the row.
   */
  public const string POSITION = '_position';

  /**
   * ContentBlockRowType constructor
   *
   * @param ValueFormFactory $valueForms
   */
  public function __construct(private readonly ValueFormFactory $valueForms)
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
   * The forms of the values are built by AustralFormType (the parent type): the normalisation of each value is added
   * to its form.
   *
   * {@inheritDoc}
   */
  public function buildForm(FormBuilderInterface $builder, array $options): void
  {
    $this->valueForms->listen($builder, self::children($options['field']));
  }

  /**
   * mapper
   * The FormMapper of a row: its position (hidden) and the values of the children of the field.
   *
   * @param Options<array<string, mixed>> $options
   *
   * @return FormMapper
   */
  private function mapper(Options $options): FormMapper
  {
    $mapper = FormMapperFields::mapper('row')->add(SymfonyField::create(self::POSITION, HiddenType::class, [
      'label' => false,
      'mapped' => false,
      'attr' => ['data-content-block-row-position' => ''],
      'form_options' => ['data' => null !== $options['row'] ? (string) $options['row'] : ''],
    ]));
    $this->valueForms->addFields($mapper, self::children($options['field']), $options['block'], $options['state'], $options['list_value'], $options['row']);

    return $mapper;
  }

  /**
   * children
   * The children of the field of the rows, in their order.
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return list<EditorComponentTypeInterface>
   */
  private static function children(EditorComponentTypeInterface $field): array
  {
    $children = array_values($field->getChildren()->toArray());
    usort($children, static fn (EditorComponentTypeInterface $a, EditorComponentTypeInterface $b): int => $a->getPosition() <=> $b->getPosition());

    return $children;
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setRequired(['field', 'block', 'state', 'list_value'])
      ->setDefaults(['row' => null, 'mapped' => false, 'label' => false, 'required' => false, 'error_bubbling' => false])
      ->setDefault('mapper', fn (Options $options): FormMapper => $this->mapper($options))
      ->setAllowedTypes('field', EditorComponentTypeInterface::class)
      ->setAllowedTypes('block', EditorBlock::class)
      ->setAllowedTypes('state', EditorState::class)
      ->setAllowedTypes('list_value', ComponentValueInterface::class)
      ->setAllowedTypes('row', ['null', 'int']);
  }

  /**
   * {@inheritDoc}
   */
  public function getBlockPrefix(): string
  {
    return 'austral_content_block_row';
  }
}
