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
 * Austral Library In Use Exception.
 *
 * Thrown when a Library placed as a block is deleted: the blocks would lose their content.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class LibraryInUseException extends ContentBlockInUseException
{
  /**
   * Translation key of the message.
   */
  public const string MESSAGE_KEY = 'content_block.errors.library_in_use';

  /**
   * LibraryInUseException constructor
   *
   * @param string $libraryName name or keyname of the Library
   * @param int    $count       number of blocks using it
   */
  public function __construct(string $libraryName, int $count)
  {
    parent::__construct($libraryName, $count, \sprintf('The library "%s" cannot be deleted: it is placed in %d block(s).', $libraryName, $count));
  }

  /**
   * getLibraryName
   *
   * @return string
   */
  public function getLibraryName(): string
  {
    return $this->getName();
  }

  /**
   * {@inheritDoc}
   */
  public function getMessageKey(): string
  {
    return self::MESSAGE_KEY;
  }
}
