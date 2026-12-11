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

use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Exception\UnknownFieldTypeException;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Service\ServiceProviderInterface;

/**
 * Austral Field Type Registry.
 *
 * The field types by name (services tagged austral_content_block.field_type, created only when used).
 *
 * An unknown type is an explicit error (UnknownFieldTypeException); at render the TreeBuilder logs it and gives a
 * null value, so that a type removed from the application does not break the pages.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class FieldTypeRegistry
{
  /**
   * FieldTypeRegistry constructor
   *
   * @param ServiceProviderInterface<FieldTypeInterface> $types field types by name
   */
  public function __construct(private readonly ServiceProviderInterface $types)
  {
  }

  /**
   * has
   *
   * @param string $name
   *
   * @return bool
   */
  public function has(string $name): bool
  {
    return $this->types->has($name);
  }

  /**
   * get
   *
   * @param string $name
   *
   * @return FieldTypeInterface
   *
   * @throws UnknownFieldTypeException when no field type has this name
   */
  public function get(string $name): FieldTypeInterface
  {
    if (!$this->types->has($name))
    {
      throw new UnknownFieldTypeException($name, $this->getNames());
    }

    return $this->types->get($name);
  }

  /**
   * getNames
   *
   * @return list<string>
   */
  public function getNames(): array
  {
    $names = array_map('strval', array_keys($this->types->getProvidedServices()));
    sort($names);

    return $names;
  }

  /**
   * resolveOptions
   * The options of a field resolved by its type: the options the type does not define are ignored (options of the
   * 3.x versions, of another type), the invalid ones are an error.
   *
   * @param FieldTypeInterface           $type
   * @param EditorComponentTypeInterface $field
   *
   * @return array<string, mixed> an option with an invalid value is an error of the OptionsResolver
   */
  public function resolveOptions(FieldTypeInterface $type, EditorComponentTypeInterface $field): array
  {
    $resolver = new OptionsResolver();
    $type->configureOptions($resolver);

    return $resolver->resolve(array_intersect_key($field->getOptions(), array_flip($resolver->getDefinedOptions())));
  }
}
