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

namespace Austral\ContentBlockBundle\Tests\Bridge\Admin\Functional;

use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorStateFactory;
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\FieldFormContext;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockBlockType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockEditorType;
use Austral\ContentBlockBundle\Field\Type\CodeType;
use Austral\ContentBlockBundle\Field\Type\PhoneType;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\WebPage;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Response;

/**
 * The editor of the blocks in the form of an owner (module "pages"): rendered, saved in the POST of the owner form,
 * checked by the server (placements, required fields, keys of other owners, CSRF, rights).
 */
#[CoversNothing]
final class EditorTest extends AdminTestCase
{
  /**
   * Prefix of the inputs of the editor of the area "master".
   */
  private const string PREFIX = 'form[contentBlocks_master][blocks]';

  /**
   * @var array<string, string> ids of the content
   */
  private array $ids = [];

  /**
   * setUp
   * A page: a section (container) with a text (title "Hello", body, link).
   *
   * @return void
   */
  protected function setUp(): void
  {
    parent::setUp();
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $section = $this->editorComponent('section', true);
    $text = $this->editorComponent('text', false, ['title' => 'title', 'body' => 'wysiwyg', 'link' => 'button']);
    $root = $this->component($page, $section);
    $block = $this->component($page, $text, $root);
    $this->value($block, 'title', 'Hello');
    $this->save();
    $this->ids = [
      'page' => $page->getId(),
      'section' => (string) $section->getId(),
      'text' => (string) $text->getId(),
      'root' => $root->getId(),
      'block' => $block->getId(),
    ];
    $this->ids['title'] = (string) $this->field('text', 'title')->getId();
    $this->ids['body'] = (string) $this->field('text', 'body')->getId();
  }

  /**
   * testTheEditorIsRendered
   * The editor, its blocks and the prototypes of the candidates; no inline script nor style in the HTML of the bundle.
   *
   * @return void
   */
  public function testTheEditorIsRendered(): void
  {
    $this->login('root');
    $response = $this->request('GET', $this->editUrl());
    self::assertSame(200, $response->getStatusCode());
    $document = self::html($response);
    $editor = $document->querySelector('[data-content-block-editor]');
    self::assertNotNull($editor);
    self::assertNotNull($editor->querySelector('[data-content-block-block="'.$this->ids['root'].'"]'));
    self::assertNotNull($editor->querySelector('[data-content-block-block="'.$this->ids['block'].'"]'));
    self::assertNotNull($editor->querySelector('template[data-content-block-prototype="ec:'.$this->ids['section'].'"]'));
    self::assertNotNull($editor->querySelector('template[data-content-block-prototype="ec:'.$this->ids['text'].'"]'));
    $places = json_decode((string) $editor->getAttribute('data-content-block-places'), true);
    self::assertIsArray($places);
    self::assertSame(['ec:'.$this->ids['section']], $places['root'], 'Only the container at the first level.');

    foreach ($editor->querySelectorAll('script') as $script)
    {
      self::assertTrue($script->hasAttribute('src'), 'No inline script in the editor.');
    }
    self::assertSame(0, $editor->querySelectorAll('[style]')->length, 'No inline style in the editor.');
    // Every picto of the editor is the one asked (not the default picto of design-bundle: a picto not found, or a
    // block reading a prop of its component in place of a variable of the template)
    self::assertGreaterThan(0, $editor->querySelectorAll('svg')->length);
    self::assertStringNotContainsString('<title>circle-help</title>', (string) $response->getContent(), 'No default picto.');
    foreach (['section', 'text'] as $editorComponent)
    {
      $prototype = self::prototype((string) $response->getContent(), 'ec:'.$this->ids[$editorComponent]);
      self::assertNotNull($prototype->querySelector('input[name="'.self::PREFIX.'[__block__][type]"]'));
      self::assertSame(0, $prototype->querySelectorAll('script:not([src]), [style]')->length);
    }
  }

  /**
   * testTheNamesAreEscaped
   * Names of the components, fields and categories typed in the admin are texts.
   *
   * @return void
   */
  public function testTheNamesAreEscaped(): void
  {
    $text = $this->doctrine()->find(EditorComponent::class, $this->ids['text']);
    self::assertInstanceOf(EditorComponent::class, $text);
    $text->setName('<b>Bold</b> component')->setCategory('<i>cat</i>');
    $field = $this->field('text', 'title');
    $field->setName('<img src=x onerror=alert(1)>');
    $this->doctrine()->flush();
    $this->login('root');

    $html = (string) $this->request('GET', $this->editUrl())->getContent();

    self::assertStringNotContainsString('<b>Bold</b>', $html);
    self::assertStringNotContainsString('<img src=x onerror', $html);
    self::assertStringNotContainsString('<i>cat</i>', $html);
    self::assertStringContainsString('&lt;b&gt;Bold&lt;/b&gt; component', $html);
  }

  /**
   * testASaveWithoutChange
   *
   * @return void
   */
  public function testASaveWithoutChange(): void
  {
    $this->login('root');
    $response = $this->submit();

    self::assertSame(302, $response->getStatusCode(), $this->errors($response));
    self::assertSame(2, $this->rows(Component::class));
    self::assertSame('Hello', $this->content('title'));
    $block = $this->doctrine()->find(Component::class, $this->ids['block']);
    self::assertInstanceOf(Component::class, $block);
    self::assertSame($this->ids['root'], $block->getParent()?->getId());
    $page = $this->doctrine()->find(WebPage::class, $this->ids['page']);
    self::assertNotNull($page?->getComponentsUpdated(), 'componentsUpdated of the owner.');
  }

  /**
   * testTheTextsAreStoredAsTyped
   * A text is stored as typed (escaped at render); a wysiwyg is cleaned (no script).
   *
   * @return void
   */
  public function testTheTextsAreStoredAsTyped(): void
  {
    $this->login('root');
    $response = $this->submit(function (array &$values): void {
      $this->set($values, "[{$this->ids['block']}][values][{$this->ids['title']}][content]", '<b>Tom & "Jerry"</b>');
      $this->set($values, "[{$this->ids['block']}][values][{$this->ids['body']}][content]", '<p onclick="x()">Body<script>alert(1)</script></p>');
    });

    self::assertSame(302, $response->getStatusCode(), $this->errors($response));
    self::assertSame('<b>Tom & "Jerry"</b>', $this->content('title'));
    $body = (string) $this->content('body');
    self::assertStringContainsString('Body', $body);
    self::assertStringNotContainsString('<script', $body);
    self::assertStringNotContainsString('onclick', $body);
  }

  /**
   * testANewBlockFromItsPrototype
   * A new block ("n…" key) created from the prototype of its candidate, placed in the section.
   *
   * @return void
   */
  public function testANewBlockFromItsPrototype(): void
  {
    $this->login('root');
    $response = $this->submit(function (array &$values, string $html): void {
      $this->addPrototype($values, $html, 'text', 'nnew0001', $this->ids['root'], 1, ['title' => 'New title']);
    });

    self::assertSame(302, $response->getStatusCode(), $this->errors($response));
    self::assertSame(3, $this->rows(Component::class));
    $new = $this->doctrine()->getRepository(Component::class)->findOneBy(['position' => 1]);
    self::assertInstanceOf(Component::class, $new);
    self::assertSame($this->ids['root'], $new->getParent()?->getId());
    self::assertSame($this->ids['text'], $new->getEditorComponent()?->getId());
    self::assertSame('WebPage', $new->getObjectClassname());
    self::assertSame($this->ids['page'], $new->getObjectId());
    self::assertSame(['New title'], array_values(array_map(static fn ($value): ?string => $value->getContent(), $new->getComponentValues()->toArray())));
  }

  /**
   * testAPlacementIsRefused
   * A text at the first level (only containers there): 422, nothing saved.
   *
   * @return void
   */
  public function testAPlacementIsRefused(): void
  {
    $this->login('root');
    $response = $this->submit(function (array &$values, string $html): void {
      $this->addPrototype($values, $html, 'text', 'nnew0001', '', 5, ['title' => 'At the root']);
    });

    self::assertSame(422, $response->getStatusCode());
    self::assertSame(2, $this->rows(Component::class));

    // An existing block moved to the first level
    $response = $this->submit(function (array &$values): void {
      $this->set($values, "[{$this->ids['block']}][parent]", '');
    });
    self::assertSame(422, $response->getStatusCode());
    $block = $this->doctrine()->find(Component::class, $this->ids['block']);
    self::assertSame($this->ids['root'], $block?->getParent()?->getId());
  }

  /**
   * testTheLimitsOfAnArea
   * The area "hero" (AdminKernel): the container "hero" only, once.
   *
   * @return void
   */
  public function testTheLimitsOfAnArea(): void
  {
    $this->ids['hero'] = (string) $this->editorComponent('hero', true)->getId();
    $this->save();
    $this->login('root');

    $editors = self::html($this->request('GET', $this->editUrl()))->querySelectorAll('[data-content-block-editor]');
    self::assertSame(3, $editors->length);
    self::assertFalse($editors->item(0)?->hasAttribute('data-content-block-max'));
    self::assertSame('1', $editors->item(1)?->getAttribute('data-content-block-max'));
    $places = json_decode((string) $editors->item(1)->getAttribute('data-content-block-places'), true);
    self::assertIsArray($places);
    self::assertSame(['ec:'.$this->ids['hero']], $places['root']);

    self::assertSame(422, $this->submit($this->addToHero(['section']))->getStatusCode(), 'A container that the area does not accept.');
    self::assertSame(422, $this->submit($this->addToHero(['hero', 'hero']))->getStatusCode(), 'More containers than the maximum.');
    self::assertSame(2, $this->rows(Component::class));

    $response = $this->submit($this->addToHero(['hero']));
    self::assertSame(302, $response->getStatusCode(), $this->errors($response));
    self::assertCount(1, $this->doctrine()->getRepository(Component::class)->findBy(['area' => 'hero']));

    $response = $this->submit($this->addToHero(['hero']));
    self::assertSame(422, $response->getStatusCode(), 'The area is full.');
    self::assertStringContainsString('This area already has its maximum number of containers.', (string) $response->getContent());
  }

