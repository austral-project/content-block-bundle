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

use Austral\ContentBlockBundle\Bridge\Admin\Admin\EditorComponentAdmin;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelChanges;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelEditor;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelErrors;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelFormData;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelSaver;
use Austral\ContentBlockBundle\Bridge\Mcp\Model\ModelValues;
use Austral\ContentBlockBundle\Bridge\Mcp\Tool\ModelCreateTool;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The tool content_block_model_create: the whole model (general properties and the tree of the fields) in one call,
 * saved through the form of the module of the components; the errors of the format and of the form, by field and
 * property, and nothing saved; the bounds.
 */
#[CoversClass(ModelCreateTool::class)]
#[CoversClass(ModelSaver::class)]
#[CoversClass(ModelEditor::class)]
#[CoversClass(ModelValues::class)]
#[CoversClass(ModelFormData::class)]
#[CoversClass(ModelErrors::class)]
#[CoversClass(ModelChanges::class)]
final class ModelCreateToolTest extends ModelTestCase
{
  /**
   * testACreation
   * A whole model: its texts in the other language, variants and variants of the fields in one call, a list with a
   * group, the keyname made from the name; saved with the tree of its fields.
   *
   * @return void
   */
  public function testACreation(): void
  {
    $this->mcpLogin('root');

    $result = self::json($this->call(ModelCreateTool::NAME, ['model' => [
      'name' => 'Team cards',
      'description' => 'Cards of the team.',
      'category' => 'text',
      'container' => false,
      'templates' => ['web' => '@AustralContentBlock/missing.html.twig'],
      'translations' => ['fr' => ['name' => 'Cartes', 'description' => 'Les cartes.']],
      'variants' => [['keyname' => 'grid', 'label' => 'Grid', 'default' => true, 'translations' => ['fr' => ['label' => 'Grille']]], ['keyname' => 'slider', 'label' => 'Slider']],
      'styles' => ['align' => ['values' => ['left', 'right'], 'default' => 'left']],
      'restrictions' => [['condition' => 'exclude', 'owner' => 'WebPage']],
      'fields' => [
        ['keyname' => 'title', 'name' => 'Title', 'type' => 'title', 'required' => true, 'options' => ['tags' => ['h2']], 'translations' => ['fr' => ['name' => 'Titre']]],
        ['keyname' => 'cards', 'name' => 'Cards', 'type' => 'list', 'options' => ['max' => 6], 'fields' => [
          ['keyname' => 'name', 'name' => 'Name', 'type' => 'text', 'variants' => ['slider']],
          ['keyname' => 'kind', 'name' => 'Kind', 'type' => 'choice', 'options' => ['choices' => ['dev' => 'Developer', 'pm' => 'Manager']], 'translations' => ['fr' => ['choices' => ['dev' => 'Développeur']]]],
          ['keyname' => 'more', 'name' => 'More', 'type' => 'group', 'options' => ['direction' => 'row'], 'fields' => [
            ['keyname' => 'size', 'name' => 'Size', 'type' => 'number', 'options' => ['min' => 0, 'step' => 0.5], 'hideLabel' => true],
          ]],
        ]],
      ],
    ]]));
    $model = $result['model'];
    self::assertSame('team-cards', $model['keyname'], 'Made from the name.');
    self::assertSame('Cards of the team.', $model['description']);
    self::assertSame(['fr' => ['name' => 'Cartes', 'description' => 'Les cartes.']], $model['translations']);
    self::assertSame([['keyname' => 'grid', 'label' => 'Grid', 'default' => true, 'translations' => ['fr' => ['label' => 'Grille']]], ['keyname' => 'slider', 'label' => 'Slider', 'default' => false, 'translations' => []]], $model['variants']);
    self::assertSame(['align' => ['values' => ['left', 'right'], 'default' => 'left']], $model['styles']);
    self::assertSame([['condition' => 'exclude', 'owner' => 'WebPage', 'ownerId' => 'all', 'area' => 'all', 'container' => 'all']], $model['restrictions']);
    self::assertSame(['title', 'cards'], array_column($model['fields'], 'keyname'));
    self::assertTrue($model['fields'][0]['required']);
    self::assertSame(['fr' => ['name' => 'Titre']], $model['fields'][0]['translations']);
    self::assertSame(['max' => 6], array_intersect_key($model['fields'][1]['options'], ['max' => true]));
    [$name, $kind, $more] = $model['fields'][1]['fields'];
    self::assertSame(['slider'], $name['variants'], 'The variants of a field, with the variants of the model, in one call.');
    self::assertSame(['fr' => ['choices' => ['dev' => 'Développeur']]], $kind['translations']);
    self::assertSame('row', $more['options']['direction']);
    self::assertSame(['keyname' => 'size', 'hideLabel' => true, 'options' => ['min' => 0, 'max' => null, 'step' => 0.5]], array_intersect_key($more['fields'][0], array_flip(['keyname', 'hideLabel', 'options'])));
    self::assertSame(['blocks' => 0], $model['usage']);
    self::assertSame([$this->message('content_block.mcp.model_warnings.template', ['%channel%' => 'web', '%template%' => '@AustralContentBlock/missing.html.twig'])], $result['warnings'], 'The template not found: a warning, saved as it is.');

    // Saved: the template as given, the tree of the fields
    $saved = $this->reload($model['id']);
    self::assertSame('@AustralContentBlock/missing.html.twig', $saved->getTemplate('web'));
    self::assertCount(6, $saved->getFields());
    $size = $this->fieldOf($saved, 'size');
    self::assertSame('more', $size->getParent()?->getKeyname());
    self::assertSame('cards', $size->getParent()->getParent()?->getKeyname());
    self::assertNull($this->fieldOf($saved, 'cards')->getParent());
  }

