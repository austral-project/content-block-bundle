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

namespace Austral\ContentBlockBundle\Exception;

/**
 * Austral Unknown Channel Exception.
 *
 * Thrown when a render is asked on a channel that is not declared in austral_content_block.channels.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class UnknownChannelException extends \InvalidArgumentException
{
  /**
   * UnknownChannelException constructor
   *
   * @param string        $channel
   * @param array<string> $known   names of the declared channels
   */
  public function __construct(string $channel, array $known)
  {
    parent::__construct(\sprintf('The render channel "%s" is not declared in "austral_content_block.channels". Declared channels: "%s".', $channel, implode('", "', $known)));
  }
}
