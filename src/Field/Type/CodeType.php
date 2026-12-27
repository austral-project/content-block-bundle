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

namespace Austral\ContentBlockBundle\Field\Type;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Field\AbstractFieldType;
use Austral\ContentBlockBundle\Field\FieldContext;
use Austral\ContentBlockBundle\Value\Code;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral Code Field Type.
 *
 * An extract of code (content of the value, kept as it is typed: not trimmed) and its language (data "language" of the
 * value), chosen in the languages of the field (option "languages"), given as a Code. A language out of the list becomes
 * the first language of the list.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class CodeType extends AbstractFieldType
{
  /**
   * Key of the language in the data of the value.
   */
  public const string DATA_LANGUAGE = 'language';

  /**
   * {@inheritDoc}
   */
  public static function getName(): string
  {
    return 'code';
  }

  /**
   * languages
   * The languages of a list known by the editor, in the order of Code::LANGUAGES, each one once.
   *
   * @param mixed $languages
   *
   * @return list<string>
   */
  public static function languages(mixed $languages): array
  {
    return array_values(array_filter(Code::LANGUAGES, static fn (string $language): bool => \is_array($languages) && \in_array($language, $languages, true)));
  }

  /**
   * language
   * The language of a value among those of its field, the first one by default.
   *
   * @param ComponentValueInterface $value
   * @param FieldContext            $context
   *
   * @return string
   */
  public static function language(ComponentValueInterface $value, FieldContext $context): string
  {
    $languages = self::languages($context->option('languages')) ?: Code::LANGUAGES;
    $language = $value->getDataValue(self::DATA_LANGUAGE);

    return \is_string($language) && \in_array($language, $languages, true) ? $language : $languages[0];
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefault('languages', Code::LANGUAGES)
      ->setAllowedTypes('languages', 'array')
      ->setNormalizer('languages', static fn (OptionsResolver $options, array $languages): array => self::languages($languages) ?: Code::LANGUAGES);
  }

  /**
   * {@inheritDoc}
   */
  protected function resolveValue(ComponentValueInterface $value, FieldContext $context): ?Code
  {
    return null !== $this->text($value) ? new Code((string) $value->getContent(), self::language($value, $context)) : null;
  }
}
