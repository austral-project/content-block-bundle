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

namespace Austral\ContentBlockBundle\Tests\Bridge\Mcp\Model;

use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelAccess;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelReader;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelUsage;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ModelCreateTool;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ModelGetTool;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\WebPage;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\McpBundle\Server\Handler\CallToolRequestHandler;
use Austral\McpBundle\Tool\ToolRegistry;
use Austral\McpBundle\Translation\McpTranslator;
use Mcp\Schema\JsonRpc\Error;
use Mcp\Schema\JsonRpc\Response;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\Capability\Discovery\SchemaValidator;
use Mcp\Server\Session\EphemeralSession;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The tool content_block_model_get: the whole model (general properties, texts by language, the tree of the fields
 * with their ids and options, the usage), by its keyname or its id, in the format that content_block_model_create
 * accepts as it is.
 */
#[CoversClass(ModelGetTool::class)]
#[CoversClass(ModelReader::class)]
#[CoversClass(ModelUsage::class)]
#[CoversClass(ModelAccess::class)]
final class ModelGetToolTest extends ModelTestCase
{
  /**
   * testTheWholeModel
   * Every property read: the template by channel, the variants with their labels by language, the style axes, what
   * the model accepts, the restrictions, the texts by language; the fields in their order with their ids, options,
   * variants, texts and values; the number of blocks.
   *
   * @return void
   */
  public function testTheWholeModel(): void
  {
    $text = $this->text();
    $text->setTranslations(['fr' => ['name' => 'Texte', 'description' => 'Un texte.', 'variants' => ['light' => 'Clair']]]);
    $text->setRestrictions([['value' => 'WebPage:all', 'condition' => 'exclude', 'area' => 'hero', 'container' => 'all']]);
    $text->setAccepts(['categories' => ['text'], 'layout' => false]);
    $this->fieldOf($text, 'title')->setTranslations(['fr' => ['name' => 'Titre']]);
    $this->fieldOf($text, 'choice')->setVariants(['light'])->setTranslations(['fr' => ['choices' => ['a' => 'Un']]]);
    $this->used($text);
    // A second block, of the default variant, without values
    $page = new WebPage('About');
    $this->doctrine()->persist($page);
    $this->block($page, $text);
    $this->save();
    $this->mcpLogin('root');
    $ids = self::ids($text);

    $model = self::json($this->call(ModelGetTool::NAME, ['keyname' => 'text']));
    self::assertSame([
      'id' => $text->getId(),
      'keyname' => 'text',
      'name' => 'Text',
      'description' => 'A text.',
      'category' => 'text',
      'enabled' => true,
      'container' => false,
      'renderCache' => false,
      'templates' => ['web' => 'text.html.twig'],
      'variants' => [
        ['keyname' => 'light', 'label' => 'Light', 'default' => false, 'translations' => ['fr' => ['label' => 'Clair']]],
        ['keyname' => 'dark', 'label' => 'Dark', 'default' => true, 'translations' => []],
      ],
      'styles' => ['align' => ['values' => ['left', 'center'], 'default' => 'center']],
      'accepts' => ['blocks' => true, 'categories' => ['text'], 'components' => [], 'layout' => false, 'libraries' => true],
      'restrictions' => [['condition' => 'exclude', 'owner' => 'WebPage', 'ownerId' => 'all', 'area' => 'hero', 'container' => 'all']],
      'translations' => ['fr' => ['name' => 'Texte', 'description' => 'Un texte.']],
      'fields' => [
        [
          'id' => $ids['title'], 'keyname' => 'title', 'name' => 'Title', 'type' => 'title', 'required' => true, 'hideLabel' => false, 'variants' => [], 'jsonLdRole' => null,
          'options' => ['tags' => ['h2', 'h3']], 'translations' => ['fr' => ['name' => 'Titre']], 'values' => 1,
        ],
        [
          'id' => $ids['choice'], 'keyname' => 'choice', 'name' => 'Choice', 'type' => 'choice', 'required' => false, 'hideLabel' => false, 'variants' => ['light'], 'jsonLdRole' => null,
          'options' => ['choices' => ['a' => 'A', 'b' => 'B'], 'multiple' => true, 'expanded' => false], 'translations' => ['fr' => ['choices' => ['a' => 'Un']]], 'values' => 0,
        ],
        [
          'id' => $ids['grp'], 'keyname' => 'grp', 'name' => 'Grp', 'type' => 'group', 'required' => false, 'hideLabel' => false, 'variants' => [], 'jsonLdRole' => null,
          'options' => ['direction' => 'col', 'slot' => true, 'accepts' => ['categories' => ['text'], 'components' => [], 'layout' => false, 'libraries' => true]], 'translations' => [], 'values' => 0,
          'fields' => [
            [
              'id' => $ids['num'], 'keyname' => 'num', 'name' => 'Num', 'type' => 'number', 'required' => false, 'hideLabel' => false, 'variants' => [], 'jsonLdRole' => null,
              'options' => ['min' => 1, 'max' => 2.5, 'step' => null], 'translations' => [], 'values' => 1,
            ],
          ],
        ],
      ],
      'usage' => ['blocks' => 2],
    ], $model);
    self::assertSame($model, self::json($this->call(ModelGetTool::NAME, ['id' => $text->getId()])), 'By its id.');
    self::assertSame($model, self::json($this->call(ModelGetTool::NAME, ['id' => $text->getId(), 'keyname' => 'other'])), 'The id first.');
  }

