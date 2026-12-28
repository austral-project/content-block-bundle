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
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeGenerator;
use Austral\EntityFileBundle\Exception\RemoteFileImportException;
use Austral\EntityFileBundle\File\Link\Generator;

/**
 * The operations of <module>_blocks_update (add, update, move, duplicate, remove) and the values they write: the
 * settings, the blocks added inside a block added, the rows of a list, the images and the files given by URL, the
 * phone numbers.
 */
final class BlocksUpdateOperationsTest extends McpTestCase
{
  /**
   * @var WebPage|null
   */
  private ?WebPage $page = null;

  /**
   * @var array<string, EditorComponent> components by keyname (models())
   */
  private array $models = [];

  /**
   * testAdd
   * A component with its settings and values in a container at an index, a library, a container at the first level
   * and a block in it given by "@<n>", a block in a slot; then a block added in the block returned by the first call.
   *
   * @return void
   */
  public function testAdd(): void
  {
    [$root, $text] = $this->root();
    $library = new Library();
    $library->setKeyname('footer')->setAccessibleInContent(true);
    $translate = new LibraryTranslate();
    $translate->setMaster($library)->setLanguage('en')->setIsReferent(true)->setName('Footer');
    $library->addTranslates($translate);
    $this->doctrine()->persist($library);
    $this->doctrine()->persist($translate);
    $this->save();
    $this->mcpLogin('root');

    $result = self::json($this->update([
      ['op' => 'add', 'component' => 'text', 'parent' => $root, 'index' => 0, 'variant' => 'dark', 'styles' => ['align' => ['base' => 'center', 'lg' => 'left']], 'anchor' => 'intro', 'values' => ['title' => ['tag' => 'h2', 'content' => 'Added']]],
      ['op' => 'add', 'library' => 'footer', 'parent' => $root],
      ['op' => 'add', 'component' => 'section', 'parent' => null],
      ['op' => 'add', 'component' => 'columns', 'parent' => '@2', 'enabled' => false],
      ['op' => 'add', 'component' => 'text', 'parent' => '@3', 'slot' => 'left', 'values' => ['title' => ['content' => 'In the slot']]],
    ]));

    [$first, $second] = $result['blocks'];
    self::assertSame(['text', 'text', null], array_map(static fn (array $block): ?string => $block['component'] ?? null, $first['blocks']));
    self::assertSame([
      'component' => 'text',
      'enabled' => true,
      'fixed' => false,
      'variant' => 'dark',
      'styles' => ['align' => ['base' => 'center', 'lg' => 'left']],
      'anchor' => 'intro',
      'cssClass' => null,
      'values' => ['title' => ['tag' => 'h2', 'content' => 'Added'], 'body' => null],
    ], array_diff_key($first['blocks'][0], ['id' => true]));
    self::assertSame($text, $first['blocks'][1]['id'], 'The block that was first is second.');
    self::assertSame('footer', $first['blocks'][2]['library']);
    self::assertArrayNotHasKey('values', $first['blocks'][2]);
    self::assertSame('section', $second['component']);
    self::assertFalse($second['blocks'][0]['enabled']);
    self::assertSame('In the slot', $second['blocks'][0]['slots']['left'][0]['values']['title']['content']);
    self::assertSame([
      ['op' => 'add', 'id' => $first['blocks'][0]['id']],
      ['op' => 'add', 'id' => $first['blocks'][2]['id']],
      ['op' => 'add', 'id' => $second['id']],
      ['op' => 'add', 'id' => $second['blocks'][0]['id']],
      ['op' => 'add', 'id' => $second['blocks'][0]['slots']['left'][0]['id']],
    ], $result['operations']);
    $stored = $this->doctrine()->find(Component::class, $second['blocks'][0]['slots']['left'][0]['id']);
    self::assertSame('left', $stored?->getSlot());
    self::assertSame($second['blocks'][0]['id'], $stored->getParent()?->getId());

    // The id returned, in the next call
    $result = self::json($this->update([['op' => 'add', 'component' => 'text', 'parent' => $second['id'], 'index' => 0]]));
    self::assertSame($result['operations'][0]['id'], $result['blocks'][1]['blocks'][0]['id']);
    self::assertSame('columns', $result['blocks'][1]['blocks'][1]['component']);
  }

