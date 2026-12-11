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

namespace Austral\ContentBlockBundle\Tests\Video;

use Austral\ContentBlockBundle\Tests\Fixtures\ArrayLogger;
use Austral\ContentBlockBundle\Value\Video;
use Austral\ContentBlockBundle\Video\OEmbedResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The metadata of a video (title, thumbnail) asked to YouTube or Vimeo when the value is saved: fixed endpoints, the
 * URL of the video rebuilt from its id, limits of time and size, thumbnail hosts. Never at render.
 */
#[CoversClass(OEmbedResolver::class)]
final class OEmbedResolverTest extends TestCase
{
  /**
   * testTheMetadataOfAYoutubeVideo
   *
   * @return void
   */
  public function testTheMetadataOfAYoutubeVideo(): void
  {
    $requests = [];
    $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
      $requests[] = [$method, $url, $options];

      return new MockResponse((string) json_encode(['title' => '  My video  ', 'thumbnail_url' => 'https://i.ytimg.com/vi/abcdefghijk/hqdefault.jpg', 'html' => '<iframe>']), ['response_headers' => ['content-type' => 'application/json']]);
    });

    $metadata = new OEmbedResolver($client)->resolve(new Video(Video::PROVIDER_YOUTUBE, 'https://youtu.be/abcdefghijk?evil=1', 'abcdefghijk'));

    self::assertSame(['title' => 'My video', 'thumbnail' => 'https://i.ytimg.com/vi/abcdefghijk/hqdefault.jpg'], $metadata, 'Only the title and the thumbnail.');
    self::assertCount(1, $requests);
    [$method, $url, $options] = $requests[0];
    self::assertSame('GET', $method);
    self::assertStringStartsWith('https://www.youtube.com/oembed?', $url, 'The fixed endpoint.');
    parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
    self::assertSame(['url' => 'https://www.youtube.com/watch?v=abcdefghijk', 'format' => 'json'], $query, 'The URL of the video rebuilt from its id.');
    self::assertSame(0, $options['max_redirects']);
    self::assertEquals(3, $options['timeout']);
  }

  /**
   * testTheMetadataOfAVimeoVideo
   *
   * @return void
   */
  public function testTheMetadataOfAVimeoVideo(): void
  {
    $urls = [];
    $client = new MockHttpClient(static function (string $method, string $url) use (&$urls): MockResponse {
      $urls[] = $url;

      return new MockResponse((string) json_encode(['title' => str_repeat('a', 300), 'thumbnail_url' => 'https://evil.example/thumbnail.jpg']));
    });

    $metadata = new OEmbedResolver($client)->resolve(new Video(Video::PROVIDER_VIMEO, 'https://vimeo.com/42', '42'));

    self::assertSame(['title' => str_repeat('a', 255)], $metadata, 'The title cut, the thumbnail of another host dropped.');
    self::assertStringStartsWith('https://vimeo.com/api/oembed.json?', $urls[0]);
    parse_str((string) parse_url($urls[0], \PHP_URL_QUERY), $query);
    self::assertSame('https://vimeo.com/42', $query['url'] ?? null);
  }

  /**
   * testTheThumbnails
   *
   * @return void
   */
  public function testTheThumbnails(): void
  {
    foreach (['http://i.ytimg.com/x.jpg', 'https://i.vimeocdn.com/x.jpg', 'javascript:alert(1)', 'not an URL'] as $thumbnail)
    {
      $client = new MockHttpClient(new MockResponse((string) json_encode(['thumbnail_url' => $thumbnail])));
      self::assertSame([], new OEmbedResolver($client)->resolve(new Video(Video::PROVIDER_YOUTUBE, 'https://youtu.be/abcdefghijk', 'abcdefghijk')), $thumbnail);
    }
  }

  /**
   * testTheErrors
   * An error, a status other than 200, an invalid or too large answer: no metadata, a warning.
   *
   * @return void
   */
  public function testTheErrors(): void
  {
    $video = new Video(Video::PROVIDER_YOUTUBE, 'https://youtu.be/abcdefghijk', 'abcdefghijk');
    $cases = [
      'status' => new MockResponse('{"title":"x"}', ['http_code' => 404]),
      'redirect' => new MockResponse('', ['http_code' => 302, 'response_headers' => ['location' => 'http://127.0.0.1/']]),
      'not json' => new MockResponse('<html>'),
      'too deep' => new MockResponse('{"a":{"b":{"c":{"d":{"e":1}}}}}'),
      'too large' => new MockResponse((string) json_encode(['title' => str_repeat('a', OEmbedResolver::MAX_SIZE + 1)])),
      'network' => new MockResponse('', ['error' => 'Connection refused.']),
    ];
    foreach ($cases as $case => $response)
    {
      $logger = new ArrayLogger();
      self::assertSame([], new OEmbedResolver(new MockHttpClient($response), $logger)->resolve($video), $case);
    }
  }

  /**
   * testNoRequestWithoutClientOrProvider
   *
   * @return void
   */
  public function testNoRequestWithoutClientOrProvider(): void
  {
    $client = new MockHttpClient(static fn (): MockResponse => throw new \LogicException('No request expected.'));

    self::assertSame([], new OEmbedResolver()->resolve(new Video(Video::PROVIDER_YOUTUBE, 'https://youtu.be/abcdefghijk', 'abcdefghijk')), 'Without http client.');
    self::assertSame([], new OEmbedResolver($client)->resolve(new Video(Video::PROVIDER_FILE, 'https://www.youtube.com/movie.mp4')));
    self::assertSame([], new OEmbedResolver($client)->resolve(new Video(Video::PROVIDER_HLS, 'https://www.youtube.com/live.m3u8')));
    self::assertSame([], new OEmbedResolver($client)->resolve(new Video(Video::PROVIDER_YOUTUBE, 'https://youtu.be/x')), 'Without id.');
    self::assertSame(['youtube' => 'https://www.youtube.com/oembed', 'vimeo' => 'https://vimeo.com/api/oembed.json'], OEmbedResolver::ENDPOINTS);
  }
}
