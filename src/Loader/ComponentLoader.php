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

namespace Austral\ContentBlockBundle\Loader;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\GuidelineInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryTranslateInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\NavigationTranslateInterface;
use Austral\ContentBlockBundle\Repository\ComponentRepository;
use Austral\ContentBlockBundle\Repository\ComponentValueRepository;
use Austral\ContentBlockBundle\Repository\LibraryRepository;
use Austral\ContentBlockBundle\Tree\ContentBlockTree;
use Austral\ContentBlockBundle\Tree\TreeBuilder;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Austral Component Loader.
 *
 * The trees of the blocks of N owners in two queries, whatever their number and the depth of the blocks: the blocks
 * of the owners (with their EditorComponent, its fields, their Library and its translations), then their values
 * (component_id is set on every value). The tree is rebuilt in PHP (TreeBuilder).
 *
 * The libraries placed in the blocks are loaded in the same way (three more queries by level of libraries: their
 * translations, their blocks, their values), in the
 * translation of the language of the render (the referent translation without it); a library placed in itself,
 * directly or not, is ignored.
 *
 * The owner is the exact entity given (objectClassname + objectId): a translated entity (master) and its translations
 * are different owners; OwnerResolver chooses the owner of a render.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ComponentLoader
{
  /**
   * ComponentLoader constructor
   *
   * @param EntityManagerInterface $entityManager
   * @param TreeBuilder            $treeBuilder
   * @param LoggerInterface|null   $logger
   */
  public function __construct(
    private readonly EntityManagerInterface $entityManager,
    private readonly TreeBuilder $treeBuilder,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * ownerKey
   *
   * @param ComponentsInterface $owner
   *
   * @return string "<short classname>:<id>"
   */
  public static function ownerKey(ComponentsInterface $owner): string
  {
    return "{$owner->getClassname()}:{$owner->getId()}";
  }

  /**
   * load
   * The trees of the areas of several owners, in two queries.
   *
   * @param list<ComponentsInterface> $owners
   * @param list<string>|null         $areas           null: every area that has blocks
   * @param string|null               $locale          language of the libraries placed in the blocks
   * @param bool                      $includeDisabled true to include the disabled blocks (preview of the admin)
   *
   * @return array<string, array<string, ContentBlockTree>> trees by owner key (ownerKey()), then by area (every
   *                                                        area asked, empty or not)
   */
  public function load(array $owners, ?array $areas = null, ?string $locale = null, bool $includeDisabled = false): array
  {
    // The blocks of a translation of a library: the library is not rendered in itself
    $ancestors = [];
    foreach ($owners as $owner)
    {
      if ($owner instanceof TranslateChildInterface && $owner->getMaster() instanceof LibraryInterface)
      {
        $ancestors[self::ownerKey($owner)] = [$owner->getMaster()->getId()];
      }
    }

    return $this->loadOwners($owners, $areas, $locale, $includeDisabled, $ancestors);
  }

  /**
   * loadArea
   * The tree of one area of one owner.
   *
   * @param ComponentsInterface $owner
   * @param string              $area
   * @param string|null         $locale
   * @param bool                $includeDisabled
   *
   * @return ContentBlockTree
   */
  public function loadArea(ComponentsInterface $owner, string $area = ComponentsInterface::DEFAULT_AREA, ?string $locale = null, bool $includeDisabled = false): ContentBlockTree
  {
    return $this->load([$owner], [$area], $locale, $includeDisabled)[self::ownerKey($owner)][$area];
  }

  /**
   * loadLibraryContent
   * The blocks of a library called by its keyname (area "master" of its translation).
   *
   * @param ComponentsInterface $translation translation of the library or of the navigation
   * @param string|null         $locale
   * @param string|null         $libraryId   id of the library (a library placed in itself is ignored)
   *
   * @return ContentBlockTree
   */
  public function loadLibraryContent(ComponentsInterface $translation, ?string $locale = null, ?string $libraryId = null): ContentBlockTree
  {
    $ancestors = null !== $libraryId ? [self::ownerKey($translation) => [$libraryId]] : [];

    return $this->loadOwners([$translation], [ComponentsInterface::DEFAULT_AREA], $locale, false, $ancestors)[self::ownerKey($translation)][ComponentsInterface::DEFAULT_AREA];
  }

  /**
   * translation
   * The translation of a library or a navigation for a language (the referent translation without language or
   * without translation in this language), when it is an owner of blocks and enabled.
   *
   * @param TranslateMasterInterface<object> $master
   * @param string|null                      $locale
   *
   * @return ComponentsInterface|null
   */
  public static function translation(TranslateMasterInterface $master, ?string $locale): ?ComponentsInterface
  {
    $translation = (null !== $locale ? $master->getTranslateByLanguage($locale) : null) ?? $master->getTranslateReferent();
    if (!$translation instanceof ComponentsInterface)
    {
      return null;
    }
    if (($translation instanceof LibraryTranslateInterface || $translation instanceof NavigationTranslateInterface) && !$translation->getIsEnabled())
    {
      return null;
    }

    return $translation;
  }

  /**
   * loadOwners
   *
   * @param list<ComponentsInterface>   $owners
   * @param list<string>|null           $areas
   * @param string|null                 $locale
   * @param bool                        $includeDisabled
   * @param array<string, list<string>> $ancestors       libraries containing each owner, by owner key (loop)
   *
   * @return array<string, array<string, ContentBlockTree>>
   */
  private function loadOwners(array $owners, ?array $areas, ?string $locale, bool $includeDisabled, array $ancestors): array
  {
    $keys = [];
    foreach ($owners as $owner)
    {
      $keys[self::ownerKey($owner)] = [$owner->getClassname(), $owner->getId()];
    }
    $components = ComponentRepository::of($this->entityManager)->findForOwners(array_values($keys), $areas, $includeDisabled);
    $values = [] !== $components ? ComponentValueRepository::of($this->entityManager)->findForComponents(array_map(static fn (array $row): string => $row['component']->getId(), $components)) : [];
    $loaded = new LoadedComponents($components, $values);
    $this->loadLibraries($loaded, $locale, $includeDisabled, $ancestors);

    $trees = [];
    foreach ($owners as $owner)
    {
      $key = self::ownerKey($owner);
      foreach ($areas ?? $loaded->areas($owner->getClassname(), $owner->getId()) as $area)
      {
        $trees[$key][$area] = $this->treeBuilder->buildArea($loaded, $owner->getClassname(), $owner->getId(), $area, $owner instanceof GuidelineInterface, $includeDisabled);
      }
      $trees[$key] ??= [];
    }

    return $trees;
  }

  /**
   * loadLibraries
   * The content of the libraries placed in the loaded blocks, all of them in three queries by level (translations of
   * the libraries, blocks, values). A library placed in a library that contains it (directly or not) is ignored for
   * this placement only (LoadedComponents::skip()).
   *
   * @param LoadedComponents            $loaded
   * @param string|null                 $locale
   * @param bool                        $includeDisabled
   * @param array<string, list<string>> $ancestors       libraries containing each owner, by owner key
   *
   * @return void
   */
  private function loadLibraries(LoadedComponents $loaded, ?string $locale, bool $includeDisabled, array $ancestors): void
  {
    $placed = $loaded->placedLibraries();
    if ([] === $placed)
    {
      return;
    }
    LibraryRepository::of($this->entityManager)->loadTranslates(array_values(array_merge(...array_values($placed))));
    [$libraries, $translationAncestors] = $this->librariesToLoad($loaded, $placed, $locale, $ancestors);
    if ([] === $libraries)
    {
      return;
    }
    $translations = array_values(array_map(static fn (array $library): ComponentsInterface => $library['translation'], $libraries));
    $trees = $this->loadOwners($translations, [ComponentsInterface::DEFAULT_AREA], $locale, $includeDisabled, $translationAncestors);
    foreach ($libraries as $library)
    {
      $translation = $library['translation'];
      $name = $translation instanceof LibraryTranslateInterface ? $translation->getName() : null;
      $tree = $trees[self::ownerKey($translation)][ComponentsInterface::DEFAULT_AREA] ?? null;
      $loaded->setLibrary($library['library'], $name, $tree->blocks ?? []);
    }
  }

  /**
   * librariesToLoad
   * The libraries to load with their translation, and the libraries containing each translation; the placements of a
   * library in itself are skipped.
   *
   * @param LoadedComponents                               $loaded
   * @param array<string, array<string, LibraryInterface>> $placed    libraries by owner key
   * @param string|null                                    $locale
   * @param array<string, list<string>>                    $ancestors libraries containing each owner, by owner key
   *
   * @return array{0: array<string, array{library: LibraryInterface, translation: ComponentsInterface}>, 1: array<string, list<string>>}
   */
  private function librariesToLoad(LoadedComponents $loaded, array $placed, ?string $locale, array $ancestors): array
  {
    $libraries = [];
    $translationAncestors = [];
    foreach ($placed as $ownerKey => $ownerLibraries)
    {
      $ownerAncestors = $ancestors[$ownerKey] ?? [];
      foreach ($ownerLibraries as $id => $library)
      {
        if (\in_array($id, $ownerAncestors, true))
        {
          $this->logger?->warning('Content block: the library {keyname} is placed in itself, it is ignored there.', ['keyname' => $library->getKeyname()]);
          $loaded->skip($ownerKey, $id);

          continue;
        }
        $translation = $library instanceof TranslateMasterInterface ? self::translation($library, $locale) : null;
        if (null !== $translation)
        {
          $libraries[$id] = ['library' => $library, 'translation' => $translation];
          $translationKey = self::ownerKey($translation);
          $translationAncestors[$translationKey] = array_values(array_unique([...$translationAncestors[$translationKey] ?? [], ...$ownerAncestors, $id]));
        }
      }
    }

    return [$libraries, $translationAncestors];
  }
}
