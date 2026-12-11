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

namespace Austral\ContentBlockBundle\Render;

use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Render Context.
 *
 * The context of a render, given to the templates (context) and to the data providers: channel and its format,
 * language, owner of the blocks, request (null for an email or the command line) and extra values of the caller (for
 * an email: the recipient…).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class RenderContext
{
  /**
   * RenderContext constructor
   *
   * @param string               $channel       austral_content_block.channels
   * @param string               $format        html or json
   * @param string|null          $locale
   * @param object|null          $owner         entity whose blocks are rendered (null for a library or a navigation)
   * @param Request|null         $request       null without HTTP request (email, command line)
   * @param array<string, mixed> $extra         values given by the caller (recipient…)
   * @param bool                 $debug         kernel.debug: comments for the missing templates
   * @param bool                 $cache         false: the cache of the content blocks is not used (preview of the admin)
   * @param bool                 $inRenderCache the render is kept in the render cache (level 2, forRenderCache())
   */
  public function __construct(
    public string $channel,
    public string $format = 'html',
    public ?string $locale = null,
    public ?object $owner = null,
    public ?Request $request = null,
    public array $extra = [],
    public bool $debug = false,
    public bool $cache = true,
    public bool $inRenderCache = false,
  ) {
  }

  /**
   * getRecipient
   * The recipient of an email (extra "recipient").
   *
   * @return mixed
   */
  public function getRecipient(): mixed
  {
    return $this->extra['recipient'] ?? null;
  }

  /**
   * withOwner
   *
   * @param object|null $owner
   *
   * @return self
   */
  public function withOwner(?object $owner): self
  {
    return new self($this->channel, $this->format, $this->locale, $owner, $this->request, $this->extra, $this->debug, $this->cache, $this->inRenderCache);
  }

  /**
   * withCache
   *
   * @param bool $cache false: no cache for the render (the blocks of a navigation)
   *
   * @return self
   */
  public function withCache(bool $cache): self
  {
    return new self($this->channel, $this->format, $this->locale, $this->owner, $this->request, $this->extra, $this->debug, $cache, $this->inRenderCache);
  }

  /**
   * forRenderCache
   * The context of a render kept in the render cache: without owner, request nor extra values (the HTML is shared by
   * every owner, request and visitor).
   *
   * @return self
   */
  public function forRenderCache(): self
  {
    return new self($this->channel, $this->format, $this->locale, null, null, [], $this->debug, $this->cache, true);
  }
}
