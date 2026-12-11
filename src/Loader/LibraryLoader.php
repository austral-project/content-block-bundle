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

use Austral\ContentBlockBundle\Domain\DomainProviderInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryTranslateInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\NavigationInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\NavigationTranslateInterface;
use Austral\ContentBlockBundle\Repository\LibraryRepository;
use Austral\ContentBlockBundle\Repository\NavigationRepository;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\ContentBlockBundle\Tree\TreeBuilder;
use Austral\Contracts\Domain\FilterByDomainInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Austral Library Loader.
 *
 * The libraries and navigations called by their keyname from a layout (austral_library, austral_navigation), loaded
 * on demand: only the ones a page calls. The one of the current domain is chosen (DomainProviderInterface: bridge of
 * domain-bundle), then the one shared by every domain, then the one without domain; then its translation in the
 * language of the render (the referent one without it). A library called from a layout does not need to be
 * accessibleInContent (that flag is for the libraries placed in the content).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class LibraryLoader
{
  /**
   * LibraryLoader constructor
   *
   * @param EntityManagerInterface  $entityManager
   * @param ComponentLoader         $componentLoader
   * @param TreeBuilder             $treeBuilder
   * @param DomainProviderInterface $domainProvider
   */
  public function __construct(
    private readonly EntityManagerInterface $entityManager,
    private readonly ComponentLoader $componentLoader,
    private readonly TreeBuilder $treeBuilder,
    private readonly DomainProviderInterface $domainProvider,
  ) {
  }

  /**
   * findLibrary
   *
   * @param string $keyname
   *
   * @return LibraryInterface|null
   */
  public function findLibrary(string $keyname): ?LibraryInterface
  {
    $library = $this->choose(LibraryRepository::of($this->entityManager)->findByKeynameWithTranslates($keyname));

    return $library instanceof LibraryInterface ? $library : null;
  }

  /**
   * findNavigation
   *
   * @param string $keyname
   *
   * @return NavigationInterface|null
   */
  public function findNavigation(string $keyname): ?NavigationInterface
  {
    $navigation = $this->choose(NavigationRepository::of($this->entityManager)->findByKeynameWithTranslates($keyname));

    return $navigation instanceof NavigationInterface ? $navigation : null;
  }

  /**
   * library
   * The block of a library and its content, null when it does not exist or has no enabled translation.
   *
   * @param string      $keyname
   * @param string|null $locale
   *
   * @return Block|null
   */
  public function library(string $keyname, ?string $locale = null): ?Block
  {
    $library = $this->findLibrary($keyname);
    $translation = $library instanceof TranslateMasterInterface ? ComponentLoader::translation($library, $locale) : null;
    if (null === $library || null === $translation)
    {
      return null;
    }
    $tree = $this->componentLoader->loadLibraryContent($translation, $locale, $library->getId());

    return $this->treeBuilder->libraryBlock($library, $translation instanceof LibraryTranslateInterface ? $translation->getName() : null, $tree->blocks);
  }

  /**
   * navigation
   * The block of a navigation and its content, null when it does not exist or has no enabled translation.
   *
   * @param string      $keyname
   * @param string|null $locale
   *
   * @return Block|null
   */
  public function navigation(string $keyname, ?string $locale = null): ?Block
  {
    $navigation = $this->findNavigation($keyname);
    $translation = $navigation instanceof TranslateMasterInterface ? ComponentLoader::translation($navigation, $locale) : null;
    if (null === $navigation || null === $translation)
    {
      return null;
    }
    $tree = $this->componentLoader->loadLibraryContent($translation, $locale);

    return $this->treeBuilder->navigationBlock($navigation, $translation instanceof NavigationTranslateInterface ? $translation->getName() : null, $tree->blocks);
  }

  /**
   * choose
   * The library or navigation of the domain: the domains of the DomainProviderInterface in their order, then the one
   * without domain. Without filter by domain: the one without domain, then the first one.
   *
   * @param list<object> $candidates the libraries or navigations with the same keyname
   *
   * @return object|null
   */
  private function choose(array $candidates): ?object
  {
    $byDomain = [];
    foreach ($candidates as $candidate)
    {
      $domainId = $candidate instanceof FilterByDomainInterface ? $candidate->getDomainId() : null;
      $byDomain[$domainId ?? ''] ??= $candidate;
    }
    $domainIds = $this->domainProvider->getDomainIds();
    if (null === $domainIds)
    {
      return $byDomain[''] ?? $candidates[0] ?? null;
    }
    foreach ([...$domainIds, ''] as $domainId)
    {
      if (isset($byDomain[$domainId]))
      {
        return $byDomain[$domainId];
      }
    }

    return null;
  }
}
