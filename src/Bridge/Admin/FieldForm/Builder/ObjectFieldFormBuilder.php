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
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Field\Type\ObjectsType;
use Austral\ContentBlockBundle\Field\Type\ObjectType;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\Validator\Constraints\Count;

/**
 * Austral Object Field Form Builder.
 *
 * object and objects: the enabled entities of the targets with object: true (attribute ContentBlockTarget), of the
 * class of the option entityClass of the field or of every target (grouped by target, "<class>:<id>"), stored in the
 * data (objectId; objectIds, chosen in a multiple select, in the order of its choices, "max" of the field at most). The
 * choices are read once by class for the page.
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
    $single = 'object' === $context->type::getName();
    // The entities chosen stay in the choices, whatever the scopes of the user (TargetChoices::objectChoices())
    $chosen = $context->value->getDataValue($single ? ObjectType::DATA_OBJECT : ObjectsType::DATA_OBJECTS);
    $chosen = array_values(array_map('strval', array_filter(\is_array($chosen) ? $chosen : [$chosen], static fn (mixed $id): bool => is_scalar($id) && !\is_bool($id))));
    $choices = $this->targetChoices->objectChoices(\is_string($entityClass) ? $entityClass : null, $chosen);
    if ($single)
    {
      $mapper->add(SelectField::create(ObjectType::DATA_OBJECT, $choices, $this->options($context, $this->dataAccessors(ObjectType::DATA_OBJECT) + [
        'placeholder' => 'content_block.editor.choose',
        'form_options' => ['choice_translation_domain' => false],
      ])));

      return;
    }
    $max = $context->option('max');
    $mapper->add(SelectField::create(ObjectsType::DATA_OBJECTS, $choices, $this->options($context, [
      'multiple' => true,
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
      'constraints' => \is_int($max) && $max > 0 ? [new Count(max: $max)] : [],
      'form_options' => ['choice_translation_domain' => false],
    ])));
  }
}
