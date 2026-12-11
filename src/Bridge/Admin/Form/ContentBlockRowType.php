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
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral ContentBlock Row Type.
 *
 * One row of a list or a group: its position (written by the editor when the rows are sorted) and the forms of the
 * values of the children of the field. The input of the position is a form-bundle field (FormMapperFields).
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
  public function buildForm(FormBuilderInterface $builder, array $options): void
  {
    /** @var EditorComponentTypeInterface $field */
    $field = $options['field'];
    FormMapperFields::add($builder, FormMapperFields::mapper('row')->add(SymfonyField::create(self::POSITION, HiddenType::class, [
      'label' => false,
      'mapped' => false,
      'attr' => ['data-content-block-row-position' => ''],
      'form_options' => ['data' => null !== $options['row'] ? (string) $options['row'] : ''],
    ])));
    $children = array_values($field->getChildren()->toArray());
    usort($children, static fn (EditorComponentTypeInterface $a, EditorComponentTypeInterface $b): int => $a->getPosition() <=> $b->getPosition());
    $this->valueForms->addForms($builder, $children, $options['block'], $options['state'], $options['list_value'], $options['row']);
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setRequired(['field', 'block', 'state', 'list_value'])
      ->setDefaults(['row' => null, 'mapped' => false, 'label' => false, 'required' => false, 'error_bubbling' => false])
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