  /**
   * testAddTheBlocksRead
   * A section read on a page, added to another one as it is read: its blocks ("blocks", "slots") added with it, their
   * ids ignored, the rows of their lists new rows.
   *
   * @return void
   */
  public function testAddTheBlocksRead(): void
  {
    [$root] = $this->root();
    $page = $this->page();
    $list = $this->block($page, $this->models['cards'], $this->doctrine()->find(Component::class, $root), 1);
    $items = $this->value($list, 'items', null);
    $this->value($list, 'label', 'First')->setParent($items)->setRow(0);
    $this->value($list, 'label', 'Second')->setParent($items)->setRow(1);
    $columns = $this->block($page, $this->models['columns'], $this->doctrine()->find(Component::class, $root), 2);
    $this->block($page, $this->models['text'], $columns, 0, 'master', 'right')->setVariant('light')->setStyles(['align' => 'left']);
    $other = new WebPage('Other');
    $this->doctrine()->persist($other);
    $this->save();
    $this->mcpLogin('root');
    $section = self::json($this->call('pages_blocks_get', ['id' => $page->getId()]))['blocks'][0];

    $result = self::json($this->call('pages_blocks_update', ['id' => $other->getId(), 'operations' => [['op' => 'add', 'parent' => null] + $section]]));

    $copy = $result['blocks'][0];
    $strip = function (array $block) use (&$strip): array {
      unset($block['id']);
      $block['blocks'] = array_map($strip, $block['blocks'] ?? []);
      foreach ($block['slots'] ?? [] as $slot => $children)
      {
        $block['slots'][$slot] = array_map($strip, $children);
      }

      return $block;
    };
    self::assertSame($strip($section), $strip($copy));
    self::assertNotSame($section['id'], $copy['id']);
    self::assertSame(5, \count($this->doctrine()->getRepository(Component::class)->findBy(['objectId' => $other->getId()])));
    self::assertSame(5, \count($this->doctrine()->getRepository(Component::class)->findBy(['objectId' => $page->getId()])), 'The page read is not changed.');

    $errors = $this->errors([['op' => 'add', 'component' => 'text', 'parent' => $root, 'blocks' => [['component' => 'text']]]]);
    self::assertSame($this->message('content_block.mcp.errors.children_blocks'), $errors[0]['message']);
    $errors = $this->errors([['op' => 'add', 'component' => 'section', 'blocks' => [['component' => 'text', 'parent' => $root]]]]);
    self::assertSame('blocks[0]', $errors[0]['field']);
    self::assertSame($this->message('content_block.mcp.errors.property', ['%property%' => 'parent', '%op%' => 'add', '%properties%' => 'id, component, library, enabled, fixed, variant, styles, anchor, cssClass, values, blocks, slots']), $errors[0]['message']);
  }

