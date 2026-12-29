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

namespace Austral\ContentBlockBundle\Tests\Field;

use Austral\ContentBlockBundle\Bridge\GraphicItems\GraphicItem;
use Austral\ContentBlockBundle\Bridge\GraphicItems\GraphicItemType;
use Austral\ContentBlockBundle\DependencyInjection\Configuration;
use Austral\ContentBlockBundle\Embed\EmbedUrlValidator;
use Austral\ContentBlockBundle\Exception\InvalidFieldValueException;
use Austral\ContentBlockBundle\Exception\UnknownFieldTypeException;
use Austral\ContentBlockBundle\Field\AbstractFieldType;
use Austral\ContentBlockBundle\Field\FieldContext;
use Austral\ContentBlockBundle\Field\FieldTypeRegistry;
use Austral\ContentBlockBundle\Field\Type\AddressType;
use Austral\ContentBlockBundle\Field\Type\ChoiceType;
use Austral\ContentBlockBundle\Field\Type\CodeType;
use Austral\ContentBlockBundle\Field\Type\ColorType;
use Austral\ContentBlockBundle\Field\Type\EmbedType;
use Austral\ContentBlockBundle\Field\Type\NumberType;
use Austral\ContentBlockBundle\Field\Type\ObjectsType;
use Austral\ContentBlockBundle\Field\Type\ObjectType;
use Austral\ContentBlockBundle\Field\Type\PeriodType;
use Austral\ContentBlockBundle\Field\Type\PhoneType;
use Austral\ContentBlockBundle\Field\Type\TitleType;
use Austral\ContentBlockBundle\Field\Type\VideoType;
use Austral\ContentBlockBundle\Link\LinkFactory;
use Austral\ContentBlockBundle\Link\LinkSigner;
use Austral\ContentBlockBundle\Media\ImageUrlGenerator;
use Austral\ContentBlockBundle\Target\Target;
use Austral\ContentBlockBundle\Tests\Fixtures\ArrayLogger;
use Austral\ContentBlockBundle\Tests\Fixtures\EngineKit;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\ComponentValue;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use Austral\ContentBlockBundle\Tests\Fixtures\FakeGenerator;
use Austral\ContentBlockBundle\Tests\Fixtures\TargetList;
use Austral\ContentBlockBundle\Value\Address;
use Austral\ContentBlockBundle\Value\Choice;
use Austral\ContentBlockBundle\Value\Code;
use Austral\ContentBlockBundle\Value\Color;
use Austral\ContentBlockBundle\Value\Embed;
use Austral\ContentBlockBundle\Value\File;
use Austral\ContentBlockBundle\Value\Image;
use Austral\ContentBlockBundle\Value\Link;
use Austral\ContentBlockBundle\Value\ObjectRef;
use Austral\ContentBlockBundle\Value\Period;
use Austral\ContentBlockBundle\Value\RichText;
use Austral\ContentBlockBundle\Value\Title;
use Austral\ContentBlockBundle\Value\Video;
use Austral\ContentBlockBundle\Video\VideoUrlParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The value of each built-in field type, from the ComponentValue stored by the admin (resolve), and the
 * normalisation done when it is saved (normalize).
 */
#[CoversClass(AbstractFieldType::class)]
#[CoversClass(FieldTypeRegistry::class)]
#[CoversClass(FieldContext::class)]
#[CoversClass(TitleType::class)]
#[CoversClass(NumberType::class)]
#[CoversClass(ChoiceType::class)]
#[CoversClass(CodeType::class)]
#[CoversClass(ColorType::class)]
#[CoversClass(PeriodType::class)]
#[CoversClass(VideoType::class)]
#[CoversClass(EmbedType::class)]
#[CoversClass(AddressType::class)]
#[CoversClass(ObjectType::class)]
#[CoversClass(ObjectsType::class)]
#[CoversClass(GraphicItemType::class)]
#[CoversClass(InvalidFieldValueException::class)]
#[CoversClass(UnknownFieldTypeException::class)]
final class FieldTypesTest extends TestCase
{
  /**
   * @var FieldTypeRegistry
   */
  private FieldTypeRegistry $types;

