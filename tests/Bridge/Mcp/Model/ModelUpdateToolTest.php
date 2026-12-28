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

use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelChanges;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelEditor;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelFormData;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelSaver;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelValues;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ModelUpdateTool;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The tool content_block_model_update: the operations set, field_add, field_update, field_move, field_remove applied
 * in their order, all or nothing, through ONE submission of the form of the module of the components (every field of
 * the model in it: a field not touched is kept); the model read again; the warnings; the reset after a failure.
 */
#[CoversClass(ModelUpdateTool::class)]
#[CoversClass(ModelSaver::class)]
#[CoversClass(ModelEditor::class)]
#[CoversClass(ModelValues::class)]
#[CoversClass(ModelFormData::class)]
#[CoversClass(ModelChanges::class)]
final class ModelUpdateToolTest extends ModelTestCase
{
  /**
   * testTheOperations
   * set, field_add (in a group added by the call), field_update (keyname: a warning), field_move, field_remove; the
   * path of the field of each operation; the fields not touched kept, the field removed deleted.
   *
   * @return void
   */
  public function testTheOperations(): void
  {
    $text = $this->text();
    $this->save();
    $this->mcpLogin('root');
    $ids = self::ids($text);

    $result = self::json($this->call(ModelUpdateTool::NAME, ['id' => $text->getId(), 'operations' => [
      ['op' => 'set', 'properties' => ['name' => 'Text 2', 'container' => true, 'accepts' => ['layout' => false], 'variants' => [['keyname' => 'light', 'label' => 'Light']]]],
      ['op' => 'field_add', 'field' => ['keyname' => 'box', 'name' => 'Box', 'type' => 'group']],
      ['op' => 'field_add', 'parent' => 'box', 'field' => ['keyname' => 'body', 'name' => 'Body', 'type' => 'wysiwyg']],
      ['op' => 'field_update', 'field' => $ids['title'], 'properties' => ['keyname' => 'heading', 'name' => 'Heading', 'options' => ['tags' => ['h3']]]],
      ['op' => 'field_move', 'field' => 'choice', 'parent' => 'grp', 'index' => 0],
      ['op' => 'field_remove', 'field' => 'grp.num'],
    ]]));
    self::assertSame([
      ['op' => 'set', 'field' => null],
      ['op' => 'field_add', 'field' => 'box'],
      ['op' => 'field_add', 'field' => 'box.body'],
      ['op' => 'field_update', 'field' => 'heading'],
      ['op' => 'field_move', 'field' => 'grp.choice'],
      ['op' => 'field_remove', 'field' => 'grp.num'],
    ], $result['operations']);
    $model = $result['model'];
    self::assertSame('Text 2', $model['name']);
    self::assertTrue($model['container']);
    self::assertFalse($model['accepts']['layout']);
    self::assertTrue($model['accepts']['libraries'], 'An object merged by key.');
    self::assertSame(['light'], array_column($model['variants'], 'keyname'), 'A list replaced.');
    self::assertSame(['heading', 'grp', 'box'], array_column($model['fields'], 'keyname'));
    self::assertSame($ids['title'], $model['fields'][0]['id'], 'The same field.');
    self::assertSame(['h3'], $model['fields'][0]['options']['tags']);
    self::assertTrue($model['fields'][0]['required'], 'A property not sent is kept.');
    self::assertSame(['choice'], array_column($model['fields'][1]['fields'], 'keyname'));
    self::assertSame($ids['choice'], $model['fields'][1]['fields'][0]['id']);
    self::assertSame(['body'], array_column($model['fields'][2]['fields'], 'keyname'));
    self::assertSame([$this->message('content_block.mcp.model_warnings.field_keyname', ['%before%' => 'title', '%after%' => 'heading'])], $result['warnings']);
    $this->doctrine()->clear();
    self::assertNull($this->doctrine()->find(EditorComponentType::class, $ids['num']), 'The field removed is deleted.');
    self::assertSame(5, $this->rows(EditorComponentType::class));
  }

