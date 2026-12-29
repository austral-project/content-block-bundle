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

namespace Austral\ContentBlockBundle\Tests\Media;

use Austral\ContentBlockBundle\Media\ImageUrlGenerator;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeGenerator;
use Austral\ContentBlockBundle\Value\Image;
use Austral\EntityFileBundle\File\Link\ThumbnailSigner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The URL of a size of an image is signed after the placeholders of its pattern are replaced: entity-file-bundle
 * renders the thumbnail.
 */
#[CoversClass(ImageUrlGenerator::class)]
final class ImageUrlGeneratorTest extends TestCase
{
  /**
   * Path of the pattern of the URLs, as entity-file-bundle generates it.
   */
  private const string PATTERN = '/thumbnail/value/42/image/__AUSTRAL_TYPE__/__AUSTRAL_MODE__-__AUSTRAL_MODE__/__AUSTRAL_WIDTH__x__AUSTRAL_HEIGHT__/photo.jpg';

  /**
   * patterns
   * Pattern, then the URL expected without its signature.
   *
   * @return iterable<string, array{string, string}>
   */
  public static function patterns(): iterable
  {
    $path = '/thumbnail/value/42/image/desktop/crop-center/800x600/photo.jpg';

    yield 'tree cached before the signature' => [self::PATTERN.'?v=2f15a9ba', "{$path}?v=2f15a9ba"];
    yield 'signature of the placeholders' => [new ThumbnailSigner('test-secret')->sign(self::PATTERN.'?v=2f15a9ba'), "{$path}?v=2f15a9ba"];
    yield 'signature of a former secret' => [new ThumbnailSigner('former-secret')->sign(self::PATTERN.'?v=2f15a9ba'), "{$path}?v=2f15a9ba"];
    yield 'without parameter' => [self::PATTERN, $path];
    yield 'absolute URL' => ['https://www.austral.test'.self::PATTERN.'?v=1', "https://www.austral.test{$path}?v=1"];
  }

  /**
   * testTheUrlOfASizeIsSigned
   *
   * @param string $pattern
   * @param string $expected
   *
   * @return void
   */
  #[DataProvider('patterns')]
  public function testTheUrlOfASizeIsSigned(string $pattern, string $expected): void
  {
    $signer = new ThumbnailSigner('test-secret');
    $generator = new ImageUrlGenerator(new FakeGenerator(), thumbnailSigner: $signer);
    $image = new Image('/original.jpg', $pattern);

    $url = $generator->url($image, 'desktop', 'crop-center', 800, 600);

    self::assertSame($signer->sign($expected), $url);
    self::assertSame(1, substr_count($url, 'sig='), 'One signature.');
    $signature = substr($url, -ThumbnailSigner::SIGNATURE_LENGTH);
    self::assertTrue($signer->verify((string) parse_url($url, \PHP_URL_PATH), $signature));
    self::assertStringEndsNotWith($signature, $generator->url($image, 'desktop', 'crop-center', 801, 600), 'Each size has its own signature.');
  }

  /**
   * testTheImageOfAValueGivesSignedUrls
   * From the value to the URL of a size, with the pattern made by image().
   *
   * @return void
   */
  public function testTheImageOfAValueGivesSignedUrls(): void
  {
    $signer = new ThumbnailSigner('test-secret');
    $generator = new ImageUrlGenerator(new FakeGenerator(), thumbnailSigner: $signer);
    $value = new ComponentValue();
    $value->setImage('photo.jpg');
    $image = $generator->image($value);
    self::assertInstanceOf(Image::class, $image);

    self::assertSame($signer->sign("/thumbnail/mobile/resize-ratio/400x/{$value->getId()}/photo.jpg"), $generator->url($image, 'mobile', 'resize', 400));
  }

  /**
   * testTheUrlOfTheOriginalIsNotChanged
   * The URL of the image, already signed by entity-file-bundle, when the size asked is not valid.
   *
   * @return void
   */
  public function testTheUrlOfTheOriginalIsNotChanged(): void
  {
    $generator = new ImageUrlGenerator(new FakeGenerator(), thumbnailSigner: new ThumbnailSigner('test-secret'));

    self::assertSame('/original.jpg?sig=abc', $generator->url(new Image('/original.jpg?sig=abc', self::PATTERN), '../x'));
    self::assertSame('/original.jpg?sig=abc', $generator->url(new Image('/original.jpg?sig=abc'), 'desktop'));
  }

  /**
   * testWithoutSignerTheUrlIsNotSigned
   *
   * @return void
   */
  public function testWithoutSignerTheUrlIsNotSigned(): void
  {
    self::assertSame('/thumbnail/value/42/image/original/resize-ratio/80x/photo.jpg', new ImageUrlGenerator(new FakeGenerator())->url(new Image('/original.jpg', self::PATTERN), width: 80));
  }
}
