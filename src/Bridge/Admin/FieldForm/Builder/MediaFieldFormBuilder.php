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

namespace Austral\ContentBlockBundle\Bridge\Admin\FieldForm\Builder;

use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\FieldFormContext;
use Austral\FormBundle\Field\UploadField;
use Austral\FormBundle\Mapper\FormMapper;

/**
 * Austral Media Field Form Builder.
 *
 * image and file: the upload fields of the columns image and file of the value, configured by entity-file-bundle
 * (rules default_image / default_file, croppers of the image, deletion) and uploaded when the form is saved.
 * entity-file-bundle also adds the modal of the editor of the file, with the name of the file (virtualNameField
 * imageReelname / fileReelname) and the alternative text of an image (altField imageAlt) of ComponentValue.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class MediaFieldFormBuilder extends AbstractFieldFormBuilder
{
  /**
   * {@inheritDoc}
   */
  protected const array TYPES = ['image', 'file'];

  /**
   * {@inheritDoc}
   */
  public function build(FormMapper $mapper, FieldFormContext $context): void
  {
    $name = 'image' === $context->type::getName() ? 'image' : 'file';
    $mapper->add(UploadField::create($name, $this->options($context, ['auto_constraints' => true])));
  }
}
