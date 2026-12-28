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

namespace Austral\ContentBlockBundle\Tests\Bridge\Mcp\Action;

use Austral\ContentBlockBundle\Bridge\Mcp\Action\BlocksUpdateAction;
use Austral\ContentBlockBundle\Tests\Bridge\Mcp\McpTestCase;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\WebPage;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Article;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;

/**
 * The errors of <module>_blocks_update that stop the operations before the submission of the editor: given by
 * operation, block and field, translated, and nothing is saved.
 */
final class BlocksUpdateErrorsTest extends McpTestCase
{
  /**
   * testTheErrorsOfTheOperations
   *
   * @return void
   */
  public function testTheErrorsOfTheOperations(): void
  {
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $contact = new WebPage('Contact');
    $this->doctrine()->persist($contact);
    $article = new Article();
    $this->doctrine()->persist($article);
    $library = new Library();
    $library->setKeyname('footer')->setAccessibleInContent(true);
    $translate = new LibraryTranslate();
    $translate->setMaster($library)->setLanguage('en')->setIsReferent(true)->setName('Footer');
    $library->addTranslates($translate);
    $this->doctrine()->persist($library);
    $this->doctrine()->persist($translate);
    $section = $this->editorComponent('section', true);
    $text = $this->editorComponent('text', false, ['title' => 'title', 'name' => 'text']);
    $card = $this->editorComponent('card', false, ['picture' => 'image', 'document' => 'file', 'related' => 'objects', 'article' => 'object', 'link' => 'button']);
    $this->field($card, 'only', 'object', ['entityClass' => 'Article']);
    $this->field($card, 'page', 'object', ['entityClass' => 'WebPage']);
    $cards = $this->editorComponent('cards');
    $items = $this->field($cards, 'items', 'list', ['max' => 1]);
    $this->field($cards, 'label', 'text', [], $items);
    $root = $this->block($page, $section);
    $textBlock = $this->block($page, $text, $root, 0);
    $cardBlock = $this->block($page, $card, $root, 1);
    $cardsBlock = $this->block($page, $cards, $root, 2);
    $placed = $this->block($page, $section, null, 1);
    $placed->setEditorComponent(null)->setLibrary($library);
    $this->save();
    $this->mcpLogin('root');
    $r = $root->getId();
    $t = $textBlock->getId();
    $c = $cardBlock->getId();
    $l = $cardsBlock->getId();

    $cases = [
      'unknown operation' => [[['op' => 'erase', 'id' => $t]], 0, null, null, 'content_block.mcp.errors.unknown_operation', ['%op%' => 'erase', '%operations%' => 'add, update, move, duplicate, remove']],
      'property' => [[['op' => 'remove', 'id' => $t, 'parent' => null]], 0, null, null, 'content_block.mcp.errors.property', ['%property%' => 'parent', '%op%' => 'remove', '%properties%' => 'id']],
      'operation reference' => [[['op' => 'update', 'id' => $t], ['op' => 'remove', 'id' => '@0']], 1, null, null, 'content_block.mcp.errors.operation_reference', ['%reference%' => '@0']],
      'operation reference, not a number' => [[['op' => 'remove', 'id' => '@00']], 0, null, null, 'content_block.mcp.errors.operation_reference', ['%reference%' => '@00']],
      'model missing' => [[['op' => 'add', 'parent' => $r]], 0, null, null, 'content_block.mcp.errors.model_missing', []],
      'model both' => [[['op' => 'add', 'component' => 'text', 'library' => 'footer', 'parent' => $r]], 0, null, null, 'content_block.mcp.errors.model_both', []],
      'unknown library' => [[['op' => 'add', 'library' => 'header', 'parent' => $r]], 0, null, null, 'content_block.mcp.errors.unknown_library', ['%keyname%' => 'header']],
      'model read only' => [[['op' => 'update', 'id' => $t, 'component' => 'card']], 0, $t, null, 'content_block.mcp.errors.model_read_only', ['%property%' => 'component']],
      'index' => [[['op' => 'add', 'component' => 'text', 'parent' => $r, 'index' => 9]], 0, null, null, 'content_block.mcp.errors.index', ['%index%' => '9', '%min%' => '0', '%max%' => '3']],
      'children slots' => [[['op' => 'add', 'component' => 'section', 'slots' => ['left' => []]]], 0, null, null, 'content_block.mcp.errors.children_slots', ['%slots%' => '']],
      'no values' => [[['op' => 'update', 'id' => $placed->getId(), 'values' => ['title' => 'x']]], 0, $placed->getId(), 'values', 'content_block.mcp.errors.no_values', []],
      'values object' => [[['op' => 'update', 'id' => $t, 'values' => ['x']]], 0, $t, 'values', 'content_block.mcp.errors.values_object', []],
      'no variant' => [[['op' => 'update', 'id' => $t, 'variant' => 'dark']], 0, $t, 'variant', 'content_block.mcp.errors.no_variant', []],
      'styles object' => [[['op' => 'update', 'id' => $t, 'styles' => ['left']]], 0, $t, 'styles', 'content_block.mcp.errors.styles_object', []],
      'value object' => [[['op' => 'update', 'id' => $t, 'values' => ['title' => 'Hello']]], 0, $t, 'title', 'content_block.mcp.errors.value_object', ['%inputs%' => 'tag, content']],
      'unknown input' => [[['op' => 'update', 'id' => $t, 'values' => ['title' => ['level' => 2]]]], 0, $t, 'title', 'content_block.mcp.errors.unknown_input', ['%input%' => 'level', '%inputs%' => 'tag, content']],
      'rows invalid' => [[['op' => 'update', 'id' => $l, 'values' => ['items' => ['label' => 'x']]]], 0, $l, 'items', 'content_block.mcp.errors.rows_invalid', []],
      'rows max' => [[['op' => 'update', 'id' => $l, 'values' => ['items' => [['values' => []], ['values' => []]]]]], 0, $l, 'items', 'content_block.mcp.errors.rows_max', ['%max%' => '1']],
      'row unknown' => [[['op' => 'update', 'id' => $l, 'values' => ['items' => [['row' => 7, 'values' => []]]]]], 0, $l, 'items', 'content_block.mcp.errors.row_unknown', ['%row%' => '7']],
      'image invalid' => [[['op' => 'update', 'id' => $c, 'values' => ['picture' => 'https://93.184.215.14/a.png']]], 0, $c, 'picture', 'content_block.mcp.errors.image_invalid', []],
      'file invalid' => [[['op' => 'update', 'id' => $c, 'values' => ['document' => ['href' => 'x']]]], 0, $c, 'document', 'content_block.mcp.errors.file_invalid', []],
      'objects invalid' => [[['op' => 'update', 'id' => $c, 'values' => ['related' => "Article:{$article->getId()}"]]], 0, $c, 'related', 'content_block.mcp.errors.objects_invalid', []],
      'reference invalid' => [[['op' => 'update', 'id' => $c, 'values' => ['article' => 'Article']]], 0, $c, 'article', 'content_block.mcp.errors.reference_invalid', ['%reference%' => 'Article']],
      'reference not object' => [[['op' => 'update', 'id' => $c, 'values' => ['only' => "WebPage:{$contact->getId()}"]]], 0, $c, 'only', 'content_block.mcp.errors.reference_not_object', ['%reference%' => "WebPage:{$contact->getId()}"]],
      'reference class' => [[['op' => 'update', 'id' => $c, 'values' => ['page' => "Article:{$article->getId()}"]]], 0, $c, 'page', 'content_block.mcp.errors.reference_class', ['%reference%' => "Article:{$article->getId()}", '%class%' => 'WebPage']],
      'reference not link' => [[['op' => 'update', 'id' => $c, 'values' => ['link' => ['linkEntityKey' => "Article:{$article->getId()}"]]]], 0, $c, 'link', 'content_block.mcp.errors.reference_not_link', ['%reference%' => "Article:{$article->getId()}"]],
    ];
    foreach ($cases as $case => [$operations, $operation, $block, $field, $key, $parameters])
    {
      $exception = $this->failure('pages_blocks_update', ['id' => $page->getId(), 'operations' => $operations]);
      self::assertSame('content_block.mcp.errors.operations', $exception->getMessageKey(), $case);
      self::assertSame([[
        'operation' => $operation,
        'op' => $operations[$operation]['op'],
        'block' => $block,
        'field' => $field,
        'message' => $this->message($key, $parameters),
      ]], $exception->getDetails()['errors'] ?? null, $case);
    }

    $exception = $this->failure('pages_blocks_update', ['id' => $page->getId(), 'operations' => array_fill(0, BlocksUpdateAction::MAX_OPERATIONS + 1, ['op' => 'update', 'id' => $t])]);
    self::assertSame('content_block.mcp.errors.operations_max', $exception->getMessageKey());
    self::assertSame(['%max%' => '50'], $exception->getParameters());
  }
}
