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
use Austral\ContentBlockBundle\Value\File;

/**
 * Austral File Field Type.
 *
 * A file uploaded on the value (entity-file-bundle), given as a File: download URL and name.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FileType extends AbstractFieldType
{
  /**
   * FileType constructor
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
    return 'file';
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): ?File
  {
    return $this->imageUrlGenerator->file($value);
  }
}
