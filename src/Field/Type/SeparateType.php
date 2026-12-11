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
 * Austral Separate Field Type.
 *
 * An element of the form of the admin (a separation between fields): it stores no value and gives nothing to the
 * templates.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SeparateType extends AbstractFieldType
{
  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'separate';
  }

  /**
   * {@inheritDoc}
   */
  public function hasValue(): bool
  {
    return false;
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): mixed
  {
    return null;
  }
}
