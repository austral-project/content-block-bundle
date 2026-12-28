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

namespace Austral\ContentBlockBundle\Bridge\Mcp\Editor;

use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorState;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockEditorType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockField;
use Symfony\Component\Form\FormInterface;

/**
 * Austral Editor Form Locator.
 *
 * The editors of the blocks in the form of a module of the admin (FormPage::createForm()): its children
 * contentBlocks_<area> (ContentBlockField), one by area. The MCP tools read and change the blocks through them, as
 * the form of the admin does.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EditorFormLocator
{
  /**
   * areas
   * The areas whose editor is in the form, in its order.
   *
   * @param FormInterface<mixed> $form form of the module
   *
   * @return list<string>
   */
  public function areas(FormInterface $form): array
  {
    $areas = [];
    foreach ($form as $name => $child)
    {
      $name = (string) $name;
      if (str_starts_with($name, ContentBlockField::NAME_PREFIX) && $child->getConfig()->getType()->getInnerType() instanceof ContentBlockEditorType)
      {
        $areas[] = substr($name, \strlen(ContentBlockField::NAME_PREFIX));
      }
    }

    return $areas;
  }

  /**
   * editor
   * The editor of an area of the form, null when the form has none or it has no owner (EditorStateFactory::owner()).
   *
   * @param FormInterface<mixed> $form form of the module
   * @param string               $area
   *
   * @return FormInterface<mixed>|null
   */
  public function editor(FormInterface $form, string $area): ?FormInterface
  {
    if (!\in_array($area, $this->areas($form), true))
    {
      return null;
    }
    $editor = $form->get(ContentBlockField::NAME_PREFIX.$area);

    return $editor->getData() instanceof EditorState && $editor->has(ContentBlockEditorType::BLOCKS) ? $editor : null;
  }
}
