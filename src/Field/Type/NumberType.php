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
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Number Field Type.
 *
 * A number (content of the value): an int, or a float when it has decimals. Options min, max and step (admin); a value
 * out of min / max is null.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class NumberType extends AbstractFieldType
{
  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'number';
  }

  /**
   * number
   * The number of a text (a decimal comma accepted): an int, or a float when it has decimals; null when it is not a
   * number.
   *
   * @param string|null $text
   *
   * @return int|float|null
   */
  public static function number(?string $text): int|float|null
  {
    $text = str_replace(',', '.', trim((string) $text));
    if (!is_numeric($text))
    {
      return null;
    }

    return str_contains($text, '.') || str_contains(strtolower($text), 'e') ? (float) $text : (int) $text;
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    foreach (['min', 'max', 'step'] as $option)
    {
      $resolver->setDefault($option, null)->setAllowedTypes($option, ['null', 'int', 'float']);
    }
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): int|float|null
  {
    $number = self::number($this->text($value));
    if (null === $number)
    {
      return null;
    }
    $min = $context->option('min');
    $max = $context->option('max');
    if ((is_numeric($min) && $number < $min) || (is_numeric($max) && $number > $max))
    {
      return null;
    }

    return $number;
  }
}