  /**
   * testTheFieldsNotMentionedAreKept
   * An operation on the general properties only: every field, its id, its place and its values kept (the submission of
   * the form holds every field of the model, a field left out of it would be deleted).
   *
   * @return void
   */
  public function testTheFieldsNotMentionedAreKept(): void
  {
    $text = $this->text();
    $this->used($text);
    $this->save();
    $this->mcpLogin('root');
    $ids = self::ids($text);

    $model = self::json($this->call(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [['op' => 'set', 'properties' => ['name' => 'Renamed']]]]))['model'];
    self::assertSame('Renamed', $model['name']);
    self::assertSame([$ids['title'], $ids['choice'], $ids['grp']], array_column($model['fields'], 'id'));
    self::assertSame($ids['num'], $model['fields'][2]['fields'][0]['id']);
    self::assertSame([1, 0, 0], array_column($model['fields'], 'values'));
    self::assertSame(1, $model['fields'][2]['fields'][0]['values']);
    self::assertSame(4, $this->rows(EditorComponentType::class));
    self::assertSame(2, $this->rows(ComponentValue::class), 'The values kept.');
    $saved = $this->reload($text->getId());
    self::assertSame('grp', $this->fieldOf($saved, 'num')->getParent()?->getKeyname());
    self::assertTrue($this->fieldOf($saved, 'title')->getIsRequired());
    self::assertSame(['choices' => ['a' => 'A', 'b' => 'B'], 'multiple' => true], array_intersect_key($this->fieldOf($saved, 'choice')->getOptions(), ['choices' => true, 'multiple' => true]));