  /**
   * testALibraryHasALinkToItsForm
   * A library placed in the page: its message and a link to its form in a new window, for a user who can edit the
   * libraries only.
   *
   * @return void
   */
  public function testALibraryHasALinkToItsForm(): void
  {
    $library = new Library();
    $library->setKeyname('reference')->setAccessibleInContent(true);
    $translate = new LibraryTranslate();
    $translate->setMaster($library);
    $translate->setLanguage('en');
    $translate->setIsReferent(true);
    $translate->setName('Reference');
    $library->addTranslates($translate);
    $this->doctrine()->persist($library);
    $this->doctrine()->persist($translate);
    $page = $this->doctrine()->find(WebPage::class, $this->ids['page']);
    $root = $this->doctrine()->find(Component::class, $this->ids['root']);
    self::assertInstanceOf(WebPage::class, $page);
    self::assertInstanceOf(Component::class, $root);
    $placed = new Component();
    $placed->setLibrary($library)->setPosition(1);
    $page->addComponent('master', $placed);
    $root->addChild($placed);
    $this->doctrine()->persist($placed);
    $this->save();
    $url = "/austral-admin/content-block/library/{$library->getId()}/edit";

    $this->login('root');
    $help = self::html($this->request('GET', $this->editUrl()))->querySelector('[data-content-block-block="'.$placed->getId().'"] .content-block-library-help');
    self::assertNotNull($help);
    self::assertStringContainsString('is edited in its own module.', (string) $help->textContent);
    $link = $help->querySelector('a[data-content-block-library-edit]');
    self::assertNotNull($link);
    self::assertSame($url, $link->getAttribute('href'));
    self::assertSame('_blank', $link->getAttribute('target'));
    self::assertSame('noopener', $link->getAttribute('rel'));
    self::assertSame('Edit the library "reference" (new window)', $link->getAttribute('title'));

    $this->login('editor');
    $help = self::html($this->request('GET', $this->editUrl()))->querySelector('[data-content-block-block="'.$placed->getId().'"] .content-block-library-help');
    self::assertNotNull($help);
    self::assertNull($help->querySelector('a'), 'No link for a user who cannot edit the libraries.');
  }

  /**
   * testTheContainerAddedByTheArea
   * The area "banner" (AdminKernel): its container "hero" is added by the editor, saved with the page, and cannot be
   * removed, moved or duplicated.
   *
   * @return void
   */
  public function testTheContainerAddedByTheArea(): void
  {
    $this->editorComponent('hero', true);
    $this->save();
    $this->login('root');

    $editor = self::html($this->request('GET', $this->editUrl()))->querySelectorAll('[data-content-block-editor]')->item(2);
    self::assertNotNull($editor);
    $blocks = $editor->querySelectorAll('[data-content-block-block]:not(template *)');
    self::assertSame(1, $blocks->length);
    $block = $blocks->item(0);
    self::assertSame(EditorStateFactory::autoKey('banner'), $block?->getAttribute('data-content-block-block'), 'A new block, the same at each request.');
    self::assertTrue($block->hasAttribute('data-content-block-fixed'));
    self::assertNull($block->querySelector('[data-content-block-delete], [data-content-block-handle], [data-content-block-duplicate], [data-content-block-move]'));
    self::assertNotNull($block->querySelector('[data-content-block-enable]'), 'It can be disabled.');

    $response = $this->submit();
    self::assertSame(302, $response->getStatusCode(), $this->errors($response));
    $saved = $this->doctrine()->getRepository(Component::class)->findBy(['area' => 'banner']);
    self::assertCount(1, $saved);
    $id = (string) $saved[0]->getId();

    $editor = self::html($this->request('GET', $this->editUrl()))->querySelectorAll('[data-content-block-editor]')->item(2);
    $block = $editor?->querySelector('[data-content-block-block]');
    self::assertSame($id, $block?->getAttribute('data-content-block-block'), 'The block saved, fixed.');
    self::assertTrue($block->hasAttribute('data-content-block-fixed'));
    self::assertNull($block->querySelector('[data-content-block-delete]'));

    $response = $this->submit(static function (array &$values) use ($id): void {
      $values = array_values(array_filter($values, static fn (array $input): bool => !str_contains($input[0], "[contentBlocks_banner][blocks][{$id}]")));
    });
    self::assertSame(422, $response->getStatusCode(), 'It cannot be removed.');
    self::assertStringContainsString('&quot;Hero&quot; is added to this area automatically: it cannot be removed or moved.', (string) $response->getContent());
    $this->doctrine()->clear();
    self::assertCount(1, $this->doctrine()->getRepository(Component::class)->findBy(['area' => 'banner']));
  }

  /**
   * testALimitAddedLaterDoesNotBlockTheSave
   * The containers already in the area are kept when the page is saved.
   *
   * @return void
   */
  public function testALimitAddedLaterDoesNotBlockTheSave(): void
  {
    $page = $this->doctrine()->find(WebPage::class, $this->ids['page']);
    self::assertInstanceOf(WebPage::class, $page);
    $hero = $this->editorComponent('hero', true);
    foreach ([0, 1] as $position)
    {
      $component = new Component();
      $component->setEditorComponent($hero)->setPosition($position);
      $page->addComponent('hero', $component);
      $this->doctrine()->persist($component);
    }
    $this->save();
    $this->login('root');

    $response = $this->submit();

    self::assertSame(302, $response->getStatusCode(), $this->errors($response));
    self::assertCount(2, $this->doctrine()->getRepository(Component::class)->findBy(['area' => 'hero']));
  }

  /**
   * testARequiredField
   *
   * @return void
   */
  public function testARequiredField(): void
  {
    $this->field('text', 'title')->setIsRequired(true);
    $this->doctrine()->flush();
    $this->login('root');

    $response = $this->submit(function (array &$values): void {
      $this->set($values, "[{$this->ids['block']}][values][{$this->ids['title']}][content]", '  ');
    });

    self::assertSame(422, $response->getStatusCode());
    self::assertSame('Hello', $this->content('title'));
  }

  /**
   * testARemovedBlockIsDeleted
   *
   * @return void
   */
  public function testARemovedBlockIsDeleted(): void
  {
    $this->login('root');
    $response = $this->submit(function (array &$values): void {
      $values = array_values(array_filter($values, fn (array $value): bool => !str_starts_with($value[0], self::PREFIX."[{$this->ids['block']}]")));
    });

    self::assertSame(302, $response->getStatusCode(), $this->errors($response));
    self::assertSame(1, $this->rows(Component::class));
    self::assertSame(0, $this->rows(ComponentValue::class));
  }

  /**
   * testTheKeysThatAreNotOfTheEditorAreIgnored
   * An unknown type, a key that is not a new key, the block of another owner: ignored; a parent of another owner:
   * refused.
   *
   * @return void
   */
  public function testTheKeysThatAreNotOfTheEditorAreIgnored(): void
  {
    $other = new WebPage('Other');
    $this->doctrine()->persist($other);
    $section = $this->doctrine()->find(EditorComponent::class, $this->ids['section']);
    $text = $this->doctrine()->find(EditorComponent::class, $this->ids['text']);
    self::assertInstanceOf(EditorComponent::class, $section);
    self::assertInstanceOf(EditorComponent::class, $text);
    $otherRoot = $this->component($other, $section);
    $otherBlock = $this->component($other, $text, $otherRoot);
    $otherValue = $this->value($otherBlock, 'title', 'Not yours');
    $this->save();
    $this->login('root');

    $response = $this->submit(function (array &$values) use ($otherBlock): void {
      $values[] = [self::PREFIX.'[n9][type]', 'ec:unknown'];
      $values[] = [self::PREFIX.'[n9][parent]', $this->ids['root']];
      $values[] = [self::PREFIX.'[evil][type]', 'ec:'.$this->ids['text']];
      $values[] = [self::PREFIX.'[evil][parent]', $this->ids['root']];
      $values[] = [self::PREFIX."[{$otherBlock->getId()}][type]", 'ec:'.$this->ids['text']];
      $values[] = [self::PREFIX."[{$otherBlock->getId()}][parent]", $this->ids['root']];
      $values[] = [self::PREFIX."[{$otherBlock->getId()}][values][{$this->ids['title']}][content]", 'Stolen'];
    });

    self::assertSame(302, $response->getStatusCode(), $this->errors($response));
    self::assertSame(4, $this->rows(Component::class), 'Nothing created.');
    $value = $this->doctrine()->find(ComponentValue::class, $otherValue->getId());
    self::assertSame('Not yours', $value?->getContent());
    $block = $this->doctrine()->find(Component::class, $otherBlock->getId());
    self::assertNotNull($block);
    self::assertSame($otherRoot->getId(), $block->getParent()?->getId());
    self::assertSame($other->getId(), $block->getObjectId());

    // A block placed in the container of another owner
    $response = $this->submit(function (array &$values) use ($otherRoot): void {
      $this->set($values, "[{$this->ids['block']}][parent]", $otherRoot->getId());
    });
    self::assertSame(422, $response->getStatusCode());
    $block = $this->doctrine()->find(Component::class, $this->ids['block']);
    self::assertSame($this->ids['root'], $block?->getParent()?->getId());
    self::assertSame(1, $this->doctrine()->find(Component::class, $otherRoot->getId())?->getChildren()->count());
  }

  /**
   * testABlockMovedToAnotherContainer
   * Saved when the placement rules allow it; a loop of parents is refused.
   *
   * @return void
   */
  public function testABlockMovedToAnotherContainer(): void
  {
    $page = $this->doctrine()->find(WebPage::class, $this->ids['page']);
    $section = $this->doctrine()->find(EditorComponent::class, $this->ids['section']);
    self::assertInstanceOf(WebPage::class, $page);
    self::assertInstanceOf(EditorComponent::class, $section);
    $second = $this->component($page, $section, null, 1);
    $this->save();
    $this->login('root');

    $response = $this->submit(function (array &$values) use ($second): void {
      $this->set($values, "[{$this->ids['block']}][parent]", $second->getId());
    });
    self::assertSame(302, $response->getStatusCode(), $this->errors($response));
    self::assertSame($second->getId(), $this->doctrine()->find(Component::class, $this->ids['block'])?->getParent()?->getId());

    // A loop: each section in the other one
    $response = $this->submit(function (array &$values) use ($second): void {
      $this->set($values, "[{$this->ids['root']}][parent]", $second->getId());
      $this->set($values, "[{$second->getId()}][parent]", $this->ids['root']);
    });
    self::assertSame(422, $response->getStatusCode());
    self::assertNull($this->doctrine()->find(Component::class, $this->ids['root'])?->getParent());

    // A block in itself
    $response = $this->submit(function (array &$values): void {
      $this->set($values, "[{$this->ids['root']}][parent]", $this->ids['root']);
    });
    self::assertSame(422, $response->getStatusCode());
  }