  /**
   * testAModelNotFound
   * Neither the keyname nor the id, an unknown keyname, an unknown id.
   *
   * @return void
   */
  public function testAModelNotFound(): void
  {
    $this->text();
    $this->save();
    $this->mcpLogin('root');

    self::assertSame('content_block.mcp.model_errors.model_required', $this->failure(ModelGetTool::NAME, [])->getMessageKey());
    self::assertSame('content_block.mcp.model_errors.model_required', $this->failure(ModelGetTool::NAME, ['keyname' => '', 'id' => ''])->getMessageKey());
    $exception = $this->failure(ModelGetTool::NAME, ['keyname' => 'missing']);
    self::assertSame('content_block.mcp.model_errors.unknown_model', $exception->getMessageKey());
    self::assertSame(['%keyname%' => 'missing'], $exception->getParameters());
    $exception = $this->failure(ModelGetTool::NAME, ['id' => '00000000-0000-0000-0000-000000000000']);
    self::assertSame('mcp.errors.not_found', $exception->getMessageKey());

    // The next call of the request works
    self::assertSame('text', $this->call(ModelGetTool::NAME, ['keyname' => 'text'])['keyname']);
  }

  /**
   * testANewModelIsNotUsed
   * A model without blocks: no block, no value by field.
   *
   * @return void
   */
  public function testANewModelIsNotUsed(): void
  {
    $this->text();
    $this->save();
    $this->mcpLogin('root');

    $model = self::json($this->call(ModelGetTool::NAME, ['keyname' => 'text']));
    self::assertSame(['blocks' => 0], $model['usage']);
    self::assertSame([0, 0, 0], array_column($model['fields'], 'values'));
    self::assertSame(0, $model['fields'][2]['fields'][0]['values']);
  }

  /**
   * testACopyOfAModelRead
   * The model read, created again under another keyname: the same model (the read only properties, ids, usage and
   * values, ignored).
   *
   * @return void
   */
  public function testACopyOfAModelRead(): void
  {
    $text = $this->text();
    $text->setTranslations(['fr' => ['name' => 'Texte', 'variants' => ['light' => 'Clair']]]);
    $text->setRestrictions([['value' => 'WebPage:all', 'condition' => 'include', 'area' => 'all', 'container' => 'all']]);
    $this->fieldOf($text, 'choice')->setVariants(['dark'])->setTranslations(['fr' => ['name' => 'Choix', 'choices' => ['b' => 'Bé']]]);
    $this->used($text);
    $this->save();
    $this->mcpLogin('root');
    $model = self::json($this->call(ModelGetTool::NAME, ['keyname' => 'text']));

    $result = self::json($this->call(ModelCreateTool::NAME, ['model' => ['keyname' => 'text-copy'] + $model]));
    self::assertSame([$this->message('content_block.mcp.model_warnings.template', ['%channel%' => 'web', '%template%' => 'text.html.twig'])], $result['warnings'], 'The template of the fixture does not exist: a warning only.');
    $copy = $result['model'];
    self::assertNotSame($model['id'], $copy['id']);
    self::assertSame(['blocks' => 0], $copy['usage']);
    $strip = static function (array $fields) use (&$strip): array {
      return array_map(static fn (array $field): array => ['fields' => $strip($field['fields'] ?? [])] + array_diff_key($field, ['id' => true, 'values' => true, 'fields' => true]), $fields);
    };
    self::assertSame($strip($model['fields']), $strip($copy['fields']));
    self::assertNotContains($model['fields'][0]['id'], array_column($copy['fields'], 'id'), 'New fields.');
    self::assertSame(array_diff_key($model, ['id' => true, 'keyname' => true, 'fields' => true, 'usage' => true]), array_diff_key($copy, ['id' => true, 'keyname' => true, 'fields' => true, 'usage' => true]));
    self::assertNotNull($this->doctrine()->getRepository(EditorComponent::class)->findOneBy(['keyname' => 'text-copy']));
    self::assertSame(['blocks' => 1], $this->call(ModelGetTool::NAME, ['keyname' => 'text'])['usage'], 'The model read unchanged.');
  }

