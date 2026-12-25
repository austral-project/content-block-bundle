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

namespace Austral\ContentBlockBundle\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The messages of the constraints (domain validators): the same keys in English and in French, the keys used by the
 * code present. "errors.required" is a message of form-bundle.
 */
#[CoversNothing]
final class TranslationsTest extends TestCase
{
  private const string TRANSLATIONS = __DIR__.'/../translations';

  /**
   * The same keys in the files of every language.
   *
   * @return void
   */
  public function testTheSameKeysInEveryLanguage(): void
  {
    self::assertSame(array_keys($this->messages('en')), array_keys($this->messages('fr')));
  }

  /**
   * The keys given to the constraints, the violations and the form errors of src/.
   *
   * @return iterable<string, array{string}>
   */
  public static function usedKeys(): iterable
  {
    foreach ([
      'content_block.editor_component.errors.keyname',
      'content_block.editor_component.errors.template',
      'content_block.editor_component.errors.variant_keyname',
      'content_block.editor_component.errors.field_type',
      'content_block.editor_component.errors.field_keyname',
      'content_block.editor_component.errors.field_keyname_unique',
      'content_block.library.errors.keyname_unique',
    ] as $key)
    {
      yield $key => [$key];
    }
  }

  /**
   * A key used by the code has a text in every language.
   *
   * @param string $key
   *
   * @return void
   */
  #[DataProvider('usedKeys')]
  public function testTheKeysUsedByTheCode(string $key): void
  {
    foreach (['en', 'fr'] as $language)
    {
      self::assertNotSame('', trim($this->messages($language)[$key] ?? ''), "{$key} in validators.{$language}");
    }
  }

  /**
   * The filter "isContainer" of the components takes its label from the name of the property.
   *
   * @return void
   */
  public function testTheFilterOfTheContainersHasALabel(): void
  {
    foreach (['en', 'fr'] as $language)
    {
      $values = Yaml::parseFile(self::TRANSLATIONS."/austral.{$language}.yaml");
      self::assertNotSame('', $values['fields']['isContainer']['entitled'] ?? '', $language);
    }
  }

  /**
   * The parameters given by the code are in the text.
   *
   * @return iterable<string, array{string, list<string>}>
   */
  public static function parameters(): iterable
  {
    yield 'content_block.editor_component.errors.field_keyname' => ['content_block.editor_component.errors.field_keyname', ['%keyname%']];
    yield 'content_block.editor_component.errors.field_keyname_unique' => ['content_block.editor_component.errors.field_keyname_unique', ['%keyname%']];
    yield 'content_block.library.errors.keyname_unique' => ['content_block.library.errors.keyname_unique', ['%keyname%']];
  }

  /**
   * A parameter lost in a translation would hide the value from the visitor.
   *
   * @param string       $key
   * @param list<string> $parameters
   *
   * @return void
   */
  #[DataProvider('parameters')]
  public function testTheParametersAreInEveryLanguage(string $key, array $parameters): void
  {
    foreach (['en', 'fr'] as $language)
    {
      foreach ($parameters as $parameter)
      {
        self::assertStringContainsString($parameter, $this->messages($language)[$key] ?? '', "{$key} in validators.{$language}");
      }
    }
  }

  /**
   * The messages of a language by key, sorted by key.
   *
   * @param string $language
   *
   * @return array<string, string>
   */
  private function messages(string $language): array
  {
    $file = self::TRANSLATIONS."/validators.{$language}.yaml";
    self::assertFileExists($file);
    $values = Yaml::parseFile($file);
    self::assertIsArray($values);
    $messages = $this->flatten($values);
    ksort($messages);

    return $messages;
  }

  /**
   * The keys in a tree, never flat keys.
   *
   * @param array<mixed> $values
   * @param string       $prefix
   *
   * @return array<string, string>
   */
  private function flatten(array $values, string $prefix = ''): array
  {
    $messages = [];
    foreach ($values as $key => $value)
    {
      self::assertStringNotContainsString('.', (string) $key, "A flat key: {$prefix}{$key}.");
      if (\is_array($value))
      {
        $messages = [...$messages, ...$this->flatten($value, "{$prefix}{$key}.")];
      }
      else
      {
        self::assertIsString($value, "{$prefix}{$key}");
        $messages["{$prefix}{$key}"] = $value;
      }
    }

    return $messages;
  }
}
