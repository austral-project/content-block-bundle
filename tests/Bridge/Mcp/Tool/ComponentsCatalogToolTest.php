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

namespace Austral\ContentBlockBundle\Tests\Bridge\Mcp\Tool;

use Austral\ContentBlockBundle\Bridge\Mcp\Schema\ValueSchemaFactory;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ComponentsCatalogTool;
use Austral\ContentBlockBundle\Tests\Bridge\Mcp\McpTestCase;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\OAuth\Scope;
use Austral\McpBundle\Tool\ToolRegistry;

/**
 * The tool content_block_components: the summary (the enabled components, the keynames of their fields, the libraries
 * that can be placed in the content), and the detail of the components asked (the JSON Schema of their values).
 */
final class ComponentsCatalogToolTest extends McpTestCase
{
  public function testTheCatalogue(): void
  {
    $section = $this->editorComponent('section', true);
    $section->setCategory('container')->setAccepts(['categories' => ['text'], 'layout' => false]);
    $text = $this->editorComponent('text');
    $text->setCategory('text')->setDescription('A paragraph and its title.')->setRestrictions([['value' => 'WebPage:all', 'condition' => 'include', 'area' => 'master']]);
    $text->setVariants(['light' => ['label' => 'Light', 'default' => false], 'dark' => ['label' => 'Dark', 'default' => true]]);
    $text->setStyleAxes(['align' => ['values' => ['left' => 'Left', 'center' => 'Center'], 'default' => 'center'], 'color' => ['values' => ['primary' => 'Primary'], 'default' => null]]);
    $this->field($text, 'title', 'title', ['tags' => ['h2', 'h3']])->setIsRequired(true);
    $this->field($text, 'body', 'wysiwyg')->setVariants(['dark']);
    $this->field($text, 'line', 'separate');
    $columns = $this->editorComponent('columns');
    $columns->setCategory('layout');
    $left = $this->field($columns, 'left', 'group', ['slot' => true, 'accepts' => ['categories' => ['text']]]);
    $this->field($columns, 'heading', 'text', [], $left);
    $this->editorComponent('old')->setIsEnabled(false);
    foreach (['footer' => true, 'header' => false] as $keyname => $accessible)
    {
      $library = new Library();
      $library->setKeyname($keyname)->setAccessibleInContent($accessible);
      $translate = new LibraryTranslate();
      $translate->setMaster($library);
      $translate->setLanguage('en')->setIsReferent(true)->setName(ucfirst($keyname));
      $library->addTranslates($translate);
      $this->doctrine()->persist($library);
      $this->doctrine()->persist($translate);
    }
    $this->save();
    $this->mcpLogin('root');

    $summary = self::json($this->call(ComponentsCatalogTool::NAME));

    self::assertSame([
      ['keyname' => 'section', 'name' => 'Section', 'description' => null, 'category' => 'container', 'container' => true, 'layout' => false, 'fields' => []],
      ['keyname' => 'text', 'name' => 'Text', 'description' => 'A paragraph and its title.', 'category' => 'text', 'container' => false, 'layout' => false, 'fields' => ['title', 'body']],
      ['keyname' => 'columns', 'name' => 'Columns', 'description' => null, 'category' => 'layout', 'container' => false, 'layout' => true, 'fields' => ['left']],
    ], $summary['components'], 'The enabled components, in the order of the categories, their description, the keynames of their fields with a value.');
    self::assertSame([['keyname' => 'footer', 'name' => 'Footer']], $summary['libraries'], 'The libraries of the content, without fields.');

    $detail = self::json($this->call(ComponentsCatalogTool::NAME, ['components' => ['columns', 'text', 'section']]));
    self::assertArrayNotHasKey('libraries', $detail);
    self::assertSame(['section', 'text', 'columns'], array_column($detail['components'], 'keyname'));
    [$sectionEntry, $textEntry, $columnsEntry] = $detail['components'];
    self::assertSame(['keyname' => 'text', 'name' => 'Text', 'description' => 'A paragraph and its title.'], array_slice($textEntry, 0, 3), 'The description in the detail too.');
    self::assertSame(['blocks' => true, 'categories' => ['text'], 'components' => [], 'layout' => false, 'libraries' => true], $sectionEntry['accepts']);
    self::assertArrayNotHasKey('restrictions', $textEntry, 'Where a block can go is given by "allowed" of the blocks.');
    self::assertSame(['web'], $textEntry['channels'], 'The channels that have a template.');
    self::assertSame([['keyname' => 'light', 'label' => 'Light'], ['keyname' => 'dark', 'label' => 'Dark']], $textEntry['variants']);
    self::assertSame('dark', $textEntry['defaultVariant']);
    self::assertSame([
      'align' => ['values' => ['left', 'center'], 'default' => 'center', 'responsive' => true, 'breakpoints' => ['lg']],
      'color' => ['values' => ['primary'], 'default' => null, 'responsive' => false, 'breakpoints' => []],
    ], $textEntry['styles']);
    [$title, $body] = $textEntry['fields'];
    self::assertSame(['keyname', 'name', 'type', 'required', 'variants', 'schema'], array_keys($title), 'No options: the schema gives them.');
    self::assertSame(['keyname' => 'title', 'name' => 'Title', 'type' => 'title', 'required' => true, 'variants' => []], array_slice($title, 0, 5));
    self::assertSame(['h2', 'h3', null], $title['schema']['properties']['tag']['enum']);
    self::assertSame(['dark'], $body['variants'], 'The variants that show the field.');
    self::assertSame('text/html', $body['schema']['contentMediaType']);
    self::assertTrue($columnsEntry['layout']);
    self::assertArrayNotHasKey('accepts', $columnsEntry);
    self::assertSame(['left'], array_keys($columnsEntry['slots']));
    self::assertSame('Left', $columnsEntry['slots']['left']['label']);
    self::assertSame(['text'], $columnsEntry['slots']['left']['accepts']['categories']);
    self::assertSame(['left'], array_column($columnsEntry['fields'], 'keyname'));
    self::assertSame(['heading'], array_keys($columnsEntry['fields'][0]['schema']['items']['properties']['values']['properties']), 'The fields of a group, in its schema only.');
  }