  /**
   * testTheCallsThroughTheServer
   * The tools called as the AI calls them (handler of "tools/call" of mcp-bundle, JSON Schema checked): the model read
   * follows the schema of the creation; an operation that does not follow the schema is refused before the tool runs;
   * an error of the tool is a result in error, translated, with its details.
   *
   * @return void
   */
  public function testTheCallsThroughTheServer(): void
  {
    $this->text();
    $this->save();
    $this->mcpLogin('root');
    $handler = new CallToolRequestHandler($this->service(ToolRegistry::class), new SchemaValidator(), $this->service(McpTranslator::class));
    $call = static fn (string $tool, array $arguments): Response|Error => $handler->handle(new CallToolRequest($tool, $arguments)->withId(1), new EphemeralSession());

    $response = $call(ModelGetTool::NAME, ['keyname' => 'text']);
    self::assertInstanceOf(Response::class, $response);
    self::assertInstanceOf(CallToolResult::class, $response->result);
    self::assertFalse($response->result->isError);
    $content = json_decode((string) json_encode($response->result), true);
    self::assertIsArray($content);
    $model = json_decode($content['content'][0]['text']);
    self::assertInstanceOf(\stdClass::class, $model);
    $model->keyname = 'text-copy';

    $response = $call(ModelCreateTool::NAME, ['model' => $model]);
    self::assertInstanceOf(Response::class, $response, 'The model read follows the schema of the creation.');
    self::assertInstanceOf(CallToolResult::class, $response->result);
    self::assertFalse($response->result->isError, (string) json_encode($response->result));

    $error = $call(ModelGetTool::NAME, ['keyname' => 'text', 'language' => 'fr']);
    self::assertInstanceOf(Error::class, $error, 'An argument unknown.');
    self::assertSame(Error::INVALID_PARAMS, $error->code);
    foreach ([
      'an operation unknown' => [['op' => 'rename', 'field' => 'title']],
      'a field_add without field' => [['op' => 'field_add', 'parent' => null]],
      'a property of a model unknown' => [['op' => 'set', 'properties' => ['color' => 'red']]],
      'a field_add of a field without type' => [['op' => 'field_add', 'field' => ['keyname' => 'x']]],
    ] as $case => $operations)
    {
      $error = $call('content_block_model_update', ['keyname' => 'text', 'operations' => $operations]);
      self::assertInstanceOf(Error::class, $error, $case);
      self::assertSame(Error::INVALID_PARAMS, $error->code, $case);
    }

    $response = $call('content_block_model_update', ['keyname' => 'text', 'operations' => [['op' => 'field_update', 'field' => 'title', 'properties' => ['type' => 'text']]]]);
    self::assertInstanceOf(Response::class, $response);
    self::assertInstanceOf(CallToolResult::class, $response->result);
    self::assertTrue($response->result->isError);
    $content = json_decode((string) json_encode($response->result), true);
    self::assertIsArray($content);
    self::assertSame($this->message('content_block.mcp.model_errors.invalid', ['%count%' => '1']), $content['content'][0]['text']);
    self::assertSame('type', json_decode($content['content'][1]['text'], true)['errors'][0]['property']);
  }
}
