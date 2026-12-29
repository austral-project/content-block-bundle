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

namespace Austral\ContentBlockBundle\Tests\Link;

use Austral\ContentBlockBundle\Link\LinkFactory;
use Austral\ContentBlockBundle\Link\LinkPlaceholderResolver;
use Austral\ContentBlockBundle\Link\LinkSigner;
use Austral\ContentBlockBundle\Media\ImageUrlGenerator;
use Austral\ContentBlockBundle\Object\ObjectResolver;
use Austral\ContentBlockBundle\Target\ContentBlockTargets;
use Austral\ContentBlockBundle\Target\Target;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Article;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ArticleTranslate;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Page;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeGenerator;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeLinkResolver;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeMapping;
use Austral\ContentBlockBundle\Tests\Fixtures\TargetList;
use Austral\ContentBlockBundle\Tree\Block;
use Austral\ContentBlockBundle\Value\Link;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The links of the blocks: closed list of types, checks of the URLs, internal links as placeholders resolved at
 * render by the link resolver of the application.
 */
#[CoversClass(LinkFactory::class)]
#[CoversClass(LinkPlaceholderResolver::class)]
#[CoversClass(Link::class)]
#[CoversClass(LinkSigner::class)]
final class LinkTest extends TestCase
{
  /**
   * @var LinkFactory
   */
  private LinkFactory $factory;

  /**
   * @var LinkSigner
   */
  private LinkSigner $signer;

