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

namespace Austral\ContentBlockBundle\Tests\Bridge\Mcp\Schema;

use Austral\ContentBlockBundle\Bridge\Mcp\Schema\ValueSchemaFactory;
use Austral\ContentBlockBundle\Field\FieldTypeRegistry;
use Austral\ContentBlockBundle\Tests\Bridge\Mcp\McpTestCase;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The JSON Schema of the value of each field type, read from the form of the value (FieldSchemaFactory of mcp-bundle),
 * and the own format of the images, files, objects, internal links, lists and groups.
 */
final class ValueSchemaFactoryTest extends McpTestCase
{
  /**
   * The schema of the types whose form has one input: the input, flattened.
   *
   * @return iterable<string, array{string, array<string, mixed>, array<string, mixed>}>
   */
  public static function flattened(): iterable
  {
    yield 'text' => ['text', [], ['type' => ['string', 'null']]];
    yield 'textarea' => ['textarea', [], ['type' => ['string', 'null']]];
    yield 'email' => ['email', [], ['type' => ['string', 'null']]];
    yield 'url' => ['url', [], ['type' => ['string', 'null']]];
    yield 'embed' => ['embed', [], ['type' => ['string', 'null']]];
    yield 'video' => ['video', [], ['type' => ['string', 'null']]];
    yield 'color' => ['color', [], ['type' => ['string', 'null']]];
    yield 'phone' => ['phone', [], ['type' => ['string', 'null']]];
    yield 'number' => ['number', ['min' => 1], ['type' => ['number', 'null']]];
    yield 'switch' => ['switch', [], ['type' => ['boolean', 'null']]];
    yield 'date' => ['date', [], ['type' => ['string', 'null']]];
    yield 'time' => ['time', [], ['type' => ['string', 'null']]];
    yield 'datetime' => ['datetime', [], ['type' => ['string', 'null']]];
    yield 'title with one tag' => ['title', ['tags' => ['h2']], ['type' => ['string', 'null']]];
    yield 'choice' => ['choice', ['choices' => ['a' => 'A', 'b' => 'B']], ['type' => ['string', 'null'], 'enum' => ['a', 'b', null]]];
  }

  /**
   * testAFormWithOneInput
   *
   * @param string               $type
   * @param array<string, mixed> $options
   * @param array<string, mixed> $expected part of the schema
   *
   * @return void
   */
  #[DataProvider('flattened')]
  public function testAFormWithOneInput(string $type, array $options, array $expected): void
  {
    $schema = $this->schema($type, $options);

    self::assertSame($expected, array_intersect_key($schema, $expected));
    self::assertSame(ucfirst($type), $schema['title'], 'The name of the field.');
  }

  public function testAFormWithSeveralInputs(): void
  {
    $title = $this->schema('title', ['tags' => ['h2', 'h3']]);
    self::assertSame('object', $title['type']);
    self::assertSame(['tag', 'content'], array_keys($title['properties']));
    self::assertSame(['h2', 'h3', null], $title['properties']['tag']['enum']);
    self::assertFalse($title['additionalProperties']);
    self::assertSame(['type', 'properties', 'additionalProperties', 'title'], array_keys($title));

    $code = $this->schema('code', ['languages' => ['php', 'twig']]);
    self::assertSame(['language', 'content'], array_keys($code['properties']));
    self::assertSame(['address_street', 'address_complement', 'address_postcode', 'address_city', 'address_country', 'address_latitude', 'address_longitude'], array_keys($this->schema('address')['properties']));
    self::assertCount(2, $this->schema('period')['properties'], 'The start and the end of a period.');
  }

  public function testTheHtmlOfAWysiwyg(): void
  {
    $schema = $this->schema('wysiwyg');

    self::assertSame(['string', 'null'], $schema['type']);
    self::assertSame('text/html', $schema['contentMediaType']);
    self::assertStringContainsString('paragraphs, lists, links and inline formatting', (string) $schema['description'], 'The tags kept.');
    self::assertStringContainsString('#INTERNAL_LINK_<Class>:<id>#', (string) $schema['description']);
  }

  public function testAnImageAndAFile(): void
  {
    $image = $this->schema('image');
    self::assertSame(['object', 'null'], $image['type'], 'null removes it.');
    self::assertSame(['url'], $image['required'], 'The URL read keeps the image: its alternative text can change alone.');
    self::assertSame(['string', 'null'], $image['properties']['alt']['type'], 'null while the URL is the one read.');
    self::assertStringContainsString('required for a new image', (string) $image['properties']['alt']['description']);
    self::assertStringContainsString('the one read keeps the file', (string) $image['properties']['url']['description']);
    self::assertSame(1, $image['properties']['alt']['minLength']);
    self::assertFalse($image['additionalProperties']);

    $file = $this->schema('file');
    self::assertSame(['object', 'null'], $file['type']);
    self::assertSame(['url'], $file['required']);
    self::assertSame(['url'], array_keys($file['properties']));
  }

