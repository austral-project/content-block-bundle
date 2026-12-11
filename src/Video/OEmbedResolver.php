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

use Austral\ContentBlockBundle\Value\Video;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Austral OEmbed Resolver.
 *
 * The title and the thumbnail of a video of YouTube or Vimeo, read with oEmbed WHEN THE VALUE IS SAVED (by the
 * admin), stored in its data: never at render.
 *
 * No SSRF: the endpoints are fixed (no endpoint given by the user nor discovered in a page), the URL sent is rebuilt
 * from the id of the video, the client refuses the private and loopback networks, follows no redirection and has
 * short timeouts. The answer is limited in size and only its title and its https thumbnail on the image hosts of the
 * provider are kept.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class OEmbedResolver
{
  /**
   * Endpoints of the providers.
   */
  public const array ENDPOINTS = [
    Video::PROVIDER_YOUTUBE => 'https://www.youtube.com/oembed',
    Video::PROVIDER_VIMEO => 'https://vimeo.com/api/oembed.json',
  ];

  /**
   * Hosts of the thumbnails of the providers.
   */
  public const array THUMBNAIL_HOSTS = [
    Video::PROVIDER_YOUTUBE => ['i.ytimg.com', 'img.youtube.com'],
    Video::PROVIDER_VIMEO => ['i.vimeocdn.com'],
  ];

  /**
   * Maximum size of an answer, in bytes.
   */
  public const int MAX_SIZE = 65536;

  /**
   * @var HttpClientInterface|null
   */
  private readonly ?HttpClientInterface $httpClient;

  /**
   * OEmbedResolver constructor
   *
   * @param HttpClientInterface|null $httpClient null: oEmbed is disabled (no metadata)
   * @param LoggerInterface|null     $logger
   */
  public function __construct(?HttpClientInterface $httpClient = null, private readonly ?LoggerInterface $logger = null)
  {
    $this->httpClient = null !== $httpClient ? new NoPrivateNetworkHttpClient($httpClient) : null;
  }

  /**
   * resolve
   * The metadata of a video of YouTube or Vimeo: title and thumbnail. Empty for another provider, when oEmbed is
   * disabled or when the provider does not answer.
   *
   * @param Video $video
   *
   * @return array{title?: string, thumbnail?: string}
   */
  public function resolve(Video $video): array
  {
    $endpoint = self::ENDPOINTS[$video->provider] ?? null;
    if (null === $this->httpClient || null === $endpoint || null === $video->id)
    {
      return [];
    }
    $url = Video::PROVIDER_YOUTUBE === $video->provider ? "https://www.youtube.com/watch?v={$video->id}" : "https://vimeo.com/{$video->id}";
    try
    {
      $content = $this->fetch($this->httpClient, $endpoint, $url);
      $data = null !== $content ? json_decode($content, true, 4, \JSON_THROW_ON_ERROR) : null;
    }
    catch (\Throwable $exception)
    {
      $this->logger?->warning('Content block: oEmbed of the video {url} failed: {message}', ['url' => $url, 'message' => $exception->getMessage()]);

      return [];
    }

    return \is_array($data) ? $this->metadata($video->provider, $data) : [];
  }

  /**
   * fetch
   * The answer of the endpoint for a video, null when it is not a 200 or larger than MAX_SIZE.
   *
   * @param HttpClientInterface $httpClient
   * @param string              $endpoint
   * @param string              $url        URL of the video, rebuilt from its id
   *
   * @return string|null
   */
  private function fetch(HttpClientInterface $httpClient, string $endpoint, string $url): ?string
  {
    $response = $httpClient->request('GET', $endpoint, [
      'query' => ['url' => $url, 'format' => 'json'],
      'timeout' => 3,
      'max_duration' => 5,
      'max_redirects' => 0,
      'headers' => ['Accept' => 'application/json'],
    ]);
    if (200 !== $response->getStatusCode())
    {
      return null;
    }
    $content = '';
    foreach ($httpClient->stream($response) as $chunk)
    {
      $content .= $chunk->getContent();
      if (\strlen($content) > self::MAX_SIZE)
      {
        $response->cancel();

        return null;
      }
    }

    return $content;
  }

  /**
   * metadata
   *
   * @param string              $provider
   * @param array<mixed, mixed> $data
   *
   * @return array{title?: string, thumbnail?: string}
   */
  private function metadata(string $provider, array $data): array
  {
    $metadata = [];
    if (\is_string($data['title'] ?? null) && '' !== trim($data['title']))
    {
      $metadata['title'] = (string) preg_replace('/^(.{0,255}).*\z/su', '$1', trim($data['title']));
    }
    $thumbnail = $data['thumbnail_url'] ?? null;
    if (\is_string($thumbnail) && false !== filter_var($thumbnail, \FILTER_VALIDATE_URL) && 'https' === parse_url($thumbnail, \PHP_URL_SCHEME)
      && \in_array(strtolower((string) parse_url($thumbnail, \PHP_URL_HOST)), self::THUMBNAIL_HOSTS[$provider] ?? [], true))
    {
      $metadata['thumbnail'] = $thumbnail;
    }

    return $metadata;
  }
}