  /**
   * testUpdate
   * The settings (variant, responsive styles, state, anchor, CSS class) and the values; only the values sent change.
   *
   * @return void
   */
  public function testUpdate(): void
  {
    [, $text] = $this->root();
    $this->save();
    $this->mcpLogin('root');

    $result = self::json($this->update([
      ['op' => 'update', 'id' => $text, 'variant' => 'dark', 'styles' => ['align' => ['base' => 'left', 'lg' => 'center']], 'enabled' => false, 'anchor' => 'top', 'cssClass' => 'is-wide', 'values' => ['body' => '<p>New body</p>']],
    ]));

    self::assertSame([
      'id' => $text,
      'component' => 'text',
      'enabled' => false,
      'fixed' => false,
      'variant' => 'dark',
      'styles' => ['align' => ['base' => 'left', 'lg' => 'center']],
      'anchor' => 'top',
      'cssClass' => 'is-wide',
      'values' => ['title' => ['tag' => 'h2', 'content' => 'Hello'], 'body' => '<p>New body</p>'],
    ], $result['blocks'][0]['blocks'][0]);
    self::assertSame([['op' => 'update', 'id' => $text]], $result['operations']);

    $result = self::json($this->update([['op' => 'update', 'id' => $text, 'variant' => null, 'styles' => ['align' => null], 'anchor' => null]]));
    $block = $result['blocks'][0]['blocks'][0];
    self::assertSame(['light', ['align' => 'left'], null], [$block['variant'], $block['styles'], $block['anchor']]);
    $result = self::json($this->update([['op' => 'update', 'id' => $text, 'styles' => ['align' => 'center']]]));
    self::assertSame(['align' => 'center'], $result['blocks'][0]['blocks'][0]['styles']);

    $errors = $this->errors([['op' => 'update', 'id' => $text, 'variant' => 'unknown', 'styles' => ['size' => 'large', 'align' => ['lg' => 'left']], 'values' => ['unknown' => 1]]]);
    self::assertSame([
      ['operation' => 0, 'op' => 'update', 'block' => $text, 'field' => 'variant', 'message' => $this->message('content_block.mcp.errors.unknown_variant', ['%variant%' => 'unknown', '%variants%' => 'light, dark'])],
      ['operation' => 0, 'op' => 'update', 'block' => $text, 'field' => 'styles.size', 'message' => $this->message('content_block.mcp.errors.unknown_axis', ['%axis%' => 'size', '%axes%' => 'align'])],
      ['operation' => 0, 'op' => 'update', 'block' => $text, 'field' => 'styles.align', 'message' => $this->message('content_block.mcp.errors.style_base', ['%axis%' => 'align'])],
      ['operation' => 0, 'op' => 'update', 'block' => $text, 'field' => 'unknown', 'message' => $this->message('content_block.mcp.errors.unknown_field', ['%field%' => 'unknown', '%fields%' => 'title, body'])],
    ], $errors);
  }

  /**
   * testTheRowsOfAList
   * A list sent replaces its rows: an existing row by its number (changed, moved), a new row without number; the rows
   * not sent are removed.
   *
   * @return void
   */
  public function testTheRowsOfAList(): void
  {
    [$root] = $this->root();
    $list = $this->block($this->page(), $this->models['cards'], $this->doctrine()->find(Component::class, $root), 1);
    $items = $this->value($list, 'items', null);
    $this->value($list, 'label', 'First')->setParent($items)->setRow(0);
    $second = $this->value($list, 'label', 'Second')->setParent($items)->setRow(1);
    $this->value($list, 'label', 'Third')->setParent($items)->setRow(2);
    $this->save();
    $this->mcpLogin('root');

    $result = self::json($this->update([
      ['op' => 'update', 'id' => $list->getId(), 'values' => ['items' => [
        ['row' => 2, 'values' => ['label' => 'Third, now first']],
        ['values' => ['label' => 'New']],
        ['row' => 1, 'values' => []],
      ]]],
    ]));

    self::assertSame([
      ['row' => 0, 'values' => ['label' => 'Third, now first', 'size' => null, 'picture' => null]],
      ['row' => 1, 'values' => ['label' => 'New', 'size' => null, 'picture' => null]],
      ['row' => 2, 'values' => ['label' => 'Second', 'size' => null, 'picture' => null]],
    ], $result['blocks'][0]['blocks'][1]['values']['items']);
    self::assertSame(2, $this->doctrine()->find(ComponentValue::class, $second->getId())?->getRow(), 'The value of the row is kept, its row renumbered.');
    self::assertSame(3, \count($this->doctrine()->getRepository(ComponentValue::class)->findBy(['parent' => $items->getId()])), 'The row "First" is removed.');
  }

