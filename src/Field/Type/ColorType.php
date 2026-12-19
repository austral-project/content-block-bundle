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
use Austral\ContentBlockBundle\Field\AbstractFieldType;
use Austral\ContentBlockBundle\Field\FieldContext;
use Austral\ContentBlockBundle\Value\Color;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Color Field Type.
 *
 * A color chosen in the color picker of the editor (content of the value: its hexadecimal code), given as a Color.
 * Option "palette": the colors offered first by the picker (hexadecimal codes), any color can still be chosen.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ColorType extends AbstractFieldType
{
  /**
   * A color: "#" and 3, 6 or 8 hexadecimal digits (#rgb, #rrggbb, #rrggbbaa with its opacity).
   */
  public const string HEX_PATTERN = '/^#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})\z/';

  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'color';
  }

  /**
   * hex
   * The hexadecimal code of a color, lowercase, null when it is not one.
   *
   * @param mixed $color
   *
   * @return string|null
   */
  public static function hex(mixed $color): ?string
  {
    $color = \is_string($color) ? strtolower(trim($color)) : '';

    return 1 === preg_match(self::HEX_PATTERN, $color) ? $color : null;
  }

  /**
   * palette
   * The colors of a palette typed as a text (separated by spaces, commas or semicolons) or given as a list, without
   * the ones that are not a hexadecimal code, each one once.
   *
   * @param mixed $palette
   *
   * @return list<string>
   */
  public static function palette(mixed $palette): array
  {
    $colors = \is_array($palette) ? $palette : (preg_split('/[\s,;]+/', \is_string($palette) ? $palette : '') ?: []);

    return array_values(array_unique(array_filter(array_map(self::hex(...), $colors))));
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefault('palette', [])->setAllowedTypes('palette', 'array');
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): ?Color
  {
    $hex = self::hex($this->text($value));

    return null !== $hex ? new Color($hex) : null;
  }
}