  /**
   * testTheRowsOfAList
   * The rows of a list are an Austral:Form:Fields:Collection of design-bundle (sorted, deleted, added with a key
   * "n…"); a row removed, a row added, at most the rows of the list.
   *
   * @return void
   */
  public function testTheRowsOfAList(): void
  {
    $cards = $this->editorComponent('cards');
    $items = new EditorComponentType();
    $items->setKeyname('items')->setName('Items')->setType('list')->setPosition(1);
    $cards->addField($items);
    $label = new EditorComponentType();
    $label->setKeyname('label')->setName('Label')->setType('text')->setPosition(1);
    $items->addChild($label);
    $cards->addField($label);
    $this->doctrine()->persist($items);
    $this->doctrine()->persist($label);
    $page = $this->doctrine()->find(WebPage::class, $this->ids['page']);
    $root = $this->doctrine()->find(Component::class, $this->ids['root']);
    self::assertInstanceOf(WebPage::class, $page);
    self::assertInstanceOf(Component::class, $root);
    $block = $this->component($page, $cards, $root, 2);
    $list = $this->value($block, 'items', null);
    foreach (['First', 'Second'] as $row => $content)
    {
      $this->value($block, 'label', $content)->setParent($list)->setRow($row);
    }
    $this->save();
    $this->login('root');

    $rows = self::html($this->request('GET', $this->editUrl()))->querySelector('[data-content-block-block="'.$block->getId().'"] [data-content-block-rows][data-field-type="list"]');
    self::assertNotNull($rows);
    $collection = $rows->querySelector('[data-collection]');
    self::assertNotNull($collection, 'The collection of design-bundle.');
    $options = json_decode((string) $collection->getAttribute('data-collection'), true);
    self::assertIsArray($options);
    self::assertSame('n', $options['keyPrefix'], 'The key of a new row: "n…" (EditorBlock::NEW_KEY_PATTERN).');
    self::assertSame((int) $rows->getAttribute('data-max'), $options['max']);
    self::assertCount(1, $options['templates'], 'The prototype of a row.');
    $entries = $collection->querySelectorAll('[data-collection-container] > [data-content-block-row]');
    self::assertCount(2, $entries);
    foreach ($entries as $entry)
    {
      self::assertNotNull($entry->querySelector('.sortable-handle'), 'Sorted by the collection.');
      self::assertNotNull($entry->querySelector('button[data-delete]'), 'Deleted by the collection.');
    }

    $response = $this->submit(function (array &$values) use ($block, $items): void {
      $prefix = self::PREFIX."[{$block->getId()}][values][{$items->getId()}]";
      $rows = [];
      foreach ($values as [$name])
      {
        if (str_starts_with($name, $prefix) && 1 === preg_match('/^\[([^\]]+)\]/', substr($name, \strlen($prefix)), $match))
        {
          $rows[$match[1]] = true;
        }
      }
      self::assertCount(2, $rows, 'Two rows in the form.');
      [$first, $second] = array_keys($rows);
      $added = [];
      $kept = [];
      foreach ($values as [$name, $value])
      {
        if (!str_starts_with($name, "{$prefix}[{$second}]"))
        {
          $kept[] = [$name, $value];
        }
        if (str_starts_with($name, "{$prefix}[{$first}]"))
        {
          $added[] = [str_replace("{$prefix}[{$first}]", "{$prefix}[nrow00001]", $name), match (true)
          {
            str_ends_with($name, '[content]') => 'Third',
            str_ends_with($name, '[_position]') => '2',
            default => $value,
          }];
        }
      }
      $values = [...$kept, ...$added];
    });

    self::assertSame(302, $response->getStatusCode(), $this->errors($response));
    $labels = $this->doctrine()->getRepository(ComponentValue::class)->findBy(['component' => $block->getId(), 'editorComponentType' => $label->getId()], ['row' => 'ASC']);
    self::assertSame(['First', 'Third'], array_map(static fn (ComponentValue $value): ?string => $value->getContent(), $labels));
    self::assertSame([$list->getId(), $list->getId()], array_map(static fn (ComponentValue $value): ?string => $value->getParent()?->getId(), $labels));
  }

  /**
   * testTheInputsOfTheEditorAreFormBundleFields
   * Every input of a block (place, variant, settings, styles, values, rows of a list), of its prototype too, has the
   * presentation of an Austral field (form.vars.austral) and keeps its name; the settings are rows of the design
   * system.
   *
   * @return void
   */
  public function testTheInputsOfTheEditorAreFormBundleFields(): void
  {
    $text = $this->doctrine()->find(EditorComponent::class, $this->ids['text']);
    self::assertInstanceOf(EditorComponent::class, $text);
    $text->setVariants(['wide' => ['label' => 'Wide', 'default' => true, 'hiddenFields' => []], 'small' => ['label' => 'Small', 'default' => false, 'hiddenFields' => []]]);
    $text->setStyleAxes(['align' => ['values' => ['left' => 'Left', 'right' => 'Right'], 'default' => 'left']]);
    $items = new EditorComponentType();
    $items->setKeyname('items')->setName('Items')->setType('list')->setPosition(9);
    $text->addField($items);
    $label = new EditorComponentType();
    $label->setKeyname('label')->setName('Label')->setType('text')->setPosition(1);
    $items->addChild($label);
    $text->addField($label);
    $separate = new EditorComponentType();
    $separate->setKeyname('section')->setName('Section')->setType('separate')->setPosition(8)->setVariants(['small']);
    $text->addField($separate);
    $this->doctrine()->persist($items);
    $this->doctrine()->persist($label);
    $this->doctrine()->persist($separate);
    $this->save();
    $page = $this->doctrine()->find(WebPage::class, $this->ids['page']);
    self::assertInstanceOf(WebPage::class, $page);
    $factory = static::getContainer()->get('form.factory');
    self::assertInstanceOf(FormFactoryInterface::class, $factory);

    $view = $factory->createNamed('contentBlocks_master', ContentBlockEditorType::class, $page, ['area' => 'master', 'csrf_protection' => false])->createView();

    $block = $view[ContentBlockEditorType::BLOCKS][$this->ids['block']];
    $inputs = ['type', 'parent', 'slot', 'position', 'enabled', 'source', 'variant', 'values', 'styles', 'anchor', 'cssClass'];
    self::assertSame($inputs, array_keys($block->children), 'The names of the inputs read by the editor.');
    // The layout of the block: its inputs and values, its settings in the fieldset "settings" (position right)
    $layout = array_column($block->vars['austral_layout'], null, 'name');
    self::assertSame(['type', 'parent', 'slot', 'position', 'enabled', 'source', 'variant', 'values'], $layout['default']['children']);
    self::assertSame('right', $layout[ContentBlockBlockType::SETTINGS]['position']);
    self::assertSame(['styles', 'anchor', 'cssClass'], $layout[ContentBlockBlockType::SETTINGS]['children']);
    self::assertContains($this->ids['title'], $block['values']->vars['austral_layout'][0]['children'], 'The values: the layout of their mapper.');
    self::assertContains($items->getId(), $block['values']->vars['austral_layout'][0]['children']);
    $checked = self::assertAustral($block);
    self::assertContains('values.'.$items->getId(), $checked, 'The rows of a list (no row yet: see its prototype).');
    self::assertContains('values.'.$this->ids['title'], $checked, 'The form of a value.');
    self::assertContains('styles.align', $checked);
    self::assertContains('styles.align__lg__on', $checked);
    self::assertSame('switcherField', $block['variant']->vars['austral']['field_class']);
    self::assertSame('switchField', $block['styles']['align__lg__on']->vars['austral']['field_class']);
    self::assertSame('selectField', $block['styles']['align__lg']->vars['austral']['field_class']);
    $prototypes = $view->vars['content_block_prototypes'];
    self::assertArrayHasKey('ec:'.$this->ids['text'], $prototypes);
    self::assertAustral($prototypes['ec:'.$this->ids['text']]);
    $rowPrototype = $block['values'][$items->getId()]->vars['content_block_prototype'];
    self::assertInstanceOf(FormView::class, $rowPrototype);
    self::assertNotNull($rowPrototype->vars['austral']);
    self::assertSame(['_position', $label->getId()], array_keys($rowPrototype->children));
    self::assertContains($label->getId().'.content', self::assertAustral($rowPrototype));

    $this->login('root');
    $html = self::html($this->request('GET', $this->editUrl()));
    $settings = $html->querySelector('[data-content-block-block="'.$this->ids['block'].'"] [data-content-block-settings]');
    self::assertNotNull($settings);
    self::assertNotNull($settings->querySelector('input[name="'.self::PREFIX.'['.$this->ids['block'].'][anchor]"]'));
    self::assertNotNull($settings->querySelector('[data-content-block-style-breakpoint="align__lg"]'), 'The row of a breakpoint, hidden by its toggle.');
    self::assertNotNull($settings->querySelector('input[data-content-block-style-toggle="align__lg"][name="'.self::PREFIX.'['.$this->ids['block'].'][styles][align__lg__on]"]'));
    // The body of the block (the body of its Austral:Card): the layout of its form (its inputs, its variant, its
    // values), the settings only in their panel
    $body = $html->querySelector('[data-content-block-block="'.$this->ids['block'].'"]');
    self::assertNotNull($body);
    self::assertNotNull($body->querySelector('[data-content-block-input="parent"]'));
    self::assertNotNull($body->querySelector('[data-content-block-variant] input[type="radio"][name="'.self::PREFIX.'['.$this->ids['block'].'][variant]"]'), 'The variant: a row of the layout.');
    self::assertNotNull($body->querySelector('.content-block-field-title[data-content-block-variants][data-field-type="title"]'), 'A value: its row with the type and the variants of its field.');
    self::assertNotNull($body->querySelector('[data-content-block-rows][data-content-block-variants][data-field-type="list"]'), 'A list: its rows with the type and the variants of its field.');
    self::assertNotNull($body->querySelector('[name="'.self::PREFIX.'['.$this->ids['block'].'][anchor]"]')?->closest('[data-content-block-settings]'), 'The settings only in their panel.');
    $separator = $body->querySelector('[data-field-type="separate"][data-content-block-variants="small"]');
    self::assertNotNull($separator, 'A separator: a node of the layout of the values, with the variants of its field.');
    self::assertStringContainsString('Section', (string) $separator->textContent);
  }