  /**
   * @var ContentBlockTargets
   */
  private ContentBlockTargets $targets;

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->signer = new LinkSigner('test-secret');
    $this->targets = TargetList::targets([
      new Target(Page::class, 'page'),
      new Target('App\\Entity\\News', 'news', link: false), // @phpstan-ignore argument.type (a class that is not loaded)
      new Target(Article::class, 'article', enabledProperty: 'isReferent'),
    ]);
    $this->factory = new LinkFactory(new ImageUrlGenerator(new FakeGenerator()), $this->signer, $this->targets);
  }

  /**
   * @return iterable<string, array{string|null, string|null}>
   */
  public static function externalUrls(): iterable
  {
    yield 'https' => ['https://www.example.com/page?a=1#top', 'https://www.example.com/page?a=1#top'];
    yield 'http' => ['http://example.com', 'http://example.com'];
    yield 'no scheme' => ['www.example.com/page', 'https://www.example.com/page'];
    yield 'protocol relative' => ['//cdn.example.com/a', 'https://cdn.example.com/a'];
    yield 'relative path' => ['/contact', '/contact'];
    yield 'query' => ['?page=2', '?page=2'];
    yield 'anchor' => ['#form', '#form'];
    yield 'javascript' => ['javascript:alert(1)', null];
    yield 'javascript uppercase' => ['JavaScript:alert(1)', null];
    yield 'data' => ['data:text/html;base64,PHNjcmlwdD4=', null];
    yield 'vbscript' => ['vbscript:msgbox(1)', null];
    yield 'credentials' => ['https://user:pw@example.com', null];
    yield 'user' => ['https://user@example.com', null];
    yield 'quote' => ['https://example.com/"onmouseover="x', null];
    yield 'space' => ['https://example.com/a b', null];
    yield 'backslash' => ['https:\\\\evil.example', null];
    yield 'control character' => ["https://example.com/\x01", null];
    yield 'empty' => ['  ', null];
    yield 'null' => [null, null];
  }

  /**
   * testTheExternalUrls
   *
   * @param string|null $url
   * @param string|null $expected
   *
   * @return void
   */
  #[DataProvider('externalUrls')]
  public function testTheExternalUrls(?string $url, ?string $expected): void
  {
    self::assertSame($expected, LinkFactory::externalUrl($url));
  }

  /**
   * testThePhoneLinksWithTheirInternationalNumber
   * The international number of the PhoneField (data phoneFull) when it is the number typed, otherwise the number typed.
   *
   * @return void
   */
  public function testThePhoneLinksWithTheirInternationalNumber(): void
  {
    self::assertSame('tel:+33612345678', LinkFactory::phoneLinkUrl('06 12 34 56 78', '+33612345678'));
    self::assertSame('tel:+33612345678', LinkFactory::phoneLinkUrl('+33 6 12 34 56 78', ' +33612345678 '));
    self::assertSame('tel:+390612345678', LinkFactory::phoneLinkUrl('06 1234 5678', '+390612345678'), 'The leading zero kept in Italy.');
    self::assertSame('tel:0699999999', LinkFactory::phoneLinkUrl('06 99 99 99 99', '+33612345678'), 'An old international number: the number typed.');
    self::assertSame('tel:0612345678', LinkFactory::phoneLinkUrl('06 12 34 56 78', '0033612345678'), 'Not E.164.');
    self::assertSame('tel:0612345678', LinkFactory::phoneLinkUrl('06 12 34 56 78', '+33 6 12 34 56 78'), 'Not E.164.');
    self::assertSame('tel:0612345678', LinkFactory::phoneLinkUrl('06 12 34 56 78', null));
    self::assertSame('tel:0612345678', LinkFactory::phoneLinkUrl('06 12 34 56 78', ['+33612345678']));
    self::assertSame('tel:0', LinkFactory::phoneLinkUrl('0', '+33612345678'), 'No digit to compare.');
    self::assertNull(LinkFactory::phoneLinkUrl(null, '+33612345678'), 'Without number typed, no link.');
    self::assertNull(LinkFactory::phoneLinkUrl('call me', '+33612345678'));
  }

  /**
   * testThePhonesTheEmailsAndTheAnchors
   *
   * @return void
   */
  public function testThePhonesTheEmailsAndTheAnchors(): void
  {
    self::assertSame('tel:+33102030405', LinkFactory::phoneUrl('+33 1 02 03 04 05'));
    self::assertSame('tel:0102030405', LinkFactory::phoneUrl('01.02.03.04.05'));
    self::assertNull(LinkFactory::phoneUrl('call me'));
    self::assertNull(LinkFactory::phoneUrl(str_repeat('1', 21)), 'Too long.');
    self::assertNull(LinkFactory::phoneUrl(null));
    self::assertSame('mailto:contact@example.com', LinkFactory::emailUrl(' contact@example.com '));
    self::assertNull(LinkFactory::emailUrl('contact@example.com?subject=x'));
    self::assertNull(LinkFactory::emailUrl('javascript:alert(1)'));
    self::assertSame('form', LinkFactory::anchor('#form'));
    self::assertSame('section-2', LinkFactory::anchor(' section-2 '));
    self::assertNull(LinkFactory::anchor('2-section'), 'An id starts with a letter.');
    self::assertNull(LinkFactory::anchor('a" onclick="x'));
    self::assertNull(LinkFactory::anchor(['form']));
    self::assertSame('Page:12', LinkFactory::entityKey(' Page:12 '));
    self::assertNull(LinkFactory::entityKey('Page::12'), 'The key of 3.x is converted by the upgrade.');
    self::assertSame('App\\Entity\\Page:abc-1', LinkFactory::entityKey('App\\Entity\\Page:abc-1'));
    self::assertNull(LinkFactory::entityKey('Page:1 2'));
    self::assertNull(LinkFactory::entityKey('Page'));
  }

  /**
   * @return iterable<string, array{array<string, mixed>, string|null, string|null}>
   */
  public static function values(): iterable
  {
    yield 'internal' => [['type' => 'internal', 'entityKey' => 'Page:12'], '{Page:12}', '{Page:12}'];
    yield 'internal with the key of 3.x' => [['type' => 'internal', 'entityKey' => 'Page::12'], null, null];
    yield 'internal with an anchor' => [['type' => 'internal', 'entityKey' => 'Page:12', 'anchor' => 'form'], '{Page:12}', '{Page:12}#form'];
    yield 'internal: not a target of the links' => [['type' => 'internal', 'entityKey' => 'News:1'], null, null];
    yield 'internal: not a target' => [['type' => 'internal', 'entityKey' => 'Product:1'], null, null];
    yield 'internal invalid key' => [['type' => 'internal', 'entityKey' => 'Page'], null, null];
    yield 'external' => [['type' => 'external', 'url' => 'www.example.com'], 'https://www.example.com', 'https://www.example.com'];
    yield 'external javascript' => [['type' => 'external', 'url' => 'javascript:alert(1)'], null, null];
    yield 'external reduced to an anchor' => [['type' => 'external', 'url' => '', 'anchor' => 'form'], null, '#form'];
    yield 'external with an anchor' => [['type' => 'external', 'url' => 'https://example.com/page', 'anchor' => 'form'], 'https://example.com/page', 'https://example.com/page#form'];
    yield 'external with its own anchor' => [['type' => 'external', 'url' => 'https://example.com/page#top', 'anchor' => 'form'], 'https://example.com/page#top', 'https://example.com/page#top'];
    yield 'phone' => [['type' => 'phone', 'phone' => '01 02 03 04 05'], 'tel:0102030405', 'tel:0102030405'];
    yield 'phone with its international number' => [['type' => 'phone', 'phone' => '01 02 03 04 05', 'phoneFull' => '+33102030405'], 'tel:+33102030405', 'tel:+33102030405'];
    yield 'phone with an old international number' => [['type' => 'phone', 'phone' => '01 02 03 04 06', 'phoneFull' => '+33102030405'], 'tel:0102030406', 'tel:0102030406'];
    yield 'email' => [['type' => 'email', 'email' => 'contact@example.com'], 'mailto:contact@example.com', 'mailto:contact@example.com'];
    yield 'file' => [['type' => 'file', 'file' => 'cv.pdf'], '/download/{id}/cv.pdf', '/download/{id}/cv.pdf'];
    yield 'file without file' => [['type' => 'file'], null, null];
    yield 'french type of 3.x' => [['type' => 'interne', 'entityKey' => 'Page:12'], null, null];
    yield 'unknown type' => [['type' => 'javascript', 'url' => 'https://example.com'], null, null];
    yield 'no type' => [['url' => 'https://example.com'], null, null];
  }

  /**
   * testTheLinkOfAValue
   * The closed list of types: a value with another type (3.x French types included, converted by the upgrade)
   * gives no link.
   *
   * @param array<string, mixed> $data
   * @param string|null          $url
   * @param string|null          $href
   *
   * @return void
   */
  #[DataProvider('values')]
  public function testTheLinkOfAValue(array $data, ?string $url, ?string $href): void
  {
    $value = new ComponentValue();
    $value->setLinkType($data['type'] ?? null)->setLinkEntityKey($data['entityKey'] ?? null)->setLinkUrl($data['url'] ?? null)
      ->setLinkPhone($data['phone'] ?? null)->setLinkEmail($data['email'] ?? null)->setFile($data['file'] ?? null)
      ->setDataValue('anchor', $data['anchor'] ?? null)->setDataValue('phoneFull', $data['phoneFull'] ?? null);
    $replace = fn (?string $text): ?string => null !== $text ? str_replace(['{id}', '{Page:12}'], [$value->getId(), (string) $this->signer->placeholder('Page:12')], $text) : null;
    $url = $replace($url);
    $href = $replace($href);

    $link = $this->factory->fromValue($value);

    if (null === $url && null === $href)
    {
      self::assertNull($link);

      return;
    }
    self::assertInstanceOf(Link::class, $link);
    self::assertSame($url, $link->url);
    self::assertSame($href, $link->getHref());
    self::assertContains($link->type, Link::TYPES);
  }

  /**
   * testTheOtherDataOfALink
   *
   * @return void
   */
  public function testTheOtherDataOfALink(): void
  {
    $value = new ComponentValue();
    $value->setLinkType('external')->setLinkUrl('https://example.com')->setLinkPicto('arrow-right')->setContent(' Read more ');
    $value->setData(['target' => '_blank', 'title' => 'Example']);

    $link = $this->factory->fromValue($value);
    self::assertInstanceOf(Link::class, $link);
    self::assertSame('Read more', $link->label);
    self::assertSame('_blank', $link->target);
    self::assertSame('noopener noreferrer', $link->getRel());
    self::assertSame('Example', $link->title);
    self::assertSame('arrow-right', $link->picto);
    self::assertFalse($link->isInternal());
    self::assertFalse($link->isPlaceholder());
    self::assertFalse($link->isCurrent);
    self::assertSame('Label', $this->factory->fromValue($value, 'Label')?->label);

    $value->setDataValue('target', '_parent');
    $link = $this->factory->fromValue($value);
    self::assertInstanceOf(Link::class, $link);
    self::assertNull($link->target, 'Only _blank.');
    self::assertNull($link->getRel());
    self::assertSame(['type' => 'external', 'href' => 'https://example.com', 'label' => 'Read more', 'target' => null, 'title' => 'Example', 'picto' => 'arrow-right', 'isCurrent' => false], $link->jsonSerialize());
  }

  /**
   * testTheSignedPlaceholders
   * The placeholder of an internal link is signed with kernel.secret: a placeholder typed in a text is not a link.
   *
   * @return void
   */
  public function testTheSignedPlaceholders(): void
  {
    $placeholder = $this->signer->placeholder('Page:12');

    self::assertIsString($placeholder);
    self::assertMatchesRegularExpression('/^#INTERNAL_LINK_Page:12_[a-f0-9]{32}#\z/', $placeholder);
    self::assertSame($placeholder, $this->factory->placeholder('Page:12'));
    self::assertNull($this->factory->placeholder('News:1'), 'Not a target of the links.');
    self::assertNull($this->signer->placeholder('Page'), 'Not an entity key.');
    self::assertTrue($this->signer->verify('Page:12', $this->signer->sign('Page:12')));
    self::assertFalse($this->signer->verify('Page:13', $this->signer->sign('Page:12')));
    self::assertNotSame($this->signer->sign('Page:12'), new LinkSigner('other-secret')->sign('Page:12'), 'Signed with the secret of the application.');
    self::assertSame(LinkSigner::SIGNATURE_LENGTH, \strlen($this->signer->sign('Page:12')));

    $link = new Link(type: Link::TYPE_INTERNAL, url: $placeholder, entityKey: 'Page:12', anchor: 'form');
    self::assertTrue($link->isPlaceholder());
    self::assertSame($placeholder.'#form', $link->getHref(), 'The anchor after the placeholder.');
    self::assertFalse(new Link(type: Link::TYPE_INTERNAL, url: '#INTERNAL_LINK_Page:12#', entityKey: 'Page:12')->isPlaceholder(), 'Unsigned.');
  }

  /**
   * testTheShortKeys
   * A placeholder has the short class name of its target: a key stored with the class name is
   * normalised, a key with "::" (3.x) is refused; LinkSigner signs only short keys.
   *
   * @return void
   */
  public function testTheShortKeys(): void
  {
    $placeholder = $this->signer->placeholder('Page:12');

    self::assertNull($this->signer->placeholder(Page::class.':12'), 'A namespaced key is never signed.');
    self::assertSame('Page:12', $this->factory->targetKey(Page::class.':12'));
    self::assertNull($this->factory->targetKey('Page::12'));
    self::assertSame('Page:12', $this->factory->targetKey(' page:12 '), 'By its slugger.');
    self::assertNull($this->factory->targetKey('News:1'), 'Not a target of the links.');
    self::assertNull($this->factory->targetKey('Product:1'));
    self::assertNull($this->factory->targetKey('Page'));
    self::assertNull($this->factory->targetKey(null));
    self::assertSame($placeholder, $this->factory->placeholder(Page::class.':12'));
    self::assertNull($this->factory->placeholder('Page::12'));
    self::assertSame(Page::class.':12', LinkFactory::entityKey(Page::class.':12'));
    self::assertNull(LinkFactory::entityKey(Page::class.'::12'));
    self::assertNull(LinkFactory::entityKey('Page:1 2'));

    $value = new ComponentValue();
    $value->setLinkType('internal')->setLinkEntityKey(Page::class.':12');
    $link = $this->factory->fromValue($value, 'Contact');
    self::assertNotNull($link);
    self::assertSame('Page:12', $link->entityKey);
    self::assertSame($placeholder, $link->url);
    self::assertTrue($link->isPlaceholder());
    $resolved = $this->placeholders(new FakeLinkResolver(['Page:12' => ['/contact']]))->replace((string) json_encode(['href' => $link->getHref()]), true);
    self::assertSame('{"href":"/contact"}', $resolved, 'Resolved in a JSON channel.');
  }

  /**
   * testTheStoredLinksAfterAChangeOfTheSecret
   * The links are stored unsigned and signed at each build of the tree: a new kernel.secret changes nothing for them.
   *
   * @return void
   */
  public function testTheStoredLinksAfterAChangeOfTheSecret(): void
  {
    $signer = new LinkSigner('a-new-secret');
    $factory = new LinkFactory(new ImageUrlGenerator(new FakeGenerator()), $signer, $this->targets);
    $placeholders = new LinkPlaceholderResolver(new RequestStack(), $signer, $this->targets, new ObjectResolver(new FakeMapping(), $this->targets), new FakeLinkResolver(['Page:12' => ['/contact']]));
    $old = (string) $this->signer->placeholder('Page:12');

    self::assertSame('<a href="/contact">a</a>', $placeholders->replace($factory->signText('<a href="#INTERNAL_LINK_Page:12#">a</a>')));
    self::assertSame($old, $placeholders->replace($old), 'Signed with another secret: a text.');
  }

  /**
   * testTheInternalLinksAreResolved
   *
   * @return void
   */
  public function testTheInternalLinksAreResolved(): void
  {
    $resolver = new FakeLinkResolver(['Page:12' => ['/contact', 'Contact'], 'Page:13' => ['javascript:alert(1)', 'Evil'], 'Page:14' => [null, 'No URL']]);
    $placeholders = $this->placeholders($resolver);
    $link = new Link(type: Link::TYPE_INTERNAL, url: $this->signer->placeholder('Page:12'), entityKey: 'Page:12', anchor: 'form');

    $resolved = $placeholders->resolveLink($link);
    self::assertSame('/contact', $resolved->url);
    self::assertSame('/contact#form', $resolved->getHref());
    self::assertSame('Contact', $resolved->label, 'The label of the entity when the value has none.');
    self::assertSame('Mine', $placeholders->resolveLink(new Link(type: Link::TYPE_INTERNAL, url: $this->signer->placeholder('Page:12'), label: 'Mine', entityKey: 'Page:12'))->label);
    self::assertNull($placeholders->resolveKey('Page:13'), 'The resolver gives an URL, never a script.');
    self::assertNull($placeholders->resolveKey('Page:14'), 'No URL.');
    self::assertNull($placeholders->resolveKey('Page:99'));

    // Each key is asked once by request
    $placeholders->resolveKey('Page:12');
    self::assertSame(['Page:12', 'Page:13', 'Page:14', 'Page:99'], $resolver->calls);
    $placeholders->reset();
    $placeholders->resolveKey('Page:12');
    self::assertSame(['Page:12', 'Page:13', 'Page:14', 'Page:99', 'Page:12'], $resolver->calls, 'Asked again after a reset.');

    $external = new Link(type: Link::TYPE_EXTERNAL, url: 'https://example.com');
    self::assertSame($external, $placeholders->resolveLink($external), 'Only the internal links are resolved.');
  }

  /**
   * testOnlyTheTargetsOfTheLinksAreResolved
   * Closed by default: the classes with the attribute ContentBlockTarget (link: true), enabled.
   *
   * @return void
   */
  public function testOnlyTheTargetsOfTheLinksAreResolved(): void
  {
    $enabled = self::article(true);
    $disabled = self::article(false);
    $resolver = new FakeLinkResolver([
      'Page:12' => ['/contact'],
      'News:1' => ['/news/1'],
      'Product:1' => ['/product/1'],
      'Article:1' => ['/article/1', null, $enabled],
      'Article:2' => ['/article/2', null, $disabled],
      'Article:3' => ['/article/3'],
      'Article:4' => ['/article/4'],
    ]);
    $mapping = new FakeMapping([Article::class.':3' => $enabled, Article::class.':4' => $disabled]);
    $placeholders = $this->placeholders($resolver, mapping: $mapping);

    self::assertSame('/contact', $placeholders->resolveKey('Page:12')?->url);
    self::assertNull($placeholders->resolveKey('News:1'), 'A target for the objects only.');
    self::assertNull($placeholders->resolveKey('Product:1'), 'Not a target.');
    self::assertNull($placeholders->resolveKey('invalid key'));
    self::assertSame(['Page:12'], $resolver->calls, 'A class that is not a target is never asked.');
    self::assertSame('/article/1', $placeholders->resolveKey('Article:1')?->url, 'enabledProperty (of the translation) of the object of the resolver.');
    self::assertNull($placeholders->resolveKey('Article:2'), 'Disabled.');
    self::assertSame('/article/3', $placeholders->resolveKey('Article:3')?->url, 'The object found by the mapping.');
    self::assertNull($placeholders->resolveKey('Article:4'));
    self::assertNull($placeholders->resolveKey('Article:5'), 'No object: disabled.');
    self::assertNull($this->placeholders(null)->resolveKey('Page:12'), 'Without link resolver: no URL.');
  }

  /**
   * testThePlaceholdersInTheHtml
   * In the rendered HTML (wysiwyg included), a valid placeholder becomes the URL, escaped, or "#"; a forged or
   * unsigned one stays a text.
   *
   * @return void
   */
  public function testThePlaceholdersInTheHtml(): void
  {
    $placeholders = $this->placeholders(new FakeLinkResolver(['Page:12' => ['/search?a=1&b=2'], 'Page:13' => ['javascript:alert(1)'], 'News:1' => ['/news']]));
    $valid = (string) $this->signer->placeholder('Page:12');
    $unknown = (string) $this->signer->placeholder('Page:99');
    $evil = (string) $this->signer->placeholder('Page:13');
    $notTarget = (string) $this->signer->placeholder('News:1');
    $forged = '#INTERNAL_LINK_Page:12_'.str_repeat('0', 32).'#';
    $otherKey = str_replace('Page:12', 'Page:14', $valid);

    self::assertSame(
      '<a href="/search?a=1&amp;b=2">A</a> <a href="#">B</a> <a href="#">C</a> <a href="#">D</a> '.$forged.' '.$otherKey.' #INTERNAL_LINK_Page:12#',
      $placeholders->replace("<a href=\"{$valid}\">A</a> <a href=\"{$unknown}\">B</a> <a href=\"{$evil}\">C</a> <a href=\"{$notTarget}\">D</a> {$forged} {$otherKey} #INTERNAL_LINK_Page:12#")
    );
    self::assertSame('<a href="/search?a=1&amp;b=2#form">A</a>', $placeholders->replace("<a href=\"{$valid}#form\">A</a>"));
    self::assertSame('{"href":"/search?a=1\\u0026b=2"}', $placeholders->replace((string) json_encode(['href' => $valid], \JSON_UNESCAPED_SLASHES), true), 'Escaped for JSON.');
    self::assertSame('No link', $placeholders->replace('No link'));
  }

  /**
   * testTheCurrentLinkOfANavigation
   *
   * @return void
   */
  public function testTheCurrentLinkOfANavigation(): void
  {
    $requestStack = new RequestStack();
    $placeholders = $this->placeholders(new FakeLinkResolver(['Page:12' => ['/contact/'], 'Page:13' => ['https://www.example.com/contact'], 'Page:14' => ['https://other.example/contact']]), $requestStack);
    $block = new Block(id: 'b', type: Block::TYPE_BLOCK, values: [
      'contact' => new Link(type: Link::TYPE_INTERNAL, url: $this->signer->placeholder('Page:12'), entityKey: 'Page:12'),
      'links' => [['link' => new Link(type: Link::TYPE_INTERNAL, url: $this->signer->placeholder('Page:13'), entityKey: 'Page:13')]],
      'other' => new Link(type: Link::TYPE_INTERNAL, url: $this->signer->placeholder('Page:14'), entityKey: 'Page:14'),
      'external' => new Link(type: Link::TYPE_EXTERNAL, url: '/contact'),
      'anchor' => new Link(type: Link::TYPE_EXTERNAL, url: null, anchor: 'top'),
    ]);

    self::assertFalse($placeholders->isCurrent('/contact'), 'Without request: never current.');
    $requestStack->push(Request::create('https://www.example.com/contact'));

    $navigation = $placeholders->resolveBlock($block, true)->values;
    self::assertTrue(self::link($navigation['contact'])->isCurrent, 'The trailing slash is ignored.');
    self::assertIsArray($navigation['links']);
    self::assertTrue(self::link($navigation['links'][0]['link'])->isCurrent);
    self::assertFalse(self::link($navigation['other'])->isCurrent, 'Another host.');
    self::assertTrue(self::link($navigation['external'])->isCurrent, 'An external link to the page itself.');
    self::assertFalse(self::link($navigation['anchor'])->isCurrent);

    $content = $placeholders->resolveBlock($block)->values;
    self::assertFalse(self::link($content['contact'])->isCurrent, 'Only in a navigation.');
    self::assertSame('/contact/', self::link($content['contact'])->url);
    self::assertSame($block->values['external'], $content['external']);
  }

  /**
   * article
   * An article with one translation, referent (enabled) or not.
   *
   * @param bool $referent
   *
   * @return Article
   */
  private static function article(bool $referent): Article
  {
    $article = new Article();
    $translate = new ArticleTranslate();
    $translate->setMaster($article);
    $translate->setLanguage('fr');
    $translate->setIsReferent($referent);
    $article->addTranslates($translate);
    $article->setCurrentLanguage('fr');

    return $article;
  }

  /**
   * placeholders
   *
   * @param FakeLinkResolver|null $resolver
   * @param RequestStack|null     $requestStack
   * @param FakeMapping|null      $mapping
   *
   * @return LinkPlaceholderResolver
   */
  private function placeholders(?FakeLinkResolver $resolver, ?RequestStack $requestStack = null, ?FakeMapping $mapping = null): LinkPlaceholderResolver
  {
    return new LinkPlaceholderResolver($requestStack ?? new RequestStack(), $this->signer, $this->targets, new ObjectResolver($mapping ?? new FakeMapping(), $this->targets), $resolver);
  }

  /**
   * link
   *
   * @param mixed $link
   *
   * @return Link
   */
  private static function link(mixed $link): Link
  {
    self::assertInstanceOf(Link::class, $link);

    return $link;
  }
}
