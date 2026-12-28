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
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\FieldFormContext;
use Austral\ContentBlockBundle\Bridge\Admin\Model\RestrictionModel;
use Austral\ContentBlockBundle\Bridge\Admin\Model\VariantModel;
use Austral\ContentBlockBundle\DataProvider\DataProviderRegistry;
use Austral\ContentBlockBundle\DependencyInjection\Configuration;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Field\Type\ColorType;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\ContentBlockBundle\Field\Type\ListType;

/**
 * Austral Model Reader.
 *
 * A component model (EditorComponent) in the format of the MCP tools of the models: the format that
 * content_block_model_create accepts and that content_block_model_update changes. The general properties (keyname,
 * name, description, category, state, container, render cache, a template by channel of the configuration, data
 * provider when the application has some, variants, style axes of the configuration (their values of the
 * configuration), accepted content, restrictions,
 * the texts in the other languages of the interface) and the tree of the fields (keyname, name, type, required, label
 * hidden, variants, role JSON-LD, the options of its type, texts in the other languages, the fields of a group or a
 * list), as the form of the module of the components gives them. Read only: the ids, the number of blocks using the
 * model and the number of values of each field (ModelUsage).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class ModelReader
{
  /**
   * The options of the fields read and written by the tools: the options of the form of a field (by types:
   * EditorComponentAdmin::OPTION_TYPES).
   */
  public const array OPTIONS = ['tags', 'languages', 'choices', 'multiple', 'expanded', 'min', 'max', 'step', 'ratio', 'palette', 'entityClass', GroupType::OPTION_DIRECTION, GroupType::OPTION_SLOT, GroupType::OPTION_ACCEPTS];

  /**
   * ModelReader constructor
   *
   * @param EditorTexts                         $texts         languages of the interface whose texts are translated
   * @param ModelUsage                          $usage
   * @param DataProviderRegistry                $dataProviders
   * @param array<string, array<string, mixed>> $channels      austral_content_block.channels
   * @param array<string, array<string, mixed>> $styleAxes     austral_content_block.style_axes
   */
  public function __construct(
    private readonly EditorTexts $texts,
    private readonly ModelUsage $usage,
    private readonly DataProviderRegistry $dataProviders,
    private readonly array $channels,
    private readonly array $styleAxes,
  ) {
  }

  /**
   * read
   * The model, its fields in their order; with its usage (one query for the blocks, one for the values) for a saved
   * model.
   *
   * @param EditorComponentInterface $component
   * @param bool                     $usage     with the number of blocks and of values (false for a new model)
   *
   * @return array<string, mixed>
   */
  public function read(EditorComponentInterface $component, bool $usage = true): array
  {
    $values = $usage ? $this->usage->values($component) : [];
    $model = [
      'id' => $component->getId(),
      'keyname' => $component->getKeyname(),
      'name' => (string) $component->getName(),
      'description' => $component->getDescription(),
      'category' => $component->getCategory(),
      'enabled' => $component->getIsEnabled(),
      'container' => $component->getIsContainer(),
      'renderCache' => $component->getRenderCache(),
      'templates' => $this->templates($component),
    ];
    // As the schema: without data providers, no property (the data provider saved is kept)
    if ([] !== $this->dataProviders->getNames())
    {
      $model['dataProvider'] = $component->getDataProvider();
    }
    $model += [
      'variants' => $this->variants($component),
      'styles' => $this->styles($component),
      'accepts' => $this->accepts($component),
      'restrictions' => array_map(static fn (RestrictionModel $restriction): array => [
        'condition' => (string) $restriction->condition,
        'owner' => (string) $restriction->owner,
        'ownerId' => (string) $restriction->ownerId,
        'area' => (string) $restriction->area,
        'container' => (string) $restriction->container,
      ], RestrictionModel::fromArray($component->getRestrictions())),
      'translations' => $this->translations($component->getTranslations(), ['name', 'description']),
      'fields' => $this->fields($component->getRootFields(), $values, $usage),
    ];
    if ($usage)
    {
      $model['usage'] = ['blocks' => $this->usage->blocks($component)];
    }

    return $model;
  }

  /**
   * fields
   * The fields of a level, by position, and the fields of their groups and lists.
   *
   * @param array<int, EditorComponentTypeInterface> $fields
   * @param array<string, int>                       $values number of values by id of field
   * @param bool                                     $usage
   *
   * @return list<array<string, mixed>>
   */
  private function fields(array $fields, array $values, bool $usage): array
  {
    usort($fields, static fn (EditorComponentTypeInterface $a, EditorComponentTypeInterface $b): int => $a->getPosition() <=> $b->getPosition());
    $read = [];
    foreach ($fields as $field)
    {
      $type = (string) $field->getType();
      $entry = [
        'id' => $field->getId(),
        'keyname' => (string) $field->getKeyname(),
        'name' => (string) $field->getName(),
        'type' => $type,
        'required' => $field->getIsRequired(),
        'hideLabel' => true === $field->getOption(FieldFormContext::OPTION_HIDE_LABEL),
        'variants' => array_values(array_map('strval', $field->getVariants())),
        'jsonLdRole' => $field->getJsonLdRole(),
        'options' => (object) self::options($field),
        'translations' => $this->translations($field->getTranslations(), ['name', 'choices']),
      ];
      if ($usage)
      {
        $entry['values'] = $values[$field->getId()] ?? 0;
      }
      if (\in_array($type, [GroupType::getName(), ListType::getName()], true))
      {
        $entry['fields'] = $this->fields($field->getChildren()->toArray(), $values, $usage);
      }
      $read[] = $entry;
    }

    return $read;
  }

  /**
   * options
   * The options of a field that the form of its type offers (EditorComponentAdmin::OPTION_TYPES), normalised as the
   * form reads them: null or false when an option is not set.
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return array<string, mixed>
   */
  private static function options(EditorComponentTypeInterface $field): array
  {
    $type = (string) $field->getType();
    $options = [];
    foreach (self::optionNames($type) as $option)
    {
      $value = $field->getOption($option);
      $options[$option] = match ($option)
      {
        'tags', 'languages' => \is_array($value) ? array_values(array_map('strval', $value)) : null,
        'choices' => \is_array($value) ? (object) array_map(static fn (mixed $label): string => \is_scalar($label) ? (string) $label : '', $value) : null,
        'multiple', 'expanded', GroupType::OPTION_SLOT => (bool) $value,
        'min', 'max', 'step' => \is_int($value) || \is_float($value) ? $value : null,
        'ratio', 'entityClass' => \is_string($value) && '' !== $value ? $value : null,
        'palette' => ColorType::palette($value),
        GroupType::OPTION_DIRECTION => GroupType::direction($field),
        GroupType::OPTION_ACCEPTS => GroupType::isSlot($field) ? GroupType::slotAccepts($field) : null,
        default => $value,
      };
    }

    return $options;
  }

  /**
   * optionNames
   * The options of a field type.
   *
   * @param string $type
   *
   * @return list<string>
   */
  public static function optionNames(string $type): array
  {
    return array_values(array_filter(self::OPTIONS, static fn (string $option): bool => \in_array($type, EditorComponentAdmin::OPTION_TYPES[$option], true)));
  }

  /**
   * templates
   * The template of each channel of the configuration: a path (channel of format html) or a switch (format json).
   *
   * @param EditorComponentInterface $component
   *
   * @return object
   */
  private function templates(EditorComponentInterface $component): object
  {
    $templates = [];
    foreach ($this->channels as $channel => $definition)
    {
      $channel = (string) $channel;
      $templates[$channel] = Configuration::FORMAT_JSON === ($definition['format'] ?? Configuration::FORMAT_HTML) ? $component->hasTemplate($channel) : $component->getTemplate($channel);
    }

    return (object) $templates;
  }

  /**
   * variants
   *
   * @param EditorComponentInterface $component
   *
   * @return list<array{keyname: string, label: string, default: bool, translations: object}>
   */
  private function variants(EditorComponentInterface $component): array
  {
    return array_map(static fn (VariantModel $variant): array => [
      'keyname' => (string) $variant->keyname,
      'label' => (string) $variant->label,
      'default' => $variant->default,
      'translations' => (object) array_map(static fn (string $label): array => ['label' => $label], $variant->labels),
    ], VariantModel::fromArray($component->getVariants(), $component->getTranslations()));
  }

  /**
   * styles
   * The style axes of the configuration used by the model: their values among the values of the axis (as the schema),
   * and their default value (null when it is not one of them).
   *
   * @param EditorComponentInterface $component
   *
   * @return object
   */
  private function styles(EditorComponentInterface $component): object
  {
    $styles = [];
    foreach ($component->getStyleAxes() as $axis => $definition)
    {
      if (!isset($this->styleAxes[$axis]))
      {
        continue;
      }
      $allowed = array_map('strval', \is_array($this->styleAxes[$axis]['values'] ?? null) ? $this->styleAxes[$axis]['values'] : []);
      $values = array_values(array_intersect(array_map('strval', array_keys($definition['values'])), $allowed));
      $styles[$axis] = [
        'values' => $values,
        'default' => \in_array($definition['default'], $values, true) ? $definition['default'] : null,
      ];
    }

    return (object) $styles;
  }

  /**
   * accepts
   * What the model accepts when it is a container.
   *
   * @param EditorComponentInterface $component
   *
   * @return array{blocks: bool, categories: list<string>, components: list<string>, layout: bool, libraries: bool}
   */
  private function accepts(EditorComponentInterface $component): array
  {
    $accepts = $component->getAccepts();

    return [
      'blocks' => false !== ($accepts['blocks'] ?? true),
      'categories' => GroupType::names($accepts['categories'] ?? []),
      'components' => GroupType::names($accepts['components'] ?? []),
      'layout' => (bool) ($accepts['layout'] ?? true),
      'libraries' => (bool) ($accepts['libraries'] ?? true),
    ];
  }

  /**
   * translations
   * The texts in the other languages of the interface (EditorTexts), by language.
   *
   * @param array<string, array<string, mixed>> $translations
   * @param list<string>                        $keys         the texts read
   *
   * @return object
   */
  private function translations(array $translations, array $keys): object
  {
    $read = [];
    foreach ($this->texts->languages() as $language)
    {
      $texts = [];
      foreach ($keys as $key)
      {
        $text = $translations[$language][$key] ?? null;
        if (\is_string($text) && '' !== $text)
        {
          $texts[$key] = $text;
        }
        elseif (\is_array($text) && [] !== $text)
        {
          $texts[$key] = (object) array_map(static fn (mixed $label): string => \is_scalar($label) ? (string) $label : '', $text);
        }
      }
      if ([] !== $texts)
      {
        $read[$language] = $texts;
      }
    }

    return (object) $read;
  }
}
