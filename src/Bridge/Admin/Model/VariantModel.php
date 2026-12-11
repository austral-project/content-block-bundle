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
 * Austral Variant Model.
 *
 * A variant of an EditorComponent in its admin form (an entry of the collection "variants"), stored in the JSON column
 * variants: {"simple": {"label": "Simple", "default": true}}.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class VariantModel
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
   * @var bool
   */
  public bool $default = false;

  /**
   * @var int
   */
  public int $position = 0;

  /**
   * fromArray
   *
   * @param array<string, array{label?: mixed, default?: mixed}> $variants
   *
   * @return list<self>
   */
  public static function fromArray(array $variants): array
  {
    $models = [];
    foreach ($variants as $keyname => $variant)
    {
      $model = new self();
      $model->keyname = (string) $keyname;
      $model->label = \is_scalar($variant['label'] ?? null) ? (string) $variant['label'] : (string) $keyname;
      $model->default = (bool) ($variant['default'] ?? false);
      $model->position = \count($models);
      $models[] = $model;
    }

    return $models;
  }

  /**
   * toArray
   * The variants by keyname, sorted by position, one default at most (the first one checked).
   *
   * @param iterable<mixed> $models
   *
   * @return array<string, array{label: string, default: bool}>
   */
  public static function toArray(iterable $models): array
  {
    $models = array_values(array_filter(\is_array($models) ? $models : iterator_to_array($models), static fn (mixed $model): bool => $model instanceof self && null !== Keyname::normalize($model->keyname)));
    usort($models, static fn (self $a, self $b): int => $a->position <=> $b->position);
    $variants = [];
    $hasDefault = false;
    foreach ($models as $model)
    {
      $keyname = (string) Keyname::normalize($model->keyname);
      $variants[$keyname] = ['label' => trim((string) $model->label) ?: $keyname, 'default' => $model->default && !$hasDefault];
      $hasDefault = $hasDefault || $model->default;
    }

    return $variants;
  }
}