  /**
   * testMove
   * To another container and to a slot; the positions of the blocks numbered again in each place.
   *
   * @return void
   */
  public function testMove(): void
  {
    [$root, $text] = $this->root();
    $page = $this->page();
    $other = $this->block($page, $this->models['section'], null, 1);
    $first = $this->block($page, $this->models['text'], $other, 0);
    $columns = $this->block($page, $this->models['columns'], $other, 1);
    $this->save();
    $this->mcpLogin('root');

    $result = self::json($this->update([
      ['op' => 'move', 'id' => $text, 'parent' => $other->getId(), 'index' => 1],
      ['op' => 'move', 'id' => $first->getId(), 'parent' => $columns->getId(), 'slot' => 'right'],
    ]));

    self::assertSame([], $result['blocks'][0]['blocks']);
    self::assertSame([$text, $columns->getId()], array_column($result['blocks'][1]['blocks'], 'id'));
    self::assertSame($first->getId(), $result['blocks'][1]['blocks'][1]['slots']['right'][0]['id']);
    $this->doctrine()->clear();
    self::assertSame(0, $this->doctrine()->find(Component::class, $text)?->getPosition());
    self::assertSame(1, $this->doctrine()->find(Component::class, $columns->getId())?->getPosition());
    $moved = $this->doctrine()->find(Component::class, $first->getId());
    self::assertSame([$columns->getId(), 'right', 0], [$moved?->getParent()?->getId(), $moved?->getSlot(), $moved?->getPosition()]);
    self::assertNotNull($this->doctrine()->find(Component::class, $root));

    $inside = $this->message('content_block.mcp.errors.inside');
    self::assertSame($inside, $this->errors([['op' => 'move', 'id' => $other->getId(), 'parent' => $columns->getId(), 'slot' => 'left']])[0]['message']);
    self::assertSame($inside, $this->errors([['op' => 'duplicate', 'id' => $other->getId(), 'parent' => $columns->getId(), 'slot' => 'left']])[0]['message']);
    self::assertSame($this->message('content_block.mcp.errors.slot', ['%slot%' => 'middle', '%slots%' => 'left, right']), $this->errors([['op' => 'move', 'id' => $text, 'parent' => $columns->getId(), 'slot' => 'middle']])[0]['message']);
    self::assertSame($this->message('content_block.mcp.errors.slot_container'), $this->errors([['op' => 'move', 'id' => $text, 'parent' => $root, 'slot' => 'left']])[0]['message']);
    self::assertSame($this->message('content_block.mcp.errors.index', ['%index%' => '3', '%min%' => '0', '%max%' => '0']), $this->errors([['op' => 'move', 'id' => $text, 'parent' => $root, 'index' => 3]])[0]['message']);
  }

  /**
   * testDuplicate
   * A copy of a container after it: its blocks, their values and the rows of their lists copied; a file to import of the
   * block is imported for the copy too.
   *
   * @return void
   */
  public function testDuplicate(): void
  {
    [$root, $text] = $this->root();
    $list = $this->block($this->page(), $this->models['cards'], $this->doctrine()->find(Component::class, $root), 1);
    $items = $this->value($list, 'items', null);
    $this->value($list, 'label', 'First')->setParent($items)->setRow(0);
    $this->value($list, 'label', 'Second')->setParent($items)->setRow(1);
    $this->save();
    static::getContainer()->set(Generator::class, new FakeGenerator());
    $this->importer();
    $this->mcpLogin('root');

    $result = self::json($this->update([
      ['op' => 'update', 'id' => $list->getId(), 'values' => ['items' => [['row' => 0, 'values' => ['picture' => ['url' => 'https://93.184.215.14/first.png', 'alt' => 'First']]], ['row' => 1, 'values' => []]]]],
      ['op' => 'duplicate', 'id' => $root],
      ['op' => 'update', 'id' => '@1', 'anchor' => 'copy'],
    ]));

    self::assertCount(2, $result['blocks']);
    [$source, $copy] = $result['blocks'];
    self::assertSame($root, $source['id']);
    self::assertNotSame($root, $copy['id']);
    self::assertSame('copy', $copy['anchor']);
    self::assertSame([['op' => 'update', 'id' => $list->getId()], ['op' => 'duplicate', 'id' => $copy['id']], ['op' => 'update', 'id' => $copy['id']]], $result['operations']);
    // The URL of a file is the one of its value
    $strip = static fn (array $blocks): array => array_map(static fn (array $block): array => array_diff_key($block, ['id' => true, 'values' => true]), $blocks);
    self::assertSame($strip($source['blocks']), $strip($copy['blocks']));
    self::assertSame($source['blocks'][0]['values'], $copy['blocks'][0]['values']);
    self::assertNotSame($text, $copy['blocks'][0]['id']);
    self::assertSame(['First', 'Second'], array_map(static fn (array $row): string => $row['values']['label'], $copy['blocks'][1]['values']['items']));
    self::assertSame(['https://93.184.215.14/first.png', 'https://93.184.215.14/first.png'], array_column($this->imports, 'url'), 'The file of the block and of its copy.');
    self::assertStringEndsWith('/first.png', $copy['blocks'][1]['values']['items'][0]['values']['picture']['url']);
    self::assertSame(6, \count($this->doctrine()->getRepository(Component::class)->findAll()));
  }

