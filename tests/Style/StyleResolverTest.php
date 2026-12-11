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

namespace Austral\ContentBlockBundle\Tests\Style;

use Austral\ContentBlockBundle\DependencyInjection\Configuration;
use Austral\ContentBlockBundle\Style\StyleResolver;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tree\Block;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The styles of a block: values by breakpoint (mobile first), CSS classes, values allowed by the EditorComponent.
 */
#[CoversClass(StyleResolver::class)]
#[CoversClass(Block::class)]
final class StyleResolverTest extends TestCase
{
  /**
   * @var StyleResolver
   */
  private StyleResolver $resolver;

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    // Breakpoints in the order of the configuration: md then lg
    $this->resolver = new StyleResolver(['md' => ['label' => null], 'lg' => ['label' => null]], Configuration::DEFAULT_STYLE_AXES);
  }

  /**
   * @return iterable<string, array{array<string, string|array<string, string>>, array<string, array{values: array<string, string>, default: string|null}>, array<string, array<string, string>>, array<int, string>}>
   */
  public static function styles(): iterable
  {
    yield 'single value of a responsive axis' => [['align' => 'center'], [], ['align' => ['base' => 'center', 'md' => 'center', 'lg' => 'center']], ['align-center']];
    yield 'cascade mobile first' => [['align' => ['base' => 'center', 'lg' => 'left']], [], ['align' => ['base' => 'center', 'md' => 'center', 'lg' => 'left']], ['align-center', 'align-lg-left']];
    yield 'only a breakpoint' => [['size' => ['md' => 'xl']], [], ['size' => ['md' => 'xl', 'lg' => 'xl']], ['size-md-xl']];
    yield 'same value again: no class' => [['size' => ['base' => 'sm', 'md' => 'lg', 'lg' => 'lg']], [], ['size' => ['base' => 'sm', 'md' => 'lg', 'lg' => 'lg']], ['size-sm', 'size-md-lg']];
    yield 'not responsive: base only' => [['color' => ['base' => 'primary', 'lg' => 'secondary']], [], ['color' => ['base' => 'primary']], ['color-primary']];
    yield 'unknown axis of 3.x (theme)' => [['theme' => 'dark'], [], ['theme' => ['base' => 'dark']], ['theme-dark']];
    yield 'unknown responsive axis' => [['theme' => ['base' => 'dark', 'lg' => 'light']], [], ['theme' => ['base' => 'dark', 'md' => 'dark', 'lg' => 'light']], ['theme-dark', 'theme-lg-light']];
    yield 'invalid value' => [['align' => 'center" onclick="x'], [], [], []];
    yield 'invalid axis' => [['Align Me' => 'center'], [], [], []];
    yield 'uppercase value' => [['align' => 'Center'], [], [], []];
    yield 'value not allowed by the component: default' => [['align' => 'right'], ['align' => ['values' => ['left' => 'Left', 'center' => 'Center'], 'default' => 'center']], ['align' => ['base' => 'center', 'md' => 'center', 'lg' => 'center']], ['align-center']];
    yield 'value not allowed, no default' => [['align' => 'right'], ['align' => ['values' => ['left' => 'Left'], 'default' => null]], [], []];
    yield 'default of the component without value' => [[], ['spacing' => ['values' => ['md' => 'Medium'], 'default' => 'md']], ['spacing' => ['base' => 'md', 'md' => 'md', 'lg' => 'md']], ['spacing-md']];
    yield 'invalid default' => [[], ['spacing' => ['values' => [], 'default' => 'x y']], [], []];
    yield 'breakpoint value not allowed: lower value' => [['align' => ['base' => 'left', 'lg' => 'right']], ['align' => ['values' => ['left' => 'Left', 'center' => 'Center'], 'default' => null]], ['align' => ['base' => 'left', 'md' => 'left', 'lg' => 'left']], ['align-left']];
    yield 'unknown breakpoint ignored' => [['align' => ['base' => 'left', 'xl' => 'right']], [], ['align' => ['base' => 'left', 'md' => 'left', 'lg' => 'left']], ['align-left']];
  }

  /**
   * testTheStylesAndTheClasses
   *
   * @param array<string, string|array<string, string>>                               $stored
   * @param array<string, array{values: array<string, string>, default: string|null}> $axes
   * @param array<string, array<string, string>>                                      $styles
   * @param array<int, string>                                                        $classes
   *
   * @return void
   */
  #[DataProvider('styles')]
  public function testTheStylesAndTheClasses(array $stored, array $axes, array $styles, array $classes): void
  {
    $component = new Component();
    $component->setStyles($stored);
    $editorComponent = new EditorComponent();
    $editorComponent->setStyleAxes($axes);

    self::assertSame(['styles' => $styles, 'classes' => $classes], $this->resolver->resolve($component, $editorComponent));
  }

  /**
   * testTheStyleOfABlock
   *
   * @return void
   */
  public function testTheStyleOfABlock(): void
  {
    $component = new Component();
    $component->setStyles(['align' => ['base' => 'center', 'lg' => 'left'], 'color' => 'primary']);
    $resolved = $this->resolver->resolve($component, null);
    $block = new Block(id: 'b', type: Block::TYPE_BLOCK, styles: $resolved['styles'], classes: $resolved['classes'], cssClass: 'my-class');

    self::assertSame(['md', 'lg'], $this->resolver->getBreakpoints());
    self::assertSame('center', $block->style('align'));
    self::assertSame('center', $block->style('align', 'md'));
    self::assertSame('left', $block->style('align', 'lg'));
    self::assertSame('center', $block->style('align', 'xl'), 'Unknown breakpoint: the base value.');
    self::assertSame('primary', $block->style('color', 'lg'));
    self::assertNull($block->style('size'));
    self::assertSame('align-center align-lg-left color-primary my-class', $block->getClass());
  }
}
