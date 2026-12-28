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

use Austral\ContentBlockBundle\Tests\Bridge\Mcp\McpTestCase;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\WebPage;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\LockedPageObjectRight;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\PrivateTargetScope;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Article;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ArticleTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeGenerator;
use Austral\EntityFileBundle\File\Link\Generator;
use Austral\McpBundle\OAuth\Scope;
use Austral\McpBundle\Tool\ToolRegistry;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Mcp\Server\Capability\Discovery\SchemaValidator;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The tool <module>_blocks_update: the tool and its schema, its rights and its refusals, the safety of the blocks that
 * the operations do not touch, all or nothing, the symmetry with <module>_blocks_get.
 */
final class BlocksUpdateActionTest extends McpTestCase
{
  /**
   * @var array<string, string> ids of the page and of its blocks (page())
   */
  private array $ids = [];

  /**
   * @var array<string, EditorComponent> components of the page (page())
   */
  private array $components = [];

  /**
   * testTheTool
   * The modules with blocks; the areas of the form; not read only (scope mcp:write).
   *
   * @return void
   */
  public function testTheTool(): void
  {
    $this->mcpLogin('root');
    $registry = $this->service(ToolRegistry::class);

    $definition = $this->tool('pages_blocks_update')->getDefinition();
    self::assertSame(['master', 'hero', 'banner'], $definition->inputSchema['properties']['area']['enum'] ?? null);
    self::assertSame(['id', 'operations'], $definition->inputSchema['required'] ?? null);
    self::assertSame(['add', 'update', 'move', 'duplicate', 'remove'], $definition->inputSchema['properties']['operations']['items']['properties']['op']['enum'] ?? null);
    self::assertSame(50, $definition->inputSchema['properties']['operations']['maxItems'] ?? null);
    self::assertStringContainsString('pages_blocks_get', (string) $definition->description);
    self::assertStringContainsString('content_block_components', (string) $definition->description);
    self::assertNotTrue($definition->annotations?->readOnlyHint);
    self::assertSame(Scope::WRITE, $registry->requiredScope('pages_blocks_update'));
    self::assertSame('string', $this->tool('articles_blocks_update')->getDefinition()->inputSchema['properties']['language']['type'] ?? null);
    self::assertNull($registry->get('titles_blocks_update'), 'No editor of blocks in the form.');
    self::assertSame(['master'], $this->tool('pages-master_blocks_update')->getDefinition()->inputSchema['properties']['area']['enum'] ?? null);
    self::assertNull($registry->get('pages-hidden_blocks_update'), 'Every area excluded.');
    self::assertNull($registry->get('pages-read_blocks_update'), 'Disabled by the configuration.');
    self::assertNotNull($registry->get('pages-read_blocks_get'), 'The tool that reads stays.');
    self::assertNotNull($registry->get('pages-off_blocks_update'), 'Only the tool disabled is removed.');
  }

  /**
   * testTheInputSchema
   * The JSON Schema of the tool, as the MCP server checks the arguments: one object, the properties required by each
   * operation.
   *
   * @return void
   */
  public function testTheInputSchema(): void
  {
    $this->mcpLogin('root');
    $schema = $this->tool('pages_blocks_update')->getDefinition()->inputSchema;
    $validator = new SchemaValidator();
    $valid = static fn (array $arguments): bool => [] === $validator->validateAgainstJsonSchema(json_decode((string) json_encode($arguments)), $schema);

    self::assertTrue($valid(['id' => '1', 'operations' => [
      ['op' => 'add', 'component' => 'text', 'parent' => 'a1', 'index' => 0, 'values' => ['title' => 'Hello'], 'styles' => ['align' => ['base' => 'left', 'lg' => 'center']]],
      ['op' => 'add', 'library' => 'footer', 'parent' => null],
      ['op' => 'add', 'id' => 'b1', 'component' => 'section', 'blocks' => [['id' => 'b2', 'component' => 'text']], 'enabled' => true, 'fixed' => false],
      ['op' => 'add', 'component' => 'columns', 'slots' => ['left' => [['component' => 'text']]]],
      ['op' => 'update', 'id' => '@0', 'enabled' => false, 'variant' => null, 'styles' => ['align' => 'left'], 'fixed' => false, 'component' => 'text', 'anchor' => null, 'cssClass' => 'wide'],
      ['op' => 'move', 'id' => 'b2', 'parent' => 'a1', 'slot' => 'left', 'index' => 1],
      ['op' => 'move', 'id' => 'b2', 'parent' => null],
      ['op' => 'duplicate', 'id' => 'b2'],
      ['op' => 'remove', 'id' => 'b2'],
    ]]));
    self::assertFalse($valid(['id' => '1', 'operations' => []]), 'An operation at least.');
    self::assertFalse($valid(['id' => '1', 'operations' => [['op' => 'erase', 'id' => 'b2']]]), 'An unknown operation.');
    self::assertFalse($valid(['id' => '1', 'operations' => [['op' => 'move', 'id' => 'b2']]]), 'A move needs its parent.');
    self::assertFalse($valid(['id' => '1', 'operations' => [['op' => 'update', 'enabled' => true]]]), 'An update needs its block.');
    self::assertFalse($valid(['id' => '1', 'operations' => [['op' => 'remove', 'id' => 'b2', 'colour' => 'red']]]), 'An unknown property.');
    self::assertFalse($valid(['id' => '1', 'operations' => [['op' => 'update', 'id' => 'b2', 'styles' => ['align' => ['lg' => 'center']]]]]), 'The base of the styles by breakpoint.');
  }

