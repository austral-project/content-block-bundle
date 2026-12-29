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

namespace Austral\ContentBlockBundle\Media;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Value\File;
use Austral\ContentBlockBundle\Value\Image;
use Austral\Contracts\File\FileInterface;
use Austral\EntityFileBundle\File\Link\Generator;
use Austral\EntityFileBundle\File\Link\ThumbnailSigner;
use Psr\Log\LoggerInterface;

/**
 * Austral Image Url Generator.
 *
 * The Image and the File of a value, their URLs given by the generator of entity-file-bundle when the tree is built.
 * The pattern of the URLs of the thumbnails is generated once with placeholders: the URL of a size is given to the
 * templates (austral_content_block_image_url) without the entity nor the router. Each URL is signed when it is given:
 * the signature of the pattern, the one of the placeholders, is replaced.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ImageUrlGenerator
{
  /**
   * Pattern of a type (cropper, original) and of a mode (resize, crop…).
   */
  private const string NAME_PATTERN = '/^[a-z0-9_]+\z/i';

  /**
   * ImageUrlGenerator constructor
   *
   * @param Generator<object>    $generator
   * @param LoggerInterface|null $logger
   * @param ThumbnailSigner|null $thumbnailSigner null: the URLs of the sizes are not signed, no new thumbnail is rendered
   */
  public function __construct(
    private readonly Generator $generator,
    private readonly ?LoggerInterface $logger = null,
    private readonly ?ThumbnailSigner $thumbnailSigner = null,
  ) {
  }

  /**
   * image
   * The image of a value, null without image or when its file does not exist.
   *
   * @param ComponentValueInterface $value
   *
   * @return Image|null
   */
  public function image(ComponentValueInterface $value): ?Image
  {
    if (null === $value->getImage() || !$value instanceof FileInterface)
    {
      return null;
    }
    try
    {
      $url = $this->generator->image($value, 'image');
      if (null === $url)
      {
        return null;
      }
      $pattern = $this->generator->image($value, 'image', Image::PLACEHOLDER_TYPE, Image::PLACEHOLDER_MODE.'-'.Image::PLACEHOLDER_MODE, null, null);
      $pattern = null !== $pattern ? $this->withSizePlaceholders($pattern) : null;
    }
    catch (\Throwable $exception)
    {
      $this->logger?->warning('Content block: the URL of the image of the value {id} cannot be generated: {message}', ['id' => $value->getId(), 'message' => $exception->getMessage()]);

      return null;
    }

    return new Image(
      url: $url,
      urlPattern: $pattern,
      alt: $value->getImageAlt(),
      name: $value->getImageReelname(),
      extension: strtolower(pathinfo((string) $value->getImage(), \PATHINFO_EXTENSION)) ?: null,
    );
  }

  /**
   * file
   * The file of a value, null without file or when it does not exist.
   *
   * @param ComponentValueInterface $value
   *
   * @return File|null
   */
  public function file(ComponentValueInterface $value): ?File
  {
    if (null === $value->getFile() || !$value instanceof FileInterface)
    {
      return null;
    }
    try
    {
      $url = $this->generator->download($value, 'file');
    }
    catch (\Throwable $exception)
    {
      $this->logger?->warning('Content block: the URL of the file of the value {id} cannot be generated: {message}', ['id' => $value->getId(), 'message' => $exception->getMessage()]);

      return null;
    }

    return null !== $url ? new File($url, $value->getFileReelname(), strtolower(pathinfo((string) $value->getFile(), \PATHINFO_EXTENSION)) ?: null) : null;
  }

  /**
   * url
   * URL of a size of an image: the type is "original" or the name of a cropper, the mode "resize" or "crop" (with
   * "-ratio" or "-exact"…), the width and the height in pixels. The URL of the original image when the type or the
   * mode is not valid, or when the pattern is not known.
   *
   * @param Image    $image
   * @param string   $type
   * @param string   $mode
   * @param int|null $width
   * @param int|null $height
   *
   * @return string
   */
  public function url(Image $image, string $type = 'original', string $mode = 'resize', ?int $width = null, ?int $height = null): string
  {
    $mode = str_contains($mode, '-') ? $mode : "{$mode}-ratio";
    [$modeName, $modeOption] = explode('-', $mode, 2);
    if (null === $image->urlPattern || 1 !== preg_match(self::NAME_PATTERN, $type) || 1 !== preg_match(self::NAME_PATTERN, $modeName)
      || 1 !== preg_match(self::NAME_PATTERN, $modeOption) || ($width ?? 0) < 0 || ($height ?? 0) < 0)
    {
      return $image->url;
    }

    $url = strtr($image->urlPattern, [
      Image::PLACEHOLDER_TYPE => $type,
      Image::PLACEHOLDER_MODE.'-'.Image::PLACEHOLDER_MODE => "{$modeName}-{$modeOption}",
      Image::PLACEHOLDER_WIDTH => null !== $width ? (string) $width : '',
      Image::PLACEHOLDER_HEIGHT => null !== $height ? (string) $height : '',
    ]);

    return $this->thumbnailSigner?->sign($url) ?? $url;
  }

  /**
   * withSizePlaceholders
   * The width and the height of the route of the thumbnails ("/<width>x<height>/") replaced by placeholders.
   *
   * @param string $url
   *
   * @return string|null null when the URL has not the expected form
   */
  private function withSizePlaceholders(string $url): ?string
  {
    $marker = '/'.Image::PLACEHOLDER_MODE.'-'.Image::PLACEHOLDER_MODE.'/';
    $position = strpos($url, $marker);
    if (false === $position)
    {
      return null;
    }
    $start = $position + \strlen($marker);
    $end = strpos($url, '/', $start);
    if (false === $end || 'x' !== substr($url, $start, $end - $start))
    {
      return null;
    }

    return substr($url, 0, $start).Image::PLACEHOLDER_WIDTH.'x'.Image::PLACEHOLDER_HEIGHT.substr($url, $end);
  }
}
