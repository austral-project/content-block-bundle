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
use Psr\Log\LoggerInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Object Field Type.
 *
 * An entity chosen in the admin (data "objectId" of the value: the id with the option "entityClass" of the field,
 * "<short class name>:<id>" without it), given as an ObjectRef: the entity is loaded by the template
 * (austral_content_block_object) or by a data provider, never when the tree is built. The class must be a target with
 * object: true (attribute ContentBlockTarget). Another key gives null and a warning in the logs: the admin does not find
 * it in its choices, the next save of the block would remove it.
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
   * @param ContentBlockTargets  $targets entities that can be chosen (object: true)
   * @param LoggerInterface|null $logger
   */
  public function __construct(
    private readonly ContentBlockTargets $targets,
    private readonly ?LoggerInterface $logger = null,
  ) {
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

    return null !== $key ? self::reference($key, $context, $this->targets, $this->logger) : null;
  }

  /**
   * reference
   * The reference of a key stored in a value (ObjectRef::fromKey()), null when the admin would not have written it.
   *
   * @param string               $key
   * @param FieldContext         $context
   * @param ContentBlockTargets  $targets
   * @param LoggerInterface|null $logger
   *
   * @return ObjectRef|null
   */
  public static function reference(string $key, FieldContext $context, ContentBlockTargets $targets, ?LoggerInterface $logger = null): ?ObjectRef
  {
    $class = self::entityClass($context);
    $reference = ObjectRef::fromKey($key, $class);
    $target = null !== $reference ? $targets->forObject($reference->class) : null;
    if (null !== $reference && null !== $target && (null !== $class || $reference->class === $target->getShortName()))
    {
      return $reference;
    }
    $logger?->warning('Content block: the object "{key}" of the field {keyname} is ignored, "{expected}" of a target with object: true is expected.', [
      'key' => $key,
      'keyname' => $context->field->getKeyname(),
      'expected' => null !== $class ? '<id>' : '<Class>:<id>',
    ]);

    return null;
  }

  /**
   * entityClass
   * The class of the option "entityClass", null for a field of every target.
   *
   * @param FieldContext $context
   *
   * @return string|null
   */
  public static function entityClass(FieldContext $context): ?string
  {
    $class = $context->option('entityClass');

    return \is_string($class) && '' !== $class ? $class : null;
  }
}
