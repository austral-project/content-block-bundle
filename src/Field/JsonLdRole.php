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

namespace Austral\ContentBlockBundle\Field;

use Austral\ContentBlockBundle\Field\Type\ObjectsType;
use Austral\ContentBlockBundle\Field\Type\ObjectType;
use Austral\ContentBlockBundle\Field\Type\TextareaType;
use Austral\ContentBlockBundle\Field\Type\TextType;
use Austral\ContentBlockBundle\Field\Type\TitleType;
use Austral\ContentBlockBundle\Field\Type\WysiwygType;

/**
 * Austral Json Ld Role.
 *
 * The role of a field of an EditorComponent in the JSON-LD of the pages of its blocks
 * (EditorComponentType::jsonLdRole), chosen in the admin of the components, without code, and read by the bridge of
 * seo-bundle (src/Bridge/Seo):
 * - FaqQuestion, FaqAnswer: the question and the answer of a FAQ (type content_block_faq_page). A question and an
 *   answer of the same level (the first level of the block, or the fields of a list: a question by row) make a
 *   Question of the FAQPage;
 * - ItemList: the objects chosen in the field ("object", "objects") are the objects listed by the page (ItemList of
 *   seo-bundle).
 * A role is offered only to the field types it accepts (fieldTypes()).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
enum JsonLdRole: string
{
  case FaqQuestion = 'faq_question';
  case FaqAnswer = 'faq_answer';
  case ItemList = 'item_list';

  /**
   * fieldTypes
   * The field types that can have the role.
   *
   * @return list<string>
   */
  public function fieldTypes(): array
  {
    return match ($this)
    {
      self::FaqQuestion => [TitleType::getName(), TextType::getName(), TextareaType::getName()],
      self::FaqAnswer => [TextType::getName(), TextareaType::getName(), WysiwygType::getName()],
      self::ItemList => [ObjectType::getName(), ObjectsType::getName()],
    };
  }

  /**
   * label
   * Translation key of the role (domain austral).
   *
   * @return string
   */
  public function label(): string
  {
    return "content_block.editor_component.json_ld_roles.{$this->value}";
  }

  /**
   * choices
   * The roles a field of a type can have (translation key => value), none for the other types.
   *
   * @param string $fieldType
   *
   * @return array<string, string>
   */
  public static function choices(string $fieldType): array
  {
    $choices = [];
    foreach (self::cases() as $role)
    {
      if (\in_array($fieldType, $role->fieldTypes(), true))
      {
        $choices[$role->label()] = $role->value;
      }
    }

    return $choices;
  }

  /**
   * forField
   * The role of a value when a field of the type can have it, null otherwise.
   *
   * @param mixed       $role      A value of the enum
   * @param string|null $fieldType
   *
   * @return self|null
   */
  public static function forField(mixed $role, ?string $fieldType): ?self
  {
    $role = \is_string($role) ? self::tryFrom($role) : null;

    return null !== $role && null !== $fieldType && \in_array($fieldType, $role->fieldTypes(), true) ? $role : null;
  }
}
