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

namespace Austral\ContentBlockBundle\Field\Type;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Field\AbstractFieldType;
use Austral\ContentBlockBundle\Field\FieldContext;
use Austral\ContentBlockBundle\Link\LinkFactory;
use Austral\ContentBlockBundle\Value\Link;

/**
 * Austral Phone Field Type.
 *
 * A phone number (content of the value: the number typed in the PhoneField of the editor), given as a Link of type phone:
 * "tel:" and the international number found by the phone script (data "phoneFull", its country in "phoneCountry")
 * when it is the number typed, else "tel:" and the digits of the number typed (LinkFactory::phoneLinkUrl()).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PhoneType extends AbstractFieldType
{
  /**
   * Key of the data of the value (and name of its hidden field): the international number (E.164).
   */
  public const string DATA_FULL = 'phoneFull';

  /**
   * Key of the data of the value (and name of its hidden field): the country of the number (ISO 3166-1 alpha-2).
   */
  public const string DATA_COUNTRY = 'phoneCountry';

  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'phone';
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): ?Link
  {
    $text = $this->text($value);
    $url = LinkFactory::phoneLinkUrl($text, $value->getDataValue(self::DATA_FULL));

    return null !== $url ? new Link(type: Link::TYPE_PHONE, url: $url, label: $text) : null;
  }
}
