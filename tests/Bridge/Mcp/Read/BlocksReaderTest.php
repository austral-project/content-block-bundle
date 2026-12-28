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

namespace Austral\ContentBlockBundle\Tests\Bridge\Mcp\Read;

use Austral\AdminBundle\Module\ModuleFactory;
use Austral\ContentBlockBundle\Bridge\Mcp\Editor\EditorFormLocator;
use Austral\ContentBlockBundle\Bridge\Mcp\Read\BlocksReader;
use Austral\ContentBlockBundle\Tests\Bridge\Mcp\McpTestCase;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\WebPage;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\McpBundle\Module\ModuleEntities;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The blocks read from the editor of an area: a layout block and the blocks of its slots, a library, a group, and
 * what can be added in each slot.
 */
final class BlocksReaderTest extends McpTestCase
{
  public function testALayoutBlockALibraryAndAGroup(): void
  {
    $library = new Library();
    $library->setKeyname('footer')->setAccessibleInContent(true);
    $translate = new LibraryTranslate();
    $translate->setMaster($library);
    $translate->setLanguage('en')->setIsReferent(true)->setName('Footer');
    $library->addTranslates($translate);
    $this->doctrine()->persist($library);
    $this->doctrine()->persist($translate);
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $section = $this->editorComponent('section', true);
    $text = $this->editorComponent('text', false, ['title' => 'title']);
    $columns = $this->editorComponent('columns');
    $left = $this->field($columns, 'left', 'group', ['slot' => true]);
    $this->field($columns, 'heading', 'text', [], $left);
    $this->field($columns, 'right', 'group', ['slot' => true]);
    $root = $this->block($page, $section);
    $layout = $this->block($page, $columns, $root, 1);
    $group = $this->value($layout, 'left', null);
    $this->value($layout, 'heading', 'Left column')->setParent($group)->setRow(0);
    $this->value($this->block($page, $text, $layout, 0, slot: 'left'), 'title', 'In the left column');
    $placed = $this->block($page, $text, $root, 2);
    $placed->setEditorComponent(null)->setLibrary($library);
    $this->save();
    $this->mcpLogin('root');

    $result = $this->read($page->getId());

    $blocks = $result['blocks'][0]['blocks'];
    self::assertSame('columns', $blocks[0]['component']);
    self::assertSame(['left' => [['row' => 0, 'values' => ['heading' => 'Left column']]], 'right' => [['row' => 0, 'values' => []]]], $blocks[0]['values'], 'The groups, their fields by keyname.');
    self::assertArrayNotHasKey('blocks', $blocks[0]);
    self::assertSame(['left', 'right'], array_keys($blocks[0]['slots']), 'The blocks of a layout block by slot.');
    self::assertSame(['title' => ['tag' => null, 'content' => 'In the left column']], $blocks[0]['slots']['left'][0]['values']);
    self::assertSame([], $blocks[0]['slots']['right']);
    self::assertSame(['id' => $placed->getId(), 'library' => 'footer', 'enabled' => true, 'fixed' => false, 'variant' => null, 'styles' => [], 'anchor' => null, 'cssClass' => null], $blocks[1], 'A library: no values.');
    self::assertSame([
      ['parent' => null, 'slot' => null, 'components' => ['section'], 'libraries' => []],
      ['parent' => $root->getId(), 'slot' => null, 'components' => ['columns', 'text'], 'libraries' => ['footer']],
      ['parent' => $layout->getId(), 'slot' => 'left', 'components' => ['text'], 'libraries' => ['footer']],
      ['parent' => $layout->getId(), 'slot' => 'right', 'components' => ['text'], 'libraries' => ['footer']],
    ], $result['allowed'], 'A slot refuses the layout blocks by default.');
  }

  public function testAnAreaWithoutBlocks(): void
  {
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $this->editorComponent('hero', true);
    $this->editorComponent('section', true);
    $this->save();
    $this->mcpLogin('root');

    $result = $this->read($page->getId(), 'hero');

    self::assertSame([], $result['blocks']);
    self::assertSame([['parent' => null, 'slot' => null, 'components' => ['hero'], 'libraries' => [], 'max' => 1]], $result['allowed'], 'The limits of the area "hero".');
  }

  /**
   * read
   * The blocks of an area of a page, read by the reader from the form of the module "pages", as JSON.
   *
   * @param string $id
   * @param string $area
   *
   * @return array<string, mixed>
   */
  private function read(string $id, string $area = 'master'): array
  {
    $request = $this->service(RequestStack::class)->getCurrentRequest();
    self::assertNotNull($request);
    $module = $this->service(ModuleFactory::class)->create('pages');
    $entities = $this->service(ModuleEntities::class);
    $form = $entities->formInModule($module, $request, $entities->findInModule($module, $request, $id));
    $editor = $this->service(EditorFormLocator::class)->editor($form, $area);
    self::assertNotNull($editor);

    return self::json($this->service(BlocksReader::class)->read($editor, $request));
  }
}
