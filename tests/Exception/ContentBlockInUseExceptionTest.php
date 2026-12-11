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

namespace Austral\ContentBlockBundle\Tests\Exception;

use Austral\ContentBlockBundle\Exception\ContentBlockInUseException;
use Austral\ContentBlockBundle\Exception\EditorComponentInUseException;
use Austral\ContentBlockBundle\Exception\LibraryInUseException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The exceptions of an EditorComponent or a Library that cannot be deleted because blocks use it.
 */
#[CoversClass(ContentBlockInUseException::class)]
#[CoversClass(EditorComponentInUseException::class)]
#[CoversClass(LibraryInUseException::class)]
final class ContentBlockInUseExceptionTest extends TestCase
{
  /**
   * @return iterable<string, array{ContentBlockInUseException, string, string}>
   */
  public static function exceptions(): iterable
  {
    yield 'EditorComponent' => [new EditorComponentInUseException('Text', 2), 'content_block.errors.editor_component_in_use', 'The component "Text" cannot be deleted: it is used by 2 block(s).'];
    yield 'Library' => [new LibraryInUseException('contact', 2), 'content_block.errors.library_in_use', 'The library "contact" cannot be deleted: it is placed in 2 block(s).'];
  }

  /**
   * testTheExceptionsShareTheirBehaviour
   *
   * @param ContentBlockInUseException $exception
   * @param string                     $messageKey
   * @param string                     $message
   *
   * @return void
   */
  #[DataProvider('exceptions')]
  public function testTheExceptionsShareTheirBehaviour(ContentBlockInUseException $exception, string $messageKey, string $message): void
  {
    self::assertInstanceOf(\DomainException::class, $exception);
    self::assertSame(2, $exception->getCount());
    self::assertSame($messageKey, $exception->getMessageKey());
    self::assertSame($message, $exception->getMessage());

    $translator = $this->createMock(TranslatorInterface::class);
    $translator->expects(self::once())
      ->method('trans')
      ->with($messageKey, ['%name%' => $exception->getName(), '%count%' => 2], 'austral', 'fr')
      ->willReturn('Traduit');
    self::assertSame('Traduit', $exception->trans($translator, 'fr'));

    foreach (['en', 'fr'] as $locale)
    {
      $translations = Yaml::parseFile(\dirname(__DIR__, 2)."/translations/austral.{$locale}.yaml");
      self::assertIsArray($translations);
      $translation = $translations;
      foreach (explode('.', $messageKey) as $key)
      {
        self::assertIsArray($translation, $locale);
        $translation = $translation[$key] ?? null;
      }
      self::assertIsString($translation, $locale.' '.$messageKey);
    }
  }

  /**
   * testTheNamesOfTheConcreteExceptions
   *
   * @return void
   */
  public function testTheNamesOfTheConcreteExceptions(): void
  {
    $editorComponent = new EditorComponentInUseException('Text', 1);
    $library = new LibraryInUseException('contact', 1);

    self::assertSame('Text', $editorComponent->getName());
    self::assertSame('Text', $editorComponent->getEditorComponentName());
    self::assertSame(EditorComponentInUseException::MESSAGE_KEY, $editorComponent->getMessageKey());
    self::assertSame('contact', $library->getName());
    self::assertSame('contact', $library->getLibraryName());
    self::assertSame(LibraryInUseException::MESSAGE_KEY, $library->getMessageKey());
    self::assertTrue(new \ReflectionClass(ContentBlockInUseException::class)->isAbstract());
  }
}
