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

use Austral\FormBundle\Field\Field;
use Austral\GraphicItemsBundle\Bridge\Form\GraphicItemField;

/**
 * Austral Graphic Item Picto.
 *
 * The picto of an EditorComponent in its admin form: the selector of pictos of graphic-items-bundle, its keyname
 * ("library/name") stored in EditorComponent::graphicItem. A service loaded with admin-bundle and graphic-items-bundle,
 * given to EditorComponentAdmin when it exists (without graphic-items-bundle the form has no picto).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class GraphicItemPicto
{
  /**
   * field
   * The field of the picto.
   *
   * @param string               $name    property of the object of the form
   * @param array<string, mixed> $options options of form-bundle
   *
   * @return Field
   */
  public function field(string $name, array $options = []): Field
  {
    return GraphicItemField::create($name, $options);
  }
}
