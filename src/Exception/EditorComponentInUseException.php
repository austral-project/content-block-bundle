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
 * Austral EditorComponent In Use Exception.
 *
 * Thrown when an EditorComponent still used by blocks is deleted: deleting it would delete the content of the site.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EditorComponentInUseException extends ContentBlockInUseException
{
  /**
   * Translation key of the message.
   */
  public const string MESSAGE_KEY = 'content_block.errors.editor_component_in_use';

  /**
   * EditorComponentInUseException constructor
   *
   * @param string $editorComponentName name or keyname of the EditorComponent
   * @param int    $count               number of blocks using it
   */
  public function __construct(string $editorComponentName, int $count)
  {
    parent::__construct($editorComponentName, $count, \sprintf('The component "%s" cannot be deleted: it is used by %d block(s).', $editorComponentName, $count));
  }

  /**
   * getEditorComponentName
   *
   * @return string
   */
  public function getEditorComponentName(): string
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