  /**
   * testRemove
   * A block and its blocks, their values; its files to import are not imported.
   *
   * @return void
   */
  public function testRemove(): void
  {
    [$root, $text] = $this->root();
    $page = $this->page();
    $other = $this->block($page, $this->models['section'], null, 1);
    $kept = $this->block($page, $this->models['text'], $other);
    $card = $this->block($page, $this->models['card'], $this->doctrine()->find(Component::class, $root), 1);
    $this->save();
    $this->importer();
    $this->mcpLogin('root');

    $result = self::json($this->update([
      ['op' => 'update', 'id' => $card->getId(), 'values' => ['picture' => ['url' => 'https://93.184.215.14/new.png', 'alt' => 'New']]],
      ['op' => 'remove', 'id' => $root],
    ]));

    self::assertSame([$other->getId()], array_column($result['blocks'], 'id'));
    self::assertSame([['op' => 'update', 'id' => $card->getId()], ['op' => 'remove', 'id' => $root]], $result['operations']);
    self::assertSame([], $this->imports, 'The file of a block removed is not imported.');
    $this->doctrine()->clear();
    self::assertNull($this->doctrine()->find(Component::class, $root));
    self::assertNull($this->doctrine()->find(Component::class, $text), 'Its blocks.');
    self::assertSame([], $this->doctrine()->getRepository(ComponentValue::class)->findBy(['component' => $text]), 'Their values.');
    self::assertNotNull($this->doctrine()->find(Component::class, $kept->getId()));
  }

  /**
   * testTheImages
   * The URL read keeps the image (its alternative text can change alone), another URL imports it before the
   * validation, null removes it; a new image needs its alternative text; the reason of a refused import is given,
   * nothing is saved.
   *
   * @return void
   */
  public function testTheImages(): void
  {
    [$root] = $this->root();
    $card = $this->block($this->page(), $this->models['card'], $this->doctrine()->find(Component::class, $root), 1);
    $picture = $this->value($card, 'picture', null)->setImage('first.jpg')->setImageAlt('The first');
    $this->save();
    static::getContainer()->set(Generator::class, new FakeGenerator());
    $this->importer();
    $this->mcpLogin('root');
    $read = $this->call('pages_blocks_get', ['id' => $this->page()->getId()])['blocks'][0]['blocks'][1]['values']['picture'];
    self::assertSame(['url' => "https://www.austral.test/download/{$picture->getId()}/first.jpg", 'alt' => 'The first'], $read);

    // The URL read: kept; the alternative text alone
    $result = self::json($this->update([['op' => 'update', 'id' => $card->getId(), 'values' => ['picture' => ['url' => $read['url'], 'alt' => 'The first card']]]]));
    self::assertSame(['url' => $read['url'], 'alt' => 'The first card'], $result['blocks'][0]['blocks'][1]['values']['picture']);
    self::assertSame([], $this->imports);

    // Another URL: imported, with its alternative text
    $result = self::json($this->update([['op' => 'update', 'id' => $card->getId(), 'values' => ['picture' => ['url' => 'https://93.184.215.14/new.png', 'alt' => 'The new']]]]));
    self::assertSame([['fieldname' => 'image', 'url' => 'https://93.184.215.14/new.png', 'alt' => 'The new']], $this->imports);
    self::assertSame(['url' => "https://www.austral.test/download/{$picture->getId()}/new.png", 'alt' => 'The new'], $result['blocks'][0]['blocks'][1]['values']['picture']);

    // A new image without alternative text; an import refused: nothing is saved
    $errors = $this->errors([['op' => 'update', 'id' => $card->getId(), 'values' => ['picture' => ['url' => 'https://93.184.215.14/third.png']]]]);
    self::assertSame([['operation' => 0, 'op' => 'update', 'block' => $card->getId(), 'field' => 'picture', 'message' => $this->message('content_block.mcp.errors.alt_required')]], $errors);
    $errors = $this->errors([
      ['op' => 'update', 'id' => $card->getId(), 'values' => ['caption' => 'Changed']],
      ['op' => 'add', 'component' => 'card', 'parent' => $root, 'values' => ['picture' => ['url' => 'https://93.184.215.14/refused.html', 'alt' => 'Refused']]],
    ]);
    self::assertSame([['operation' => 1, 'op' => 'add', 'block' => null, 'field' => 'picture', 'message' => $this->message(RemoteFileImportException::MIME_TYPE, ['%mimeType%' => 'text/html', '%accepted%' => 'JPEG, PNG'], RemoteFileImportException::TRANSLATION_DOMAIN)]], $errors);
    self::assertNull($this->doctrine()->getRepository(ComponentValue::class)->findOneBy(['content' => 'Changed']), 'Nothing is saved.');

    // null: removed
    $result = self::json($this->update([['op' => 'update', 'id' => $card->getId(), 'values' => ['picture' => null]]]));
    self::assertNull($result['blocks'][0]['blocks'][1]['values']['picture']);
    $this->doctrine()->clear();
    self::assertNull($this->doctrine()->find(ComponentValue::class, $picture->getId())?->getImage());
  }