  /**
   * testAnUpdateKeepsTheOtherBlocks
   * Safety of the data: an update of one value of one block leaves every other block (an image, a file, a library, a
   * slot, a group, a date, a link), value, row, setting and area as it is: the submission of the editor has every
   * block of the area.
   *
   * @return void
   */
  public function testAnUpdateKeepsTheOtherBlocks(): void
  {
    $this->page();
    $this->save();
    $before = $this->snapshot();
    self::assertCount(10, array_filter(array_keys($before), static fn (string $key): bool => str_starts_with($key, 'c:')));
    static::getContainer()->set(Generator::class, new FakeGenerator());
    $this->mcpLogin('root');

    $this->call('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => [
      ['op' => 'update', 'id' => $this->ids['text'], 'values' => ['title' => ['tag' => 'h2', 'content' => 'Changed']]],
    ]]);

    $after = $this->snapshot();
    $title = 'v:'.$this->ids['title'];
    self::assertSame('Changed', $after[$title][3]);
    $after[$title][3] = $before[$title][3];
    self::assertSame($before, $after, 'Every other block, value, row, file and setting is kept.');
  }

  /**
   * testTheBlocksReadAreSentBackWithoutChange
   * Symmetry: the blocks read by <module>_blocks_get (images, files, objects, a button, a wysiwyg with a link, responsive
   * styles, a library, a slot, a group, the container added by an area) sent back as they are by update operations
   * change nothing.
   *
   * @return void
   */
  public function testTheBlocksReadAreSentBackWithoutChange(): void
  {
    $this->page();
    $this->save();
    $before = $this->snapshot();
    static::getContainer()->set(Generator::class, new FakeGenerator());
    $this->mcpLogin('root');

    foreach (['master' => 8, 'banner' => 1] as $area => $count)
    {
      $read = self::json($this->call('pages_blocks_get', ['id' => $this->ids['page'], 'area' => $area]));
      $operations = $this->updates($read['blocks']);
      self::assertCount($count, $operations, $area);

      $result = self::json($this->call('pages_blocks_update', ['id' => $this->ids['page'], 'area' => $area, 'operations' => $operations]));

      self::assertSame($read['blocks'], $result['blocks'], $area);
    }
    self::assertSame($before, $this->snapshot(), 'Nothing changed in the database.');
    self::assertSame([], $this->imports, 'No file imported.');
  }

  /**
   * testTheDataThatTheEditorDidNotSave
   * Blocks that the editor never saved (positions with holes, no variant): sent back without change, only their
   * positions and their variant are written, as the admin writes them.
   *
   * @return void
   */
  public function testTheDataThatTheEditorDidNotSave(): void
  {
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $section = $this->editorComponent('section', true);
    $text = $this->editorComponent('text', false, ['title' => 'title']);
    $text->setVariants(['light' => ['label' => 'Light', 'default' => true], 'dark' => ['label' => 'Dark', 'default' => false]]);
    $root = $this->block($page, $section, null, 3);
    $first = $this->block($page, $text, $root, 5);
    $this->value($first, 'title', 'Hello');
    $second = $this->block($page, $text, $root, 9);
    $this->save();
    $before = $this->snapshot();
    $this->mcpLogin('root');
    $read = self::json($this->call('pages_blocks_get', ['id' => $page->getId()]));

    $this->call('pages_blocks_update', ['id' => $page->getId(), 'operations' => $this->updates($read['blocks'])]);

    $after = $this->snapshot();
    $expected = $before;
    $expected['c:'.$root->getId()][3] = 0;
    $expected['c:'.$first->getId()][3] = 0;
    $expected['c:'.$first->getId()][5] = 'light';
    $expected['c:'.$second->getId()][3] = 1;
    $expected['c:'.$second->getId()][5] = 'light';
    self::assertSame($expected, $after, 'Only the positions and the variants.');
  }

  /**
   * testAllOrNothing
   * An error of one operation, and nothing is saved, even the operations before it; an error of the validation of the
   * editor too.
   *
   * @return void
   */
  public function testAllOrNothing(): void
  {
    $this->page();
    $this->save();
    $before = $this->snapshot();
    $this->mcpLogin('root');

    $exception = $this->failure('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => [
      ['op' => 'update', 'id' => $this->ids['text'], 'values' => ['title' => ['content' => 'Changed']]],
      ['op' => 'add', 'component' => 'text', 'parent' => $this->ids['root']],
      ['op' => 'remove', 'id' => 'unknown'],
    ]]);

    self::assertSame('content_block.mcp.errors.operations', $exception->getMessageKey());
    self::assertSame([['operation' => 2, 'op' => 'remove', 'block' => null, 'field' => null, 'message' => $this->message('content_block.mcp.errors.unknown_block', ['%block%' => 'unknown'])]], $exception->getDetails()['errors'] ?? null);
    self::assertSame($before, $this->snapshot());

    $this->mcpLogin('root');
    $exception = $this->failure('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => [
      ['op' => 'update', 'id' => $this->ids['text'], 'values' => ['title' => ['content' => 'Changed']]],
      ['op' => 'add', 'component' => 'text', 'parent' => $this->ids['root'], 'values' => ['title' => ['content' => 'New']]],
      ['op' => 'remove', 'id' => $this->ids['disabled']],
      ['op' => 'update', 'id' => $this->ids['list'], 'anchor' => '1 invalid'],
    ]]);
    self::assertSame([['operation' => 3, 'op' => 'update', 'block' => $this->ids['list'], 'field' => null, 'message' => $this->message('content_block.editor.errors.anchor')]], $exception->getDetails()['errors'] ?? null);
    // A flush later in the request saves nothing of the call
    $this->doctrine()->flush();
    self::assertSame($before, $this->snapshot());
  }

  /**
   * testAFieldThatIsNotValid
   * The errors of the validation of the editor, by operation, block and field (a row by its index in the rows sent).
   *
   * @return void
   */
  public function testAFieldThatIsNotValid(): void
  {
    $this->page();
    foreach ($this->components['text']->getFields() as $field)
    {
      $field->setIsRequired('title' === $field->getKeyname());
    }
    // The text of the slot, not changed by the call, is valid
    $slotted = $this->doctrine()->getUnitOfWork()->getScheduledEntityInsertions();
    foreach ($slotted as $entity)
    {
      if ($entity instanceof Component && 'left' === $entity->getSlot())
      {
        $this->value($entity, 'title', 'Left');
      }
    }
    $this->save();
    $this->mcpLogin('root');

    $exception = $this->failure('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => [
      ['op' => 'add', 'component' => 'text', 'parent' => $this->ids['root'], 'values' => ['title' => ['content' => 'New']]],
      ['op' => 'update', 'id' => $this->ids['text'], 'values' => ['title' => ['content' => '  ']]],
      ['op' => 'update', 'id' => $this->ids['list'], 'values' => ['items' => [['row' => 0, 'values' => ['label' => 'First']], ['values' => ['size' => 'huge']]]]],
    ]]);

    $errors = $exception->getDetails()['errors'] ?? null;
    self::assertIsArray($errors);
    self::assertContains(['operation' => 1, 'op' => 'update', 'block' => $this->ids['text'], 'field' => 'title', 'message' => $this->message('content_block.editor.errors.required', ['%name%' => 'Title'])], $errors);
    self::assertContains(['operation' => 2, 'op' => 'update', 'block' => $this->ids['list'], 'field' => 'items[1].size', 'message' => 'The selected choice is invalid.'], $errors);
    self::assertCount(2, $errors, 'The block added is valid.');
  }

  /**
   * testAPlacementIsRefused
   * The placement rules of the editor, checked at once: a component that the container does not accept, a component
   * restricted to another area, a block that cannot receive blocks.
   *
   * @return void
   */
  public function testAPlacementIsRefused(): void
  {
    $this->page();
    $this->components['section']->setAccepts(['components' => ['text']]);
    $this->editorComponent('quote')->setRestrictions([['value' => 'WebPage:all', 'condition' => 'include', 'area' => 'sidebar', 'container' => 'all']]);
    $this->save();
    $this->mcpLogin('root');
    $placement = fn (string $name, string $reason): string => $this->message('content_block.editor.errors.placement', ['%name%' => $name, '%reason%' => $this->message("content_block.placement.{$reason}")]);
    $errors = fn (array $operations): array => $this->failure('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => $operations])->getDetails()['errors'] ?? [];

    self::assertSame([['operation' => 1, 'op' => 'move', 'block' => $this->ids['list'], 'field' => null, 'message' => $placement('Cards', 'container_required')]], $errors([
      ['op' => 'add', 'component' => 'text', 'parent' => $this->ids['root']],
      ['op' => 'move', 'id' => $this->ids['list'], 'parent' => null],
    ]));
    self::assertSame([['operation' => 0, 'op' => 'add', 'block' => null, 'field' => null, 'message' => $placement('Cards', 'not_accepted')]], $errors([['op' => 'add', 'component' => 'cards', 'parent' => $this->ids['root']]]));
    $exception = $this->failure('pages_blocks_update', ['id' => $this->ids['page'], 'area' => 'hero', 'operations' => [['op' => 'add', 'component' => 'quote', 'parent' => $this->ids['hero']]]]);
    self::assertSame([['operation' => 0, 'op' => 'add', 'block' => null, 'field' => null, 'message' => $placement('Quote', 'restriction')]], $exception->getDetails()['errors'] ?? null, 'Restricted to another area.');
    self::assertSame($this->message('content_block.mcp.errors.parent', ['%block%' => 'Text']), $errors([['op' => 'add', 'component' => 'text', 'parent' => $this->ids['text']]])[0]['message'] ?? null);
  }

  /**
   * testTheContainerAddedByTheArea
   * "fixed" is read only: the container added by the area is never removed, moved nor duplicated; it can be changed.
   *
   * @return void
   */
  public function testTheContainerAddedByTheArea(): void
  {
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $this->editorComponent('hero', true, ['title' => 'title']);
    $this->save();
    $this->mcpLogin('root');
    $fixed = $this->call('pages_blocks_get', ['id' => $page->getId(), 'area' => 'banner'])['blocks'][0]['id'];

    foreach ([['op' => 'remove', 'id' => $fixed], ['op' => 'duplicate', 'id' => $fixed], ['op' => 'move', 'id' => $fixed, 'parent' => null, 'index' => 0]] as $operation)
    {
      $errors = $this->failure('pages_blocks_update', ['id' => $page->getId(), 'area' => 'banner', 'operations' => [$operation]])->getDetails()['errors'] ?? [];
      self::assertSame($this->message('content_block.mcp.errors.fixed', ['%block%' => 'Hero']), $errors[0]['message'] ?? null, $operation['op']);
    }
    $errors = $this->failure('pages_blocks_update', ['id' => $page->getId(), 'area' => 'banner', 'operations' => [['op' => 'update', 'id' => $fixed, 'fixed' => false]]])->getDetails()['errors'] ?? [];
    self::assertSame($this->message('content_block.mcp.errors.fixed_read_only'), $errors[0]['message'] ?? null);

    $result = self::json($this->call('pages_blocks_update', ['id' => $page->getId(), 'area' => 'banner', 'operations' => [
      ['op' => 'update', 'id' => $fixed, 'fixed' => true, 'component' => 'hero', 'values' => ['title' => ['content' => 'Welcome']]],
    ]]));
    self::assertTrue($result['blocks'][0]['fixed']);
    self::assertSame('Welcome', $result['blocks'][0]['values']['title']['content']);
    self::assertSame([['op' => 'update', 'id' => $result['blocks'][0]['id']]], $result['operations'], 'The container saved: the id of its Component.');
  }

  /**
   * testAnExcludedArea
   *
   * @return void
   */
  public function testAnExcludedArea(): void
  {
    $this->page();
    $this->save();
    $this->mcpLogin('root');

    $exception = $this->failure('pages-master_blocks_update', ['id' => $this->ids['page'], 'area' => 'hero', 'operations' => [['op' => 'add', 'component' => 'hero']]]);

    self::assertSame('content_block.mcp.errors.unknown_area', $exception->getMessageKey());
    self::assertSame(['%area%' => 'hero', '%areas%' => 'master'], $exception->getParameters());
  }

  /**
   * testTheRightEdit
   * The right "edit" of the module (no tool without it) and on the entity (rights by object of the module).
   *
   * @return void
   */
  public function testTheRightEdit(): void
  {
    $this->page();
    $locked = new WebPage(LockedPageObjectRight::LOCKED.' page');
    $this->doctrine()->persist($locked);
    $this->user('reader', UserInterface::USER_TYPE_ADMIN, ['ROLE_PAGES']);
    $this->user('writer', UserInterface::USER_TYPE_ADMIN, ['ROLE_LOCKED_PAGES', 'ROLE_LOCKED_PAGES_EDIT']);
    $this->save();

    $this->mcpLogin('reader');
    $registry = $this->service(ToolRegistry::class);
    self::assertNotNull($registry->get('pages_blocks_get'));
    self::assertNull($registry->get('pages_blocks_update'), 'The right "edit" of the module.');

    $this->mcpLogin('writer');
    self::assertSame('master', $this->call('locked_blocks_get', ['id' => $locked->getId()])['area'], 'The page is seen.');
    $exception = $this->failure('locked_blocks_update', ['id' => $locked->getId(), 'operations' => [['op' => 'add', 'component' => 'section']]]);
    self::assertSame('mcp.errors.not_found', $exception->getMessageKey(), 'The right "edit" on the entity.');
    self::assertSame(0, \count($this->doctrine()->getRepository(Component::class)->findBy(['objectId' => $locked->getId()])));
  }

  /**
   * testTheScopeRead
   * An OAuth token with the scope mcp:read only: no tool that changes the blocks.
   *
   * @return void
   */
  public function testTheScopeRead(): void
  {
    $this->mcpLogin('root');
    $request = $this->service(RequestStack::class)->getMainRequest();
    self::assertNotNull($request);
    $request->attributes->set(Scope::ATTRIBUTE, [Scope::READ]);
    $registry = $this->service(ToolRegistry::class);
    $registry->reset();

    $names = array_keys($registry->all());
    self::assertContains('pages_blocks_get', $names);
    self::assertNotContains('pages_blocks_update', $names);

    $request->attributes->set(Scope::ATTRIBUTE, [Scope::READ, Scope::WRITE]);
    $registry->reset();
    self::assertContains('pages_blocks_update', array_keys($registry->all()));
  }

  /**
   * testTheLanguageOfATranslatedEntity
   * The blocks of the translation of the language; a language without translation is refused, nothing is changed.
   *
   * @return void
   */
  public function testTheLanguageOfATranslatedEntity(): void
  {
    $text = $this->editorComponent('text', false, ['title' => 'title']);
    $section = $this->editorComponent('section', true);
    $article = new Article();
    $this->doctrine()->persist($article);
    $blocks = [];
    foreach (['fr' => 'Bonjour', 'it' => 'Ciao'] as $language => $title)
    {
      $translate = $article->createNewTranslateByLanguage();
      self::assertInstanceOf(ArticleTranslate::class, $translate);
      $translate->setLanguage($language)->setIsReferent('fr' === $language);
      $article->addTranslateByLanguage($translate);
      $this->doctrine()->persist($translate);
      $blocks[$language] = $this->block($translate, $text, $this->block($translate, $section));
      $this->value($blocks[$language], 'title', $title);
    }
    $this->save();
    $this->mcpLogin('root');

    $exception = $this->failure('articles_blocks_update', ['id' => $article->getId(), 'language' => 'en', 'operations' => [['op' => 'remove', 'id' => $blocks['fr']->getId()]]]);
    self::assertSame('mcp.errors.language_unavailable', $exception->getMessageKey());
    self::assertSame(['%language%' => 'en', '%languages%' => 'fr, it'], $exception->getParameters());

    $result = self::json($this->call('articles_blocks_update', ['id' => $article->getId(), 'language' => 'it', 'operations' => [
      ['op' => 'update', 'id' => $blocks['it']->getId(), 'values' => ['title' => ['content' => 'Buongiorno']]],
    ]]));
    self::assertSame('it', $result['language']);
    self::assertSame('Buongiorno', $result['blocks'][0]['blocks'][0]['values']['title']['content']);
    self::assertSame('Bonjour', $this->call('articles_blocks_get', ['id' => $article->getId(), 'language' => 'fr'])['blocks'][0]['blocks'][0]['values']['title']['content'] ?? null);

    $this->failure('articles_blocks_update', ['id' => $article->getId(), 'language' => 'it', 'operations' => [['op' => 'remove', 'id' => $blocks['fr']->getId()]]]);
    self::assertNotNull($this->doctrine()->find(Component::class, $blocks['fr']->getId()), 'A block of another translation is not in the area.');
  }

  /**
   * testTheScopesOfTheTargets
   * An object or an internal link to an entity that the user may not choose is refused (TargetScopeInterface), with
   * the error of an entity that does not exist; a reference already stored is kept as it is.
   *
   * @return void
   */
  public function testTheScopesOfTheTargets(): void
  {
    $page = $this->page();
    $private = new WebPage(PrivateTargetScope::PRIVATE.' page');
    $this->doctrine()->persist($private);
    $article = new Article();
    new \ReflectionProperty(Article::class, 'id')->setValue($article, 'private-article');
    $this->doctrine()->persist($article);
    $card = $this->editorComponent('related', false, ['link' => 'button', 'related' => 'objects', 'body' => 'wysiwyg']);
    $block = $this->block($page, $card, $this->doctrine()->find(Component::class, $this->ids['root']), 9);
    $this->value($block, 'link', 'Read')->setLinkType('internal')->setLinkEntityKey("WebPage:{$private->getId()}");
    $this->value($block, 'related', null)->setDataValue('objectIds', ['Article:private-article']);
    $this->value($block, 'body', "<p><a href=\"#INTERNAL_LINK_WebPage:{$private->getId()}#\">Private</a></p>");
    $this->save();
    $this->mcpLogin('root');
    $id = $block->getId();
    $update = fn (array $values): array => $this->failure('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => [['op' => 'update', 'id' => $id, 'values' => $values]]])->getDetails()['errors'] ?? [];
    $unavailable = fn (string $reference): string => $this->message('content_block.mcp.errors.reference_unavailable', ['%reference%' => $reference]);
    $other = new WebPage(PrivateTargetScope::PRIVATE.' other');
    $this->doctrine()->persist($other);
    $this->doctrine()->flush();

    self::assertSame([['operation' => 0, 'op' => 'update', 'block' => $id, 'field' => 'body', 'message' => $unavailable("WebPage:{$other->getId()}")]], $update(['body' => "<p><a href=\"#INTERNAL_LINK_WebPage:{$other->getId()}#\">x</a></p>"]));
    self::assertSame($unavailable('WebPage:unknown'), $update(['link' => ['linkEntityKey' => 'WebPage:unknown']])[0]['message'] ?? null, 'The same error for an entity that does not exist.');
    self::assertSame($unavailable("WebPage:{$other->getId()}"), $update(['link' => ['linkEntityKey' => "WebPage:{$other->getId()}"]])[0]['message'] ?? null);

    // The references already stored are kept: the list of objects completed, the link and the wysiwyg changed
    $result = self::json($this->call('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => [
      ['op' => 'update', 'id' => $id, 'values' => [
        'link' => ['content' => 'Read more', 'linkEntityKey' => "WebPage:{$private->getId()}"],
        'related' => ['Article:private-article'],
        'body' => "<p>Read <a href=\"#INTERNAL_LINK_WebPage:{$private->getId()}#\">the page</a></p>",
      ]],
    ]]));
    $values = $result['blocks'][0]['blocks'][array_search($id, array_column($result['blocks'][0]['blocks'], 'id'), true)]['values'];
    self::assertSame(['Read more', "WebPage:{$private->getId()}"], [$values['link']['content'], $values['link']['linkEntityKey']]);
    self::assertSame(['Article:private-article'], $values['related']);
    self::assertStringContainsString("#INTERNAL_LINK_WebPage:{$private->getId()}#", $values['body']);
  }

  /**
   * testTheInternalLinksOfAWysiwyg
   * A link "#INTERNAL_LINK_<Class>:<id>#" written by the AI is stored, read back as it was sent, and survives the
   * cleaning of the HTML; a link that does not have the short form of a target is refused.
   *
   * @return void
   */
  public function testTheInternalLinksOfAWysiwyg(): void
  {
    $this->page();
    $this->save();
    $this->mcpLogin('root');
    $html = "<p>See <a href=\"#INTERNAL_LINK_WebPage:{$this->ids['contact']}#\">the contact page</a><script>alert(1)</script></p>";

    $result = self::json($this->call('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => [
      ['op' => 'update', 'id' => $this->ids['text'], 'values' => ['body' => $html]],
    ]]));

    $body = $result['blocks'][0]['blocks'][0]['values']['body'];
    self::assertSame("<p>See <a href=\"#INTERNAL_LINK_WebPage:{$this->ids['contact']}#\" rel=\"noopener noreferrer\">the contact page</a></p>", $body);
    self::assertSame($body, $this->doctrine()->find(ComponentValue::class, $this->ids['body'])?->getContent(), 'Stored with the key of the target, as the admin stores it.');
    self::assertSame($body, $this->call('pages_blocks_get', ['id' => $this->ids['page']])['blocks'][0]['blocks'][0]['values']['body'], 'Read back as sent.');

    foreach ([
      'a namespace' => ['<p>#INTERNAL_LINK_App\Entity\Page:1#</p>', $this->message('content_block.mcp.errors.reference_invalid', ['%reference%' => 'App\Entity\Page:1'])],
      'the 3.x form' => ['<p>#INTERNAL_LINK_WebPage::1#</p>', $this->message('content_block.mcp.errors.reference_invalid', ['%reference%' => 'WebPage::1'])],
      'an unknown class' => ['<p>#INTERNAL_LINK_Unknown:1#</p>', $this->message('content_block.mcp.errors.reference_not_link', ['%reference%' => 'Unknown:1'])],
      'not ended' => ['<p>#INTERNAL_LINK_WebPage:1</p>', $this->message('content_block.mcp.errors.internal_link')],
    ] as $case => [$invalid, $message])
    {
      $errors = $this->failure('pages_blocks_update', ['id' => $this->ids['page'], 'operations' => [['op' => 'update', 'id' => $this->ids['text'], 'values' => ['body' => $invalid]]]])->getDetails()['errors'] ?? [];
      self::assertSame([['operation' => 0, 'op' => 'update', 'block' => $this->ids['text'], 'field' => 'body', 'message' => $message]], $errors, $case);
    }
  }

  /**
   * page
   * A page and its blocks (ids and components kept).
   * - area "master": a section ("root") with a text ("text": title, body with a link to the page "Contact"; a variant
   *   and a responsive style), a list of cards ("list": rows "First" and "Second", a label and a size by row), a
   *   disabled text, a card (an image, a file, a button with an internal link, objects, a date), a library, a layout
   *   block (slots "left" and "right", their groups, a text in "left");
   * - area "banner": its container "hero", added by the area (fixed);
   * - area "hero": a container "hero".
   * As the editor saves them: positions from 0, variants written, the values of the groups.
   *
   * @return WebPage
   */
  private function page(): WebPage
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
    $text = $this->editorComponent('text', false, ['title' => 'title', 'body' => 'wysiwyg']);
    $text->setVariants(['light' => ['label' => 'Light', 'default' => true], 'dark' => ['label' => 'Dark', 'default' => false]]);
    $text->setStyleAxes(['align' => ['values' => ['left' => 'Left', 'center' => 'Center'], 'default' => 'left']]);
    $cards = $this->editorComponent('cards');
    $items = $this->field($cards, 'items', 'list');
    $this->field($cards, 'label', 'text', [], $items);
    $this->field($cards, 'size', 'choice', ['choices' => ['small' => 'Small', 'large' => 'Large']], $items);
    $card = $this->editorComponent('card', false, ['picture' => 'image', 'document' => 'file', 'link' => 'button', 'related' => 'objects', 'when' => 'date']);
    $columns = $this->editorComponent('columns');
    $this->field($columns, 'left', 'group', ['slot' => true]);
    $this->field($columns, 'right', 'group', ['slot' => true]);
    $hero = $this->editorComponent('hero', true);

    $root = $this->block($page, $section);
    $first = $this->block($page, $text, $root, 0);
    $first->setVariant('dark')->setAnchor('intro')->setStyles(['align' => ['base' => 'center', 'lg' => 'left']]);
    $title = $this->value($first, 'title', 'Hello')->setDataValue('tag', 'h2');
    $body = $this->value($first, 'body', "<p>Welcome, <a href=\"#INTERNAL_LINK_WebPage:{$contact->getId()}#\">contact us</a></p>");
    $list = $this->block($page, $cards, $root, 1);
    $listValue = $this->value($list, 'items', null);
    $this->value($list, 'label', 'First')->setParent($listValue)->setRow(0);
    $this->value($list, 'label', 'Second')->setParent($listValue)->setRow(1);
    $this->value($list, 'size', 'small')->setParent($listValue)->setRow(1);
    $disabled = $this->block($page, $text, $root, 2);
    $disabled->setIsEnabled(false)->setVariant('light')->setStyles(['align' => 'left']);
    $this->value($disabled, 'title', 'Hidden');
    $cardBlock = $this->block($page, $card, $root, 3);
    $this->value($cardBlock, 'picture', null)->setImage('picture.jpg')->setImageAlt('A picture');
    $this->value($cardBlock, 'document', null)->setFile('guide.pdf');
    $this->value($cardBlock, 'link', 'Contact')->setLinkType('internal')->setLinkEntityKey("WebPage:{$contact->getId()}");
    $this->value($cardBlock, 'related', null)->setDataValue('objectIds', ["Article:{$article->getId()}"]);
    $this->value($cardBlock, 'when', null)->setDate(new \DateTime('2026-12-28'));
    $placed = new Component();
    $placed->setLibrary($library)->setPosition(4);
    $page->addComponent('master', $placed);
    $root->addChild($placed);
    $this->doctrine()->persist($placed);
    $layout = $this->block($page, $columns, $root, 5);
    $this->value($layout, 'left', null);
    $this->value($layout, 'right', null);
    $this->block($page, $text, $layout, 0, 'master', 'left')->setVariant('light')->setStyles(['align' => 'left']);
    $this->block($page, $hero, null, 0, 'banner');
    $heroBlock = $this->block($page, $hero, null, 0, 'hero');
    $this->components = ['section' => $section, 'text' => $text, 'cards' => $cards];
    $this->ids = [
      'page' => (string) $page->getId(),
      'contact' => (string) $contact->getId(),
      'root' => $root->getId(),
      'text' => $first->getId(),
      'title' => $title->getId(),
      'body' => $body->getId(),
      'list' => $list->getId(),
      'disabled' => $disabled->getId(),
      'hero' => $heroBlock->getId(),
    ];

    return $page;
  }

  /**
   * updates
   * Update operations of the blocks read, as they are read, without their blocks.
   *
   * @param list<array<string, mixed>> $blocks
   *
   * @return list<array<string, mixed>>
   */
  private function updates(array $blocks): array
  {
    $operations = [];
    foreach ($blocks as $block)
    {
      $operations[] = ['op' => 'update'] + array_diff_key($block, ['blocks' => true, 'slots' => true]);
      $operations = [...$operations, ...$this->updates($block['blocks'] ?? [])];
      foreach ($block['slots'] ?? [] as $children)
      {
        $operations = [...$operations, ...$this->updates($children)];
      }
    }

    return $operations;
  }

  /**
   * snapshot
   * Every block and value of the database, as stored.
   *
   * @return array<string, list<mixed>>
   */
  private function snapshot(): array
  {
    $this->doctrine()->clear();
    $rows = [];
    foreach ($this->doctrine()->getRepository(Component::class)->findAll() as $component)
    {
      $rows['c:'.$component->getId()] = [$component->getArea(), $component->getParent()?->getId(), $component->getSlot(), $component->getPosition(), $component->getIsEnabled(), $component->getVariant(), $component->getStyles(), $component->getAnchor(), $component->getCssClass(), $component->getLibrary()?->getId()];
    }
    foreach ($this->doctrine()->getRepository(ComponentValue::class)->findAll() as $value)
    {
      $rows['v:'.$value->getId()] = [
        $value->getComponent()->getId(), $value->getParent()?->getId(), $value->getRow(), $value->getContent(), $value->getData(), $value->getImage(), $value->getImageAlt(),
        $value->getFile(), $value->getDate()?->format('c'), $value->getLinkType(), $value->getLinkEntityKey(), $value->getLinkUrl(),
      ];
    }
    ksort($rows);

    return $rows;
  }
}
