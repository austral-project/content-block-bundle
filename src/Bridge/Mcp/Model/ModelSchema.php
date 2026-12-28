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

namespace Austral\ContentBlockBundle\Bridge\Mcp\Model;

use Austral\ContentBlockBundle\Bridge\Admin\Admin\EditorComponentAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Model\RestrictionModel;
use Austral\ContentBlockBundle\DataProvider\DataProviderRegistry;
use Austral\ContentBlockBundle\DependencyInjection\Configuration;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Field\FieldTypeRegistry;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\McpBundle\Translation\McpTranslator;

/**
 * Austral Model Schema.
 *
 * The JSON Schema of the format of the models (ModelReader): the general properties (with the channels, the style
 * axes, the categories and the data providers of the configuration), the fields with the options of the field types,
 * and the operations of content_block_model_update. A field is defined once (the definition "field" of the schema of
 * the tool, DEFINITIONS): the fields of a group or a list refer to it; the levels of the admin
 * (EditorComponentAdmin::FIELDS_DEPTH) are checked by the tools. The properties read only (ids, usage, values) are
 * accepted and ignored: the format read is sent back as it is.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class ModelSchema
{
  /**
   * The keyword of the definitions of a schema (JSON Schema 2020-12).
   */
  public const string DEFINITIONS = '$defs';

  /**
   * The reference of the definition of a field, in the schema of a tool.
   */
  public const string FIELD_REF = '#/$defs/field';

  /**
   * ModelSchema constructor
   *
   * @param McpTranslator                       $translator
   * @param FieldTypeRegistry                   $fieldTypes
   * @param DataProviderRegistry                $dataProviders
   * @param array<string, array<string, mixed>> $channels      austral_content_block.channels
   * @param array<string, array<string, mixed>> $styleAxes     austral_content_block.style_axes
   * @param array<string, array<string, mixed>> $categories    austral_content_block.categories
   */
  public function __construct(
    private readonly McpTranslator $translator,
    private readonly FieldTypeRegistry $fieldTypes,
    private readonly DataProviderRegistry $dataProviders,
    private readonly array $channels,
    private readonly array $styleAxes,
    private readonly array $categories = [],
  ) {
  }

  /**
   * reference
   * The model asked by its id or its keyname.
   *
   * @return array<string, array<string, mixed>>
   */
  public function reference(): array
  {
    return [
      ModelAccess::ARGUMENT_KEYNAME => ['type' => 'string', 'description' => $this->text('keyname_argument')],
      ModelAccess::ARGUMENT_ID => ['type' => 'string', 'description' => $this->text('id_argument')],
    ];
  }

  /**
   * definitions
   * The definitions of the schema of a tool (the key DEFINITIONS of its root): a field.
   *
   * @return array<string, array<string, mixed>>
   */
  public function definitions(): array
  {
    return ['field' => $this->field()];
  }

  /**
   * model
   * A whole model: its general properties and its fields.
   *
   * @return array<string, mixed>
   */
  public function model(): array
  {
    $properties = $this->properties();
    $properties['fields'] = ['type' => 'array', 'maxItems' => ModelEditor::MAX_FIELDS, 'items' => self::newField(), 'description' => $this->text('fields')];

    return ['type' => 'object', 'properties' => $properties, 'required' => ['name', 'category'], 'additionalProperties' => false, 'description' => $this->text('model')];
  }

  /**
   * operation
   * An operation of content_block_model_update.
   *
   * @return array<string, mixed>
   */
  public function operation(): array
  {
    return [
      'type' => 'object',
      'properties' => [
        'op' => ['type' => 'string', 'enum' => array_keys(ModelEditor::OPERATIONS), 'description' => $this->text('op')],
        'properties' => ['type' => 'object', 'description' => $this->text('operation_properties')],
        'field' => ['type' => ['string', 'object'], 'description' => $this->text('operation_field')],
        'parent' => ['type' => ['string', 'null'], 'description' => $this->text('parent')],
        'index' => ['type' => 'integer', 'minimum' => 0, 'description' => $this->text('index')],
      ],
      'required' => ['op'],
      'additionalProperties' => false,
      'allOf' => [
        ['if' => ['properties' => ['op' => ['const' => ModelEditor::OP_SET]]], 'then' => ['required' => ['properties'], 'properties' => ['properties' => ['type' => 'object', 'properties' => $this->properties(), 'additionalProperties' => false]]]],
        ['if' => ['properties' => ['op' => ['const' => ModelEditor::OP_FIELD_ADD]]], 'then' => ['required' => ['field'], 'properties' => ['field' => self::newField()]]],
        // The properties of a field, as a field is added: the same bounds
        ['if' => ['properties' => ['op' => ['const' => ModelEditor::OP_FIELD_UPDATE]]], 'then' => ['required' => ['field', 'properties'], 'properties' => ['field' => ['type' => 'string'], 'properties' => ['$ref' => self::FIELD_REF]]]],
        ['if' => ['properties' => ['op' => ['enum' => [ModelEditor::OP_FIELD_MOVE, ModelEditor::OP_FIELD_REMOVE]]]], 'then' => ['required' => ['field'], 'properties' => ['field' => ['type' => 'string']]]],
      ],
    ];
  }

  /**
   * properties
   * The general properties of a model.
   *
   * @return array<string, array<string, mixed>>
   */
  private function properties(): array
  {
    $templates = [];
    foreach ($this->channels as $channel => $definition)
    {
      $templates[(string) $channel] = Configuration::FORMAT_JSON === ($definition['format'] ?? Configuration::FORMAT_HTML) ? ['type' => 'boolean'] : ['type' => ['string', 'null'], 'maxLength' => 255];
    }
    // The values of each axis in the description (the tools check them): the schema stays small with many axes
    $axes = [];
    foreach ($this->styleAxes as $axis => $definition)
    {
      $axes[] = $axis.' ('.implode(', ', array_map('strval', \is_array($definition['values'] ?? null) ? $definition['values'] : [])).')';
    }
    $properties = [
      'id' => ['type' => 'string', 'description' => $this->text('read_only')],
      'keyname' => ['type' => ['string', 'null'], 'maxLength' => 255, 'description' => $this->text('keyname')],
      'name' => ['type' => 'string', 'maxLength' => 255, 'description' => $this->text('name')],
      'description' => ['type' => ['string', 'null'], 'maxLength' => EditorComponentInterface::DESCRIPTION_MAX_LENGTH, 'description' => $this->text('description')],
      'category' => ['type' => 'string', 'description' => $this->text('category', ['%categories%' => implode(', ', array_map('strval', array_keys($this->categories))) ?: '-'])],
      'enabled' => ['type' => 'boolean', 'description' => $this->text('enabled')],
      'container' => ['type' => 'boolean', 'description' => $this->text('container')],
      'renderCache' => ['type' => 'boolean', 'description' => $this->text('render_cache')],
      'templates' => ['type' => 'object', 'properties' => (object) $templates, 'additionalProperties' => false, 'description' => $this->text('templates')],
    ];
    if ([] !== $this->dataProviders->getNames())
    {
      $properties['dataProvider'] = ['type' => ['string', 'null'], 'enum' => [...$this->dataProviders->getNames(), null], 'description' => $this->text('data_provider')];
    }

    return $properties + [
      'variants' => [
        'type' => 'array',
        'items' => [
          'type' => 'object',
          'properties' => [
            'keyname' => ['type' => 'string', 'maxLength' => 64],
            'label' => ['type' => 'string', 'maxLength' => 255],
            'default' => ['type' => 'boolean'],
            'translations' => $this->translations(['label']),
          ],
          'required' => ['keyname'],
          'additionalProperties' => false,
        ],
        'description' => $this->text('variants'),
      ],
      'styles' => [
        'type' => 'object',
        'propertyNames' => ['enum' => array_map('strval', array_keys($this->styleAxes))],
        'additionalProperties' => [
          'type' => ['object', 'null'],
          'properties' => ['values' => ['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 1], 'default' => ['type' => ['string', 'null']]],
          'required' => ['values'],
          'additionalProperties' => false,
        ],
        'description' => $this->text('styles', ['%axes%' => implode('; ', $axes) ?: '-']),
      ],
      'accepts' => ['type' => 'object', 'properties' => $this->accepts(true), 'additionalProperties' => false, 'description' => $this->text('accepts')],
      'restrictions' => [
        'type' => 'array',
        'items' => [
          'type' => 'object',
          'properties' => [
            'condition' => ['type' => 'string', 'enum' => [RestrictionModel::INCLUDE, RestrictionModel::EXCLUDE]],
            'owner' => ['type' => 'string'],
            'ownerId' => ['type' => 'string'],
            'area' => ['type' => 'string'],
            'container' => ['type' => 'string'],
          ],
          'additionalProperties' => false,
        ],
        'description' => $this->text('restrictions'),
      ],
      'translations' => $this->translations(['name', 'description']),
      'usage' => ['type' => 'object', 'description' => $this->text('read_only')],
    ];
  }

  /**
   * field
   * The definition of a field (no property required: the properties of field_update), the fields of a group or a list
   * referring to it.
   *
   * @return array<string, mixed>
   */
  private function field(): array
  {
    return [
      'type' => 'object',
      'properties' => [
        'id' => ['type' => 'string', 'description' => $this->text('read_only')],
        'keyname' => ['type' => 'string', 'maxLength' => 255, 'description' => $this->text('field_keyname')],
        'name' => ['type' => 'string', 'maxLength' => EditorComponentAdmin::FIELD_NAME_MAX_LENGTH],
        'type' => ['type' => 'string', 'enum' => $this->fieldTypes->getNames(), 'description' => $this->text('field_type')],
        'required' => ['type' => 'boolean'],
        'hideLabel' => ['type' => 'boolean'],
        'variants' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => $this->text('field_variants')],
        'jsonLdRole' => ['type' => ['string', 'null'], 'description' => $this->text('json_ld_role')],
        'options' => ['type' => 'object', 'properties' => $this->options(), 'additionalProperties' => false, 'description' => $this->text('options')],
        'translations' => $this->translations(['name', 'choices']),
        'values' => ['type' => 'integer', 'description' => $this->text('read_only')],
        'fields' => ['type' => 'array', 'items' => self::newField(), 'description' => $this->text('field_fields')],
      ],
      'additionalProperties' => false,
    ];
  }

  /**
   * newField
   * A field given whole (added): its keyname and its type required.
   *
   * @return array<string, mixed>
   */
  private static function newField(): array
  {
    return ['$ref' => self::FIELD_REF, 'required' => ['keyname', 'type']];
  }

  /**
   * options
   * The options of the field types.
   *
   * @return array<string, array<string, mixed>>
   */
  private function options(): array
  {
    $strings = ['type' => ['array', 'null'], 'items' => ['type' => 'string']];
    $number = ['type' => ['number', 'null']];
    $schemas = [
      'tags' => $strings,
      'languages' => $strings,
      'choices' => ['type' => ['object', 'null'], 'additionalProperties' => ['type' => 'string']],
      'multiple' => ['type' => ['boolean', 'null']],
      'expanded' => ['type' => ['boolean', 'null']],
      'min' => $number,
      'max' => $number,
      'step' => $number,
      'ratio' => ['type' => ['string', 'null']],
      'palette' => $strings,
      'entityClass' => ['type' => ['string', 'null']],
      GroupType::OPTION_DIRECTION => ['type' => ['string', 'null'], 'enum' => [GroupType::DIRECTION_COL, GroupType::DIRECTION_ROW, null]],
      GroupType::OPTION_SLOT => ['type' => ['boolean', 'null']],
      GroupType::OPTION_ACCEPTS => ['type' => ['object', 'null'], 'properties' => $this->accepts(false), 'additionalProperties' => false],
    ];
    foreach ($schemas as $option => $schema)
    {
      $types = EditorComponentAdmin::OPTION_TYPES[$option];
      $schemas[$option]['description'] = $this->text("option_{$option}", ['%types%' => implode(', ', $types)]);
    }

    return $schemas;
  }

  /**
   * accepts
   * What a container (with "blocks") or a slot group accepts.
   *
   * @param bool $blocks
   *
   * @return array<string, array<string, mixed>>
   */
  private function accepts(bool $blocks): array
  {
    $accepts = $blocks ? ['blocks' => ['type' => 'boolean']] : [];

    return $accepts + [
      'categories' => ['type' => 'array', 'items' => ['type' => 'string']],
      'components' => ['type' => 'array', 'items' => ['type' => 'string']],
      'layout' => ['type' => 'boolean'],
      'libraries' => ['type' => 'boolean'],
    ];
  }

  /**
   * translations
   * The texts in the other languages of the interface, by language.
   *
   * @param list<string> $keys
   *
   * @return array<string, mixed>
   */
  private function translations(array $keys): array
  {
    $texts = [];
    foreach ($keys as $key)
    {
      $texts[$key] = 'choices' === $key ? ['type' => ['object', 'null'], 'additionalProperties' => ['type' => 'string']] : ['type' => ['string', 'null'], 'maxLength' => 'description' === $key ? EditorComponentInterface::DESCRIPTION_MAX_LENGTH : 255];
    }

    return [
      'type' => 'object',
      'additionalProperties' => ['type' => ['object', 'null'], 'properties' => $texts, 'additionalProperties' => false],
      'description' => $this->text('translations'),
    ];
  }

  /**
   * text
   *
   * @param string                $key
   * @param array<string, string> $parameters
   *
   * @return string
   */
  private function text(string $key, array $parameters = []): string
  {
    return $this->translator->trans("content_block.mcp.model_schema.{$key}", $parameters + [
      '%separator%' => ModelEditor::PATH_SEPARATOR,
      '%max_fields%' => (string) ModelEditor::MAX_FIELDS,
      '%depth%' => (string) EditorComponentAdmin::FIELDS_DEPTH,
    ]);
  }
}