  /**
   * testARequiredImage
   * A block added with its required image is saved in one call (the image is imported before the validation); without
   * it, the block is refused with an error on the field.
   *
   * @return void
   */
  public function testARequiredImage(): void
  {
    [$root] = $this->root();
    foreach ($this->models['card']->getFields() as $field)
    {
      $field->setIsRequired('picture' === $field->getKeyname());
    }
    $this->save();
    static::getContainer()->set(Generator::class, new FakeGenerator());
    $this->importer();
    $this->mcpLogin('root');

    $result = self::json($this->update([['op' => 'add', 'component' => 'card', 'parent' => $root, 'values' => ['picture' => ['url' => 'https://93.184.215.14/only.png', 'alt' => 'Only an image']]]]));

    $added = $result['blocks'][0]['blocks'][1];
    self::assertStringEndsWith('/only.png', $added['values']['picture']['url']);
    self::assertSame('Only an image', $added['values']['picture']['alt']);
    self::assertSame('only.png', $this->doctrine()->getRepository(ComponentValue::class)->findOneBy(['component' => $added['id']])?->getImage(), 'A new value with only an image is saved.');

    $errors = $this->errors([['op' => 'add', 'component' => 'card', 'parent' => $root, 'values' => ['caption' => 'No image']]]);
    self::assertSame([['operation' => 0, 'op' => 'add', 'block' => null, 'field' => 'picture', 'message' => $this->message('content_block.editor.errors.required', ['%name%' => 'Picture'])]], $errors);
  }

  /**
   * testTheFilesAndTheButtons
   * The file of a field "file" and of a button by URL; the internal link of a button; the international number of a
   * phone number found again.
   *
   * @return void
   */
  public function testTheFilesAndTheButtons(): void
  {
    [$root] = $this->root();
    $contact = new WebPage('Contact');
    $this->doctrine()->persist($contact);
    $card = $this->block($this->page(), $this->models['card'], $this->doctrine()->find(Component::class, $root), 1);
    $this->value($card, 'phone', '06 12 34 56 78')->setDataValue('phoneFull', '+33612345678')->setDataValue('phoneCountry', 'fr');
    $this->save();
    static::getContainer()->set(Generator::class, new FakeGenerator());
    $this->importer();
    $this->mcpLogin('root');

    $result = self::json($this->update([['op' => 'update', 'id' => $card->getId(), 'values' => [
      'document' => ['url' => 'https://93.184.215.14/guide.pdf'],
      'link' => ['content' => 'Contact us', 'linkType' => 'internal', 'linkEntityKey' => "WebPage:{$contact->getId()}", 'file' => ['url' => 'https://93.184.215.14/plan.pdf']],
      'phone' => '07 98 76 54 32',
    ]]]));

    $values = $result['blocks'][0]['blocks'][1]['values'];
    self::assertStringEndsWith('/guide.pdf', $values['document']['url']);
    self::assertSame(['Contact us', 'internal', "WebPage:{$contact->getId()}"], [$values['link']['content'], $values['link']['linkType'], $values['link']['linkEntityKey']]);
    self::assertStringEndsWith('/plan.pdf', $values['link']['file']['url']);
    self::assertSame('07 98 76 54 32', $values['phone']);
    $phone = $this->doctrine()->getRepository(ComponentValue::class)->findOneBy(['component' => $card->getId(), 'content' => '07 98 76 54 32']);
    self::assertSame(['+33798765432', 'fr'], [$phone?->getDataValue('phoneFull'), $phone?->getDataValue('phoneCountry')], 'The country code of the former number.');
    self::assertSame(['file', 'file'], array_column($this->imports, 'fieldname'));
  }

