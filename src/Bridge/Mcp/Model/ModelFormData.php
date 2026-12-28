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
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorTexts;
use Austral\ContentBlockBundle\Bridge\Admin\Form\EditorComponentFieldType;
use Austral\ContentBlockBundle\Bridge\Mcp\McpCall;
use Austral\ContentBlockBundle\Bridge\Mcp\Write\FormData;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormRegistryInterface;
use Symfony\Component\Form\FormTypeInterface;

/**
 * Austral Model Form Data.
 *
 * The model asked (ModelEditor) written into the data of the form of the module of the components, as a browser
 * submits it (EditorComponentAdmin): the general inputs ("isEnabled", "template_<channel>", "variants",
 * "styleAxes"...), and the flat collection "fields" with ALL the fields of the model, each with its parent (the key of
 * its entry) and its position: an existing field keeps the key of its entry and the data of its inputs (FormData), a
 * new field gets a new key and the inputs of its type (the entry of the collection built for its type, as the
 * prototypes of the page). A field left out of the collection is removed by the form, with its values. Only the
 * inputs that the form has are written: a property that needs an input the form does not offer (a data provider
 * without data providers, the variants of a field when the model has none, a role JSON-LD without seo-bundle) is an
 * error. The inputs that the model does not set (picture, picto) are not sent: the form is submitted with the method
 * PATCH, they keep their value.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class ModelFormData
{
  /**
   * Name of the collection of the fields in the form.
   */
  public const string FIELDS = 'fields';

  /**
   * Prefix of the key of the entry of a new field.
   */
  public const string NEW_KEY_PREFIX = 'mcp_';

  /**
   * The inputs of the options of a field (one input; "accepts" has one input by key).
   */
  public const array OPTION_INPUTS = [
    'tags' => 'optionTags',
    'languages' => 'optionLanguages',
    'choices' => 'optionChoices',
    'multiple' => 'optionMultiple',
    'expanded' => 'optionExpanded',
    'min' => 'optionMin',
    'max' => 'optionMax',
    'step' => 'optionStep',
    'ratio' => 'optionRatio',
    'palette' => 'optionPalette',
    'entityClass' => 'optionEntityClass',
    GroupType::OPTION_DIRECTION => 'optionDirection',
    GroupType::OPTION_SLOT => 'optionSlot',
  ];

  /**
   * The inputs of what a slot group accepts, by key.
   */
  public const array ACCEPTS_INPUTS = [
    'categories' => 'optionAcceptsCategories',
    'components' => 'optionAcceptsComponents',
    'layout' => 'optionAcceptsLayout',
    'libraries' => 'optionAcceptsLibraries',
  ];

  /**
   * ModelFormData constructor
   *
   * @param FormFactoryInterface  $formFactory
   * @param FormRegistryInterface $formRegistry
   * @param EditorTexts           $texts        languages of the interface whose texts are translated
   */
  public function __construct(
    private readonly FormFactoryInterface $formFactory,
    private readonly FormRegistryInterface $formRegistry,
    private readonly EditorTexts $texts,
  ) {
  }

  /**
   * submitted
   * The data submitted for the model, and the path of the field of each entry of the collection of the fields.
   *
   * @param FormInterface<mixed> $form    form of the module of the components (FormPage::createForm())
   * @param array<string, mixed> $model   the model asked
   * @param ModelChanges         $changes
   *
   * @return array{0: array<string, mixed>, 1: array<string, string>}
   *
   * @throws \LogicException when the form has no collection of the fields
   */
  public function submitted(FormInterface $form, array $model, ModelChanges $changes): array
  {
    $base = FormData::submitted($form);
    $base = \is_array($base) ? $base : [];
    $data = [];
    $this->general($data, $base, $model, $changes);
    $paths = [];
    $data[self::FIELDS] = [];
    if (!$form->has(self::FIELDS))
    {
      throw new \LogicException(\sprintf('The form of the components has no collection "%s".', self::FIELDS));
    }
    $fieldsForm = $form->get(self::FIELDS);
    $keys = [];
    foreach ($fieldsForm as $key => $entry)
    {
      $field = $entry->getData();
      if ($field instanceof EditorComponentTypeInterface)
      {
        $keys[$field->getId()] = (string) $key;
      }
    }
    $position = 0;
    $this->fields($data[self::FIELDS], $paths, $fieldsForm, \is_array($base[self::FIELDS] ?? null) ? $base[self::FIELDS] : [], $keys, \is_array($model['fields'] ?? null) ? $model['fields'] : [], '', '', $position, $changes);

    return [$data, $paths];
  }

  /**
   * general
   * The general inputs of the form.
   *
   * @param array<string, mixed> $data
   * @param array<string, mixed> $base
   * @param array<string, mixed> $model
   * @param ModelChanges         $changes
   *
   * @return void
   */
  private function general(array &$data, array $base, array $model, ModelChanges $changes): void
  {
    $put = function (string $input, mixed $value, string $property, bool $default = false) use (&$data, $base, $changes): void {
      $this->put($data, $base, $input, $value, null, $property, $default, $changes);
    };
    $put('isEnabled', self::switcher($model['enabled'] ?? true), 'enabled');
    $put('isContainer', self::switcher($model['container'] ?? false), 'container');
    $put('renderCache', self::switcher($model['renderCache'] ?? false), 'renderCache', false === ($model['renderCache'] ?? false));
    $put('keyname', (string) ($model['keyname'] ?? ''), 'keyname');
    $put('name', (string) ($model['name'] ?? ''), 'name');
    $put('description', (string) ($model['description'] ?? ''), 'description', null === ($model['description'] ?? null));
    $put('category', (string) ($model['category'] ?? ''), 'category');
    $translations = \is_array($model['translations'] ?? null) ? $model['translations'] : [];
    foreach ($this->texts->languages() as $language)
    {
      foreach (['name', 'description'] as $key)
      {
        $text = $translations[$language][$key] ?? null;
        $put("{$key}_{$language}", \is_string($text) ? $text : '', "translations.{$language}.{$key}", null === $text);
      }
    }
    if (\array_key_exists('dataProvider', $model))
    {
      $put('dataProvider', (string) ($model['dataProvider'] ?? ''), 'dataProvider', null === $model['dataProvider']);
    }
    foreach (\is_array($model['templates'] ?? null) ? $model['templates'] : [] as $channel => $template)
    {
      $put("template_{$channel}", \is_bool($template) ? self::checkbox($template) : (string) $template, "templates.{$channel}", null === $template || false === $template);
    }
    $put('variants', $this->variants(\is_array($model['variants'] ?? null) ? $model['variants'] : []), 'variants', [] === ($model['variants'] ?? []));
    $styles = \is_array($model['styles'] ?? null) ? $model['styles'] : [];
    $axes = [];
    foreach (array_keys(\is_array($base['styleAxes'] ?? null) ? $base['styleAxes'] : []) as $axis)
    {
      $definition = $styles[$axis] ?? null;
      $axes[$axis] = [
        'enabled' => self::checkbox(\is_array($definition)),
        'values' => \is_array($definition) ? array_values($definition['values'] ?? []) : [],
        'default' => \is_array($definition) && \is_string($definition['default'] ?? null) ? $definition['default'] : '',
      ];
    }
    $put('styleAxes', $axes, 'styles', [] === $styles);
    $accepts = \is_array($model['accepts'] ?? null) ? $model['accepts'] : [];
    $put('acceptsBlocks', self::switcher(false !== ($accepts['blocks'] ?? true)), 'accepts.blocks', false !== ($accepts['blocks'] ?? true));
    $put('acceptsCategories', array_values(\is_array($accepts['categories'] ?? null) ? $accepts['categories'] : []), 'accepts.categories', [] === ($accepts['categories'] ?? []));
    $put('acceptsComponents', array_values(\is_array($accepts['components'] ?? null) ? $accepts['components'] : []), 'accepts.components', [] === ($accepts['components'] ?? []));
    $put('acceptsLayout', self::checkbox((bool) ($accepts['layout'] ?? true)), 'accepts.layout', (bool) ($accepts['layout'] ?? true));
    $put('acceptsLibraries', self::checkbox((bool) ($accepts['libraries'] ?? true)), 'accepts.libraries', (bool) ($accepts['libraries'] ?? true));
    $put('restrictions', array_values(\is_array($model['restrictions'] ?? null) ? $model['restrictions'] : []), 'restrictions', [] === ($model['restrictions'] ?? []));
  }

  /**
   * variants
   * The entries of the collection of the variants.
   *
   * @param array<array-key, mixed> $variants
   *
   * @return list<array<string, mixed>>
   */
  private function variants(array $variants): array
  {
    $entries = [];
    foreach (array_values(array_filter($variants, 'is_array')) as $position => $variant)
    {
      $entry = [
        'position' => (string) $position,
        'keyname' => \is_string($variant['keyname'] ?? null) ? $variant['keyname'] : '',
        'label' => \is_string($variant['label'] ?? null) ? $variant['label'] : '',
        'default' => self::checkbox(true === ($variant['default'] ?? false)),
      ];
      foreach ($this->texts->languages() as $language)
      {
        $label = $variant['translations'][$language]['label'] ?? null;
        $entry["label_{$language}"] = \is_string($label) ? $label : '';
      }
      $entries[] = $entry;
    }

    return $entries;
  }

  /**
   * fields
   * The entries of the fields of a level and of the levels below it, each one before its fields.
   *
   * @param array<string, mixed>    $data       the entries of the collection
   * @param array<string, string>   $paths      the path of the field of each entry
   * @param FormInterface<mixed>    $fieldsForm the collection of the fields
   * @param array<array-key, mixed> $base       the data of the entries of the existing fields
   * @param array<string, string>   $keys       the key of the entry of each existing field, by id
   * @param array<array-key, mixed> $fields     the fields of the level
   * @param string                  $parent     the key of the entry of their parent, "" for the first level
   * @param string                  $prefix     the path of their parent, with the separator
   * @param int                     $position   the position of the last entry
   * @param ModelChanges            $changes
   *
   * @return void
   */
  private function fields(array &$data, array &$paths, FormInterface $fieldsForm, array $base, array $keys, array $fields, string $parent, string $prefix, int &$position, ModelChanges $changes): void
  {
    foreach ($fields as $field)
    {
      if (!\is_array($field) || !\is_string($field['keyname'] ?? null))
      {
        continue;
      }
      $id = \is_string($field['id'] ?? null) ? $field['id'] : null;
      $path = $prefix.$field['keyname'];
      if (null !== $id && isset($keys[$id]) && \is_array($base[$keys[$id]] ?? null))
      {
        $key = $keys[$id];
        $entryForm = $fieldsForm->get($key);
        $entry = $base[$key];
      }
      else
      {
        $key = self::NEW_KEY_PREFIX.\count($paths);
        $entryForm = $this->prototype($fieldsForm, $key, \is_string($field['type'] ?? null) ? $field['type'] : '');
        $entry = FormData::submitted($entryForm);
        $entry = \is_array($entry) ? $entry : [];
      }
      $entry['position'] = (string) ++$position;
      $entry['parent'] = $parent;
      $this->field($entry, $entryForm, $field, $path, $changes);
      $data[$key] = $entry;
      $paths[$key] = $path;
      if (\is_array($field['fields'] ?? null))
      {
        $this->fields($data, $paths, $fieldsForm, $base, $keys, $field['fields'], $key, $path.ModelEditor::PATH_SEPARATOR, $position, $changes);
      }
    }
  }

  /**
   * field
   * The inputs of a field written into the data of its entry.
   *
   * @param array<string, mixed> $entry
   * @param FormInterface<mixed> $entryForm the form of the entry (the inputs of its type)
   * @param array<string, mixed> $field
   * @param string               $path
   * @param ModelChanges         $changes
   *
   * @return void
   */
  private function field(array &$entry, FormInterface $entryForm, array $field, string $path, ModelChanges $changes): void
  {
    $put = function (string $input, mixed $value, string $property, bool $default = false) use (&$entry, $path, $changes): void {
      $this->put($entry, $entry, $input, $value, $path, $property, $default, $changes);
    };
    $put('name', (string) ($field['name'] ?? ''), 'name');
    $put('keyname', (string) $field['keyname'], 'keyname');
    $put('isRequired', self::checkbox(true === ($field['required'] ?? false)), 'required', true !== ($field['required'] ?? false));
    $put('optionHideLabel', self::checkbox(true === ($field['hideLabel'] ?? false)), 'hideLabel', true !== ($field['hideLabel'] ?? false));
    $variants = \is_array($field['variants'] ?? null) ? $field['variants'] : [];
    $put('fieldVariants', implode(', ', $variants), 'variants', [] === $variants);
    $role = \is_string($field['jsonLdRole'] ?? null) ? $field['jsonLdRole'] : null;
    $put('jsonLdRole', (string) $role, 'jsonLdRole', null === $role);
    $translations = \is_array($field['translations'] ?? null) ? $field['translations'] : [];
    foreach ($this->texts->languages() as $language)
    {
      $name = $translations[$language]['name'] ?? null;
      $put("name_{$language}", \is_string($name) ? $name : '', "translations.{$language}.name", null === $name);
      $choices = \is_array($translations[$language]['choices'] ?? null) ? $translations[$language]['choices'] : [];
      $put("optionChoices_{$language}", EditorComponentAdmin::formatChoices($choices), "translations.{$language}.choices", [] === $choices);
    }
    $options = \is_array($field['options'] ?? null) ? $field['options'] : [];
    foreach (self::OPTION_INPUTS as $option => $input)
    {
      if (!\array_key_exists($option, $options))
      {
        continue;
      }
      $value = $options[$option];
      $default = null === $value || false === $value || [] === $value || (GroupType::OPTION_DIRECTION === $option && GroupType::DIRECTION_COL === $value);
      $put($input, match ($option)
      {
        'tags', 'languages' => \is_array($value) ? array_values($value) : [],
        'choices' => EditorComponentAdmin::formatChoices($value),
        'multiple', 'expanded', GroupType::OPTION_SLOT => self::checkbox(true === $value),
        'min', 'max' => $entryForm->has($input) ? $this->number($entryForm->get($input), $value) : '',
        'palette' => implode(', ', \is_array($value) ? $value : []),
        default => \is_scalar($value) ? (string) $value : '',
      }, "options.{$option}", $default);
    }
    $accepts = \is_array($options[GroupType::OPTION_ACCEPTS] ?? null) ? $options[GroupType::OPTION_ACCEPTS] : null;
    if (\array_key_exists(GroupType::OPTION_ACCEPTS, $options))
    {
      foreach (self::ACCEPTS_INPUTS as $key => $input)
      {
        $value = $accepts[$key] ?? null;
        $put($input, \is_array($value) ? array_values($value) : self::checkbox(true === $value), "options.accepts.{$key}", null === $accepts);
      }
    }
  }

  /**
   * put
   * An input of the data set when the form has it; else an error, unless the value is the default one.
   *
   * @param array<string, mixed> $data
   * @param array<string, mixed> $base     the inputs of the form
   * @param string               $input
   * @param mixed                $value
   * @param string|null          $field
   * @param string               $property
   * @param bool                 $default  the value is the one of an input left out
   * @param ModelChanges         $changes
   *
   * @return void
   */
  private function put(array &$data, array $base, string $input, mixed $value, ?string $field, string $property, bool $default, ModelChanges $changes): void
  {
    if (\array_key_exists($input, $base))
    {
      $data[$input] = $value;
    }
    elseif (!$default)
    {
      $changes->addError($field, $property, 'content_block.mcp.model_errors.unavailable', ['%property%' => $property]);
    }
  }

  /**
   * prototype
   * The entry of a new field of a type, built as the prototypes of the page (EditorComponentFieldType with its type).
   *
   * @param FormInterface<mixed> $fieldsForm
   * @param string               $key
   * @param string               $type
   *
   * @return FormInterface<mixed>
   */
  private function prototype(FormInterface $fieldsForm, string $key, string $type): FormInterface
  {
    $config = $fieldsForm->getConfig();
    $entryOptions = $config->getOption('entry_options');
    // A form built alone: no CSRF token (it is never submitted, only read)
    $options = McpCall::formOptions($this->formRegistry, ['field_type' => $type] + (\is_array($entryOptions) ? $entryOptions : []));
    $entryType = $config->getOption('entry_type');

    return $this->formFactory->createNamed($key, \is_string($entryType) && is_a($entryType, FormTypeInterface::class, true) ? $entryType : EditorComponentFieldType::class, null, $options);
  }

  /**
   * number
   * A number as its input reads it (the format of the locale of a number input).
   *
   * @param FormInterface<mixed> $input
   * @param mixed                $value
   *
   * @return string
   */
  private function number(FormInterface $input, mixed $value): string
  {
    if (!\is_int($value) && !\is_float($value))
    {
      return '';
    }
    foreach ($input->getConfig()->getViewTransformers() as $transformer)
    {
      $value = $transformer->transform($value);
    }

    return \is_scalar($value) ? (string) $value : '';
  }

  /**
   * switcher
   * The value of a switcher (choices no / yes).
   *
   * @param mixed $value
   *
   * @return string
   */
  private static function switcher(mixed $value): string
  {
    return true === $value ? '1' : '0';
  }

  /**
   * checkbox
   * The value of a checkbox: checked or not sent (null).
   *
   * @param bool $checked
   *
   * @return string|null
   */
  private static function checkbox(bool $checked): ?string
  {
    return $checked ? '1' : null;
  }
}
