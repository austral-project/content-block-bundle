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
 * Austral Image Value.
 *
 * An image uploaded by entity-file-bundle on a value of a block: the URL of the original image and the pattern of the
 * URLs of its thumbnails, so that the template gets the URL of a size without the entity.
 *
 *   <img src="{{ austral_content_block_image_url(values.image, 'original', 'resize', 800) }}" alt="{{ values.image.alt }}">
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Image implements \JsonSerializable
{
  /**
   * Placeholder of the type (original, cropper) in the pattern of the URLs of the thumbnails (ImageUrlGenerator).
   */
  public const string PLACEHOLDER_TYPE = '__AUSTRAL_TYPE__';

  /**
   * Placeholder of the mode (resize, crop) in the pattern of the URLs of the thumbnails.
   */
  public const string PLACEHOLDER_MODE = '__AUSTRAL_MODE__';

  /**
   * Placeholder of the width in the pattern of the URLs of the thumbnails.
   */
  public const string PLACEHOLDER_WIDTH = '__AUSTRAL_WIDTH__';

  /**
   * Placeholder of the height in the pattern of the URLs of the thumbnails.
   */
  public const string PLACEHOLDER_HEIGHT = '__AUSTRAL_HEIGHT__';

  /**
   * Image constructor
   *
   * @param string      $url        URL of the original image
   * @param string|null $urlPattern URL of a thumbnail with the PLACEHOLDER_* parts, null when it is not known
   * @param string|null $alt        alternative text
   * @param string|null $name       name of the image shown to the visitor (reelname)
   * @param string|null $extension
   */
  public function __construct(
    public string $url,
    public ?string $urlPattern = null,
    public ?string $alt = null,
    public ?string $name = null,
    public ?string $extension = null,
  ) {
  }

  /**
   * isSvg
   *
   * @return bool
   */
  public function isSvg(): bool
  {
    return 'svg' === strtolower((string) $this->extension);
  }

  /**
   * {@inheritDoc}
   *
   * @return array<string, string|null>
   */
  public function jsonSerialize(): array
  {
    return ['url' => $this->url, 'alt' => $this->alt, 'name' => $this->name, 'extension' => $this->extension];
  }
}
