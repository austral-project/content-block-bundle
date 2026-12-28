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

use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorStateFactory;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ComponentsCatalogTool;
use Austral\ContentBlockBundle\Tests\Bridge\Mcp\McpTestCase;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\WebPage;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Article;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ArticleTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeGenerator;
use Austral\EntityFileBundle\File\Link\Generator;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\OAuth\Scope;
use Austral\McpBundle\Tool\ToolRegistry;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The tool <module>_blocks_get: the blocks of an area of an entity, read from the editor of the form of its module.
 */
final class BlocksGetActionTest extends McpTestCase
{
  /**
   * testTheToolOfTheModulesWithBlocks
   * Only the modules whose form has an editor of blocks; the areas of the form; read only.
   *
   * @return void
   */
  public function testTheToolOfTheModulesWithBlocks(): void
  {
    $this->mcpLogin('root');
    $registry = $this->service(ToolRegistry::class);
    $names = array_keys($registry->all());

    self::assertContains('pages_blocks_get', $names);
    self::assertContains('articles_blocks_get', $names);
    self::assertContains('titles_list', $names, 'The pages, without the editor of their blocks in this form.');
    self::assertNotContains('titles_blocks_get', $names);
    $definition = $this->tool('pages_blocks_get')->getDefinition();
    self::assertSame(['master', 'hero', 'banner'], $definition->inputSchema['properties']['area']['enum'] ?? null);
    self::assertSame(['id'], $definition->inputSchema['required'] ?? null);
    self::assertArrayNotHasKey('language', $definition->inputSchema['properties']);
    self::assertStringContainsString('content_block_components', (string) $definition->description);
    self::assertTrue($definition->annotations?->readOnlyHint);
    self::assertSame(Scope::READ, $registry->requiredScope('pages_blocks_get'));
    $articles = $this->tool('articles_blocks_get')->getDefinition();
    self::assertSame('string', $articles->inputSchema['properties']['language']['type'] ?? null, 'A translated module.');
    self::assertSame(['master', 'sidebar'], $articles->inputSchema['properties']['area']['enum'] ?? null);
  }

  /**
   * testTheRightListOfTheModule
   *
   * @return void
   */
  public function testTheRightListOfTheModule(): void
  {
    $this->mcpLogin('editor');
    self::assertNotNull($this->service(ToolRegistry::class)->get('pages_blocks_get'));
    self::assertNull($this->service(ToolRegistry::class)->get('articles_blocks_get'), 'No right on the articles.');

    $this->mcpLogin('visitor');
    self::assertNull($this->service(ToolRegistry::class)->get('pages_blocks_get'));
  }

  /**
   * testTheBlocksOfAPage
   * The blocks nested in their order, a disabled block included, their settings and values (the rows of a list, an
   * image by the URL of its file); what can be added at each place.
   *
   * @return void
   */
  public function testTheBlocksOfAPage(): void
  {
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $section = $this->editorComponent('section', true);
    $text = $this->editorComponent('text', false, ['title' => 'title', 'body' => 'wysiwyg']);
    $text->setVariants(['light' => ['label' => 'Light', 'default' => true], 'dark' => ['label' => 'Dark', 'default' => false]]);
    $text->setStyleAxes(['align' => ['values' => ['left' => 'Left', 'center' => 'Center'], 'default' => 'left']]);
    $cards = $this->editorComponent('cards');
    $items = $this->field($cards, 'items', 'list');
    $this->field($cards, 'label', 'text', [], $items);
    $this->field($cards, 'picture', 'image', [], $items);
    $root = $this->block($page, $section);
    $first = $this->block($page, $text, $root, 1);
    $first->setVariant('dark')->setStyles(['align' => ['base' => 'center', 'lg' => 'left']])->setAnchor('intro')->setCssClass('is-wide');
    $this->value($first, 'title', 'Hello')->setDataValue('tag', 'h2');
    $this->value($first, 'body', '<p>Welcome</p>');
    $disabled = $this->block($page, $text, $root, 2);
    $disabled->setIsEnabled(false);
    $this->value($disabled, 'title', 'Hidden');
    $list = $this->block($page, $cards, $root, 3);
    $listValue = $this->value($list, 'items', null);
    $this->value($list, 'label', 'First')->setParent($listValue)->setRow(0);
    $picture = $this->value($list, 'picture', null)->setImage('first.jpg')->setImageAlt('The first card')->setParent($listValue)->setRow(0);
    $this->value($list, 'label', 'Second')->setParent($listValue)->setRow(1);
    $this->save();
    // The URLs of the files without the files on the disk
    static::getContainer()->set(Generator::class, new FakeGenerator());
    $this->mcpLogin('root');

    $result = self::json($this->call('pages_blocks_get', ['id' => $page->getId()]));

    self::assertSame($page->getId(), $result['id']);
    self::assertSame('Home', $result['label']);
    self::assertSame('master', $result['area'], 'The area "master" by default.');
    self::assertArrayNotHasKey('language', $result);
    self::assertSame([
      [
        'id' => $root->getId(),
        'component' => 'section',
        'enabled' => true,
        'fixed' => false,
        'variant' => null,
        'styles' => [],
        'anchor' => null,
        'cssClass' => null,
        'values' => [],
        'blocks' => [
          [
            'id' => $first->getId(),
            'component' => 'text',
            'enabled' => true,
            'fixed' => false,
            'variant' => 'dark',
            'styles' => ['align' => ['base' => 'center', 'lg' => 'left']],
            'anchor' => 'intro',
            'cssClass' => 'is-wide',
            'values' => ['title' => ['tag' => 'h2', 'content' => 'Hello'], 'body' => '<p>Welcome</p>'],
          ],
          [
            'id' => $disabled->getId(),
            'component' => 'text',
            'enabled' => false,
            'fixed' => false,
            'variant' => 'light',
            'styles' => ['align' => 'left'],
            'anchor' => null,
            'cssClass' => null,
            'values' => ['title' => ['tag' => null, 'content' => 'Hidden'], 'body' => null],
          ],
          [
            'id' => $list->getId(),
            'component' => 'cards',
            'enabled' => true,
            'fixed' => false,
            'variant' => null,
            'styles' => [],
            'anchor' => null,
            'cssClass' => null,
            'values' => ['items' => [
              ['row' => 0, 'values' => ['label' => 'First', 'picture' => ['url' => "https://www.austral.test/download/{$picture->getId()}/first.jpg", 'alt' => 'The first card']]],
              ['row' => 1, 'values' => ['label' => 'Second', 'picture' => null]],
            ]],
          ],
        ],
      ],
    ], $result['blocks']);
    self::assertSame([
      ['parent' => null, 'slot' => null, 'components' => ['section'], 'libraries' => []],
      ['parent' => $root->getId(), 'slot' => null, 'components' => ['cards', 'text'], 'libraries' => []],
    ], $result['allowed']);
  }