  /**
   * testTheCategoriesOfThePanelHaveTheirLabel
   * The panel "add a block" groups the candidates by category, with the label of the category of the configuration
   * (the name of a category that is not configured).
   *
   * @return void
   */
  public function testTheCategoriesOfThePanelHaveTheirLabel(): void
  {
    $section = $this->doctrine()->find(EditorComponent::class, $this->ids['section']);
    $text = $this->doctrine()->find(EditorComponent::class, $this->ids['text']);
    self::assertInstanceOf(EditorComponent::class, $section);
    self::assertInstanceOf(EditorComponent::class, $text);
    $section->setCategory('container');
    $text->setCategory('custom');
    $this->doctrine()->flush();
    $this->login('root');

    $panel = self::html($this->request('GET', $this->editUrl()))->querySelector('[data-content-block-panel="add"]');

    self::assertNotNull($panel);
    $container = $panel->querySelector('[data-content-block-category="container"]');
    self::assertNotNull($container);
    self::assertStringContainsString('Containers', (string) $container->textContent);
    self::assertStringContainsString('containers', (string) $container->querySelector('[data-content-block-candidate]')?->getAttribute('data-search'));
    $custom = $panel->querySelector('[data-content-block-category="custom"]');
    self::assertNotNull($custom);
    self::assertStringContainsString('custom', (string) $custom->textContent);
  }

  /**
   * testTheDescriptionOfAComponentInThePanel
   * The description of a component, in the language of the interface, is the title of its tile in the panel "add a
   * block" and is read by its search; a component without description has no title.
   *
   * @return void
   */
  public function testTheDescriptionOfAComponentInThePanel(): void
  {
    $text = $this->doctrine()->find(EditorComponent::class, $this->ids['text']);
    self::assertInstanceOf(EditorComponent::class, $text);
    $text->setDescription('A paragraph & its title')->setTranslations(['fr' => ['description' => 'Un paragraphe et son titre']]);
    $this->save();
    $this->login('root');
    $candidate = fn (string $id): ?\Dom\Element => self::html($this->request('GET', $this->editUrl()))->querySelector('[data-content-block-panel="add"] [data-content-block-candidate="ec:'.$id.'"]');

    $tile = $candidate($this->ids['text']);
    self::assertNotNull($tile);
    self::assertSame('A paragraph & its title', $tile->getAttribute('title'));
    self::assertStringContainsString('a paragraph & its title', (string) $tile->getAttribute('data-search'));
    self::assertFalse($candidate($this->ids['section'])?->hasAttribute('title') ?? true, 'No description: no title.');

    $user = $this->doctrine()->getRepository(User::class)->findOneBy(['username' => 'root']);
    self::assertInstanceOf(User::class, $user);
    $user->setLanguage('fr');
    $this->save();
    self::assertSame('Un paragraphe et son titre', $candidate($this->ids['text'])?->getAttribute('title'));
  }

  /**
   * testTheCategoriesOfThePanelFollowTheConfiguration
   * The categories of the panel "add a block" in the order of austral_content_block.categories (container, text, media,
   * layout, other), then the categories that are not configured, then the libraries.
   *
   * @return void
   */
  public function testTheCategoriesOfThePanelFollowTheConfiguration(): void
  {
    $section = $this->doctrine()->find(EditorComponent::class, $this->ids['section']);
    $text = $this->doctrine()->find(EditorComponent::class, $this->ids['text']);
    self::assertInstanceOf(EditorComponent::class, $section);
    self::assertInstanceOf(EditorComponent::class, $text);
    $section->setCategory('other');
    $text->setCategory('text');
    $this->editorComponent('image')->setCategory('media');
    $this->editorComponent('quote')->setCategory('custom');
    $this->doctrine()->flush();
    $this->login('root');

    $panel = self::html($this->request('GET', $this->editUrl()))->querySelector('[data-content-block-panel="add"]');

    self::assertNotNull($panel);
    $categories = array_map(static fn (\Dom\Element $group): string => (string) $group->getAttribute('data-content-block-category'), iterator_to_array($panel->querySelectorAll('[data-content-block-category]')));
    self::assertSame(['text', 'media', 'other', 'custom'], array_values(array_filter($categories, static fn (string $category): bool => 'library' !== $category)));
  }

  /**
   * testAContainerWithoutBlocks
   * A container whose allowed content refuses the blocks (e.g. a banner at the root): no button "add a block"; its zone
   * stays while it still has blocks (to remove them), then it has none.
   *
   * @return void
   */
  public function testAContainerWithoutBlocks(): void
  {
    $this->login('root');
    $html = self::html($this->request('GET', $this->editUrl()));
    self::assertNotNull($html->querySelector('[data-content-block-add][data-parent="'.$this->ids['root'].'"]'), 'A container receives blocks by default.');

    // Read after the request (its entity manager)
    $section = $this->doctrine()->find(EditorComponent::class, $this->ids['section']);
    self::assertInstanceOf(EditorComponent::class, $section);
    $section->setAccepts(['blocks' => false]);
    $this->save();
    $html = self::html($this->request('GET', $this->editUrl()));
    $container = $html->querySelector('[data-content-block-block="'.$this->ids['root'].'"]');
    self::assertNotNull($container);
    self::assertNull($container->querySelector('[data-content-block-add]'), 'No button "add a block".');
    self::assertNotNull($container->querySelector('[data-content-block-zone] [data-content-block-block="'.$this->ids['block'].'"]'), 'Its block, still shown to be removed.');

    $block = $this->doctrine()->find(Component::class, $this->ids['block']);
    self::assertNotNull($block);
    $this->doctrine()->remove($block);
    $this->save();
    $container = self::html($this->request('GET', $this->editUrl()))->querySelector('[data-content-block-block="'.$this->ids['root'].'"]');
    self::assertNotNull($container);
    self::assertNull($container->querySelector('[data-content-block-zone]'), 'No zone without block.');
    self::assertNull($container->querySelector('[data-content-block-collapse-all]'));
  }

  /**
   * testTheBlocksCanAllBeCollapsed
   * The button "collapse all / expand all" of the cards of the blocks, in the header of the editor and above the zone
   * of a container, for its children (component collapse-all): "Collapse all" first, the cards are open.
   *
   * @return void
   */
  public function testTheBlocksCanAllBeCollapsed(): void
  {
    $this->login('root');
    $html = self::html($this->request('GET', $this->editUrl()));

    $button = $html->querySelector('.content-block-editor-header button[type="button"][data-content-block-collapse-all=".content-block-block-card"]');
    self::assertNotNull($button);
    self::assertSame('Collapse all', trim((string) $button->textContent));
    self::assertSame(['Collapse all', 'Expand all'], [$button->getAttribute('data-label-collapse'), $button->getAttribute('data-label-expand')]);
    $card = $html->querySelector('.content-block-zone-root .content-block-block-card');
    self::assertNotNull($card);
    self::assertTrue($card->hasAttribute('data-collapse'), 'A card of a block: the component collapse opened and closed by the button.');
    self::assertSame($html->querySelector('[data-content-block-editor]'), $button->closest('[data-content-block-collapse-all-scope]'), 'Its scope: the editor.');

    // A container: the button of its children, above its zone, its scope the container
    $container = $html->querySelector('[data-content-block-block="'.$this->ids['root'].'"]');
    self::assertNotNull($container);
    self::assertTrue($container->hasAttribute('data-content-block-collapse-all-scope'));
    $children = $container->querySelector('.content-block-zone-tools > button[data-content-block-collapse-all=".content-block-block-card"]');
    self::assertNotNull($children);
    self::assertSame($container, $children->closest('[data-content-block-collapse-all-scope]'));
    self::assertNotNull($children->closest('.content-block-zone-tools')?->nextElementSibling?->querySelector('[data-content-block-block="'.$this->ids['block'].'"]'), 'Its children in the zone after it.');
    $text = $html->querySelector('[data-content-block-block="'.$this->ids['block'].'"]');
    self::assertFalse($text?->hasAttribute('data-content-block-collapse-all-scope'), 'Not a block that is not a container.');
  }

  /**
   * testTheLinkIsEditedInItsModal
   * A field "button": its text, the button of its modal and its summary; in the modal, the types (radios that show the
   * target of the checked type), the target of each type, the settings and the buttons; the internal link: a hidden
   * input, the label of the chosen item and the button of the selector of the internal links of the editor.
   *
   * @return void
   */
  public function testTheLinkIsEditedInItsModal(): void
  {
    $this->login('root');
    $html = self::html($this->request('GET', $this->editUrl()));
    $link = (string) $this->field('text', 'link')->getId();
    $prefix = self::PREFIX."[{$this->ids['block']}][values][{$link}]";

    $text = $html->querySelector("input[name=\"{$prefix}[content]\"]");
    self::assertNotNull($text);
    $value = $text->closest('[data-content-block-link]');
    self::assertNotNull($value, 'The text with the button of its modal.');
    $summary = $value->querySelector('[data-content-block-link-summary]');
    self::assertNotNull($summary, 'The summary of the link.');
    self::assertTrue($summary->hasAttribute('hidden'), 'No link: no summary.');
    self::assertNull($summary->closest('.field-container'), 'The summary out of the box of the input.');
    self::assertSame($text->closest('.field-row'), $summary->closest('.field-row'), 'Under the box, in the row of the text (slot "outside").');
    $open = $value->querySelector('button.content-block-link-edit[data-modal-open]');
    self::assertNotNull($open);
    self::assertNotNull($open->closest('.field-after'), 'The button of the modal after the text, in the box of the input.');
    self::assertCount(1, $html->querySelectorAll("[data-modal-open=\"{$open->getAttribute('data-modal-open')}\"]"), 'The modal has no button of its own.');
    $modal = $html->getElementById((string) $open->getAttribute('data-modal-open'));
    self::assertNotNull($modal, 'The button opens the modal of the link.');
    self::assertNotNull($modal->closest('form#austral-admin-form'), 'Its inputs are sent with the form.');

    $types = array_map(static fn (\Dom\Element $radio): string => (string) $radio->getAttribute('value'), iterator_to_array($modal->querySelectorAll("input[type=\"radio\"][name=\"{$prefix}[linkType]\"]")));
    self::assertSame(['internal', 'external', 'file', 'phone', 'email'], $types, 'The types, none checked.');
    self::assertNull($modal->querySelector('input[type="radio"]:checked'));
    $views = $modal->querySelector('[data-view-by-choices]');
    self::assertNotNull($views?->querySelector('input[type="radio"]'), 'The checked type shows its target.');
    self::assertSame(['internal' => 'content-block-link-type-internal', 'external' => 'content-block-link-type-external', 'file' => 'content-block-link-type-file', 'phone' => 'content-block-link-type-phone', 'email' => 'content-block-link-type-email'], json_decode((string) $views->getAttribute('data-view-by-choices'), true));
    foreach (['linkUrl' => 'external', 'linkPhone' => 'phone', 'linkEmail' => 'email'] as $name => $type)
    {
      self::assertNotNull($modal->querySelector(".content-block-link-type-{$type} input[name=\"{$prefix}[{$name}]\"]"), $name);
    }
    // The phone: PhoneField of form-bundle, its hidden fields (international number, country) in its row, with its key
    $phone = $modal->querySelector(".content-block-link-type-phone input[type=\"tel\"][name=\"{$prefix}[linkPhone]\"][data-phone]");
    self::assertNotNull($phone, 'The input of the phone number.');
    $phoneKey = (string) $phone->getAttribute('data-phone');
    self::assertNotNull($modal->querySelector(".content-block-link-type-phone input[type=\"hidden\"][name=\"{$prefix}[phoneFull]\"][data-phone-full=\"{$phoneKey}\"]"), 'The international number.');
    self::assertNotNull($modal->querySelector(".content-block-link-type-phone input[type=\"hidden\"][name=\"{$prefix}[phoneCountry]\"][data-phone-country=\"{$phoneKey}\"]"), 'The country.');
    foreach (['anchor', 'title', 'target'] as $name)
    {
      self::assertNotNull($modal->querySelector("[name=\"{$prefix}[{$name}]\"]"), $name);
    }
    $key = $modal->querySelector("input[type=\"hidden\"][name=\"{$prefix}[linkEntityKey]\"][data-content-block-link-key]");
    self::assertNotNull($key, 'The key of an internal link: a hidden input.');
    self::assertNotNull($modal->querySelector('.content-block-link-type-internal [data-content-block-link-label]'));
    self::assertNotNull($modal->querySelector('.content-block-link-type-internal button[data-content-block-link-choose]'), 'The button of the selector.');
    self::assertNotNull($modal->querySelector('button[data-content-block-link-clear]'));
    self::assertNotNull($modal->querySelector('button[data-modal-close]'));

    $selector = $html->querySelector('[data-content-block-link-selector]');
    self::assertNotNull($selector, 'The selector of the internal links of the editor.');
    self::assertSame('/austral-admin/content-block-link-selector', $selector->getAttribute('data-content-block-link-selector'));
    self::assertNotNull($selector->querySelector('[data-content-block-link-selector-search]'));
    self::assertNotNull($selector->querySelector('template[data-content-block-link-selector-item-template]'));
  }

