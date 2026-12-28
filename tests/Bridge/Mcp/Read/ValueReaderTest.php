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

use Austral\ContentBlockBundle\Field\Type\ObjectsType;
use Austral\ContentBlockBundle\Field\Type\ObjectType;
use Austral\ContentBlockBundle\Tests\Bridge\Mcp\McpTestCase;
use Austral\ContentBlockBundle\Tests\Fixtures\Admin\Entity\WebPage;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Article;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeGenerator;
use Austral\EntityFileBundle\File\Link\Generator;

/**
 * The values of the blocks in the format of the MCP tools: the objects and the internal links as "<Class>:<id>" (the
 * short classname of their target, null without target), the files by the URL of the file as uploaded, the rows of a
 * group without value.
 */
final class ValueReaderTest extends McpTestCase
{
  public function testTheValuesOfTheTypes(): void
  {
    $article = new Article();
    $other = new Article();
    $this->doctrine()->persist($article);
    $this->doctrine()->persist($other);
    $page = new WebPage('Home');
    $this->doctrine()->persist($page);
    $section = $this->editorComponent('section', true);
    $text = $this->editorComponent('text');
    $this->field($text, 'article', 'object', ['entityClass' => 'Article']);
    $this->field($text, 'anything', 'object');
    $this->field($text, 'page', 'object');
    $this->field($text, 'articles', 'objects', ['entityClass' => 'Article']);
    $this->field($text, 'link', 'button');
    $this->field($text, 'download', 'button');
    $this->field($text, 'doc', 'file');
    $this->field($text, 'body', 'wysiwyg');
    $box = $this->field($text, 'box', 'group');
    $this->field($text, 'heading', 'text', [], $box);
    $block = $this->block($page, $text, $this->block($page, $section));
    $this->value($block, 'article', null)->setDataValue(ObjectType::DATA_OBJECT, $article->getId());
    $this->value($block, 'anything', null)->setDataValue(ObjectType::DATA_OBJECT, "Article:{$other->getId()}");
    $this->value($block, 'page', null)->setDataValue(ObjectType::DATA_OBJECT, "WebPage:{$page->getId()}");
    $this->value($block, 'articles', null)->setDataValue(ObjectsType::DATA_OBJECTS, [$other->getId(), $article->getId()]);
    $this->value($block, 'link', 'Read')->setLinkType('internal')->setLinkEntityKey(WebPage::class."::{$page->getId()}");
    $download = $this->value($block, 'download', 'Get it')->setLinkType('file')->setFile('guide.pdf');
    $doc = $this->value($block, 'doc', null)->setFile('cv.pdf');
    $this->value($block, 'body', '<p><a href="#INTERNAL_LINK_'.WebPage::class.'::'.$page->getId().'#">Home</a> <a href="#INTERNAL_LINK_App\Entity\Unknown::12#">Old</a></p>');
    $this->save();
    static::getContainer()->set(Generator::class, new FakeGenerator());
    $this->mcpLogin('root');

    $values = self::json($this->call('pages_blocks_get', ['id' => $page->getId()]))['blocks'][0]['blocks'][0]['values'];

    self::assertSame("Article:{$article->getId()}", $values['article'], 'The id of a field with a class: with its class.');
    self::assertSame("Article:{$other->getId()}", $values['anything']);
    self::assertNull($values['page'], 'A class that is not a target of the objects (WebPage: object false): null, never its class.');
    self::assertSame(["Article:{$other->getId()}", "Article:{$article->getId()}"], $values['articles'], 'In their order.');
    self::assertSame('internal', $values['link']['linkType']);
    self::assertSame("WebPage:{$page->getId()}", $values['link']['linkEntityKey'], 'The short key of the target, from a key stored with the namespace.');
    self::assertNull($values['link']['file']);
    self::assertSame(['url' => "https://www.austral.test/download/{$download->getId()}/guide.pdf"], $values['download']['file']);
    self::assertSame(['url' => "https://www.austral.test/download/{$doc->getId()}/cv.pdf"], $values['doc'], 'The file as uploaded.');
    self::assertSame('<p><a href="#INTERNAL_LINK_WebPage:'.$page->getId().'#">Home</a> <a href="#INTERNAL_LINK_Unknown:12#">Old</a></p>', $values['body'], 'The internal links of the HTML with the short classname.');
    self::assertSame([['row' => 0, 'values' => ['heading' => null]]], $values['box'], 'A group without value: its row 0, never null.');
  }
}
