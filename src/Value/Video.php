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
 * Austral Video Value.
 *
 * A video given by its URL: YouTube and Vimeo (played in their player, embedUrl), HLS stream (.m3u8) or video file.
 * The title and the thumbnail of YouTube and Vimeo come from oEmbed, read when the value is saved (OEmbedResolver):
 * no HTTP call is made at render.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class Video implements \JsonSerializable
{
  /**
   * A video of YouTube, played with youtube-nocookie.com.
   */
  public const string PROVIDER_YOUTUBE = 'youtube';

  /**
   * A video of Vimeo, played with player.vimeo.com.
   */
  public const string PROVIDER_VIMEO = 'vimeo';

  /**
   * A HLS stream (.m3u8).
   */
  public const string PROVIDER_HLS = 'hls';

  /**
   * A video file (.mp4, .webm…).
   */
  public const string PROVIDER_FILE = 'file';

  /**
   * Video constructor
   *
   * @param string      $provider  one of the PROVIDER_* constants
   * @param string      $url       URL of the video as given
   * @param string|null $id        id of the video of YouTube or Vimeo
   * @param string|null $embedUrl  URL of the player of YouTube (youtube-nocookie.com) or Vimeo
   * @param string|null $thumbnail URL of the thumbnail
   * @param string|null $title
   * @param string|null $ratio     value of the style axis "ratio" given by the field
   */
  public function __construct(
    public string $provider,
    public string $url,
    public ?string $id = null,
    public ?string $embedUrl = null,
    public ?string $thumbnail = null,
    public ?string $title = null,
    public ?string $ratio = null,
  ) {
  }

  /**
   * isEmbedded
   * Whether the video is played in the iframe of its provider (YouTube, Vimeo).
   *
   * @return bool
   */
  public function isEmbedded(): bool
  {
    return null !== $this->embedUrl;
  }

  /**
   * {@inheritDoc}
   *
   * @return array<string, string|null>
   */
  public function jsonSerialize(): array
  {
    return [
      'provider' => $this->provider,
      'url' => $this->url,
      'id' => $this->id,
      'embedUrl' => $this->embedUrl,
      'thumbnail' => $this->thumbnail,
      'title' => $this->title,
      'ratio' => $this->ratio,
    ];
  }
}
