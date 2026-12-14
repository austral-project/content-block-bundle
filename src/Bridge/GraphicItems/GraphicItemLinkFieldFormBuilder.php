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

namespace Austral\ContentBlockBundle\Bridge\GraphicItems;

use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\Builder\LinkFieldFormBuilder;
use Austral\FormBundle\Field\Field;
use Austral\GraphicItemsBundle\Bridge\Form\GraphicItemField;

/**
 * Austral Graphic Item Link Field Form Builder.
 *
 * The admin form of the field type "button" with the selector of graphic-items-bundle for the picto of the link.
 * Replaces LinkFieldFormBuilder when admin-bundle and graphic-items-bundle are enabled.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class GraphicItemLinkFieldFormBuilder extends LinkFieldFormBuilder
{
  /**
   * {@inheritDoc}
   */
  protected function pictoField(): Field
  {
    return GraphicItemField::create('linkPicto', $this->subOptions('content_block.editor.fields.link_picto'));
  }
}
