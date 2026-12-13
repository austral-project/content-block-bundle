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

namespace Austral\ContentBlockBundle\Bridge\Admin\Admin;

use Austral\ContentBlockBundle\Entity\Interfaces\LibraryTranslateInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\NavigationTranslateInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\FormBundle\Field\ChoiceField;
use Austral\FormBundle\Field\TextField;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Austral Translated Fields Trait.
 *
 * The fields of the Library and Navigation modules written into the current translation of the master (the language
 * of the form): its name and its state.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
trait TranslatedFieldsTrait
{
  /**
   * translatedName
   *
   * @return TextField
   */
  private static function translatedName(): TextField
  {
    return TextField::create('name', [
      'required' => true,
      'constraints' => [new NotBlank(message: 'errors.required')],
      'getter' => static fn (TranslateMasterInterface $master): ?string => self::translation($master)?->getName(),
      'setter' => static function (TranslateMasterInterface $master, mixed $name): void {
        self::translation($master)?->setName(\is_scalar($name) ? trim((string) $name) : null);
      },
    ]);
  }

  /**
   * translatedEnabled
   *
   * @return ChoiceField
   */
  private static function translatedEnabled(): ChoiceField
  {
    return ChoiceField::create('isEnabled', [
      'choices.status.no' => ['value' => false, 'colors' => [
        'backgroundHighlight' => 'var(--color-2-10)',
        'colorChecked' => 'var(--color-2-md)',
        'colorHover' => 'var(--color-2-md)',
      ]],
      'choices.status.yes' => ['value' => true, 'colors' => [
        'backgroundHighlight' => 'var(--others-info-succes-lg)',
        'colorChecked' => 'var(--others-info-succes-sg)',
        'colorHover' => 'var(--others-info-succes-sg)',
      ]],
    ], [
      'direction' => ChoiceField::DIRECTION_VERTICAL,
      'getter' => static fn (TranslateMasterInterface $master): bool => (bool) self::translation($master)?->getIsEnabled(),
      'setter' => static function (TranslateMasterInterface $master, mixed $enabled): void {
        self::translation($master)?->setIsEnabled((bool) $enabled);
      },
    ]);
  }

  /**
   * translation
   * The current translation of the master when it has a name and a state.
   *
   * @param TranslateMasterInterface<object> $master
   *
   * @return LibraryTranslateInterface|NavigationTranslateInterface|null
   */
  private static function translation(TranslateMasterInterface $master): LibraryTranslateInterface|NavigationTranslateInterface|null
  {
    // A new object has no translation yet: it gets the one of the language of the form (set by the admin)
    $translation = $master->getTranslateCurrent() ?? $master->createNewTranslateByLanguage();

    return $translation instanceof LibraryTranslateInterface || $translation instanceof NavigationTranslateInterface ? $translation : null;
  }
}