    // No operation: the model as it is
    $result = self::json($this->call(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => []]));
    self::assertSame([], $result['operations']);
    self::assertSame($model, $result['model']);
  }

  /**
   * testTheRemovalOfAFieldOfAModelNotUsed
   * A model without blocks: a group removed with its fields, deleted from the database.
   *
   * @return void
   */
  public function testTheRemovalOfAFieldOfAModelNotUsed(): void
  {
    $text = $this->text();
    $this->save();
    $this->mcpLogin('root');
    $ids = self::ids($text);

    $result = self::json($this->call(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [['op' => 'field_remove', 'field' => $ids['grp']]]]));
    self::assertSame([['op' => 'field_remove', 'field' => 'grp']], $result['operations']);
    self::assertSame(['title', 'choice'], array_column($result['model']['fields'], 'keyname'));
    self::assertSame([], $result['warnings']);
    $this->doctrine()->clear();
    self::assertNull($this->doctrine()->find(EditorComponentType::class, $ids['grp']));
    self::assertNull($this->doctrine()->find(EditorComponentType::class, $ids['num']), 'With its fields.');
    self::assertSame(2, $this->rows(EditorComponentType::class));
  }

  /**
   * testTheGeneralProperties
   * set: the keyname changed (a warning), made from the name when null, a template changed (a warning when Twig does
   * not find it), a style axis removed by null, the texts by language merged.
   *
   * @return void
   */
  public function testTheGeneralProperties(): void
  {
    $text = $this->text();
    $text->setTranslations(['fr' => ['name' => 'Texte']]);
    $this->save();
    $this->mcpLogin('root');

    $result = self::json($this->call(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [
      ['op' => 'set', 'properties' => ['keyname' => 'paragraph', 'templates' => ['web' => 'paragraph.html.twig'], 'styles' => ['align' => null], 'translations' => ['fr' => ['description' => 'Un paragraphe.']]]],
      ['op' => 'set', 'properties' => ['enabled' => false, 'renderCache' => true, 'description' => null, 'id' => 'ignored', 'usage' => ['blocks' => 9]]],
    ]]));
    $model = $result['model'];
    self::assertSame('paragraph', $model['keyname']);
    self::assertSame(['web' => 'paragraph.html.twig'], $model['templates']);
    self::assertSame([], $model['styles']);
    self::assertSame(['fr' => ['name' => 'Texte', 'description' => 'Un paragraphe.']], $model['translations'], 'Merged by key.');
    self::assertFalse($model['enabled']);
    self::assertTrue($model['renderCache']);
    self::assertNull($model['description']);
    self::assertSame($text->getId(), $model['id'], 'The read only properties ignored.');
    self::assertSame([
      $this->message('content_block.mcp.model_warnings.template', ['%channel%' => 'web', '%template%' => 'paragraph.html.twig']),
      $this->message('content_block.mcp.model_warnings.keyname', ['%before%' => 'text', '%after%' => 'paragraph']),
    ], $result['warnings']);

    // The same template again: no warning; the keyname null is made from the name
    $result = self::json($this->call(ModelUpdateTool::NAME, ['keyname' => 'paragraph', 'operations' => [['op' => 'set', 'properties' => ['keyname' => null, 'name' => 'Lead text', 'templates' => ['web' => 'paragraph.html.twig']]]]]));
    self::assertSame('lead-text', $result['model']['keyname']);
    self::assertSame([$this->message('content_block.mcp.model_warnings.keyname', ['%before%' => 'paragraph', '%after%' => 'lead-text'])], $result['warnings']);
  }

  /**
   * testTheKeynameOfAnotherModel
   * The keyname of another model refused by the form of the admin (the error of the property "keyname"), nothing
   * saved; the keyname of the model itself accepted.
   *
   * @return void
   */
  public function testTheKeynameOfAnotherModel(): void
  {
    $text = $this->text();
    $this->editorComponent('quote')->setCategory('text');
    $this->save();
    $this->mcpLogin('root');

    $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [['op' => 'set', 'properties' => ['keyname' => 'quote', 'name' => 'Copy']]]]);
    self::assertSame([[null, 'keyname']], self::errors($exception));
    self::assertSame([$this->message('content_block.editor_component.errors.keyname_used', ['%keyname%' => 'quote'])], self::messages($exception));
    $saved = $this->reload($text->getId());
    self::assertSame('text', $saved->getKeyname());
    self::assertNotSame('Copy', $saved->getName(), 'Nothing saved.');

    $result = self::json($this->call(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [['op' => 'set', 'properties' => ['keyname' => 'text', 'name' => 'Text again']]]]));
    self::assertSame('text', $result['model']['keyname']);
    self::assertSame([], $result['warnings']);
  }

  /**
   * testTheFieldOperations
   * A field by its id or the path of its keynames; field_add at an index; field_move in its parent; field_update of
   * the options and the texts.
   *
   * @return void
   */
  public function testTheFieldOperations(): void
  {
    $text = $this->text();
    $this->save();
    $this->mcpLogin('root');
    $ids = self::ids($text);

    $result = self::json($this->call(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [
      ['op' => 'field_add', 'index' => 0, 'field' => ['keyname' => 'kicker', 'name' => 'Kicker', 'type' => 'text']],
      ['op' => 'field_add', 'parent' => $ids['grp'], 'index' => 0, 'field' => ['keyname' => 'label', 'name' => 'Label', 'type' => 'text']],
      ['op' => 'field_move', 'field' => 'grp', 'index' => 1],
      ['op' => 'field_update', 'field' => 'grp.num', 'properties' => ['required' => true, 'hideLabel' => true, 'options' => ['max' => null, 'step' => 0.5], 'translations' => ['fr' => ['name' => 'Nombre']]]],
      ['op' => 'field_update', 'field' => 'choice', 'properties' => ['options' => ['choices' => ['a' => 'A', 'c' => 'C']], 'translations' => ['fr' => ['choices' => ['c' => 'Cé']]]]],
    ]]));
    self::assertSame(['kicker', 'grp', 'title', 'choice'], array_column($result['model']['fields'], 'keyname'));
    self::assertSame(['label', 'num'], array_column($result['model']['fields'][1]['fields'], 'keyname'));
    $num = $result['model']['fields'][1]['fields'][1];
    self::assertSame([true, true, ['min' => 1, 'max' => null, 'step' => 0.5], ['fr' => ['name' => 'Nombre']]], [$num['required'], $num['hideLabel'], $num['options'], $num['translations']]);
    self::assertSame(['a' => 'A', 'c' => 'C'], $result['model']['fields'][3]['options']['choices'], 'A choice list replaced.');
    self::assertSame(['fr' => ['choices' => ['c' => 'Cé']]], $result['model']['fields'][3]['translations']);
    self::assertSame(['kicker', 'grp.label', 'grp', 'grp.num', 'choice'], array_column($result['operations'], 'field'));
  }

  /**
   * testTheErrorsOfTheOperations
   * The errors by operation (index, name, field, property); nothing is saved.
   *
   * @return void
   */
  public function testTheErrorsOfTheOperations(): void
  {
    $text = $this->text();
    $this->save();
    $this->mcpLogin('root');

    $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [
      ['op' => 'set', 'properties' => ['name' => 'Changed', 'styles' => ['align' => ['values' => ['middle']]]]],
      ['op' => 'field_update', 'field' => 'title', 'properties' => ['type' => 'text']],
      ['op' => 'field_move', 'field' => 'grp', 'parent' => 'grp.num'],
      ['op' => 'field_move', 'field' => 'grp', 'parent' => 'grp'],
      ['op' => 'field_add', 'field' => ['keyname' => 'choice', 'name' => 'Choice', 'type' => 'text']],
      ['op' => 'field_add', 'index' => 9, 'field' => ['keyname' => 'other', 'name' => 'Other', 'type' => 'text']],
      ['op' => 'field_remove', 'field' => 'missing'],
      ['op' => 'drop'],
      ['op' => 'field_update', 'field' => 'choice', 'properties' => ['keyname' => 'title']],
      ['op' => 'field_update', 'field' => 'title', 'properties' => ['fields' => []]],
      ['op' => 'field_add', 'parent' => 'title', 'field' => ['keyname' => 'q', 'name' => 'Q', 'type' => 'text']],
      ['op' => 'field_remove', 'field' => 'title', 'parent' => null],
      ['op' => 'set', 'properties' => ['name']],
      ['op' => 'field_update', 'field' => 'title', 'properties' => ['options' => ['min' => 1]]],
    ]]);
    self::assertSame([
      [0, 'set', null, 'styles.align'],
      [1, 'field_update', 'title', 'type'],
      [2, 'field_move', 'grp.num', 'parent'],
      [3, 'field_move', 'grp', 'parent'],
      [4, 'field_add', 'choice', 'keyname'],
      [5, 'field_add', null, 'index'],
      [6, 'field_remove', null, 'field'],
      [7, 'drop', null, 'op'],
      [8, 'field_update', 'title', 'keyname'],
      [9, 'field_update', 'title', 'fields'],
      [10, 'field_add', 'title', 'parent'],
      [11, 'field_remove', null, 'parent'],
      [12, 'set', null, 'properties'],
      [13, 'field_update', 'title', 'options.min'],
    ], array_map(static fn (array $error): array => [$error['operation'], $error['op'], $error['field'], $error['property']], $exception->getDetails()['errors']));
    self::assertSame($this->message('content_block.mcp.model_errors.type_fixed', ['%type%' => 'title']), self::messages($exception)[1], 'The type of a field is fixed.');
    self::assertSame('Text', $this->reload($text->getId())->getName());
    self::assertSame(4, $this->rows(EditorComponentType::class));
  }

  /**
   * testAnOperationThatIsNotAnObject
   * An operation that is not an object is an error, as an operation unknown (the JSON Schema of the server refuses it
   * first; the tool must not ignore it when it is called directly).
   *
   * @return void
   */
  public function testAnOperationThatIsNotAnObject(): void
  {
    $text = $this->text();
    $this->save();
    $this->mcpLogin('root');

    $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [['op' => 'set', 'properties' => ['name' => 'Changed']], 'field_remove']]);
    self::assertSame([[null, 'op']], self::errors($exception));
    self::assertSame('Text', $this->reload($text->getId())->getName());
  }

  /**
   * testAllOrNothing
   * Valid operations around an operation that is not valid: nothing is saved, only the operation in error is given.
   *
   * @return void
   */
  public function testAllOrNothing(): void
  {
    $text = $this->text();
    $this->save();
    $this->mcpLogin('root');

    $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [
      ['op' => 'set', 'properties' => ['name' => 'Changed']],
      ['op' => 'field_add', 'field' => ['keyname' => 'body', 'name' => 'Body', 'type' => 'wysiwyg']],
      ['op' => 'field_remove', 'field' => 'grp.missing'],
      ['op' => 'field_remove', 'field' => 'choice'],
    ]]);
    self::assertSame([[2, 'field_remove', null, 'field']], array_map(static fn (array $error): array => [$error['operation'], $error['op'], $error['field'], $error['property']], $exception->getDetails()['errors']));
    $saved = $this->reload($text->getId());
    self::assertSame('Text', $saved->getName());
    self::assertSame(['title', 'choice', 'grp', 'num'], array_values(array_map(static fn (EditorComponentTypeInterface $field): string => (string) $field->getKeyname(), $saved->getFields()->toArray())));
  }

  /**
   * testAMoveTooDeep
   * A group with its fields moved into a group: refused when its fields would be nested on more than FIELDS_DEPTH
   * levels, the error given with its operation and its field.
   *
   * @return void
   */
  public function testAMoveTooDeep(): void
  {
    $text = $this->text();
    $this->save();
    $this->mcpLogin('root');
    $this->call(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [
      ['op' => 'field_add', 'field' => ['keyname' => 'box', 'name' => 'Box', 'type' => 'group', 'fields' => [['keyname' => 'inner', 'name' => 'Inner', 'type' => 'group', 'fields' => [['keyname' => 'x', 'name' => 'X', 'type' => 'text']]]]]],
    ]]);

    $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [['op' => 'field_move', 'field' => 'box', 'parent' => 'grp']]]);
    self::assertSame([[0, 'field_move', 'box', 'parent']], array_map(static fn (array $error): array => [$error['operation'], $error['op'], $error['field'], $error['property']], $exception->getDetails()['errors']));
    self::assertSame([$this->message('content_block.mcp.model_errors.field_depth', ['%max%' => '3'])], self::messages($exception));
    self::assertNull($this->fieldOf($this->reload($text->getId()), 'box')->getParent());
  }

  /**
   * testTheParentOfAMove
   * field_move without parent: the field stays in its parent; with the parent null: the first level. A field moved
   * into a parent placed after it in the same place.
   *
   * @return void
   */
  public function testTheParentOfAMove(): void
  {
    $this->text();
    $this->save();
    $this->mcpLogin('root');

    $result = self::json($this->call(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [
      ['op' => 'field_add', 'parent' => 'grp', 'field' => ['keyname' => 'unit', 'name' => 'Unit', 'type' => 'text']],
      ['op' => 'field_move', 'field' => 'grp.unit', 'index' => 0],
      ['op' => 'field_move', 'field' => 'grp.num', 'parent' => null, 'index' => 0],
      ['op' => 'field_move', 'field' => 'title', 'parent' => 'grp'],
    ]]));
    self::assertSame(['grp.unit', 'grp.unit', 'num', 'grp.title'], array_column($result['operations'], 'field'));
    self::assertSame(['num', 'choice', 'grp'], array_column($result['model']['fields'], 'keyname'));
    self::assertSame(['unit', 'title'], array_column($result['model']['fields'][2]['fields'], 'keyname'));
  }

  /**
   * testTheKeynameOfAField
   * A keyname of a field out of the format of the admin: the error given with its operation.
   *
   * @return void
   */
  public function testTheKeynameOfAField(): void
  {
    $text = $this->text();
    $this->save();
    $this->mcpLogin('root');

    $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [
      ['op' => 'set', 'properties' => ['name' => 'Changed']],
      ['op' => 'field_update', 'field' => 'title', 'properties' => ['keyname' => 'the title']],
    ]]);
    self::assertSame([[1, 'field_update', 'title', 'keyname']], array_map(static fn (array $error): array => [$error['operation'], $error['op'], $error['field'], $error['property']], $exception->getDetails()['errors']));
    self::assertSame([$this->message('content_block.mcp.model_errors.field_keyname', ['%keyname%' => 'the title'])], self::messages($exception));
    self::assertSame('Text', $this->reload($text->getId())->getName());
  }

  /**
   * testTheBounds
   * MAX_OPERATIONS operations by call, MAX_TEXT_BYTES of text, MAX_FIELDS fields in the model once changed.
   *
   * @return void
   */
  public function testTheBounds(): void
  {
    $text = $this->text();
    $this->save();
    $this->mcpLogin('root');

    $result = $this->call(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => array_fill(0, ModelSaver::MAX_OPERATIONS, ['op' => 'set', 'properties' => []])]);
    self::assertCount(ModelSaver::MAX_OPERATIONS, $result['operations']);
    $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => array_fill(0, ModelSaver::MAX_OPERATIONS + 1, ['op' => 'set', 'properties' => []])]);
    self::assertSame('content_block.mcp.model_errors.operations_max', $exception->getMessageKey());
    self::assertSame(['%max%' => '50'], $exception->getParameters());
    $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [['op' => 'set', 'properties' => ['description' => str_repeat('a', ModelSaver::MAX_TEXT_BYTES)]]]]);
    self::assertSame('content_block.mcp.model_errors.text_max', $exception->getMessageKey());

    $operations = [];
    for ($index = 0; $index <= ModelEditor::MAX_FIELDS - 4; ++$index)
    {
      $operations[] = ['op' => 'field_add', 'field' => ['keyname' => "f{$index}", 'name' => 'F', 'type' => 'text']];
    }
    $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [['op' => 'field_add', 'field' => ['keyname' => 'many', 'name' => 'Many', 'type' => 'group', 'fields' => array_column($operations, 'field')]]]]);
    self::assertSame([[null, 'fields']], self::errors($exception), '4 fields and 97 new ones.');
    self::assertSame(4, $this->rows(EditorComponentType::class));
    self::assertSame('Text', $this->reload($text->getId())->getName());
  }

  /**
   * testAFailedSaveThenACall
   * A model refused by the form: nothing is saved (the EntityManager cleared, a later flush saves nothing); the next
   * call of the request works.
   *
   * @return void
   */
  public function testAFailedSaveThenACall(): void
  {
    $text = $this->text();
    $this->save();
    $this->mcpLogin('root');

    $exception = $this->failure(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [
      ['op' => 'set', 'properties' => ['name' => 'Changed', 'variants' => []]],
      ['op' => 'field_add', 'field' => ['keyname' => 'body', 'name' => 'Body', 'type' => 'wysiwyg']],
      ['op' => 'set', 'properties' => ['templates' => ['web' => 'no twig']]],
    ]]);
    self::assertSame([[null, 'templates.web']], self::errors($exception));
    $this->doctrine()->flush();
    $saved = $this->reload($text->getId());
    self::assertSame('Text', $saved->getName());
    self::assertCount(2, $saved->getVariants());
    self::assertCount(4, $saved->getFields());

    $result = self::json($this->call(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [['op' => 'set', 'properties' => ['name' => 'Changed']], ['op' => 'field_add', 'field' => ['keyname' => 'body', 'name' => 'Body', 'type' => 'wysiwyg']]]]));
    self::assertSame('Changed', $result['model']['name']);
    self::assertSame(['title', 'choice', 'grp', 'body'], array_column($result['model']['fields'], 'keyname'));
    self::assertSame(['light', 'dark'], array_column($result['model']['variants'], 'keyname'), 'Nothing of the failed call.');
    self::assertSame('Changed', $this->reload($text->getId())->getName());
  }

  /**
   * testAFailedCreationThenAnUpdate
   * A creation refused, then an update of another model in the same request: only the update is saved.
   *
   * @return void
   */
  public function testAFailedCreationThenAnUpdate(): void
  {
    $text = $this->text();
    $this->save();
    $this->mcpLogin('root');

    $this->failure('content_block_model_create', ['model' => ['name' => 'Bad', 'category' => 'text', 'templates' => ['web' => '../escape.twig']]]);
    $this->call(ModelUpdateTool::NAME, ['keyname' => 'text', 'operations' => [['op' => 'set', 'properties' => ['name' => 'After']]]]);
    $this->doctrine()->flush();
    self::assertSame('After', $this->reload($text->getId())->getName());
    self::assertSame(1, $this->rows(EditorComponent::class), 'The model refused is not saved.');
  }
}