  /**
   * testTheKeynameOfTheModel
   * The keyname made from the name when it is null or empty (another one when the name gives a keyname taken); the
   * keyname of another model refused.
   *
   * @return void
   */
  public function testTheKeynameOfTheModel(): void
  {
    $this->text();
    $this->save();
    $this->mcpLogin('root');

    self::assertSame('my-block', $this->call(ModelCreateTool::NAME, ['model' => ['keyname' => null, 'name' => 'My block', 'category' => 'text']])['model']['keyname']);
    $keyname = $this->call(ModelCreateTool::NAME, ['model' => ['keyname' => '', 'name' => 'Text', 'category' => 'text']])['model']['keyname'];
    self::assertNotSame('text', $keyname, 'Not the keyname of another model.');
    self::assertStringStartsWith('text', (string) $keyname);
    self::assertSame('given', $this->call(ModelCreateTool::NAME, ['model' => ['keyname' => 'given', 'name' => 'Other', 'category' => 'text']])['model']['keyname']);

    $exception = $this->failure(ModelCreateTool::NAME, ['model' => ['keyname' => 'text', 'name' => 'Copy', 'category' => 'text']]);
    self::assertSame([[null, 'keyname']], self::errors($exception));
    self::assertSame([$this->message('content_block.editor_component.errors.keyname_used', ['%keyname%' => 'text'])], self::messages($exception));
    self::assertSame(4, $this->rows(EditorComponent::class));
  }

  /**
   * testTheDepthOfTheFields
   * The fields nested on FIELDS_DEPTH levels; one more level refused.
   *
   * @return void
   */
  public function testTheDepthOfTheFields(): void
  {
    $this->mcpLogin('root');
    $group = static fn (string $keyname, array $fields): array => ['keyname' => $keyname, 'name' => ucfirst($keyname), 'type' => 'group', 'fields' => $fields];
    $text = ['keyname' => 'body', 'name' => 'Body', 'type' => 'text'];
    self::assertSame(3, EditorComponentAdmin::FIELDS_DEPTH);

    $model = $this->call(ModelCreateTool::NAME, ['model' => ['name' => 'Deep', 'category' => 'text', 'fields' => [$group('a', [$group('b', [$text])])]]])['model'];
    self::assertSame('body', self::json($model)['fields'][0]['fields'][0]['fields'][0]['keyname']);

    $exception = $this->failure(ModelCreateTool::NAME, ['model' => ['name' => 'Deeper', 'category' => 'text', 'fields' => [$group('a', [$group('b', [$group('c', [$text])])])]]]);
    self::assertSame([['a.b.c.body', null]], self::errors($exception));
    self::assertSame([$this->message('content_block.mcp.model_errors.field_depth', ['%max%' => '3'])], self::messages($exception));
    self::assertSame(1, $this->rows(EditorComponent::class));
  }

