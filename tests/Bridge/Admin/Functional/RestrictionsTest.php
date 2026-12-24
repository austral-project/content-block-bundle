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

use Austral\AdminBundle\Configuration\ConfigurationCheck;
use Austral\AdminBundle\Event\ConfigurationCheckEvent;
use Austral\ContentBlockBundle\Area\AreaRegistry;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorStateFactory;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorValidator;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockEditorType;
use Austral\ContentBlockBundle\Bridge\Admin\Listener\AreasCheckListener;
use Austral\ContentBlockBundle\Bridge\Admin\Restriction\RestrictionChoices;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\WebPage;
use Austral\ContentBlockBundle\Tests\Fixtures\ArrayLogger;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpFoundation\Request;

/**
 * The restrictions of the components ("where this component can be placed"): selects of the owner classes, of the
 * objects and the areas of the owner class (also loaded again by the module of the choices), of the containers; the
 * areas declared by austral_content_block.areas (AdminKernel: WebPage, sidebar and hero), checked by the editors and on the
 * configuration page.
 */
#[CoversClass(RestrictionChoices::class)]
#[CoversClass(AreasCheckListener::class)]
final class RestrictionsTest extends AdminTestCase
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
    $home = new WebPage('Home');
    $contact = new WebPage('Contact');
    $this->doctrine()->persist($home);
    $this->doctrine()->persist($contact);
    $section = $this->editorComponent('section', true);
    $text = $this->editorComponent('text', false, ['title' => 'title']);
    $this->component($home, $section);
    $this->save();
    $this->ids = ['home' => $home->getId(), 'contact' => $contact->getId(), 'section' => (string) $section->getId(), 'text' => (string) $text->getId()];
  }

  /**
   * testTheChoices
   * The owner classes (entities that implement ComponentsInterface), their objects, their areas ("master" first, then
   * the configuration; all the areas for "all"), the containers.
   *
   * @return void
   */
  public function testTheChoices(): void
  {
    $choices = static::getContainer()->get(RestrictionChoices::class);
    self::assertInstanceOf(RestrictionChoices::class, $choices);

    self::assertArrayHasKey('WebPage', $choices->owners());
    self::assertSame('WebPage', $choices->owners()['WebPage']);
    self::assertSame(['Contact' => $this->ids['contact'], 'Home' => $this->ids['home']], $choices->objects('WebPage'), 'By label.');
    self::assertSame([], $choices->objects('all'));
    self::assertSame([], $choices->objects('Unknown'));
    self::assertSame(['master' => 'master', 'sidebar' => 'sidebar', 'hero' => 'hero', 'banner' => 'banner'], $choices->areas('WebPage'));
    self::assertSame(['master' => 'master'], $choices->areas('Library'), 'Not in the configuration: "master" only.');
    self::assertSame(['master' => 'master', 'sidebar' => 'sidebar', 'hero' => 'hero', 'banner' => 'banner'], $choices->areas('all'));
    self::assertSame(['Section (section)' => 'section'], $choices->containers());
  }

  /**
   * testTheModuleOfTheChoices
   * The objects or the areas of an owner class in JSON, "all" first; for the users who edit the components or the
   * libraries only.
   *
   * @return void
   */
  public function testTheModuleOfTheChoices(): void
  {
    $this->login('root');
    $response = $this->request('GET', '/austral-admin/content-block-restriction-choices?kind=ids&owner=WebPage');
    self::assertSame(200, $response->getStatusCode());
    self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    self::assertSame([['value' => 'all', 'label' => 'All'], ['value' => $this->ids['contact'], 'label' => 'Contact'], ['value' => $this->ids['home'], 'label' => 'Home']], json_decode((string) $response->getContent(), true));

    $areas = json_decode((string) $this->request('GET', '/austral-admin/content-block-restriction-choices?kind=areas&owner=WebPage')->getContent(), true);
    self::assertSame(['all', 'master', 'sidebar', 'hero', 'banner'], array_column($areas, 'value'));
    self::assertSame(404, $this->request('GET', '/austral-admin/content-block-restriction-choices?kind=unknown&owner=WebPage')->getStatusCode());

    $this->user('pager', 'admin', ['ROLE_PAGES', 'ROLE_CONTENT_BLOCK_RESTRICTION_CHOICES']);
    $this->doctrine()->flush();
    $this->login('pager');
    self::assertSame(403, $this->request('GET', '/austral-admin/content-block-restriction-choices?kind=ids&owner=WebPage')->getStatusCode(), 'Without the right to edit the components or the libraries.');
  }

  /**
   * testTheRestrictionsOfAComponent
   * Selects of form-bundle; the objects and the areas of the owner class of the restriction, loaded again from the
   * module of the choices when the owner class changes (source of the select); a value of another owner class is
   * refused.
   *
   * @return void
   */
  public function testTheRestrictionsOfAComponent(): void
  {
    $text = $this->doctrine()->find(EditorComponent::class, $this->ids['text']);
    self::assertInstanceOf(EditorComponent::class, $text);
    $text->setRestrictions([['value' => "WebPage:{$this->ids['home']}", 'condition' => 'include', 'area' => 'sidebar', 'container' => 'section']]);
    $this->doctrine()->flush();
    $this->login('root');
    $url = "/austral-admin/content-block/editor/{$this->ids['text']}/edit";

    $form = self::html($this->request('GET', $url))->querySelector('form#austral-admin-form');
    self::assertNotNull($form);
    $prefix = 'form[restrictions][0]';
    foreach (['owner' => 'WebPage', 'ownerId' => $this->ids['home'], 'area' => 'sidebar', 'container' => 'section'] as $field => $value)
    {
      $select = $form->querySelector("select[name=\"{$prefix}[{$field}]\"]");
      self::assertNotNull($select, $field);
      self::assertSame($value, $select->querySelector('option[selected]')?->getAttribute('value'), $field);
      self::assertSame('all', $select->querySelector('option')?->getAttribute('value'), "{$field}: \"all\" first.");
    }
    $ids = array_map(static fn (\Dom\Element $option): string => (string) $option->getAttribute('value'), iterator_to_array($form->querySelectorAll("select[name=\"{$prefix}[ownerId]\"] option")));
    self::assertSame(['all', $this->ids['contact'], $this->ids['home']], $ids, 'The objects of the owner class.');
    $options = json_decode((string) $form->querySelector("select[name=\"{$prefix}[area]\"]")?->getAttribute('data-select-options'), true);
    self::assertIsArray($options);
    self::assertSame('owner', $options['source']['from']);
    self::assertSame('/austral-admin/content-block-restriction-choices?kind=areas&owner={value}', $options['source']['url'], 'Loaded again when the owner class changes.');

    $values = self::formValues($form);
    $save = function (array $changes) use ($values, $prefix, $url): int {
      foreach ($values as $index => [$name])
      {
        foreach ($changes as $field => $value)
        {
          if ("{$prefix}[{$field}]" === $name)
          {
            $values[$index][1] = $value;
          }
        }
      }
      $values[] = ['_save', ''];

      return $this->request('POST', $url, self::parameters($values))->getStatusCode();
    };

    self::assertSame(302, $save(['ownerId' => $this->ids['contact'], 'area' => 'master']));
    $this->doctrine()->clear();
    $text = $this->doctrine()->find(EditorComponent::class, $this->ids['text']);
    self::assertInstanceOf(EditorComponent::class, $text);
    self::assertSame([['value' => "WebPage:{$this->ids['contact']}", 'condition' => 'include', 'area' => 'master', 'container' => 'section']], $text->getRestrictions());

    self::assertNotSame(302, $save(['owner' => 'Library', 'ownerId' => $this->ids['contact']]), 'An object of another owner class is refused.');
    self::assertNotSame(302, $save(['area' => 'footer']), 'An area not declared is refused.');
  }

  /**
   * testTheAreaOfAnEditor
   * An area not declared for the owner: an exception in debug, a warning in the logs otherwise (the editor is shown).
   *
   * @return void
   */
  public function testTheAreaOfAnEditor(): void
  {
    // A page without block: the forms of the blocks are not needed
    $page = $this->doctrine()->find(WebPage::class, $this->ids['contact']);
    self::assertInstanceOf(WebPage::class, $page);
    $create = function (bool $debug, string $area, ?ArrayLogger $logger = null) use ($page): void {
      $container = static::getContainer();
      $stateFactory = $container->get(EditorStateFactory::class);
      $validator = $container->get(EditorValidator::class);
      self::assertInstanceOf(EditorStateFactory::class, $stateFactory);
      self::assertInstanceOf(EditorValidator::class, $validator);
      $type = new ContentBlockEditorType($stateFactory, $validator, $container->get('form.factory'), new AreaRegistry(['WebPage' => ['sidebar']]), $debug, $logger);
      Forms::createFormFactoryBuilder()->addType($type)->getFormFactory()->create(ContentBlockEditorType::class, $page, ['area' => $area]);
    };

    $create(true, 'sidebar');
    $create(true, 'master');
    $logger = new ArrayLogger();
    $create(false, 'footer', $logger);
    self::assertStringContainsString('"footer"', implode("\n", $logger->records['warning'] ?? []), 'A warning in the logs.');
    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('The area "footer" of the content blocks of "WebPage" is not declared: add it to "austral_content_block.areas.WebPage".');
    $create(true, 'footer');
  }

  /**
   * testTheAreasOnTheConfigurationPage
   * The areas declared by owner class, and a warning for an area that has blocks but is not declared.
   *
   * @return void
   */
  public function testTheAreasOnTheConfigurationPage(): void
  {
    $page = $this->doctrine()->find(WebPage::class, $this->ids['contact']);
    $section = $this->doctrine()->find(EditorComponent::class, $this->ids['section']);
    self::assertInstanceOf(WebPage::class, $page);
    self::assertInstanceOf(EditorComponent::class, $section);
    $this->component($page, $section)->setArea('footer');
    $this->save();

    $listener = static::getContainer()->get(AreasCheckListener::class);
    self::assertInstanceOf(AreasCheckListener::class, $listener);
    $event = new ConfigurationCheckEvent(new Request());
    $listener->configurationCheck($event);
    $checks = [];
    foreach ($event->getChecksByCategory()[AreasCheckListener::CATEGORY] ?? [] as $check)
    {
      $checks[$check->key] = $check;
    }

    self::assertSame(['master', 'sidebar', 'hero', 'banner'], $checks['areas.WebPage']->value ?? null);
    self::assertSame(ConfigurationCheck::STATUS_WARNING, $checks['undeclared.WebPage.footer']->status ?? null, 'An area with blocks, not declared.');
    self::assertArrayNotHasKey('undeclared.WebPage.master', $checks);
  }
}