  /**
   * testTheSelectorOfTheInternalLinks
   * The groups of the providers (a group of a higher priority replaces the group of the same id: the pages of a site,
   * as a tree, instead of the flat list of the target WebPage), the items of a group, the children of an item, the
   * search; an item whose key is not an internal link is dropped.
   *
   * @return void
   */
  public function testTheSelectorOfTheInternalLinks(): void
  {
    $contact = new WebPage('Home / Contact');
    $this->doctrine()->persist($contact);
    $this->doctrine()->flush();
    $this->login('root');
    $json = function (string $query): array {
      $response = $this->request('GET', '/austral-admin/content-block-link-selector'.$query);
      self::assertSame(200, $response->getStatusCode());
      self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

      return json_decode((string) $response->getContent(), true);
    };
    $home = 'WebPage:'.$this->ids['page'];
    $contactKey = 'WebPage:'.$contact->getId();

    self::assertSame([['id' => 'WebPage', 'label' => 'Site', 'description' => 'www.example.com'], ['id' => 'Other', 'label' => 'Not a link', 'description' => null]], $json('')['groups']);
    self::assertSame([['key' => $home, 'label' => 'Home', 'url' => '/home', 'hasChildren' => true, 'enabled' => true]], $json('?group=WebPage')['items'], 'The first level.');
    self::assertSame([$contactKey], array_column($json('?group=WebPage&parent='.rawurlencode($home))['items'], 'key'), 'The children of an item.');
    self::assertSame([$contactKey], array_column($json('?group=WebPage&search=CONT')['items'], 'key'), 'The search, at every level.');
    self::assertSame([], $json('?group=Other')['items'], 'Not the key of an internal link.');
    self::assertSame([], $json('?group=Unknown')['items']);
  }

  /**
   * testAnInternalLinkIsSaved
   * The key of an internal link known by the selector is stored, with its type; the summary and the target show the
   * label of the item; a key that no provider knows is not stored.
   *
   * @return void
   */
  public function testAnInternalLinkIsSaved(): void
  {
    $contact = new WebPage('Home / Contact');
    $this->doctrine()->persist($contact);
    $this->doctrine()->flush();
    $this->login('root');
    $link = (string) $this->field('text', 'link')->getId();
    $save = function (string $key) use ($link): void {
      $response = $this->submit(function (array &$values) use ($link, $key): void {
        $this->set($values, "[{$this->ids['block']}][values][{$link}][content]", 'Contact us');
        $this->set($values, "[{$this->ids['block']}][values][{$link}][linkType]", 'internal');
        $this->set($values, "[{$this->ids['block']}][values][{$link}][linkEntityKey]", $key);
      });
      self::assertSame(302, $response->getStatusCode(), $this->errors($response));
      $this->doctrine()->clear();
    };
    $stored = function () use ($link): ComponentValue {
      $value = $this->doctrine()->getRepository(ComponentValue::class)->findOneBy(['component' => $this->ids['block'], 'editorComponentType' => $link]);
      self::assertInstanceOf(ComponentValue::class, $value);

      return $value;
    };

    $save('WebPage:'.$contact->getId());
    self::assertSame('internal', $stored()->getLinkType());
    self::assertSame('WebPage:'.$contact->getId(), $stored()->getLinkEntityKey());
    $html = self::html($this->request('GET', $this->editUrl()));
    $prefix = self::PREFIX."[{$this->ids['block']}][values][{$link}]";
    $value = $html->querySelector("input[name=\"{$prefix}[content]\"]")?->closest('[data-content-block-link]');
    $summary = $value?->querySelector('[data-content-block-link-summary]');
    self::assertFalse((bool) $summary?->hasAttribute('hidden'));
    self::assertSame('Internal link · Home / Contact', trim((string) $summary?->textContent));
    self::assertSame('Home / Contact', trim((string) $value?->closest('.content-block-value')?->querySelector('.content-block-link-type-internal [data-content-block-link-label]')?->textContent));

    $save('WebPage:unknown');
    self::assertNull($stored()->getLinkEntityKey(), 'A key that no provider knows.');
  }

  /**
   * testAPhoneLinkIsSaved
   * The number typed in link_phone, the international number and its country (hidden fields of the PhoneField) in the
   * data of the value: no column.
   *
   * @return void
   */
  public function testAPhoneLinkIsSaved(): void
  {
    $this->login('root');
    $link = (string) $this->field('text', 'link')->getId();
    $response = $this->submit(function (array &$values) use ($link): void {
      $this->set($values, "[{$this->ids['block']}][values][{$link}][content]", 'Call us');
      $this->set($values, "[{$this->ids['block']}][values][{$link}][linkType]", 'phone');
      $this->set($values, "[{$this->ids['block']}][values][{$link}][linkPhone]", '06 12 34 56 78');
      $this->set($values, "[{$this->ids['block']}][values][{$link}][phoneFull]", '+33612345678');
      $this->set($values, "[{$this->ids['block']}][values][{$link}][phoneCountry]", 'fr');
    });
    self::assertSame(302, $response->getStatusCode(), $this->errors($response));
    $this->doctrine()->clear();

    $value = $this->doctrine()->getRepository(ComponentValue::class)->findOneBy(['component' => $this->ids['block'], 'editorComponentType' => $link]);
    self::assertInstanceOf(ComponentValue::class, $value);
    self::assertSame('phone', $value->getLinkType());
    self::assertSame('06 12 34 56 78', $value->getLinkPhone());
    self::assertSame('+33612345678', $value->getDataValue('phoneFull'));
    self::assertSame('fr', $value->getDataValue('phoneCountry'));
  }

  /**
   * testTheValuesHaveTheFieldsOfTheirType
   * The phone (PhoneField and its hidden fields), the number (NumberField with the bounds of its field), the color
   * (ColorField, the palette of its field offered first) and the objects (a multiple select) are the fields of
   * form-bundle made for them; the editor of a wysiwyg has the button of the internal links. Their values are
   * saved, a number out of the bounds is refused.
   *
   * @return void
   */
  public function testTheValuesHaveTheFieldsOfTheirType(): void
  {
    $text = $this->doctrine()->find(EditorComponent::class, $this->ids['text']);
    self::assertInstanceOf(EditorComponent::class, $text);
    $position = 10;
    foreach (['phone' => ['phone', []], 'amount' => ['number', ['min' => 1, 'max' => 10, 'step' => 0.5]], 'tint' => ['color', ['palette' => ['#ff0000', '#00ff00']]], 'pages' => ['objects', ['max' => 2]]] as $keyname => [$type, $options])
    {
      $field = new EditorComponentType();
      $field->setKeyname($keyname)->setName(ucfirst($keyname))->setType($type)->setOptions($options)->setPosition($position++);
      $text->addField($field);
      $this->doctrine()->persist($field);
      $this->ids[$keyname] = $field->getId();
    }
    $this->save();

    $this->login('root');
    $html = self::html($this->request('GET', $this->editUrl()));
    $values = self::PREFIX."[{$this->ids['block']}][values]";
    $phone = $html->querySelector("input[name=\"{$values}[{$this->ids['phone']}][content]\"]");
    self::assertSame('tel', $phone?->getAttribute('type'));
    self::assertTrue($phone->hasAttribute('data-phone'), 'The phone script of design-bundle.');
    self::assertNotNull($html->querySelector("input[type=\"hidden\"][name=\"{$values}[{$this->ids['phone']}][phoneFull]\"]"), 'The international number.');
    self::assertNotNull($html->querySelector("input[type=\"hidden\"][name=\"{$values}[{$this->ids['phone']}][phoneCountry]\"]"), 'Its country.');
    $amount = $html->querySelector("input[name=\"{$values}[{$this->ids['amount']}][content]\"]");
    self::assertSame(['1', '10', '0.5'], [$amount?->getAttribute('data-number-min'), $amount?->getAttribute('data-number-max'), $amount?->getAttribute('data-number-step')], 'The bounds and the step of the field.');
    $tint = $html->querySelector("input[name=\"{$values}[{$this->ids['tint']}][content]\"]");
    self::assertTrue($tint?->hasAttribute('data-colorpicker'), 'The color picker.');
    $picker = json_decode((string) $tint->getAttribute('data-colorpicker-options'), true);
    self::assertIsArray($picker);
    self::assertSame(['#ff0000', '#00ff00'], $picker['swatches'], 'The palette of the field.');
    self::assertTrue($html->querySelector("select[name=\"{$values}[{$this->ids['pages']}][objectIds][]\"]")?->hasAttribute('multiple'), 'The objects: a multiple select.');
    $body = json_decode((string) $html->querySelector("textarea[name=\"{$values}[{$this->ids['body']}][content]\"]")?->getAttribute('data-wysiwyg-options'), true);
    self::assertIsArray($body);
    self::assertTrue($body['linkSelector'] ?? null, 'The button "Internal link" of the editor of a wysiwyg.');

    $response = $this->submit(function (array &$values): void {
      $this->set($values, "[{$this->ids['block']}][values][{$this->ids['phone']}][content]", '01 02 03 04 05');
      $this->set($values, "[{$this->ids['block']}][values][{$this->ids['phone']}][phoneFull]", '+33102030405');
      $this->set($values, "[{$this->ids['block']}][values][{$this->ids['phone']}][phoneCountry]", 'fr');
      $this->set($values, "[{$this->ids['block']}][values][{$this->ids['amount']}][content]", '2.5');
      $this->set($values, "[{$this->ids['block']}][values][{$this->ids['tint']}][content]", '#FF0000');
    });
    self::assertSame(302, $response->getStatusCode(), $this->errors($response));
    $this->doctrine()->clear();
    self::assertSame('01 02 03 04 05', $this->content('phone'));
    $phoneValue = $this->doctrine()->getRepository(ComponentValue::class)->findOneBy(['component' => $this->ids['block'], 'editorComponentType' => $this->ids['phone']]);
    self::assertInstanceOf(ComponentValue::class, $phoneValue);
    self::assertSame('+33102030405', $phoneValue->getDataValue(PhoneType::DATA_FULL));
    self::assertSame('fr', $phoneValue->getDataValue(PhoneType::DATA_COUNTRY));
    self::assertSame('2.5', $this->content('amount'));
    self::assertSame('#ff0000', $this->content('tint'), 'Stored lowercase.');

    $response = $this->submit(function (array &$values): void {
      $this->set($values, "[{$this->ids['block']}][values][{$this->ids['amount']}][content]", '11');
    });
    self::assertSame(422, $response->getStatusCode(), 'Over the max of the field.');
    $this->doctrine()->clear();
    self::assertSame('2.5', $this->content('amount'));
  }

