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

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Field\AbstractFieldType;
use Austral\ContentBlockBundle\Field\FieldContext;

/**
 * Austral GraphicItem Field Type (bridge of graphic-items-bundle).
 *
 * A picto of graphic-items-bundle (keyname in the content of the value, as in 3.x), given as a GraphicItem. Loaded
 * only when graphic-items-bundle is enabled. The picto itself (an SVG file or a custom picto) is read by the
 * component Austral:GraphicItem when the template renders it: an unknown picto renders nothing.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class GraphicItemType extends AbstractFieldType
{
  /**
   * Pattern of a keyname: "library/name" or "name".
   */
  public const string KEYNAME_PATTERN = '/^[A-Za-z0-9_-]+(?:\/[A-Za-z0-9_.-]+)?\z/';

  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'graphicItem';
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): ?GraphicItem
  {
    $keyname = $this->text($value);

    return null !== $keyname && 1 === preg_match(self::KEYNAME_PATTERN, $keyname) ? new GraphicItem($keyname) : null;
  }
}
