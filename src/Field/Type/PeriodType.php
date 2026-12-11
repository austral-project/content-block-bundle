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
use Austral\ContentBlockBundle\Exception\InvalidFieldValueException;
use Austral\ContentBlockBundle\Field\AbstractFieldType;
use Austral\ContentBlockBundle\Field\FieldContext;
use Austral\ContentBlockBundle\Value\Period;

/**
 * Austral Period Field Type.
 *
 * Two dates: the start is the date of the value, the end its data "dateEnd" (ISO 8601), given as a Period.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PeriodType extends AbstractFieldType
{
  /**
   * Key of the end in the data of the value.
   */
  public const string DATA_END = 'dateEnd';

  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'period';
  }

  /**
   * {@inheritDoc}
   */
  public function normalize(ComponentValueInterface $value, FieldContext $context): void
  {
    $end = self::end($value);
    $start = $value->getDate();
    if (null !== $start && null !== $end && $end < $start)
    {
      throw new InvalidFieldValueException('content_block.field_errors.period', [], 'The end of the period is before its start.');
    }
    $value->setDataValue(self::DATA_END, $end?->format(\DATE_ATOM));
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): ?Period
  {
    $start = self::immutableDate($value->getDate());
    $end = self::end($value);

    return null !== $start || null !== $end ? new Period($start, $end) : null;
  }

  /**
   * end
   *
   * @param ComponentValueInterface $value
   *
   * @return \DateTimeImmutable|null
   */
  private static function end(ComponentValueInterface $value): ?\DateTimeImmutable
  {
    $end = $value->getDataValue(self::DATA_END);
    if ($end instanceof \DateTimeInterface)
    {
      return \DateTimeImmutable::createFromInterface($end);
    }
    if (!\is_string($end) || '' === $end)
    {
      return null;
    }
    try
    {
      return new \DateTimeImmutable($end);
    }
    catch (\Exception)
    {
      return null;
    }
  }
}
