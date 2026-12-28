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

namespace Austral\ContentBlockBundle\Bridge\Mcp\Schema;

use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockRowsType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\FormMapperFields;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ValueFormFactory;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Field\FieldContext;
use Austral\ContentBlockBundle\Field\Type\FileType;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\ContentBlockBundle\Field\Type\ImageType;
use Austral\ContentBlockBundle\Field\Type\ListType;
use Austral\ContentBlockBundle\Field\Type\NumberType;
use Austral\ContentBlockBundle\Field\Type\ObjectsType;
use Austral\ContentBlockBundle\Field\Type\ObjectType;
use Austral\ContentBlockBundle\Field\Type\WysiwygType;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\McpBundle\Module\McpModuleDefinition;
use Austral\McpBundle\Schema\ExposedField;
use Austral\McpBundle\Schema\FieldSchemaFactory;
use Austral\McpBundle\Translation\McpTranslator;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;

/**
 * Austral Value Schema Factory.
 *
 * The JSON Schema of the value of a field of a component, read from the form of the value in the editor of the blocks
 * (ValueFormFactory::valueForm(), the FieldFormBuilder of its type) by FieldSchemaFactory of mcp-bundle, as the fields of
 * the modules: the inputs of the form, by name (a value with one input is this input, flattened). The inputs that
 * cannot be sent as JSON are completed by an own format:
 * - image: {"url", "alt"}, file: {"url"}: the URL read keeps the file (the alternative text can change alone, or stay
 *   null), the public URL in https of a new file replaces it (a new image needs its alternative text); null removes it;
 * - object: "<Class>:<id>", objects: a list of them; the internal link of a button (linkEntityKey) too;
 * - list and group: a list of rows [{"row": 0, "values": {…}}], the values of the children by keyname;
 * - wysiwyg: HTML, cleaned on the server (the tags kept are given), its internal links #INTERNAL_LINK_<Class>:<id>#.
 *
 * The same format is read by the MCP tools (ValueReader) and accepted to change the blocks.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ValueSchemaFactory
{
  /**
   * Name of the synthetic MCP module of the values (FieldSchemaFactory reads the fields of a module).
   */
  public const string DEFINITION = 'content_block';

  /**
   * Inputs of a value never exposed: completed by entity-file-bundle for the files (name, alternative text), read
   * by the own format of an image or a file.
   */
  public const array EXCLUDED = ['imageReelname', 'imageAlt', 'fileReelname'];

  /**
   * Pattern of a reference to an object or an internal link: "<Class>:<id>" (short classname of the target).
   */
  public const string REFERENCE_PATTERN = '^[A-Za-z][A-Za-z0-9_]*:[A-Za-z0-9_-]{1,64}$';

  /**
   * Input of the internal link of a button.
   */
  public const string LINK_ENTITY_KEY = 'linkEntityKey';

  /**
   * Input of the file of a button.
   */
  public const string LINK_FILE = 'file';

  /**
   * Type of the field "button" (a link).
   */
  public const string TYPE_BUTTON = 'button';

  /**
   * Start of an internal link in the HTML of a wysiwyg: #INTERNAL_LINK_<Class>:<id>#.
   */
  public const string INTERNAL_LINK = '#INTERNAL_LINK_';

  /**
   * Characters of a text typed by the administrators (a name, a label, a help) given to the AI, at most.
   */
  public const int TEXT_MAX_LENGTH = 500;

  /**
   * @var McpModuleDefinition synthetic module of the values
   */
  private readonly McpModuleDefinition $definition;

  /**
   * ValueSchemaFactory constructor
   *
   * @param ValueFormFactory                      $valueForms
   * @param FieldSchemaFactory                    $fieldSchemas
   * @param FormFactoryInterface                  $formFactory
   * @param McpTranslator                         $translator
   * @param class-string<ComponentValueInterface> $valueClass   class of the ComponentValues of the application
   */
  public function __construct(
    private readonly ValueFormFactory $valueForms,
    private readonly FieldSchemaFactory $fieldSchemas,
    private readonly FormFactoryInterface $formFactory,
    private readonly McpTranslator $translator,
    private readonly string $valueClass,
  ) {
    $this->definition = new McpModuleDefinition(self::DEFINITION, self::DEFINITION, exclude: self::EXCLUDED);
  }

  /**
   * schema
   * The JSON Schema of the value of a field.
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return array<string, mixed>|null null for a field without value (separator, type not registered)
   */
  public function schema(EditorComponentTypeInterface $field): ?array
  {
    $type = $this->valueForms->fieldType($field);
    if (null === $type || !$type->hasValue())
    {
      return null;
    }
    $schema = match ($type::getName())
    {
      ListType::getName(), GroupType::getName() => $this->rowsSchema($field),
      ImageType::getName() => $this->fileSchema(true),
      FileType::getName() => $this->fileSchema(false),
      ObjectType::getName() => ['type' => ['string', 'null'], 'pattern' => self::REFERENCE_PATTERN, 'description' => $this->referenceDescription('content_block.mcp.schema.reference', $field)],
      ObjectsType::getName() => $this->objectsSchema($field),
      default => $this->formSchema($field),
    };
    if (null === $schema)
    {
      return null;
    }
    $schema['title'] ??= (string) ($field->getName() ?? $field->getKeyname());

    return $this->bounded($this->withBounds($schema, $field));
  }

  /**
   * children
   * The children of a list or a group, in their order (as ContentBlockRowType).
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return list<EditorComponentTypeInterface>
   */
  public function children(EditorComponentTypeInterface $field): array
  {
    $children = array_values($field->getChildren()->toArray());
    usort($children, static fn (EditorComponentTypeInterface $a, EditorComponentTypeInterface $b): int => $a->getPosition() <=> $b->getPosition());

    return $children;
  }

  /**
   * isRows
   * A list or a group: its value is its rows.
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return bool
   */
  public function isRows(EditorComponentTypeInterface $field): bool
  {
    return \in_array($field->getType(), [ListType::getName(), GroupType::getName()], true);
  }

  /**
   * maxRows
   * The most rows of a list or a group: one for a group; the option max of a list, ContentBlockRowsType::MAX_ROWS
   * without.
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return int
   */
  public function maxRows(EditorComponentTypeInterface $field): int
  {
    if (GroupType::getName() === $field->getType())
    {
      return 1;
    }
    $max = $field->getOption('max');

    return \is_int($max) && $max > 0 ? min($max, ContentBlockRowsType::MAX_ROWS) : ContentBlockRowsType::MAX_ROWS;
  }

  /**
   * text
   * A text typed by the administrators given to the AI: TEXT_MAX_LENGTH characters at most.
   *
   * @param string $text
   *
   * @return string
   */
  public function text(string $text): string
  {
    return mb_strlen($text) > self::TEXT_MAX_LENGTH ? mb_substr($text, 0, self::TEXT_MAX_LENGTH - 1).'…' : $text;
  }

  /**
   * exposedFields
   * The inputs of the form of a value exposed to the AI, by name (FieldSchemaFactory, less EXCLUDED).
   *
   * @param FormInterface<mixed> $form form of a value (ValueFormFactory)
   *
   * @return array<string, ExposedField>
   */
  public function exposedFields(FormInterface $form): array
  {
    return $this->fieldSchemas->exposedFields($this->definition, $form);
  }

  /**
   * valueForm
   * The form of the value of a field, out of an editor.
   *
   * @param EditorComponentTypeInterface $field
   * @param ComponentValueInterface|null $value null for a new value
   *
   * @return FormInterface<mixed>|null null for a field without value of its own
   */
  public function valueForm(EditorComponentTypeInterface $field, ?ComponentValueInterface $value = null): ?FormInterface
  {
    if (null === $value)
    {
      $value = new ($this->valueClass)();
      $value->setEditorComponentType($field);
    }
    $valueField = $this->valueForms->valueForm($field, $value);
    if (null === $valueField)
    {
      return null;
    }

    // The form of a value is an Austral form whose object is the value (ValueFormFactory)
    return $this->formFactory->createNamed($valueField->getName(), AustralFormType::class, $value, FormMapperFields::options($valueField));
  }

  /**
   * formSchema
   * The schema read from the form of the value: its inputs exposed, one input flattened.
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return array<string, mixed>|null
   */
  private function formSchema(EditorComponentTypeInterface $field): ?array
  {
    $form = $this->valueForm($field);
    if (null === $form)
    {
      return null;
    }
    $properties = array_map(static fn (ExposedField $exposed): array => $exposed->getSchema(), $this->exposedFields($form));
    if (WysiwygType::getName() === $field->getType())
    {
      foreach ($properties as $name => $property)
      {
        $property['description'] = trim(((string) ($property['description'] ?? '')).' '.$this->translator->trans('content_block.mcp.schema.wysiwyg'));
        $properties[$name] = $property;
      }
    }
    if (self::TYPE_BUTTON === $field->getType())
    {
      $properties[self::LINK_ENTITY_KEY] = ['type' => ['string', 'null'], 'pattern' => self::REFERENCE_PATTERN, 'description' => $this->translator->trans('content_block.mcp.schema.link')];
      $properties[self::LINK_FILE] = $this->fileSchema(false);
    }
    if ([] === $properties)
    {
      return null;
    }
    if (1 === \count($properties))
    {
      return array_values($properties)[0];
    }

    return ['type' => 'object', 'properties' => $properties, 'additionalProperties' => false];
  }

  /**
   * rowsSchema
   * A list or a group: its rows, the values of its children by keyname.
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return array<string, mixed>
   */
  private function rowsSchema(EditorComponentTypeInterface $field): array
  {
    $properties = [];
    foreach ($this->children($field) as $child)
    {
      $schema = $this->schema($child);
      if (null !== $schema)
      {
        $properties[(string) $child->getKeyname()] = $schema;
      }
    }
    $group = GroupType::getName() === $field->getType();

    return [
      'type' => 'array',
      'description' => $this->translator->trans($group ? 'content_block.mcp.schema.group' : 'content_block.mcp.schema.list'),
      'items' => [
        'type' => 'object',
        'properties' => [
          'row' => ['type' => 'integer', 'minimum' => 0, 'description' => $this->translator->trans('content_block.mcp.schema.row')],
          'values' => ['type' => 'object', 'properties' => [] !== $properties ? $properties : new \stdClass(), 'additionalProperties' => false],
        ],
        'required' => ['values'],
        'additionalProperties' => false,
      ],
      'maxItems' => $this->maxRows($field),
    ];
  }

  /**
   * fileSchema
   * An image ({url, alt}) or a file ({url}): the URL read (unchanged), or the public URL in https of a new file; null
   * removes it. The alternative text of an image can be changed alone, and stay null while the URL is the one read; a
   * new image needs it.
   *
   * @param bool $image
   *
   * @return array<string, mixed>
   */
  private function fileSchema(bool $image): array
  {
    $properties = ['url' => ['type' => 'string', 'format' => 'uri', 'description' => $this->translator->trans('content_block.mcp.schema.url')]];
    if ($image)
    {
      $properties['alt'] = ['type' => ['string', 'null'], 'minLength' => 1, 'description' => $this->translator->trans('content_block.mcp.schema.alt')];
    }

    return [
      'type' => ['object', 'null'],
      'properties' => $properties,
      'required' => ['url'],
      'additionalProperties' => false,
      'description' => $this->translator->trans($image ? 'content_block.mcp.schema.image' : 'content_block.mcp.schema.file'),
    ];
  }

  /**
   * objectsSchema
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return array<string, mixed>
   */
  private function objectsSchema(EditorComponentTypeInterface $field): array
  {
    $schema = [
      'type' => 'array',
      'items' => ['type' => 'string', 'pattern' => self::REFERENCE_PATTERN],
      'description' => $this->referenceDescription('content_block.mcp.schema.references', $field),
    ];
    $max = $field->getOption('max');
    if (\is_int($max) && $max > 0)
    {
      $schema['maxItems'] = $max;
    }

    return $schema;
  }

  /**
   * referenceDescription
   * The description of an object or of a list of objects, with the class of the objects of the field when it has one.
   *
   * @param string                       $key
   * @param EditorComponentTypeInterface $field
   *
   * @return string
   */
  private function referenceDescription(string $key, EditorComponentTypeInterface $field): string
  {
    $type = $this->valueForms->fieldType($field);
    $class = null !== $type ? ObjectType::entityClass(new FieldContext($field, $this->valueForms->options($type, $field))) : null;
    $description = $this->translator->trans($key);

    return null !== $class ? $description.' '.$this->translator->trans('content_block.mcp.schema.class', ['%class%' => substr((string) strrchr('\\'.$class, '\\'), 1)]) : $description;
  }

  /**
   * withBounds
   * The bounds of the options of the field that the form does not give: the minimum, the maximum and the step of a
   * number, the fewest rows of a list.
   *
   * @param array<string, mixed>         $schema
   * @param EditorComponentTypeInterface $field
   *
   * @return array<string, mixed>
   */
  private function withBounds(array $schema, EditorComponentTypeInterface $field): array
  {
    if (NumberType::getName() === $field->getType())
    {
      foreach (['min' => 'minimum', 'max' => 'maximum', 'step' => 'multipleOf'] as $option => $keyword)
      {
        $bound = $field->getOption($option);
        if ((\is_int($bound) || \is_float($bound)) && ('multipleOf' !== $keyword || $bound > 0))
        {
          $schema[$keyword] = $bound;
        }
      }
    }
    $min = $field->getOption('min');
    if (ListType::getName() === $field->getType() && \is_int($min) && $min > 0)
    {
      $schema['minItems'] = $min;
    }

    return $schema;
  }

  /**
   * bounded
   * The titles and the descriptions of a schema (typed by the administrators: names, helps, labels of the choices)
   * with TEXT_MAX_LENGTH characters at most.
   *
   * @param array<string, mixed> $schema
   *
   * @return array<string, mixed>
   */
  private function bounded(array $schema): array
  {
    foreach ($schema as $key => $value)
    {
      if (\in_array($key, ['title', 'description'], true) && \is_string($value))
      {
        $schema[$key] = $this->text($value);
      }
      elseif (\is_array($value))
      {
        $schema[$key] = $this->bounded($value);
      }
    }

    return $schema;
  }
}
