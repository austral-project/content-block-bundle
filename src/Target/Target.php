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

namespace Austral\ContentBlockBundle\Target;

use Austral\ContentBlockBundle\Attribute\ContentBlockTarget;
use Austral\Contracts\Translate\TranslateMasterInterface;

/**
 * Austral Target.
 *
 * An entity opted in as a target of the content blocks (attribute ContentBlockTarget): its class, short name and
 * slugger (the names a key "<class>:<id>" may use), and the options of the attribute.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Target
{
  /**
   * Target constructor
   *
   * @param class-string $class            class of the entity
   * @param string       $slugger          slugger of the entity in the mapping of entity-bundle
   * @param string|null  $label            translation key of the entity in the admin
   * @param bool         $object           can be chosen in the fields "object" and "objects"
   * @param bool         $link             can be the target of an internal link
   * @param string|null  $orderBy
   * @param string       $orderType
   * @param string|null  $repositoryMethod
   * @param string|null  $enabledProperty  property (bool) telling whether an entity is enabled
   *
   * @throws \LogicException when the enabledProperty cannot be read on the class nor on its translation
   */
  public function __construct(
    public string $class,
    public string $slugger,
    public ?string $label = null,
    public bool $object = true,
    public bool $link = true,
    public ?string $orderBy = null,
    public string $orderType = 'ASC',
    public ?string $repositoryMethod = null,
    public ?string $enabledProperty = null,
  ) {
    if (null !== $enabledProperty && '' !== $enabledProperty && !self::isReadable($class, $enabledProperty))
    {
      throw new \LogicException(\sprintf('The enabledProperty "%s" of the attribute ContentBlockTarget of "%s" cannot be read: no method get%s(), is%s() or %s() on the entity nor on its translation.', $enabledProperty, $class, ucfirst($enabledProperty), ucfirst($enabledProperty), $enabledProperty));
    }
  }

  /**
   * fromAttribute
   *
   * @param class-string       $class
   * @param string             $slugger
   * @param ContentBlockTarget $attribute
   *
   * @return self
   */
  public static function fromAttribute(string $class, string $slugger, ContentBlockTarget $attribute): self
  {
    return new self(
      class: $class,
      slugger: $slugger,
      label: $attribute->label,
      object: $attribute->object,
      link: $attribute->link,
      orderBy: $attribute->orderBy,
      orderType: 'DESC' === strtoupper($attribute->orderType) ? 'DESC' : 'ASC',
      repositoryMethod: $attribute->repositoryMethod,
      enabledProperty: $attribute->enabledProperty,
    );
  }

  /**
   * getShortName
   * The class without its namespace, as stored in the keys "<class>:<id>" of 3.x (Component::objectClassname).
   *
   * @return string
   */
  public function getShortName(): string
  {
    $position = strrpos($this->class, '\\');

    return false === $position ? $this->class : substr($this->class, $position + 1);
  }

  /**
   * getNames
   * The names by which a key may give the class: the class, its short name, its slugger.
   *
   * @return list<string>
   */
  public function getNames(): array
  {
    return array_values(array_unique([$this->class, $this->getShortName(), $this->slugger]));
  }

  /**
   * isEnabled
   * Whether an entity of the target is enabled: always without enabledProperty; otherwise the value of the property
   * (getter get<Property>(), is<Property>() or <property>()), read on the entity, then on the current translation of
   * a master (checked when the target is created).
   *
   * @param object $entity
   *
   * @return bool
   */
  public function isEnabled(object $entity): bool
  {
    if (null === $this->enabledProperty || '' === $this->enabledProperty)
    {
      return true;
    }
    $value = self::read($entity, $this->enabledProperty);
    if (null === $value && $entity instanceof TranslateMasterInterface)
    {
      $translation = $entity->getTranslateCurrent() ?? $entity->getTranslateReferent();
      $value = null !== $translation ? self::read($translation, $this->enabledProperty) : null;
    }

    return true === $value || 1 === $value || '1' === $value;
  }

  /**
   * isReadable
   * Whether a property can be read on a class, or on the translation class of a translated entity.
   *
   * @param string $class
   * @param string $property
   *
   * @return bool
   */
  private static function isReadable(string $class, string $property): bool
  {
    if (null !== self::getter($class, $property))
    {
      return true;
    }
    if (!is_a($class, TranslateMasterInterface::class, true))
    {
      return false;
    }
    try
    {
      $translation = new \ReflectionClass($class)->newInstanceWithoutConstructor()->getTranslateClassname();
    }
    catch (\Throwable)
    {
      return false;
    }

    return null !== self::getter($translation, $property);
  }

  /**
   * getter
   * The method reading a property: get<Property>(), is<Property>() or <property>().
   *
   * @param object|string $entity   object or class
   * @param string        $property
   *
   * @return string|null
   */
  private static function getter(object|string $entity, string $property): ?string
  {
    $name = ucfirst($property);
    foreach (["get{$name}", "is{$name}", $property] as $method)
    {
      if (method_exists($entity, $method))
      {
        return $method;
      }
    }

    return null;
  }

  /**
   * read
   *
   * @param object $entity
   * @param string $property
   *
   * @return mixed null when the property cannot be read
   */
  private static function read(object $entity, string $property): mixed
  {
    $method = self::getter($entity, $property);

    return null !== $method && \is_callable([$entity, $method]) ? $entity->{$method}() : null;
  }
}
