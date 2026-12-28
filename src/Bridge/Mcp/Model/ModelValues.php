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

use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorTexts;
use Austral\ContentBlockBundle\Bridge\Admin\Model\RestrictionModel;
use Austral\ContentBlockBundle\DependencyInjection\Configuration;
use Austral\ContentBlockBundle\Field\Type\ColorType;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\ContentBlockBundle\Value\Code;

/**
 * Austral Model Values.
 *
 * The values of the properties of a model asked by the tools of the models (ModelEditor), normalised and checked: the
 * general properties (templates by channel, variants, style axes, accepted content, restrictions, texts in the other
 * languages), and the properties of a field (options of its type, texts in the other languages, choices). Each error
 * is added to the changes, with the field and the property; a value not valid is not taken (Invalid). Lists replace
 * their value, objects are merged by key (null removes a key, or gives back the default value of an option).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class ModelValues
{
  /**
   * What a slot group accepts when nothing is set (GroupType::slotAccepts()).
   */
  public const array SLOT_ACCEPTS = ['categories' => [], 'components' => [], 'layout' => false, 'libraries' => true];

  /**
   * The keys of what a container accepts.
   */
  public const array CONTAINER_ACCEPTS_KEYS = ['blocks', 'categories', 'components', 'layout', 'libraries'];

  /**
   * ModelValues constructor
   *
   * @param EditorTexts                         $texts     languages of the interface whose texts are translated
   * @param array<string, array<string, mixed>> $channels  austral_content_block.channels
   * @param array<string, array<string, mixed>> $styleAxes austral_content_block.style_axes
   * @param list<string>                        $titleTags austral_content_block.title_tags
   */
  public function __construct(
    private readonly EditorTexts $texts,
    private readonly array $channels,
    private readonly array $styleAxes,
    private readonly array $titleTags = Configuration::DEFAULT_TITLE_TAGS,
  ) {
  }

  /**
   * property
   * A general property of the model, normalised (ModelEditor::PROPERTIES, but the ones read only).
   *
   * @param string               $property
   * @param array<string, mixed> $state    the model before the property
   * @param mixed                $value
   * @param ModelChanges         $changes
   *
   * @return mixed|Invalid
   */
  public function property(string $property, array $state, mixed $value, ModelChanges $changes): mixed
  {
    return match ($property)
    {
      'keyname', 'description', 'dataProvider' => $this->nullableString($value, null, $property, $changes),
      'name', 'category' => $this->string($value, null, $property, $changes),
      'enabled', 'container', 'renderCache' => $this->bool($value, null, $property, $changes),
      'templates' => $this->templates(\is_array($state['templates'] ?? null) ? $state['templates'] : [], $value, $changes),
      'variants' => $this->variants($value, $changes),
      'styles' => $this->styles(\is_array($state['styles'] ?? null) ? $state['styles'] : [], $value, $changes),
      'accepts' => $this->accepts(\is_array($state['accepts'] ?? null) ? $state['accepts'] : [], $value, self::CONTAINER_ACCEPTS_KEYS, null, $property, $changes),
      'restrictions' => $this->restrictions($value, $changes),
      default => $this->translations(\is_array($state['translations'] ?? null) ? $state['translations'] : [], $value, ['name', 'description'], null, $changes),
    };
  }

  /**
   * field
   * A new field of a type, with the default value of each property and of each option of its type.
   *
   * @param string $keyname
   * @param string $type
   *
   * @return array<string, mixed>
   */
  public function field(string $keyname, string $type): array
  {
    return [
      'keyname' => $keyname,
      'name' => '',
      'type' => $type,
      'required' => false,
      'hideLabel' => false,
      'variants' => [],
      'jsonLdRole' => null,
      'options' => self::defaultOptions($type),
      'translations' => [],
    ];
  }

  /**
   * fieldProperty
   * A property of a field, normalised (ModelEditor::FIELD_PROPERTIES, but the type and the fields): options and
   * translations merged by key.
   *
   * @param array<string, mixed> $field    the field before the property
   * @param string               $property
   * @param mixed                $value
   * @param string               $path
   * @param ModelChanges         $changes
   *
   * @return mixed|Invalid
   */
  public function fieldProperty(array $field, string $property, mixed $value, string $path, ModelChanges $changes): mixed
  {
    $type = \is_string($field['type'] ?? null) ? $field['type'] : '';

    return match ($property)
    {
      'keyname', 'name' => $this->string($value, $path, $property, $changes),
      'jsonLdRole' => $this->nullableString($value, $path, $property, $changes),
      'required', 'hideLabel' => $this->bool($value, $path, $property, $changes),
      'variants' => $this->strings($value, $path, $property, $changes),
      'options' => $this->options($type, \is_array($field['options'] ?? null) ? $field['options'] : [], $value, $path, $changes),
      default => $this->translations(\is_array($field['translations'] ?? null) ? $field['translations'] : [], $value, 'choice' === $type ? ['name', 'choices'] : ['name'], $path, $changes),
    };
  }

  /**
   * choiceTranslations
   * The labels of the choices in another language are labels of choices of the field.
   *
   * @param array<string, mixed> $field
   * @param string               $path
   * @param ModelChanges         $changes
   *
   * @return bool
   */
  public function choiceTranslations(array $field, string $path, ModelChanges $changes): bool
  {
    $choices = \is_array($field['options']['choices'] ?? null) ? array_map('strval', array_keys($field['options']['choices'])) : [];
    foreach (\is_array($field['translations']) ? $field['translations'] : [] as $language => $texts)
    {
      foreach (\is_array($texts['choices'] ?? null) ? $texts['choices'] : [] as $choice => $label)
      {
        if (!\in_array((string) $choice, $choices, true) || !\is_string($label) || 1 === preg_match('/[\r\n]/', $label))
        {
          $changes->addError($path, "translations.{$language}.choices", 'content_block.mcp.model_errors.choice_translation', ['%choice%' => (string) $choice]);

          return false;
        }
      }
    }

    return true;
  }

  /**
   * defaultOptions
   * The options of a field type when nothing is set.
   *
   * @param string $type
   *
   * @return array<string, mixed>
   */
  private static function defaultOptions(string $type): array
  {
    $options = [];
    foreach (ModelReader::optionNames($type) as $option)
    {
      $options[$option] = match ($option)
      {
        'multiple', 'expanded', GroupType::OPTION_SLOT => false,
        'palette' => [],
        GroupType::OPTION_DIRECTION => GroupType::DIRECTION_COL,
        default => null,
      };
    }

    return $options;
  }

  /**
   * options
   * The options sent merged into the options of the field (null: back to the default value), checked by option.
   *
   * @param string               $type
   * @param array<string, mixed> $current
   * @param mixed                $options
   * @param string               $path
   * @param ModelChanges         $changes
   *
   * @return array<string, mixed>|Invalid
   */
  private function options(string $type, array $current, mixed $options, string $path, ModelChanges $changes): array|Invalid
  {
    if (!\is_array($options) || ([] !== $options && array_is_list($options)))
    {
      $changes->addError($path, 'options', 'content_block.mcp.model_errors.options_object');

      return new Invalid();
    }
    $names = ModelReader::optionNames($type);
    $defaults = self::defaultOptions($type);
    $merged = $current + $defaults;
    $valid = true;
    foreach ($options as $option => $value)
    {
      $option = (string) $option;
      $property = "options.{$option}";
      if (!\in_array($option, $names, true))
      {
        $changes->addError($path, $property, 'content_block.mcp.model_errors.option_type', ['%option%' => $option, '%type%' => $type, '%options%' => [] !== $names ? implode(', ', $names) : '-']);
        $valid = false;
        continue;
      }
      $normalized = null === $value ? $defaults[$option] : $this->option($option, $value, $merged, $path, $property, $changes);
      if ($normalized instanceof Invalid)
      {
        $valid = false;
        continue;
      }
      $merged[$option] = $normalized;
    }
    // What a slot accepts: for a slot group only, its default values when nothing is set
    if (\array_key_exists(GroupType::OPTION_SLOT, $merged))
    {
      $merged[GroupType::OPTION_ACCEPTS] = $merged[GroupType::OPTION_SLOT] ? ($merged[GroupType::OPTION_ACCEPTS] ?? self::SLOT_ACCEPTS) : null;
    }

    return $valid ? $merged : new Invalid();
  }

  /**
   * option
   * The value of an option, checked.
   *
   * @param string               $option
   * @param mixed                $value
   * @param array<string, mixed> $options  the options of the field
   * @param string               $path
   * @param string               $property
   * @param ModelChanges         $changes
   *
   * @return mixed|Invalid
   */
  private function option(string $option, mixed $value, array $options, string $path, string $property, ModelChanges $changes): mixed
  {
    return match ($option)
    {
      'tags' => $this->among($value, $this->titleTags, $path, $property, $changes),
      'languages' => $this->among($value, Code::LANGUAGES, $path, $property, $changes),
      'choices' => $this->choices($value, $path, $property, $changes),
      'multiple', 'expanded', GroupType::OPTION_SLOT => $this->bool($value, $path, $property, $changes),
      'min', 'max', 'step' => \is_int($value) || \is_float($value) ? $value : $this->invalid($path, $property, 'content_block.mcp.model_errors.number', $changes),
      'ratio', 'entityClass' => $this->string($value, $path, $property, $changes),
      'palette' => $this->palette($value, $path, $property, $changes),
      GroupType::OPTION_DIRECTION => \in_array($value, [GroupType::DIRECTION_COL, GroupType::DIRECTION_ROW], true) ? $value : $this->invalid($path, $property, 'content_block.mcp.model_errors.direction', $changes),
      default => $this->accepts(\is_array($options[$option] ?? null) ? $options[$option] : self::SLOT_ACCEPTS, $value, array_keys(self::SLOT_ACCEPTS), $path, $property, $changes),
    };
  }

  /**
   * choices
   * The choices of a field "choice", value => label: a value without ":" nor line break (the form writes them "value:
   * label", one by line), a label on one line.
   *
   * @param mixed        $value
   * @param string       $path
   * @param string       $property
   * @param ModelChanges $changes
   *
   * @return array<string, string>|Invalid
   */
  private function choices(mixed $value, string $path, string $property, ModelChanges $changes): array|Invalid
  {
    if (!\is_array($value) || [] === $value || array_is_list($value))
    {
      return $this->invalid($path, $property, 'content_block.mcp.model_errors.choices', $changes);
    }
    $choices = [];
    foreach ($value as $choice => $label)
    {
      $choice = trim((string) $choice);
      if ('' === $choice || \strlen($choice) > 255 || 1 === preg_match('/[:\r\n]/', $choice) || !\is_string($label) || 1 === preg_match('/[\r\n]/', $label))
      {
        return $this->invalid($path, $property, 'content_block.mcp.model_errors.choices', $changes);
      }
      $choices[$choice] = '' !== trim($label) ? trim($label) : $choice;
    }

    return $choices;
  }

  /**
   * palette
   * Colors as hexadecimal codes.
   *
   * @param mixed        $value
   * @param string       $path
   * @param string       $property
   * @param ModelChanges $changes
   *
   * @return list<string>|Invalid
   */
  private function palette(mixed $value, string $path, string $property, ModelChanges $changes): array|Invalid
  {
    $colors = $this->strings($value, $path, $property, $changes);
    if ($colors instanceof Invalid)
    {
      return $colors;
    }
    foreach ($colors as $color)
    {
      if ([] === ColorType::palette([$color]))
      {
        return $this->invalid($path, $property, 'content_block.mcp.model_errors.palette', $changes, ['%color%' => $color]);
      }
    }

    return ColorType::palette($colors);
  }

  /**
   * among
   * A list of values of a set (the tags of the configuration, the languages of the code), in the order of the set.
   *
   * @param mixed        $value
   * @param list<string> $allowed
   * @param string       $path
   * @param string       $property
   * @param ModelChanges $changes
   *
   * @return list<string>|Invalid|null null for an empty list: the default values of the field type
   */
  private function among(mixed $value, array $allowed, string $path, string $property, ModelChanges $changes): array|Invalid|null
  {
    $values = $this->strings($value, $path, $property, $changes);
    if ($values instanceof Invalid || [] === $values)
    {
      return [] === $values ? null : $values;
    }
    $unknown = array_diff($values, $allowed);
    if ([] !== $unknown)
    {
      return $this->invalid($path, $property, 'content_block.mcp.model_errors.among', $changes, ['%values%' => implode(', ', $unknown), '%allowed%' => implode(', ', $allowed)]);
    }

    return array_values(array_intersect($allowed, $values));
  }

  /**
   * templates
   * The templates sent merged by channel: a path or null (channel of format html), a boolean (format json).
   *
   * @param array<string, mixed> $current
   * @param mixed                $value
   * @param ModelChanges         $changes
   *
   * @return array<string, mixed>|Invalid
   */
  private function templates(array $current, mixed $value, ModelChanges $changes): array|Invalid
  {
    if (!\is_array($value) || ([] !== $value && array_is_list($value)))
    {
      return $this->invalid(null, 'templates', 'content_block.mcp.model_errors.templates', $changes, ['%channels%' => implode(', ', array_keys($this->channels))]);
    }
    foreach ($value as $channel => $template)
    {
      $channel = (string) $channel;
      $json = Configuration::FORMAT_JSON === ($this->channels[$channel]['format'] ?? null);
      if (!isset($this->channels[$channel]) || ($json ? !\is_bool($template) : null !== $template && !\is_string($template)))
      {
        return $this->invalid(null, "templates.{$channel}", 'content_block.mcp.model_errors.templates', $changes, ['%channels%' => implode(', ', array_keys($this->channels))]);
      }
      $current[$channel] = \is_string($template) && '' === trim($template) ? null : $template;
    }

    return $current;
  }

  /**
   * variants
   * The variants of the model, in their order (a list replaces them): keyname, label, default, labels in the other
   * languages.
   *
   * @param mixed        $value
   * @param ModelChanges $changes
   *
   * @return list<array<string, mixed>>|Invalid
   */
  private function variants(mixed $value, ModelChanges $changes): array|Invalid
  {
    if (!\is_array($value) || !array_is_list($value))
    {
      return $this->invalid(null, 'variants', 'content_block.mcp.model_errors.variants', $changes);
    }
    $variants = [];
    foreach ($value as $index => $variant)
    {
      $property = "variants[{$index}]";
      $keyname = \is_array($variant) && \is_string($variant['keyname'] ?? null) ? trim($variant['keyname']) : '';
      $unknown = \is_array($variant) ? array_diff(array_map('strval', array_keys($variant)), ['keyname', 'label', 'default', 'translations']) : [];
      if ('' === $keyname || [] !== $unknown || !\is_string($variant['label'] ?? '') || !\is_bool($variant['default'] ?? false))
      {
        return $this->invalid(null, $property, 'content_block.mcp.model_errors.variants', $changes);
      }
      if (isset($variants[$keyname]))
      {
        return $this->invalid(null, $property, 'content_block.mcp.model_errors.variant_twice', $changes, ['%variant%' => $keyname]);
      }
      $translations = $this->translations([], $variant['translations'] ?? [], ['label'], null, $changes, $property.'.');
      if ($translations instanceof Invalid)
      {
        return $translations;
      }
      $variants[$keyname] = ['keyname' => $keyname, 'label' => \is_string($variant['label'] ?? null) ? $variant['label'] : '', 'default' => true === ($variant['default'] ?? false), 'translations' => $translations];
    }

    return array_values($variants);
  }

  /**
   * styles
   * The style axes sent merged by axis (null: the axis is no longer used): the values of the axis used, one of them by
   * default or null.
   *
   * @param array<string, mixed> $current
   * @param mixed                $value
   * @param ModelChanges         $changes
   *
   * @return array<string, mixed>|Invalid
   */
  private function styles(array $current, mixed $value, ModelChanges $changes): array|Invalid
  {
    if (!\is_array($value) || ([] !== $value && array_is_list($value)))
    {
      return $this->invalid(null, 'styles', 'content_block.mcp.model_errors.styles', $changes);
    }
    foreach ($value as $axis => $definition)
    {
      $axis = (string) $axis;
      $property = "styles.{$axis}";
      if (!isset($this->styleAxes[$axis]))
      {
        return $this->invalid(null, $property, 'content_block.mcp.model_errors.style_axis', $changes, ['%axis%' => $axis, '%axes%' => implode(', ', array_keys($this->styleAxes))]);
      }
      if (null === $definition)
      {
        unset($current[$axis]);
        continue;
      }
      $allowed = array_map('strval', \is_array($this->styleAxes[$axis]['values'] ?? null) ? $this->styleAxes[$axis]['values'] : []);
      $values = \is_array($definition) ? $this->strings($definition['values'] ?? null, null, $property.'.values', $changes) : new Invalid();
      if ($values instanceof Invalid || [] === $values || [] !== array_diff($values, $allowed) || [] !== array_diff(array_map('strval', array_keys($definition)), ['values', 'default']))
      {
        return $this->invalid(null, $property, 'content_block.mcp.model_errors.style_values', $changes, ['%axis%' => $axis, '%values%' => implode(', ', $allowed)]);
      }
      $default = $definition['default'] ?? null;
      if (null !== $default && !\in_array($default, $values, true))
      {
        return $this->invalid(null, $property.'.default', 'content_block.mcp.model_errors.style_default', $changes, ['%axis%' => $axis]);
      }
      $current[$axis] = ['values' => array_values(array_unique($values)), 'default' => $default];
    }

    return $current;
  }

  /**
   * accepts
   * What a container or a slot group accepts, merged by key: categories and components (lists), layout and libraries
   * (booleans); blocks (boolean) for a container.
   *
   * @param array<string, mixed> $current
   * @param mixed                $value
   * @param list<string>         $keys
   * @param string|null          $path
   * @param string               $property
   * @param ModelChanges         $changes
   *
   * @return array<string, mixed>|Invalid
   */
  private function accepts(array $current, mixed $value, array $keys, ?string $path, string $property, ModelChanges $changes): array|Invalid
  {
    if (!\is_array($value) || ([] !== $value && array_is_list($value)))
    {
      return $this->invalid($path, $property, 'content_block.mcp.model_errors.accepts', $changes, ['%keys%' => implode(', ', $keys)]);
    }
    foreach ($value as $key => $accepted)
    {
      $key = (string) $key;
      $normalized = match (true)
      {
        !\in_array($key, $keys, true) => $this->invalid($path, "{$property}.{$key}", 'content_block.mcp.model_errors.accepts', $changes, ['%keys%' => implode(', ', $keys)]),
        \in_array($key, ['categories', 'components'], true) => $this->strings($accepted, $path, "{$property}.{$key}", $changes),
        default => $this->bool($accepted, $path, "{$property}.{$key}", $changes),
      };
      if ($normalized instanceof Invalid)
      {
        return $normalized;
      }
      $current[$key] = $normalized;
    }

    return $current;
  }

  /**
   * restrictions
   * Where the model can be placed, in their order (a list replaces them).
   *
   * @param mixed        $value
   * @param ModelChanges $changes
   *
   * @return list<array<string, string>>|Invalid
   */
  private function restrictions(mixed $value, ModelChanges $changes): array|Invalid
  {
    if (!\is_array($value) || !array_is_list($value))
    {
      return $this->invalid(null, 'restrictions', 'content_block.mcp.model_errors.restrictions', $changes);
    }
    $restrictions = [];
    foreach ($value as $index => $restriction)
    {
      $keys = ['condition', 'owner', 'ownerId', 'area', 'container'];
      $valid = \is_array($restriction) && [] === array_diff(array_map('strval', array_keys($restriction)), $keys)
        && \in_array($restriction['condition'] ?? RestrictionModel::INCLUDE, [RestrictionModel::INCLUDE, RestrictionModel::EXCLUDE], true);
      $normalized = ['condition' => RestrictionModel::INCLUDE, 'owner' => RestrictionModel::ALL, 'ownerId' => RestrictionModel::ALL, 'area' => RestrictionModel::ALL, 'container' => RestrictionModel::ALL];
      foreach ($valid ? $restriction : [] as $key => $text)
      {
        $valid = $valid && \is_string($text) && '' !== $text;
        $normalized[$key] = \is_string($text) ? $text : '';
      }
      if (!$valid)
      {
        return $this->invalid(null, "restrictions[{$index}]", 'content_block.mcp.model_errors.restrictions', $changes);
      }
      $restrictions[] = $normalized;
    }

    return $restrictions;
  }

  /**
   * translations
   * The texts in the other languages of the interface, merged by language and by text (null removes).
   *
   * @param array<string, mixed> $current
   * @param mixed                $value
   * @param list<string>         $keys    the texts of the entity
   * @param string|null          $path
   * @param ModelChanges         $changes
   * @param string               $prefix  prefix of the property in the errors
   *
   * @return array<string, mixed>|Invalid
   */
  private function translations(array $current, mixed $value, array $keys, ?string $path, ModelChanges $changes, string $prefix = ''): array|Invalid
  {
    $property = $prefix.'translations';
    if (!\is_array($value) || ([] !== $value && array_is_list($value)))
    {
      return $this->invalid($path, $property, 'content_block.mcp.model_errors.translations', $changes, ['%languages%' => implode(', ', $this->texts->languages()) ?: '-', '%keys%' => implode(', ', $keys)]);
    }
    foreach ($value as $language => $texts)
    {
      $language = (string) $language;
      if (null === $texts)
      {
        unset($current[$language]);
        continue;
      }
      if (!\in_array($language, $this->texts->languages(), true) || !\is_array($texts) || ([] !== $texts && array_is_list($texts)) || [] !== array_diff(array_map('strval', array_keys($texts)), $keys))
      {
        return $this->invalid($path, "{$property}.{$language}", 'content_block.mcp.model_errors.translations', $changes, ['%languages%' => implode(', ', $this->texts->languages()) ?: '-', '%keys%' => implode(', ', $keys)]);
      }
      foreach ($texts as $key => $text)
      {
        if (null === $text || '' === $text || [] === $text)
        {
          unset($current[$language][$key]);
        }
        elseif (\is_string($text) || ('choices' === $key && \is_array($text)))
        {
          $current[$language][$key] = $text;
        }
        else
        {
          return $this->invalid($path, "{$property}.{$language}.{$key}", 'content_block.mcp.model_errors.translations', $changes, ['%languages%' => implode(', ', $this->texts->languages()), '%keys%' => implode(', ', $keys)]);
        }
      }
      if ([] === ($current[$language] ?? []))
      {
        unset($current[$language]);
      }
    }

    return $current;
  }

  /**
   * string
   *
   * @param mixed        $value
   * @param string|null  $path
   * @param string       $property
   * @param ModelChanges $changes
   *
   * @return string|Invalid
   */
  private function string(mixed $value, ?string $path, string $property, ModelChanges $changes): string|Invalid
  {
    return \is_string($value) ? $value : $this->invalid($path, $property, 'content_block.mcp.model_errors.string', $changes);
  }

  /**
   * nullableString
   *
   * @param mixed        $value
   * @param string|null  $path
   * @param string       $property
   * @param ModelChanges $changes
   *
   * @return string|Invalid|null
   */
  private function nullableString(mixed $value, ?string $path, string $property, ModelChanges $changes): string|Invalid|null
  {
    return null === $value || '' === $value ? null : $this->string($value, $path, $property, $changes);
  }

  /**
   * bool
   *
   * @param mixed        $value
   * @param string|null  $path
   * @param string       $property
   * @param ModelChanges $changes
   *
   * @return bool|Invalid
   */
  private function bool(mixed $value, ?string $path, string $property, ModelChanges $changes): bool|Invalid
  {
    return \is_bool($value) ? $value : $this->invalid($path, $property, 'content_block.mcp.model_errors.boolean', $changes);
  }

  /**
   * strings
   * A list of strings, without the empty ones and the duplicates.
   *
   * @param mixed        $value
   * @param string|null  $path
   * @param string       $property
   * @param ModelChanges $changes
   *
   * @return list<string>|Invalid
   */
  private function strings(mixed $value, ?string $path, string $property, ModelChanges $changes): array|Invalid
  {
    if (!\is_array($value) || !array_is_list($value) || [] !== array_filter($value, static fn (mixed $item): bool => !\is_string($item)))
    {
      return $this->invalid($path, $property, 'content_block.mcp.model_errors.strings', $changes);
    }

    return GroupType::names($value);
  }

  /**
   * invalid
   * An error added: the value is not taken.
   *
   * @param string|null           $path
   * @param string                $property
   * @param string                $key
   * @param ModelChanges          $changes
   * @param array<string, string> $parameters
   *
   * @return Invalid
   */
  private function invalid(?string $path, string $property, string $key, ModelChanges $changes, array $parameters = []): Invalid
  {
    $changes->addError($path, $property, $key, $parameters);

    return new Invalid();
  }
}
