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

namespace Austral\ContentBlockBundle\Tests\Bridge\Admin\Model;

use Austral\ContentBlockBundle\Bridge\Admin\Model\Keyname;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The keynames of the admin: the keyname of an EditorComponent made from its name, unique.
 */
#[CoversClass(Keyname::class)]
final class KeynameTest extends TestCase
{
  /**
   * @return iterable<string, array{string, string}>
   */
  public static function names(): iterable
  {
    yield 'lowercase' => ['Text', 'text'];
    yield 'spaces' => ['Text and image', 'text-and-image'];
    yield 'accents' => ['Élément à la Une', 'element-a-la-une'];
    yield 'ligatures' => ['Œuvre ß', 'oeuvre-ss'];
    yield 'punctuation' => ['Hero: "big" & <bold>!', 'hero-big-bold'];
    yield 'underscore and digits kept' => ['hero_banner 2', 'hero_banner-2'];
    yield 'dashes trimmed' => ['--Slider--', 'slider'];
    yield 'nothing left' => ['***', Keyname::COMPONENT_FALLBACK];
    yield 'empty' => ['', Keyname::COMPONENT_FALLBACK];
  }

  /**
   * testTheSlugOfAName
   *
   * @param string $name
   * @param string $expected
   *
   * @return void
   */
  #[DataProvider('names')]
  public function testTheSlugOfAName(string $name, string $expected): void
  {
    $slug = Keyname::slug($name);

    self::assertSame($expected, $slug);
    self::assertMatchesRegularExpression('/^[a-z0-9_-]+\z/', $slug);
  }

  /**
   * testALongNameLeavesRoomForASuffix
   *
   * @return void
   */
  public function testALongNameLeavesRoomForASuffix(): void
  {
    $slug = Keyname::slug(str_repeat('a', 400));

    self::assertLessThanOrEqual(Keyname::COMPONENT_MAX_LENGTH - 10, \strlen($slug));
    self::assertLessThanOrEqual(Keyname::COMPONENT_MAX_LENGTH, \strlen(Keyname::unique($slug, [$slug])));
  }

  /**
   * testAUniqueKeyname
   * The keyname itself when it is free, else the first free suffix -2, -3…
   *
   * @return void
   */
  public function testAUniqueKeyname(): void
  {
    self::assertSame('text', Keyname::unique('text', []));
    self::assertSame('text', Keyname::unique('text', ['text-2', 'texts']));
    self::assertSame('text-2', Keyname::unique('text', ['text']));
    self::assertSame('text-4', Keyname::unique('text', ['text', 'text-2', 'text-3', 'text-5']));
  }
}