  /**
   * testTheAreasExcludedByTheModule
   * "fields.exclude": [contentBlocks_<area>] of the MCP module: the area is neither offered nor read; no tool when
   * every area is excluded, nor when the tool is disabled ("extra_actions": {blocks_get: false}); "actions" does not
   * remove it.
   *
   * @return void
   */
  public function testTheAreasExcludedByTheModule(): void
  {
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $this->save();
    $this->mcpLogin('root');
    $registry = $this->service(ToolRegistry::class);

    self::assertSame(['master'], $this->tool('pages-master_blocks_get')->getDefinition()->inputSchema['properties']['area']['enum'] ?? null);
    self::assertSame('master', $this->call('pages-master_blocks_get', ['id' => $page->getId()])['area']);
    try
    {
      $this->call('pages-master_blocks_get', ['id' => $page->getId(), 'area' => 'hero']);
      self::fail('An area excluded by the MCP module was read.');
    }
    catch (McpToolException $exception)
    {
      self::assertSame('content_block.mcp.errors.unknown_area', $exception->getMessageKey());
      self::assertSame(['%area%' => 'hero', '%areas%' => 'master'], $exception->getParameters());
    }
    self::assertNull($registry->get('pages-hidden_blocks_get'), 'Every area excluded.');
    self::assertNotNull($registry->get('pages-hidden_list'));
    self::assertNull($registry->get('pages-off_blocks_get'), 'Disabled by the configuration.');
    self::assertNotNull($registry->get('pages-off_list'));
  }

  /**
   * testTheScopeRead
   * An OAuth token with the scope mcp:read only: the tools of the blocks are read only, the tools that change the
   * content are not granted.
   *
   * @return void
   */
  public function testTheScopeRead(): void
  {
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $this->save();
    $this->mcpLogin('root');
    $request = $this->service(RequestStack::class)->getMainRequest();
    self::assertNotNull($request);
    $request->attributes->set(Scope::ATTRIBUTE, [Scope::READ]);
    $registry = $this->service(ToolRegistry::class);
    $registry->reset();

    $names = array_keys($registry->all());
    self::assertContains('pages_blocks_get', $names);
    self::assertContains(ComponentsCatalogTool::NAME, $names);
    self::assertNotContains('titles_update', $names, 'mcp:write is needed.');
    self::assertSame('master', $this->call('pages_blocks_get', ['id' => $page->getId()])['area']);

    $request->attributes->set(Scope::ATTRIBUTE, [Scope::WRITE]);
    $registry->reset();
    self::assertContains('titles_update', array_keys($registry->all()));
  }

  /**
   * testAnAreaWithoutOwner
   * The editor of the area is in the form, but the entity has no owner of blocks for it.
   *
   * @return void
   */
  public function testAnAreaWithoutOwner(): void
  {
    $article = $this->article(['fr' => 'Bonjour']);
    $this->mcpLogin('root');

    try
    {
      $this->call('articles_blocks_get', ['id' => $article->getId(), 'area' => 'sidebar']);
      self::fail('An area without owner was read.');
    }
    catch (McpToolException $exception)
    {
      self::assertSame('content_block.mcp.errors.no_blocks', $exception->getMessageKey());
      self::assertSame(['%area%' => 'sidebar'], $exception->getParameters());
    }
  }

