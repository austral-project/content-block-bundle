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

use Austral\AdminBundle\Event\PageAdminEvent;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\AdminBundle\Twig\BuildExtension;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\ContentBlockPreviewAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\Admin\EditorComponentAdmin;
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\FieldFormContext;
use Austral\ContentBlockBundle\Cache\ContentBlockCache;
use Austral\ContentBlockBundle\DependencyInjection\Configuration;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\ContentBlockBundle\Link\LinkPlaceholderResolver;
use Austral\ContentBlockBundle\Loader\ComponentLoader;
use Austral\ContentBlockBundle\Owner\OwnerClassResolver;
use Austral\ContentBlockBundle\Render\ContentBlockRenderer;
use Austral\ContentBlockBundle\Render\RenderContextFactory;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\User;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\WebPage;
use Austral\ContentBlockBundle\Tests\Fixtures\ContentBlockKit;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Library;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\LibraryTranslate;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Twig\Environment;
use Twig\Markup;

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
    ContentBlockKit::slots($layout, ['left' => ['label' => '<u>Left</u>'], 'right' => ['label' => 'Right']]);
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
    self::assertStringNotContainsString('<u>Left</u>', $html, 'Names of the slot groups.');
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
   * One state input; the category among the configured ones (and the current one); no list of slots (the slots are
   * group fields); the allowed content shown by "isContainer" only; the restrictions for every component; the
   * variants of a field when the component has variants; no picto without graphic-items-bundle.
   *
   * @return void
   */
  public function testTheLayoutOfTheFormOfAnEditorComponent(): void
  {
    $text = $this->doctrine()->find(EditorComponent::class, $this->ids['text']);
    self::assertInstanceOf(EditorComponent::class, $text);
    $text->setVariants(['wide' => ['label' => 'Wide', 'default' => true, 'hiddenFields' => []]]);
    $layout = $this->editorComponent('columns');
    $layout->setCategory('layout');
    ContentBlockKit::slots($layout, ['left' => ['label' => 'Left']]);
    $this->save();
    $this->login('root');

    $form = self::html($this->request('GET', "/austral-admin/content-block/editor/{$this->ids['text']}/edit"))->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    self::assertSame(2, $form->querySelectorAll('input[type="radio"][name$="[isEnabled]"]')->length, 'The choice only (no switch of the same name).');
    self::assertSame(0, $form->querySelectorAll('input[type="checkbox"][name$="[isEnabled]"]')->length);
    self::assertSame(2, $form->querySelectorAll('.field-row-switcher [data-switcher] input[type="radio"][name$="[isEnabled]"]')->length, 'A SwitcherField: the switcher of design-bundle.');
    self::assertSame(2, $form->querySelectorAll('.field-row-switcher [data-switcher] input[type="radio"][name$="[isContainer]"]')->length);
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
    self::assertNull($form->querySelector('#form-fieldset-slots'), 'No list of slots: the slots are group fields.');
    self::assertNull($form->querySelector('[name*="[slots]"]'));
    $restrictions = $form->querySelector('#form-fieldset-restrictions');
    self::assertNotNull($restrictions);
    self::assertFalse($restrictions->hasAttribute('data-toggle-element'), 'For every component.');
    self::assertNotNull($form->querySelector('[name$="[fieldVariants]"]'), 'The component has variants.');
    self::assertNull($form->querySelector('[name$="[graphicItem]"]'), 'No picto without graphic-items-bundle.');

    $form = self::html($this->request('GET', "/austral-admin/content-block/editor/{$layout->getId()}/edit"))->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    self::assertSame(EditorComponentAdmin::ACCEPTS_TOGGLE, $form->querySelector('#form-fieldset-accepts')?->getAttribute('data-toggle-element'), 'A layout block: the allowed content of a container only.');
    $slot = $form->querySelector('input[type="checkbox"][name="form[fields][0][optionSlot]"]');
    self::assertNotNull($slot, 'Its slot: a group field.');
    self::assertTrue($slot->hasAttribute('checked'), 'It can receive blocks.');
    self::assertNull($form->querySelector('[name$="[fieldVariants]"]'), 'No variants.');
    self::assertNull($form->querySelector('select[name$="[category]"] option[value="default"]'));
  }

  /**
   * testTheRestrictionsOfALibraryAreForTheRoot
   * The restrictions of a library are shown to the root only, as the fieldset of development; a user who edits the
   * libraries saves the form without changing them. No picto input without graphic-items-bundle.
   *
   * @return void
   */
  public function testTheRestrictionsOfALibraryAreForTheRoot(): void
  {
    $library = new Library();
    $library->setKeyname('contact')->setRestrictions([['value' => 'WebPage:all', 'condition' => 'include', 'area' => 'master', 'container' => 'all']]);
    $translate = new LibraryTranslate();
    $translate->setMaster($library);
    $translate->setLanguage('en');
    $translate->setIsReferent(true);
    $translate->setName('Contact');
    $library->addTranslates($translate);
    $this->doctrine()->persist($library);
    $this->doctrine()->persist($translate);
    $this->user('librarian', UserInterface::USER_TYPE_ADMIN, ['ROLE_CONTENT_BLOCK_LIBRARY', 'ROLE_CONTENT_BLOCK_LIBRARY_EDIT']);
    $this->save();
    $url = "/austral-admin/content-block/library/{$library->getId()}/edit";

    $this->login('root');
    $form = self::html($this->request('GET', $url))->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    self::assertNotNull($form->querySelector('#form-fieldset-restrictions'), 'The root sees the restrictions.');
    self::assertNull($form->querySelector('[name$="[graphicItem]"]'), 'No picto without graphic-items-bundle.');

    $this->login('librarian');
    $response = $this->request('GET', $url);
    self::assertSame(200, $response->getStatusCode());
    $form = self::html($response)->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    self::assertNull($form->querySelector('#form-fieldset-restrictions'));
    self::assertNull($form->querySelector('[name*="[restrictions]"]'));
    $values = self::formValues($form);
    $values[] = ['_save', ''];
    self::assertSame(302, $this->request('POST', $url, self::parameters($values))->getStatusCode());
    $this->doctrine()->clear();
    $saved = $this->doctrine()->find(Library::class, $library->getId());
    self::assertSame('master', $saved?->getRestrictions()[0]['area'] ?? null, 'The restrictions are kept.');
  }

  /**
   * testTheBlockOfThePreviewIsInTheContainersOfAPageOfTheSite
   *
   * @return void
   */
  public function testTheBlockOfThePreviewIsInTheContainersOfAPageOfTheSite(): void
  {
    $twig = static::getContainer()->get('twig');
    self::assertInstanceOf(Environment::class, $twig);
    $html = self::html(new Response($twig->render(ContentBlockPreviewAdmin::TEMPLATE, [
      'content' => new Markup('<section class="hero">Hello</section>', 'UTF-8'),
      'block' => null,
      'area' => 'master',
      'stylesheets' => '',
      'javascripts' => '',
    ])));

    self::assertNotNull($html->querySelector('body > main > .content-block-area.content-block-area--master > section.hero'));
  }

  /**
   * testThePageOfThePreviewHasTheAssetsOfTheSite
   * The styles of the entries of the build of the site (austral_content_block.preview), their scripts only with the
   * option "scripts", and the policy that allows them.
   *
   * @return void
   */
  public function testThePageOfThePreviewHasTheAssetsOfTheSite(): void
  {
    $html = $this->preview(['site'], false);
    self::assertStringContainsString('<link rel="stylesheet" href="/build/site/site.css">', (string) $html->getContent());
    self::assertStringNotContainsString('<script', (string) $html->getContent());
    self::assertSame(ContentBlockPreviewAdmin::CONTENT_SECURITY_POLICY, $html->headers->get('Content-Security-Policy'));

    $html = $this->preview(['site'], true);
    self::assertStringContainsString('<script src="/build/site/runtime.js" defer></script>', (string) $html->getContent());
    self::assertStringContainsString('<script src="/build/site/site.js" defer></script>', (string) $html->getContent());
    self::assertSame(ContentBlockPreviewAdmin::CONTENT_SECURITY_POLICY_SCRIPTS, $html->headers->get('Content-Security-Policy'));
    self::assertStringContainsString("script-src 'self'", ContentBlockPreviewAdmin::CONTENT_SECURITY_POLICY_SCRIPTS);
    self::assertStringNotContainsString('script-src', ContentBlockPreviewAdmin::CONTENT_SECURITY_POLICY);

    $links = static fn (Response $response): array => array_map(static fn (\Dom\Element $link): string => (string) $link->getAttribute('href'), iterator_to_array(self::html($response)->querySelectorAll('link[rel="stylesheet"]')));
    self::assertSame(['/build/site/site.css', '/bundles/australcontentblock/preview/preview.css'], $links($html), 'The styles of the page of the preview after the ones of the site.');
    self::assertFileExists(\dirname(__DIR__, 4).'/public/preview/preview.css');
    self::assertSame(['/bundles/australcontentblock/preview/preview.css'], $links($this->preview([], true)), 'No entry: the styles of the page alone.');
  }

  /**
   * testANewLibraryGetsItsTranslationAndItsKeyname
   * A new library (one language): its first translation is in the language of the form, and its keyname is made from
   * the name when it is left empty.
   *
   * @return void
   */
  public function testANewLibraryGetsItsTranslationAndItsKeyname(): void
  {
    $this->login('root');
    $url = '/austral-admin/content-block/library/new';
    $form = self::html($this->request('GET', $url))->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    $values = [];
    foreach (self::formValues($form) as [$input, $value])
    {
      $values[] = [$input, match ($input)
      {
        'form[name]' => 'Pied de page',
        'form[keyname]' => '',
        default => $value,
      }];
    }
    $values[] = ['_save', ''];
    self::assertSame(302, $this->request('POST', $url, self::parameters($values))->getStatusCode());

    $libraries = $this->doctrine()->getRepository(Library::class)->findAll();
    self::assertCount(1, $libraries);
    self::assertSame('pied-de-page', $libraries[0]->getKeyname());
    $translations = $this->doctrine()->getRepository(LibraryTranslate::class)->findAll();
    self::assertCount(1, $translations);
    self::assertNotNull($translations[0]->getLanguage(), 'The language of the form.');
    self::assertSame('Pied de page', $translations[0]->getName());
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
    $create = function (string $name, string $keyname, string $category): Response {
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

  /**
   * testTheKeynameIsUnique
   * A keyname typed that is the keyname of another component is refused (an error of the field keyname), at the
   * creation and at the modification; the keyname of the component itself is accepted; an empty keyname is made from
   * the name.
   *
   * @return void
   */
  public function testTheKeynameIsUnique(): void
  {
    $this->login('root');
    $edit = function (string $id, string $keyname): Response {
      $url = "/austral-admin/content-block/editor/{$id}/edit";
      $form = self::html($this->request('GET', $url))->querySelector('form#austral-admin-form');
      self::assertNotNull($form);
      $values = [];
      foreach (self::formValues($form) as [$input, $value])
      {
        $values[] = [$input, 'form[keyname]' === $input ? $keyname : $value];
      }
      $values[] = ['_save', ''];

      return $this->request('POST', $url, self::parameters($values));
    };
    $used = 'The keyname &quot;text&quot; is the keyname of another component.';

    $response = $this->createComponent('Copy', [], ['form[keyname]' => 'text']);
    self::assertSame(422, $response->getStatusCode());
    self::assertStringContainsString($used, (string) $response->getContent());
    self::assertSame(str_replace('&quot;', '"', $used), trim((string) self::html($response)->querySelector('#form_keyname_errors')?->textContent), 'The error of the field keyname.');
    self::assertNull($this->doctrine()->getRepository(EditorComponent::class)->findOneBy(['name' => 'Copy']));

    $response = $edit($this->ids['section'], 'text');
    self::assertSame(422, $response->getStatusCode());
    self::assertStringContainsString($used, (string) $response->getContent());
    $this->doctrine()->clear();
    self::assertSame('section', $this->doctrine()->find(EditorComponent::class, $this->ids['section'])?->getKeyname());

    self::assertSame(302, $edit($this->ids['text'], 'text')->getStatusCode(), 'Its own keyname.');
    self::assertSame(302, $edit($this->ids['section'], 'section_2')->getStatusCode(), 'A free keyname.');
    self::assertSame(302, $this->createComponent('Text', [])->getStatusCode(), 'Empty: made from the name.');
    $this->doctrine()->clear();
    self::assertSame('section_2', $this->doctrine()->find(EditorComponent::class, $this->ids['section'])?->getKeyname());
    $keynames = array_map(static fn (EditorComponent $component): ?string => $component->getKeyname(), $this->doctrine()->getRepository(EditorComponent::class)->findBy(['name' => 'Text']));
    sort($keynames);
    self::assertSame(['text', 'text-2'], $keynames, 'Not the keyname of another component.');
  }

  /**
   * testTheTreeOfTheFieldsInTheForm
   * The aside of the field types (design-bundle, hidden until opened) with the types by family; the fields in ONE flat
   * collection, each one with its parent and position (hidden), its type fixed (hidden, shown in its header) and only
   * the settings of its type; a group or a list: the place of its children and its button "add a field"; one prototype
   * by type, once in the page; no button nor prototype of the collection of design-bundle.
   *
   * @return void
   */
  public function testTheTreeOfTheFieldsInTheForm(): void
  {
    $columns = $this->editorComponent('columns', false, ['heading' => 'title']);
    $group = new EditorComponentType();
    $group->setKeyname('box')->setName('Box')->setType('group')->setPosition(5);
    $columns->addField($group);
    $inGroup = new EditorComponentType();
    $inGroup->setKeyname('caption')->setName('Caption')->setType('text');
    $group->addChild($inGroup);
    $this->save();
    $this->login('root');
    $response = $this->request('GET', "/austral-admin/content-block/editor/{$columns->getId()}/edit");
    $html = (string) $response->getContent();
    $form = self::html($response)->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    $tree = $form->querySelector('#form-fieldset-fields[data-content-block-field-tree]');
    self::assertNotNull($tree, 'The tree of the fields, component editor-component-fields.');
    self::assertSame((string) EditorComponentAdmin::FIELDS_DEPTH, $tree->getAttribute('data-content-block-field-tree'), 'The most levels.');
    $collapse = $tree->querySelector('.content-block-field-collapse-row button[type="button"][data-content-block-collapse-all=".content-block-field-entry"]');
    self::assertNotNull($collapse, 'The button "collapse all / expand all" of the fields, component collapse-all.');
    self::assertSame(['Collapse all', 'Expand all'], [$collapse->getAttribute('data-label-collapse'), $collapse->getAttribute('data-label-expand')]);
    self::assertSame('content-block-field-collapse-row', $tree->querySelector('ul')?->firstElementChild?->getAttribute('class'), 'At the top of the tree.');

    $aside = $tree->querySelector('#content-block-field-types');
    self::assertNotNull($aside, 'The aside of the field types.');
    self::assertTrue($aside->hasAttribute('data-aside'), 'The aside of design-bundle.');
    self::assertNotNull($aside->querySelector('[data-aside-close]'));
    self::assertNotNull($aside->querySelector('[data-content-block-field-types-search]'));
    self::assertNotNull($aside->querySelector('[data-content-block-field-family="structure"] button[type="button"][data-content-block-field-type-add="group"]'), 'A type: a button, in its family.');
    self::assertNotNull($aside->querySelector('input[type="search"][data-content-block-field-types-search]'), 'The search: Austral:Form:Fields:Input.');
    self::assertNotNull($aside->querySelector('label[for="content-block-field-types-search"]'), 'With its label.');
    self::assertSame('', (string) $aside->querySelector('[data-content-block-field-types-search]')->getAttribute('name'), 'Not sent with the form.');
    self::assertNotNull($aside->querySelector('[data-content-block-field-family="text"] [data-content-block-field-type-add="title"]'));
    self::assertSame(['text' => ['title'], 'structure' => ['group'], 'other' => ['custom']], EditorComponentAdmin::fieldTypeFamilies(['custom', 'group', 'title']), 'A type of the project: family "other".');

    // One flat collection: the title, the group, the field of the group (each one before its children)
    self::assertSame(['heading', 'box', 'caption'], array_map(static fn (\Dom\Element $input): string => (string) $input->getAttribute('value'), iterator_to_array($tree->querySelectorAll('input[name^="form[fields]"][name$="[keyname]"]'))));
    self::assertNull($tree->querySelector('[name*="[children]"]'), 'No collection of children.');
    self::assertNull($tree->querySelector('select[name="form[fields][0][type]"]'), 'No choice of the type.');
    $type = $tree->querySelector('input[type="hidden"][name="form[fields][0][type]"]');
    self::assertNotNull($type);
    self::assertSame('title', $type->getAttribute('value'));
    $entry = $type->closest('[data-content-block-field-entry]');
    self::assertNotNull($entry);
    self::assertSame('title', $entry->getAttribute('data-content-block-field-entry'));
    self::assertStringContainsString('Title', (string) $entry->textContent, 'The type of the entry.');
    // The entry: collapsible; moved by the sortable handle of the collection of design-bundle (no handle of its own)
    self::assertNotNull($entry->querySelector('[data-collapse-trigger="'.$entry->getAttribute('data-collapse').'"]'), 'Its toggle.');
    self::assertNull($entry->querySelector('[data-content-block-field-handle]'));
    self::assertSame(['position', 'parent', 'type', 'name', 'keyname', 'optionTags', 'isRequired', 'optionHideLabel'], self::inputs($tree, 'form[fields][0]'));
    // The tags of a title: checkboxes of austral_content_block.title_tags, in its order
    $tags = [];
    foreach ($tree->querySelectorAll('input[type="checkbox"][name="form[fields][0][optionTags][]"]') as $checkbox)
    {
      $tags[] = (string) $checkbox->getAttribute('value');
    }
    self::assertSame(Configuration::DEFAULT_TITLE_TAGS, $tags, 'The tags of the configuration, as checkboxes.');
    $parent = $tree->querySelector('input[name="form[fields][0][parent]"]');
    self::assertNotNull($parent);
    self::assertSame('', (string) $parent->getAttribute('value'), 'At the first level (an empty value has no attribute).');
    // The content of an entry: the layout of the FormMapper of its type (its group "name_keyname")
    $nameGroup = $entry->querySelector('[id$="-group-name-keyname"]');
    self::assertNotNull($nameGroup, 'The group of the name and the keyname.');
    self::assertSame(['name', 'keyname'], self::inputs($nameGroup, 'form[fields][0]'), 'The name, then the keyname, in the group.');
    $prototypeGroup = self::fieldPrototype($html, 'title')->querySelector('[id$="-group-name-keyname"]');
    self::assertNotNull($prototypeGroup, 'The group in the prototype of a type.');
    self::assertSame(['name', 'keyname'], self::inputs($prototypeGroup, 'form[fields][__field__]'));
    self::assertSame(['position', 'parent', 'type', 'name', 'keyname', 'optionDirection', 'optionSlot', 'optionAcceptsCategories', 'optionAcceptsComponents', 'optionAcceptsLayout', 'optionAcceptsLibraries', 'isRequired', 'optionHideLabel'], self::inputs($tree, 'form[fields][1]'));
    self::assertSame($group->getId(), $tree->querySelector('input[name="form[fields][2][parent]"]')?->getAttribute('value'), 'The field of the group: the id of its parent.');
    $groupEntry = $tree->querySelector('[data-content-block-field-ref="'.$group->getId().'"]');
    self::assertNotNull($groupEntry, 'The reference of the group: its id.');
    self::assertNotNull($groupEntry->querySelector('[data-content-block-field-children="'.$group->getId().'"]'), 'The place of its children.');
    self::assertNotNull($groupEntry->querySelector('[data-content-block-field-add="'.$group->getId().'"]'), 'Its button "add a field".');
    self::assertNull($entry->querySelector('[data-content-block-field-children]'), 'A title has no children.');
    self::assertNotNull($tree->querySelector('[data-content-block-field-add=""]'), 'The button "add a field" of the first level.');
    self::assertNull($tree->querySelector('[data-collection-add]'), 'No button of the collection of design-bundle.');
    self::assertSame(['col', 'row'], array_map(static fn (\Dom\Element $radio): string => (string) $radio->getAttribute('value'), iterator_to_array($tree->querySelectorAll('input[type="radio"][name="form[fields][1][optionDirection]"]'))), 'The direction: two buttons, column and row.');
    self::assertTrue((bool) $tree->querySelector('input[type="radio"][name="form[fields][1][optionDirection]"][value="col"]')?->hasAttribute('checked'), 'Column by default.');
    self::assertNotNull($tree->querySelector('input[name="form[fields][1][optionSlot]"][data-content-block-slot-switch]'));
    self::assertTrue((bool) $tree->querySelector('[name="form[fields][1][optionAcceptsLayout]"]')?->closest('li')?->hasAttribute('data-content-block-slot-accepts'), 'What a slot accepts: shown by its switch.');
    self::assertSame(['container', 'text', 'media', 'layout', 'other'], array_map(static fn (\Dom\Element $option): string => (string) $option->getAttribute('value'), iterator_to_array($tree->querySelectorAll('select[name="form[fields][1][optionAcceptsCategories][]"] option'))), 'The configured categories.');

    // One prototype by type, once in the page (the content of a <template> is out of the tree: read in the HTML)
    self::assertSame('__field__', $tree->querySelector('[data-content-block-field-prototypes]')?->getAttribute('data-content-block-field-prototypes'), 'The placeholder of the prototypes.');
    self::assertSame(1, substr_count($html, '<template data-content-block-field-prototype="title">'));
    self::assertSame(1, substr_count($html, '<template data-content-block-field-prototype="group">'));
    $title = self::fieldPrototype($html, 'title');
    self::assertSame('title', $title->querySelector('input[type="hidden"][name="form[fields][__field__][type]"]')?->getAttribute('value'), 'Its type, hidden.');
    self::assertSame(['position', 'parent', 'type', 'name', 'keyname', 'optionTags', 'isRequired', 'optionHideLabel'], self::inputs($title, 'form[fields][__field__]'));
    self::assertSame(['position', 'parent', 'type', 'name', 'keyname', 'optionLanguages', 'isRequired', 'optionHideLabel'], self::inputs(self::fieldPrototype($html, 'code'), 'form[fields][__field__]'));
    self::assertSame(['position', 'parent', 'type', 'name', 'keyname', 'optionMin', 'optionMax', 'optionStep', 'isRequired', 'optionHideLabel'], self::inputs(self::fieldPrototype($html, 'number'), 'form[fields][__field__]'));
    $prototype = self::fieldPrototype($html, 'group');
    self::assertNotNull($prototype->querySelector('[data-content-block-field-children="__field__"]'), 'The place of the children of a new group: its key.');
    self::assertNotNull($prototype->querySelector('[data-content-block-field-add="__field__"]'));
    // Limit raised from 600 000 (18/12/2026): buttons - / + of the numbers and switchers in every prototype; from
    // 650 000 (23/12/2026): the name in the other languages of the interface in every prototype
    self::assertLessThan(700000, \strlen($html), 'The page stays small: one prototype by type, no nesting.');
  }

  /**
   * inputs
   * The names of the inputs of an entry of the tree (not those of its children), below its prefix.
   *
   * @param \Dom\Element $element
   * @param string       $prefix  e.g. form[fields][0]
   *
   * @return list<string>
   */
  private static function inputs(\Dom\Element $element, string $prefix): array
  {
    $names = [];
    foreach ($element->querySelectorAll('input[name], select[name], textarea[name]') as $input)
    {
      if (1 === preg_match('/^'.preg_quote($prefix, '/').'\[([A-Za-z]+)\](\[\])?\z/', (string) $input->getAttribute('name'), $match) && !\in_array($match[1], $names, true))
      {
        $names[] = $match[1];
      }
    }

    return $names;
  }

  /**
   * fieldPrototype
   * The content of the <template> of the prototype of a field type (\Dom\HTMLDocument keeps the content of a template
   * out of the tree).
   *
   * @param string $html
   * @param string $type
   *
   * @return \Dom\Element
   */
  private static function fieldPrototype(string $html, string $type): \Dom\Element
  {
    self::assertSame(1, preg_match('#<template data-content-block-field-prototype="'.preg_quote($type, '#').'">(.*?)</template>#s', $html, $match), "No prototype {$type}.");
    $form = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><form>'.$match[1].'</form>', \LIBXML_NOERROR)->querySelector('form');
    self::assertNotNull($form);

    return $form;
  }

  /**
   * testATreeOfFieldsIsSaved
   * "Two columns" added as the page does (one flat collection: keys, parents by key, positions): a group laid out in
   * a row with two slot groups (fields and blocks), sorted by their positions; a list and its field; what the slots
   * accept; no option "accepts" on the other fields. Then a field moved into the group and a field removed.
   *
   * @return void
   */
  public function testATreeOfFieldsIsSaved(): void
  {
    $this->login('root');
    $response = $this->createComponent('Two columns', [
      'nRow' => ['position' => '0', 'parent' => '', 'name' => 'Container', 'keyname' => 'groupContainer', 'type' => 'group', 'optionDirection' => 'row'],
      // Submitted before the left column: sorted by its position
      'nRight' => ['position' => '1', 'parent' => 'nRow', 'name' => 'Right', 'keyname' => 'colonneDroite', 'type' => 'group', 'optionSlot' => '1', 'optionAcceptsComponents][' => 'text', 'optionAcceptsLibraries' => '1'],
      'nLeft' => ['position' => '0', 'parent' => 'nRow', 'name' => 'Left', 'keyname' => 'colonneGauche', 'type' => 'group', 'optionSlot' => '1', 'optionAcceptsCategories][' => 'text', 'optionAcceptsLayout' => '1'],
      'nTitle' => ['position' => '0', 'parent' => 'nLeft', 'name' => 'Title', 'keyname' => 'heading', 'type' => 'title', 'optionTags][0' => 'h3', 'optionTags][1' => 'h2'],
      'nList' => ['position' => '1', 'parent' => '', 'name' => 'Items', 'keyname' => 'items', 'type' => 'list', 'optionMax' => '3'],
      'nItem' => ['position' => '0', 'parent' => 'nList', 'name' => 'Item', 'keyname' => 'item', 'type' => 'text'],
      'nAlone' => ['position' => '2', 'parent' => '', 'name' => 'Alone', 'keyname' => 'alone', 'type' => 'text', 'optionHideLabel' => '1'],
      'nCode' => ['position' => '3', 'parent' => '', 'name' => 'Code', 'keyname' => 'code', 'type' => 'code', 'optionLanguages][0' => 'yaml', 'optionLanguages][1' => 'php'],
    ]);
    self::assertSame(302, $response->getStatusCode(), $this->errors($response));

    $component = $this->doctrine()->getRepository(EditorComponent::class)->findOneBy(['name' => 'Two columns']);
    self::assertInstanceOf(EditorComponent::class, $component);
    self::assertCount(8, $component->getFields(), 'Every field of the tree is in the component.');
    $root = $component->getRootFields();
    self::assertSame(['groupContainer', 'items', 'alone', 'code'], array_map(static fn (EditorComponentTypeInterface $field): ?string => $field->getKeyname(), $root));
    self::assertSame(['languages' => ['php', 'yaml']], $root[3]->getOptions(), 'The languages of a code, in the order of the list.');
    self::assertSame(['item'], self::keynames($root[1]), 'The children of a new list.');
    self::assertSame(['max' => 3], $root[1]->getOptions());
    self::assertSame([FieldFormContext::OPTION_HIDE_LABEL => true], $root[2]->getOptions(), 'A hidden label; a label shown is not stored.');
    self::assertSame([GroupType::OPTION_DIRECTION => GroupType::DIRECTION_ROW], $root[0]->getOptions());
    self::assertSame(['colonneGauche', 'colonneDroite'], self::keynames($root[0]));
    $left = self::child($root[0], 'colonneGauche');
    self::assertSame(['heading'], self::keynames($left), 'The children of a new group.');
    $heading = self::child($left, 'heading');
    self::assertSame(['tags' => ['h2', 'h3']], $heading->getOptions(), 'The settings of a title only; its tags in the order of the configuration.');
    self::assertSame('title', $heading->getType());
    self::assertTrue($component->isLayout());
    self::assertSame([
      'colonneGauche' => ['label' => 'Left', 'accepts' => ['categories' => ['text'], 'components' => [], 'layout' => true, 'libraries' => false]],
      'colonneDroite' => ['label' => 'Right', 'accepts' => ['categories' => [], 'components' => ['text'], 'layout' => false, 'libraries' => true]],
    ], $component->getSlots());

    // The edit form saved with "alone" moved into the right column and "item" removed
    $ids = ['alone' => (string) $root[2]->getId(), 'right' => (string) self::child($root[0], 'colonneDroite')->getId(), 'item' => (string) self::child($root[1], 'item')->getId()];
    $url = "/austral-admin/content-block/editor/{$component->getId()}/edit";
    $form = self::html($this->request('GET', $url))->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    $values = self::formValues($form);
    $prefixes = [];
    foreach ($form->querySelectorAll('input[name^="form[fields]"][name$="[keyname]"]') as $input)
    {
      $prefixes[(string) $input->getAttribute('value')] = substr((string) $input->getAttribute('name'), 0, -\strlen('[keyname]'));
    }
    $values = array_values(array_filter($values, static fn (array $value): bool => !str_starts_with($value[0], $prefixes['item'].'[')));
    foreach ($values as $index => [$name])
    {
      if ($prefixes['alone'].'[parent]' === $name)
      {
        $values[$index][1] = $ids['right'];
      }
    }
    $values[] = ['_save', ''];
    $saved = $this->request('POST', $url, self::parameters($values));
    self::assertSame(302, $saved->getStatusCode(), $this->errors($saved));
    $this->doctrine()->clear();
    $alone = $this->doctrine()->find(EditorComponentType::class, $ids['alone']);
    self::assertInstanceOf(EditorComponentType::class, $alone, 'An existing field keeps its id.');
    self::assertSame($ids['right'], $alone->getParent()?->getId(), 'Moved into the right column.');
    self::assertNull($this->doctrine()->find(EditorComponentType::class, $ids['item']), 'Not submitted: removed.');
  }

  /**
   * testTheAllowedContentOfAContainer
   * The categories accepted chosen in a multiple select (as the slots); "Accepts blocks": no stores accepts.blocks
   * false (a container without blocks), yes removes it.
   *
   * @return void
   */
  public function testTheAllowedContentOfAContainer(): void
  {
    $this->login('root');
    $form = self::html($this->request('GET', '/austral-admin/content-block/editor/new'))->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    $categories = $form->querySelector('select[name="form[acceptsCategories][]"]');
    self::assertNotNull($categories, 'A select of the categories, not a text input.');
    self::assertTrue($categories->hasAttribute('multiple'));
    self::assertNotNull($categories->querySelector('option[value="text"]'));
    self::assertNotNull($form->querySelector('input[type="radio"][name="form[acceptsBlocks]"][value="0"][data-toggle]'), 'The switch shows or hides the other inputs.');
    self::assertSame(EditorComponentAdmin::ACCEPTS_BLOCKS_TOGGLE, $categories->closest('[data-toggle-element]')?->getAttribute('data-toggle-element'));

    $response = $this->createComponent('Hero', [], ['form[isContainer]' => '1', 'form[acceptsBlocks]' => '0', 'form[acceptsCategories][]' => 'text']);
    self::assertSame(302, $response->getStatusCode(), $this->errors($response));
    $hero = $this->doctrine()->getRepository(EditorComponent::class)->findOneBy(['name' => 'Hero']);
    self::assertInstanceOf(EditorComponent::class, $hero);
    self::assertFalse($hero->getAccepts()['blocks'] ?? null);
    self::assertSame(['text'], $hero->getAccepts()['categories'] ?? null);

    $edit = "/austral-admin/content-block/editor/{$hero->getId()}/edit";
    $form = self::html($this->request('GET', $edit))->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    self::assertNotNull($form->querySelector('input[name="form[acceptsBlocks]"][value="0"][checked]'));
    $values = array_map(static fn (array $value): array => 'form[acceptsBlocks]' === $value[0] ? [$value[0], '1'] : $value, self::formValues($form));
    $values[] = ['_save', ''];
    $response = $this->request('POST', $edit, self::parameters($values));
    self::assertSame(302, $response->getStatusCode(), $this->errors($response));
    $this->doctrine()->clear();
    $hero = $this->doctrine()->find(EditorComponent::class, $hero->getId());
    self::assertInstanceOf(EditorComponent::class, $hero);
    self::assertArrayNotHasKey('blocks', $hero->getAccepts(), 'Receives blocks: not stored.');
    self::assertSame(['text'], $hero->getAccepts()['categories'] ?? null);
  }

  /**
   * testTheTextsAreSavedInTheOtherLanguages
   * The name of the component, the labels of its variants, the name of a field and the labels of its choices in the
   * other languages of the interface (en, fr: fr): stored in the column translations, shown again by the edit form. A
   * choice without label or with a value that is not one of the choices is left out.
   *
   * @return void
   */
  public function testTheTextsAreSavedInTheOtherLanguages(): void
  {
    $this->login('root');
    $response = $this->createComponent('Align', [
      'nAlign' => ['position' => '0', 'parent' => '', 'name' => 'Alignment', 'name_fr' => 'Alignement', 'keyname' => 'align', 'type' => 'choice', 'optionChoices' => "left: Left\nright: Right", 'optionChoices_fr' => "left: Gauche\nright\nunknown: Inconnu"],
    ], [
      'form[name_fr]' => 'Alignement du texte',
      'form[variants][0][position]' => '0',
      'form[variants][0][keyname]' => 'wide',
      'form[variants][0][label]' => 'Wide',
      'form[variants][0][label_fr]' => 'Large',
      'form[variants][1][position]' => '1',
      'form[variants][1][keyname]' => 'small',
      'form[variants][1][label]' => 'Small',
    ]);
    self::assertSame(302, $response->getStatusCode(), $this->errors($response));

    $component = $this->doctrine()->getRepository(EditorComponent::class)->findOneBy(['name' => 'Align']);
    self::assertInstanceOf(EditorComponent::class, $component);
    self::assertSame(['fr' => ['name' => 'Alignement du texte', 'variants' => ['wide' => 'Large']]], $component->getTranslations());
    $field = $component->getRootFields()[0];
    self::assertSame(['fr' => ['name' => 'Alignement', 'choices' => ['left' => 'Gauche']]], $field->getTranslations());

    $form = self::html($this->request('GET', "/austral-admin/content-block/editor/{$component->getId()}/edit"))->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    self::assertSame('Alignement du texte', $form->querySelector('input[name="form[name_fr]"]')?->getAttribute('value'));
    self::assertSame('Large', $form->querySelector('input[name="form[variants][0][label_fr]"]')?->getAttribute('value'));
    self::assertSame('Alignement', $form->querySelector('input[name$="[name_fr]"][name^="form[fields]"]')?->getAttribute('value'));
    self::assertSame('left: Gauche', trim((string) $form->querySelector('textarea[name$="[optionChoices_fr]"][name^="form[fields]"]')?->textContent));
  }

  /**
   * testTheDescriptionOfAComponent
   * The description of the component (textarea) and its translation in the other languages of the interface (en, fr:
   * fr, in the column translations): saved, shown again by the edit form, at most 500 characters in each language.
   *
   * @return void
   */
  public function testTheDescriptionOfAComponent(): void
  {
    $this->login('root');
    $form = self::html($this->request('GET', '/austral-admin/content-block/editor/new'))->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    self::assertNotNull($form->querySelector('textarea[name="form[description]"]'));
    self::assertNotNull($form->querySelector('textarea[name="form[description_fr]"]'));

    $response = $this->createComponent('Quote', [], [
      'form[description]' => "  A quotation and its author, for the pages of the articles.\n",
      'form[description_fr]' => 'Une citation et son auteur, pour les pages des articles.',
    ]);
    self::assertSame(302, $response->getStatusCode(), $this->errors($response));

    $component = $this->doctrine()->getRepository(EditorComponent::class)->findOneBy(['name' => 'Quote']);
    self::assertInstanceOf(EditorComponent::class, $component);
    self::assertSame('A quotation and its author, for the pages of the articles.', $component->getDescription(), 'Trimmed.');
    self::assertSame(['fr' => ['description' => 'Une citation et son auteur, pour les pages des articles.']], $component->getTranslations());
    $form = self::html($this->request('GET', "/austral-admin/content-block/editor/{$component->getId()}/edit"))->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    self::assertSame('A quotation and its author, for the pages of the articles.', trim((string) $form->querySelector('textarea[name="form[description]"]')?->textContent));
    self::assertSame('Une citation et son auteur, pour les pages des articles.', trim((string) $form->querySelector('textarea[name="form[description_fr]"]')?->textContent));

    foreach (['form[description]', 'form[description_fr]'] as $input)
    {
      $refused = $this->createComponent('Too long', [], [$input => str_repeat('d', EditorComponentInterface::DESCRIPTION_MAX_LENGTH + 1)]);
      self::assertSame(422, $refused->getStatusCode(), $input);
      self::assertNotSame('', $this->errors($refused), $input);
    }
    self::assertNull($this->doctrine()->getRepository(EditorComponent::class)->findOneBy(['name' => 'Too long']));
  }

  /**
   * testTheTreeIsValidated
   * A parent that is not a group or a list of the collection, a cycle, a tree too deep: refused.
   *
   * @return void
   */
  public function testTheTreeIsValidated(): void
  {
    $this->login('root');
    $response = $this->createComponent('Under a title', [
      'nA' => ['position' => '0', 'parent' => '', 'name' => 'A', 'keyname' => 'heading', 'type' => 'title'],
      'nB' => ['position' => '0', 'parent' => 'nA', 'name' => 'B', 'keyname' => 'below', 'type' => 'text'],
      'nC' => ['position' => '1', 'parent' => 'unknown', 'name' => 'C', 'keyname' => 'lost', 'type' => 'text'],
    ]);
    self::assertSame(422, $response->getStatusCode());
    self::assertStringContainsString('The field &quot;below&quot; is placed in a field that is not a group nor a list', (string) $response->getContent());
    self::assertStringContainsString('The field &quot;lost&quot; is placed in a field that is not a group nor a list', (string) $response->getContent());

    $response = $this->createComponent('Cycle', [
      'nA' => ['position' => '0', 'parent' => 'nB', 'name' => 'A', 'keyname' => 'a', 'type' => 'group'],
      'nB' => ['position' => '0', 'parent' => 'nA', 'name' => 'B', 'keyname' => 'b', 'type' => 'group'],
    ]);
    self::assertSame(422, $response->getStatusCode());
    self::assertStringContainsString('is placed in a field that is not a group nor a list', (string) $response->getContent());

    $response = $this->createComponent('Too deep', [
      'n1' => ['position' => '0', 'parent' => '', 'name' => 'L1', 'keyname' => 'l1', 'type' => 'group'],
      'n2' => ['position' => '0', 'parent' => 'n1', 'name' => 'L2', 'keyname' => 'l2', 'type' => 'group'],
      'n3' => ['position' => '0', 'parent' => 'n2', 'name' => 'L3', 'keyname' => 'l3', 'type' => 'group'],
      'n4' => ['position' => '0', 'parent' => 'n3', 'name' => 'L4', 'keyname' => 'l4', 'type' => 'text'],
    ]);
    self::assertSame(422, $response->getStatusCode());
    self::assertStringContainsString('The field &quot;l4&quot; is too deep', (string) $response->getContent());
    foreach (['Under a title', 'Cycle', 'Too deep'] as $name)
    {
      self::assertNull($this->doctrine()->getRepository(EditorComponent::class)->findOneBy(['name' => $name]));
    }
  }

  /**
   * testTheSlotsAreValidated
   * The keyname of a slot is unique in the component; a group in a list cannot receive blocks.
   *
   * @return void
   */
  public function testTheSlotsAreValidated(): void
  {
    $this->login('root');
    $response = $this->createComponent('Twice', [
      'nA' => ['position' => '0', 'parent' => '', 'name' => 'A', 'keyname' => 'main', 'type' => 'group', 'optionSlot' => '1'],
      'nB' => ['position' => '1', 'parent' => '', 'name' => 'B', 'keyname' => 'box', 'type' => 'group'],
      'nC' => ['position' => '0', 'parent' => 'nB', 'name' => 'C', 'keyname' => 'main', 'type' => 'group', 'optionSlot' => '1'],
    ]);
    self::assertSame(422, $response->getStatusCode());
    self::assertStringContainsString('Two groups that can receive blocks have the keyname &quot;main&quot;', (string) $response->getContent());

    $response = $this->createComponent('In a list', [
      'nA' => ['position' => '0', 'parent' => '', 'name' => 'Items', 'keyname' => 'items', 'type' => 'list'],
      'nB' => ['position' => '0', 'parent' => 'nA', 'name' => 'Item', 'keyname' => 'item', 'type' => 'group', 'optionSlot' => '1'],
    ]);
    self::assertSame(422, $response->getStatusCode());
    self::assertStringContainsString('The group &quot;item&quot; is in a list', (string) $response->getContent());
    self::assertNull($this->doctrine()->getRepository(EditorComponent::class)->findOneBy(['name' => 'In a list']));
  }

  /**
   * keynames
   * The keynames of the children of a field, by position.
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return list<string|null>
   */
  private static function keynames(EditorComponentTypeInterface $field): array
  {
    $children = array_values($field->getChildren()->toArray());
    usort($children, static fn (EditorComponentTypeInterface $a, EditorComponentTypeInterface $b): int => $a->getPosition() <=> $b->getPosition());

    return array_map(static fn (EditorComponentTypeInterface $child): ?string => $child->getKeyname(), $children);
  }

  /**
   * child
   * The child of a field by its keyname.
   *
   * @param EditorComponentTypeInterface $field
   * @param string                       $keyname
   *
   * @return EditorComponentTypeInterface
   */
  private static function child(EditorComponentTypeInterface $field, string $keyname): EditorComponentTypeInterface
  {
    $child = $field->getChildren()->filter(static fn (EditorComponentTypeInterface $child): bool => $keyname === $child->getKeyname())->first();
    self::assertInstanceOf(EditorComponentTypeInterface::class, $child, "No child {$keyname}.");

    return $child;
  }

  /**
   * createComponent
   * POST the form of a new EditorComponent with fields, as the panel of the field types adds them.
   *
   * @param string                               $name
   * @param array<string, array<string, string>> $fields the inputs by path of the field below form[fields] ("nA][children][nB")
   * @param array<string, string>                $inputs other inputs of the form, by name
   *
   * @return Response
   */
  private function createComponent(string $name, array $fields, array $inputs = []): Response
  {
    $url = '/austral-admin/content-block/editor/new';
    $form = self::html($this->request('GET', $url))->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    $values = [];
    foreach (self::formValues($form) as [$input, $value])
    {
      $values[] = [$input, match ($input)
      {
        'form[name]' => $name,
        'form[category]' => 'layout',
        default => $inputs[$input] ?? $value,
      }];
      unset($inputs[$input]);
    }
    foreach ($inputs as $input => $value)
    {
      $values[] = [$input, $value];
    }
    foreach ($fields as $path => $inputs)
    {
      foreach ($inputs as $input => $value)
      {
        $values[] = ["form[fields][{$path}][{$input}]", $value];
      }
    }
    $values[] = ['_save', ''];

    return $this->request('POST', $url, self::parameters($values));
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
    foreach (self::html($response)->querySelectorAll('[id$="_errors"], .error-content') as $error)
    {
      $errors[] = trim((string) $error->textContent);
    }

    return implode(' | ', $errors);
  }

  /**
   * preview
   * The response of the preview of the root block, for the user "root", with the build of the site of the fixtures
   * (tests/Fixtures/Admin/build/site/entrypoints.json).
   *
   * @param list<string> $entries
   * @param bool         $scripts
   *
   * @return Response
   */
  private function preview(array $entries, bool $scripts): Response
  {
    $container = static::getContainer();
    $user = $this->doctrine()->getRepository(User::class)->findOneBy(['username' => 'root']);
    self::assertInstanceOf(User::class, $user);
    $tokenStorage = $container->get('security.token_storage');
    self::assertInstanceOf(TokenStorageInterface::class, $tokenStorage);
    $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
    $services = [];
    foreach (['entityManager' => 'doctrine.orm.entity_manager', 'componentLoader' => ComponentLoader::class, 'renderer' => ContentBlockRenderer::class, 'contextFactory' => RenderContextFactory::class, 'linkResolver' => LinkPlaceholderResolver::class, 'modules' => ModuleRegistry::class, 'moduleAccess' => ModuleAccess::class, 'twig' => 'twig', 'ownerClassResolver' => OwnerClassResolver::class] as $name => $id)
    {
      $services[$name] = $container->get($id);
    }
    $admin = new ContentBlockPreviewAdmin(...$services, build: new BuildExtension(\dirname(__DIR__, 3).'/Fixtures/Admin/build/site/entrypoints.json'), previewEntries: $entries, previewScripts: $scripts);
    $registry = $services['modules'];
    self::assertInstanceOf(ModuleRegistry::class, $registry);
    $definition = $registry->get('content-block-preview');
    $factory = $container->get(ModuleFactory::class);
    self::assertInstanceOf(ModuleFactory::class, $factory);
    $event = new PageAdminEvent($factory->create($definition), Request::create('/austral-admin/content-block-preview', 'GET', ['block' => $this->ids['root']]), 'index');
    $admin->preview($event);
    $response = $event->getResponse();
    self::assertInstanceOf(Response::class, $response);

    return $response;
  }
}
