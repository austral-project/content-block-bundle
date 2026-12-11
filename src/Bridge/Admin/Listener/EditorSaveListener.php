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

namespace Austral\ContentBlockBundle\Bridge\Admin\Listener;

use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorSaver;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorState;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockEditorType;

/**
 * Austral Editor Save Listener.
 *
 * AdminEvents::FORM_SAVE_BEFORE of every module: the editors of blocks of the form (ContentBlockField) are saved with
 * the owner, before its flush (same transaction). The form is valid: the admin dispatches this event only then.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EditorSaveListener
{
  /**
   * EditorSaveListener constructor
   *
   * @param EditorSaver $saver
   */
  public function __construct(private readonly EditorSaver $saver)
  {
  }

  /**
   * saveBefore
   *
   * @param FormAdminEvent $event
   *
   * @return void
   */
  public function saveBefore(FormAdminEvent $event): void
  {
    $form = $event->getForm();
    if (null === $form)
    {
      return;
    }
    foreach ($form as $child)
    {
      $state = $child->getData();
      if ($child->getConfig()->getType()->getInnerType() instanceof ContentBlockEditorType && $state instanceof EditorState && $child->isSubmitted())
      {
        $this->saver->save($child, $state);
      }
    }
  }
}