  /**
   * testTheCode
   * A field "code": the choice of its language among those of the field, and the CodeField of form-bundle, whose colors
   * follow the choice. The code is saved as it is typed. A field with one language has no choice.
   *
   * @return void
   */
  public function testTheCode(): void
  {
    $text = $this->doctrine()->find(EditorComponent::class, $this->ids['text']);
    self::assertInstanceOf(EditorComponent::class, $text);
    foreach (['snippet' => ['php', 'twig'], 'command' => ['bash']] as $keyname => $languages)
    {
      $field = new EditorComponentType();
      $field->setKeyname($keyname)->setName(ucfirst($keyname))->setType('code')->setOptions(['languages' => $languages])->setPosition(20);
      $text->addField($field);
      $this->doctrine()->persist($field);
      $this->ids[$keyname] = $field->getId();
    }
    $this->save();

    $this->login('root');
    $html = self::html($this->request('GET', $this->editUrl()));
    $values = self::PREFIX."[{$this->ids['block']}][values]";
    $code = $html->querySelector("textarea[name=\"{$values}[{$this->ids['snippet']}][content]\"]");
    self::assertSame('php', $code?->getAttribute('data-code-editor'));
    self::assertSame('language', $code->getAttribute('data-code-editor-language-field'));
    $language = $html->querySelector("select[name=\"{$values}[{$this->ids['snippet']}][language]\"]");
    self::assertNotNull($language);
    self::assertSame(['php', 'twig'], array_map(static fn (\Dom\Element $option): string => (string) $option->getAttribute('value'), iterator_to_array($language->querySelectorAll('option'))), 'The languages of the field, no empty choice.');
    $command = $html->querySelector("textarea[name=\"{$values}[{$this->ids['command']}][content]\"]");
    self::assertSame('bash', $command?->getAttribute('data-code-editor'));
    self::assertFalse($command->hasAttribute('data-code-editor-language-field'));
    self::assertNull($html->querySelector("[name=\"{$values}[{$this->ids['command']}][language]\"]"), 'One language: no choice.');

    $response = $this->submit(function (array &$values): void {
      $this->set($values, "[{$this->ids['block']}][values][{$this->ids['snippet']}][content]", "  {% if a %}\r\n    <b>\r\n  {% endif %}");
      $this->set($values, "[{$this->ids['block']}][values][{$this->ids['snippet']}][language]", 'twig');
    });
    self::assertSame(302, $response->getStatusCode(), $this->errors($response));
    $this->doctrine()->clear();
    self::assertSame("  {% if a %}\n    <b>\n  {% endif %}", $this->content('snippet'));
    $value = $this->doctrine()->getRepository(ComponentValue::class)->findOneBy(['component' => $this->ids['block'], 'editorComponentType' => $this->ids['snippet']]);
    self::assertInstanceOf(ComponentValue::class, $value);
    self::assertSame('twig', $value->getDataValue(CodeType::DATA_LANGUAGE));

    $response = $this->submit(function (array &$values): void {
      $this->set($values, "[{$this->ids['block']}][values][{$this->ids['snippet']}][language]", 'bash');
    });
    self::assertSame(422, $response->getStatusCode(), 'A language out of those of the field.');
  }

  /**
   * testTheTextsAreInTheLanguageOfTheInterface
   * The name of a component (block, candidate), the labels of its variants and the name of a field translated in the
   * language of the user (interface languages en, fr: the texts as typed in en).
   *
   * @return void
   */
  public function testTheTextsAreInTheLanguageOfTheInterface(): void
  {
    $text = $this->doctrine()->find(EditorComponent::class, $this->ids['text']);
    self::assertInstanceOf(EditorComponent::class, $text);
    $text->setVariants(['simple' => ['label' => 'Simple', 'default' => true], 'wide' => ['label' => 'Wide', 'default' => false]])
      ->setTranslations(['fr' => ['name' => 'Texte', 'variants' => ['wide' => 'Large']]]);
    $this->field('text', 'title')->setTranslations(['fr' => ['name' => 'Titre']]);
    $this->save();
    $read = function (): array {
      $html = self::html($this->request('GET', $this->editUrl()));
      $block = $html->querySelector('[data-content-block-block="'.$this->ids['block'].'"]');
      $input = $block?->querySelector('input[name="'.self::PREFIX."[{$this->ids['block']}][values][{$this->ids['title']}][content]\"]");
      $label = $html->querySelector('label[for="'.$input?->getAttribute('id').'"]');
      $variants = [];
      foreach ($block?->querySelectorAll('[data-content-block-variant] input[type="radio"]') ?? [] as $radio)
      {
        $variants[] = trim((string) $block->querySelector('label[for="'.$radio->getAttribute('id').'"]')?->textContent);
      }
      // The name of the candidate: the last line of its tile (after its picto)
      $candidate = array_filter(array_map('trim', explode("\n", (string) $html->querySelector('[data-content-block-candidate="ec:'.$this->ids['text'].'"]')?->textContent)));

      return [
        trim((string) $block?->querySelector('.content-block-block-name')?->textContent),
        trim((string) $label?->textContent),
        $variants,
        (string) end($candidate),
      ];
    };

    $this->login('root');
    self::assertSame(['Text', 'Title', ['Simple', 'Wide'], 'Text'], $read(), 'en: the texts as typed.');

    $user = $this->doctrine()->getRepository(User::class)->findOneBy(['username' => 'root']);
    self::assertInstanceOf(User::class, $user);
    $user->setLanguage('fr');
    $this->save();
    self::assertSame(['Texte', 'Titre', ['Simple', 'Large'], 'Texte'], $read(), 'fr: the translations, the text as typed without one.');
  }

