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
use Austral\ContentBlockBundle\Field\Type\SeparateType;
use Austral\FormBundle\Field\SymfonyField;
use Austral\FormBundle\Field\TemplateField;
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
 * form is a form-bundle field added to the FormMapper of its parent (the values of a block, a row: an AustralFormType),
 * so that it is rendered by the layout of the mapper (form_widget() of the parent). The values of the first level of a
 * block also get the separators of the component (TemplateField) and the variants of their field (data attributes of
 * their row, read by the editor).
 *
 * When the form is submitted, the field type normalises the value (FieldTypeInterface::normalize(), listener added by
 * listen() once the parent is built): an invalid value is an error of its form, translated. The name of the form of a
 * field is its id: the fields keep their values when they are renamed.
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
   * Block prefix of the form of a value (its row in the form theme of the bundle).
   */
  public const string BLOCK_PREFIX = 'austral_content_block_value';

  /**
   * Template of a separator in the values of a block.
   */
  public const string SEPARATE_TEMPLATE = '@AustralContentBlock/admin/form/separate.html.twig';

  /**
   * ValueFormFactory constructor
   *
   * @param FormMapperFactory        $mapperFactory
   * @param FieldTypeRegistry        $fieldTypes
   * @param FieldFormBuilderRegistry $builders
   * @param TranslatorInterface      $translator
   * @param EditorTexts              $texts         names and choices of the fields in the language of the interface
   * @param LoggerInterface|null     $logger
   */
  public function __construct(
    private readonly FormMapperFactory $mapperFactory,
    private readonly FieldTypeRegistry $fieldTypes,
    private readonly FieldFormBuilderRegistry $builders,
    private readonly TranslatorInterface $translator,
    private readonly EditorTexts $texts,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * addFields
   * Adds the fields of the values of $fields to $mapper (the mapper of the values of a block or of a row).
   *
   * @param FormMapper                         $mapper
   * @param list<EditorComponentTypeInterface> $fields
   * @param EditorBlock                        $block
   * @param EditorState                        $state
   * @param ComponentValueInterface|null       $parent value of the list or the group of the row, null for the block
   * @param int|null                           $row    row of the list or the group, null for a new row
   *
   * @return void
   */
  public function addFields(FormMapper $mapper, array $fields, EditorBlock $block, EditorState $state, ?ComponentValueInterface $parent = null, ?int $row = null): void
  {
    $root = null === $parent;
    foreach ($fields as $field)
    {
      // The type of the field (class content-block-field-<type> of its row); the variants of the field: the editor shows
      // the values of the variant chosen (first level only)
      $rowAttr = ['data-field-type' => (string) $field->getType()];
      if ($root)
      {
        $rowAttr['data-content-block-variants'] = implode(' ', array_map('strval', $field->getVariants()));
      }
      if ($root && SeparateType::getName() === $field->getType())
      {
        $mapper->add(TemplateField::create(SeparateType::getName().'_'.$field->getId(), self::SEPARATE_TEMPLATE, [], ['field' => $field, 'row_attr' => $rowAttr]));
        continue;
      }
      $type = $this->fieldType($field);
      if (null === $type || !$type->hasValue())
      {
        continue;
      }
      $existing = null !== $row || null === $parent ? $block->value($field->getId(), $parent?->getId(), $row ?? 0) : null;
      $value = $existing ?? self::newValue($state, $field);
      if (\in_array($type::getName(), [ListType::getName(), GroupType::getName()], true))
      {
        $mapper->add(SymfonyField::create($field->getId(), ContentBlockRowsType::class, [
          'label' => false,
          'mapped' => false,
          'row_attr' => $rowAttr,
          'form_options' => [
            'field' => $field,
            'block' => $block,
            'state' => $state,
            'list_value' => $value,
          ],
        ]));
        continue;
      }
      $mapper->add($this->valueField($field, $type, $value, $rowAttr));
    }
  }

  /**
   * listen
   * Adds to the forms of the values of $fields, children of $builder (built from the mapper of addFields()), the
   * normalisation of the value by its type when it is submitted.
   *
   * @param FormBuilderInterface<mixed>        $builder
   * @param list<EditorComponentTypeInterface> $fields
   *
   * @return void
   */
  public function listen(FormBuilderInterface $builder, array $fields): void
  {
    $translator = $this->translator;
    foreach ($fields as $field)
    {
      $type = $this->fieldType($field);
      if (null === $type || !$type->hasValue() || \in_array($type::getName(), [ListType::getName(), GroupType::getName()], true) || !$builder->has($field->getId()))
      {
        continue;
      }
      $options = $this->options($type, $field);
      $builder->get($field->getId())->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event) use ($type, $field, $options, $translator): void {
        $value = $event->getForm()->getData();
        if (!$value instanceof ComponentValueInterface)
        {
          return;
        }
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
   * The options of a field resolved by its type, the defaults of the type when they are invalid; the labels of its
   * choices in the language of the interface.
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
      $options = $this->fieldTypes->resolveOptions($type, $field);
    }
    catch (\Throwable $exception)
    {
      $this->logger?->warning('Content block: the options of the field {field} are not valid, the defaults are used: {message}', ['field' => $field->getId(), 'message' => $exception->getMessage()]);

      return [];
    }
    if (\is_array($options['choices'] ?? null))
    {
      $options['choices'] = $this->texts->choices($field, $options['choices']);
    }

    return $options;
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
   * valueForm
   * The field of the Austral form of one value, out of an editor (the MCP server reads the fields of a value with it,
   * and describes them): the same form as in the editor (valueField()). Null for a field without value of its own: a
   * type not registered, a separator, a list or a group (the forms of their rows are values).
   *
   * @param EditorComponentTypeInterface $field
   * @param ComponentValueInterface      $value value of the field, new or loaded
   *
   * @return SymfonyField|null
   */
  public function valueForm(EditorComponentTypeInterface $field, ComponentValueInterface $value): ?SymfonyField
  {
    $type = $this->fieldType($field);
    if (null === $type || !$type->hasValue() || \in_array($type::getName(), [ListType::getName(), GroupType::getName()], true))
    {
      return null;
    }

    return $this->valueField($field, $type, $value, ['data-field-type' => (string) $field->getType()]);
  }

  /**
   * valueField
   * The field of the Austral form of one value (its object: the value), built by the FieldFormBuilder of its type.
   *
   * @param EditorComponentTypeInterface $field
   * @param FieldTypeInterface           $type
   * @param ComponentValueInterface      $value
   * @param array<string, string>        $rowAttr attributes of its row
   *
   * @return SymfonyField
   */
  private function valueField(EditorComponentTypeInterface $field, FieldTypeInterface $type, ComponentValueInterface $value, array $rowAttr): SymfonyField
  {
    $context = new FieldFormContext($field, $type, $this->options($type, $field), $value, $this->texts->name($field));
    $fieldBuilder = $this->builders->get($type::getName());
    $mapper = $this->mapperFactory->create(self::MAPPER_NAME, $value::class, $value, static function (FormMapper $mapper) use ($fieldBuilder, $context): void {
      $mapper->setTranslationDomain('austral')->setDefaultFieldsetWrapped(false);
      $fieldBuilder->build($mapper, $context);
    });

    return SymfonyField::create($field->getId(), AustralFormType::class, [
      'label' => false,
      'mapped' => false,
      'row_attr' => $rowAttr,
      'form_options' => [
        'mapper' => $mapper,
        'data' => $value,
        'error_bubbling' => false,
        // Its row: the frame of a value in the editor (form theme of the bundle), its content the layout of its mapper
        'block_prefix' => self::BLOCK_PREFIX,
      ],
    ]);
  }
}
