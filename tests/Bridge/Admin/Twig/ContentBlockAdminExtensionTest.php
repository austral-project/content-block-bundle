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

namespace Austral\ContentBlockBundle\Tests\Bridge\Admin\Twig;

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleDefinition;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\AdminBundle\Variant\ModuleVariant;
use Austral\AdminBundle\Variant\ModuleVariantProviderInterface;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\LibraryAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorTexts;
use Austral\ContentBlockBundle\Bridge\Admin\Twig\ContentBlockAdminExtension;
use Austral\ContentBlockBundle\Link\Selector\LinkSelector;
use Austral\ContentBlockBundle\Tests\Bridge\Admin\Functional\AdminTestCase;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Austral ContentBlock Admin Extension Test.
 *
 * The URL of the form of a library (austral_content_block_library_url()) when the module of the libraries has a level
 * of variants (the domains with domain-bundle): the variant that holds the library.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[CoversClass(ContentBlockAdminExtension::class)]
final class ContentBlockAdminExtensionTest extends AdminTestCase
{
  /**
   * testTheUrlOfALibraryIsInItsVariant
   *
   * @return void
   */
  public function testTheUrlOfALibraryIsInItsVariant(): void
  {
    $library = new Library();
    $library->setKeyname('reference');
    $other = new Library();
    $other->setKeyname('orphan');
    $this->doctrine()->persist($library);
    $this->doctrine()->persist($other);
    $this->save();

    $extension = $this->extension(true, 1);
    self::assertSame("/austral-admin/content-block/library/{$library->getId()}/edit?".AdminUrlGenerator::variantParameter(0).'=b', $extension->libraryUrl($library), 'The variant that finds it.');
    self::assertNull($extension->libraryUrl($other), 'No variant finds it.');
    self::assertNull($this->extension(false, 1)->libraryUrl($library), 'The user cannot edit the libraries.');
    self::assertNull($this->extension(true, 2)->libraryUrl($library), 'Several levels of variants: no link.');
    self::assertSame("/austral-admin/content-block/library/{$library->getId()}/edit", $this->extension(true, 0)->libraryUrl($library), 'Without variant.');
  }

  /**
   * extension
   * The extension with the module of the libraries given levels of variants (variants "a": keyname "other", "b":
   * keyname "reference").
   *
   * @param bool $granted the user can edit the libraries
   * @param int  $levels  levels of variants of the module of the libraries
   *
   * @return ContentBlockAdminExtension
   */
  private function extension(bool $granted, int $levels): ContentBlockAdminExtension
  {
    $container = static::getContainer();
    $registry = $container->get('austral.admin.module_registry');
    self::assertInstanceOf(ModuleRegistry::class, $registry);
    $definitions = [];
    foreach ($registry->all() as $path => $definition)
    {
      $raw = $definition->toArray();
      if (LibraryAdmin::class === $definition->getAdminId())
      {
        $raw['variant_providers'] = array_fill(0, $levels, 'keynames');
      }
      $definitions[$path] = $raw;
    }
    $registry = new ModuleRegistry($definitions);
    $checker = $this->createStub(AuthorizationCheckerInterface::class);
    $checker->method('isGranted')->willReturn($granted);
    $access = new ModuleAccess($checker, $registry);
    $provider = new class implements ModuleVariantProviderInterface {
      /**
       * {@inheritDoc}
       */
      public static function supports(ModuleDefinition $definition): bool
      {
        return true;
      }

      /**
       * {@inheritDoc}
       */
      public function variants(Module $module, array $parents): iterable
      {
        foreach (['a' => 'other', 'b' => 'reference'] as $key => $keyname)
        {
          yield new ModuleVariant($key, $key, static function (QueryBuilder $queryBuilder, string $alias) use ($keyname): void {
            $queryBuilder->andWhere("{$alias}.keyname = :keyname")->setParameter('keyname', $keyname);
          });
        }
      }
    };
    $definition = null;
    foreach ($registry->all() as $candidate)
    {
      $definition = LibraryAdmin::class === $candidate->getAdminId() ? $candidate : $definition;
    }
    self::assertInstanceOf(ModuleDefinition::class, $definition);
    $factory = new ModuleFactory(
      $registry,
      $access,
      new ServiceLocator([(string) $definition->getAdminId() => static fn (): object => $container->get(LibraryAdmin::class)]),
      new ServiceLocator([(string) $definition->getEntityManagerId() => static fn (): object => $container->get((string) $definition->getEntityManagerId())]),
      new ServiceLocator(['keynames' => static fn (): object => $provider]),
    );
    $urls = $container->get('austral.admin.url_generator');
    self::assertInstanceOf(AdminUrlGenerator::class, $urls);
    $linkSelector = $container->get(LinkSelector::class);
    self::assertInstanceOf(LinkSelector::class, $linkSelector);
    $texts = $container->get(EditorTexts::class);
    self::assertInstanceOf(EditorTexts::class, $texts);

    return new ContentBlockAdminExtension($registry, $access, $urls, $linkSelector, $texts, $factory);
  }
}
