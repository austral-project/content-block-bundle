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
use Austral\ContentBlockBundle\Field\FieldTypeRegistry;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\ContentBlockBundle\Field\Type\ListType;

/**
 * Austral Model Editor.
 *
 * The model asked by the tools of the models, in the format of ModelReader, before it is submitted to the form of the
 * module of the components (ModelFormData):
 * - creation: the general properties and the tree of the fields given, from the model read on a new component;
 * - update: the operations applied in their order to the model read: "set" (general properties), "field_add",
 *   "field_update", "field_move", "field_remove".
 * The rules of the format are checked here, each error with its operation, its field and its property: the properties
 * of the model and of an operation, the type of a field (registered, never changed), the references of the fields (an
 * id, or the path of the keynames: "items.title"), their place (a group or a list, without cycle, within the depth of
 * the admin), the keynames of the fields (the format of the admin, unique in a level: they make the paths), the number
 * of fields. The values of the properties are checked by ModelValues. The other rules of the admin (templates, slots,
 * roles JSON-LD...) are checked by the form.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class ModelEditor
{
  /**
   * Operation: the general properties of the model.
   */
  public const string OP_SET = 'set';

  /**
   * Operation: a new field (and its fields).
   */
  public const string OP_FIELD_ADD = 'field_add';

  /**
   * Operation: the properties of a field.
   */
  public const string OP_FIELD_UPDATE = 'field_update';

  /**
   * Operation: a field (and its fields) at another place.
   */
  public const string OP_FIELD_MOVE = 'field_move';

  /**
   * Operation: a field removed, with its fields and their values.
   */
  public const string OP_FIELD_REMOVE = 'field_remove';

  /**
   * The properties of each operation.
   */
  public const array OPERATIONS = [
    self::OP_SET => ['op', 'properties'],
    self::OP_FIELD_ADD => ['op', 'parent', 'index', 'field'],
    self::OP_FIELD_UPDATE => ['op', 'field', 'properties'],
    self::OP_FIELD_MOVE => ['op', 'field', 'parent', 'index'],
    self::OP_FIELD_REMOVE => ['op', 'field'],
  ];

  /**
   * The general properties of a model.
   */
  public const array PROPERTIES = ['keyname', 'name', 'description', 'category', 'enabled', 'container', 'renderCache', 'templates', 'dataProvider', 'variants', 'styles', 'accepts', 'restrictions', 'translations'];

  /**
   * The properties of a field.
   */
  public const array FIELD_PROPERTIES = ['keyname', 'name', 'type', 'required', 'hideLabel', 'variants', 'jsonLdRole', 'options', 'translations', 'fields'];

  /**
   * The properties read only, ignored when they are sent (the format read is accepted as it is).
   */
  public const array READ_ONLY = ['id', 'usage', 'values'];

  /**
   * Fields of a model, at most (all the levels).
   */
  public const int MAX_FIELDS = 100;

  /**
   * Separator of the keynames of the path of a field.
   */
  public const string PATH_SEPARATOR = '.';

  /**
   * ModelEditor constructor
   *
   * @param FieldTypeRegistry $fieldTypes
   * @param ModelValues       $values
   */
  public function __construct(
    private readonly FieldTypeRegistry $fieldTypes,
    private readonly ModelValues $values,
  ) {
  }

  /**
   * create
   * The model given to the creation, from the model read on a new component: its general properties, then its fields
   * (their ids ignored).
   *
   * @param array<string, mixed> $base    the model read on a new component (ModelReader, as JSON)
   * @param array<string, mixed> $model   the model given
   * @param ModelChanges         $changes
   *
   * @return array<string, mixed>
   */
  public function create(array $base, array $model, ModelChanges $changes): array
  {
    $state = $base;
    $state['fields'] = [];
    $changes->focus(null, null);
    $this->set($state, array_diff_key($model, ['fields' => true]), $changes);
    $fields = $model['fields'] ?? [];
    if (!\is_array($fields) || !array_is_list($fields))
    {
      $changes->addError(null, 'fields', 'content_block.mcp.model_errors.fields_list');
      $fields = [];
    }
    foreach ($fields as $field)
    {
      $this->add($state, $field, null, null, $changes);
    }
    $this->checkCount($state, $changes);

    return $state;
  }

  /**
   * update
   * The operations applied in their order to the model read; the path of the field of each operation after it. An
   * operation that is not an object is an operation unknown.
   *
   * @param array<string, mixed> $base       the model read (ModelReader, as JSON)
   * @param list<mixed>          $operations
   * @param ModelChanges         $changes
   *
   * @return array{0: array<string, mixed>, 1: list<array{op: string, field: string|null}>} the model and the results
   */
  public function update(array $base, array $operations, ModelChanges $changes): array
  {
    $state = $base;
    $results = [];
    foreach ($operations as $index => $operation)
    {
      $operation = \is_array($operation) ? $operation : [];
      $op = \is_string($operation['op'] ?? null) ? $operation['op'] : '';
      $changes->focus($index, '' !== $op ? $op : null);
      $results[] = ['op' => $op, 'field' => $this->operation($state, $op, $operation, $changes)];
    }
    $changes->focus(null, null);
    $this->checkCount($state, $changes);

    return [$state, $results];
  }

  /**
   * fieldIds
   * The fields of a model that exist (their id), by id: their path, their parent (the id of a field, "new:<path>" for
   * a field added by the call, null at the first level) and their keyname.
   *
   * @param array<array-key, mixed> $fields
   * @param string|null             $parent the parent of the fields
   * @param string                  $prefix the path of the parent, with the separator
   *
   * @return array<string, array{path: string, parent: string|null, keyname: string}>
   */
  public static function fieldIds(array $fields, ?string $parent = null, string $prefix = ''): array
  {
    $ids = [];
    foreach ($fields as $field)
    {
      if (!\is_array($field) || !\is_string($field['keyname'] ?? null))
      {
        continue;
      }
      $path = $prefix.$field['keyname'];
      $id = \is_string($field['id'] ?? null) ? $field['id'] : null;
      if (null !== $id)
      {
        $ids[$id] = ['path' => $path, 'parent' => $parent, 'keyname' => $field['keyname']];
      }
      $children = \is_array($field['fields'] ?? null) ? $field['fields'] : [];
      // A new parent: its children are moved to it, whatever their id
      $ids += self::fieldIds($children, $id ?? "new:{$path}", $path.self::PATH_SEPARATOR);
    }

    return $ids;
  }

  /**
   * operation
   *
   * @param array<string, mixed> $state
   * @param string               $op
   * @param array<mixed>         $operation
   * @param ModelChanges         $changes
   *
   * @return string|null the path of the field of the operation after it
   */
  private function operation(array &$state, string $op, array $operation, ModelChanges $changes): ?string
  {
    if (!isset(self::OPERATIONS[$op]))
    {
      $changes->addError(null, 'op', 'content_block.mcp.model_errors.unknown_operation', ['%op%' => $op, '%operations%' => implode(', ', array_keys(self::OPERATIONS))]);

      return null;
    }
    foreach (array_keys($operation) as $property)
    {
      if (!\in_array($property, self::OPERATIONS[$op], true))
      {
        $changes->addError(null, (string) $property, 'content_block.mcp.model_errors.operation_property', ['%property%' => (string) $property, '%op%' => $op, '%properties%' => implode(', ', self::OPERATIONS[$op])]);

        return null;
      }
    }
    if (self::OP_SET === $op)
    {
      $this->set($state, $operation['properties'] ?? null, $changes);

      return null;
    }
    if (self::OP_FIELD_ADD === $op)
    {
      return $this->add($state, $operation['field'] ?? null, $operation['parent'] ?? null, $operation['index'] ?? null, $changes);
    }
    $indices = $this->locate($state['fields'], $operation['field'] ?? null, $changes);
    if (null === $indices)
    {
      return null;
    }

    return match ($op)
    {
      self::OP_FIELD_UPDATE => $this->fieldUpdate($state, $indices, $operation['properties'] ?? null, $changes),
      self::OP_FIELD_MOVE => $this->move($state, $indices, \array_key_exists('parent', $operation), $operation['parent'] ?? null, $operation['index'] ?? null, $changes),
      default => $this->remove($state, $indices),
    };
  }

  /**
   * set
   * The general properties sent: a list replaces its value, an object is merged by key.
   *
   * @param array<string, mixed> $state
   * @param mixed                $properties
   * @param ModelChanges         $changes
   *
   * @return void
   */
  private function set(array &$state, mixed $properties, ModelChanges $changes): void
  {
    if (!\is_array($properties) || ([] !== $properties && array_is_list($properties)))
    {
      $changes->addError(null, 'properties', 'content_block.mcp.model_errors.properties_object');

      return;
    }
    foreach ($properties as $property => $value)
    {
      $property = (string) $property;
      if (\in_array($property, self::READ_ONLY, true))
      {
        continue;
      }
      if (!\in_array($property, self::PROPERTIES, true))
      {
        $changes->addError(null, $property, 'content_block.mcp.model_errors.unknown_property', ['%property%' => $property, '%properties%' => implode(', ', self::PROPERTIES)]);
        continue;
      }
      $normalized = $this->values->property($property, $state, $value, $changes);
      if (!$normalized instanceof Invalid)
      {
        $state[$property] = $normalized;
      }
    }
  }

  /**
   * add
   * A new field at a place (with its fields), its id ignored.
   *
   * @param array<string, mixed> $state
   * @param mixed                $field
   * @param mixed                $parent  reference of a group or a list, null for the first level
   * @param mixed                $index   position in the place, at the end by default
   * @param ModelChanges         $changes
   *
   * @return string|null the path of the field added
   */
  private function add(array &$state, mixed $field, mixed $parent, mixed $index, ModelChanges $changes): ?string
  {
    $parentIndices = $this->parent($state['fields'], $parent, $changes);
    if (null === $parentIndices)
    {
      return null;
    }
    $prefix = [] === $parentIndices ? '' : $this->path($state['fields'], $parentIndices).self::PATH_SEPARATOR;
    $normalized = $this->newField($field, $prefix, 1 + \count($parentIndices), $changes);
    if (null === $normalized)
    {
      return null;
    }
    $siblings = &$this->children($state['fields'], $parentIndices);
    $position = $this->position($siblings, $index, $changes);
    if (null === $position || !$this->uniqueKeyname($siblings, $normalized['keyname'], null, $prefix, $changes))
    {
      return null;
    }
    array_splice($siblings, $position, 0, [$normalized]);

    return $prefix.$normalized['keyname'];
  }

  /**
   * newField
   * A field given to be added, normalised: the properties of a field of its type, its fields for a group or a list.
   *
   * @param mixed        $field
   * @param string       $prefix  path of its parent, with the separator
   * @param int          $level   level of the field, from 1
   * @param ModelChanges $changes
   *
   * @return array<string, mixed>|null
   */
  private function newField(mixed $field, string $prefix, int $level, ModelChanges $changes): ?array
  {
    if (!\is_array($field) || ([] !== $field && array_is_list($field)))
    {
      $changes->addError(null, 'field', 'content_block.mcp.model_errors.field_object');

      return null;
    }
    $keyname = \is_string($field['keyname'] ?? null) ? trim($field['keyname']) : '';
    $path = $prefix.('' !== $keyname ? $keyname : '?');
    $type = \is_string($field['type'] ?? null) ? $field['type'] : '';
    if ('' === $keyname)
    {
      $changes->addError($path, 'keyname', 'content_block.mcp.model_errors.field_keyname_required');

      return null;
    }
    if (!\in_array($type, $this->fieldTypes->getNames(), true))
    {
      $changes->addError($path, 'type', 'content_block.mcp.model_errors.field_type', ['%type%' => $type, '%types%' => implode(', ', $this->fieldTypes->getNames())]);

      return null;
    }
    if ($level > EditorComponentAdmin::FIELDS_DEPTH)
    {
      $changes->addError($path, null, 'content_block.mcp.model_errors.field_depth', ['%max%' => (string) EditorComponentAdmin::FIELDS_DEPTH]);

      return null;
    }
    $normalized = $this->values->field($keyname, $type);
    $hasFields = \in_array($type, [GroupType::getName(), ListType::getName()], true);
    if ($hasFields)
    {
      $normalized['fields'] = [];
    }
    $properties = array_diff_key($field, array_flip(['type', 'fields']));
    if (!$this->fieldProperties($normalized, $properties, $path, $changes))
    {
      return null;
    }
    $children = $field['fields'] ?? [];
    if (!$hasFields && [] !== $children)
    {
      $changes->addError($path, 'fields', 'content_block.mcp.model_errors.field_children');

      return null;
    }
    if (!\is_array($children) || !array_is_list($children))
    {
      $changes->addError($path, 'fields', 'content_block.mcp.model_errors.fields_list');

      return null;
    }
    foreach ($children as $child)
    {
      $normalizedChild = $this->newField($child, $path.self::PATH_SEPARATOR, $level + 1, $changes);
      if (null === $normalizedChild || !$this->uniqueKeyname($normalized['fields'], $normalizedChild['keyname'], null, $path.self::PATH_SEPARATOR, $changes))
      {
        return null;
      }
      $normalized['fields'][] = $normalizedChild;
    }

    return $normalized;
  }

  /**
   * fieldUpdate
   * The properties of a field: its type is fixed, its fields are changed by field_add, field_move, field_remove.
   *
   * @param array<string, mixed> $state
   * @param list<int>            $indices
   * @param mixed                $properties
   * @param ModelChanges         $changes
   *
   * @return string|null the path of the field after the operation
   */
  private function fieldUpdate(array &$state, array $indices, mixed $properties, ModelChanges $changes): ?string
  {
    $path = $this->path($state['fields'], $indices);
    $field = &$this->node($state['fields'], $indices);
    if (!\is_array($properties) || ([] !== $properties && array_is_list($properties)))
    {
      $changes->addError($path, 'properties', 'content_block.mcp.model_errors.properties_object');

      return null;
    }
    if (\array_key_exists('type', $properties) && $properties['type'] !== $field['type'])
    {
      $changes->addError($path, 'type', 'content_block.mcp.model_errors.type_fixed', ['%type%' => (string) $field['type']]);

      return null;
    }
    if (\array_key_exists('fields', $properties))
    {
      $changes->addError($path, 'fields', 'content_block.mcp.model_errors.fields_update');

      return null;
    }
    $updated = $field;
    if (!$this->fieldProperties($updated, array_diff_key($properties, ['type' => true]), $path, $changes))
    {
      return null;
    }
    $parentIndices = \array_slice($indices, 0, -1);
    $prefix = [] === $parentIndices ? '' : $this->path($state['fields'], $parentIndices).self::PATH_SEPARATOR;
    if ($updated['keyname'] !== $field['keyname'] && !$this->uniqueKeyname($this->children($state['fields'], $parentIndices), $updated['keyname'], (int) end($indices), $prefix, $changes))
    {
      return null;
    }
    $field = $updated;

    return $prefix.$updated['keyname'];
  }

  /**
   * fieldProperties
   * The properties of a field (but its type and its fields) written into it: options and translations merged by key.
   *
   * @param array<string, mixed> $field
   * @param array<mixed>         $properties
   * @param string               $path
   * @param ModelChanges         $changes
   *
   * @return bool false when a property is not valid
   */
  private function fieldProperties(array &$field, array $properties, string $path, ModelChanges $changes): bool
  {
    $valid = true;
    foreach ($properties as $property => $value)
    {
      $property = (string) $property;
      if (\in_array($property, self::READ_ONLY, true))
      {
        continue;
      }
      if (!\in_array($property, self::FIELD_PROPERTIES, true))
      {
        $changes->addError($path, $property, 'content_block.mcp.model_errors.unknown_field_property', ['%property%' => $property, '%properties%' => implode(', ', self::FIELD_PROPERTIES)]);
        $valid = false;
        continue;
      }
      $normalized = $this->values->fieldProperty($field, $property, $value, $path, $changes);
      if ($normalized instanceof Invalid)
      {
        $valid = false;
        continue;
      }
      $field[$property] = 'keyname' === $property ? trim((string) $normalized) : $normalized;
    }
    if ($valid && '' === $field['keyname'])
    {
      $changes->addError($path, 'keyname', 'content_block.mcp.model_errors.field_keyname_required');
      $valid = false;
    }
    // The format of the admin (EditorComponentAdmin::validateFields()), here with the operation of the error
    if ($valid && 1 !== preg_match(EditorComponentAdmin::FIELD_KEYNAME_PATTERN, (string) $field['keyname']))
    {
      $changes->addError($path, 'keyname', 'content_block.mcp.model_errors.field_keyname', ['%keyname%' => (string) $field['keyname']]);
      $valid = false;
    }
    if ($valid && 'choice' === $field['type'])
    {
      $valid = $this->values->choiceTranslations($field, $path, $changes);
    }

    return $valid;
  }

  /**
   * move
   * A field and its fields at another place: in its parent when no parent is sent, at the first level when the parent
   * sent is null. The place is within the depth of the admin (the deepest field of the field included).
   *
   * @param array<string, mixed> $state
   * @param list<int>            $indices
   * @param bool                 $hasParent a parent is sent (null included)
   * @param mixed                $parent
   * @param mixed                $index
   * @param ModelChanges         $changes
   *
   * @return string|null the path of the field after the operation
   */
  private function move(array &$state, array $indices, bool $hasParent, mixed $parent, mixed $index, ModelChanges $changes): ?string
  {
    $parentIndices = $hasParent ? $this->parent($state['fields'], $parent, $changes) : \array_slice($indices, 0, -1);
    if (null === $parentIndices)
    {
      return null;
    }
    $path = $this->path($state['fields'], $indices);
    if (\array_slice($parentIndices, 0, \count($indices)) === $indices)
    {
      $changes->addError($path, 'parent', 'content_block.mcp.model_errors.field_inside');

      return null;
    }
    $field = $this->node($state['fields'], $indices);
    if (\count($parentIndices) + self::depth($field) > EditorComponentAdmin::FIELDS_DEPTH)
    {
      $changes->addError($path, 'parent', 'content_block.mcp.model_errors.field_depth', ['%max%' => (string) EditorComponentAdmin::FIELDS_DEPTH]);

      return null;
    }
    $prefix = [] === $parentIndices ? '' : $this->path($state['fields'], $parentIndices).self::PATH_SEPARATOR;
    $level = \count($indices) - 1;
    $sameParent = \array_slice($indices, 0, -1) === $parentIndices;
    if (!$sameParent && !$this->uniqueKeyname($this->children($state['fields'], $parentIndices), (string) $field['keyname'], null, $prefix, $changes))
    {
      return null;
    }
    // The field taken out first: a parent after it in the same place moves up by one
    $this->remove($state, $indices);
    if (\count($parentIndices) > $level && \array_slice($parentIndices, 0, $level) === \array_slice($indices, 0, $level) && $parentIndices[$level] > $indices[$level])
    {
      --$parentIndices[$level];
    }
    $siblings = &$this->children($state['fields'], $parentIndices);
    $position = $this->position($siblings, $index, $changes);
    if (null === $position)
    {
      return null;
    }
    array_splice($siblings, $position, 0, [$field]);

    return $prefix.$field['keyname'];
  }

  /**
   * depth
   * The levels of a field and of its fields: 1 for a field without fields.
   *
   * @param array<string, mixed> $field
   *
   * @return int
   */
  private static function depth(array $field): int
  {
    $depth = 0;
    foreach (\is_array($field['fields'] ?? null) ? $field['fields'] : [] as $child)
    {
      $depth = max($depth, \is_array($child) ? self::depth($child) : 0);
    }

    return 1 + $depth;
  }

  /**
   * remove
   * A field and its fields.
   *
   * @param array<string, mixed> $state
   * @param list<int>            $indices
   *
   * @return string the path of the field removed
   */
  private function remove(array &$state, array $indices): string
  {
    $path = $this->path($state['fields'], $indices);
    $siblings = &$this->children($state['fields'], \array_slice($indices, 0, -1));
    array_splice($siblings, (int) end($indices), 1);

    return $path;
  }

  /**
   * parent
   * The place of a field: null for the first level, else a group or a list.
   *
   * @param list<array<string, mixed>> $fields
   * @param mixed                      $parent
   * @param ModelChanges               $changes
   *
   * @return list<int>|null the indices of the parent ([] for the first level), null when it is not valid
   */
  private function parent(array $fields, mixed $parent, ModelChanges $changes): ?array
  {
    if (null === $parent)
    {
      return [];
    }
    $indices = $this->locate($fields, $parent, $changes, 'parent');
    if (null === $indices)
    {
      return null;
    }
    $field = $this->node($fields, $indices);
    if (!\in_array($field['type'], [GroupType::getName(), ListType::getName()], true))
    {
      $changes->addError($this->path($fields, $indices), 'parent', 'content_block.mcp.model_errors.parent', ['%field%' => $this->path($fields, $indices)]);

      return null;
    }

    return $indices;
  }

  /**
   * locate
   * A field by its id, else by the path of its keynames.
   *
   * @param list<array<string, mixed>> $fields
   * @param mixed                      $reference
   * @param ModelChanges               $changes
   * @param string                     $property  the property of the reference, for the error
   *
   * @return list<int>|null the indices of the field, from the first level
   */
  private function locate(array $fields, mixed $reference, ModelChanges $changes, string $property = 'field'): ?array
  {
    $reference = \is_string($reference) ? $reference : '';
    $indices = '' !== $reference ? ($this->byId($fields, $reference) ?? $this->byPath($fields, explode(self::PATH_SEPARATOR, $reference))) : null;
    if (null === $indices)
    {
      $changes->addError(null, $property, 'content_block.mcp.model_errors.unknown_field', ['%field%' => $reference]);
    }

    return $indices;
  }

  /**
   * byId
   *
   * @param array<array-key, mixed> $fields
   * @param string                  $id
   *
   * @return list<int>|null
   */
  private function byId(array $fields, string $id): ?array
  {
    foreach ($fields as $index => $field)
    {
      if (!\is_array($field) || !\is_int($index))
      {
        continue;
      }
      if ($id === ($field['id'] ?? null))
      {
        return [$index];
      }
      $found = $this->byId(\is_array($field['fields'] ?? null) ? $field['fields'] : [], $id);
      if (null !== $found)
      {
        return [$index, ...$found];
      }
    }

    return null;
  }

  /**
   * byPath
   *
   * @param array<array-key, mixed> $fields
   * @param list<string>            $keynames
   *
   * @return list<int>|null
   */
  private function byPath(array $fields, array $keynames): ?array
  {
    $keyname = array_shift($keynames);
    foreach ($fields as $index => $field)
    {
      if (!\is_array($field) || !\is_int($index) || $keyname !== ($field['keyname'] ?? null))
      {
        continue;
      }
      if ([] === $keynames)
      {
        return [$index];
      }
      $found = $this->byPath(\is_array($field['fields'] ?? null) ? $field['fields'] : [], $keynames);

      return null !== $found ? [$index, ...$found] : null;
    }

    return null;
  }

  /**
   * node
   * The field at indices, by reference.
   *
   * @param list<array<string, mixed>> $fields
   * @param list<int>                  $indices
   *
   * @return array<string, mixed>
   */
  private function &node(array &$fields, array $indices): array
  {
    $node = &$fields[$indices[0]];
    foreach (\array_slice($indices, 1) as $index)
    {
      $node = &$node['fields'][$index];
    }

    return $node;
  }

  /**
   * children
   * The fields of a place, by reference: the first level ([]), or the fields of a group or a list.
   *
   * @param list<array<string, mixed>> $fields
   * @param list<int>                  $indices
   *
   * @return list<array<string, mixed>>
   */
  private function &children(array &$fields, array $indices): array
  {
    if ([] === $indices)
    {
      return $fields;
    }
    $node = &$this->node($fields, $indices);
    $node['fields'] ??= [];

    return $node['fields'];
  }

  /**
   * path
   * The keynames from the first level to a field.
   *
   * @param list<array<string, mixed>> $fields
   * @param list<int>                  $indices
   *
   * @return string
   */
  private function path(array $fields, array $indices): string
  {
    $keynames = [];
    foreach ($indices as $index)
    {
      $keynames[] = (string) $fields[$index]['keyname'];
      $fields = \is_array($fields[$index]['fields'] ?? null) ? $fields[$index]['fields'] : [];
    }

    return implode(self::PATH_SEPARATOR, $keynames);
  }

  /**
   * position
   * The index of a field in a place: from 0 to the number of its fields, at the end by default.
   *
   * @param list<array<string, mixed>> $siblings
   * @param mixed                      $index
   * @param ModelChanges               $changes
   *
   * @return int|null
   */
  private function position(array $siblings, mixed $index, ModelChanges $changes): ?int
  {
    if (null === $index)
    {
      return \count($siblings);
    }
    if (!\is_int($index) || $index < 0 || $index > \count($siblings))
    {
      $changes->addError(null, 'index', 'content_block.mcp.model_errors.index', ['%index%' => \is_scalar($index) ? (string) $index : '', '%max%' => (string) \count($siblings)]);

      return null;
    }

    return $index;
  }

  /**
   * uniqueKeyname
   * The keyname of a field is unique among the fields of its place (it makes the paths of the fields).
   *
   * @param list<array<string, mixed>> $siblings
   * @param string                     $keyname
   * @param int|null                   $except   index of the field itself
   * @param string                     $prefix
   * @param ModelChanges               $changes
   *
   * @return bool
   */
  private function uniqueKeyname(array $siblings, string $keyname, ?int $except, string $prefix, ModelChanges $changes): bool
  {
    foreach ($siblings as $index => $sibling)
    {
      if ($index !== $except && $keyname === $sibling['keyname'])
      {
        $changes->addError($prefix.$keyname, 'keyname', 'content_block.mcp.model_errors.field_keyname_unique', ['%keyname%' => $keyname]);

        return false;
      }
    }

    return true;
  }

  /**
   * checkCount
   *
   * @param array<string, mixed> $state
   * @param ModelChanges         $changes
   *
   * @return void
   */
  private function checkCount(array $state, ModelChanges $changes): void
  {
    if (\count(self::fieldIds($state['fields'] ?? [])) + $this->countNew($state['fields'] ?? []) > self::MAX_FIELDS)
    {
      $changes->addError(null, 'fields', 'content_block.mcp.model_errors.fields_max', ['%max%' => (string) self::MAX_FIELDS]);
    }
  }

  /**
   * countNew
   * The fields without id (added by the call), all levels.
   *
   * @param array<array-key, mixed> $fields
   *
   * @return int
   */
  private function countNew(array $fields): int
  {
    $count = 0;
    foreach ($fields as $field)
    {
      if (!\is_array($field))
      {
        continue;
      }
      $count += (\is_string($field['id'] ?? null) ? 0 : 1) + $this->countNew(\is_array($field['fields'] ?? null) ? $field['fields'] : []);
    }

    return $count;
  }
}