  /**
   * testTheErrorsOfTheFormat
   * The errors found before the form, all of them in one answer: by field (path of keynames) and property; nothing
   * saved.
   *
   * @return void
   */
  public function testTheErrorsOfTheFormat(): void
  {
    $this->mcpLogin('root');

    $exception = $this->failure(ModelCreateTool::NAME, ['model' => [
      'name' => 'Bad',
      'category' => 'text',
      'color' => 'red',
      'variants' => [['keyname' => 'a', 'label' => 'A'], ['keyname' => 'a', 'label' => 'B']],
      'styles' => ['nope' => ['values' => ['x']]],
      'restrictions' => [['condition' => 'maybe', 'owner' => 'WebPage']],
      'fields' => [
        ['keyname' => 'title', 'name' => 'Title', 'type' => 'unknown'],
        ['keyname' => 'body', 'name' => 'Body', 'type' => 'text', 'options' => ['tags' => ['h2']]],
        ['keyname' => 'line', 'name' => 'Line', 'type' => 'text', 'fields' => [['keyname' => 'x', 'name' => 'X', 'type' => 'text']]],
        ['keyname' => 'pick', 'name' => 'Pick', 'type' => 'choice', 'options' => ['choices' => ['a:b' => 'A']]],
        ['keyname' => 'num', 'name' => 'Num', 'type' => 'number', 'options' => ['min' => 'one']],
        ['keyname' => 'box', 'name' => 'Box', 'type' => 'group', 'options' => ['direction' => 'diagonal']],
        ['keyname' => 'other', 'name' => 'Other', 'type' => 'text', 'color' => 'red'],
        ['keyname' => '', 'name' => 'Empty', 'type' => 'text'],
        ['keyname' => 'twice', 'name' => 'Twice', 'type' => 'text'],
        ['keyname' => 'twice', 'name' => 'Twice', 'type' => 'text'],
        'text',
      ],
    ]]);
    self::assertSame([
      [null, 'color'],
      [null, 'variants[1]'],
      [null, 'styles.nope'],
      [null, 'restrictions[0]'],
      ['title', 'type'],
      ['body', 'options.tags'],
      ['line', 'fields'],
      ['pick', 'options.choices'],
      ['num', 'options.min'],
      ['box', 'options.direction'],
      ['other', 'color'],
      ['?', 'keyname'],
      ['twice', 'keyname'],
      [null, 'field'],
    ], self::errors($exception));
    self::assertSame($this->message('content_block.mcp.model_errors.option_type', ['%option%' => 'tags', '%type%' => 'text', '%options%' => '-']), self::messages($exception)[5]);
    self::assertSame(['%count%' => '14'], $exception->getParameters());

    $exception = $this->failure(ModelCreateTool::NAME, ['model' => ['name' => 'Bad', 'category' => 'text', 'fields' => ['a' => ['keyname' => 'a', 'name' => 'A', 'type' => 'text']]]]);
    self::assertSame([[null, 'fields']], self::errors($exception), 'The fields are a list.');
    foreach ([[1, 2], 'text', null] as $model)
    {
      self::assertSame('content_block.mcp.model_errors.model_object', $this->failure(ModelCreateTool::NAME, ['model' => $model])->getMessageKey());
    }
    self::assertContains([null, 'name'], self::errors($this->failure(ModelCreateTool::NAME, ['model' => []])), 'An empty object: the form needs the name.');
    self::assertSame(0, $this->rows(EditorComponent::class), 'Nothing is saved.');
  }

