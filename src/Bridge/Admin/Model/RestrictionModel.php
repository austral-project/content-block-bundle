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
 * Austral Restriction Model.
 *
 * A restriction of an EditorComponent or a Library in its admin form (an entry of the collection "restrictions"):
 * where the block may go (include) or not (exclude), stored in the JSON column restrictions:
 * [{"value": "Page:all", "condition": "include", "area": "all", "container": "all"}] (PlacementRules).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class RestrictionModel
{
  public const string INCLUDE = 'include';
  public const string EXCLUDE = 'exclude';
  public const string ALL = 'all';

  /**
   * Pattern of the value: "<short classname or all>:<all or id>".
   */
  public const string VALUE_PATTERN = '/^(?:all|[A-Za-z][A-Za-z0-9_]*)(?::[A-Za-z0-9_-]{1,64})?\z/';

  /**
   * @var string|null short classname of the owner, "all" for every owner
   */
  public ?string $owner = self::ALL;

  /**
   * @var string|null id of the owner, "all" for every owner of the class
   */
  public ?string $ownerId = self::ALL;

  /**
   * @var string|null
   */
  public ?string $condition = self::INCLUDE;

  /**
   * @var string|null
   */
  public ?string $area = self::ALL;

  /**
   * @var string|null keyname of the container
   */
  public ?string $container = self::ALL;

  /**
   * fromArray
   *
   * @param array<int, array<string, mixed>> $restrictions
   *
   * @return list<self>
   */
  public static function fromArray(array $restrictions): array
  {
    $models = [];
    foreach ($restrictions as $restriction)
    {
      [$owner, $ownerId] = array_pad(explode(':', \is_scalar($restriction['value'] ?? null) ? (string) $restriction['value'] : self::ALL, 2), 2, self::ALL);
      $model = new self();
      $model->owner = '' === $owner ? self::ALL : $owner;
      $model->ownerId = '' === $ownerId ? self::ALL : $ownerId;
      $model->condition = self::EXCLUDE === ($restriction['condition'] ?? null) ? self::EXCLUDE : self::INCLUDE;
      $model->area = \is_scalar($restriction['area'] ?? null) ? (string) $restriction['area'] : self::ALL;
      $model->container = \is_scalar($restriction['container'] ?? null) ? (string) $restriction['container'] : self::ALL;
      $models[] = $model;
    }

    return $models;
  }

  /**
   * toArray
   * The restrictions whose owner is valid.
   *
   * @param iterable<mixed> $models
   *
   * @return list<array{value: string, condition: string, area: string, container: string}>
   */
  public static function toArray(iterable $models): array
  {
    $restrictions = [];
    foreach ($models as $model)
    {
      if (!$model instanceof self)
      {
        continue;
      }
      $value = (trim((string) $model->owner) ?: self::ALL).':'.(trim((string) $model->ownerId) ?: self::ALL);
      if (1 !== preg_match(self::VALUE_PATTERN, $value))
      {
        continue;
      }
      $restrictions[] = [
        'value' => $value,
        'condition' => self::EXCLUDE === $model->condition ? self::EXCLUDE : self::INCLUDE,
        'area' => self::name($model->area),
        'container' => self::name($model->container),
      ];
    }

    return $restrictions;
  }

  /**
   * name
   * An area or a keyname of container (letters, digits, "_", "-"), "all" when it is empty or not valid.
   *
   * @param string|null $name
   *
   * @return string
   */
  private static function name(?string $name): string
  {
    $name = trim((string) $name);

    return 1 === preg_match('/^[A-Za-z0-9_-]{1,64}\z/', $name) ? $name : self::ALL;
  }
}
