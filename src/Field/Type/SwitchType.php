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
 * Austral Switch Field Type.
 *
 * A yes / no value (content of the value "1" or "0"), given as a bool; false without value.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SwitchType extends AbstractFieldType
{
  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'switch';
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): bool
  {
    return \in_array(strtolower((string) $this->text($value)), ['1', 'true', 'on', 'yes'], true);
  }

  /**
   * {@inheritDoc}
   */
  protected function emptyValue(FieldContext $context): bool
  {
    return false;
  }
}
