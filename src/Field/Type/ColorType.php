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
 * A color of the palette of the design system, by name (content of the value), given as a Color. Option "palette":
 * the allowed names (empty: any name made of lowercase letters, digits, "_" and "-").
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ColorType extends AbstractFieldType
{
  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'color';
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
    $name = strtolower((string) $this->text($value));
    if (1 !== preg_match('/^[a-z0-9][a-z0-9_-]*\z/', $name))
    {
      return null;
    }
    $palette = (array) $context->option('palette', []);
    // The palette is a list of names or names => labels
    $names = array_is_list($palette) ? $palette : array_keys($palette);

    return [] === $names || \in_array($name, array_map('strval', $names), true) ? new Color($name) : null;
  }
}
