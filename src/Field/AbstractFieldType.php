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

namespace Austral\ContentBlockBundle\Field;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Abstract Field Type.
 *
 * Base of the field types: not dynamic, stores a value, no option, nothing to normalise, null without value.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
abstract class AbstractFieldType implements FieldTypeInterface
{
  /**
   * {@inheritDoc}
   */
  public function isDynamic(): bool
  {
    return false;
  }

  /**
   * {@inheritDoc}
   */
  public function hasValue(): bool
  {
    return true;
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
  }

  /**
   * {@inheritDoc}
   */
  public function resolve(?ComponentValueInterface $value, FieldContext $context): mixed
  {
    return null !== $value ? $this->resolveValue($value, $context) : $this->emptyValue($context);
  }

  /**
   * {@inheritDoc}
   */
  public function normalize(ComponentValueInterface $value, FieldContext $context): void
  {
  }

  /**
   * resolveValue
   * Value given to the templates when the block has a value for the field.
   *
   * @param ComponentValueInterface $value
   * @param FieldContext            $context
   *
   * @return mixed
   */
  abstract protected function resolveValue(ComponentValueInterface $value, FieldContext $context): mixed;

  /**
   * emptyValue
   * Value given to the templates when the block has no value for the field.
   *
   * @param FieldContext $context
   *
   * @return mixed
   */
  protected function emptyValue(FieldContext $context): mixed
  {
    return null;
  }

  /**
   * text
   * The content of the value trimmed, null when it is empty.
   *
   * @param ComponentValueInterface $value
   *
   * @return string|null
   */
  protected static function text(ComponentValueInterface $value): ?string
  {
    $content = trim((string) $value->getContent());

    return '' === $content ? null : $content;
  }

  /**
   * stringData
   * A string of the data of the value, null when it is empty or not a scalar.
   *
   * @param ComponentValueInterface $value
   * @param string                  $key
   *
   * @return string|null
   */
  protected static function stringData(ComponentValueInterface $value, string $key): ?string
  {
    $data = $value->getDataValue($key);
    if (!\is_scalar($data) || \is_bool($data))
    {
      return null;
    }
    $data = trim((string) $data);

    return '' === $data ? null : $data;
  }

  /**
   * immutableDate
   *
   * @param \DateTimeInterface|null $date
   *
   * @return \DateTimeImmutable|null
   */
  protected static function immutableDate(?\DateTimeInterface $date): ?\DateTimeImmutable
  {
    return null !== $date ? \DateTimeImmutable::createFromInterface($date) : null;
  }
}
