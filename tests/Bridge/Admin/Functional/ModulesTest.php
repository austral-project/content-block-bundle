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

use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\ContentBlockPreviewAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\EditorComponentAdmin;
use Austral\ContentBlockBundle\Cache\ContentBlockCache;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\WebPage;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * The modules of the content blocks: preview of a block, clear of the cache, deletion of what is used, form of an
 * EditorComponent.
 */
#[CoversNothing]
final class ModulesTest extends AdminTestCase
{
  /**
   * @var array<string, string>
   */
  private array $ids = [];

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    parent::setUp();
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $section = $this->editorComponent('section', true);
    $text = $this->editorComponent('text', false, ['title' => 'title']);
    $root = $this->component($page, $section);
    $block = $this->component($page, $text, $root);
    $this->value($block, 'title', '<script>alert(1)</script>Hello');
    $this->save();
    $this->ids = ['page' => $page->getId(), 'section' => (string) $section->getId(), 'text' => (string) $text->getId(), 'root' => $root->getId(), 'block' => $block->getId()];
  }

  /**
   * testThePreviewOfABlock
   * The saved block in a page of its own, with its CSP, never cached; only for a user who can edit its owner.
   *
   * @return void
   */
  public function testThePreviewOfABlock(): void
  {
    $this->login('root');
    $response = $this->request('GET', '/austral-admin/content-block-preview?block='.$this->ids['root']);

    self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
    self::assertSame(ContentBlockPreviewAdmin::CONTENT_SECURITY_POLICY, $response->headers->get('Content-Security-Policy'));
    self::assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'));
    self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    self::assertStringNotContainsString('<script>alert(1)</script>', (string) $response->getContent(), 'The text of the block is escaped.');

    self::assertSame(404, $this->request('GET', '/austral-admin/content-block-preview?block=unknown')->getStatusCode());
    self::assertSame(404, $this->request('GET', '/austral-admin/content-block-preview?block=../x')->getStatusCode());
    self::assertSame(404, $this->request('GET', '/austral-admin/content-block-preview')->getStatusCode());

    $this->login('editor');
    self::assertSame(200, $this->request('GET', '/austral-admin/content-block-preview?block='.$this->ids['block'])->getStatusCode(), 'Edit right on the pages and the role of the preview.');

    $this->user('previewer', UserInterface::USER_TYPE_ADMIN, ['ROLE_CONTENT_BLOCK_PREVIEW', 'ROLE_PAGES']);
    $this->login('previewer');
    self::assertSame(403, $this->request('GET', '/austral-admin/content-block-preview?block='.$this->ids['block'])->getStatusCode(), 'No right to edit the owner.');

    $this->login('visitor');
    self::assertSame(403, $this->request('GET', '/austral-admin/content-block-preview?block='.$this->ids['block'])->getStatusCode(), 'No role of the preview.');
  }

  /**
   * testTheCacheIsClearedByAPostWithTheToken
   *
   * @return void
   */
  public function testTheCacheIsClearedByAPostWithTheToken(): void
  {
    $cache = static::getContainer()->get('austral.content_block.cache');
    self::assertInstanceOf(ContentBlockCache::class, $cache);
    self::assertTrue($cache->isEnabled());
    $calls = 0;
    $load = static function () use (&$calls): Block {
      ++$calls;

      return new Block('1', Block::TYPE_LIBRARY);
    };
    $cache->keyname('library', 'probe', 'en', $load);
    $this->login('root');
    $url = '/austral-admin/content-block/cache';

    self::assertSame(405, $this->request('GET', $url)->getStatusCode());
    $refused = $this->request('POST', $url);
    self::assertContains($refused->getStatusCode(), [400, 403], 'Without token.');
    $this->request('POST', $url, ['_token' => 'invalid']);
    $cache->keyname('library', 'probe', 'en', $load);
    self::assertSame(1, $calls, 'Not cleared without a valid token.');

    $response = $this->request('POST', $url, ['_token' => $this->csrfToken()]);
    self::assertSame(302, $response->getStatusCode());
    $modules = static::getContainer()->get(ModuleRegistry::class);
    self::assertInstanceOf(ModuleRegistry::class, $modules);
    self::assertTrue($modules->has('content-block/editor'), 'The path of the module of the components (routes of the modules).');
    self::assertSame('/austral-admin/content-block/editor', $response->headers->get('Location'), 'Back to the list of the components.');
    $cache->keyname('library', 'probe', 'en', $load);
    self::assertSame(2, $calls, 'Cleared.');

    $this->login('visitor');
    self::assertSame(403, $this->request('POST', $url, ['_token' => $this->csrfToken()])->getStatusCode(), 'Without the role of the module.');
  }

  /**
   * testWhatIsUsedIsNotDeleted
   * A component or a library still used: kept, with a message.
   *
   * @return void
   */
  public function testWhatIsUsedIsNotDeleted(): void
  {
    $library = new Library();
    $library->setKeyname('contact')->setAccessibleInContent(true);
    $translate = new LibraryTranslate();
    $translate->setMaster($library);
    $translate->setLanguage('en');
    $translate->setIsReferent(true);
    $translate->setName('Contact');
    $library->addTranslates($translate);
    $this->doctrine()->persist($library);
    $this->doctrine()->persist($translate);
    $page = $this->doctrine()->find(WebPage::class, $this->ids['page']);
    $root = $this->doctrine()->find(Component::class, $this->ids['root']);
    self::assertInstanceOf(WebPage::class, $page);
    self::assertInstanceOf(Component::class, $root);
    $placed = new Component();
    $placed->setLibrary($library)->setPosition(3);
    $page->addComponent('master', $placed);
    $root->addChild($placed);
    $this->doctrine()->persist($placed);
    $unused = $this->editorComponent('unused');
    $this->save();
    $this->login('root');

    $response = $this->request('POST', "/austral-admin/content-block/editor/{$this->ids['text']}/delete", ['_token' => $this->csrfToken()]);
    self::assertSame(302, $response->getStatusCode());
    self::assertNotNull($this->doctrine()->find(EditorComponent::class, $this->ids['text']), 'Used: kept.');
    $list = $this->request('GET', (string) $response->headers->get('Location'));
    self::assertNotSame('', self::flashes($list), 'A message.');

    $response = $this->request('POST', "/austral-admin/content-block/library/{$library->getId()}/delete", ['_token' => $this->csrfToken()]);
    self::assertSame(302, $response->getStatusCode());
    self::assertNotNull($this->doctrine()->find(Library::class, $library->getId()), 'Placed in a page: kept.');

    $response = $this->request('POST', "/austral-admin/content-block/editor/{$unused->getId()}/delete", ['_token' => $this->csrfToken()]);
    self::assertSame(302, $response->getStatusCode());
    self::assertNull($this->doctrine()->find(EditorComponent::class, $unused->getId()), 'Not used: deleted.');
  }

  /**
   * testTheNamesAreEscapedInTheModules
   * The names of the owners ("used by"), of the fields and of the slots typed in the admin are texts.
   *
   * @return void
   */
  public function testTheNamesAreEscapedInTheModules(): void
  {
    $other = new WebPage('<b>Owner</b>');
    $this->doctrine()->persist($other);
    $text = $this->doctrine()->find(EditorComponent::class, $this->ids['text']);
    self::assertInstanceOf(EditorComponent::class, $text);
    $text->setCategory('<i>Category</i>');
    foreach ($text->getFields() as $field)
    {
      $field->setName('<img src=x onerror=alert(1)>');
    }
    $section = $this->doctrine()->find(EditorComponent::class, $this->ids['section']);
    self::assertInstanceOf(EditorComponent::class, $section);
    $this->component($other, $text, $this->component($other, $section));
    $layout = $this->editorComponent('columns', true);
    $layout->setSlots(['left' => ['label' => '<u>Left</u>'], 'right' => ['label' => 'Right']]);
    $this->save();
    $this->login('root');

    $html = (string) $this->request('GET', "/austral-admin/content-block/editor/{$this->ids['text']}/edit")->getContent();
    self::assertStringContainsString('content-block-used-by', $html);
    self::assertStringNotContainsString('<b>Owner</b>', $html, 'Used by.');
    self::assertStringContainsString('&lt;b&gt;Owner&lt;/b&gt;', $html);
    self::assertStringNotContainsString('<img src=x onerror', $html, 'Field names.');
    self::assertStringNotContainsString('<i>Category</i>', $html);
    self::assertStringContainsString('data-content-block-field-values="1"', $html, 'The number of values of the field.');

    $html = (string) $this->request('GET', "/austral-admin/content-block/editor/{$layout->getId()}/edit")->getContent();
    self::assertStringNotContainsString('<u>Left</u>', $html, 'Slot labels.');
    self::assertStringNotContainsString('<img src=x onerror', (string) $this->request('GET', '/austral-admin/content-block/editor')->getContent(), 'List of the components.');
  }

  /**
   * testTheFormOfAnEditorComponent
   * Saved unchanged: the component keeps its settings.
   *
   * @return void
   */
  public function testTheFormOfAnEditorComponent(): void
  {
    $text = $this->doctrine()->find(EditorComponent::class, $this->ids['text']);
    self::assertInstanceOf(EditorComponent::class, $text);
    $text->setVariants(['wide' => ['label' => 'Wide', 'default' => true, 'hiddenFields' => []]])->setRenderCache(true);
    $this->doctrine()->flush();
    $this->login('root');
    $url = "/austral-admin/content-block/editor/{$this->ids['text']}/edit";

    $response = $this->request('GET', $url);
    self::assertSame(200, $response->getStatusCode());
    self::assertSame(200, $this->request('GET', '/austral-admin/content-block/editor')->getStatusCode());
    $form = self::html($response)->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    $values = self::formValues($form);
    $values[] = ['_save', ''];
    $saved = $this->request('POST', $url, self::parameters($values));

    self::assertSame(302, $saved->getStatusCode(), (string) $saved->getStatusCode());
    $text = $this->doctrine()->find(EditorComponent::class, $this->ids['text']);
    self::assertInstanceOf(EditorComponent::class, $text);
    self::assertSame('text', $text->getKeyname());
    self::assertSame('default', $text->getCategory(), 'A category that is not configured is kept.');
    self::assertSame('text.html.twig', $text->getTemplate('web'));
    self::assertTrue($text->getRenderCache());
    self::assertSame(['wide'], array_keys($text->getVariants()));
    self::assertCount(1, $text->getFields());
  }

  /**
   * testTheLayoutOfTheFormOfAnEditorComponent
   * One state input; the category among the configured ones (and the current one); the slots for every component;
   * the allowed content shown by "isContainer" (always for a block with slots); the restrictions for every component; the variants of a field
   * when the component has variants; no picto without graphic-items-bundle.
   *
   * @return void
   */
  public function testTheLayoutOfTheFormOfAnEditorComponent(): void
  {
    $text = $this->doctrine()->find(EditorComponent::class, $this->ids['text']);
    self::assertInstanceOf(EditorComponent::class, $text);
    $text->setVariants(['wide' => ['label' => 'Wide', 'default' => true, 'hiddenFields' => []]]);
    $layout = $this->editorComponent('columns');
    $layout->setSlots(['left' => ['label' => 'Left']])->setCategory('layout');
    $this->save();
    $this->login('root');

    $form = self::html($this->request('GET', "/austral-admin/content-block/editor/{$this->ids['text']}/edit"))->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    self::assertSame(2, $form->querySelectorAll('input[type="radio"][name$="[isEnabled]"]')->length, 'The choice only (no switch of the same name).');
    self::assertSame(0, $form->querySelectorAll('input[type="checkbox"][name$="[isEnabled]"]')->length);
    $options = [];
    foreach ($form->querySelectorAll('select[name$="[category]"] option') as $option)
    {
      $options[] = (string) $option->getAttribute('value');
    }
    self::assertSame(['container', 'text', 'media', 'layout', 'other', 'default'], $options, 'The categories of the configuration, then the current one.');
    $keyname = $form->querySelector('input[name$="[keyname]"]:not([name*="[fields]"])');
    self::assertNotNull($keyname);
    self::assertFalse($keyname->hasAttribute('required'), 'Optional: made from the name.');
    $toggle = $form->querySelector('input[type="radio"][name$="[isContainer]"][data-toggle]');
    self::assertNotNull($toggle);
    self::assertSame(['name' => EditorComponentAdmin::ACCEPTS_TOGGLE, 'view' => '1', 'hide' => '0'], json_decode((string) $toggle->getAttribute('data-toggle'), true));
    $values = [];
    foreach ($form->querySelectorAll('input[type="radio"][name$="[isContainer]"]') as $radio)
    {
      $values[] = (string) $radio->getAttribute('value');
    }
    self::assertSame(['0', '1'], $values, 'The values compared by the toggle.');
    $accepts = $form->querySelector('#form-fieldset-accepts');
    self::assertNotNull($accepts);
    self::assertSame(EditorComponentAdmin::ACCEPTS_TOGGLE, $accepts->getAttribute('data-toggle-element'), 'Shown when the component is a container.');
    self::assertNotNull($accepts->querySelector('[name$="[acceptsLayout]"]'));
    self::assertNull($accepts->querySelector('[name*="[restrictions]"]'));
    self::assertNull($accepts->querySelector('[name*="[slots]"], template'), 'The slots are not in the allowed content.');
    $slots = $form->querySelector('#form-fieldset-slots');
    self::assertNotNull($slots);
    self::assertFalse($slots->hasAttribute('data-toggle-element'), 'For every component: a block becomes a layout block by its slots.');
    self::assertStringContainsString('__slots__', (string) $slots->ownerDocument?->saveHtml($slots), 'The prototype of a slot.');
    $restrictions = $form->querySelector('#form-fieldset-restrictions');
    self::assertNotNull($restrictions);
    self::assertFalse($restrictions->hasAttribute('data-toggle-element'), 'For every component.');
    self::assertNotNull($form->querySelector('[name$="[fieldVariants]"]'), 'The component has variants.');
    self::assertNull($form->querySelector('[name$="[graphicItem]"]'), 'No picto without graphic-items-bundle.');

    $form = self::html($this->request('GET', "/austral-admin/content-block/editor/{$layout->getId()}/edit"))->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    self::assertFalse((bool) $form->querySelector('#form-fieldset-accepts')?->hasAttribute('data-toggle-element'), 'A block with slots: always shown.');
    self::assertNotNull($form->querySelector('#form-fieldset-slots [name*="[slots][0][keyname]"]'), 'Its slot.');
    self::assertNull($form->querySelector('[name$="[fieldVariants]"]'), 'No variants.');
    self::assertNull($form->querySelector('select[name$="[category]"] option[value="default"]'));
  }

  /**
   * testTheKeynameIsMadeFromTheName
   * A component saved without keyname gets the slug of its name, unique among the components; a keyname typed is
   * kept; the category is required.
   *
   * @return void
   */
  public function testTheKeynameIsMadeFromTheName(): void
  {
    $this->editorComponent('text-2');
    $this->save();
    $this->login('root');
    $create = function (string $name, string $keyname, string $category): \Symfony\Component\HttpFoundation\Response {
      $url = '/austral-admin/content-block/editor/new';
      $form = self::html($this->request('GET', $url))->querySelector('form#austral-admin-form');
      self::assertNotNull($form);
      $values = [];
      foreach (self::formValues($form) as [$input, $value])
      {
        $values[] = [$input, match (1)
        {
          preg_match('/^[a-z_]+\[name\]\z/', $input) => $name,
          preg_match('/^[a-z_]+\[keyname\]\z/', $input) => $keyname,
          preg_match('/^[a-z_]+\[category\]\z/', $input) => $category,
          default => $value,
        }];
      }
      $values[] = ['_save', ''];

      return $this->request('POST', $url, self::parameters($values));
    };

    self::assertSame(302, $create('Text', '', 'text')->getStatusCode());
    self::assertSame(302, $create('Élément à la une', '', 'media')->getStatusCode());
    self::assertSame(302, $create('Typed', 'my_keyname', 'other')->getStatusCode());
    self::assertSame(422, $create('No category', '', '')->getStatusCode(), 'The category is required.');

    $components = [];
    foreach ($this->doctrine()->getRepository(EditorComponent::class)->findAll() as $component)
    {
      $components[(string) $component->getName()] = [$component->getKeyname(), $component->getCategory()];
    }
    self::assertSame(['text-3', 'text'], $components['Text'], '"text" and "text-2" exist.');
    self::assertSame(['element-a-la-une', 'media'], $components['Élément à la une']);
    self::assertSame(['my_keyname', 'other'], $components['Typed']);
    self::assertArrayNotHasKey('No category', $components);
  }
}
