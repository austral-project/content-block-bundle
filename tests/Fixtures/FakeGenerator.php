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

namespace Austral\ContentBlockBundle\Tests\Fixtures;

use Austral\Contracts\File\FileInterface;
use Austral\EntityFileBundle\File\Link\Generator;

/**
 * Generator of the URLs of the files of entity-file-bundle, without router nor mapping: the URL of the thumbnail of
 * the field "image" is /thumbnail/<type>/<mode>/<width>x<height>/<id>/<image>, the one of the download of the field
 * "file" is /download/<id>/<file>.
 *
 * Generator is final by its docblock only: the URLs of the tests need another implementation (no interface).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Generator<object>
 */
final class FakeGenerator extends Generator // @phpstan-ignore class.extendsFinalByPhpDoc
{
  /**
   * Exception thrown by image() and download(), to test the errors.
   *
   * @var \Throwable|null
   */
  public ?\Throwable $exception = null;

  /**
   * FakeGenerator constructor
   */
  public function __construct()
  {
  }

  /**
   * {@inheritDoc}
   *
   * @param FileInterface<object>                                $object
   * @param array{urlPath?: string, urlType?: int, webp?: mixed} $params
   */
  public function download(FileInterface $object, string $fieldname, array $params = []): ?string
  {
    if (null !== $this->exception)
    {
      throw $this->exception;
    }
    $file = self::file($object, $fieldname);

    return null !== $file && '' !== $file ? "/download/{$object->getId()}/{$file}" : null;
  }

  /**
   * {@inheritDoc}
   *
   * @param FileInterface<object>                                $object
   * @param array{urlPath?: string, urlType?: int, webp?: mixed} $params
   */
  public function image(FileInterface $object, string $fieldname, ?string $type = 'original', ?string $mode = 'resize', ?int $width = null, ?int $height = null, array $params = []): ?string
  {
    if (null !== $this->exception)
    {
      throw $this->exception;
    }
    $file = self::file($object, $fieldname);
    $mode = (string) ($mode ?: 'resize');
    $mode = str_contains($mode, '-') ? $mode : "{$mode}-ratio";

    return null !== $file && '' !== $file ? \sprintf('/thumbnail/%s/%s/%sx%s/%s/%s', $type ?: 'original', $mode, $width, $height, $object->getId(), $file) : null;
  }

  /**
   * file
   * Name of the file of the field.
   *
   * @param FileInterface<object> $object
   * @param string                $fieldname image or file
   *
   * @return string|null
   */
  private static function file(FileInterface $object, string $fieldname): ?string
  {
    $getter = 'get'.ucfirst($fieldname);
    $file = method_exists($object, $getter) ? $object->{$getter}() : null;

    return \is_string($file) ? $file : null;
  }
}
