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

namespace Austral\ContentBlockBundle\Tests\Twig;

use Austral\ContentBlockBundle\Media\ImageUrlGenerator;
use Austral\ContentBlockBundle\Object\ObjectResolver;
use Austral\ContentBlockBundle\Target\Target;
use Austral\ContentBlockBundle\Tests\Fixtures\EngineKit;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeLinkResolver;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeMapping;
use Austral\ContentBlockBundle\Twig\ContentBlockExtension;
use Austral\ContentBlockBundle\Twig\ContentBlockRuntime;
use Austral\ContentBlockBundle\Value\Image;
use Austral\ContentBlockBundle\Value\ObjectRef;
use Austral\ContentBlockBundle\Value\RichText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The Twig functions and filter of the bundle.
 */
#[CoversClass(ContentBlockExtension::class)]
#[CoversClass(ContentBlockRuntime::class)]
#[CoversClass(ImageUrlGenerator::class)]
#[CoversClass(ObjectResolver::class)]
final class TwigTest extends TestCase
{
  /**
   * testTheFunctionsAndTheFilter
   *
   * @return void
   */
  public function testTheFunctionsAndTheFilter(): void
  {
    $extension = new ContentBlockExtension();
    $functions = [];
    foreach ($extension->getFunctions() as $function)
    {
      $functions[$function->getName()] = $function->getSafe(new \Twig\Node\Expression\ConstantExpression(null, 0)) ?? [];
    }

    self::assertSame([
      'austral_content_block' => ['html'],
      'austral_library' => ['html'],
      'austral_navigation' => ['html'],
      'austral_content_block_image_url' => [],
      'austral_content_block_object' => [],
      'austral_content_block_objects' => [],
    ], $functions);
    $filters = $extension->getFilters();
    self::assertCount(1, $filters);
    self::assertSame('austral_content_block_wysiwyg', $filters[0]->getName());
  }

  /**
   * testTheRenderingFunctions
   *
   * @return void
   */
  public function testTheRenderingFunctions(): void
  {
    $engine = new EngineKit();

    self::assertSame('[][][]', $engine->renderSource("[{{ austral_content_block(null) }}][{{ austral_library('unknown') }}][{{ austral_navigation('unknown') }}]"));
    self::assertSame('[]', $engine->renderSource("[{{ austral_content_block(page, 'aside', {channel: 'email'}) }}]", ['page' => new Page()]));
  }

  /**
   * testTheWysiwygFilter
   *
   * @return void
   */
  public function testTheWysiwygFilter(): void
  {
    $engine = new EngineKit(fakeLinkResolver: new FakeLinkResolver(['Page:12' => ['/contact']]));
    $placeholder = (string) $engine->signer->placeholder('Page:12');

    self::assertSame(
      '<p>Hello <a href="/contact">contact</a> <strong>bold</strong></p>',
      $engine->renderSource('{{ text|austral_content_block_wysiwyg }}', ['text' => new RichText('<p onclick="x()">Hello <a href="'.$placeholder.'">contact</a> <strong>bold</strong><script>alert(1)</script><iframe src="https://evil.example"></iframe></p>')])
    );
    self::assertSame(
      '<p><a href="#INTERNAL_LINK_Page:12#">typed</a></p>',
      $engine->renderSource('{{ text|austral_content_block_wysiwyg }}', ['text' => '<p><a href="#INTERNAL_LINK_Page:12#">typed</a></p>']),
      'A placeholder typed by an editor is not signed: a text.'
    );
    self::assertSame('<p>Text</p>', $engine->renderSource('{{ text|austral_content_block_wysiwyg }}', ['text' => '<p>Text</p>']));
    self::assertSame('', $engine->renderSource('{{ text|austral_content_block_wysiwyg }}', ['text' => null]));
    self::assertSame('', $engine->wysiwygSanitizer->sanitize('   '));
  }

