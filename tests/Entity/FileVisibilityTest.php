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

namespace Austral\ContentBlockBundle\Tests\Entity;

use Austral\ContentBlockBundle\Entity\ComponentValue as BaseComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\AdminKernel;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\EntityBundle\Mapping\Mapping;
use Austral\EntityFileBundle\File\Mapping\FieldFileMapping;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The visibility of the files of the values of the blocks, read by the mapping of entity-file-bundle in a kernel: the
 * documents are private (rule content_block_file), the images public (default_image).
 */
#[CoversClass(BaseComponentValue::class)]
final class FileVisibilityTest extends KernelTestCase
{
  /**
   * {@inheritDoc}
   *
   * @param array<string, mixed> $options
   */
  protected static function createKernel(array $options = []): KernelInterface
  {
    return new AdminKernel('test', false);
  }

  /**
   * testTheDocumentIsPrivateAndTheImagePublic
   *
   * @return void
   */
  public function testTheDocumentIsPrivateAndTheImagePublic(): void
  {
    $container = static::getContainer();
    $mapping = $container->get('austral.entity.mapping');
    self::assertInstanceOf(Mapping::class, $mapping);

    $file = $mapping->getFieldsMappingByFieldname(ComponentValue::class, FieldFileMapping::class, 'file');
    self::assertInstanceOf(FieldFileMapping::class, $file);
    self::assertTrue($file->isPrivate());
    self::assertSame('content_block_file', $file->uploadParameters->configName);
    $privatePath = $container->getParameter('austral_entity_file.private.path');
    self::assertIsString($privatePath);
    self::assertStringStartsWith($privatePath.'/', $file->getFilePathDir(), 'Stored in the private folder.');

    $image = $mapping->getFieldsMappingByFieldname(ComponentValue::class, FieldFileMapping::class, 'image');
    self::assertInstanceOf(FieldFileMapping::class, $image);
    self::assertFalse($image->isPrivate());
    self::assertSame('default_image', $image->uploadParameters->configName);
    self::assertStringStartsNotWith($privatePath, $image->getFilePathDir());
  }
}
