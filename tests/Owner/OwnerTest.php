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

namespace Austral\ContentBlockBundle\Tests\Owner;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Listener\DoctrineListener;
use Austral\ContentBlockBundle\Owner\OwnerResolver;
use Austral\ContentBlockBundle\Tests\Fixtures\EngineKit;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Article;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ArticleTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Product;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ProductTranslate;
use Austral\Contracts\Translate\TranslateMasterInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The three owners of blocks: a classic entity (Page), the translations of a master that is not an owner
 * (Article), a master and its translations both owners (Product). The blocks are attached to the exact entity.
 */
#[CoversClass(OwnerResolver::class)]
#[CoversClass(DoctrineListener::class)]
final class OwnerTest extends TestCase
{
  /**
   * Templates of the test.
   */
  private const array TEMPLATES = [
    'content-block/section.html.twig' => '<section>{{ content }}</section>',
    'content-block/text.html.twig' => '<p>{{ values.title }}</p>',
  ];

  /**
   * @var EngineKit
   */
  private EngineKit $engine;

  /**
   * @var EditorComponent
   */
  private EditorComponent $section;

  /**
   * @var EditorComponent
   */
  private EditorComponent $text;

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->engine = new EngineKit(self::TEMPLATES, foreignKeys: true);
    $this->section = $this->engine->kit->editorComponent('section', true);
    $this->text = $this->engine->kit->editorComponent('text');
    $this->engine->kit->field($this->text, 'title', 'text');
  }

  /**
   * testAClassicEntity
   *
   * @return void
   */
  public function testAClassicEntity(): void
  {
    $page = new Page();
    $this->engine->kit->doctrine->persist($page);
    $this->text($page, 'Page');
    $this->text($page, 'Footer', 'footer');
    $page = $this->reload($page);

    self::assertSame([$page], new OwnerResolver()->candidates($page));
    self::assertStringContainsString('<p>Page</p>', $this->engine->renderer->renderObject($page));
    self::assertStringContainsString('<p>Footer</p>', $this->engine->renderer->renderObject($page, 'footer'));
    self::assertSame('', $this->engine->renderer->renderObject($page, 'aside'), 'An empty area.');
    self::assertSame([], new OwnerResolver()->candidates(new \stdClass()));
    self::assertSame('', $this->engine->renderer->renderObject(new \stdClass()), 'Not an owner.');
  }

  /**
   * testTheTranslationsOfAMasterThatIsNotAnOwner
   * The blocks of the current translation, or of the referent one when the current one does not exist (yet).
   *
   * @return void
   */
  public function testTheTranslationsOfAMasterThatIsNotAnOwner(): void
  {
    $article = $this->master(new Article(), ['fr' => 'Article FR', 'en' => 'Article EN']);
    $resolver = new OwnerResolver();

    $article = $this->reload($article);
    $candidates = $resolver->candidates($article);
    self::assertCount(1, $candidates, 'The master is not an owner.');
    self::assertInstanceOf(ArticleTranslate::class, $candidates[0]);
    self::assertSame('fr', $candidates[0]->getLanguage(), 'No current language: the referent translation.');
    self::assertStringContainsString('<p>Article FR</p>', $this->engine->renderer->renderObject($article));

    $article->setCurrentLanguage('en');
    self::assertStringContainsString('<p>Article EN</p>', $this->engine->renderer->renderObject($article));

    $article->setCurrentLanguage('de');
    $candidates = $resolver->candidates($article);
    self::assertSame('fr', $candidates[0] instanceof ArticleTranslate ? $candidates[0]->getLanguage() : null, 'A translation not created yet (isCreate): the referent one.');
    self::assertStringContainsString('<p>Article FR</p>', $this->engine->renderer->renderObject($article));

    // A translation passed directly is used as is
    $english = $article->getTranslateByLanguage('en');
    self::assertInstanceOf(ArticleTranslate::class, $english);
    self::assertSame([$english], $resolver->candidates($english));
    self::assertStringContainsString('<p>Article EN</p>', $this->engine->renderer->renderObject($english));
  }

  /**
   * testAMasterAndItsTranslationsAreOwners
   * The object passed (the master) wins when it has blocks in the area, its translation otherwise.
   *
   * @return void
   */
  public function testAMasterAndItsTranslationsAreOwners(): void
  {
    $product = $this->master(new Product(), ['fr' => 'Product FR', 'en' => 'Product EN']);
    $this->text($product, 'Shared', 'shared');
    $product = $this->reload($product);
    $product->setCurrentLanguage('en');

    $candidates = new OwnerResolver()->candidates($product);
    self::assertCount(2, $candidates);
    self::assertSame($product, $candidates[0], 'The master first.');
    self::assertInstanceOf(ProductTranslate::class, $candidates[1]);
    self::assertStringContainsString('<p>Shared</p>', $this->engine->renderer->renderObject($product, 'shared'), 'Only the master has this area.');
    self::assertStringContainsString('<p>Product EN</p>', $this->engine->renderer->renderObject($product), 'The master has no block in this area: its translation.');

    $this->engine->kit->queries->reset();
    $this->engine->renderer->renderObject($product);
    self::assertCount(2, $this->engine->kit->queries->selects(), 'The master and its translation in the same two queries.');

    $this->text($product, 'Master', 'master');
    $product = $this->reload($product);
    $product->setCurrentLanguage('en');
    $html = $this->engine->renderer->renderObject($product);
    self::assertStringContainsString('<p>Master</p>', $html, 'Both carry the area: the master wins.');
    self::assertStringNotContainsString('Product EN', $html, 'The blocks are never merged.');
  }

  /**
   * testTheBlocksOfADeletedMasterAndOfItsTranslations
   * The translations are deleted by the database (ON DELETE CASCADE): their blocks are deleted by the listener.
   *
   * @return void
   */
  public function testTheBlocksOfADeletedMasterAndOfItsTranslations(): void
  {
    $kit = $this->engine->kit;
    $article = $this->master(new Article(), ['fr' => 'Article FR', 'en' => 'Article EN']);
    $product = $this->master(new Product(), ['fr' => 'Product FR']);
    $this->text($product, 'Shared', 'shared');
    $page = new Page();
    $kit->doctrine->persist($page);
    $this->text($page, 'Kept');
    self::assertSame(10, $kit->count('austral_content_block_component'));

    $kit->doctrine->remove($this->reload($article));
    $kit->save();
    self::assertSame(0, $kit->count('test_article_translate'), 'Deleted by the database.');
    self::assertSame(6, $kit->count('austral_content_block_component'), 'The blocks of the 2 translations.');

    $kit->doctrine->remove($this->reload($product));
    $kit->save();
    self::assertSame(2, $kit->count('austral_content_block_component'), 'The blocks of the master and of its translation.');
    self::assertSame(['Page'], $kit->connection->fetchFirstColumn('SELECT DISTINCT object_classname FROM austral_content_block_component'));
    self::assertSame(1, $kit->count('austral_content_block_component_value'), 'The values of the deleted blocks too.');

    $listener = new DoctrineListener();
    $listener->reset();
    self::assertSame([], new \ReflectionProperty(DoctrineListener::class, 'pendingTranslations')->getValue($listener));
  }

  /**
   * master
   * A master with a translation by language (the first is the referent one), each with a text block.
   *
   * @template M of TranslateMasterInterface
   *
   * @param M                     $master
   * @param array<string, string> $texts  text of the block by language
   *
   * @return M
   */
  private function master(TranslateMasterInterface $master, array $texts): TranslateMasterInterface
  {
    $this->engine->kit->doctrine->persist($master);
    $referent = true;
    foreach ($texts as $language => $text)
    {
      $translate = $master->createNewTranslateByLanguage();
      $translate->setLanguage($language);
      $translate->setIsReferent($referent);
      $referent = false;
      $master->addTranslateByLanguage($translate);
      $this->engine->kit->doctrine->persist($translate);
      self::assertInstanceOf(ComponentsInterface::class, $translate);
      $this->text($translate, $text);
    }
    $this->engine->kit->doctrine->flush();

    return $master;
  }

  /**
   * text
   * A container with a text block in an area of the owner.
   *
   * @param ComponentsInterface $owner
   * @param string              $text
   * @param string              $area
   *
   * @return void
   */
  private function text(ComponentsInterface $owner, string $text, string $area = 'master'): void
  {
    $kit = $this->engine->kit;
    $section = $kit->doctrine->find(EditorComponent::class, $this->section->getId()) ?? $this->section;
    $textComponent = $kit->doctrine->find(EditorComponent::class, $this->text->getId()) ?? $this->text;
    $container = $kit->component($owner, $section, $area);
    $block = new Component();
    $block->setEditorComponent($textComponent);
    $owner->addComponent($area, $block);
    $container->addChild($block);
    $kit->doctrine->persist($block);
    $field = $textComponent->getFields()->first();
    self::assertNotFalse($field);
    $kit->value($block, $kit->doctrine->find($field::class, $field->getId()) ?? $field, $text);
    $kit->doctrine->flush();
  }

  /**
   * reload
   * The entity read again from the database (no translation in creation).
   *
   * @template E of object
   *
   * @param E $entity
   *
   * @return E
   */
  private function reload(object $entity): object
  {
    $this->engine->kit->doctrine->flush();
    $this->engine->kit->doctrine->clear();
    \assert(method_exists($entity, 'getId'));
    $reloaded = $this->engine->kit->doctrine->find($entity::class, $entity->getId());
    self::assertInstanceOf($entity::class, $reloaded);

    return $reloaded;
  }
}