  /**
   * testAnEntityWithoutTranslation
   *
   * @return void
   */
  public function testAnEntityWithoutTranslation(): void
  {
    $article = $this->article([]);
    $this->mcpLogin('root');

    try
    {
      $this->call('articles_blocks_get', ['id' => $article->getId()]);
      self::fail('An entity without translation was read.');
    }
    catch (McpToolException $exception)
    {
      self::assertSame('mcp.errors.no_translation', $exception->getMessageKey());
      self::assertSame([], $exception->getParameters());
    }
  }

  /**
   * testTheContainerAddedByTheArea
   * The container "auto" of the area "banner": a fixed block, not saved yet; the area is full.
   *
   * @return void
   */
  public function testTheContainerAddedByTheArea(): void
  {
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $this->editorComponent('hero', true);
    $this->save();
    $this->mcpLogin('root');

    $result = self::json($this->call('pages_blocks_get', ['id' => $page->getId(), 'area' => 'banner']));

    self::assertSame('banner', $result['area']);
    self::assertCount(1, $result['blocks']);
    self::assertSame(EditorStateFactory::autoKey('banner'), $result['blocks'][0]['id']);
    self::assertSame('hero', $result['blocks'][0]['component']);
    self::assertTrue($result['blocks'][0]['fixed']);
    self::assertSame(['parent' => null, 'slot' => null, 'components' => ['hero'], 'libraries' => [], 'max' => 1], $result['allowed'][0]);
  }

  /**
   * testAnUnknownArea
   * An area of the owner whose editor is not in the form of the module: an error with the areas of the form.
   *
   * @return void
   */
  public function testAnUnknownArea(): void
  {
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $this->save();
    $this->mcpLogin('root');

    try
    {
      $this->call('pages_blocks_get', ['id' => $page->getId(), 'area' => 'sidebar']);
      self::fail('An unknown area was read.');
    }
    catch (McpToolException $exception)
    {
      self::assertSame('content_block.mcp.errors.unknown_area', $exception->getMessageKey());
      self::assertSame(['%area%' => 'sidebar', '%areas%' => 'master, hero, banner'], $exception->getParameters());
    }
  }

  /**
   * testAnUnknownEntity
   *
   * @return void
   */
  public function testAnUnknownEntity(): void
  {
    $this->mcpLogin('root');

    $this->expectException(McpToolException::class);
    $this->expectExceptionMessage('mcp.errors.not_found');
    $this->call('pages_blocks_get', ['id' => 'unknown']);
  }

  /**
   * testTheLanguageOfATranslatedEntity
   * The blocks of the translation of the language; a language without translation is refused.
   *
   * @return void
   */
  public function testTheLanguageOfATranslatedEntity(): void
  {
    $article = $this->article(['fr' => 'Bonjour', 'it' => 'Ciao']);
    $this->mcpLogin('root');

    $result = self::json($this->call('articles_blocks_get', ['id' => $article->getId(), 'language' => 'it']));
    self::assertSame('it', $result['language']);
    self::assertSame(['fr', 'it'], $result['languages']);
    self::assertSame(['tag' => null, 'content' => 'Ciao'], $result['blocks'][0]['blocks'][0]['values']['title']);
    $result = self::json($this->call('articles_blocks_get', ['id' => $article->getId()]));
    self::assertSame('fr', $result['language'], 'The reference translation by default.');
    self::assertSame(['tag' => null, 'content' => 'Bonjour'], $result['blocks'][0]['blocks'][0]['values']['title']);

    try
    {
      $this->call('articles_blocks_get', ['id' => $article->getId(), 'language' => 'en']);
      self::fail('A language without translation was read.');
    }
    catch (McpToolException $exception)
    {
      self::assertSame('mcp.errors.language_unavailable', $exception->getMessageKey());
      self::assertSame(['%language%' => 'en', '%languages%' => 'fr, it'], $exception->getParameters());
    }
  }

  /**
   * article
   * An article whose translations have a text in a section (area "master").
   *
   * @param array<string, string> $titles title of the text by language, the first one is the reference translation
   *
   * @return Article
   */
  private function article(array $titles): Article
  {
    $text = $this->editorComponent('text', false, ['title' => 'title']);
    $section = $this->editorComponent('section', true);
    $article = new Article();
    $this->doctrine()->persist($article);
    $referent = true;
    foreach ($titles as $language => $title)
    {
      $translate = $article->createNewTranslateByLanguage();
      self::assertInstanceOf(ArticleTranslate::class, $translate);
      $translate->setLanguage($language)->setIsReferent($referent);
      $referent = false;
      $article->addTranslateByLanguage($translate);
      $this->doctrine()->persist($translate);
      $this->value($this->block($translate, $text, $this->block($translate, $section)), 'title', $title);
    }
    $this->save();

    return $article;
  }
}
