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

namespace Austral\ContentBlockBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

/**
 * Austral Value Classes Pass.
 *
 * The value classes allowed in a cached tree (TreeSerializer), declared by the application on any service (its field
 * type, usually) with the tag austral_content_block.value_class and the attribute "class":
 *
 *   App\Field\RatingType:
 *     tags:
 *       - { name: austral_content_block.field_type }
 *       - { name: austral_content_block.value_class, class: App\Value\Rating }
 *
 * They are added to the parameter austral_content_block.cache.value_classes (the classes of the bridges, set by
 * AustralContentBlockExtension). A value class is immutable (readonly recommended) and holds no entity and no
 * service; it must be final, and must not define __wakeup(), __unserialize() nor __destruct() nor implement
 * Serializable (no code runs when a cached tree is unserialised): otherwise the container is not built.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ValueClassesPass implements CompilerPassInterface
{
  /**
   * Tag of the value classes.
   */
  public const string TAG = 'austral_content_block.value_class';

  /**
   * Parameter of the value classes.
   */
  public const string PARAMETER = 'austral_content_block.cache.value_classes';

  /**
   * {@inheritDoc}
   *
   * @throws InvalidArgumentException when a tag has no existing class
   */
  public function process(ContainerBuilder $container): void
  {
    $classes = $container->hasParameter(self::PARAMETER) ? (array) $container->getParameter(self::PARAMETER) : [];
    foreach ($container->findTaggedServiceIds(self::TAG) as $id => $tags)
    {
      foreach ($tags as $tag)
      {
        $class = $tag['class'] ?? null;
        if (!\is_string($class) || !class_exists($class))
        {
          throw new InvalidArgumentException(\sprintf('The tag "%s" of the service "%s" needs the attribute "class", an existing class.', self::TAG, $id));
        }
        self::check($class, $id);
        $classes[] = ltrim($class, '\\');
      }
    }
    $container->setParameter(self::PARAMETER, array_values(array_unique(array_map('strval', $classes))));
  }

  /**
   * check
   * A value class is final, without __wakeup(), __unserialize(), __destruct() and does not implement Serializable.
   *
   * @param class-string $class
   * @param string       $id    service with the tag
   *
   * @return void
   *
   * @throws InvalidArgumentException when the class cannot be a value class of the cache
   */
  private static function check(string $class, string $id): void
  {
    $reflection = new \ReflectionClass($class);
    $methods = array_values(array_filter(['__wakeup', '__unserialize', '__destruct'], $reflection->hasMethod(...)));
    if (!$reflection->isFinal() || [] !== $methods || $reflection->implementsInterface(\Serializable::class))
    {
      throw new InvalidArgumentException(\sprintf('The value class "%s" (tag "%s" of the service "%s") must be final, without __wakeup(), __unserialize() nor __destruct(), and must not implement Serializable.', $class, self::TAG, $id));
    }
  }
}
