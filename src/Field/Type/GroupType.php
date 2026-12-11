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
 * Austral Group Field Type.
 *
 * The values of the fields of the children of the field, by keyname: the first row (a group has one row; 3.x kept
 * the last one by mistake). Null without value.
 *
 *   {{ values.banner.title }}
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class GroupType extends AbstractFieldType
{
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