  /**
   * testTheLabelOfAFieldCanBeHidden
   * A field with the option hideLabel: its label is only read by the screen readers in the editor of the blocks (class
   * visually-hidden), the title of a list too; the other labels are shown.
   *
   * @return void
   */
  public function testTheLabelOfAFieldCanBeHidden(): void
  {
    $text = $this->doctrine()->find(EditorComponent::class, $this->ids['text']);
    self::assertInstanceOf(EditorComponent::class, $text);
    $hidden = new EditorComponentType();
    $hidden->setKeyname('quiet')->setName('Quiet')->setType('text')->setPosition(10)->setOptions([FieldFormContext::OPTION_HIDE_LABEL => true]);
    $text->addField($hidden);
    $items = new EditorComponentType();
    $items->setKeyname('items')->setName('Items')->setType('list')->setPosition(11)->setOptions([FieldFormContext::OPTION_HIDE_LABEL => true]);
    $text->addField($items);
    $this->doctrine()->persist($hidden);
    $this->doctrine()->persist($items);
    $this->save();
    $this->login('root');

    $html = self::html($this->request('GET', $this->editUrl()));
    $values = self::PREFIX."[{$this->ids['block']}][values]";
    $classes = static fn (?\Dom\Element $label): array => explode(' ', (string) $label?->getAttribute('class'));
    self::assertContains('visually-hidden', $classes($html->querySelector("label[for=\"{$html->querySelector("input[name=\"{$values}[{$hidden->getId()}][content]\"]")?->getAttribute('id')}\"]")), 'The label of the field, for the screen readers only.');
    self::assertNotContains('visually-hidden', $classes($html->querySelector("label[for=\"{$html->querySelector("textarea[name=\"{$values}[{$this->ids['body']}][content]\"]")?->getAttribute('id')}\"]")), 'The label of another field is shown.');
    $titles = array_map(static fn (\Dom\Element $title): string => trim((string) $title->textContent), iterator_to_array($html->querySelectorAll('span.visually-hidden')));
    self::assertContains('Items', $titles, 'The title of the list, for the screen readers only.');
  }

  /**
   * testTheSelectorNeedsItsRole
   * Without the role of the module content-block-link-selector (the editor of the pages): no selector, no button, the
   * module refused.
   *
   * @return void
   */
  public function testTheSelectorNeedsItsRole(): void
  {
    $this->login('editor');

    $html = self::html($this->request('GET', $this->editUrl()));
    self::assertNotNull($html->querySelector('[data-content-block-link]'), 'The link is still edited.');
    self::assertNull($html->querySelector('[data-content-block-link-selector]'));
    self::assertNull($html->querySelector('[data-content-block-link-choose]'));
    $body = json_decode((string) $html->querySelector('textarea[data-wysiwyg]')?->getAttribute('data-wysiwyg-options'), true);
    self::assertIsArray($body);
    self::assertArrayNotHasKey('linkSelector', $body, 'No button "Internal link" in the editor of a wysiwyg.');
    self::assertSame(403, $this->request('GET', '/austral-admin/content-block-link-selector')->getStatusCode());
  }

  /**
   * testASlotGroupShowsItsFieldsThenItsBlocks
   * "Two columns": the group of the layout block lays out its children in a row; each slot group shows its fields,
   * then the zone of its blocks (data-slot = keyname of the group), in the prototype too; a save keeps the block in
   * its slot.
   *
   * @return void
   */
  public function testASlotGroupShowsItsFieldsThenItsBlocks(): void
  {
    $columns = $this->editorComponent('columns');
    $container = new EditorComponentType();
    $container->setKeyname('groupContainer')->setName('Container')->setType('group')->setOptions(['direction' => 'row']);
    $columns->addField($container);
    $left = new EditorComponentType();
    $left->setKeyname('colonneGauche')->setName('Left')->setType('group')->setPosition(0)->setOptions(['slot' => true]);
    $right = new EditorComponentType();
    $right->setKeyname('colonneDroite')->setName('Right')->setType('group')->setPosition(1)->setOptions(['slot' => true]);
    $container->addChild($left);
    $container->addChild($right);
    $heading = new EditorComponentType();
    $heading->setKeyname('heading')->setName('Heading')->setType('title');
    $left->addChild($heading);
    $page = $this->doctrine()->find(WebPage::class, $this->ids['page']);
    $root = $this->doctrine()->find(Component::class, $this->ids['root']);
    $text = $this->doctrine()->find(EditorComponent::class, $this->ids['text']);
    self::assertNotNull($page);
    self::assertInstanceOf(Component::class, $root);
    self::assertInstanceOf(EditorComponent::class, $text);
    $layout = $this->component($page, $columns, $root, 1);
    $child = $this->component($page, $text);
    $layout->addChild($child, 'colonneGauche');
    $this->save();
    $this->login('root');

    $response = $this->request('GET', $this->editUrl());
    self::assertSame(200, $response->getStatusCode());
    $block = self::html($response)->querySelector('[data-content-block-block="'.$layout->getId().'"]');
    self::assertNotNull($block);
    self::assertSame('1', $block->getAttribute('data-layout'));
    $group = $block->querySelector('[data-content-block-rows].is-direction-row');
    self::assertNotNull($group, 'The group lays out its children in a row.');
    $slot = $group->querySelector('[data-content-block-rows].is-slot.is-direction-col');
    self::assertNotNull($slot, 'The left column: a slot group.');
    $zone = $slot->querySelector('[data-content-block-zone]');
    self::assertNotNull($zone);
    self::assertSame('colonneGauche', $zone->getAttribute('data-slot'));
    self::assertSame($layout->getId(), $zone->getAttribute('data-parent'));
    self::assertNotNull(self::child($zone, '[data-content-block-block="'.$child->getId().'"]'), 'Its block, a direct child of the zone (sortable).');
    $fields = $slot->querySelector('[data-content-block-rows-list]');
    self::assertNotNull($fields);
    self::assertNotNull($fields->querySelector('[name*="[content]"]'), 'Its fields (the heading).');
    self::assertTrue((bool) ($fields->compareDocumentPosition($zone) & \Dom\Node::DOCUMENT_POSITION_FOLLOWING), 'The fields, then the zone.');
    self::assertNull($fields->querySelector('[data-content-block-zone]'));
    $rightZone = $group->querySelector('[data-content-block-zone][data-slot="colonneDroite"]');
    self::assertNotNull($rightZone, 'The right column: its zone.');
    self::assertNotNull($rightZone->parentElement?->querySelector('[data-content-block-add][data-slot="colonneDroite"][data-parent="'.$layout->getId().'"]'));
    self::assertNull($group->querySelector('[data-content-block-zone][data-slot="groupContainer"]'), 'A group that does not receive blocks has no zone.');
    $prototype = self::prototype((string) $response->getContent(), 'ec:'.$columns->getId());
    self::assertNotNull($prototype->querySelector('[data-content-block-zone][data-parent="__block__"][data-slot="colonneGauche"]'), 'The prototype of the layout block.');

    $response = $this->submit();
    self::assertSame(302, $response->getStatusCode(), $this->errors($response));
    $this->doctrine()->clear();
    $child = $this->doctrine()->find(Component::class, $child->getId());
    self::assertInstanceOf(Component::class, $child);
    self::assertSame('colonneGauche', $child->getSlot());
    self::assertSame($layout->getId(), $child->getParent()?->getId());
  }

  /**
   * testThePanelsAreAsidesOfTheDesignSystem
   * The panel "add a block" (left) and the settings of a block (right) are Asides of design-bundle: hidden until opened
   * (no attribute hidden: the aside hides itself), closed by their button; the buttons that open them are wired to
   * their id; the inputs of the settings stay in the form.
   *
   * @return void
   */
  public function testThePanelsAreAsidesOfTheDesignSystem(): void
  {
    $this->login('root');
    $html = self::html($this->request('GET', $this->editUrl()));
    $editor = $html->querySelector('[data-content-block-editor]');
    self::assertNotNull($editor);

    $add = $editor->querySelector('[data-content-block-panel="add"]');
    self::assertNotNull($add);
    self::assertTrue($add->hasAttribute('data-aside'), 'The Aside of design-bundle.');
    self::assertContains('aside-container', explode(' ', (string) $add->getAttribute('class')));
    self::assertNotContains('right', explode(' ', (string) $add->getAttribute('class')), 'On the left.');
    self::assertFalse($add->hasAttribute('hidden'), 'Hidden by the aside until opened.');
    self::assertNotEmpty($add->getAttribute('id'));
    self::assertNotNull($add->querySelector('[data-aside-close]'));
    self::assertNull($html->querySelector('[data-content-block-panel-close]'), 'No close of the former panels.');
    $search = $add->querySelector('input[type="search"][data-content-block-search]');
    self::assertNotNull($search, 'The search: Austral:Form:Fields:Input.');
    self::assertNotNull($add->querySelector('label[for="'.$search->getAttribute('id').'"]'), 'With its label.');
    self::assertNotNull($add->querySelector('[data-content-block-panel-empty][hidden]'));
    self::assertSame('dialog', $add->getAttribute('role'));
    self::assertTrue((bool) $html->getElementById((string) $add->getAttribute('aria-labelledby'))?->hasAttribute('data-aside-title'), 'Labelled by its title (Austral:Title, read by the component).');
    $candidate = $add->querySelector('[data-content-block-candidate]');
    self::assertNotNull($candidate);
    self::assertSame('BUTTON', strtoupper($candidate->tagName), 'A candidate: a tile of Austral:Tiles that is a button.');
    self::assertSame('button', $candidate->getAttribute('type'));
    self::assertTrue($candidate->hasAttribute('data-content-block-candidate-add'));
    self::assertNotNull($candidate->closest('.tiles-area > .tile'));
    $tiles = $candidate->closest('.tiles-area');
    self::assertNotNull($tiles);
    foreach (['data-sortable' => '', 'data-sortable-group' => 'content-block', 'data-sortable-pull' => 'clone', 'data-sortable-put' => 'false', 'data-sortable-sort' => 'false', 'data-sortable-draggable' => '.tile'] as $attribute => $value)
    {
      self::assertSame($value, $tiles->getAttribute($attribute), 'The candidates: a sortable list of models of design-bundle ('.$attribute.').');
    }
    $zone = $editor->querySelector('[data-content-block-zone][data-parent=""]');
    self::assertNotNull($zone);
    foreach (['data-sortable' => '', 'data-sortable-group' => 'content-block', 'data-sortable-draggable' => '[data-content-block-block]', 'data-sortable-handle' => '[data-content-block-handle]'] as $attribute => $value)
    {
      self::assertSame($value, $zone->getAttribute($attribute), 'A place: a sortable list of design-bundle ('.$attribute.').');
    }
    self::assertNull($editor->querySelector('[draggable]'), 'No drag and drop of its own.');
    self::assertFalse($candidate->hasAttribute('data-reload-trigger'), 'Not a link of the ReloadTrigger module.');
    self::assertNotNull($editor->querySelector('button[data-content-block-add][data-parent=""][data-slot=""]'), 'The button "add a container".');
    self::assertNotNull($editor->querySelector('button[data-content-block-add][data-parent="'.$this->ids['root'].'"][data-slot=""]'), 'The button "add a block" of the container.');

    $block = $editor->querySelector('[data-content-block-block="'.$this->ids['block'].'"]');
    self::assertNotNull($block);
    $open = $block->querySelector('[data-content-block-settings-open]');
    self::assertNotNull($open);
    $settings = $html->getElementById((string) $open->getAttribute('aria-controls'));
    self::assertNotNull($settings, 'The settings opened by the button.');
    self::assertTrue($settings->hasAttribute('data-aside'));
    self::assertFalse($settings->hasAttribute('hidden'));
    self::assertNotNull($settings->querySelector('[data-aside-close]'));
    self::assertNotNull($settings->closest('form#austral-admin-form'), 'Its inputs are sent with the form.');

    // The block: collapsible, open; its toggle, its status and its toolbar of buttons with a label
    $card = $block->querySelector('[data-collapse]');
    self::assertNotNull($card);
    $toggle = $block->querySelector('button[data-collapse-trigger="'.$card->getAttribute('data-collapse').'"][aria-controls]');
    self::assertNotNull($toggle);
    self::assertSame('true', $toggle->getAttribute('aria-expanded'), 'Open.');
    self::assertNotEmpty($toggle->getAttribute('aria-label'));
    $body = $html->getElementById((string) $toggle->getAttribute('aria-controls'));
    self::assertNotNull($body, 'It controls the body.');
    self::assertTrue($block->contains($settings), 'The settings in the block.');
    self::assertFalse($body->contains($settings), 'Out of the body: not hidden when the block is closed.');
    self::assertNotNull($block->querySelector('[data-content-block-status][hidden]'), 'Enabled: the status is hidden.');
    $toolbar = $block->querySelector('[role="toolbar"]');
    self::assertNotNull($toolbar);
    foreach (['data-content-block-handle', 'data-content-block-move', 'data-content-block-duplicate', 'data-content-block-enable', 'data-content-block-settings-open', 'data-content-block-delete'] as $attribute)
    {
      $button = $toolbar->querySelector('button['.$attribute.']');
      self::assertNotNull($button, $attribute);
      self::assertNotEmpty($button->getAttribute('aria-label'));
      self::assertFalse($button->hasAttribute('data-reload-trigger'));
    }
    $delete = $toolbar->querySelector('[data-content-block-delete]');
    self::assertNotEmpty($delete?->getAttribute('data-confirm'), 'The deletion confirmed by the component confirm of design-bundle.');
    self::assertSame('tertiary', $delete?->getAttribute('data-confirm-color'));
    self::assertSame('true', $toolbar->querySelector('[data-content-block-enable]')?->getAttribute('aria-pressed'));
    // Mobile: the handle and a button "⋮" in the toolbar, the other actions in its menu (a toast; the rest of the
    // toolbar on the desktop)
    $menu = $toolbar->querySelector('.content-block-block-toolbar-menu[data-toast]');
    self::assertNotNull($menu);
    self::assertSame('#'.$menu->getAttribute('id'), $toolbar->querySelector('button.content-block-block-menu-toggle')?->getAttribute('data-toast-container'));
    self::assertNull($menu->querySelector('[data-content-block-handle]'), 'The handle out of the menu.');
    foreach (['data-content-block-move', 'data-content-block-duplicate', 'data-content-block-enable', 'data-content-block-settings-open', 'data-content-block-delete'] as $attribute)
    {
      self::assertNotNull($menu->querySelector('button['.$attribute.']'), $attribute.' in the menu.');
    }
    // The button "+" between two blocks: a prototype of the page; the preview: a modal of design-bundle
    self::assertNotNull($editor->querySelector('template[data-content-block-insert-prototype]'));
    $preview = $editor->querySelector('[data-content-block-preview-modal]');
    self::assertNotNull($preview);
    self::assertSame('allow-same-origin', $preview->querySelector('iframe[data-content-block-preview-frame]')?->getAttribute('sandbox'), 'No script, no form in the preview; the origin of the site, for its fonts.');
    $sizes = $preview->querySelectorAll('[data-content-block-preview-size]');
    self::assertSame(['mobile', 'tablet', 'desktop'], array_map(static fn (\Dom\Element $button): string => (string) $button->getAttribute('data-content-block-preview-size'), iterator_to_array($sizes)));
    self::assertSame('true', $sizes->item(2)?->getAttribute('aria-pressed'), 'Desktop by default.');
    self::assertSame('Mobile (375 px)', $sizes->item(0)?->getAttribute('aria-label'));
    self::assertNull($editor->querySelector('template[data-content-block-preview-close], dialog'), 'No dialog of its own.');
    self::assertNotNull($settings->querySelector('input[name="'.self::PREFIX.'['.$this->ids['block'].'][anchor]"]'));
  }

  /**
   * testTheTokenAndTheRightsOfTheOwnerForm
   * The editor is saved with the CSRF token and the rights of the form of its owner.
   *
   * @return void
   */
  public function testTheTokenAndTheRightsOfTheOwnerForm(): void
  {
    $this->login('root');
    $response = $this->submit(function (array &$values): void {
      $this->set($values, "[{$this->ids['block']}][values][{$this->ids['title']}][content]", 'Forged');
      $values = array_values(array_filter($values, static fn (array $value): bool => 'form[_token]' !== $value[0]));
    });
    self::assertNotSame(302, $response->getStatusCode());
    self::assertSame('Hello', $this->content('title'), 'Without the CSRF token: not saved.');

    $this->login('visitor');
    self::assertSame(403, $this->request('GET', $this->editUrl())->getStatusCode());
    self::assertSame(403, $this->request('POST', $this->editUrl(), ['form' => ['contentBlocks_master' => ['blocks' => []]]])->getStatusCode());
    self::assertSame(2, $this->rows(Component::class));
  }

  /**
   * editUrl
   *
   * @return string
   */
  private function editUrl(): string
  {
    return "/austral-admin/pages/{$this->ids['page']}/edit";
  }

  /**
   * submit
   * GET the form of the page, changes its values, POST it.
   *
   * @param callable(list<array{string, string}>&, string): void|null $change GET the values and the HTML of the page
   *
   * @return Response
   */
  private function submit(?callable $change = null): Response
  {
    $response = $this->request('GET', $this->editUrl());
    self::assertSame(200, $response->getStatusCode());
    $document = self::html($response);
    $form = $document->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    $values = self::formValues($form);
    if (null !== $change)
    {
      $change($values, (string) $response->getContent());
    }
    $values[] = ['_save', ''];

    return $this->request('POST', $this->editUrl(), self::parameters($values));
  }

  /**
   * set
   * Sets (or adds) the value of an input of the editor.
   *
   * @param list<array{string, string}> $values
   * @param string                      $name   after the prefix of the blocks
   * @param string                      $value
   *
   * @return void
   */
  private function set(array &$values, string $name, string $value): void
  {
    $name = self::PREFIX.$name;
    foreach ($values as $index => $input)
    {
      if ($input[0] === $name)
      {
        $values[$index][1] = $value;

        return;
      }
    }
    $values[] = [$name, $value];
  }

  /**
   * addPrototype
   * The inputs of the prototype of a candidate, as the JS of the editor adds them.
   *
   * @param list<array{string, string}> $values
   * @param string                      $html            HTML of the page
   * @param string                      $editorComponent keyname "text" or "section"
   * @param string                      $key
   * @param string                      $parent
   * @param int                         $position
   * @param array<string, string>       $contents        contents by keyname of the field
   *
   * @return void
   */
  private function addPrototype(array &$values, string $html, string $editorComponent, string $key, string $parent, int $position, array $contents = []): void
  {
    foreach (self::formValues(self::prototype($html, 'ec:'.$this->ids[$editorComponent])) as [$name, $value])
    {
      $values[] = [str_replace('[__block__]', "[{$key}]", $name), $value];
    }
    $this->set($values, "[{$key}][parent]", $parent);
    $this->set($values, "[{$key}][position]", (string) $position);
    foreach ($contents as $field => $content)
    {
      $this->set($values, "[{$key}][values][{$this->ids[$field]}][content]", $content);
    }
  }

  /**
   * addToHero
   * The change of a submission that adds containers at the first level of the area "hero".
   *
   * @param list<string> $editorComponents keynames
   *
   * @return callable(list<array{string, string}>, string): void
   */
  private function addToHero(array $editorComponents): callable
  {
    return function (array &$values, string $html) use ($editorComponents): void {
      foreach ($editorComponents as $index => $editorComponent)
      {
        foreach (self::formValues(self::prototype($html, 'ec:'.$this->ids[$editorComponent])) as [$name, $value])
        {
          $values[] = [str_replace(['[contentBlocks_master]', '[__block__]'], ['[contentBlocks_hero]', "[nhero000{$index}]"], $name), $value];
        }
      }
    };
  }

  /**
   * assertAustral
   * Every input of the form of a block has form.vars.austral, at any depth (the choices of a choice field are its
   * own inputs); the paths of the inputs checked.
   *
   * @param FormView $view
   * @param string   $path
   *
   * @return list<string>
   */
  private static function assertAustral(FormView $view, string $path = ''): array
  {
    $checked = [];
    // The hidden fields of a PhoneField (international number, country) are added by the PhoneField itself, without
    // form.vars.austral: they belong to its field
    $phoneHidden = [];
    foreach ($view->children as $child)
    {
      $widget = $child->vars['austral']['widget'] ?? [];
      foreach (['full_field', 'country_field'] as $key)
      {
        if (\is_array($widget) && \is_string($widget[$key] ?? null))
        {
          $phoneHidden[] = $widget[$key];
        }
      }
    }
    foreach ($view->children as $name => $child)
    {
      $childPath = ('' === $path ? '' : $path.'.').$name;
      if (\in_array($name, $phoneHidden, true))
      {
        $checked[] = $childPath;
        continue;
      }
      self::assertIsArray($child->vars['austral'] ?? null, "{$childPath} has no form.vars.austral.");
      $checked[] = $childPath;
      if (!\in_array('choice', $child->vars['block_prefixes'], true))
      {
        array_push($checked, ...self::assertAustral($child, $childPath));
      }
    }

    return $checked;
  }

  /**
   * prototype
   * The content of the <template> of the prototype of a candidate in a form (\Dom\HTMLDocument of PHP 8.4 keeps the
   * content of a template out of the tree).
   *
   * @param string $html
   * @param string $candidate
   *
   * @return \Dom\Element
   */
  private static function prototype(string $html, string $candidate): \Dom\Element
  {
    self::assertSame(1, preg_match('#<template data-content-block-prototype="'.preg_quote($candidate, '#').'">(.*?)</template>#s', $html, $match), "No prototype {$candidate}.");
    $form = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><form>'.$match[1].'</form>', \LIBXML_NOERROR)->querySelector('form');
    self::assertNotNull($form);

    return $form;
  }

  /**
   * child
   * The first child of an element matching a selector (\Dom of PHP 8.4 has no ":scope").
   *
   * @param \Dom\Element $element
   * @param string       $selector
   *
   * @return \Dom\Element|null
   */
  private static function child(\Dom\Element $element, string $selector): ?\Dom\Element
  {
    for ($child = $element->firstElementChild; null !== $child; $child = $child->nextElementSibling)
    {
      if ($child->matches($selector))
      {
        return $child;
      }
    }

    return null;
  }

  /**
   * field
   *
   * @param string $editorComponent
   * @param string $keyname
   *
   * @return EditorComponentType
   */
  private function field(string $editorComponent, string $keyname): EditorComponentType
  {
    $field = $this->doctrine()->getRepository(EditorComponentType::class)->findOneBy(['keyname' => $keyname, 'editorComponent' => $this->ids[$editorComponent]]);
    self::assertInstanceOf(EditorComponentType::class, $field);

    return $field;
  }

  /**
   * content
   * The content of the value of a field of the text block.
   *
   * @param string $field
   *
   * @return string|null
   */
  private function content(string $field): ?string
  {
    $value = $this->doctrine()->getRepository(ComponentValue::class)->findOneBy(['component' => $this->ids['block'], 'editorComponentType' => $this->ids[$field]]);

    return $value?->getContent();
  }

  /**
   * rows
   *
   * @param class-string $class
   *
   * @return int
   */
  private function rows(string $class): int
  {
    $this->doctrine()->clear();

    return $this->doctrine()->getRepository($class)->count([]);
  }

  /**
   * errors
   * The errors of a form not saved, for the message of a failure.
   *
   * @param Response $response
   *
   * @return string
   */
  private function errors(Response $response): string
  {
    if (302 === $response->getStatusCode())
    {
      return '';
    }
    $errors = [];
    foreach (self::html($response)->querySelectorAll('.form-error, .invalid-feedback, [class*="error"]') as $error)
    {
      $text = trim((string) $error->textContent);
      if ('' !== $text)
      {
        $errors[] = $text;
      }
    }

    return $response->getStatusCode().': '.implode(' | ', array_unique($errors));
  }
}
