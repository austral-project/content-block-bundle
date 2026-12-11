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
use Austral\ContentBlockBundle\Exception\InvalidFieldValueException;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Field Type Interface.
 *
 * A type of field of the EditorComponents (EditorComponentType::getType()): the options of the field, the value given
 * to the templates (resolve) and the normalisation of a value before it is saved (normalize, called by the admin).
 * Tagged austral_content_block.field_type (automatic for the classes of the application implementing this interface),
 * found by its name.
 *
 * resolve() returns a scalar, a \DateTimeImmutable, a value object of Austral\ContentBlockBundle\Value, an array of
 * them or null: never an entity nor a service (the tree is serialised in a cache). No HTTP call, no query.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface FieldTypeInterface
{
  /**
   * Tag of the field types.
   */
  public const string TAG = 'austral_content_block.field_type';

  /**
   * getName
   * Name of the type, stored in EditorComponentType::type (title, image, video…).
   *
   * @return string
   */
  public static function getName(): string;

  /**
   * isDynamic
   * Whether the value depends on the request: the blocks with such a field are never kept in the render cache.
   *
   * @return bool
   */
  public function isDynamic(): bool;

  /**
   * hasValue
   * Whether the field stores a value (false for an element of the admin only, such as "separate").
   *
   * @return bool
   */
  public function hasValue(): bool;

  /**
   * configureOptions
   * Options of the type, stored in EditorComponentType::options (ratio, min, max, step, choices, tags…). The options
   * that the type does not define are ignored.
   *
   * @param OptionsResolver $resolver
   *
   * @return void
   */
  public function configureOptions(OptionsResolver $resolver): void;

  /**
   * resolve
   * Value given to the templates.
   *
   * @param ComponentValueInterface|null $value   null when the block has no value for the field
   * @param FieldContext                 $context
   *
   * @return mixed
   */
  public function resolve(?ComponentValueInterface $value, FieldContext $context): mixed;

  /**
   * normalize
   * Normalises a value before it is saved (called by the admin): parses a video URL, checks the host of an embed…
   *
   * @param ComponentValueInterface $value
   * @param FieldContext            $context
   *
   * @return void
   *
   * @throws InvalidFieldValueException when the value cannot be saved
   */
  public function normalize(ComponentValueInterface $value, FieldContext $context): void;
}
