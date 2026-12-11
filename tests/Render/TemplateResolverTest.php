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

namespace Austral\ContentBlockBundle\Tests\Render;

use Austral\ContentBlockBundle\Exception\InvalidTemplateException;
use Austral\ContentBlockBundle\Render\TemplateResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * The templates of the EditorComponents come from the database: only a Twig namespace or a path under
 * template_root, never a way out of it.
 */
#[CoversClass(TemplateResolver::class)]
#[CoversClass(InvalidTemplateException::class)]
final class TemplateResolverTest extends TestCase
{
  /**
   * @return iterable<string, array{string, string|null}>
   */
  public static function templates(): iterable
  {
    yield 'relative' => ['blocks/text.html.twig', 'content-block/blocks/text.html.twig'];
    yield 'trimmed' => ['  text.html.twig ', 'content-block/text.html.twig'];
    yield 'namespace' => ['@App/blocks/text.html.twig', '@App/blocks/text.html.twig'];
    yield 'namespace of the bundle' => ['@AustralContentBlock/area/area.html.twig', '@AustralContentBlock/area/area.html.twig'];
    yield 'namespace not allowed' => ['@Security/text.html.twig', null];
    yield 'namespace in another case' => ['@app/text.html.twig', null];
    yield 'parent folder' => ['../text.html.twig', null];
    yield 'parent folder in the middle' => ['blocks/../../text.html.twig', null];
    yield 'parent folder in a namespace' => ['@App/../text.html.twig', null];
    yield 'absolute' => ['/etc/text.html.twig', null];
    yield 'backslash' => ['blocks\\text.html.twig', null];
    yield 'stream' => ['phar://text.html.twig', null];
    yield 'null byte' => ["text\0.html.twig", null];
    yield 'new line' => ["text\n.html.twig", null];
    yield 'not twig' => ['text.php', null];
    yield 'space' => ['my text.html.twig', null];
    yield 'invalid namespace' => ['@1App/text.html.twig', null];
    yield 'namespace without template' => ['@App.html.twig', null];
    yield 'empty' => ['  ', null];
  }

  /**
   * testTheTemplatesOfTheDatabase
   *
   * @param string      $template
   * @param string|null $expected
   *
   * @return void
   */
  #[DataProvider('templates')]
  public function testTheTemplatesOfTheDatabase(string $template, ?string $expected): void
  {
    $resolver = new TemplateResolver(new Environment(new ArrayLoader()), namespaces: [TemplateResolver::BUNDLE_NAMESPACE, 'App']);

    if (null === $expected)
    {
      $this->expectException(InvalidTemplateException::class);
    }
    self::assertSame($expected, $resolver->resolve($template));
  }

  /**
   * testTheNamespacesAreAllowedByTheConfiguration
   * A template of the database is in a namespace of template_namespaces only (the bundle one by default).
   *
   * @return void
   */
  public function testTheNamespacesAreAllowedByTheConfiguration(): void
  {
    $resolver = new TemplateResolver(new Environment(new ArrayLoader()));

    self::assertSame('@AustralContentBlock/text.html.twig', $resolver->resolve('@AustralContentBlock/text.html.twig'));
    $this->expectException(InvalidTemplateException::class);
    $resolver->resolve('@App/blocks/text.html.twig');
  }

  /**
   * testTheWrappersByChannel
   *
   * @return void
   */
  public function testTheWrappersByChannel(): void
  {
    $resolver = new TemplateResolver(new Environment(new ArrayLoader(['@AustralContentBlock/area/area.email.html.twig' => '', 'front/text.html.twig' => ''])), 'front/');

    self::assertSame('@AustralContentBlock/area/area.email.html.twig', $resolver->wrapper(TemplateResolver::AREA, 'email'));
    self::assertSame('@AustralContentBlock/area/area.html.twig', $resolver->wrapper(TemplateResolver::AREA, 'web'));
    self::assertSame('@AustralContentBlock/fallback/fallback.html.twig', $resolver->wrapper(TemplateResolver::FALLBACK, 'email'));
    self::assertSame('front/text.html.twig', $resolver->resolve('text.html.twig'));
    self::assertTrue($resolver->exists('front/text.html.twig'));
    self::assertFalse($resolver->exists('front/other.html.twig'));
    foreach (['area', 'container/default', 'fallback', 'library', 'navigation', 'slot'] as $template)
    {
      $path = str_contains($template, '/') ? $template : "{$template}/{$template}";
      self::assertFileExists(\dirname(__DIR__, 2)."/templates/{$path}.html.twig");
    }
  }
}
