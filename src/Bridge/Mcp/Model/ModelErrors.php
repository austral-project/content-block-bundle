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

use Symfony\Component\Form\FormInterface;

/**
 * Austral Model Errors.
 *
 * The errors of the form of the module of the components, after the submission of a model, named as the tools of the
 * models name them: the field by its path of keynames ("items.title") and the property of the format of the models
 * ("options.max", "templates.web", "variants[0].keyname"); the errors of the tree of the fields (keynames, slots, roles
 * JSON-LD, depth) on the property "fields".
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class ModelErrors
{
  /**
   * The properties of the general inputs of the form.
   */
  public const array PROPERTIES = [
    'isEnabled' => 'enabled',
    'isContainer' => 'container',
    'renderCache' => 'renderCache',
    'styleAxes' => 'styles',
    'acceptsBlocks' => 'accepts.blocks',
    'acceptsCategories' => 'accepts.categories',
    'acceptsComponents' => 'accepts.components',
    'acceptsLayout' => 'accepts.layout',
    'acceptsLibraries' => 'accepts.libraries',
  ];

  /**
   * The properties of the inputs of a field.
   */
  public const array FIELD_PROPERTIES = [
    'isRequired' => 'required',
    'optionHideLabel' => 'hideLabel',
    'fieldVariants' => 'variants',
    'type' => 'type',
    'parent' => 'parent',
  ];

  /**
   * collect
   * The errors of the form added to the changes, once each (an error given by several inputs of a field, or by the
   * form and by the field, is the same error for the tools: same field, same property, same message).
   *
   * @param FormInterface<mixed>  $form    the form submitted, not valid
   * @param array<string, string> $paths   the path of the field of each entry of the collection of the fields
   * @param ModelChanges          $changes
   *
   * @return void
   */
  public function collect(FormInterface $form, array $paths, ModelChanges $changes): void
  {
    $changes->focus(null, null);
    $collected = [];
    foreach ($form->getErrors(true) as $error)
    {
      $names = [];
      for ($origin = $error->getOrigin(); null !== $origin && null !== $origin->getParent(); $origin = $origin->getParent())
      {
        array_unshift($names, (string) $origin->getName());
      }
      if (ModelFormData::FIELDS === ($names[0] ?? null) && isset($names[1], $paths[$names[1]]))
      {
        [$field, $property] = [$paths[$names[1]], isset($names[2]) ? self::fieldProperty($names[2]) : null];
      }
      else
      {
        [$field, $property] = [null, [] !== $names ? self::property($names) : null];
      }
      $key = serialize([$field, $property, $error->getMessage()]);
      if (!isset($collected[$key]))
      {
        $collected[$key] = true;
        $changes->addMessage($field, $property, $error->getMessage());
      }
    }
  }

  /**
   * property
   * The property of a general input (its names from the form).
   *
   * @param non-empty-list<string> $names
   *
   * @return string
   */
  private static function property(array $names): string
  {
    $input = $names[0];
    if (str_starts_with($input, 'template_'))
    {
      return 'templates.'.substr($input, \strlen('template_'));
    }
    if (1 === preg_match('/^(name|description)_([a-z]{2}(?:[_-][A-Za-z]{2})?)\z/', $input, $matches))
    {
      return "translations.{$matches[2]}.{$matches[1]}";
    }
    if (\in_array($input, ['variants', 'restrictions'], true) && isset($names[1]))
    {
      return "{$input}[{$names[1]}]".(isset($names[2]) ? '.'.(str_starts_with($names[2], 'label_') ? 'translations.'.substr($names[2], 6).'.label' : $names[2]) : '');
    }
    if ('styleAxes' === $input && isset($names[1]))
    {
      return "styles.{$names[1]}".(isset($names[2]) ? ".{$names[2]}" : '');
    }

    return self::PROPERTIES[$input] ?? $input;
  }

  /**
   * fieldProperty
   * The property of an input of a field.
   *
   * @param string $input
   *
   * @return string
   */
  private static function fieldProperty(string $input): string
  {
    if (isset(self::FIELD_PROPERTIES[$input]))
    {
      return self::FIELD_PROPERTIES[$input];
    }
    if (1 === preg_match('/^(name|optionChoices)_(.+)\z/', $input, $matches))
    {
      return "translations.{$matches[2]}.".('name' === $matches[1] ? 'name' : 'choices');
    }
    if (false !== ($option = array_search($input, ModelFormData::OPTION_INPUTS, true)))
    {
      return "options.{$option}";
    }
    if (false !== ($key = array_search($input, ModelFormData::ACCEPTS_INPUTS, true)))
    {
      return "options.accepts.{$key}";
    }

    return $input;
  }
}
