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
 * A phone number (content of the value), given as a Link of type phone ("tel:" and its digits).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PhoneType extends AbstractFieldType
{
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
    $url = LinkFactory::phoneUrl($text);

    return null !== $url ? new Link(type: Link::TYPE_PHONE, url: $url, label: $text) : null;
  }
}
