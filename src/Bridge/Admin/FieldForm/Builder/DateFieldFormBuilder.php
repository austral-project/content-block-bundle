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
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Field\Type\PeriodType;
use Austral\FormBundle\Field\DateField;
use Austral\FormBundle\Field\SymfonyField;
use Austral\FormBundle\Field\TimeField;
use Austral\FormBundle\Mapper\FormMapper;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;

/**
 * Austral Date Field Form Builder.
 *
 * The values stored as a date (column date): date, time, datetime and period (its end in the data, "dateEnd", an
 * ATOM date checked by the field type: the end is not before the start).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class DateFieldFormBuilder extends AbstractFieldFormBuilder
{
  /**
   * {@inheritDoc}
   */
  protected const array TYPES = ['date', 'time', 'datetime', 'period'];

  /**
   * {@inheritDoc}
   */
  public function build(FormMapper $mapper, FieldFormContext $context): void
  {
    switch ($context->type::getName())
    {
      case 'time':
        $mapper->add(TimeField::create('date', $this->options($context)));
        break;
      case 'datetime':
        $mapper->add(SymfonyField::create('date', DateTimeType::class, $this->options($context, [
          'form_options' => ['widget' => 'single_text', 'input' => 'datetime'],
        ])));
        break;
      case 'period':
        $mapper->add(DateField::create('date', $this->options($context, ['label' => 'content_block.editor.fields.period_start'])));
        $mapper->add(DateField::create(PeriodType::DATA_END, $this->subOptions('content_block.editor.fields.period_end', [
          'getter' => static function (ComponentValueInterface $value): ?\DateTime {
            $end = $value->getDataValue(PeriodType::DATA_END);
            if (!\is_string($end) || '' === $end)
            {
              return null;
            }
            $date = \DateTime::createFromFormat(\DATE_ATOM, $end);

            return false !== $date ? $date : null;
          },
          'setter' => static function (ComponentValueInterface $value, mixed $end): void {
            $value->setDataValue(PeriodType::DATA_END, $end instanceof \DateTimeInterface ? $end->format(\DATE_ATOM) : null);
          },
        ])));
        break;
      default:
        $mapper->add(DateField::create('date', $this->options($context)));
    }
  }
}