  /**
   * root
   * The page with a section and a text in it (title "Hello" h2, variant "light", style "align").
   *
   * @return array{0: string, 1: string} ids of the section and of the text
   */
  private function root(): array
  {
    $page = $this->page();
    $root = $this->block($page, $this->models['section']);
    $text = $this->block($page, $this->models['text'], $root);
    $text->setVariant('light')->setStyles(['align' => 'left']);
    $this->value($text, 'title', 'Hello')->setDataValue('tag', 'h2');

    return [$root->getId(), $text->getId()];
  }

  /**
   * page
   * The page of the tests, with the components (models()).
   *
   * @return WebPage
   */
  private function page(): WebPage
  {
    if (null !== $this->page)
    {
      return $this->doctrine()->contains($this->page) ? $this->page : $this->doctrine()->find(WebPage::class, $this->page->getId()) ?? $this->page;
    }
    $this->page = new WebPage('Home');
    $this->doctrine()->persist($this->page);
    $this->models();

    return $this->page;
  }

  /**
   * models
   * section (container), text (title, body; variants light and dark; style "align", responsive), cards (a list of a
   * label, a size and a picture), columns (a layout block: slots left and right), card (an image, a caption, a file, a
   * button and a phone number).
   *
   * @return void
   */
  private function models(): void
  {
    $this->models['section'] = $this->editorComponent('section', true);
    $text = $this->editorComponent('text', false, ['title' => 'title', 'body' => 'wysiwyg']);
    $text->setVariants(['light' => ['label' => 'Light', 'default' => true], 'dark' => ['label' => 'Dark', 'default' => false]]);
    $text->setStyleAxes(['align' => ['values' => ['left' => 'Left', 'center' => 'Center'], 'default' => 'left']]);
    $this->models['text'] = $text;
    $cards = $this->editorComponent('cards');
    $items = $this->field($cards, 'items', 'list');
    $this->field($cards, 'label', 'text', [], $items);
    $this->field($cards, 'size', 'choice', ['choices' => ['small' => 'Small', 'large' => 'Large']], $items);
    $this->field($cards, 'picture', 'image', [], $items);
    $this->models['cards'] = $cards;
    $columns = $this->editorComponent('columns');
    $this->field($columns, 'left', 'group', ['slot' => true]);
    $this->field($columns, 'right', 'group', ['slot' => true]);
    $this->models['columns'] = $columns;
    $this->models['card'] = $this->editorComponent('card', false, ['picture' => 'image', 'caption' => 'text', 'document' => 'file', 'link' => 'button', 'phone' => 'phone']);
  }

  /**
   * update
   *
   * @param list<array<string, mixed>> $operations
   *
   * @return array<string, mixed>
   */
  private function update(array $operations): array
  {
    return $this->call('pages_blocks_update', ['id' => $this->page()->getId(), 'operations' => $operations]);
  }

  /**
   * errors
   * The errors of operations that cannot be saved.
   *
   * @param list<array<string, mixed>> $operations
   *
   * @return list<array<string, mixed>>
   */
  private function errors(array $operations): array
  {
    $exception = $this->failure('pages_blocks_update', ['id' => $this->page()->getId(), 'operations' => $operations]);
    self::assertSame('content_block.mcp.errors.operations', $exception->getMessageKey());
    $errors = $exception->getDetails()['errors'] ?? null;
    self::assertIsArray($errors);

    return $errors;
  }
}
