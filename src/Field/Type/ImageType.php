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
use Austral\ContentBlockBundle\Media\ImageUrlGenerator;
use Austral\ContentBlockBundle\Value\Image;

/**
 * Austral Image Field Type.
 *
 * An image uploaded on the value (entity-file-bundle), given as an Image: URL of the original, pattern of the URLs of
 * its sizes, alternative text and name.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ImageType extends AbstractFieldType
{
  /**
   * ImageType constructor
   *
   * @param ImageUrlGenerator $imageUrlGenerator
   */
  public function __construct(private readonly ImageUrlGenerator $imageUrlGenerator)
  {
  }

  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'image';
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): ?Image
  {
    return $this->imageUrlGenerator->image($value);
  }
}
