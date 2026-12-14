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
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\TargetChoices;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockObjectsType;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Field\Type\ObjectsType;
use Austral\ContentBlockBundle\Field\Type\ObjectType;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Field\SymfonyField;
use Austral\FormBundle\Mapper\FormMapper;

/**
 * Austral Object Field Form Builder.
 *
 * object and objects: the enabled entities of the targets with object: true (attribute ContentBlockTarget), of the
 * class of the option entityClass of the field or of every target (grouped by target, "<class>:<id>"), stored in the
 * data (objectId / objectIds, in the order given by the editor: ContentBlockObjectsType). The choices are read once by class for the page.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ObjectFieldFormBuilder extends AbstractFieldFormBuilder
{
  /**
   * {@inheritDoc}
   */
  protected const array TYPES = ['object', 'objects'];

  /**
   * ObjectFieldFormBuilder constructor
   *
   * @param TargetChoices $targetChoices
   */
  public function __construct(private readonly TargetChoices $targetChoices)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function build(FormMapper $mapper, FieldFormContext $context): void
  {
    $entityClass = $context->option('entityClass');
    $choices = $this->targetChoices->objectChoices(\is_string($entityClass) ? $entityClass : null);
    if ('object' === $context->type::getName())
    {
      $mapper->add(SelectField::create(ObjectType::DATA_OBJECT, $choices, $this->options($context, $this->dataAccessors(ObjectType::DATA_OBJECT) + [
        'placeholder' => 'content_block.editor.choose',
        'form_options' => ['choice_translation_domain' => false],
      ])));

      return;
    }
    $max = $context->option('max');
    $mapper->add(SymfonyField::create(ObjectsType::DATA_OBJECTS, ContentBlockObjectsType::class, $this->options($context, [
      'getter' => static function (ComponentValueInterface $value): array {
        $ids = $value->getDataValue(ObjectsType::DATA_OBJECTS);

        return array_values(array_map('strval', array_filter(\is_array($ids) ? $ids : [], is_scalar(...))));
      },
      'setter' => static function (ComponentValueInterface $value, mixed $ids) use ($max): void {
        $ids = array_values(array_unique(array_map('strval', array_filter(\is_array($ids) ? $ids : [], is_scalar(...)))));
        if (\is_int($max) && $max > 0)
        {
          $ids = \array_slice($ids, 0, $max);
        }
        $value->setDataValue(ObjectsType::DATA_OBJECTS, [] === $ids ? null : $ids);
      },
      'helper' => \is_int($max) && $max > 0 ? 'content_block.editor.helpers.objects_max' : null,
      'form_options' => ['choices' => $choices, 'choice_translation_domain' => false, 'max' => \is_int($max) && $max > 0 ? $max : null],
    ])));
  }
}
