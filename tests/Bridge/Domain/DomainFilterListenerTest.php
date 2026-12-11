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

namespace Austral\ContentBlockBundle\Tests\Bridge\Domain;

use Austral\ContentBlockBundle\Bridge\Domain\DomainFilterListener;
use Austral\ContentBlockBundle\Tests\Fixtures\ContentBlockKit;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Guideline;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Navigation;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use Austral\DomainBundle\Attribute\DomainFilter;
use Austral\EntityBundle\EntityAttributes\EntitiesAttributes;
use Austral\EntityBundle\EntityAttributes\EntityAttributes;
use Austral\EntityBundle\Event\EntityMappingEvent;
use Austral\EntityBundle\Mapping\Mapping;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The libraries, the navigations and the guidelines are filtered by domain when domain-bundle is installed.
 */
#[CoversClass(DomainFilterListener::class)]
final class DomainFilterListenerTest extends TestCase
{
  /**
   * testTheLibrariesNavigationsAndGuidelinesGetTheFilterByDomain
   *
   * @return void
   */
  public function testTheLibrariesNavigationsAndGuidelinesGetTheFilterByDomain(): void
  {
    $event = $this->event([Library::class, Navigation::class, Guideline::class, LibraryTranslate::class, Component::class, Page::class]);

    new DomainFilterListener()->mapping($event);

    foreach ([Library::class, Navigation::class, Guideline::class] as $class)
    {
      $filter = $this->classAttributes($event, $class)[DomainFilter::class] ?? null;
      self::assertInstanceOf(DomainFilter::class, $filter, $class);
      self::assertTrue($filter->autoDomainId, $class);
      self::assertTrue($filter->forAllDomainEnabled, $class);
      self::assertTrue($filter->autoAttachement, $class);
      self::assertSame($class, $filter->getKeyname());
    }
    foreach ([LibraryTranslate::class, Component::class, Page::class] as $class)
    {
      self::assertArrayNotHasKey(DomainFilter::class, $this->classAttributes($event, $class), $class);
    }
  }

  /**
   * testTheFilterOfTheApplicationIsKept
   *
   * @return void
   */
  public function testTheFilterOfTheApplicationIsKept(): void
  {
    $event = $this->event([Library::class]);
    $own = new DomainFilter(autoDomainId: false);
    $own->setKeyname('own');
    $event->getEntitiesAttributes()->getEntityAttributes(Library::class)?->addClassAttribute($own);

    new DomainFilterListener()->mapping($event);

    self::assertSame($own, $this->classAttributes($event, Library::class)[DomainFilter::class] ?? null);
  }

  /**
   * testTheFilteredClasses
   *
   * @return void
   */
  public function testTheFilteredClasses(): void
  {
    self::assertTrue(DomainFilterListener::isFiltered(Library::class));
    self::assertTrue(DomainFilterListener::isFiltered(Navigation::class));
    self::assertTrue(DomainFilterListener::isFiltered(Guideline::class));
    self::assertFalse(DomainFilterListener::isFiltered(LibraryTranslate::class));
    self::assertFalse(DomainFilterListener::isFiltered(Page::class));
    self::assertFalse(DomainFilterListener::isFiltered('App\Unknown'));
  }

  /**
   * event
   * The attributes of the entities of the tests, as read by entity-bundle.
   *
   * @param list<class-string> $classes
   *
   * @return EntityMappingEvent<object>
   */
  private function event(array $classes): EntityMappingEvent
  {
    $kit = new ContentBlockKit(createSchema: false);
    $entitiesAttributes = new \ReflectionClass(EntitiesAttributes::class)->newInstanceWithoutConstructor();
    $attributes = [];
    foreach ($classes as $class)
    {
      $attributes[$class] = EntityAttributes::create($kit->doctrine->getClassMetadata($class));
    }
    new \ReflectionProperty(EntitiesAttributes::class, 'entitiesAttributes')->setValue($entitiesAttributes, $attributes);

    return new EntityMappingEvent(new \ReflectionClass(Mapping::class)->newInstanceWithoutConstructor(), $entitiesAttributes);
  }

  /**
   * classAttributes
   *
   * @param EntityMappingEvent<object> $event
   * @param class-string               $class
   *
   * @return array<string, mixed>
   */
  private function classAttributes(EntityMappingEvent $event, string $class): array
  {
    $attributes = $event->getEntitiesAttributes()->getEntityAttributes($class);
    self::assertNotNull($attributes, $class);

    return $attributes->getClassAttributes();
  }
}
