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

namespace Austral\ContentBlockBundle\Bridge\Admin\Editor;

use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;

/**
 * Austral Editor Texts.
 *
 * The texts of the EditorComponents and of their fields in the language of the interface of the admin: the name and
 * the description of a component, the labels of its variants, the name of a field, the labels of its choices; the
 * name of a Library (its reference translation). The texts as typed are in the
 * first language of the interface (austral_admin.languages.interface); the other languages read the column
 * translations of the entity, the text as typed when it has none.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EditorTexts
{
  /**
   * EditorTexts constructor
   *
   * @param LocaleAwareInterface $translator the locale of the request (the language of the interface)
   * @param list<string>         $languages  austral_admin.languages.interface, the first one by default
   */
  public function __construct(
    private readonly LocaleAwareInterface $translator,
    private readonly array $languages = [],
  ) {
  }

  /**
   * languages
   * The languages of the interface whose texts are translated: all but the first one.
   *
   * @return list<string>
   */
  public function languages(): array
  {
    return \array_slice($this->languages, 1);
  }

  /**
   * name
   * The name of a component or of a field, its keyname when it has none.
   *
   * @param EditorComponentInterface|EditorComponentTypeInterface $model
   *
   * @return string
   */
  public function name(EditorComponentInterface|EditorComponentTypeInterface $model): string
  {
    $name = $this->translation($model)['name'] ?? null;

    return \is_string($name) && '' !== $name ? $name : (string) ($model->getName() ?? $model->getKeyname() ?? '');
  }

  /**
   * description
   * The description of a component, null when it has none.
   *
   * @param EditorComponentInterface $component
   *
   * @return string|null
   */
  public function description(EditorComponentInterface $component): ?string
  {
    $description = $this->translation($component)['description'] ?? null;
    if (\is_string($description) && '' !== $description)
    {
      return $description;
    }

    return '' !== (string) $component->getDescription() ? $component->getDescription() : null;
  }

  /**
   * libraryName
   * The name of a Library: the name of its reference translation, its keyname when it has none.
   *
   * @param LibraryInterface $library
   *
   * @return string
   */
  public function libraryName(LibraryInterface $library): string
  {
    $translation = $library instanceof TranslateMasterInterface ? $library->getTranslateReferent() : null;
    $name = null !== $translation && method_exists($translation, 'getName') ? $translation->getName() : null;

    return \is_string($name) && '' !== $name ? $name : (string) $library->getKeyname();
  }

  /**
   * variants
   * The labels of the variants of a component, by keyname.
   *
   * @param EditorComponentInterface $component
   *
   * @return array<string, string>
   */
  public function variants(EditorComponentInterface $component): array
  {
    $translated = $this->translation($component)['variants'] ?? [];
    $labels = [];
    foreach ($component->getVariants() as $keyname => $variant)
    {
      $label = $translated[$keyname] ?? null;
      $labels[(string) $keyname] = \is_string($label) && '' !== $label ? $label : ('' !== $variant['label'] ? $variant['label'] : (string) $keyname);
    }

    return $labels;
  }

  /**
   * choices
   * The labels of the choices of a field (value => label).
   *
   * @param EditorComponentTypeInterface $field
   * @param array<mixed>                 $choices value => label as typed (option choices)
   *
   * @return array<string, string>
   */
  public function choices(EditorComponentTypeInterface $field, array $choices): array
  {
    $translated = $this->translation($field)['choices'] ?? [];
    $labels = [];
    foreach ($choices as $value => $label)
    {
      $translation = $translated[$value] ?? null;
      $labels[(string) $value] = \is_string($translation) && '' !== $translation ? $translation : (\is_scalar($label) ? (string) $label : (string) $value);
    }

    return $labels;
  }

  /**
   * with
   * The translations of an entity with one text of a language set (an empty text removes it; a language without text
   * is removed).
   *
   * @param array<string, array<string, mixed>> $translations
   * @param string                              $language
   * @param string                              $key          name, description, variants or choices
   * @param string|array<string, string>|null   $text         a text, or the texts of the variants / choices by key
   *
   * @return array<string, array<string, mixed>>
   */
  public static function with(array $translations, string $language, string $key, string|array|null $text): array
  {
    $text = \is_array($text) ? array_filter(array_map(trim(...), $text), static fn (string $label): bool => '' !== $label) : trim((string) $text);
    if ('' === $text || [] === $text)
    {
      unset($translations[$language][$key]);
    }
    else
    {
      $translations[$language][$key] = $text;
    }
    if ([] === ($translations[$language] ?? []))
    {
      unset($translations[$language]);
    }

    return $translations;
  }

  /**
   * translation
   * The texts of an entity in the language of the request, none in the first language of the interface.
   *
   * @param EditorComponentInterface|EditorComponentTypeInterface $model
   *
   * @return array<string, mixed>
   */
  private function translation(EditorComponentInterface|EditorComponentTypeInterface $model): array
  {
    $locale = $this->translator->getLocale();
    if (!\in_array($locale, $this->languages(), true))
    {
      return [];
    }

    return $model->getTranslations()[$locale] ?? [];
  }
}
