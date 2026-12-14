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

use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\Builder\AbstractFieldFormBuilder;
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\FieldFormContext;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\GraphicItemsBundle\Bridge\Form\GraphicItemField;

/**
 * Austral Graphic Item Field Form Builder.
 *
 * The admin form of the field type "graphicItem": the selector of a picto of graphic-items-bundle, its keyname
 * ("library/name") stored in the content. Loaded with admin-bundle and graphic-items-bundle.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class GraphicItemFieldFormBuilder extends AbstractFieldFormBuilder
{
  /**
   * {@inheritDoc}
   */
  protected const array TYPES = ['graphicItem'];

  /**
   * {@inheritDoc}
   */
  public function build(FormMapper $mapper, FieldFormContext $context): void
  {
    $mapper->add(GraphicItemField::create('content', $this->options($context)));
  }
}