  /**
   * testTheErrorsOfTheForm
   * The rules of the form of the admin: the name, the category, the template, the name of a field, two slots of the
   * same keyname, a slot in a list, the length of the description (and of its translation).
   *
   * @return void
   */
  public function testTheErrorsOfTheForm(): void
  {
    $this->mcpLogin('root');

    $exception = $this->failure(ModelCreateTool::NAME, ['model' => ['name' => 'Form', 'category' => 'text', 'templates' => ['web' => '../escape.twig'], 'fields' => [
      ['keyname' => 'title', 'type' => 'title'],
      ['keyname' => 'left', 'name' => 'Left', 'type' => 'group', 'options' => ['slot' => true], 'fields' => [['keyname' => 'zone', 'name' => 'Zone', 'type' => 'group', 'options' => ['slot' => true]]]],
      ['keyname' => 'right', 'name' => 'Right', 'type' => 'group', 'fields' => [['keyname' => 'zone', 'name' => 'Zone', 'type' => 'group', 'options' => ['slot' => true]]]],
    ]]]);
    $errors = self::errors($exception);
    self::assertContains([null, 'templates.web'], $errors);
    self::assertContains(['title', 'name'], $errors);
    self::assertContains([null, 'fields'], $errors, 'The slots of the same keyname (validateSlots()).');

    $exception = $this->failure(ModelCreateTool::NAME, ['model' => ['name' => 'List', 'category' => 'text', 'fields' => [
      ['keyname' => 'items', 'name' => 'Items', 'type' => 'list', 'fields' => [['keyname' => 'zone', 'name' => 'Zone', 'type' => 'group', 'options' => ['slot' => true]]]],
    ]]]);
    self::assertSame([[null, 'fields']], self::errors($exception), 'A slot in a list.');

    self::assertContains([null, 'category'], self::errors($this->failure(ModelCreateTool::NAME, ['model' => ['name' => 'No category']])));
    self::assertContains([null, 'name'], self::errors($this->failure(ModelCreateTool::NAME, ['model' => ['category' => 'text']])));

    $max = EditorComponentInterface::DESCRIPTION_MAX_LENGTH;
    self::assertSame([[null, 'description']], self::errors($this->failure(ModelCreateTool::NAME, ['model' => ['name' => 'Long', 'category' => 'text', 'description' => str_repeat('a', $max + 1)]])));
    self::assertSame([[null, 'translations.fr.description']], self::errors($this->failure(ModelCreateTool::NAME, ['model' => ['name' => 'Long', 'category' => 'text', 'translations' => ['fr' => ['description' => str_repeat('a', $max + 1)]]]])));
    self::assertSame(0, $this->rows(EditorComponent::class), 'Nothing is saved.');
    self::assertSame(0, $this->rows(EditorComponentType::class));

    self::assertSame(str_repeat('a', $max), $this->call(ModelCreateTool::NAME, ['model' => ['name' => 'Long', 'category' => 'text', 'description' => str_repeat('a', $max)]])['model']['description'], 'The longest description.');
  }

  /**
   * testThePropertiesNotOffered
   * A property that the form of the components does not offer is an error: a data provider without data providers, a
   * role JSON-LD without seo-bundle, the variants of a field without variants of the model.
   *
   * @return void
   */
  public function testThePropertiesNotOffered(): void
  {
    $this->mcpLogin('root');

    $exception = $this->failure(ModelCreateTool::NAME, ['model' => ['name' => 'Role', 'category' => 'text', 'dataProvider' => 'news', 'fields' => [
      ['keyname' => 'q', 'name' => 'Q', 'type' => 'text', 'jsonLdRole' => 'faqQuestion'],
      ['keyname' => 'r', 'name' => 'R', 'type' => 'text', 'variants' => ['dark']],
    ]]]);
    self::assertSame([[null, 'dataProvider'], ['q', 'jsonLdRole'], ['r', 'variants']], self::errors($exception));
    self::assertSame($this->message('content_block.mcp.model_errors.unavailable', ['%property%' => 'dataProvider']), self::messages($exception)[0]);

    // Their default values are accepted (the format read)
    $model = $this->call(ModelCreateTool::NAME, ['model' => ['name' => 'Role', 'category' => 'text', 'dataProvider' => null, 'fields' => [['keyname' => 'q', 'name' => 'Q', 'type' => 'text', 'jsonLdRole' => null, 'variants' => []]]]])['model'];
    self::assertSame('role', $model['keyname']);
  }

