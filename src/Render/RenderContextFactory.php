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

use Austral\ContentBlockBundle\Exception\UnknownChannelException;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Austral Render Context Factory.
 *
 * Creates the RenderContext of a render: the channel must be declared in austral_content_block.channels; the request
 * and the language are the ones of the current request (the default language of the kernel without request).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class RenderContextFactory
{
  /**
   * RenderContextFactory constructor
   *
   * @param RequestStack                                             $requestStack
   * @param array<string, array{format: string, label: string|null}> $channels      austral_content_block.channels
   * @param string                                                   $defaultLocale kernel.default_locale
   * @param bool                                                     $debug         kernel.debug
   */
  public function __construct(
    private readonly RequestStack $requestStack,
    private readonly array $channels,
    private readonly string $defaultLocale = 'en',
    private readonly bool $debug = false,
  ) {
  }

  /**
   * hasChannel
   *
   * @param string $channel
   *
   * @return bool
   */
  public function hasChannel(string $channel): bool
  {
    return isset($this->channels[$channel]);
  }

  /**
   * create
   *
   * @param string               $channel
   * @param object|null          $owner
   * @param array<string, mixed> $extra   values given to the templates and the data providers (recipient…)
   * @param string|null          $locale  the language of the current request by default
   * @param bool                 $cache   false: the cache of the content blocks is not used (preview)
   *
   * @return RenderContext
   *
   * @throws UnknownChannelException when the channel is not declared
   */
  public function create(string $channel, ?object $owner = null, array $extra = [], ?string $locale = null, bool $cache = true): RenderContext
  {
    if (!isset($this->channels[$channel]))
    {
      throw new UnknownChannelException($channel, array_map('strval', array_keys($this->channels)));
    }
    $request = $this->requestStack->getCurrentRequest();

    return new RenderContext(
      channel: $channel,
      format: $this->channels[$channel]['format'],
      locale: $locale ?? $request?->getLocale() ?? $this->defaultLocale,
      owner: $owner,
      request: $request,
      extra: $extra,
      debug: $this->debug,
      cache: $cache,
    );
  }
}
