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

namespace Austral\ContentBlockBundle\Tests\Bridge\Admin\Editor;

use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorTexts;
use Austral\ContentBlockBundle\Bridge\Admin\Model\VariantModel;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponent;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\EditorComponentType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\LocaleAwareInterface;

/**
 * The texts of the EditorComponents in the language of the interface: the texts as typed in the first language, the
 * translations in the others, the texts as typed without translation.
 */
#[CoversClass(EditorTexts::class)]
#[CoversClass(VariantModel::class)]
final class EditorTextsTest extends TestCase
{
  /**
   * testTheTextsAreInTheLanguageOfTheInterface
   *
   * @return void
   */
  public function testTheTextsAreInTheLanguageOfTheInterface(): void
  {
    $component = new EditorComponent();
    $component->setKeyname('title')->setName('Title')->setVariants([
      'simple' => ['label' => 'Simple', 'default' => true],
      'wide' => ['label' => 'Wide', 'default' => false],
      'small' => ['label' => '', 'default' => false],
    ])->setTranslations(['fr' => ['name' => 'Titre', 'variants' => ['wide' => 'Large']], 'en' => ['name' => 'Ignored']]);
    $field = new EditorComponentType();
    $field->setKeyname('align')->setName('Alignment')->setTranslations(['fr' => ['name' => 'Alignement', 'choices' => ['left' => 'Gauche']]]);

    $french = new EditorTexts($this->locale('fr'), ['en', 'fr']);
    self::assertSame(['fr'], $french->languages(), 'The languages translated: all but the first one.');
    self::assertSame('Titre', $french->name($component));
    self::assertSame('Alignement', $french->name($field));
    self::assertSame(['simple' => 'Simple', 'wide' => 'Large', 'small' => 'small'], $french->variants($component), 'The label as typed, the keyname without label.');
    self::assertSame(['left' => 'Gauche', 'right' => 'Right'], $french->choices($field, ['left' => 'Left', 'right' => 'Right']));

    $english = new EditorTexts($this->locale('en'), ['en', 'fr']);
    self::assertSame('Title', $english->name($component), 'The first language: the text as typed, a translation in it is ignored.');
    self::assertSame(['simple' => 'Simple', 'wide' => 'Wide', 'small' => 'small'], $english->variants($component));
    self::assertSame(['left' => 'Left'], $english->choices($field, ['left' => 'Left']));

    $component->setDescription('A title of a section.')->setTranslations(['fr' => ['description' => 'Un titre de section']]);
    self::assertSame('Un titre de section', $french->description($component));
    self::assertSame('A title of a section.', $english->description($component));
    $component->setTranslations([]);
    self::assertSame('A title of a section.', $french->description($component), 'Without translation: as typed.');
    $component->setDescription(null);
    self::assertNull($french->description($component), 'No description.');

    $field->setName(null);
    self::assertSame('align', $english->name($field), 'Without name: the keyname.');
    self::assertSame('Title', new EditorTexts($this->locale('de'), ['en', 'fr'])->name($component), 'A language that is not one of the interface.');
    self::assertSame([], new EditorTexts($this->locale('fr'), ['fr'])->languages(), 'One language: nothing to translate.');
  }

  /**
   * testATextOfALanguageIsSetOrRemoved
   *
   * @return void
   */
  public function testATextOfALanguageIsSetOrRemoved(): void
  {
    $translations = EditorTexts::with([], 'fr', 'name', ' Titre ');
    self::assertSame(['fr' => ['name' => 'Titre']], $translations);
    $translations = EditorTexts::with($translations, 'fr', 'variants', ['wide' => 'Large', 'small' => ' ']);
    self::assertSame(['fr' => ['name' => 'Titre', 'variants' => ['wide' => 'Large']]], $translations, 'An empty label is left out.');
    $translations = EditorTexts::with($translations, 'fr', 'name', '');
    self::assertSame(['fr' => ['variants' => ['wide' => 'Large']]], $translations);
    self::assertSame([], EditorTexts::with($translations, 'fr', 'variants', []), 'A language without text is removed.');
  }

  /**
   * testTheVariantsKeepTheirLabelsInTheOtherLanguages
   *
   * @return void
   */
  public function testTheVariantsKeepTheirLabelsInTheOtherLanguages(): void
  {
    $models = VariantModel::fromArray(['simple' => ['label' => 'Simple', 'default' => true], 'wide' => ['label' => 'Wide', 'default' => false]], ['fr' => ['variants' => ['wide' => 'Large']]]);
    self::assertSame([[], ['fr' => 'Large']], [$models[0]->labels, $models[1]->labels]);

    $models[0]->labels['fr'] = 'Simple FR';
    $models[1]->keyname = ' WIDE ';
    self::assertSame(['simple' => 'Simple FR', 'wide' => 'Large'], VariantModel::labels($models, 'fr'), 'By the keyname of toArray().');
    self::assertSame([], VariantModel::labels($models, 'de'));
  }

  /**
   * locale
   *
   * @param string $locale
   *
   * @return LocaleAwareInterface
   */
  private function locale(string $locale): LocaleAwareInterface
  {
    return new class($locale) implements LocaleAwareInterface {
      /**
       * constructor
       *
       * @param string $locale
       */
      public function __construct(private string $locale)
      {
      }

      /**
       * {@inheritDoc}
       */
      public function setLocale(string $locale): void
      {
        $this->locale = $locale;
      }

      /**
       * {@inheritDoc}
       */
      public function getLocale(): string
      {
        return $this->locale;
      }
    };
  }
}
