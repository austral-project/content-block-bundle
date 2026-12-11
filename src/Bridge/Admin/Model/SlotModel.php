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

namespace Austral\ContentBlockBundle\Bridge\Admin\Model;

/**
 * Austral Slot Model.
 *
 * A slot of a layout block in the admin form of its EditorComponent (an entry of the collection "slots"), stored in
 * the JSON column slots: {"left": {"label": "Left", "accepts": {"categories": [], "components": [], "layout": false,
 * "libraries": true}}}. A slot refuses the layout blocks unless it accepts them.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SlotModel
{
  /**
   * @var string|null
   */
  public ?string $keyname = null;

  /**
   * @var string|null
   */
  public ?string $label = null;

  /**
   * @var string|null categories accepted, separated by commas (none: every category)
   */
  public ?string $categories = null;

  /**
   * @var list<string> keynames of the EditorComponents accepted
   */
  public array $components = [];

  /**
   * @var bool
   */
  public bool $layout = false;

  /**
   * @var bool
   */
  public bool $libraries = true;

  /**
   * @var int
   */
  public int $position = 0;

  /**
   * fromArray
   *
   * @param array<string, array<string, mixed>> $slots
   *
   * @return list<self>
   */
  public static function fromArray(array $slots): array
  {
    $models = [];
    foreach ($slots as $keyname => $slot)
    {
      $accepts = \is_array($slot['accepts'] ?? null) ? $slot['accepts'] : [];
      $model = new self();
      $model->keyname = (string) $keyname;
      $model->label = \is_scalar($slot['label'] ?? null) ? (string) $slot['label'] : (string) $keyname;
      $model->categories = implode(', ', array_map('strval', \is_array($accepts['categories'] ?? null) ? $accepts['categories'] : []));
      $model->components = array_values(array_map('strval', \is_array($accepts['components'] ?? null) ? $accepts['components'] : []));
      $model->layout = (bool) ($accepts['layout'] ?? false);
      $model->libraries = (bool) ($accepts['libraries'] ?? true);
      $model->position = \count($models);
      $models[] = $model;
    }

    return $models;
  }

  /**
   * toArray
   *
   * @param iterable<mixed> $models
   *
   * @return array<string, array{label: string, accepts: array{categories: list<string>, components: list<string>, layout: bool, libraries: bool}}>
   */
  public static function toArray(iterable $models): array
  {
    $models = array_values(array_filter(\is_array($models) ? $models : iterator_to_array($models), static fn (mixed $model): bool => $model instanceof self && null !== Keyname::normalize($model->keyname)));
    usort($models, static fn (self $a, self $b): int => $a->position <=> $b->position);
    $slots = [];
    foreach ($models as $model)
    {
      $keyname = (string) Keyname::normalize($model->keyname);
      $slots[$keyname] = [
        'label' => trim((string) $model->label) ?: $keyname,
        'accepts' => [
          'categories' => self::names(explode(',', (string) $model->categories)),
          'components' => self::names($model->components),
          'layout' => $model->layout,
          'libraries' => $model->libraries,
        ],
      ];
    }

    return $slots;
  }

  /**
   * names
   * Categories or keynames of EditorComponents, trimmed, without the empty ones (compared as they are stored).
   *
   * @param array<mixed> $names
   *
   * @return list<string>
   */
  public static function names(array $names): array
  {
    $list = [];
    foreach ($names as $name)
    {
      $name = \is_scalar($name) ? trim((string) $name) : '';
      if ('' !== $name)
      {
        $list[$name] = $name;
      }
    }

    return array_values($list);
  }
}
