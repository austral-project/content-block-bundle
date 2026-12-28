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

use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockRowsType;
use Austral\ContentBlockBundle\Bridge\Mcp\Action\BlocksUpdateAction;
use Austral\ContentBlockBundle\Bridge\Mcp\Write\BlocksWriter;
use Austral\ContentBlockBundle\Bridge\Mcp\Write\EditorChanges;
use Austral\ContentBlockBundle\Tests\Bridge\Mcp\McpTestCase;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\WebPage;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\PrivateTargetScope;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Article;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ArticleTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\EntityFileBundle\File\Upload\PendingFileRegistry;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Server\Handler\CallToolRequestHandler;
use Austral\McpBundle\Tool\ToolRegistry;
use Austral\McpBundle\Translation\McpTranslator;
use Doctrine\ORM\Events;
use Mcp\Schema\JsonRpc\Error;
use Mcp\Schema\JsonRpc\Response;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\Capability\Discovery\SchemaValidator;
use Mcp\Server\Session\EphemeralSession;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * <module>_blocks_update against what the AI may send: internal links made by the cleaning of the HTML, an area that
 * grows without end, too many files, rows or text, a save that fails (and a call after it); the files imported by the importer of entity-file-bundle for a
 * translated owner, removed when the call is not saved; the call through the server of mcp-bundle (input schema, errors).
 */
final class BlocksUpdateSecurityTest extends McpTestCase
{
  /**
   * Seconds of the worst case allowed of a call, at most, in the kernel of the tests (measured: see the tests).
   */
  private const float WORST_CASE_SECONDS = 5.0;

  /**
   * Memory of the worst case allowed of a call, at most, in the kernel of the tests.
   */
  private const int WORST_CASE_BYTES = 128 * 1024 * 1024;

  /**
   * @var array<string, string> ids of the page and of its blocks (page())
   */
  private array $ids = [];

