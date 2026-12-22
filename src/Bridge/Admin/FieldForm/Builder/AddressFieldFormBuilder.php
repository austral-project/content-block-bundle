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
use Austral\ContentBlockBundle\Field\Type\AddressType;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Mapper\FormMapper;

/**
 * Austral Address Field Form Builder.
 *
 * address: street, complement, postcode, city, country, latitude and longitude, stored in the data ("address"),
 * checked by the field type when the form is submitted (coordinates in their range).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class AddressFieldFormBuilder extends AbstractFieldFormBuilder
{
  /**
   * {@inheritDoc}
   */
  protected const array TYPES = ['address'];

  /**
   * {@inheritDoc}
   */
  public function build(FormMapper $mapper, FieldFormContext $context): void
  {
    // The label of a group is printed as HTML by design-bundle (Austral:Title): the name of the field is escaped; no
    // title when the field does not show its label
    $group = $mapper->addGroup('address', $context->showsLabel() ? htmlspecialchars($context->label(), \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8') : null);
    foreach ([...AddressType::TEXTS, 'latitude', 'longitude'] as $key)
    {
      $group->add(TextField::create("address_{$key}", $this->subOptions("content_block.editor.fields.address_{$key}", [
        'attr' => \in_array($key, ['latitude', 'longitude'], true) ? ['inputmode' => 'decimal'] : [],
        'getter' => static function (ComponentValueInterface $value) use ($key): ?string {
          $address = $value->getDataValue(AddressType::DATA_ADDRESS);
          $text = \is_array($address) ? ($address[$key] ?? null) : null;

          return \is_scalar($text) ? (string) $text : null;
        },
        'setter' => static function (ComponentValueInterface $value, mixed $text) use ($key): void {
          $address = $value->getDataValue(AddressType::DATA_ADDRESS);
          $address = \is_array($address) ? $address : [];
          $text = \is_scalar($text) ? trim((string) $text) : '';
          if ('' === $text)
          {
            unset($address[$key]);
          }
          else
          {
            $address[$key] = $text;
          }
          $value->setDataValue(AddressType::DATA_ADDRESS, [] === $address ? null : $address);
        },
      ])));
    }
    $group->end();
  }
}
