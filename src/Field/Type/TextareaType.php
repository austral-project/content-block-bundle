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
 * Austral Textarea Field Type.
 *
 * A plain text on several lines (content of the value): the template prints it with nl2br after escaping
 * ({{ values.text|nl2br }}).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TextareaType extends AbstractFieldType
{
  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'textarea';
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): ?string
  {
    return $this->text($value);
  }
}