  /**
   * @var LinkSigner
   */
  private LinkSigner $signer;

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->signer = new LinkSigner(EngineKit::SECRET);
    $targets = TargetList::targets([
      new Target('App\\Entity\\Page', 'page'), // @phpstan-ignore argument.type (a class that is not loaded)
      new Target('App\\Entity\\News', 'news'), // @phpstan-ignore argument.type (a class that is not loaded)
      new Target('App\\Entity\\Secret', 'secret', object: false), // @phpstan-ignore argument.type (a class that is not loaded)
    ]);
    $this->types = EngineKit::fieldTypes(new ImageUrlGenerator(new FakeGenerator()), new EmbedUrlValidator(Configuration::DEFAULT_EMBED_HOSTS), $targets, $this->signer);
  }

  /**
   * testTheRegistry
   *
   * @return void
   */
  public function testTheRegistry(): void
  {
    self::assertSame([
      'address', 'button', 'choice', 'code', 'color', 'date', 'datetime', 'email', 'embed', 'file', 'graphicItem', 'group', 'image',
      'list', 'number', 'object', 'objects', 'period', 'phone', 'separate', 'switch', 'text', 'textarea', 'time', 'title', 'url',
      'video', 'wysiwyg',
    ], $this->types->getNames());
    self::assertTrue($this->types->has('video'));
    self::assertFalse($this->types->has('movie'), 'movie of 3.x is video.');
    self::assertFalse($this->types->has('password'));

    try
    {
      $this->types->get('movie');
      self::fail('An unknown type is refused.');
    }
    catch (UnknownFieldTypeException $exception)
    {
      self::assertInstanceOf(\InvalidArgumentException::class, $exception);
      self::assertStringContainsString('movie', $exception->getMessage());
    }
    foreach ($this->types->getNames() as $name)
    {
      $type = $this->types->get($name);
      self::assertSame($name, $type::getName());
      self::assertFalse($type->isDynamic(), $name);
      self::assertSame('separate' !== $name, $type->hasValue(), $name);
    }
  }

  /**
   * testTheOptionsOf3xAreIgnored
   * The parameters of 3.x kept in the options (classCss, viewEntitled…) and the unknown options are dropped.
   *
   * @return void
   */
  public function testTheOptionsOf3xAreIgnored(): void
  {
    $field = self::field('number', ['min' => 1, 'classCss' => [], 'viewEntitled' => false, 'cssClass' => 'big']);

    self::assertSame(['min' => 1, 'max' => null, 'step' => null], $this->types->resolveOptions($this->types->get('number'), $field));
    self::assertSame([], $this->types->resolveOptions($this->types->get('text'), $field));

    $this->expectException(InvalidOptionsException::class);
    $this->types->resolveOptions($this->types->get('number'), self::field('number', ['min' => 'one']));
  }

  /**
   * testTheTexts
   *
   * @return void
   */
  public function testTheTexts(): void
  {
    foreach (['text', 'textarea'] as $type)
    {
      self::assertSame('Hello', $this->resolve($type, self::value('  Hello ')), $type);
      self::assertNull($this->resolve($type, self::value('   ')), $type);
      self::assertNull($this->resolve($type, null), $type);
      self::assertSame('<b>raw</b>', $this->resolve($type, self::value('<b>raw</b>')), 'Escaped by Twig.');
    }
    $richText = $this->resolve('wysiwyg', self::value('<p>Hello <script>alert(1)</script></p>'));
    self::assertInstanceOf(RichText::class, $richText);
    self::assertSame('<p>Hello <script>alert(1)</script></p>', $richText->getUnsafeHtml(), 'Sanitised at render (filter austral_content_block_wysiwyg).');
    self::assertNull($this->resolve('wysiwyg', self::value('')));
  }

  /**
   * testTheLinksOfAWysiwygAreSigned
   * The placeholders stored unsigned in a wysiwyg text are signed when the tree is built (short class name of the
   * target); a key that is not a link target gives "#"; a placeholder stored already signed is never trusted: "#" when
   * the tree is built.
   *
   * @return void
   */
  public function testTheLinksOfAWysiwygAreSigned(): void
  {
    $page12 = (string) $this->signer->placeholder('Page:12');
    $forged = '#INTERNAL_LINK_Page:12_'.$this->signer->sign('Page:12').'#';
    $html = '<a href="#INTERNAL_LINK_Page:12#">a</a><a href="#INTERNAL_LINK_Page::12#">b</a><a href="#INTERNAL_LINK_App\\Entity\\Page:12#">c</a>'
      .'<a href="#INTERNAL_LINK_Product:1#">d</a><a href="'.$forged.'">e</a><a href="#INTERNAL_LINK_Secret:1#">f</a><p>#INTERNAL_LINK_Page#</p>';

    $richText = $this->resolve('wysiwyg', self::value($html));

    self::assertInstanceOf(RichText::class, $richText);
    self::assertSame(
      '<a href="'.$page12.'">a</a><a href="#">b</a><a href="'.$page12.'">c</a><a href="#">d</a><a href="#">e</a><a href="'.$this->signer->placeholder('Secret:1').'">f</a><p>#INTERNAL_LINK_Page#</p>',
      $richText->getUnsafeHtml(),
      'Class name normalised; key of 3.x (::) and not a target: "#"; already signed: "#" (not trusted); not a key: a text.'
    );
    self::assertSame('<p>No link</p>', $this->resolve('wysiwyg', self::value('<p>No link</p>'))?->getUnsafeHtml());
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function storedSignedPlaceholders(): iterable
  {
    yield 'uuid id' => ['#INTERNAL_LINK_Page:0b8f2c1e-1a2b-4c3d-9e8f-123456789abc_'.str_repeat('a1', 16).'#'];
    yield 'short id' => ['#INTERNAL_LINK_Page:12_'.str_repeat('0', 32).'#'];
    yield 'valid signature of the real secret' => [(string) new LinkSigner(EngineKit::SECRET)->placeholder('Page:12')];
    yield 'valid signature, uuid id' => [(string) new LinkSigner(EngineKit::SECRET)->placeholder('Page:0b8f2c1e-1a2b-4c3d-9e8f-123456789abc')];
  }

  /**
   * testAStoredSignedPlaceholderIsNeverTrusted
   * Whatever its id and signature, a signed placeholder read in a stored text becomes "#" when the tree is built; an
   * unsigned placeholder next to it is still signed.
   *
   * @param string $placeholder
   *
   * @return void
   */
  #[DataProvider('storedSignedPlaceholders')]
  public function testAStoredSignedPlaceholderIsNeverTrusted(string $placeholder): void
  {
    $factory = new LinkFactory(new ImageUrlGenerator(new FakeGenerator()), $this->signer, TargetList::targets([new Target('App\\Entity\\Page', 'page')])); // @phpstan-ignore argument.type (a class that is not loaded)
    $page13 = (string) $this->signer->placeholder('Page:13');

    self::assertSame('<a href="#">a</a>', $factory->signText('<a href="'.$placeholder.'">a</a>'));
    self::assertSame('<a href="#">a</a> <a href="'.$page13.'">b</a> <a href="#">c</a>', $factory->signText('<a href="'.$placeholder.'">a</a> <a href="#INTERNAL_LINK_Page:13#">b</a> <a href="'.$placeholder.'">c</a>'), 'The unsigned one next to it is still signed.');
    self::assertSame('<a href="'.$page13.'">b</a><a href="#">a</a>', $factory->signText('<a href="#INTERNAL_LINK_Page:13#">b</a><a href="'.$placeholder.'">a</a>'));

    $richText = $this->resolve('wysiwyg', self::value('<p><a href="'.$placeholder.'">a</a><a href="#INTERNAL_LINK_Page:13#">b</a></p>'));
    self::assertInstanceOf(RichText::class, $richText);
    self::assertSame('<p><a href="#">a</a><a href="'.$page13.'">b</a></p>', $richText->getUnsafeHtml());
  }

  /**
   * @return iterable<string, array{array<string, mixed>, array<string, mixed>, string|null, string|null}>
   */
  public static function titles(): iterable
  {
    yield 'tag of the value' => [[], ['tags' => 'h3'], 'Title', 'h3'];
    yield 'tag of 3.x (data.tag)' => [[], ['tag' => 'H4'], 'Title', 'h4'];
    yield 'no tag: first allowed' => [['tags' => ['h3', 'p']], [], 'Title', 'h3'];
    yield 'tag not allowed: first allowed' => [['tags' => ['h3', 'p']], ['tags' => 'h1'], 'Title', 'h3'];
    yield 'unknown tags of the options: defaults' => [['tags' => ['script', 'iframe']], ['tags' => 'h2'], 'Title', 'h2'];
    yield 'script tag refused' => [[], ['tags' => 'script'], 'Title', 'h2'];
    yield 'uppercase options' => [['tags' => ['H5']], [], 'Title', 'h5'];
  }

  /**
   * testTheTitle
   *
   * @param array<string, mixed> $options
   * @param array<string, mixed> $data
   * @param string|null          $text
   * @param string|null          $tag
   *
   * @return void
   */
  #[DataProvider('titles')]
  public function testTheTitle(array $options, array $data, ?string $text, ?string $tag): void
  {
    $value = self::value('Title');
    $value->setData($data);

    $title = $this->resolve('title', $value, $options);

    self::assertInstanceOf(Title::class, $title);
    self::assertSame($text, $title->text);
    self::assertSame($tag, $title->tag);
    self::assertSame('Title', (string) $title);
  }

  /**
   * testAnEmptyTitleHasNoValue
   *
   * @return void
   */
  public function testAnEmptyTitleHasNoValue(): void
  {
    self::assertNull($this->resolve('title', self::value(' ')));
    self::assertSame(['tags' => TitleType::DEFAULT_TAGS], $this->types->resolveOptions($this->types->get('title'), self::field('title')));
  }

  /**
   * @return iterable<string, array{string|null, array<string, mixed>, int|float|null}>
   */
  public static function numbers(): iterable
  {
    yield 'integer' => ['12', [], 12];
    yield 'decimal with a comma' => ['12,5', [], 12.5];
    yield 'decimal' => ['-0.25', [], -0.25];
    yield 'exponent' => ['1e3', [], 1000.0];
    yield 'not a number' => ['twelve', [], null];
    yield 'empty' => ['', [], null];
    yield 'under min' => ['2', ['min' => 3], null];
    yield 'min' => ['3', ['min' => 3], 3];
    yield 'over max' => ['10.5', ['max' => 10], null];
    yield 'max' => ['10', ['max' => 10], 10];
  }

  /**
   * testTheNumber
   *
   * @param string|null          $content
   * @param array<string, mixed> $options
   * @param int|float|null       $expected
   *
   * @return void
   */
  #[DataProvider('numbers')]
  public function testTheNumber(?string $content, array $options, int|float|null $expected): void
  {
    self::assertSame($expected, $this->resolve('number', self::value($content), $options));
    if ([] === $options)
    {
      self::assertSame($expected, NumberType::number($content), 'The number of the text, read by the field of the admin too.');
    }
  }

  /**
   * testTheDates
   *
   * @return void
   */
  public function testTheDates(): void
  {
    $value = self::value();
    $value->setDate(new \DateTime('2026-03-04 05:06:07'));

    foreach (['date', 'time', 'datetime'] as $type)
    {
      $date = $this->resolve($type, $value);
      self::assertInstanceOf(\DateTimeImmutable::class, $date, $type);
      self::assertSame('2026-03-04 05:06:07', $date->format('Y-m-d H:i:s'));
      self::assertNull($this->resolve($type, self::value()), $type);
    }
  }

  /**
   * testThePeriod
   *
   * @return void
   */
  public function testThePeriod(): void
  {
    $value = self::value();
    $value->setDate(new \DateTime('2026-03-01'))->setDataValue(PeriodType::DATA_END, '2026-03-10T00:00:00+00:00');
    $period = $this->resolve('period', $value);
    self::assertInstanceOf(Period::class, $period);
    self::assertSame('2026-03-01', $period->start?->format('Y-m-d'));
    self::assertSame('2026-03-10', $period->end?->format('Y-m-d'));

    $onlyEnd = self::value();
    $onlyEnd->setDataValue(PeriodType::DATA_END, '2026-03-10');
    self::assertInstanceOf(Period::class, $this->resolve('period', $onlyEnd));
    self::assertNull($this->resolve('period', self::value()));
    $invalid = self::value();
    $invalid->setDataValue(PeriodType::DATA_END, 'not a date');
    self::assertNull($this->resolve('period', $invalid), 'An invalid end is no end.');

    // Saved: the end is stored as an ATOM date; an end before the start is refused
    $value->setDataValue(PeriodType::DATA_END, new \DateTime('2026-03-11 12:00:00', new \DateTimeZone('UTC')));
    $this->normalize('period', $value);
    self::assertSame('2026-03-11T12:00:00+00:00', $value->getDataValue(PeriodType::DATA_END));
    $value->setDataValue(PeriodType::DATA_END, '2026-02-01');
    try
    {
      $this->normalize('period', $value);
      self::fail('The end is before the start.');
    }
    catch (InvalidFieldValueException $exception)
    {
      self::assertSame('The end of the period is before its start.', $exception->getMessage());
      $translator = $this->createMock(TranslatorInterface::class);
      $translator->expects(self::once())->method('trans')->with('content_block.field_errors.period', [], 'austral', null)->willReturn('Traduit');
      self::assertSame('Traduit', $exception->trans($translator));
    }
  }

  /**
   * testTheCode
   *
   * @return void
   */
  public function testTheCode(): void
  {
    $value = self::value("  <b>{{ name }}</b>\n    end\n");
    $code = $this->resolve('code', $value);
    self::assertInstanceOf(Code::class, $code);
    self::assertSame("  <b>{{ name }}</b>\n    end\n", $code->code, 'Kept as it was typed, its indentation too.');
    self::assertSame($code->code, (string) $code);
    self::assertSame('text', $code->language, 'No language: the first one.');

    $value->setDataValue(CodeType::DATA_LANGUAGE, 'twig');
    self::assertSame('twig', $this->code($value)->language);
    self::assertSame(['code' => "  <b>{{ name }}</b>\n    end\n", 'language' => 'twig'], $this->code($value)->jsonSerialize());
    self::assertSame('php', $this->code($value, ['languages' => ['yaml', 'php']])->language, 'Out of the languages of the field: the first one, in the order of Code::LANGUAGES.');
    self::assertSame('twig', $this->code($value, ['languages' => ['cobol']])->language, 'No known language in the option: all of them.');
    $value->setDataValue(CodeType::DATA_LANGUAGE, '"><script>');
    self::assertSame('text', $this->code($value)->language, 'Only a language of the list.');

    self::assertNull($this->resolve('code', self::value(" \n ")), 'No code.');
    self::assertSame(['php', 'yaml'], CodeType::languages(['yaml', 'php', 'php', 'cobol', 3]));
    self::assertSame([], CodeType::languages('php'));
  }

  /**
   * code
   *
   * @param ComponentValue       $value
   * @param array<string, mixed> $options
   *
   * @return Code
   */
  private function code(ComponentValue $value, array $options = []): Code
  {
    $code = $this->resolve('code', $value, $options);
    self::assertInstanceOf(Code::class, $code);

    return $code;
  }

  /**
   * testTheColor
   *
   * @return void
   */
  public function testTheColor(): void
  {
    $color = $this->resolve('color', self::value(' #FF0000 '));
    self::assertInstanceOf(Color::class, $color);
    self::assertSame('#ff0000', $color->hex);
    self::assertSame('#ff0000', (string) $color);
    self::assertSame('"#ff0000"', json_encode($color));

    self::assertSame('#abc', (string) $this->resolve('color', self::value('#abc')), 'Three digits.');
    self::assertSame('#ff000080', (string) $this->resolve('color', self::value('#ff000080')), 'With its opacity.');
    self::assertSame('#123456', (string) $this->resolve('color', self::value('#123456'), ['palette' => ['#ff0000']]), 'Any color, not only the palette.');
    self::assertNull($this->resolve('color', self::value('primary')), 'A hexadecimal code, not a name.');
    self::assertNull($this->resolve('color', self::value('#ff0000; background:url(x)')));
    self::assertNull($this->resolve('color', self::value('#ff00')));

    self::assertSame(['#ff0000', '#00f'], ColorType::palette('#FF0000, #00f; red #ff0000'), 'Hexadecimal codes, each one once.');
    self::assertSame(['#00ff00'], ColorType::palette(['#00ff00', 'green', 3]));
  }

  /**
   * testTheChoice
   *
   * @return void
   */
  public function testTheChoice(): void
  {
    $choices = ['choices' => ['primary' => 'Primary', 'secondary' => 'Secondary', 'tertiary' => ['not', 'a', 'label']]];
    $value = self::value();
    $value->setDataValue(ChoiceType::DATA_CHOICE, 'secondary');
    $choice = $this->resolve('choice', $value, $choices);
    self::assertInstanceOf(Choice::class, $choice);
    self::assertSame(['secondary'], $choice->values);
    self::assertSame('secondary', $choice->getValue());
    self::assertSame('Secondary', $choice->getLabel());
    self::assertTrue($choice->has('secondary'));
    self::assertSame('secondary', (string) $choice);

    $value->setDataValue(ChoiceType::DATA_CHOICE, ['tertiary', 'unknown', 'primary', 'primary', ['nested']]);
    $multiple = $this->resolve('choice', $value, ['multiple' => true] + $choices);
    self::assertInstanceOf(Choice::class, $multiple);
    self::assertSame(['tertiary', 'primary'], $multiple->values, 'Only the choices of the options, once.');
    self::assertSame(['primary' => 'Primary', 'tertiary' => 'tertiary'], $multiple->labels, 'A label that is not a text: the value.');
    $single = $this->resolve('choice', $value, $choices);
    self::assertInstanceOf(Choice::class, $single);
    self::assertSame(['tertiary'], $single->values, 'Not multiple: the first one.');

    $value->setDataValue(ChoiceType::DATA_CHOICE, 'unknown');
    self::assertNull($this->resolve('choice', $value, $choices));
    self::assertNull($this->resolve('choice', self::value(), $choices));
  }

  /**
   * testTheSwitch
   *
   * @return void
   */
  public function testTheSwitch(): void
  {
    foreach (['1', 'true', 'ON', 'yes'] as $on)
    {
      self::assertTrue($this->resolve('switch', self::value($on)), $on);
    }
    foreach (['0', 'false', 'no', ''] as $off)
    {
      self::assertFalse($this->resolve('switch', self::value($off)), $off);
    }
    self::assertFalse($this->resolve('switch', null), 'No value: false, never null.');
  }

  /**
   * testTheLinksOfTheSimpleTypes
   *
   * @return void
   */
  public function testTheLinksOfTheSimpleTypes(): void
  {
    $email = $this->resolve('email', self::value(' contact@example.com '));
    self::assertInstanceOf(Link::class, $email);
    self::assertSame('mailto:contact@example.com', $email->getHref());
    self::assertSame('contact@example.com', $email->label);
    self::assertNull($this->resolve('email', self::value('not an email')));

    $phone = $this->resolve('phone', self::value('+33 (0)1 02 03 04 05'));
    self::assertInstanceOf(Link::class, $phone);
    self::assertSame('tel:+330102030405', $phone->getHref());
    self::assertSame('+33 (0)1 02 03 04 05', $phone->label);
    self::assertNull($this->resolve('phone', self::value('no digit')));
    $international = self::value('01 02 03 04 05');
    $international->setDataValue(PhoneType::DATA_FULL, '+33102030405');
    $phone = $this->resolve('phone', $international);
    self::assertInstanceOf(Link::class, $phone);
    self::assertSame('tel:+33102030405', $phone->getHref(), 'The international number of the phone script.');
    self::assertSame('01 02 03 04 05', $phone->label, 'The label: the number typed.');

    $url = $this->resolve('url', self::value('www.example.com/page'));
    self::assertInstanceOf(Link::class, $url);
    self::assertSame('https://www.example.com/page', $url->getHref());
    self::assertNull($this->resolve('url', self::value('javascript:alert(1)')));
  }

  /**
   * testTheImageAndTheFile
   *
   * @return void
   */
  public function testTheImageAndTheFile(): void
  {
    $value = self::value();
    $value->setImage('photo.jpg')->setImageAlt('A photo')->setImageReelname('my-photo.jpg')->setFile('cv.PDF')->setFileReelname('my-cv.pdf');

    $image = $this->resolve('image', $value);
    self::assertInstanceOf(Image::class, $image);
    self::assertSame("/thumbnail/original/resize-ratio/x/{$value->getId()}/photo.jpg", $image->url);
    self::assertSame("/thumbnail/__AUSTRAL_TYPE__/__AUSTRAL_MODE__-__AUSTRAL_MODE__/__AUSTRAL_WIDTH__x__AUSTRAL_HEIGHT__/{$value->getId()}/photo.jpg", $image->urlPattern);
    self::assertSame('A photo', $image->alt);
    self::assertSame('my-photo.jpg', $image->name);
    self::assertSame('jpg', $image->extension);

    $file = $this->resolve('file', $value);
    self::assertInstanceOf(File::class, $file);
    self::assertSame("/download/{$value->getId()}/cv.PDF", $file->url);
    self::assertSame('my-cv.pdf', $file->name);
    self::assertSame('pdf', $file->extension);

    self::assertNull($this->resolve('image', self::value()));
    self::assertNull($this->resolve('file', self::value()));
  }

  /**
   * @return iterable<string, array{string, string|null, string|null}>
   */
  public static function videos(): iterable
  {
    yield 'youtube watch' => ['https://www.youtube.com/watch?v=abcdefghijk&t=10', Video::PROVIDER_YOUTUBE, 'abcdefghijk'];
    yield 'youtube short link' => ['https://youtu.be/abcdefghijk', Video::PROVIDER_YOUTUBE, 'abcdefghijk'];
    yield 'youtube embed' => ['https://www.youtube.com/embed/abcdefghijk', Video::PROVIDER_YOUTUBE, 'abcdefghijk'];
    yield 'youtube shorts' => ['https://youtube.com/shorts/abcdefghijk', Video::PROVIDER_YOUTUBE, 'abcdefghijk'];
    yield 'youtube nocookie' => ['https://www.youtube-nocookie.com/embed/abcdefghijk', Video::PROVIDER_YOUTUBE, 'abcdefghijk'];
    yield 'youtube protocol relative' => ['//www.youtube.com/embed/abcdefghijk', Video::PROVIDER_YOUTUBE, 'abcdefghijk'];
    yield 'vimeo page' => ['https://vimeo.com/123456', Video::PROVIDER_VIMEO, '123456'];
    yield 'vimeo channel' => ['https://vimeo.com/channels/staff/123456', Video::PROVIDER_VIMEO, '123456'];
    yield 'vimeo player' => ['https://player.vimeo.com/video/123456?h=1', Video::PROVIDER_VIMEO, '123456'];
    yield 'youtube id too short' => ['https://www.youtube.com/watch?v=abc', null, null];
    yield 'youtube on another host' => ['https://youtube.evil.example/watch?v=abcdefghijk', null, null];
    yield 'javascript' => ['javascript:alert(1)', null, null];
    yield 'credentials' => ['https://user:pw@www.youtube.com/watch?v=abcdefghijk', null, null];
    yield 'quote' => ['https://www.youtube.com/watch?v=abcdefghijk"onload="x', null, null];
    yield 'not a video' => ['https://www.example.com/page', null, null];
  }

  /**
   * testTheVideo
   * The URL is parsed without network: YouTube and Vimeo give their id and their privacy player.
   *
   * @param string      $url
   * @param string|null $provider
   * @param string|null $id
   *
   * @return void
   */
  #[DataProvider('videos')]
  public function testTheVideo(string $url, ?string $provider, ?string $id): void
  {
    $video = $this->resolve('video', self::value($url), ['ratio' => 'widescreen']);

    if (null === $provider)
    {
      self::assertNull($video);

      return;
    }
    self::assertInstanceOf(Video::class, $video);
    self::assertSame($provider, $video->provider);
    self::assertSame($id, $video->id);
    self::assertSame('widescreen', $video->ratio);
    self::assertTrue($video->isEmbedded());
    self::assertSame(Video::PROVIDER_YOUTUBE === $provider ? "https://www.youtube-nocookie.com/embed/{$id}" : "https://player.vimeo.com/video/{$id}", $video->embedUrl);
  }

  /**
   * testTheMetadataOfAVideo
   * The title and the thumbnail given by oEmbed when the value was saved; a thumbnail that is not https is dropped.
   *
   * @return void
   */
  public function testTheMetadataOfAVideo(): void
  {
    $value = self::value('https://youtu.be/abcdefghijk');
    $video = $this->resolve('video', $value);
    self::assertInstanceOf(Video::class, $video);
    self::assertSame('https://i.ytimg.com/vi/abcdefghijk/hqdefault.jpg', $video->thumbnail, 'The thumbnail of YouTube by default.');
    self::assertNull($video->title);

    $value->setData(['title' => 'My video', 'thumbnail' => 'https://i.ytimg.com/vi/abcdefghijk/maxres.jpg']);
    $video = $this->resolve('video', $value);
    self::assertInstanceOf(Video::class, $video);
    self::assertSame('My video', $video->title);
    self::assertSame('https://i.ytimg.com/vi/abcdefghijk/maxres.jpg', $video->thumbnail);

    $value->setDataValue('thumbnail', 'javascript:alert(1)');
    $video = $this->resolve('video', $value);
    self::assertInstanceOf(Video::class, $video);
    self::assertSame('https://i.ytimg.com/vi/abcdefghijk/hqdefault.jpg', $video->thumbnail);
    self::assertNull($this->resolve('video', self::value('https://vimeo.com/42'))?->thumbnail, 'Vimeo: no thumbnail without oEmbed.');
  }

  /**
   * testAVideoFileIsOnAnAllowedHost
   * The security watch list asks to re-validate the URL of a video at render with embed.allowed_hosts, and the
   * message of VideoType::normalize() says "a video file on an allowed host".
   *
   * @return void
   */
  public function testAVideoFileIsOnAnAllowedHost(): void
  {
    $hls = $this->resolve('video', self::value('https://www.youtube.com/live/stream.m3u8'));
    self::assertInstanceOf(Video::class, $hls);
    self::assertSame(Video::PROVIDER_HLS, $hls->provider);
    self::assertFalse($hls->isEmbedded());
    $file = $this->resolve('video', self::value('https://player.vimeo.com/external/movie.MP4'));
    self::assertInstanceOf(Video::class, $file);
    self::assertSame(Video::PROVIDER_FILE, $file->provider);

    self::assertNull($this->resolve('video', self::value('https://evil.example/movie.mp4')), 'A video file on a host that is not allowed.');
    self::assertNull($this->resolve('video', self::value('http://evil.example/live.m3u8')), 'A HLS stream on a host that is not allowed.');
    self::assertNull($this->resolve('video', self::value('http://www.youtube.com/movie.mp4')), 'A video file over http.');

    // Dot segments, even on an allowed host
    foreach (['https://www.youtube.com/a/../movie.mp4' => 'https://www.youtube.com/a/movie.mp4', 'https://www.youtube.com/a/%2e%2e/live.m3u8' => 'https://www.youtube.com/a/live.m3u8', 'https://www.youtube.com/./movie.mp4' => 'https://www.youtube.com/movie.mp4'] as $url => $valid)
    {
      self::assertNull($this->resolve('video', self::value($url)), $url);
      $video = $this->resolve('video', self::value($valid));
      self::assertInstanceOf(Video::class, $video, $valid);
      self::assertSame($valid, $video->url);
    }
  }

  /**
   * testAVideoFileOfTheSite
   * A path of the site; an https URL only on a host of embed.allowed_hosts, never the host of the request (Host
   * header).
   *
   * @return void
   */
  public function testAVideoFileOfTheSite(): void
  {
    $local = $this->resolve('video', self::value('/uploads/videos/movie.mp4'));
    self::assertInstanceOf(Video::class, $local);
    self::assertSame(Video::PROVIDER_FILE, $local->provider);
    self::assertSame('/uploads/videos/movie.mp4', $local->url);
    self::assertInstanceOf(Video::class, $this->resolve('video', self::value('/live/stream.m3u8?token=1')));
    self::assertNull($this->resolve('video', self::value('/uploads/../config/movie.mp4')), 'Dot segments.');
    self::assertNull($this->resolve('video', self::value('/uploads/%2e%2e/movie.mp4')), 'Encoded dot segments.');
    self::assertNull($this->resolve('video', self::value('/uploads/movie.txt')), 'Not a video file.');
    self::assertNull($this->resolve('video', self::value('/uploads/my movie.mp4')));

    self::assertNull($this->resolve('video', self::value('https://www.example.com/movie.mp4')), 'A host that is not allowed.');
    $parser = new VideoUrlParser(new EmbedUrlValidator(['www.example.com']));
    self::assertSame(Video::PROVIDER_FILE, $parser->parse('https://www.example.com/movie.mp4')?->provider, 'A host of embed.allowed_hosts.');
    self::assertSame(Video::PROVIDER_HLS, $parser->parse('https://WWW.EXAMPLE.COM/live/stream.m3u8')?->provider);
    self::assertNull($parser->parse('http://www.example.com/movie.mp4'), 'https only.');
    self::assertNull($parser->parse('https://other.example.com/movie.mp4'));
    self::assertSame('/movie.mp4', $parser->parse('/movie.mp4')?->url);

    $youtube = $this->resolve('video', self::value('http://www.youtube.com/watch?v=abcdefghijk'));
    self::assertInstanceOf(Video::class, $youtube);
    self::assertSame('https://www.youtube-nocookie.com/embed/abcdefghijk', $youtube->embedUrl, 'http accepted, the player in https.');
    $validator = new EmbedUrlValidator(['www.youtube.com']);
    self::assertTrue($validator->isAllowedHost('WWW.YOUTUBE.COM'));
    self::assertFalse($validator->isAllowedHost('youtube.com'));
    self::assertTrue(EmbedUrlValidator::hasDotSegment('/a/./b'));
    self::assertTrue(EmbedUrlValidator::hasDotSegment('/a\\..\\b'));
    self::assertFalse(EmbedUrlValidator::hasDotSegment('/a/..b/c.d'));
  }

  /**
   * testAVideoIsNormalisedWhenItIsSaved
   *
   * @return void
   */
  public function testAVideoIsNormalisedWhenItIsSaved(): void
  {
    $value = self::value(' https://youtu.be/abcdefghijk ');
    $this->normalize('video', $value);
    self::assertSame('https://youtu.be/abcdefghijk', $value->getContent());
    self::assertSame('youtube', $value->getDataValue('provider'));

    $empty = self::value('  ');
    $this->normalize('video', $empty);
    self::assertNull($empty->getContent());

    $this->expectException(InvalidFieldValueException::class);
    $this->expectExceptionMessage('The URL "https://www.example.com/page" is not a video');
    $this->normalize('video', self::value('https://www.example.com/page'));
  }

  /**
   * @return iterable<string, array{string, string|null}>
   */
  public static function embeds(): iterable
  {
    yield 'openstreetmap' => ['https://www.openstreetmap.org/export/embed.html?bbox=1', 'www.openstreetmap.org'];
    yield 'google maps' => ['https://www.google.com/maps/embed?pb=1', 'www.google.com'];
    yield 'google search' => ['https://www.google.com/search?q=x', null];
    yield 'google with port' => ['https://www.google.com:8443/maps/embed?pb=1', null];
    yield 'other host' => ['https://evil.example/embed', null];
    yield 'uppercase host' => ['https://WWW.OPENSTREETMAP.ORG/export/embed.html', 'www.openstreetmap.org'];
    yield 'credentials' => ['https://user@www.openstreetmap.org/export/embed.html', null];
    yield 'javascript' => ['javascript:alert(1)', null];
    yield 'html' => ['<iframe src="https://www.openstreetmap.org/"></iframe>', null];
    yield 'ftp' => ['ftp://www.openstreetmap.org/x', null];
    yield 'http' => ['http://www.openstreetmap.org/export/embed.html', null];
    yield 'google maps prefix' => ['https://www.google.com/maps/embedfoo', null];
    yield 'google maps sub path' => ['https://www.google.com/maps/embed/v1/place?q=x', 'www.google.com'];
    yield 'google maps exact' => ['https://www.google.com/maps/embed', 'www.google.com'];
    yield 'dot segments' => ['https://www.google.com/maps/embed/../search', null];
    yield 'encoded dot segments' => ['https://www.google.com/maps/embed/%2e%2e/search', null];
    yield 'encoded dot segment' => ['https://www.openstreetmap.org/%2E/x', null];
  }

  /**
   * testTheEmbed
   * The URL of an embed is checked at render: allowed hosts only, www.google.com only for /maps/embed.
   *
   * @param string      $url
   * @param string|null $host
   *
   * @return void
   */
  #[DataProvider('embeds')]
  public function testTheEmbed(string $url, ?string $host): void
  {
    $value = self::value($url);
    $value->setDataValue('title', 'Map');
    $embed = $this->resolve('embed', $value, ['ratio' => 'square']);

    if (null === $host)
    {
      self::assertNull($embed);
      try
      {
        $this->normalize('embed', $value);
        self::fail('The URL is refused when it is saved.');
      }
      catch (InvalidFieldValueException $exception)
      {
        self::assertStringContainsString('cannot be embedded', $exception->getMessage());
      }

      return;
    }
    self::assertInstanceOf(Embed::class, $embed);
    self::assertSame($host, $embed->host);
    self::assertSame('Map', $embed->title);
    self::assertSame('square', $embed->ratio);
    $this->normalize('embed', $value);
    self::assertSame($url, $value->getContent());
  }

  /**
   * testTheAddress
   *
   * @return void
   */
  public function testTheAddress(): void
  {
    $value = self::value();
    $value->setDataValue(AddressType::DATA_ADDRESS, ['street' => ' 1 rue de la Paix ', 'postcode' => '44000', 'city' => 'Nantes', 'country' => '', 'latitude' => '47,21', 'longitude' => -1.55, 'other' => 'x']);
    $address = $this->resolve('address', $value, ['ratio' => 'landscape']);
    self::assertInstanceOf(Address::class, $address);
    self::assertSame('1 rue de la Paix', $address->street);
    self::assertNull($address->country);
    self::assertSame(47.21, $address->latitude);
    self::assertSame(-1.55, $address->longitude);
    self::assertTrue($address->hasCoordinates());
    self::assertSame(['1 rue de la Paix', '44000 Nantes'], $address->getLines());
    self::assertSame('landscape', $address->ratio);

    $value->setDataValue(AddressType::DATA_ADDRESS, ['city' => 'Nantes', 'latitude' => 91, 'longitude' => 10]);
    $address = $this->resolve('address', $value);
    self::assertInstanceOf(Address::class, $address);
    self::assertNull($address->latitude, 'Out of range: no coordinates.');
    self::assertNull($address->longitude, 'A coordinate alone is dropped.');
    self::assertFalse($address->hasCoordinates());

    $value->setDataValue(AddressType::DATA_ADDRESS, ['latitude' => 47.2, 'longitude' => -1.5]);
    self::assertInstanceOf(Address::class, $this->resolve('address', $value), 'Only coordinates.');
    $value->setDataValue(AddressType::DATA_ADDRESS, ['latitude' => 47.2]);
    self::assertNull($this->resolve('address', $value));
    $value->setDataValue(AddressType::DATA_ADDRESS, 'not an array');
    self::assertNull($this->resolve('address', $value));
  }

  /**
   * testTheAddressIsNormalisedWhenItIsSaved
   *
   * @return void
   */
  public function testTheAddressIsNormalisedWhenItIsSaved(): void
  {
    $value = self::value();
    $value->setDataValue(AddressType::DATA_ADDRESS, ['street' => ' 1 rue ', 'city' => '', 'latitude' => '47,2', 'longitude' => '', 'other' => 'dropped']);
    $this->normalize('address', $value);
    self::assertSame(['street' => '1 rue', 'latitude' => 47.2], $value->getDataValue(AddressType::DATA_ADDRESS));

    $value->setDataValue(AddressType::DATA_ADDRESS, []);
    $this->normalize('address', $value);
    self::assertNull($value->getDataValue(AddressType::DATA_ADDRESS));

    foreach (['latitude' => '90.5', 'longitude' => '-181'] as $key => $coordinate)
    {
      $value->setDataValue(AddressType::DATA_ADDRESS, [$key => $coordinate]);
      try
      {
        $this->normalize('address', $value);
        self::fail("The {$key} is out of range.");
      }
      catch (InvalidFieldValueException $exception)
      {
        self::assertSame("The {$key} of the address is not valid.", $exception->getMessage());
      }
    }
  }

  /**
   * @return iterable<string, array{string, string|null, string|null}>
   */
  public static function objectKeys(): iterable
  {
    yield 'class:id' => ['Page:12', null, 'Page:12'];
    yield 'class::id of 3.x' => ['Page::12', null, null];
    yield 'namespaced class' => ['App\\Entity\\Page:abc-1', null, null];
    yield 'id with the class of the options' => ['12', 'Page', 'Page:12'];
    yield 'id with the full class of the options' => ['12', 'App\\Entity\\Page', 'App\\Entity\\Page:12'];
    yield 'class of the options of 3.x (Name::Class)' => ['12', 'pages::Page', null];
    yield 'class all of the options' => ['12', 'all', null];
    yield 'id without class' => ['12', null, null];
    yield 'invalid id' => ['Page:1 2', null, null];
    yield 'invalid class' => ['Pa-ge:12', null, null];
    yield 'not a target' => ['Product:12', null, null];
    yield 'target not for objects' => ['Secret:12', null, null];
    yield 'other class than the options' => ['News:12', 'Page', null];
    yield 'the class of the options is not in the key' => ['Page:12', 'Page', null];
    yield 'nor the one of 3.x' => ['Page::12', 'App\\Entity\\Page', null];
  }

  /**
   * testTheObject
   *
   * @param string      $key
   * @param string|null $entityClass
   * @param string|null $expected
   *
   * @return void
   */
  #[DataProvider('objectKeys')]
  public function testTheObject(string $key, ?string $entityClass, ?string $expected): void
  {
    $value = self::value();
    $value->setDataValue(ObjectType::DATA_OBJECT, $key);

    $reference = $this->resolve('object', $value, ['entityClass' => $entityClass]);

    self::assertSame($expected, null !== $reference ? (string) $reference : null);
    if ($reference instanceof ObjectRef)
    {
      self::assertSame(explode(':', (string) $expected, 2), [$reference->class, $reference->id]);
    }
  }

  /**
   * testTheObjects
   *
   * @return void
   */
  public function testTheObjects(): void
  {
    $value = self::value();
    $value->setDataValue(ObjectsType::DATA_OBJECTS, ['Page:1', 'Page:1', 'Page::4', 'News:2', 'Product:3', 'Secret:4', 'invalid key', ['nested']]);

    $references = $this->resolve('objects', $value);
    self::assertIsArray($references);
    self::assertSame(['Page:1', 'News:2'], array_map('strval', $references), 'Once each, the invalid keys and the classes that are not object targets are dropped.');
    self::assertSame([], $this->resolve('objects', null));
    $value->setDataValue(ObjectsType::DATA_OBJECTS, ['1', '2']);
    $references = $this->resolve('objects', $value, ['entityClass' => 'News']);
    self::assertIsArray($references);
    self::assertSame(['News:1', 'News:2'], array_map('strval', $references));
    $value->setDataValue(ObjectsType::DATA_OBJECTS, ['News:1', '2']);
    $references = $this->resolve('objects', $value, ['entityClass' => 'News']);
    self::assertIsArray($references);
    self::assertSame(['News:2'], array_map('strval', $references), 'The class of the field is not in the key.');
  }

  /**
   * testAnObjectKeyThatTheAdminDoesNotFindIsInTheLogs
   *
   * @return void
   */
  public function testAnObjectKeyThatTheAdminDoesNotFindIsInTheLogs(): void
  {
    $logger = new ArrayLogger();
    $targets = TargetList::targets([new Target('App\\Entity\\Page', 'page')]); // @phpstan-ignore argument.type (a class that is not loaded)
    $field = new EditorComponentType();
    $field->setKeyname('recipe')->setType('object');
    $value = self::value();

    self::assertNull(new ObjectType($targets, $logger)->resolve($value->setDataValue(ObjectType::DATA_OBJECT, 'Page:12'), new FieldContext($field, ['entityClass' => 'Page'])));
    self::assertSame([], new ObjectsType($targets, $logger)->resolve($value->setDataValue(ObjectsType::DATA_OBJECTS, ['Page::13', 'Page:14x!']), new FieldContext($field, ['entityClass' => null])));
    self::assertSame([
      'Content block: the object "Page:12" of the field recipe is ignored, "<id>" of a target with object: true is expected.',
      'Content block: the object "Page::13" of the field recipe is ignored, "<Class>:<id>" of a target with object: true is expected.',
      'Content block: the object "Page:14x!" of the field recipe is ignored, "<Class>:<id>" of a target with object: true is expected.',
    ], $logger->messages('warning'));
    self::assertNotNull(new ObjectType($targets, $logger)->resolve($value->setDataValue(ObjectType::DATA_OBJECT, '12'), new FieldContext($field, ['entityClass' => 'Page'])));
    self::assertCount(3, $logger->messages('warning'));
  }

  /**
   * testTheGraphicItem
   *
   * @return void
   */
  public function testTheGraphicItem(): void
  {
    $item = $this->resolve('graphicItem', self::value('austral-picto/arrow-right'));
    self::assertInstanceOf(GraphicItem::class, $item);
    self::assertSame('austral-picto/arrow-right', $item->keyname);
    self::assertSame('austral-picto/arrow-right', (string) $item);
    self::assertNull($this->resolve('graphicItem', self::value('../../etc/passwd')));
    self::assertNull($this->resolve('graphicItem', self::value('<svg onload=x>')));
  }

  /**
   * testTheListsAndTheGroups
   * The rows are given by the tree builder (FieldContext::rows()): a list keeps them all (max), a group the first.
   *
   * @return void
   */
  public function testTheListsAndTheGroups(): void
  {
    $rows = [['title' => 'One'], ['title' => 'Two'], ['title' => 'Three']];
    $context = static fn (array $options = []): FieldContext => new FieldContext(self::field('list'), $options + ['min' => null, 'max' => null], null, static fn (): array => $rows);

    self::assertSame($rows, $this->types->get('list')->resolve(self::value(), $context()));
    self::assertSame([['title' => 'One'], ['title' => 'Two']], $this->types->get('list')->resolve(self::value(), $context(['max' => 2])));
    self::assertSame([], $this->types->get('list')->resolve(null, $context()), 'No value: an empty list.');
    self::assertSame(['title' => 'One'], $this->types->get('group')->resolve(self::value(), $context()));
    self::assertNull($this->types->get('group')->resolve(self::value(), new FieldContext(self::field('group'))));
    self::assertNull($this->types->get('separate')->resolve(self::value('x'), new FieldContext(self::field('separate'))));
  }

  /**
   * field
   *
   * @param string               $type
   * @param array<string, mixed> $options
   *
   * @return EditorComponentType
   */
  private static function field(string $type, array $options = []): EditorComponentType
  {
    $field = new EditorComponentType();
    $field->setKeyname('field')->setName('Field')->setType($type)->setOptions($options);

    return $field;
  }

  /**
   * value
   *
   * @param string|null $content
   *
   * @return ComponentValue
   */
  private static function value(?string $content = null): ComponentValue
  {
    $value = new ComponentValue();
    $value->setContent($content);

    return $value;
  }

  /**
   * resolve
   * The value of a field type, with the options of the field resolved as by the tree builder.
   *
   * @param string               $type
   * @param ComponentValue|null  $value
   * @param array<string, mixed> $options
   *
   * @return mixed
   */
  private function resolve(string $type, ?ComponentValue $value, array $options = []): mixed
  {
    $fieldType = $this->types->get($type);

    return $fieldType->resolve($value, new FieldContext(self::field($type, $options), $this->types->resolveOptions($fieldType, self::field($type, $options))));
  }

  /**
   * normalize
   *
   * @param string         $type
   * @param ComponentValue $value
   *
   * @return void
   */
  private function normalize(string $type, ComponentValue $value): void
  {
    $fieldType = $this->types->get($type);
    $fieldType->normalize($value, new FieldContext(self::field($type), $this->types->resolveOptions($fieldType, self::field($type))));
  }
}
