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

namespace Austral\ContentBlockBundle\Tests\Loader;

use Austral\ContentBlockBundle\Bridge\Domain\DomainProvider;
use Austral\ContentBlockBundle\Domain\DomainProviderInterface;
use Austral\ContentBlockBundle\Domain\NoDomainProvider;
use Austral\ContentBlockBundle\Loader\LibraryLoader;
use Austral\ContentBlockBundle\Tests\Fixtures\EngineKit;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Navigation;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\NavigationTranslate;
use Austral\DomainBundle\Entity\Interfaces\DomainInterface;
use Austral\DomainBundle\Services\DomainsManagement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The libraries and the navigations by keyname: the one of the current domain, then the one for all domains, then
 * the one without domain; without domain-bundle, the one without domain.
 */
#[CoversClass(LibraryLoader::class)]
#[CoversClass(NoDomainProvider::class)]
#[CoversClass(DomainProvider::class)]
final class LibraryLoaderTest extends TestCase
{
  /**
   * testWithoutDomainBundle
   *
   * @return void
   */
  public function testWithoutDomainBundle(): void
  {
    $engine = new EngineKit();
    $this->libraries($engine, ['d1', null, 'for-all-domains']);

    self::assertNull(new NoDomainProvider()->getDomainIds());
    self::assertNull(self::domainId($engine->libraryLoader->findLibrary('contact')), 'The one without domain.');
    self::assertNull($engine->libraryLoader->findLibrary('unknown'));
    self::assertSame('main', $engine->libraryLoader->findNavigation('main')?->getKeyname());
    self::assertNull($engine->libraryLoader->findNavigation('contact'));

    $onlyDomains = new EngineKit();
    $this->libraries($onlyDomains, ['d2', 'd1']);
    self::assertNotNull($onlyDomains->libraryLoader->findLibrary('contact'), 'Without domain-bundle: the first one.');
  }

  /**
   * testTheLibraryOfTheCurrentDomain
   *
   * @return void
   */
  public function testTheLibraryOfTheCurrentDomain(): void
  {
    $current = self::domains(['d1', DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS]);
    $engine = new EngineKit(domainProvider: $current);
    $this->libraries($engine, [null, 'for-all-domains', 'd1', 'd2']);
    self::assertSame('d1', self::domainId($engine->libraryLoader->findLibrary('contact')));

    $engine = new EngineKit(domainProvider: $current);
    $this->libraries($engine, ['d2', null, 'for-all-domains']);
    self::assertSame('for-all-domains', self::domainId($engine->libraryLoader->findLibrary('contact')));

    $engine = new EngineKit(domainProvider: $current);
    $this->libraries($engine, ['d2', null]);
    self::assertNull(self::domainId($engine->libraryLoader->findLibrary('contact')), 'The one without domain.');

    $engine = new EngineKit(domainProvider: $current);
    $this->libraries($engine, ['d2']);
    self::assertNull($engine->libraryLoader->findLibrary('contact'), 'Only on another domain.');
    self::assertSame('', $engine->renderer->renderLibrary('contact'));
  }

  /**
   * testTheContentInTheLanguage
   *
   * @return void
   */
  public function testTheContentInTheLanguage(): void
  {
    $engine = new EngineKit();
    $this->libraries($engine, [null]);

    self::assertSame('Contact fr', $engine->libraryLoader->library('contact', 'fr')?->name);
    self::assertSame('Contact en', $engine->libraryLoader->library('contact', 'en')?->name);
    self::assertSame('Contact fr', $engine->libraryLoader->library('contact', 'de')?->name, 'The referent translation.');
    self::assertSame('Main fr', $engine->libraryLoader->navigation('main', 'de')?->name);
    $navigation = $engine->libraryLoader->navigation('main');
    self::assertNotNull($navigation);
    self::assertTrue($navigation->isNavigation());
    self::assertFalse($navigation->isDynamic(), 'The tree of a navigation can be cached.');
    self::assertFalse($navigation->isRenderCacheable(), 'Never its HTML (current link).');
    self::assertNull($engine->libraryLoader->library('unknown'));
    self::assertNull($engine->libraryLoader->navigation('unknown'));

    // A disabled translation: no content in this language
    $engine->kit->connection->executeStatement("UPDATE austral_content_block_library_translate SET is_enabled = 0 WHERE language = 'en'");
    $engine->kit->doctrine->clear();
    self::assertNull($engine->libraryLoader->library('contact', 'en'));
  }

