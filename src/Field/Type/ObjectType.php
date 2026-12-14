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
use Austral\ContentBlockBundle\Target\ContentBlockTargets;
use Austral\ContentBlockBundle\Value\ObjectRef;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Object Field Type.
 *
 * An entity chosen in the admin (data "objectId" of the value, "<class>::<id>" or the id with the option
 * "entityClass" of the field, as in 3.x), given as an ObjectRef: the entity is loaded by the template
 * (austral_content_block_object) or by a data provider, never when the tree is built. The class must be a target with
 * object: true (attribute ContentBlockTarget); a key of another class than the option entityClass is null.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ObjectType extends AbstractFieldType
{
  /**
   * Key of the chosen object in the data of the value.
   */
  public const string DATA_OBJECT = 'objectId';

  /**
   * ObjectType constructor
   *
   * @param ContentBlockTargets $targets entities that can be chosen (object: true)
   */
  public function __construct(private readonly ContentBlockTargets $targets)
  {
  }

  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'object';
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefault('entityClass', null)->setAllowedTypes('entityClass', ['null', 'string']);
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): ?ObjectRef
  {
    $key = $this->stringData($value, self::DATA_OBJECT);
    $reference = null !== $key ? ObjectRef::fromKey($key, self::entityClass($context)) : null;

    return null !== $reference && null !== $this->targets->forObject($reference->class) ? $reference : null;
  }

  /**
   * entityClass
   * The class of the option "entityClass" ("all": the class is in each key; "<name>::<class>" of 3.x: the class).
   *
   * @param FieldContext $context
   *
   * @return string|null
   */
  public static function entityClass(FieldContext $context): ?string
  {
    $class = $context->option('entityClass');
    if (!\is_string($class) || '' === $class || 'all' === $class)
    {
      return null;
    }

    return str_contains($class, '::') ? substr($class, strrpos($class, '::') + 2) : $class;
  }
}
