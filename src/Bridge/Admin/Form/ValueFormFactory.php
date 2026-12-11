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
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\FieldFormBuilderRegistry;
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\FieldFormContext;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Exception\InvalidFieldValueException;
use Austral\ContentBlockBundle\Field\FieldContext;
use Austral\ContentBlockBundle\Field\FieldTypeInterface;
use Austral\ContentBlockBundle\Field\FieldTypeRegistry;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\ContentBlockBundle\Field\Type\ListType;
use Austral\FormBundle\Field\SymfonyField;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\FormBundle\Mapper\FormMapperFactory;
use Psr\Log\LoggerInterface;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Value Form Factory.
 *
 * The forms of the values of a block (or of a row of a list or a group): for each field of the EditorComponent that
 * stores a value, an Austral form (form-bundle) whose object is the ComponentValue of the field (loaded, or a new one),
 * built by the FieldFormBuilder of its type through the FormMapperFactory (the other bundles complete it:
 * entity-file-bundle configures and uploads the files of the value); a list or a group is a ContentBlockRowsType. Each
 * form is added as a form-bundle field (FormMapperFields): it gets the presentation of the Austral fields.
 *
 * When the form is submitted, the field type normalises the value (FieldTypeInterface::normalize()): an invalid value
 * is an error of its form, translated. The name of the form of a field is its id: the fields keep their values when
 * they are renamed.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ValueFormFactory
{
  /**
   * Name of the forms of the values (prefix of the names of their inputs).
   */
  public const string MAPPER_NAME = 'value';

  /**
   * ValueFormFactory constructor
   *
   * @param FormMapperFactory        $mapperFactory
   * @param FieldTypeRegistry        $fieldTypes
   * @param FieldFormBuilderRegistry $builders
   * @param TranslatorInterface      $translator
   * @param LoggerInterface|null     $logger
   */
  public function __construct(
    private readonly FormMapperFactory $mapperFactory,
    private readonly FieldTypeRegistry $fieldTypes,
    private readonly FieldFormBuilderRegistry $builders,
    private readonly TranslatorInterface $translator,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * addForms
   * Adds the forms of the values of $fields to $builder.
   *
   * @param FormBuilderInterface<mixed>        $builder
   * @param list<EditorComponentTypeInterface> $fields
   * @param EditorBlock                        $block
   * @param EditorState                        $state
   * @param ComponentValueInterface|null       $parent  value of the list or the group of the row
   * @param int|null                           $row     row of the list or the group, null for a new row
   *
   * @return void
   */
  public function addForms(FormBuilderInterface $builder, array $fields, EditorBlock $block, EditorState $state, ?ComponentValueInterface $parent = null, ?int $row = null): void
  {
    foreach ($fields as $field)
    {
      $type = $this->fieldType($field);
      if (null === $type || !$type->hasValue())
      {
        continue;
      }
      $existing = null !== $row || null === $parent ? $block->value($field->getId(), $parent?->getId(), $row ?? 0) : null;
      $value = $existing ?? self::newValue($state, $field);
      if (\in_array($type::getName(), [ListType::getName(), GroupType::getName()], true))
      {
        FormMapperFields::addField($builder, SymfonyField::create($field->getId(), ContentBlockRowsType::class, [
          'label' => false,
          'mapped' => false,
          'form_options' => [
            'field' => $field,
            'block' => $block,
            'state' => $state,
            'list_value' => $value,
          ],
        ]));
        continue;
      }
      $this->create($builder, $field, $type, $value);
    }
  }

  /**
   * fieldType
   * The type of a field, null when it is not registered (a type removed from the application: its values are kept).
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return FieldTypeInterface|null
   */
  public function fieldType(EditorComponentTypeInterface $field): ?FieldTypeInterface
  {
    $name = (string) $field->getType();

    return $this->fieldTypes->has($name) ? $this->fieldTypes->get($name) : null;
  }

  /**
   * options
   * The options of a field resolved by its type, the defaults of the type when they are invalid.
   *
   * @param FieldTypeInterface           $type
   * @param EditorComponentTypeInterface $field
   *
   * @return array<string, mixed>
   */
  public function options(FieldTypeInterface $type, EditorComponentTypeInterface $field): array
  {
    try
    {
      return $this->fieldTypes->resolveOptions($type, $field);
    }
    catch (\Throwable $exception)
    {
      $this->logger?->warning('Content block: the options of the field {field} are not valid, the defaults are used: {message}', ['field' => $field->getId(), 'message' => $exception->getMessage()]);

      return [];
    }
  }

  /**
   * newValue
   *
   * @param EditorState                  $state
   * @param EditorComponentTypeInterface $field
   *
   * @return ComponentValueInterface
   */
  public static function newValue(EditorState $state, EditorComponentTypeInterface $field): ComponentValueInterface
  {
    $class = $state->valueClass;
    $value = new $class();
    $value->setEditorComponentType($field);

    return $value;
  }

  /**
   * create
   * Adds the Austral form of one value to $builder, normalised by its type when it is submitted.
   *
   * @param FormBuilderInterface<mixed>  $builder parent of the form
   * @param EditorComponentTypeInterface $field
   * @param FieldTypeInterface           $type
   * @param ComponentValueInterface      $value
   *
   * @return void
   */
  private function create(FormBuilderInterface $builder, EditorComponentTypeInterface $field, FieldTypeInterface $type, ComponentValueInterface $value): void
  {
    $options = $this->options($type, $field);
    $context = new FieldFormContext($field, $type, $options, $value);
    $fieldBuilder = $this->builders->get($type::getName());
    $mapper = $this->mapperFactory->create(self::MAPPER_NAME, $value::class, $value, static function (FormMapper $mapper) use ($fieldBuilder, $context): void {
      $mapper->setTranslationDomain('austral');
      $fieldBuilder->build($mapper, $context);
    });
    FormMapperFields::addField($builder, SymfonyField::create($field->getId(), AustralFormType::class, [
      'label' => false,
      'mapped' => false,
      'form_options' => [
        'mapper' => $mapper,
        'data' => $value,
        'error_bubbling' => false,
      ],
    ]));
    $form = $builder->get($field->getId());
    $translator = $this->translator;
    $form->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event) use ($type, $field, $options, $value, $translator): void {
      try
      {
        $type->normalize($value, new FieldContext($field, $options));
      }
      catch (InvalidFieldValueException $exception)
      {
        $event->getForm()->addError(new FormError($exception->trans($translator), $exception->getMessageKey(), $exception->getParameters()));
      }
    });
  }
}
