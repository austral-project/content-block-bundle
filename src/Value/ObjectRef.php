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

namespace Austral\ContentBlockBundle\Value;

/**
 * Austral ObjectRef Value.
 *
 * Reference to an entity chosen in a field "object" or "objects": its class (class, short name or slugger of a target
 * with object: true, attribute ContentBlockTarget) and its id. The entity is loaded on demand by the template (Twig function
 * austral_content_block_object) or by a data provider, never when the tree is built.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ObjectRef implements \JsonSerializable, \Stringable
{
  /**
   * Pattern of a class: a class name, its namespace allowed, or a slugger.
   */
  public const string CLASS_PATTERN = '/^[A-Za-z][A-Za-z0-9_]*(?:\\\\[A-Za-z][A-Za-z0-9_]*)*\z/';

  /**
   * Pattern of an id: 1 to 64 letters, digits, "_" or "-" (UUID, integer).
   */
  public const string ID_PATTERN = '/^[A-Za-z0-9_-]{1,64}\z/';

  /**
   * ObjectRef constructor
   *
   * @param string $class
   * @param string $id
   */
  public function __construct(
    public string $class,
    public string $id,
  ) {
  }

  /**
   * fromKey
   * A reference from the key stored in a value, as the admin writes it: the id alone when the field has a class (option
   * entityClass), "<class>:<id>" otherwise. Null for any other key.
   *
   * @param string      $key
   * @param string|null $class class of the field (option entityClass), null for a field of every target
   *
   * @return self|null
   */
  public static function fromKey(string $key, ?string $class = null): ?self
  {
    if (null === $class)
    {
      [$class, $key] = explode(':', $key, 2) + ['', ''];
    }
    if (1 !== preg_match(self::CLASS_PATTERN, $class) || 1 !== preg_match(self::ID_PATTERN, $key))
    {
      return null;
    }

    return new self($class, $key);
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return "{$this->class}:{$this->id}";
  }

  /**
   * {@inheritDoc}
   *
   * @return array{class: string, id: string}
   */
  public function jsonSerialize(): array
  {
    return ['class' => $this->class, 'id' => $this->id];
  }
}