  public function testTheObjects(): void
  {
    $object = $this->schema('object', ['entityClass' => 'WebPage']);
    self::assertSame(['string', 'null'], $object['type']);
    self::assertSame(ValueSchemaFactory::REFERENCE_PATTERN, $object['pattern']);
    self::assertArrayNotHasKey('enum', $object, 'No list of the objects.');

    self::assertStringContainsString('Class: WebPage.', (string) $object['description'], 'The class of the objects of the field.');
    $objects = $this->schema('objects', ['max' => 3]);
    self::assertSame('array', $objects['type']);
    self::assertStringStartsWith('Objects as', (string) $objects['description']);
    self::assertSame(['type' => 'string', 'pattern' => ValueSchemaFactory::REFERENCE_PATTERN], $objects['items']);
    self::assertSame(3, $objects['maxItems']);
    self::assertArrayNotHasKey('maxItems', $this->schema('objects'));
  }

  public function testTheLinkOfAButton(): void
  {
    $button = $this->schema('button');

    self::assertSame('object', $button['type']);
    foreach (['content', 'linkType', 'title', 'linkUrl', 'linkPhone', 'linkEmail', 'anchor', 'target', 'linkEntityKey', 'file'] as $name)
    {
      self::assertArrayHasKey($name, $button['properties'], $name);
    }
    self::assertArrayNotHasKey('fileReelname', $button['properties'], 'The name of the file is not exposed.');
    self::assertSame(['internal', 'external', 'file', 'phone', 'email', null], $button['properties']['linkType']['enum']);
    self::assertSame(ValueSchemaFactory::REFERENCE_PATTERN, $button['properties']['linkEntityKey']['pattern'], 'The internal link: "<Class>:<id>".');
    self::assertSame(['url'], $button['properties']['file']['required']);
  }

  public function testTheRowsOfAListAndOfAGroup(): void
  {
    $list = $this->unsavedField('items', 'list', ['max' => 4]);
    $list->addChild($this->unsavedField('label', 'text'));
    $list->addChild($this->unsavedField('picture', 'image'));
    $schema = $this->service(ValueSchemaFactory::class)->schema($list);
    self::assertNotNull($schema);
    self::assertSame('array', $schema['type']);
    self::assertSame(4, $schema['maxItems']);
    self::assertSame(['values'], $schema['items']['required'], 'The row is given for an existing row only.');
    self::assertSame('integer', $schema['items']['properties']['row']['type']);
    self::assertSame(['label', 'picture'], array_keys($schema['items']['properties']['values']['properties']));
    self::assertSame(['url'], $schema['items']['properties']['values']['properties']['picture']['required']);
    self::assertSame(200, $this->schema('list')['maxItems'], 'The most rows of the editor.');

    $group = $this->unsavedField('box', 'group');
    $group->addChild($this->unsavedField('heading', 'title', ['tags' => ['h2']]));
    $schema = $this->service(ValueSchemaFactory::class)->schema($group);
    self::assertNotNull($schema);
    self::assertSame(1, $schema['maxItems'], 'One row.');
    self::assertSame(['heading'], array_keys($schema['items']['properties']['values']['properties']));
  }

  public function testTheBoundsOfTheOptions(): void
  {
    $number = $this->schema('number', ['min' => 1, 'max' => 10, 'step' => 0.5]);
    self::assertSame([1, 10, 0.5], [$number['minimum'], $number['maximum'], $number['multipleOf']]);
    self::assertSame(2, $this->schema('list', ['min' => 2])['minItems']);
  }

  public function testTheTextsOfTheAdministratorsAreBounded(): void
  {
    $schema = $this->service(ValueSchemaFactory::class)->schema($this->unsavedField('long', 'text')->setName(str_repeat('a', 800)));
    self::assertNotNull($schema);

    self::assertSame(ValueSchemaFactory::TEXT_MAX_LENGTH, mb_strlen((string) $schema['title']));
    self::assertStringEndsWith('…', (string) $schema['title']);
  }

  public function testAFieldWithoutValue(): void
  {
    $schemas = $this->service(ValueSchemaFactory::class);

    self::assertNull($schemas->schema($this->unsavedField('line', 'separate')), 'A separator.');
    self::assertNull($schemas->schema($this->unsavedField('legacy', 'removed-type')), 'A type that is not registered.');
  }

  public function testEveryTypeOfTheBundleHasASchema(): void
  {
    $types = $this->service(FieldTypeRegistry::class);

    foreach ($types->getNames() as $name)
    {
      $schema = $this->service(ValueSchemaFactory::class)->schema($this->unsavedField($name, $name));
      self::assertSame($types->get($name)->hasValue(), null !== $schema, $name);
    }
  }

  /**
   * schema
   *
   * @param string               $type
   * @param array<string, mixed> $options
   *
   * @return array<string, mixed>
   */
  private function schema(string $type, array $options = []): array
  {
    $schema = $this->service(ValueSchemaFactory::class)->schema($this->unsavedField($type, $type, $options));
    self::assertNotNull($schema, $type);

    return self::json($schema);
  }

  /**
   * unsavedField
   * A field that is not saved.
   *
   * @param string               $keyname
   * @param string               $type
   * @param array<string, mixed> $options
   *
   * @return EditorComponentType
   */
  private function unsavedField(string $keyname, string $type, array $options = []): EditorComponentType
  {
    $field = new EditorComponentType();
    $field->setKeyname($keyname)->setName(ucfirst($keyname))->setType($type)->setOptions($options);

    return $field;
  }
}
