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

use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\ContentBlockBundle\Field\Type\ListType;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\FormBundle\View\LayoutViewBuilder;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Editor Component Field Type.
 *
 * An entry of the tree of the fields of an EditorComponent (a field, EditorComponentType): its inputs are the
 * form-bundle fields of the FormMapper of ITS type (option field_mapper: type => FormMapper, built by the admin), added
 * as AustralFormType adds them (FormMapperFields): the type is fixed (a hidden input), only the settings of the type
 * are in the form. The entry is an Austral form (parent AustralFormType): its view has the layout of the mapper of its
 * type (form.vars.austral_layout: groups, fieldsets, order, attributes of the admin), rendered by form_widget(); the
 * form theme of the bundle renders only the frame of the entry (header, place of its children, button "add").
 * The mapper of an entry depends on its data (the type of an existing field, known after its options): the option
 * "mapper" of AustralFormType is an empty FormMapper and the layout is built in finishView() from the mapper of the
 * type.
 * - An existing field: the fields of its type (PRE_SET_DATA).
 * - A field added in the page: the fields of the type submitted (PRE_SUBMIT), from the prototype of its type.
 * - The prototype of the collection (Symfony): gives the prototypes of every type (option field_type), in
 *   form.vars.content_block_type_prototypes, rendered once by the form theme of the bundle (one <template> by type).
 * The view gives the type, its picto, the number of values, the reference of the field (parent of its children in the
 * flat collection) and whether it has children (group, list).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends AbstractType<mixed>
 */
final class EditorComponentFieldType extends AbstractType
{
  /**
   * Name of the hidden input of the type.
   */
  public const string TYPE = 'type';

  /**
   * EditorComponentFieldType constructor
   *
   * @param FormFactoryInterface $formFactory
   */
  public function __construct(private readonly FormFactoryInterface $formFactory)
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
   * {@inheritDoc}
   */
  public function buildForm(FormBuilderInterface $builder, array $options): void
  {
    if (\is_string($options['field_type']))
    {
      FormMapperFields::add($builder, self::mapper($options, $options['field_type']));
      if ($builder->has(self::TYPE))
      {
        $builder->get(self::TYPE)->setData($options['field_type']);
      }

      return;
    }
    $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event) use ($options): void {
      $field = $event->getData();
      if ($field instanceof EditorComponentTypeInterface && null !== $field->getType() && [] === iterator_to_array($event->getForm()))
      {
        FormMapperFields::add($event->getForm(), self::mapper($options, $field->getType()));
      }
    });
    $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event) use ($options): void {
      $form = $event->getForm();
      $data = $event->getData();
      $type = \is_array($data) && \is_string($data[self::TYPE] ?? null) ? $data[self::TYPE] : '';
      // A field added in the page: the fields of the type submitted (a type that is not registered: no field, the
      // keyname is refused by the validation of the tree)
      if (!$form->has(self::TYPE) && \in_array($type, $options['field_types'], true))
      {
        FormMapperFields::add($form, self::mapper($options, $type));
      }
    });
  }

  /**
   * {@inheritDoc}
   */
  public function finishView(FormView $view, FormInterface $form, array $options): void
  {
    $data = $form->getData();
    $type = \is_string($options['field_type']) ? $options['field_type'] : ($data instanceof EditorComponentTypeInterface ? $data->getType() : null);
    if (null === $type && $form->has(self::TYPE))
    {
      $type = \is_string($form->get(self::TYPE)->getData()) ? $form->get(self::TYPE)->getData() : null;
    }
    $view->vars['content_block_field_type'] = $type;
    $view->vars['content_block_field_picto'] = $options['type_pictos'][(string) $type] ?? $options['default_picto'];
    $view->vars['content_block_field_values'] = $data instanceof EditorComponentTypeInterface ? ($options['value_counts'][$data->getId()] ?? 0) : 0;
    // The reference of the field for the parent of its children: its id, the key of a field added in the page
    $view->vars['content_block_field_ref'] = !is_numeric($form->getName()) || !$data instanceof EditorComponentTypeInterface ? $form->getName() : $data->getId();
    $view->vars['content_block_field_parent'] = \in_array($type, [GroupType::getName(), ListType::getName()], true);
    // The layout of the mapper of its type (the mapper of AustralFormType is empty: see the class)
    $view->vars['austral_layout'] = null !== $type && \in_array($type, $options['field_types'], true) ? LayoutViewBuilder::build(self::mapper($options, $type), $view, $data instanceof EditorComponentTypeInterface ? $data : null) : [];
    $view->vars['content_block_type_prototypes'] = [];
    $parent = $form->getParent();
    if (null !== $options['field_type'] || null === $parent || null !== $data || $form->getName() !== $parent->getConfig()->getOption('prototype_name'))
    {
      return;
    }
    // The prototype of the collection: the prototypes of the types, with the same name and parent
    foreach ($options['field_types'] as $fieldType)
    {
      $prototype = $this->formFactory->createNamed($form->getName(), self::class, null, [
        'field_type' => $fieldType,
        'field_types' => $options['field_types'],
        'field_mapper' => $options['field_mapper'],
        'type_pictos' => $options['type_pictos'],
        'default_picto' => $options['default_picto'],
        'data_class' => $options['data_class'],
        'csrf_protection' => false,
      ]);
      $view->vars['content_block_type_prototypes'][$fieldType] = $prototype->setParent($parent)->createView($view->parent);
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setRequired(['field_mapper', 'field_types'])
      ->setDefaults([
        'field_type' => null,
        'type_pictos' => [],
        'default_picto' => 'austral-picto/file',
        'value_counts' => [],
        'label' => false,
        // The fields of an entry are the fields of the mapper of its type (buildForm()), not of this mapper
        'mapper' => static fn (Options $options): FormMapper => new FormMapper('field'),
      ])
      ->setAllowedTypes('field_mapper', \Closure::class)
      ->setAllowedTypes('field_types', 'string[]')
      ->setAllowedTypes('field_type', ['null', 'string'])
      ->setAllowedTypes('type_pictos', 'array')
      ->setAllowedTypes('default_picto', 'string')
      ->setAllowedTypes('value_counts', 'array');
  }

  /**
   * {@inheritDoc}
   */
  public function getBlockPrefix(): string
  {
    return 'austral_content_block_field_entry';
  }

  /**
   * mapper
   * The FormMapper of the fields of a type.
   *
   * @param array<string, mixed> $options
   * @param string               $type
   *
   * @return FormMapper
   */
  private static function mapper(array $options, string $type): FormMapper
  {
    $mapper = ($options['field_mapper'])($type);
    if (!$mapper instanceof FormMapper)
    {
      throw new \LogicException(\sprintf('The option "field_mapper" returns no FormMapper for the type "%s".', $type));
    }

    return $mapper;
  }
}
