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

namespace Austral\ContentBlockBundle\Tests\Owner;

use Austral\ContentBlockBundle\Entity\LibraryTranslate as BaseLibraryTranslate;
use Austral\ContentBlockBundle\Owner\OwnerClassResolver;
use Austral\ContentBlockBundle\Tests\Fixtures\ContentBlockKit;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Product;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ProductTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Owner\Page as OtherPage;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ClassMetadataFactory;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The class of an owner of blocks from its short name (Component::objectClassname).
 */
#[CoversClass(OwnerClassResolver::class)]
final class OwnerClassResolverTest extends TestCase
{
  /**
   * testTheOwnersOfBlocksMappedByDoctrine
   *
   * @return void
   */
  public function testTheOwnersOfBlocksMappedByDoctrine(): void
  {
    $resolver = new OwnerClassResolver(new ContentBlockKit(createSchema: false)->doctrine);

    self::assertSame(Page::class, $resolver->resolve('Page'));
    self::assertSame(Product::class, $resolver->resolve('Product'));
    self::assertSame(ProductTranslate::class, $resolver->resolve('ProductTranslate'));
    self::assertSame(LibraryTranslate::class, $resolver->resolve('LibraryTranslate'));
    self::assertNull($resolver->resolve('Article'), 'A master that is not an owner of blocks.');
    self::assertNull($resolver->resolve('Component'), 'An entity that is not an owner of blocks.');
    self::assertNull($resolver->resolve('Unknown'));
    self::assertNull($resolver->resolve(Page::class), 'The short name only.');
  }

  /**
   * testTheFirstClassWinsForASameShortName
   *
   * @return void
   */
  public function testTheFirstClassWinsForASameShortName(): void
  {
    self::assertSame(OtherPage::class, $this->resolver(OtherPage::class, Page::class)->resolve('Page'));
    self::assertSame(Page::class, $this->resolver(Page::class, OtherPage::class)->resolve('Page'));
  }

  /**
   * testAMappedSuperclassOrAnEntityThatIsNotAnOwnerIsIgnored
   * Ignored, they do not hide the owner of the same short name found after them.
   *
   * @return void
   */
  public function testAMappedSuperclassOrAnEntityThatIsNotAnOwnerIsIgnored(): void
  {
    $resolver = $this->resolver(BaseLibraryTranslate::class, Component::class, LibraryTranslate::class);

    self::assertSame(LibraryTranslate::class, $resolver->resolve('LibraryTranslate'));
    self::assertNull($resolver->resolve('Component'));
  }

  /**
   * testTheMetadataAreReadOnce
   *
   * @return void
   */
  public function testTheMetadataAreReadOnce(): void
  {
    $factory = $this->createMock(ClassMetadataFactory::class);
    $factory->expects(self::once())->method('getAllMetadata')->willReturn([self::metadata(Page::class)]);
    $entityManager = $this->createStub(EntityManagerInterface::class);
    $entityManager->method('getMetadataFactory')->willReturn($factory);
    $resolver = new OwnerClassResolver($entityManager);

    $first = $resolver->resolve('Page');
    $second = $resolver->resolve('Page');

    self::assertSame(Page::class, $first);
    self::assertSame(Page::class, $second);
    self::assertNull($resolver->resolve('Product'));
  }

  /**
   * testNothingIsReadWhenTheResolverIsCreated
   *
   * @return void
   */
  public function testNothingIsReadWhenTheResolverIsCreated(): void
  {
    $entityManager = $this->createMock(EntityManagerInterface::class);
    $entityManager->expects(self::never())->method(self::anything());

    $resolver = new OwnerClassResolver($entityManager);
    unset($resolver);
  }

  /**
   * resolver
   * A resolver whose metadata are the ones of the classes, in this order; a class of the namespace of the bundle is
   * a mapped superclass.
   *
   * @param class-string ...$classes
   *
   * @return OwnerClassResolver
   */
  private function resolver(string ...$classes): OwnerClassResolver
  {
    $factory = $this->createStub(ClassMetadataFactory::class);
    $factory->method('getAllMetadata')->willReturn(array_map(self::metadata(...), $classes));
    $entityManager = $this->createStub(EntityManagerInterface::class);
    $entityManager->method('getMetadataFactory')->willReturn($factory);

    return new OwnerClassResolver($entityManager);
  }

  /**
   * metadata
   *
   * @param class-string $class
   *
   * @return ClassMetadata<object>
   */
  private static function metadata(string $class): ClassMetadata
  {
    $metadata = new ClassMetadata($class);
    $metadata->initializeReflection(new RuntimeReflectionService());
    $metadata->isMappedSuperclass = str_starts_with($class, 'Austral\\ContentBlockBundle\\Entity\\');

    return $metadata;
  }
}
