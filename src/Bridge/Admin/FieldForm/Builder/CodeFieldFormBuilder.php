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

namespace Austral\ContentBlockBundle\Bridge\Admin\FieldForm\Builder;

use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\FieldFormContext;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Field\Type\CodeType;
use Austral\ContentBlockBundle\Value\Code;
use Austral\FormBundle\Field\CodeField;
use Austral\FormBundle\Field\SelectField;
use Austral\FormBundle\Mapper\FormMapper;

/**
 * Austral Code Field Form Builder.
 *
 * code: the choice of the language among those of the field (none when the field has only one), then the code in the
 * CodeField of form-bundle (code editor of design-bundle), whose colors follow the language chosen.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class CodeFieldFormBuilder extends AbstractFieldFormBuilder
{
  /**
   * {@inheritDoc}
   */
  protected const array TYPES = ['code'];

  /**
   * {@inheritDoc}
   */
  public function build(FormMapper $mapper, FieldFormContext $context): void
  {
    $languages = CodeType::languages($context->option('languages')) ?: Code::LANGUAGES;
    $options = ['language' => $languages[0], 'label_position' => 'default'];
    if (\count($languages) > 1)
    {
      $choices = [];
      foreach ($languages as $language)
      {
        $choices['content_block.code_languages.'.$language] = $language;
      }
      $mapper->add(SelectField::create(CodeType::DATA_LANGUAGE, $choices, array_replace($this->subOptions('content_block.editor.fields.code_language'), $this->dataAccessors(CodeType::DATA_LANGUAGE), [
        // Always a language: the first one of the field by default
        'required' => true,
        'getter' => static function (ComponentValueInterface $value) use ($languages): string {
          $language = $value->getDataValue(CodeType::DATA_LANGUAGE);

          return \is_string($language) && \in_array($language, $languages, true) ? $language : $languages[0];
        },
      ])));
      $options['language_field'] = CodeType::DATA_LANGUAGE;
    }
    $mapper->add(CodeField::create('content', $this->options($context, $options)));
  }
}
