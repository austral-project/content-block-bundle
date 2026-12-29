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
 * Austral Objects Field Type.
 *
 * Entities chosen and ordered in the admin (data "objectIds" of the value, a list of keys as for ObjectType), given as
 * a list of ObjectRef, each one once. Options: entityClass, max (admin). The keys follow the rule of ObjectType, the others
 * are ignored.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ObjectsType extends AbstractFieldType
{
  /**
   * Key of the chosen objects in the data of the value.
   */
  public const string DATA_OBJECTS = 'objectIds';

  /**
   * ObjectsType constructor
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
    return 'objects';
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefault('entityClass', null)->setAllowedTypes('entityClass', ['null', 'string']);
    $resolver->setDefault('max', null)->setAllowedTypes('max', ['null', 'int']);
  }

  /**
   * {@inheritDoc}
   *
   * @return list<ObjectRef>
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): array
  {
    $keys = $value->getDataValue(self::DATA_OBJECTS);
    $references = [];
    foreach (\is_array($keys) ? $keys : [] as $key)
    {
      if (\is_scalar($key) && null !== ($reference = ObjectType::reference((string) $key, $context, $this->targets, $this->logger)))
      {
        $references[(string) $reference] = $reference;
      }
    }

    return array_values($references);
  }

  /**
   * {@inheritDoc}
   *
   * @return list<ObjectRef>
   */
  protected function emptyValue(FieldContext $context): array
  {
    return [];
  }
}
