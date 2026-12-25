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

namespace Austral\ContentBlockBundle\Tests\Bridge\Admin\Functional;

use Austral\ContentBlockBundle\Bridge\Domain\ContentBlockVariantProvider;
use Austral\ContentBlockBundle\Domain\OwnerDomainsInterface;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\AdminKernel;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Domain\Domain;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Navigation;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\NavigationTranslate;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The modules of the libraries and the navigations with domain-bundle: a list by domain without configuration, a
 * keyname by domain, and the libraries of the domain in the editor of the blocks.
 */
#[CoversClass(ContentBlockVariantProvider::class)]
#[CoversClass(OwnerDomainsInterface::class)]
final class DomainModulesTest extends AdminTestCase
{
  /**
   * {@inheritDoc}
   *
   * @param array<string, mixed> $options
   */
  protected static function createKernel(array $options = []): KernelInterface
  {
    return new AdminKernel('test', false, true);
  }

  /**
   * testAListByDomain
   *
   * @return void
   */
  public function testAListByDomain(): void
  {
    $main = $this->domain('main', true);
    $other = $this->domain('other', true, 1);
    $this->navigation('header-of-main', $main->getId(), 'Header');
    $this->navigation('header-of-other', $other->getId(), 'Header');
    $this->save();
    $this->login('root');

    foreach (['navigation', 'content-block/library'] as $path)
    {
      $response = $this->request('GET', "/austral-admin/{$path}");
      self::assertSame(200, $response->getStatusCode(), $path);
      $urls = [];
      foreach (self::html($response)->querySelectorAll("main a[href^=\"/austral-admin/{$path}/\"]") as $link)
      {
        $urls[] = $link->getAttribute('href');
      }
      self::assertSame(["/austral-admin/{$path}/main", "/austral-admin/{$path}/other", "/austral-admin/{$path}/for-all-domains"], array_values(array_unique($urls)));
    }
    $list = (string) $this->request('GET', '/austral-admin/navigation/other')->getContent();
    self::assertStringContainsString('header-of-other', $list);
    self::assertStringNotContainsString('header-of-main', $list);
  }

  /**
   * testAKeynameByDomain
   * The keyname of another domain is accepted, the one of the domain of the list is refused with a message.
   *
   * @return void
   */
  public function testAKeynameByDomain(): void
  {
    $main = $this->domain('main', true);
    $other = $this->domain('other', true, 1);
    $this->navigation('header', $main->getId(), 'Header');
    $this->save();
    $this->login('root');

    $response = $this->create('/austral-admin/navigation/main/new', 'Header');
    self::assertSame(422, $response->getStatusCode());
    self::assertStringContainsString('The keyname "header" is already used on this domain.', html_entity_decode((string) $response->getContent()));

    self::assertSame(302, $this->create('/austral-admin/navigation/other/new', 'header')->getStatusCode());
    $domainIds = array_map(static fn (Navigation $navigation): ?string => $navigation->getDomainId(), $this->doctrine()->getRepository(Navigation::class)->findBy(['keyname' => 'header']));
    self::assertEqualsCanonicalizing([$main->getId(), $other->getId()], $domainIds);
  }