  /**
   * testTheDomainsOfDomainBundle
   *
   * @return void
   */
  public function testTheDomainsOfDomainBundle(): void
  {
    $management = $this->createStub(DomainsManagement::class);
    $management->method('getCurrentDomain')->willReturn(null);

    self::assertSame([DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS], new DomainProvider($management)->getDomainIds(), 'No current domain: for all domains.');
  }

  /**
   * testTheDomainOfALanguageUsesTheLibrariesOfItsSite
   * The domain of the language, its site, "master" when the site is the main one, every domain.
   *
   * @return void
   */
  public function testTheDomainOfALanguageUsesTheLibrariesOfItsSite(): void
  {
    $main = $this->domain('main');
    $other = $this->domain('other');
    $all = DomainsManagement::DOMAIN_ID_FOR_ALL_DOMAINS;

    foreach ([
      [$main, ['main', 'master', $all]],
      [$this->domain('english', $main), ['english', 'main', 'master', $all]],
      [$other, ['other', $all]],
      [$this->domain('italian', $other), ['italian', 'other', $all]],
    ] as [$current, $expected])
    {
      $management = $this->createStub(DomainsManagement::class);
      $management->method('getCurrentDomain')->willReturn($current);
      $management->method('getDomainMaster')->willReturn($main);
      $management->method('getDomainById')->willReturnMap([[$current->getId(), $current]]);
      $provider = new DomainProvider($management);
      self::assertSame($expected, $provider->getDomainIds());

      $owner = new Library();
      self::assertNull($provider->getOwnerDomainIds($owner), 'An owner without domain: every library.');
      $owner->setDomainId($current->getId());
      self::assertSame($expected, $provider->getOwnerDomainIds($owner));
    }
  }

  /**
   * domain
   *
   * @param string                       $id
   * @param DomainInterface<object>|null $master the site of the domain of a language
   *
   * @return DomainInterface<object>
   */
  private function domain(string $id, ?DomainInterface $master = null): DomainInterface
  {
    $domain = $this->createStub(DomainInterface::class);
    $domain->method('getId')->willReturn($id);
    $domain->method('getIsTranslate')->willReturn(null !== $master);
    $domain->method('getMaster')->willReturn($master);

    return $domain;
  }

  /**
   * libraries
   * A library "contact" and a navigation "main" by domain, with a french (referent) and an english translation.
   *
   * @param EngineKit               $engine
   * @param array<int, string|null> $domains
   *
   * @return void
   */
  private function libraries(EngineKit $engine, array $domains): void
  {
    foreach ($domains as $domainId)
    {
      foreach ([new Library(), new Navigation()] as $master)
      {
        $keyname = $master instanceof Library ? 'contact' : 'main';
        $master->setKeyname($keyname);
        $master->setDomainId($domainId);
        $engine->kit->doctrine->persist($master);
        foreach (['fr', 'en'] as $language)
        {
          $translate = $master instanceof Library ? new LibraryTranslate() : new NavigationTranslate();
          $translate->setMaster($master);
          $translate->setLanguage($language);
          $translate->setIsReferent('fr' === $language);
          $translate->setName(ucfirst($keyname)." {$language}");
          $master->addTranslates($translate);
          $engine->kit->doctrine->persist($translate);
        }
      }
    }
    $engine->kit->save();
  }

  /**
   * domainId
   *
   * @param object|null $library
   *
   * @return string|null
   */
  private static function domainId(?object $library): ?string
  {
    self::assertInstanceOf(Library::class, $library);

    return $library->getDomainId();
  }

  /**
   * domains
   *
   * @param array<int, string>|null $domainIds
   *
   * @return DomainProviderInterface
   */
  private static function domains(?array $domainIds): DomainProviderInterface
  {
    return new class($domainIds) implements DomainProviderInterface {
      /**
       * constructor
       *
       * @param array<int, string>|null $domainIds
       */
      public function __construct(private readonly ?array $domainIds)
      {
      }

      /**
       * {@inheritDoc}
       */
      public function getDomainIds(): ?array
      {
        return $this->domainIds;
      }
    };
  }
}
