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

/**
 * Austral Time Field Type.
 *
 * A time (date of the value, its time only is used), given as a \DateTimeImmutable.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TimeType extends AbstractFieldType
{
  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'time';
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): ?\DateTimeImmutable
  {
    return $this->immutableDate($value->getDate());
  }
}
