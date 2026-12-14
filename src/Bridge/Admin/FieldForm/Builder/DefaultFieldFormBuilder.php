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
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Mapper\FormMapper;

/**
 * Austral Default Field Form Builder.
 *
 * The form of a field type that no builder supports (a type of the application without its FieldFormBuilder): its
 * content as a text, normalised by the type when the form is submitted.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DefaultFieldFormBuilder extends AbstractFieldFormBuilder
{
  /**
   * {@inheritDoc}
   */
  public function supports(string $type): bool
  {
    return true;
  }

  /**
   * {@inheritDoc}
   */
  public function build(FormMapper $mapper, FieldFormContext $context): void
  {
    $mapper->add(TextField::create('content', $this->options($context)));
  }
}
