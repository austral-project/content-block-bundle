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
 * Austral List Field Type.
 *
 * Rows of the fields of the children of the field (ComponentValue::row), given as a list of rows, each row the
 * values by keyname. Options min and max (admin).
 *
 *   {% for item in values.items %}{{ item.title }}{% endfor %}
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ListType extends AbstractFieldType
{
  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'list';
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefault('min', null)->setAllowedTypes('min', ['null', 'int']);
    $resolver->setDefault('max', null)->setAllowedTypes('max', ['null', 'int']);
  }

  /**
   * {@inheritDoc}
   *
   * @return list<array<string, mixed>>
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): array
  {
    $rows = $context->rows($value);
    $max = $context->option('max');

    return \is_int($max) && $max > 0 ? \array_slice($rows, 0, $max) : $rows;
  }

  /**
   * {@inheritDoc}
   *
   * @return list<array<string, mixed>>
   */
  protected function emptyValue(FieldContext $context): array
  {
    return [];
  }
}
