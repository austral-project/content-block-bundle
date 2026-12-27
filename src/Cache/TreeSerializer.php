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

namespace Austral\ContentBlockBundle\Cache;

use Austral\ContentBlockBundle\Tree\Block;
use Austral\ContentBlockBundle\Tree\ContentBlockTree;
use Austral\ContentBlockBundle\Value\Address;
use Austral\ContentBlockBundle\Value\Choice;
use Austral\ContentBlockBundle\Value\Code;
use Austral\ContentBlockBundle\Value\Color;
use Austral\ContentBlockBundle\Value\Embed;
use Austral\ContentBlockBundle\Value\File;
use Austral\ContentBlockBundle\Value\Image;
use Austral\ContentBlockBundle\Value\Link;
use Austral\ContentBlockBundle\Value\ObjectRef;
use Austral\ContentBlockBundle\Value\Period;
use Austral\ContentBlockBundle\Value\RichText;
use Austral\ContentBlockBundle\Value\Title;
use Austral\ContentBlockBundle\Value\Video;

/**
 * Austral Tree Serializer.
 *
 * The serialised form of a tree (ContentBlockTree) or of a library or navigation block kept in the cache: PHP
 * serialize() of immutable value objects only, never an entity nor a service. unserialize() is limited to an explicit
 * list of classes (allowed_classes, never true): a cached string can never instantiate another class.
 *
 * The list: ALLOWED_CLASSES of the bundle, and the value classes declared by the bridges and the application (tag
 * austral_content_block.value_class with the attribute "class" on any service, collected by ValueClassesPass into
 * the parameter austral_content_block.cache.value_classes). A value class must be immutable and hold no entity and no
 * service. A tree holding an object of another class is not cached (built at each request, notice in the logs).
 *
 * Format: "<VERSION>[.<fingerprint of kernel.secret>]:<serialize()>". Another version or another secret (rotation:
 * the signed placeholders of the cached trees would not be valid any more) is a cache miss.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class TreeSerializer
{
  /**
   * Version of the format: changed when the value objects change, the entries of another version are rebuilt.
   */
  public const string VERSION = 'austral_content_block.tree.v2';

  /**
   * The classes of the bundle in a cached tree.
   */
  public const array ALLOWED_CLASSES = [
    ContentBlockTree::class, Block::class, Address::class, Choice::class, Code::class, Color::class, Embed::class,
    File::class, Image::class, Link::class, ObjectRef::class, Period::class, RichText::class, Title::class, Video::class,
    \DateTimeImmutable::class,
  ];

  /**
   * @var list<string> classes allowed in a cached tree
   */
  private readonly array $allowedClasses;

  /**
   * @var string prefix of a serialised tree
   */
  private readonly string $prefix;

  /**
   * TreeSerializer constructor
   *
   * @param array<string> $valueClasses value classes of the bridges and the application (austral_content_block.cache.value_classes)
   * @param string        $secret       kernel.secret: its fingerprint is in the prefix (empty: no fingerprint)
   */
  public function __construct(array $valueClasses = [], #[\SensitiveParameter] string $secret = '')
  {
    $this->allowedClasses = array_values(array_unique([...self::ALLOWED_CLASSES, ...array_map('strval', $valueClasses)]));
    $this->prefix = self::VERSION.('' !== $secret ? '.'.ContentBlockCache::fingerprint($secret) : '').':';
  }

  /**
   * serialize
   *
   * @param ContentBlockTree|Block|null $data a tree, a library or navigation block, or null (no library)
   *
   * @return string|null null when the data holds an object of another class (not cached)
   */
  public function serialize(ContentBlockTree|Block|null $data): ?string
  {
    return $this->isAllowed($data) ? $this->prefix.serialize($data) : null;
  }

  /**
   * unserialize
   *
   * @param string $serialized
   *
   * @return array{0: bool, 1: ContentBlockTree|Block|null} whether the string is valid, the data
   */
  public function unserialize(string $serialized): array
  {
    if (!str_starts_with($serialized, $this->prefix))
    {
      return [false, null];
    }
    // A string that cannot be unserialised raises a warning: it is a cache miss
    set_error_handler(static fn (): bool => true);
    try
    {
      $data = unserialize(substr($serialized, \strlen($this->prefix)), ['allowed_classes' => $this->allowedClasses]);
    }
    finally
    {
      restore_error_handler();
    }

    return $data instanceof ContentBlockTree || $data instanceof Block || null === $data ? [true, $data] : [false, null];
  }

  /**
   * isAllowed
   * Whether a value holds only scalars, arrays and objects of the allowed classes (all their properties, private
   * ones included).
   *
   * @param mixed $value
   *
   * @return bool
   */
  private function isAllowed(mixed $value): bool
  {
    if (\is_object($value))
    {
      if (!\in_array($value::class, $this->allowedClasses, true))
      {
        return false;
      }
      $value = $value instanceof \DateTimeImmutable ? [] : (array) $value;
    }
    if (\is_array($value))
    {
      foreach ($value as $item)
      {
        if (!$this->isAllowed($item))
        {
          return false;
        }
      }
    }

    return true;
  }
}
