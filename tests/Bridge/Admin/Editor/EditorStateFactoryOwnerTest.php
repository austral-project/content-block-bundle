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

namespace Austral\ContentBlockBundle\Tests\Bridge\Admin\Editor;

use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorStateFactory;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The owner of the blocks of a translated object (Library, Navigation): its translation in the language of the form,
 * created when it is missing.
 */
#[CoversClass(EditorStateFactory::class)]
final class EditorStateFactoryOwnerTest extends TestCase
{
  /**
   * testANewObjectGetsATranslationInTheLanguageOfTheForm
   *
   * @return void
   */
  public function testANewObjectGetsATranslationInTheLanguageOfTheForm(): void
  {
    $library = new Library();
    $library->setCurrentLanguage('fr');

    $owner = EditorStateFactory::owner($library);

    self::assertInstanceOf(LibraryTranslate::class, $owner);
    self::assertSame('fr', $owner->getLanguage());
    self::assertTrue($owner->getIsReferent(), 'The first translation is the referent one.');
    self::assertTrue($library->getTranslates()->contains($owner), 'Saved with the master (cascade persist).');
    self::assertSame($owner, EditorStateFactory::owner($library), 'The same translation on the next call.');
    self::assertSame($owner, EditorStateFactory::owner($library, EditorStateFactory::OWNER_TRANSLATION));
  }

  /**
   * testTheExistingTranslationIsKept
   *
   * @return void
   */
  public function testTheExistingTranslationIsKept(): void
  {
    $library = new Library();
    $library->setCurrentLanguage('fr');
    $translation = $library->createNewTranslateByLanguage();

    self::assertSame($translation, EditorStateFactory::owner($library));
    self::assertCount(1, $library->getTranslates());
  }

  /**
   * testTheObjectModeDoesNotCreateATranslation
   *
   * @return void
   */
  public function testTheObjectModeDoesNotCreateATranslation(): void
  {
    $library = new Library();
    $library->setCurrentLanguage('fr');

    self::assertNull(EditorStateFactory::owner($library, EditorStateFactory::OWNER_OBJECT));
    self::assertCount(0, $library->getTranslates());
  }
}