  /**
   * testTheEditorOffersTheLibrariesOfTheDomain
   * The libraries of the domain of the owner (and of its site for the domain of a language), of every domain and
   * without domain; the library of another domain already placed is kept.
   *
   * @return void
   */
  public function testTheEditorOffersTheLibrariesOfTheDomain(): void
  {
    $main = $this->domain('main', true);
    $other = $this->domain('other', true, 1);
    $english = $this->domain('english', false, 2, $main);
    $this->editorComponent('section', true);
    $libraries = [];
    foreach (['main' => $main->getId(), 'other' => $other->getId(), 'placed' => $other->getId(), 'english' => $english->getId(), 'all' => 'for-all-domains', 'none' => 'none'] as $name => $domainId)
    {
      $libraries[$name] = $this->library($name, $domainId)->getId();
    }
    $navigation = $this->navigation('header', $main->getId(), 'Header');
    $translated = $this->navigation('header', $english->getId(), 'Header');
    $placed = new Component();
    $placed->setLibrary($this->doctrine()->find(Library::class, $libraries['placed']));
    $translation = $navigation->getTranslates()->first();
    self::assertInstanceOf(NavigationTranslate::class, $translation);
    $translation->addComponent('master', $placed);
    $this->doctrine()->persist($placed);
    $this->save();
    // Attached to the main domain by domain-bundle when they are saved
    $this->doctrine()->getConnection()->update('austral_content_block_library', ['domain_id' => null], ['domain_id' => 'none']);
    $this->login('root');

    self::assertSame(['all', 'main', 'none', 'placed'], $this->offered("/austral-admin/navigation/main/{$navigation->getId()}/edit", $libraries));
    self::assertSame(['all', 'english', 'main', 'none'], $this->offered("/austral-admin/navigation/english/{$translated->getId()}/edit", $libraries));
  }

  /**
   * offered
   * The names of the libraries of the panel "add" of an editor, sorted.
   *
   * @param string                $url
   * @param array<string, string> $libraries ids by name
   *
   * @return list<string>
   */
  private function offered(string $url, array $libraries): array
  {
    $response = $this->request('GET', $url);
    self::assertSame(200, $response->getStatusCode());
    $html = self::html($response);
    $names = array_keys(array_filter($libraries, static fn (string $id): bool => null !== $html->querySelector("[data-content-block-candidate=\"lib:{$id}\"]")));
    sort($names);

    return $names;
  }

  /**
   * create
   *
   * @param string $url
   * @param string $keyname
   *
   * @return Response
   */
  private function create(string $url, string $keyname): Response
  {
    $form = self::html($this->request('GET', $url))->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    $values = array_map(static fn (array $value): array => [$value[0], match ($value[0])
    {
      'form[name]' => 'Header',
      'form[keyname]' => $keyname,
      default => $value[1],
    }], self::formValues($form));

    return $this->request('POST', $url, self::parameters([...$values, ['_save', '']]));
  }

  /**
   * domain
   *
   * @param string      $keyname
   * @param bool        $isMaster
   * @param int         $position
   * @param Domain|null $site     the site of the domain of a language
   *
   * @return Domain
   */
  private function domain(string $keyname, bool $isMaster, int $position = 0, ?Domain $site = null): Domain
  {
    $domain = new Domain();
    $domain->setName(ucfirst($keyname))->setKeyname($keyname)->setDomain("{$keyname}.test")->setIsMaster($isMaster)->setIsEnabled(true);
    $domain->setPosition($position);
    if (null !== $site)
    {
      $domain->setIsTranslate(true)->setLanguage('en')->setMaster($site);
    }
    $this->doctrine()->persist($domain);
    $this->doctrine()->flush();

    return $domain;
  }

  /**
   * navigation
   *
   * @param string $keyname
   * @param string $domainId
   * @param string $name
   *
   * @return Navigation
   */
  private function navigation(string $keyname, string $domainId, string $name): Navigation
  {
    $navigation = new Navigation();
    $navigation->setKeyname($keyname)->setDomainId($domainId);
    $translation = new NavigationTranslate();
    $translation->setMaster($navigation);
    $translation->setLanguage('en')->setIsReferent(true);
    $translation->setName($name);
    $navigation->addTranslates($translation);
    $this->doctrine()->persist($navigation);
    $this->doctrine()->persist($translation);

    return $navigation;
  }

  /**
   * library
   *
   * @param string $name
   * @param string $domainId
   *
   * @return Library
   */
  private function library(string $name, string $domainId): Library
  {
    $library = new Library();
    $library->setKeyname($name)->setAccessibleInContent(true)->setDomainId($domainId);
    $translation = new LibraryTranslate();
    $translation->setMaster($library);
    $translation->setLanguage('en')->setIsReferent(true);
    $translation->setName($name);
    $library->addTranslates($translation);
    $this->doctrine()->persist($library);
    $this->doctrine()->persist($translation);

    return $library;
  }
}
