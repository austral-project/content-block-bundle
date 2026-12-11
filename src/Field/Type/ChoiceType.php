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
use Austral\ContentBlockBundle\Value\Choice;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Choice Field Type.
 *
 * One or several values chosen in the choices of the field (data "choice" of the value, as in 3.x), given as a
 * Choice. Options: choices (value => label), multiple, expanded (admin: radio buttons or check boxes). A value that is
 * not a choice of the field is ignored.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ChoiceType extends AbstractFieldType
{
  /**
   * Key of the chosen values in the data of the value.
   */
  public const string DATA_CHOICE = 'choice';

  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'choice';
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefault('choices', [])->setAllowedTypes('choices', 'array');
    $resolver->setDefault('multiple', false)->setAllowedTypes('multiple', 'bool');
    $resolver->setDefault('expanded', false)->setAllowedTypes('expanded', 'bool');
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): ?Choice
  {
    $labels = [];
    foreach ((array) $context->option('choices', []) as $choice => $label)
    {
      $labels[(string) $choice] = \is_scalar($label) ? (string) $label : (string) $choice;
    }
    $chosen = $value->getDataValue(self::DATA_CHOICE);
    $chosen = array_values(array_unique(array_map('strval', array_filter(\is_array($chosen) ? $chosen : [$chosen], is_scalar(...)))));
    $chosen = array_values(array_filter($chosen, static fn (string $choice): bool => isset($labels[$choice])));
    if (!$context->option('multiple', false))
    {
      $chosen = \array_slice($chosen, 0, 1);
    }

    return [] === $chosen ? null : new Choice($chosen, array_intersect_key($labels, array_flip($chosen)));
  }
}