  /**
   * testTheTemplatesAndTheSlots
   * A template found by Twig: no warning; a container with a slot and what it accepts.
   *
   * @return void
   */
  public function testTheTemplatesAndTheSlots(): void
  {
    $this->text();
    $this->save();
    $this->mcpLogin('root');

    $result = self::json($this->call(ModelCreateTool::NAME, ['model' => ['name' => 'Columns', 'category' => 'layout', 'container' => true, 'templates' => ['web' => '@AustralContentBlock/area/area.html.twig'], 'fields' => [
      ['keyname' => 'left', 'name' => 'Left', 'type' => 'group', 'options' => ['slot' => true, 'accepts' => ['components' => ['text'], 'layout' => true]]],
      ['keyname' => 'right', 'name' => 'Right', 'type' => 'group', 'options' => ['slot' => true]],
    ]]]));
    self::assertSame([], $result['warnings']);
    self::assertSame('@AustralContentBlock/area/area.html.twig', $result['model']['templates']['web']);
    self::assertTrue($result['model']['container']);
    self::assertSame(['direction' => 'col', 'slot' => true, 'accepts' => ['categories' => [], 'components' => ['text'], 'layout' => true, 'libraries' => true]], $result['model']['fields'][0]['options']);
    self::assertSame(['categories' => [], 'components' => [], 'layout' => false, 'libraries' => true], $result['model']['fields'][1]['options']['accepts'], 'The default values of a slot.');

    $result = self::json($this->call(ModelCreateTool::NAME, ['model' => ['name' => 'No template', 'category' => 'text', 'templates' => ['web' => null]]]));
    self::assertSame(['web' => null], $result['model']['templates']);
    self::assertSame([], $result['warnings']);
  }

  /**
   * testTheBounds
   * At most MAX_FIELDS fields (all levels), at most MAX_TEXT_BYTES of text by call.
   *
   * @return void
   */
  public function testTheBounds(): void
  {
    $this->mcpLogin('root');
    $fields = static function (int $count): array {
      $fields = [];
      for ($index = 0; $index < $count; ++$index)
      {
        $fields[] = ['keyname' => "f{$index}", 'name' => 'F', 'type' => 'text'];
      }

      return $fields;
    };

    $exception = $this->failure(ModelCreateTool::NAME, ['model' => ['name' => 'Many', 'category' => 'text', 'fields' => [
      ['keyname' => 'box', 'name' => 'Box', 'type' => 'group', 'fields' => $fields(ModelEditor::MAX_FIELDS)],
    ]]]);
    self::assertSame([[null, 'fields']], self::errors($exception), 'The fields of all the levels.');
    self::assertSame([$this->message('content_block.mcp.model_errors.fields_max', ['%max%' => (string) ModelEditor::MAX_FIELDS])], self::messages($exception));

    $exception = $this->failure(ModelCreateTool::NAME, ['model' => ['name' => 'Big', 'category' => 'text', 'description' => str_repeat('a', ModelSaver::MAX_TEXT_BYTES)]]);
    self::assertSame('content_block.mcp.model_errors.text_max', $exception->getMessageKey());
    self::assertSame(['%max%' => '64'], $exception->getParameters());
    self::assertSame(0, $this->rows(EditorComponent::class));

    $model = $this->call(ModelCreateTool::NAME, ['model' => ['name' => 'Many', 'category' => 'text', 'fields' => $fields(ModelEditor::MAX_FIELDS)]])['model'];
    self::assertCount(ModelEditor::MAX_FIELDS, self::json($model)['fields']);
  }
}
