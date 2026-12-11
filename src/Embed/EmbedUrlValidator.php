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

namespace Austral\ContentBlockBundle\Embed;

/**
 * Austral Embed Url Validator.
 *
 * The URLs embedded in an iframe (field "embed"): https, without user, password nor port, on a host of
 * austral_content_block.embed.allowed_hosts (case insensitive), without "." or ".." segment in the path (also
 * percent-encoded). www.google.com is limited to its maps: path "/maps/embed" or "/maps/embed/…". Checked when the
 * value is saved and again when the tree is built. The hosts are also the ones of the players and video files
 * (VideoUrlParser, isAllowedHost()).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class EmbedUrlValidator
{
  /**
   * Paths allowed on some hosts (the path itself or below it; the other paths of these hosts are refused).
   */
  public const array RESTRICTED_PATHS = [
    'www.google.com' => '/maps/embed',
  ];

  /**
   * @var list<string> allowed hosts, lowercase
   */
  private readonly array $allowedHosts;

  /**
   * EmbedUrlValidator constructor
   *
   * @param array<string> $allowedHosts austral_content_block.embed.allowed_hosts
   */
  public function __construct(array $allowedHosts)
  {
    $this->allowedHosts = array_values(array_unique(array_map(strtolower(...), $allowedHosts)));
  }

  /**
   * getAllowedHosts
   *
   * @return list<string>
   */
  public function getAllowedHosts(): array
  {
    return $this->allowedHosts;
  }

  /**
   * host
   * The host of an allowed URL (lowercase), null when the URL is not allowed.
   *
   * @param string|null $url
   *
   * @return string|null
   */
  public function host(?string $url): ?string
  {
    $url = trim((string) $url);
    if ('' === $url || 1 === preg_match('/[\s"\'`<>\\\\\x00-\x1F\x7F]/u', $url) || false === filter_var($url, \FILTER_VALIDATE_URL))
    {
      return null;
    }
    $parts = parse_url($url);
    if (!\is_array($parts) || 'https' !== strtolower($parts['scheme'] ?? '') || isset($parts['user']) || isset($parts['pass'])
      || isset($parts['port']) || !isset($parts['host']) || !$this->isAllowedHost($parts['host']))
    {
      return null;
    }
    $host = strtolower($parts['host']);
    $path = rawurldecode($parts['path'] ?? '');
    if (self::hasDotSegment($path))
    {
      return null;
    }
    $restricted = self::RESTRICTED_PATHS[$host] ?? null;

    return null === $restricted || $path === $restricted || str_starts_with($path, $restricted.'/') ? $host : null;
  }

  /**
   * isAllowedHost
   *
   * @param string $host
   *
   * @return bool
   */
  public function isAllowedHost(string $host): bool
  {
    return \in_array(strtolower($host), $this->allowedHosts, true);
  }

  /**
   * hasDotSegment
   * Whether a decoded path has a "." or ".." segment.
   *
   * @param string $path
   *
   * @return bool
   */
  public static function hasDotSegment(string $path): bool
  {
    foreach (explode('/', str_replace('\\', '/', $path)) as $segment)
    {
      if ('.' === $segment || '..' === $segment)
      {
        return true;
      }
    }

    return false;
  }

  /**
   * isAllowed
   *
   * @param string|null $url
   *
   * @return bool
   */
  public function isAllowed(?string $url): bool
  {
    return null !== $this->host($url);
  }
}