  /**
   * testTheInternalLinksMadeByTheCleaning
   * The internal links are checked on the HTML as it is stored, after the cleaning: a link written with entities, a
   * comment or a tag inside its placeholder, in an attribute or in the text, is checked as the others.
   *
   * @return void
   */
  public function testTheInternalLinksMadeByTheCleaning(): void
  {
    $this->page();
    $private = new WebPage(PrivateTargetScope::PRIVATE.' page');
    $this->doctrine()->persist($private);
    $this->save();
    $id = $private->getId();
    $this->mcpLogin('root');
    $message = $this->message('content_block.mcp.errors.reference_unavailable', ['%reference%' => "WebPage:{$id}"]);

    foreach ([
      'an entity in the attribute' => "<p><a href=\"#INTERNAL&#95;LINK_WebPage:{$id}#\">x</a></p>",
      'the hashes as entities' => "<p><a href=\"&#35;INTERNAL_LINK_WebPage:{$id}&#35;\">x</a></p>",
      'a tag in the text' => "<p>#INTERNAL_<foo></foo>LINK_WebPage:{$id}#</p>",
      'a comment in the text' => "<p>#INTERNAL_<!-- -->LINK_WebPage:{$id}#</p>",
      'an entity in the text' => "<p>#INTERNAL&#95;LINK_WebPage:{$id}#</p>",
    ] as $case => $html)
    {
      $errors = $this->failure('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => [['op' => 'update', 'id' => $this->ids['text'], 'values' => ['body' => $html]]]])->getDetails()['errors'] ?? [];
      self::assertSame([['operation' => 0, 'op' => 'update', 'block' => $this->ids['text'], 'field' => 'body', 'message' => $message]], $errors, $case);
    }
    $this->doctrine()->clear();
    self::assertSame('<p>Welcome</p>', $this->doctrine()->find(ComponentValue::class, $this->ids['body'])?->getContent());
  }

  /**
   * testTheBlocksOfAnArea
   * An area has BlocksWriter::MAX_BLOCKS blocks at most: a copy of the section moved in itself again and again is
   * refused at once (placement), and so are too many blocks added.
   *
   * @return void
   */
  public function testTheBlocksOfAnArea(): void
  {
    $this->page();
    $this->save();
    $this->mcpLogin('root');
    $operations = [];
    for ($index = 0; $index < 16; ++$index)
    {
      $operations[] = ['op' => 'duplicate', 'id' => $this->ids['root'], 'parent' => null];
      $operations[] = ['op' => 'move', 'id' => '@'.(2 * $index), 'parent' => $this->ids['root']];
    }

    $start = microtime(true);
    $errors = $this->failure('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => $operations])->getDetails()['errors'] ?? [];
    self::assertLessThan(5.0, microtime(true) - $start);
    self::assertSame(1, $errors[0]['operation'] ?? null);
    self::assertSame('move', $errors[0]['op'] ?? null);

    $blocks = array_fill(0, BlocksWriter::MAX_BLOCKS, ['component' => 'text']);
    $errors = $this->failure('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => [['op' => 'add', 'component' => 'section', 'blocks' => $blocks]]])->getDetails()['errors'] ?? [];
    self::assertSame(\sprintf('blocks[%d]', BlocksWriter::MAX_BLOCKS - 4), $errors[0]['field'] ?? null, 'The area had 3 blocks, the section is the 4th.');
    self::assertSame($this->message('content_block.mcp.errors.blocks_max', ['%max%' => (string) BlocksWriter::MAX_BLOCKS]), $errors[0]['message'] ?? null);
    self::assertSame(3, \count($this->doctrine()->getRepository(Component::class)->findAll()));
  }

  /**
   * testTheFilesOfACall
   * A call imports EditorChanges::MAX_IMPORTS files at most.
   *
   * @return void
   */
  public function testTheFilesOfACall(): void
  {
    $this->page();
    $gallery = $this->editorComponent('gallery');
    $items = $this->field($gallery, 'items', 'list');
    $this->field($gallery, 'picture', 'image', [], $items);
    $this->save();
    $this->importer();
    $this->mcpLogin('root');
    $rows = [];
    for ($index = 0; $index <= EditorChanges::MAX_IMPORTS; ++$index)
    {
      $rows[] = ['values' => ['picture' => ['url' => "https://93.184.215.14/{$index}.png", 'alt' => 'A picture']]];
    }

    $errors = $this->failure('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => [['op' => 'add', 'component' => 'gallery', 'parent' => $this->ids['root'], 'values' => ['items' => $rows]]]])->getDetails()['errors'] ?? [];

    self::assertSame(\sprintf('items[%d].picture', EditorChanges::MAX_IMPORTS), $errors[0]['field'] ?? null);
    self::assertSame($this->message('content_block.mcp.errors.imports_max', ['%max%' => (string) EditorChanges::MAX_IMPORTS]), $errors[0]['message'] ?? null);
    self::assertSame([], $this->imports, 'Nothing imported.');
  }

  /**
   * testASaveThatFails
   * The flush of the save fails: the error is given, nothing of the call stays in memory (the blocks added are
   * detached, the removals cancelled, the values reloaded), a later flush of the request saves nothing.
   *
   * @return void
   */
  public function testASaveThatFails(): void
  {
    $this->page();
    $this->save();
    $count = \count($this->doctrine()->getRepository(Component::class)->findAll());
    $listener = new class {
      public bool $armed = true;

      public function onFlush(): void
      {
        if ($this->armed)
        {
          $this->armed = false;
          throw new \RuntimeException('The flush fails.');
        }
      }
    };
    $this->mcpLogin('root');
    $this->doctrine()->getEventManager()->addEventListener([Events::onFlush], $listener);

    try
    {
      $this->call('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => [
        ['op' => 'add', 'component' => 'text', 'parent' => $this->ids['root'], 'values' => ['title' => ['content' => 'Added']]],
        ['op' => 'update', 'id' => $this->ids['text'], 'values' => ['title' => ['content' => 'Changed']]],
        ['op' => 'remove', 'id' => $this->ids['other']],
      ]]);
      self::fail('The save did not fail.');
    }
    catch (\RuntimeException $exception)
    {
      self::assertNotInstanceOf(McpToolException::class, $exception);
      self::assertSame('The flush fails.', $exception->getMessage());
    }
    $this->doctrine()->getEventManager()->removeEventListener([Events::onFlush], $listener);
    $this->doctrine()->flush();
    $this->doctrine()->clear();

    self::assertCount($count, $this->doctrine()->getRepository(Component::class)->findAll());
    self::assertNotNull($this->doctrine()->find(Component::class, $this->ids['other']), 'The removal is cancelled.');
    self::assertSame([], $this->doctrine()->getRepository(ComponentValue::class)->findBy(['content' => 'Added']));
    self::assertSame('Hello', $this->doctrine()->find(ComponentValue::class, $this->ids['title'])?->getContent());
  }

  /**
   * testTheRowsOfACall
   * A call sends, copies or adds EditorChanges::MAX_ROWS rows at most, counted before their forms are made: the worst
   * case allowed stays fast and small; one more row, sent or copied by a duplicate, is refused.
   *
   * @return void
   */
  public function testTheRowsOfACall(): void
  {
    $this->page();
    $cards = $this->editorComponent('cards');
    $items = $this->field($cards, 'items', 'list');
    $this->field($cards, 'label', 'text', [], $items);
    $this->save();
    $this->mcpLogin('root');
    $perBlock = ContentBlockRowsType::MAX_ROWS;
    $rows = array_fill(0, $perBlock, ['values' => ['label' => 'x']]);
    // EditorChanges::MAX_ROWS rows, ContentBlockRowsType::MAX_ROWS by list at most
    $blocks = array_map(static fn (array $chunk): array => ['component' => 'cards', 'values' => ['items' => $chunk]], array_chunk(array_fill(0, EditorChanges::MAX_ROWS, ['values' => ['label' => 'x']]), $perBlock));

    gc_collect_cycles();
    $memory = memory_get_usage();
    memory_reset_peak_usage();
    $start = microtime(true);
    $this->call('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => [['op' => 'add', 'component' => 'section', 'blocks' => $blocks]]]);
    $time = microtime(true) - $start;
    $peak = memory_get_peak_usage() - $memory;
    self::assertLessThan(self::WORST_CASE_SECONDS, $time, \sprintf('%d rows in %.1f s', EditorChanges::MAX_ROWS, $time));
    self::assertLessThan(self::WORST_CASE_BYTES, $peak, \sprintf('%d rows: %.0f MB', EditorChanges::MAX_ROWS, $peak / 1048576));

    $message = $this->message('content_block.mcp.errors.rows_total', ['%max%' => (string) EditorChanges::MAX_ROWS]);
    $errors = $this->failure('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => [
      ['op' => 'add', 'component' => 'section', 'blocks' => [...$blocks, ['component' => 'cards', 'values' => ['items' => [['values' => ['label' => 'One more']]]]]]],
    ]])->getDetails()['errors'] ?? [];
    self::assertSame([\sprintf('blocks[%d].items', \count($blocks)), $message], [$errors[0]['field'] ?? null, $errors[0]['message'] ?? null]);

    $operations = [['op' => 'add', 'component' => 'cards', 'parent' => $this->ids['root'], 'values' => ['items' => $rows]]];
    for ($index = 1; $index <= intdiv(EditorChanges::MAX_ROWS, $perBlock); ++$index)
    {
      $operations[] = ['op' => 'duplicate', 'id' => '@0'];
    }
    $errors = $this->failure('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => $operations])->getDetails()['errors'] ?? [];
    self::assertSame([\count($operations) - 1, 'duplicate', $message], [$errors[0]['operation'] ?? null, $errors[0]['op'] ?? null, $errors[0]['message'] ?? null], 'The rows copied are counted.');
  }

  /**
   * testTheTextOfACall
   * A call sends BlocksUpdateAction::MAX_TEXT_BYTES of text at most, the HTML of the wysiwyg values included, counted
   * before anything is read or cleaned: the worst case allowed (HTML long to clean) stays fast; a call beyond is refused
   * at once.
   *
   * @return void
   */
  public function testTheTextOfACall(): void
  {
    $this->page();
    $this->save();
    $this->mcpLogin('root');
    $size = 64 * 1024 - 64;
    $worst = str_repeat('<b>', intdiv($size, 3)).str_repeat(' ', $size % 3);
    $blocks = array_fill(0, intdiv(BlocksUpdateAction::MAX_TEXT_BYTES, 64 * 1024), ['component' => 'text', 'values' => ['body' => $worst]]);

    $start = microtime(true);
    $this->call('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => [['op' => 'add', 'component' => 'section', 'blocks' => $blocks]]]);
    $time = microtime(true) - $start;
    self::assertLessThan(self::WORST_CASE_SECONDS, $time, \sprintf('%d KiB of HTML in %.1f s', BlocksUpdateAction::MAX_TEXT_BYTES / 1024, $time));

    $start = microtime(true);
    $exception = $this->failure('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => [
      ['op' => 'add', 'component' => 'section', 'blocks' => [...$blocks, ['component' => 'text', 'values' => ['body' => str_repeat('x', 300)]]]],
    ]]);
    self::assertLessThan(0.5, microtime(true) - $start, 'Refused before anything is cleaned.');
    self::assertSame('content_block.mcp.errors.text_max', $exception->getMessageKey());
    self::assertSame(['%max%' => (string) (BlocksUpdateAction::MAX_TEXT_BYTES / 1024)], $exception->getParameters());
  }

  /**
   * testACallAfterAFailure
   * After a save that fails (the EntityManager is cleared), a second call of the same request, in the same container and
   * without any reset, adds and changes blocks: the services that keep entities are reset with it.
   *
   * @return void
   */
  public function testACallAfterAFailure(): void
  {
    $this->page();
    $this->save();
    $listener = new class {
      public bool $armed = true;

      public function onFlush(): void
      {
        if ($this->armed)
        {
          $this->armed = false;
          throw new \RuntimeException('The flush fails.');
        }
      }
    };
    $this->mcpLogin('root');
    $this->doctrine()->getEventManager()->addEventListener([Events::onFlush], $listener);
    $operations = [
      ['op' => 'add', 'component' => 'text', 'parent' => $this->ids['root'], 'values' => ['title' => ['content' => 'Added'], 'body' => '<p>See <a href="#INTERNAL_LINK_WebPage:'.$this->ids['page'].'#">home</a></p>']],
      ['op' => 'update', 'id' => $this->ids['text'], 'values' => ['title' => ['content' => 'Changed']]],
      ['op' => 'duplicate', 'id' => $this->ids['other']],
    ];

    try
    {
      $this->call('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => $operations]);
      self::fail('The save did not fail.');
    }
    catch (\RuntimeException $exception)
    {
      self::assertSame('The flush fails.', $exception->getMessage());
    }
    $result = $this->call('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => $operations]);
    $this->doctrine()->getEventManager()->removeEventListener([Events::onFlush], $listener);

    self::assertCount(3, $result['operations'] ?? []);
    $this->doctrine()->clear();
    self::assertSame('Changed', $this->doctrine()->find(ComponentValue::class, $this->ids['title'])?->getContent());
    self::assertCount(1, $this->doctrine()->getRepository(ComponentValue::class)->findBy(['content' => 'Added']));
    self::assertCount(5, $this->doctrine()->getRepository(Component::class)->findAll(), 'The section, its 2 texts, the text added and the copy.');
  }

  /**
   * testTheImporterOfEntityFile
   * A PDF given by URL for a block of a translated owner, imported by RemoteFileImporter (its download answered by a
   * MockHttpClient): stored in the folder of the field; when the call is not saved, the file imported is removed at the
   * end of the request (PendingFileRegistry); a web page sent as a PDF is refused on the field.
   *
   * @return void
   */
  public function testTheImporterOfEntityFile(): void
  {
    $section = $this->editorComponent('section', true);
    $card = $this->editorComponent('card', false, ['document' => 'file', 'caption' => 'text']);
    foreach ($card->getFields() as $field)
    {
      $field->setIsRequired('caption' === $field->getKeyname());
    }
    $article = new Article();
    $this->doctrine()->persist($article);
    $translate = $article->createNewTranslateByLanguage();
    self::assertInstanceOf(ArticleTranslate::class, $translate);
    $translate->setLanguage('fr')->setIsReferent(true);
    $article->addTranslateByLanguage($translate);
    $this->doctrine()->persist($translate);
    $root = $this->block($translate, $section);
    $this->save();
    $client = static::getContainer()->get('test.remote_file_client');
    self::assertInstanceOf(MockHttpClient::class, $client);
    $client->setResponseFactory([
      new MockResponse(self::pdf(), ['response_headers' => ['content-type' => 'application/pdf']]),
      new MockResponse(self::pdf(), ['response_headers' => ['content-type' => 'application/pdf']]),
      new MockResponse('<html><body><script>alert(1)</script></body></html>', ['response_headers' => ['content-type' => 'application/pdf']]),
    ]);
    $this->mcpLogin('root');

    $result = self::json($this->call('articles_blocks_update', ['id' => $article->getId(), 'operations' => [
      ['op' => 'add', 'component' => 'card', 'parent' => $root->getId(), 'values' => ['document' => ['url' => 'https://93.184.215.14/plan.pdf'], 'caption' => 'Plan']],
    ]]));

    $value = $this->doctrine()->getRepository(ComponentValue::class)->findOneBy(['component' => $result['operations'][0]['id'], 'content' => null]);
    self::assertNotNull($value?->getFile());
    $folder = static::getContainer()->getParameter('austral_entity_file.private.path');
    self::assertIsString($folder);
    self::assertNotSame([], $this->files($folder, (string) $value->getFile()), 'The file is stored.');

    // Imported, then the validation fails (the caption is required): the file is removed at the end of the request
    $this->mcpLogin('root');
    $exception = $this->failure('articles_blocks_update', ['id' => $article->getId(), 'operations' => [
      ['op' => 'add', 'component' => 'card', 'parent' => $root->getId(), 'values' => ['document' => ['url' => 'https://93.184.215.14/refused-plan.pdf']]],
    ]]);
    self::assertSame('caption', $exception->getDetails()['errors'][0]['field'] ?? null);
    $files = $this->files($folder, 'refused-plan');
    self::assertNotSame([], $files, 'Imported before the validation.');
    $this->service(PendingFileRegistry::class)->reset();
    self::assertSame([], $this->files($folder, 'refused-plan'), 'Removed: never saved.');

    // A web page given as a PDF: refused by its content, with the reason of the importer
    $this->mcpLogin('root');
    $exception = $this->failure('articles_blocks_update', ['id' => $article->getId(), 'operations' => [
      ['op' => 'add', 'component' => 'card', 'parent' => $root->getId(), 'values' => ['document' => ['url' => 'https://93.184.215.14/page.pdf'], 'caption' => 'Page']],
    ]]);
    self::assertSame(['document'], array_column($exception->getDetails()['errors'] ?? [], 'field'));
    self::assertSame([], $this->files($folder, 'page'), 'Nothing stored.');
  }

  /**
   * files
   * The files of a folder, at every depth, whose name contains a text.
   *
   * @param string $folder
   * @param string $name
   *
   * @return list<string>
   */
  private function files(string $folder, string $name): array
  {
    $files = [];
    if (!is_dir($folder))
    {
      return [];
    }
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file)
    {
      if ($file instanceof \SplFileInfo && $file->isFile() && str_contains($file->getFilename(), $name))
      {
        $files[] = $file->getPathname();
      }
    }

    return $files;
  }

  /**
   * pdf
   * A small PDF document.
   *
   * @return string
   */
  private static function pdf(): string
  {
    return "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
  }

  /**
   * testTheCallThroughTheServer
   * The tool called as the AI calls it, through the handler of "tools/call" of mcp-bundle: arguments that do not follow
   * the input schema (an operation unknown, an update without id) are refused before the tool runs; the errors of the
   * operations come back as an error of the tool, translated, with their details in JSON; a valid call is saved.
   *
   * @return void
   */
  public function testTheCallThroughTheServer(): void
  {
    $this->page();
    $this->save();
    $this->mcpLogin('root');
    $handler = new CallToolRequestHandler($this->service(ToolRegistry::class), new SchemaValidator(), $this->service(McpTranslator::class));
    $page = $this->ids['page'];
    $call = static fn (array $operations): Response|Error => $handler->handle(new CallToolRequest('pages_blocks_update', ['id' => $page, 'operations' => $operations])->withId(1), new EphemeralSession());

    foreach ([
      'an operation unknown' => [['op' => 'rename', 'id' => $this->ids['text']]],
      'an update without id' => [['op' => 'update', 'values' => ['title' => 'Changed']]],
      'a property unknown' => [['op' => 'remove', 'id' => $this->ids['text'], 'force' => true]],
    ] as $case => $operations)
    {
      $error = $call($operations);
      self::assertInstanceOf(Error::class, $error, $case);
      self::assertSame(Error::INVALID_PARAMS, $error->code, $case);
      self::assertSame($this->message('mcp.errors.arguments', ['%tool%' => 'pages_blocks_update']), $error->message, $case);
      self::assertIsArray($error->data, $case);
      self::assertArrayHasKey('validation_errors', $error->data, $case);
    }

    $response = $call([['op' => 'update', 'id' => $this->ids['text'], 'values' => ['nope' => 'Changed']]]);
    self::assertInstanceOf(Response::class, $response);
    self::assertInstanceOf(CallToolResult::class, $response->result);
    self::assertTrue($response->result->isError);
    $content = json_decode((string) json_encode($response->result), true);
    self::assertIsArray($content);
    self::assertSame($this->message('content_block.mcp.errors.operations', ['%count%' => '1']), $content['content'][0]['text']);
    self::assertSame(['errors' => [[
      'operation' => 0,
      'op' => 'update',
      'block' => $this->ids['text'],
      'field' => 'nope',
      'message' => $this->message('content_block.mcp.errors.unknown_field', ['%field%' => 'nope', '%fields%' => 'title, body']),
    ]]], json_decode($content['content'][1]['text'], true));

    $response = $call([['op' => 'update', 'id' => $this->ids['text'], 'values' => ['title' => ['content' => 'Changed']]]]);
    self::assertInstanceOf(Response::class, $response);
    self::assertInstanceOf(CallToolResult::class, $response->result);
    self::assertFalse($response->result->isError);
    $this->doctrine()->clear();
    self::assertSame('Changed', $this->doctrine()->find(ComponentValue::class, $this->ids['title'])?->getContent());
  }

  /**
   * page
   * A page: a section with a text (title "Hello", body "<p>Welcome</p>"), and another text.
   *
   * @return void
   */
  private function page(): void
  {
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $section = $this->editorComponent('section', true);
    $text = $this->editorComponent('text', false, ['title' => 'title', 'body' => 'wysiwyg']);
    $root = $this->block($page, $section);
    $first = $this->block($page, $text, $root, 0);
    $title = $this->value($first, 'title', 'Hello');
    $body = $this->value($first, 'body', '<p>Welcome</p>');
    $other = $this->block($page, $text, $root, 1);
    $this->ids = ['page' => (string) $page->getId(), 'root' => $root->getId(), 'text' => $first->getId(), 'title' => $title->getId(), 'body' => $body->getId(), 'other' => $other->getId()];
  }
}