  /**
   * testTheUrlOfAnImageInASize
   *
   * @return void
   */
  public function testTheUrlOfAnImageInASize(): void
  {
    $engine = new EngineKit();
    $value = new ComponentValue();
    $value->setImage('photo.jpg')->setImageAlt('A photo');
    $image = $engine->imageUrlGenerator->image($value);
    self::assertInstanceOf(Image::class, $image);
    $id = $value->getId();

    self::assertSame("/thumbnail/desktop/crop-center/800x600/{$id}/photo.jpg", $engine->renderSource("{{ austral_content_block_image_url(image, 'desktop', 'crop-center', 800, 600) }}", ['image' => $image]));
    self::assertSame("/thumbnail/original/resize-ratio/x/{$id}/photo.jpg", $engine->renderSource('{{ austral_content_block_image_url(image) }}', ['image' => $image]));
    self::assertSame("/thumbnail/mobile/resize-ratio/400x/{$id}/photo.jpg", $engine->renderSource("{{ austral_content_block_image_url(image, 'mobile', 'resize', 400) }}", ['image' => $image]));
    self::assertSame($image->url, $engine->renderSource("{{ austral_content_block_image_url(image, '../x') }}", ['image' => $image]), 'An invalid type: the original.');
    self::assertSame($image->url, $engine->renderSource("{{ austral_content_block_image_url(image, 'mobile', 'crop-a/b') }}", ['image' => $image]), 'An invalid mode.');
    self::assertSame($image->url, $engine->renderSource("{{ austral_content_block_image_url(image, 'mobile', 'resize', -1) }}", ['image' => $image]), 'A negative size.');
    self::assertSame('', $engine->renderSource('{{ austral_content_block_image_url(null) }}'));
    self::assertSame('/x.jpg', $engine->imageUrlGenerator->url(new Image('/x.jpg'), 'mobile'), 'Without pattern: the URL.');
  }

  /**
   * testTheUrlsCannotBeGenerated
   * An error of entity-file-bundle gives no image and is logged.
   *
   * @return void
   */
  public function testTheUrlsCannotBeGenerated(): void
  {
    $engine = new EngineKit();
    $engine->generator->exception = new \RuntimeException('No route.');
    $value = new ComponentValue();
    $value->setImage('photo.jpg')->setFile('cv.pdf');

    self::assertNull($engine->imageUrlGenerator->image($value));
    self::assertNull($engine->imageUrlGenerator->file($value));
    self::assertCount(2, $engine->logger->messages('warning'));
  }

  /**
   * testTheObjects
   * Only the entities mapped by entity-bundle are loaded, once by request.
   *
   * @return void
   */
  public function testTheObjects(): void
  {
    $page = new Page('Contact');
    $mapping = new FakeMapping([Page::class.':12' => $page]);
    $engine = new EngineKit(targets: [new Target(Page::class, 'page'), new Target('Broken', 'broken')], mapping: $mapping); // @phpstan-ignore argument.type (a class that is not loaded)
    $references = [new ObjectRef('Page', '12'), new ObjectRef('Page', '99'), new ObjectRef('Broken', '1'), new ObjectRef('Page', '12')];

    self::assertSame('Contact', $engine->renderSource('{{ austral_content_block_object(ref).title }}', ['ref' => new ObjectRef('Page', '12')]));
    self::assertSame('Contact|', $engine->renderSource('{% for object in austral_content_block_objects(refs) %}{{ object.title }}|{% endfor %}', ['refs' => $references]));
    self::assertSame('0', $engine->renderSource('{{ austral_content_block_object(null) }}{{ austral_content_block_objects(null)|length }}'));
    self::assertSame([Page::class.':12', Page::class.':99', 'Broken:1'], $mapping->calls, 'Each object loaded once, by the class of its target.');
    self::assertStringContainsString('the object Broken:1 cannot be loaded: Database error.', implode("\n", $engine->logger->messages('warning')));

    $resolver = new ObjectResolver($mapping, $engine->targets);
    $resolver->resolve(new ObjectRef('Page', '12'));
    $resolver->reset();
    $resolver->resolve(new ObjectRef(Page::class, '12'));
    self::assertSame([Page::class.':12', Page::class.':99', 'Broken:1', Page::class.':12', Page::class.':12'], $mapping->calls, 'Loaded again after a reset.');
  }
}
