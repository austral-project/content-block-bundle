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

namespace Austral\ContentBlockBundle\Bridge\Admin\FieldForm;

use Austral\FormBundle\Mapper\FormMapper;

/**
 * Austral Field Form Builder Interface.
 *
 * The admin form of a field type (FieldTypeInterface): the fields of form-bundle that edit one value of a block, added
 * to a FormMapper whose object is the ComponentValue (its columns content, date, image, file, link* and its data). The
 * value is then normalised by the field type (FieldTypeInterface::normalize()) when the form is submitted.
 *
 * Tagged austral_content_block.field_form_builder (automatic for the classes of the application implementing this
 * interface); the first builder that supports a type builds its form, by priority of the tag (the builders of the
 * application, priority 0, come before the ones of the bundle). A type without builder is edited as a text.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface FieldFormBuilderInterface
{
  /**
   * Tag of the field form builders.
   */
  public const string TAG = 'austral_content_block.field_form_builder';

  /**
   * supports
   *
   * @param string $type name of the field type (FieldTypeInterface::getName())
   *
   * @return bool
   */
  public function supports(string $type): bool;

  /**
   * build
   * Adds the fields of form-bundle editing the value to the mapper.
   *
   * @param FormMapper       $mapper  mapper of the value (its object is $context->value)
   * @param FieldFormContext $context
   *
   * @return void
   */
  public function build(FormMapper $mapper, FieldFormContext $context): void;
}