  public function testAComponentThatIsNotEnabled(): void
  {
    $this->editorComponent('text');
    $this->editorComponent('old')->setIsEnabled(false);
    $this->save();
    $this->mcpLogin('root');

    try
    {
      $this->call(ComponentsCatalogTool::NAME, ['components' => ['text', 'old', 'unknown']]);
      self::fail('A component that is not enabled was detailed.');
    }
    catch (McpToolException $exception)
    {
      self::assertSame('content_block.mcp.errors.unknown_components', $exception->getMessageKey());
      self::assertSame(['%components%' => 'old, unknown'], $exception->getParameters());
    }
  }

  public function testTheTextsOfTheAdministratorsAreBounded(): void
  {
    // A description longer than the column (written by another way than the form of the admin)
    $this->editorComponent('long')->setName(str_repeat('n', 900))->setDescription(str_repeat('d', 900));
    $this->save();
    $this->mcpLogin('root');

    $summary = self::json($this->call(ComponentsCatalogTool::NAME))['components'][0];
    self::assertSame(ValueSchemaFactory::TEXT_MAX_LENGTH, mb_strlen($summary['name']));
    self::assertSame(ValueSchemaFactory::TEXT_MAX_LENGTH, mb_strlen($summary['description']));
    self::assertStringEndsWith('…', $summary['description']);
    $detail = self::json($this->call(ComponentsCatalogTool::NAME, ['components' => ['long']]))['components'][0];
    self::assertSame(ValueSchemaFactory::TEXT_MAX_LENGTH, mb_strlen($detail['description']));
  }

  public function testTheToolIsForTheUsersOfTheAdmin(): void
  {
    $this->mcpLogin('visitor');
    $registry = $this->service(ToolRegistry::class);

    self::assertNotNull($registry->get(ComponentsCatalogTool::NAME), 'ROLE_ADMIN_ACCESS, no right on a module.');
    self::assertSame(Scope::READ, $registry->requiredScope(ComponentsCatalogTool::NAME));
    $definition = $this->tool(ComponentsCatalogTool::NAME)->getDefinition();
    self::assertSame('object', $definition->inputSchema['type']);
    self::assertSame(['components'], array_keys($definition->inputSchema['properties']));
    self::assertSame(ComponentsCatalogTool::COMPONENTS_MAX, $definition->inputSchema['properties']['components']['maxItems']);
  }
}
