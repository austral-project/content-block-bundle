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

namespace Austral\ContentBlockBundle\Video;

use Austral\ContentBlockBundle\Embed\EmbedUrlValidator;
use Austral\ContentBlockBundle\Value\Video;

/**
 * Austral Video Url Parser.
 *
 * The provider and the id of a video from its URL, without any network access:
 * - YouTube: youtube.com/watch?v=<id>, youtu.be/<id>, youtube(-nocookie).com/embed/<id>, youtube.com/shorts/<id>
 *   (played with youtube-nocookie.com), the host in austral_content_block.embed.allowed_hosts;
 * - Vimeo: vimeo.com/<id>, player.vimeo.com/video/<id>, the host in austral_content_block.embed.allowed_hosts;
 * - HLS (.m3u8 playlist) and video file (.mp4, .webm, .ogv, .ogg, .mov): a path of the site ("/media/movie.mp4"), or
 *   an https URL on a host of austral_content_block.embed.allowed_hosts (the same list as the players: a project adds
 *   the host of its media or of its CDN there), without "." or ".." segment in its path (also percent-encoded). The
 *   host of the request is never trusted (Host header of the client).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class VideoUrlParser
{
  /**
   * Extensions of the video files.
   */
  public const array FILE_EXTENSIONS = ['mp4', 'webm', 'ogv', 'ogg', 'mov'];

  /**
   * Hosts of YouTube.
   */
  public const array YOUTUBE_HOSTS = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'];

  /**
   * Pattern of the characters refused in a URL.
   */
  private const string FORBIDDEN_CHARACTERS = '/[\s"\'`<>\\\\\x00-\x1F\x7F]/u';

  /**
   * VideoUrlParser constructor
   *
   * @param EmbedUrlValidator $embedUrlValidator hosts allowed for the players and the video files
   */
  public function __construct(private readonly EmbedUrlValidator $embedUrlValidator)
  {
  }

  /**
   * parse
   * The video of a URL, null when the URL is not a video of a known provider on an allowed host.
   *
   * @param string|null $url
   * @param string|null $title     title saved with the value (oEmbed)
   * @param string|null $thumbnail thumbnail saved with the value (oEmbed), kept when it is an https URL
   * @param string|null $ratio
   *
   * @return Video|null
   */
  public function parse(?string $url, ?string $title = null, ?string $thumbnail = null, ?string $ratio = null): ?Video
  {
    $url = trim((string) $url);
    if (str_starts_with($url, '/') && !str_starts_with($url, '//'))
    {
      return $this->localFile($url, self::httpsUrl($thumbnail), $title, $ratio);
    }
    $parts = self::parts(str_starts_with($url, '//') ? 'https:'.$url : $url);
    if (null === $parts)
    {
      return null;
    }
    $url = $parts['url'];
    $thumbnail = self::httpsUrl($thumbnail);
    $id = self::youtubeId($parts['host'], $parts['path'], $parts['query']);
    if (null !== $id)
    {
      return $this->embedUrlValidator->isAllowedHost($parts['host']) ? new Video(Video::PROVIDER_YOUTUBE, $url, $id, "https://www.youtube-nocookie.com/embed/{$id}", $thumbnail ?? "https://i.ytimg.com/vi/{$id}/hqdefault.jpg", $title, $ratio) : null;
    }
    $id = self::vimeoId($parts['host'], $parts['path']);
    if (null !== $id)
    {
      return $this->embedUrlValidator->isAllowedHost($parts['host']) ? new Video(Video::PROVIDER_VIMEO, $url, $id, "https://player.vimeo.com/video/{$id}", $thumbnail, $title, $ratio) : null;
    }

    return 'https' === $parts['scheme'] && $this->embedUrlValidator->isAllowedHost($parts['host']) && !EmbedUrlValidator::hasDotSegment(rawurldecode($parts['path']))
      ? self::file($url, $parts['path'], $thumbnail, $title, $ratio)
      : null;
  }

  /**
   * localFile
   * A HLS stream or a video file of the site, given by its path.
   *
   * @param string      $path
   * @param string|null $thumbnail
   * @param string|null $title
   * @param string|null $ratio
   *
   * @return Video|null
   */
  private function localFile(string $path, ?string $thumbnail, ?string $title, ?string $ratio): ?Video
  {
    if (1 === preg_match(self::FORBIDDEN_CHARACTERS, $path) || EmbedUrlValidator::hasDotSegment(rawurldecode((string) parse_url($path, \PHP_URL_PATH))))
    {
      return null;
    }

    return self::file($path, (string) parse_url($path, \PHP_URL_PATH), $thumbnail, $title, $ratio);
  }

  /**
   * file
   * A HLS stream or a video file by the extension of its path, null for another extension.
   *
   * @param string      $url
   * @param string      $path
   * @param string|null $thumbnail
   * @param string|null $title
   * @param string|null $ratio
   *
   * @return Video|null
   */
  private static function file(string $url, string $path, ?string $thumbnail, ?string $title, ?string $ratio): ?Video
  {
    $extension = strtolower(pathinfo($path, \PATHINFO_EXTENSION));
    if ('m3u8' === $extension)
    {
      return new Video(provider: Video::PROVIDER_HLS, url: $url, thumbnail: $thumbnail, title: $title, ratio: $ratio);
    }

    return \in_array($extension, self::FILE_EXTENSIONS, true) ? new Video(provider: Video::PROVIDER_FILE, url: $url, thumbnail: $thumbnail, title: $title, ratio: $ratio) : null;
  }

  /**
   * parts
   * The parts of an http(s) URL without user nor password, null when it is not one.
   *
   * @param string $url
   *
   * @return array{url: string, scheme: string, host: string, path: string, query: string}|null
   */
  private static function parts(string $url): ?array
  {
    if ('' === $url || 1 === preg_match(self::FORBIDDEN_CHARACTERS, $url) || false === filter_var($url, \FILTER_VALIDATE_URL))
    {
      return null;
    }
    $parts = parse_url($url);
    $scheme = \is_array($parts) ? strtolower($parts['scheme'] ?? '') : '';
    if (!\is_array($parts) || !\in_array($scheme, ['http', 'https'], true) || !isset($parts['host']) || isset($parts['user']) || isset($parts['pass']))
    {
      return null;
    }

    return ['url' => $url, 'scheme' => $scheme, 'host' => strtolower($parts['host']), 'path' => $parts['path'] ?? '', 'query' => $parts['query'] ?? ''];
  }

  /**
   * youtubeId
   *
   * @param string $host
   * @param string $path
   * @param string $query
   *
   * @return string|null
   */
  private static function youtubeId(string $host, string $path, string $query): ?string
  {
    $id = null;
    if ('youtu.be' === $host)
    {
      $id = explode('/', ltrim($path, '/'))[0];
    }
    elseif (\in_array($host, self::YOUTUBE_HOSTS, true))
    {
      if (1 === preg_match('#^/(?:embed|shorts|live|v)/([^/?]+)#', $path, $match))
      {
        $id = $match[1];
      }
      elseif ('/watch' === rtrim($path, '/'))
      {
        parse_str($query, $parameters);
        $id = \is_string($parameters['v'] ?? null) ? $parameters['v'] : null;
      }
    }

    return null !== $id && 1 === preg_match('/^[A-Za-z0-9_-]{11}\z/', $id) ? $id : null;
  }

  /**
   * vimeoId
   *
   * @param string $host
   * @param string $path
   *
   * @return string|null
   */
  private static function vimeoId(string $host, string $path): ?string
  {
    if ('player.vimeo.com' === $host && 1 === preg_match('#^/video/(\d{1,20})(?:/|\z)#', $path, $match))
    {
      return $match[1];
    }
    if (\in_array($host, ['vimeo.com', 'www.vimeo.com'], true) && 1 === preg_match('#^/(?:channels/[^/]+/)?(\d{1,20})(?:/|\z)#', $path, $match))
    {
      return $match[1];
    }

    return null;
  }

  /**
   * httpsUrl
   *
   * @param string|null $url
   *
   * @return string|null
   */
  private static function httpsUrl(?string $url): ?string
  {
    $url = trim((string) $url);
    if ('' === $url || 1 === preg_match(self::FORBIDDEN_CHARACTERS, $url) || false === filter_var($url, \FILTER_VALIDATE_URL))
    {
      return null;
    }

    return 'https' === strtolower((string) parse_url($url, \PHP_URL_SCHEME)) && null === parse_url($url, \PHP_URL_USER) ? $url : null;
  }
}
