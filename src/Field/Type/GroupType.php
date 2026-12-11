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

namespace Austral\ContentBlockBundle\Field\Type;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Field\AbstractFieldType;
use Austral\ContentBlockBundle\Field\FieldContext;

/**
 * Austral Group Field Type.
 *
 * The values of the fields of the children of the field, by keyname: the first row (a group has one row; 3.x kept
 * the last one by mistake). Null without value.
 *
 *   {{ values.banner.title }}
 *
 * Options (admin): "direction" lays out the children of the group in the block editor ("row" or "col", display of
 * the admin only); "slot" (true) makes the group a slot of a layout block: the blocks are dropped in it, as
 * Component::slot = the keyname of the group (a group in a list is never a slot); "accepts": what the slot accepts,
 * {"categories": [], "components": [], "layout": false, "libraries": true} (empty lists: every category, every
 * component). A slot keeps its own fields.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class GroupType extends AbstractFieldType
{
  /**
   * Option: layout of the children of the group in the block editor of the admin.
   */
  public const string OPTION_DIRECTION = 'direction';

  /**
   * Option: the group can receive blocks (a slot of a layout block).
   */
  public const string OPTION_SLOT = 'slot';

  /**
   * Option: what the slot accepts.
   */
  public const string OPTION_ACCEPTS = 'accepts';

  /**
   * The children side by side.
   */
  public const string DIRECTION_ROW = 'row';

  /**
   * The children one below the other (default).
   */
  public const string DIRECTION_COL = 'col';

  /**
   * isSlot
   * Whether a field is a group that can receive blocks.
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return bool
   */
  public static function isSlot(EditorComponentTypeInterface $field): bool
  {
    return self::getName() === $field->getType() && (bool) $field->getOption(self::OPTION_SLOT, false);
  }

  /**
   * direction
   * The layout of the children of a group in the block editor: "row" or "col".
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return string
   */
  public static function direction(EditorComponentTypeInterface $field): string
  {
    return self::DIRECTION_ROW === $field->getOption(self::OPTION_DIRECTION) ? self::DIRECTION_ROW : self::DIRECTION_COL;
  }

  /**
   * slotAccepts
   * What a slot group accepts, normalised (a slot refuses the layout blocks unless it accepts them).
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return array{categories: list<string>, components: list<string>, layout: bool, libraries: bool}
   */
  public static function slotAccepts(EditorComponentTypeInterface $field): array
  {
    $accepts = $field->getOption(self::OPTION_ACCEPTS);
    $accepts = \is_array($accepts) ? $accepts : [];

    return [
      'categories' => self::names($accepts['categories'] ?? []),
      'components' => self::names($accepts['components'] ?? []),
      'layout' => (bool) ($accepts['layout'] ?? false),
      'libraries' => (bool) ($accepts['libraries'] ?? true),
    ];
  }

  /**
   * names
   * Names (categories, keynames), trimmed, without the empty ones and the duplicates.
   *
   * @param mixed $names
   *
   * @return list<string>
   */
  public static function names(mixed $names): array
  {
    $list = [];
    foreach (\is_array($names) ? $names : [] as $name)
    {
      $name = \is_scalar($name) ? trim((string) $name) : '';
      if ('' !== $name)
      {
        $list[$name] = $name;
      }
    }

    return array_values($list);
  }

  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'group';
  }

  /**
   * {@inheritDoc}
   *
   * @return array<string, mixed>|null
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): ?array
  {
    return $context->rows($value)[0] ?? null;
  }
}
