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

namespace Austral\ContentBlockBundle\Style;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;

/**
 * Austral Style Resolver.
 *
 * The style values of a block, mobile first, and their CSS classes.
 *
 * - Axes: the ones stored on the block and the ones of its EditorComponent (their default value applies when the
 *   block has none). An axis that is not in austral_content_block.style_axes (theme, option, size, layout imported
 *   from 3.x) is kept: its classes are "<axis>-<value>".
 * - A value out of the values of the axis of the EditorComponent falls back on its default value; a value that cannot
 *   be a CSS class (other than lowercase letters, digits, "_" and "-") is ignored.
 * - Responsive axes (configuration; an unknown axis is responsive when a value by breakpoint is stored): the base
 *   value, then the value of each breakpoint of austral_content_block.breakpoints, in their order, each one inherited
 *   from the lower ones. The other axes have only the base value.
 * - Classes: "align-center" for the base value, "align-lg-left" for a breakpoint whose value differs from the lower
 *   one; no detection of the device on the server, the render cache stays valid.
 *
 * Result: {"align": {"base": "center", "lg": "left"}} (each breakpoint filled), classes ["align-center", "align-lg-left"].
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class StyleResolver
{
  /**
   * Key of the base value.
   */
  public const string BASE = ComponentInterface::BASE_BREAKPOINT;

  /**
   * Pattern of an axis and of a value used in a CSS class.
   */
  public const string CLASS_PART_PATTERN = '/^[a-z0-9_-]+\z/';

  /**
   * @var list<string> names of the breakpoints, in their order
   */
  private readonly array $breakpoints;

  /**
   * StyleResolver constructor
   *
   * @param array<string, mixed>                $breakpoints austral_content_block.breakpoints
   * @param array<string, array<string, mixed>> $styleAxes   austral_content_block.style_axes
   */
  public function __construct(array $breakpoints, private readonly array $styleAxes)
  {
    $this->breakpoints = array_map('strval', array_keys($breakpoints));
  }

  /**
   * getBreakpoints
   *
   * @return list<string>
   */
  public function getBreakpoints(): array
  {
    return $this->breakpoints;
  }

  /**
   * resolve
   * The style values of a block by axis and breakpoint (cascaded), and their classes.
   *
   * @param ComponentInterface            $component
   * @param EditorComponentInterface|null $editorComponent
   *
   * @return array{styles: array<string, array<string, string>>, classes: list<string>}
   */
  public function resolve(ComponentInterface $component, ?EditorComponentInterface $editorComponent): array
  {
    $stored = $component->getStyles();
    $editorAxes = $editorComponent?->getStyleAxes() ?? [];
    $styles = [];
    $classes = [];
    foreach (array_unique([...array_keys($editorAxes), ...array_keys($stored)]) as $axis)
    {
      $axis = (string) $axis;
      if (1 !== preg_match(self::CLASS_PART_PATTERN, $axis))
      {
        continue;
      }
      $values = $this->axisValues($axis, $stored[$axis] ?? null, $editorAxes[$axis] ?? null);
      if ([] === $values)
      {
        continue;
      }
      $styles[$axis] = $values;
      array_push($classes, ...self::axisClasses($axis, $values, $this->breakpoints));
    }

    return ['styles' => $styles, 'classes' => $classes];
  }

  /**
   * axisValues
   *
   * @param string                    $axis
   * @param mixed                     $stored value stored on the block: a string or the values by breakpoint
   * @param array<string, mixed>|null $editor axis of the EditorComponent: values and default
   *
   * @return array<string, string> values by breakpoint, cascaded, empty without base value nor breakpoint value
   */
  private function axisValues(string $axis, mixed $stored, ?array $editor): array
  {
    $allowed = \is_array($editor['values'] ?? null) ? array_map('strval', array_keys($editor['values'])) : null;
    $default = self::validValue($editor['default'] ?? null, $allowed);
    $byBreakpoint = \is_array($stored) ? $stored : [self::BASE => $stored];
    $responsive = (bool) ($this->styleAxes[$axis]['responsive'] ?? \is_array($stored));

    $values = [];
    $current = self::validValue($byBreakpoint[self::BASE] ?? null, $allowed) ?? $default;
    if (null !== $current)
    {
      $values[self::BASE] = $current;
    }
    if (!$responsive)
    {
      return $values;
    }
    foreach ($this->breakpoints as $breakpoint)
    {
      $current = self::validValue($byBreakpoint[$breakpoint] ?? null, $allowed) ?? $current;
      if (null !== $current)
      {
        $values[$breakpoint] = $current;
      }
    }

    return $values;
  }

  /**
   * axisClasses
   *
   * @param string                $axis
   * @param array<string, string> $values      values by breakpoint, cascaded
   * @param list<string>          $breakpoints
   *
   * @return list<string>
   */
  private static function axisClasses(string $axis, array $values, array $breakpoints): array
  {
    $classes = [];
    $previous = $values[self::BASE] ?? null;
    if (null !== $previous)
    {
      $classes[] = "{$axis}-{$previous}";
    }
    foreach ($breakpoints as $breakpoint)
    {
      $value = $values[$breakpoint] ?? null;
      if (null !== $value && $value !== $previous)
      {
        $classes[] = "{$axis}-{$breakpoint}-{$value}";
      }
      $previous = $value ?? $previous;
    }

    return $classes;
  }

  /**
   * validValue
   *
   * @param mixed             $value
   * @param list<string>|null $allowed values of the axis of the EditorComponent, null when it does not declare the axis
   *
   * @return string|null
   */
  private static function validValue(mixed $value, ?array $allowed): ?string
  {
    if (!\is_string($value) || 1 !== preg_match(self::CLASS_PART_PATTERN, $value))
    {
      return null;
    }

    return null === $allowed || [] === $allowed || \in_array($value, $allowed, true) ? $value : null;
  }
}
