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

use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelGuard;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelUsage;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ModelUpdateTool;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\WebPage;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A model used by blocks keeps their content (ModelGuard): a field with values is not removed (nor its parent) nor
 * moved to another parent, a variant or a value of a style axis used is not removed, a slot that has blocks is not
 * lost, "container" does not change (either way), a container with blocks placed in its blocks gets no slot; the
 * numbers of values and blocks are given; nothing is saved. A keyname can change, with a warning.
 */
#[CoversClass(ModelGuard::class)]
#[CoversClass(ModelUsage::class)]
final class ModelUsedTest extends ModelTestCase
{
  /**
   * testTheRemovalsRefused
   * A field with values, a group whose field has values, a variant used, values of an axis used at the base and at a
   * breakpoint: refused, with their numbers.
   *
   * @return void
   */
  public function testTheRemovalsRefused(): void
  {
    $text = $this->text();
    $this->used($text);
    $this->save();
    $this->mcpLogin('root');

    $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [
      ['op' => 'field_remove', 'field' => 'title'],
      ['op' => 'field_remove', 'field' => 'grp'],
      ['op' => 'set', 'properties' => ['variants' => [['keyname' => 'dark', 'label' => 'Dark', 'default' => true]], 'styles' => ['align' => ['values' => ['right']]]]],
    ]]);
    self::assertSame([
      ['title', null, $this->message('content_block.mcp.model_errors.field_removed', ['%field%' => 'title', '%values%' => '1'])],
      ['grp.num', null, $this->message('content_block.mcp.model_errors.field_removed', ['%field%' => 'grp.num', '%values%' => '1'])],
      [null, 'variants', $this->message('content_block.mcp.model_errors.variant_removed', ['%variant%' => 'light', '%blocks%' => '1'])],
      [null, 'styles.align', $this->message('content_block.mcp.model_errors.style_removed', ['%axis%' => 'align', '%value%' => 'left', '%blocks%' => '1'])],
      [null, 'styles.align', $this->message('content_block.mcp.model_errors.style_removed', ['%axis%' => 'align', '%value%' => 'center', '%blocks%' => '1'])],
    ], array_map(static fn (array $error): array => [$error['field'], $error['property'], $error['message']], $exception->getDetails()['errors']));
    self::assertSame(4, $this->rows(EditorComponentType::class), 'Nothing is saved.');
    self::assertSame(2, $this->rows(ComponentValue::class));

    // The axis removed: its values used
    $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [['op' => 'set', 'properties' => ['styles' => ['align' => null]]]]]);
    self::assertSame([[null, 'styles.align'], [null, 'styles.align']], self::errors($exception));
  }

  /**
   * testTheNumbers
   * The values and the blocks counted: three blocks, two with the variant "light", a value of "title" in each block.
   *
   * @return void
   */
  public function testTheNumbers(): void
  {
    $text = $this->text();
    $this->used($text);
    $page = new WebPage('About');
    $this->doctrine()->persist($page);
    $second = $this->block($page, $text);
    $second->setVariant('light')->setStyles(['align' => 'left']);
    $this->value($second, 'title', 'Second');
    $third = $this->block($page, $text, null, 1);
    $this->value($third, 'title', 'Third');
    $this->save();
    $this->mcpLogin('root');

    $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [
      ['op' => 'field_remove', 'field' => 'title'],
      ['op' => 'set', 'properties' => ['variants' => [], 'styles' => ['align' => ['values' => ['center']]]]],
    ]]);
    self::assertSame([
      $this->message('content_block.mcp.model_errors.field_removed', ['%field%' => 'title', '%values%' => '3']),
      $this->message('content_block.mcp.model_errors.variant_removed', ['%variant%' => 'light', '%blocks%' => '2']),
      $this->message('content_block.mcp.model_errors.style_removed', ['%axis%' => 'align', '%value%' => 'left', '%blocks%' => '2']),
    ], self::messages($exception), 'The variant "dark" (the default one, null in the blocks) is not used.');
  }

  /**
   * testTheMovesRefused
   * A field with values moved to another parent (the first level), a group whose field has values moved into a group:
   * refused, with the values of the field and of its fields.
   *
   * @return void
   */
  public function testTheMovesRefused(): void
  {
    $text = $this->text();
    $this->used($text);
    $this->save();
    $this->mcpLogin('root');

    $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [['op' => 'field_move', 'field' => 'grp.num', 'parent' => null]]]);
    self::assertSame([['grp.num', 'parent']], self::errors($exception));
    self::assertSame([$this->message('content_block.mcp.model_errors.field_moved', ['%field%' => 'grp.num', '%values%' => '1'])], self::messages($exception));

    $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [
      ['op' => 'field_add', 'field' => ['keyname' => 'box', 'name' => 'Box', 'type' => 'group']],
      ['op' => 'field_move', 'field' => 'grp', 'parent' => 'box'],
    ]]);
    self::assertSame([['grp', 'parent']], self::errors($exception), 'A group whose fields have values.');
    self::assertSame([$this->message('content_block.mcp.model_errors.field_moved', ['%field%' => 'grp', '%values%' => '1'])], self::messages($exception));
    self::assertSame('grp', $this->fieldOf($this->reload($text->getId()), 'num')->getParent()?->getKeyname());
    self::assertSame(4, $this->rows(EditorComponentType::class));
  }

  /**
   * testTheChangesAllowed
   * On a used model: a field without values removed or moved to another parent, a field moved in its parent, a
   * variant without blocks removed, a value of an axis without blocks removed, fields added, keynames changed (the
   * warnings); the values kept.
   *
   * @return void
   */
  public function testTheChangesAllowed(): void
  {
    $text = $this->text();
    $text->setStyleAxes(['align' => ['values' => ['left' => 'Left', 'center' => 'Center', 'right' => 'Right'], 'default' => 'center']]);
    $this->used($text);
    $this->save();
    $this->mcpLogin('root');

    $result = self::json($this->call(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [
      ['op' => 'field_move', 'field' => 'choice', 'parent' => 'grp'],
      ['op' => 'field_remove', 'field' => 'grp.choice'],
      ['op' => 'field_move', 'field' => 'grp', 'index' => 0],
      ['op' => 'field_add', 'parent' => 'grp', 'field' => ['keyname' => 'unit', 'name' => 'Unit', 'type' => 'text']],
      ['op' => 'field_update', 'field' => 'grp.num', 'properties' => ['keyname' => 'amount']],
      ['op' => 'set', 'properties' => ['keyname' => 'text-2', 'variants' => [['keyname' => 'light', 'label' => 'Light']], 'styles' => ['align' => ['values' => ['left', 'center'], 'default' => 'left']]]],
    ]]));
    self::assertSame(['grp', 'title'], array_column($result['model']['fields'], 'keyname'));
    self::assertSame(['amount', 'unit'], array_column($result['model']['fields'][0]['fields'], 'keyname'));
    self::assertSame(1, $result['model']['fields'][0]['fields'][0]['values'], 'The values follow their field.');
    self::assertSame(['left', 'center'], $result['model']['styles']['align']['values']);
    self::assertSame([
      $this->message('content_block.mcp.model_warnings.field_keyname', ['%before%' => 'grp.num', '%after%' => 'grp.amount']),
      $this->message('content_block.mcp.model_warnings.keyname', ['%before%' => 'text', '%after%' => 'text-2']),
    ], $result['warnings']);
    self::assertSame(['blocks' => 1], $result['model']['usage']);
    self::assertSame(2, $this->rows(ComponentValue::class));
  }

  /**
   * testTheSlotsWithBlocks
   * A slot that has blocks is not lost: removed (or its parent), its keyname changed, no longer a slot, put in a list:
   * refused with the number of its blocks, nothing saved. A slot without blocks can change.
   *
   * @return void
   */
  public function testTheSlotsWithBlocks(): void
  {
    $text = $this->text();
    $this->field($text, 'side', 'group', ['slot' => true]);
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $parent = $this->block($page, $text);
    $child = $this->editorComponent('child');
    $this->block($page, $child, $parent, 0, ComponentsInterface::DEFAULT_AREA, 'grp');
    $this->block($page, $child, $parent, 1, ComponentsInterface::DEFAULT_AREA, 'grp');
    $this->save();
    $this->mcpLogin('root');

    $message = $this->message('content_block.mcp.model_errors.slot_blocks', ['%slot%' => 'grp', '%blocks%' => '2']);
    foreach ([
      'removed' => [[['op' => 'field_remove', 'field' => 'grp']], null],
      'removed with its parent' => [[
        ['op' => 'field_add', 'field' => ['keyname' => 'box', 'name' => 'Box', 'type' => 'group']],
        ['op' => 'field_move', 'field' => 'grp', 'parent' => 'box'],
        ['op' => 'field_remove', 'field' => 'box'],
      ], null],
      'keyname changed' => [[['op' => 'field_update', 'field' => 'grp', 'properties' => ['keyname' => 'zone']]], 'keyname'],
      'no longer a slot' => [[['op' => 'field_update', 'field' => 'grp', 'properties' => ['options' => ['slot' => false]]]], 'options.slot'],
      'put in a list' => [[
        ['op' => 'field_add', 'field' => ['keyname' => 'items', 'name' => 'Items', 'type' => 'list']],
        ['op' => 'field_move', 'field' => 'grp', 'parent' => 'items'],
      ], 'parent'],
    ] as $case => [$operations, $property])
    {
      $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => $operations]);
      self::assertSame([['grp', $property]], self::errors($exception), $case);
      self::assertSame([$message], self::messages($exception), $case);
    }
    $saved = $this->reload($text->getId());
    self::assertSame(['grp', 'side'], array_keys($saved->getSlots()), 'Nothing is saved.');
    self::assertSame(3, $this->rows(Component::class));

    // The slot without blocks
    $result = self::json($this->call(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [['op' => 'field_update', 'field' => 'side', 'properties' => ['keyname' => 'aside']]]]));
    self::assertSame('aside', $result['model']['fields'][3]['keyname']);
    self::assertSame(['grp', 'aside'], array_keys($this->reload($text->getId())->getSlots()));
  }

  /**
   * testAContainerNoLongerOne
   * A container used, no longer a container: refused, with the number of its blocks and of the blocks placed in them
   * (TreeBuilder::isAtItsPlace(): its blocks would no longer be shown); nothing saved. Without blocks placed in it: the
   * same refusal, with no block placed.
   *
   * @return void
   */
  public function testAContainerNoLongerOne(): void
  {
    $box = $this->editorComponent('box', true);
    $box->setCategory('text');
    $empty = $this->editorComponent('empty', true);
    $empty->setCategory('text');
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $parent = $this->block($page, $box);
    $this->block($page, $box, null, 1);
    $child = $this->editorComponent('child');
    $this->block($page, $child, $parent);
    $this->block($page, $child, $parent, 1);
    $this->block($page, $empty, null, 2);
    $this->save();
    $this->mcpLogin('root');

    $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'box', 'operations' => [
      ['op' => 'set', 'properties' => ['name' => 'Box 2']],
      ['op' => 'set', 'properties' => ['container' => false]],
    ]]);
    self::assertSame([[null, 'container']], self::errors($exception));
    self::assertSame([$this->message('content_block.mcp.model_errors.container', ['%blocks%' => '2', '%children%' => '2'])], self::messages($exception));
    $saved = $this->reload($box->getId());
    self::assertTrue($saved->getIsContainer(), 'Nothing is saved.');
    self::assertSame('Box', $saved->getName());
    self::assertSame(5, $this->rows(Component::class));

    $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'empty', 'operations' => [['op' => 'set', 'properties' => ['container' => false]]]]);
    self::assertSame([[null, 'container']], self::errors($exception));
    self::assertSame([$this->message('content_block.mcp.model_errors.container', ['%blocks%' => '1', '%children%' => '0'])], self::messages($exception));
    self::assertTrue($this->reload($empty->getId())->getIsContainer());
  }

  /**
   * testALayoutContainerNoLongerOne
   * A layout block placed at the first level (a container with slots) no longer a container: refused, with the blocks
   * placed in its slots; nothing saved.
   *
   * @return void
   */
  public function testALayoutContainerNoLongerOne(): void
  {
    $columns = $this->editorComponent('columns', true);
    $columns->setCategory('layout');
    $this->field($columns, 'left', 'group', ['slot' => true]);
    $this->field($columns, 'right', 'group', ['slot' => true]);
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $parent = $this->block($page, $columns);
    $child = $this->editorComponent('child');
    $this->block($page, $child, $parent, 0, ComponentsInterface::DEFAULT_AREA, 'left');
    $this->block($page, $child, $parent, 0, ComponentsInterface::DEFAULT_AREA, 'right');
    $this->block($page, $child, $parent, 1, ComponentsInterface::DEFAULT_AREA, 'right');
    $this->save();
    $this->mcpLogin('root');

    $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'columns', 'operations' => [['op' => 'set', 'properties' => ['container' => false]]]]);
    self::assertSame([[null, 'container']], self::errors($exception));
    self::assertSame([$this->message('content_block.mcp.model_errors.container', ['%blocks%' => '1', '%children%' => '3'])], self::messages($exception));
    $saved = $this->reload($columns->getId());
    self::assertTrue($saved->getIsContainer(), 'Nothing is saved.');
    self::assertSame(['left', 'right'], array_keys($saved->getSlots()));
  }

  /**
   * testABlockBecomingAContainer
   * A model whose blocks are placed in a container, a container now: refused (a container is only at the first level
   * of an area: its blocks would no longer be shown), with the number of its blocks; nothing saved.
   *
   * @return void
   */
  public function testABlockBecomingAContainer(): void
  {
    $box = $this->editorComponent('box', true);
    $box->setCategory('text');
    $child = $this->editorComponent('child');
    $child->setCategory('text');
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $parent = $this->block($page, $box);
    $this->block($page, $child, $parent);
    $this->block($page, $child, $parent, 1);
    $this->block($page, $child, $parent, 2);
    $this->save();
    $this->mcpLogin('root');

    $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'child', 'operations' => [['op' => 'set', 'properties' => ['container' => true]]]]);
    self::assertSame([[null, 'container']], self::errors($exception));
    self::assertSame([$this->message('content_block.mcp.model_errors.container', ['%blocks%' => '3', '%children%' => '0'])], self::messages($exception));
    self::assertFalse($this->reload($child->getId())->getIsContainer(), 'Nothing is saved.');
    self::assertSame(4, $this->rows(Component::class));
  }

  /**
   * testAContainerGivenASlot
   * A container used without slots given a slot (a layout block now: only the blocks of its slots are shown): refused
   * when blocks are placed in its blocks, with their number, by field_add or field_update; nothing saved. Without blocks
   * placed in its blocks: allowed.
   *
   * @return void
   */
  public function testAContainerGivenASlot(): void
  {
    $box = $this->editorComponent('box', true);
    $box->setCategory('text');
    $this->field($box, 'side', 'group');
    $empty = $this->editorComponent('empty', true);
    $empty->setCategory('text');
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $parent = $this->block($page, $box);
    $other = $this->block($page, $box, null, 1);
    $child = $this->editorComponent('child');
    $this->block($page, $child, $parent);
    $this->block($page, $child, $parent, 1);
    $this->block($page, $child, $other);
    $this->block($page, $empty, null, 2);
    $this->save();
    $this->mcpLogin('root');

    foreach ([
      'field_add' => [[['op' => 'field_add', 'field' => ['keyname' => 'left', 'name' => 'Left', 'type' => 'group', 'options' => ['slot' => true]]]], 'left'],
      'field_update' => [[['op' => 'field_update', 'field' => 'side', 'properties' => ['options' => ['slot' => true]]]], 'side'],
    ] as $case => [$operations, $slot])
    {
      $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'box', 'operations' => $operations]);
      self::assertSame([[$slot, null]], self::errors($exception), $case);
      self::assertSame([$this->message('content_block.mcp.model_errors.container_layout', ['%slot%' => $slot, '%blocks%' => '3'])], self::messages($exception), $case);
    }
    $saved = $this->reload($box->getId());
    self::assertSame([], $saved->getSlots(), 'Nothing is saved.');
    self::assertCount(1, $saved->getFields());

    // No block placed in its blocks
    $result = self::json($this->call(ModelUpdateTool::NAME, ['keyname' => 'empty', 'operations' => [['op' => 'field_add', 'field' => ['keyname' => 'left', 'name' => 'Left', 'type' => 'group', 'options' => ['slot' => true]]]]]));
    self::assertSame([], $result['warnings']);
    self::assertSame(['left'], array_keys($this->reload($empty->getId())->getSlots()));
  }

  /**
   * testAContainerNotUsed
   * A model without blocks: "container" changes either way, without warning; a container gets a slot.
   *
   * @return void
   */
  public function testAContainerNotUsed(): void
  {
    $box = $this->editorComponent('box', true);
    $box->setCategory('text');
    $this->save();
    $this->mcpLogin('root');

    $result = self::json($this->call(ModelUpdateTool::NAME, ['keyname' => 'box', 'operations' => [['op' => 'set', 'properties' => ['container' => false]]]]));
    self::assertFalse($result['model']['container']);
    self::assertSame([], $result['warnings']);
    self::assertSame(['blocks' => 0], $result['model']['usage']);
    self::assertFalse($this->reload($box->getId())->getIsContainer());

    $result = self::json($this->call(ModelUpdateTool::NAME, ['keyname' => 'box', 'operations' => [['op' => 'set', 'properties' => ['container' => true]]]]));
    self::assertTrue($result['model']['container']);
    self::assertSame([], $result['warnings']);
    self::assertTrue($this->reload($box->getId())->getIsContainer());

    // A slot given to the container without blocks
    $this->call(ModelUpdateTool::NAME, ['keyname' => 'box', 'operations' => [['op' => 'field_add', 'field' => ['keyname' => 'left', 'name' => 'Left', 'type' => 'group', 'options' => ['slot' => true]]]]]);
    self::assertSame(['left'], array_keys($this->reload($box->getId())->getSlots()));
  }
}
