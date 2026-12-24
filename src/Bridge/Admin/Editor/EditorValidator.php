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

use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockBlockType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ValueFormFactory;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Field\FieldContext;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\ContentBlockBundle\Field\Type\ListType;
use Austral\ContentBlockBundle\Link\LinkFactory;
use Austral\ContentBlockBundle\Placement\PlacementDecision;
use Austral\ContentBlockBundle\Placement\PlacementRules;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Editor Validator.
 *
 * Server-side checks of a submitted editor, after its forms (the values are already normalised by their types):
 * - structure: the parent of a block is a block of the editor, a container or a layout block, without loop; the
 *   blocks added or moved (parent or slot changed) are checked by the PlacementRules from the first level of the area
 *   through their ancestors (a block outside a container, a slot that does not exist, a block not accepted, a
 *   restriction, a channel without template, the depth of the layout blocks, more containers than the maximum of the
 *   area…); the blocks that did not move are not checked again, so that a rule changed later does not block the save
 *   of the page;
 * - settings: the anchor (an id: letters, digits, "_", ":", ".", "-", starting with a letter) and the CSS classes;
 * - fixed: the container added by the area ("auto" of austral_content_block.areas) is not removed, and stays at the
 *   first level;
 * - values: a required field visible in the variant of the block has a value.
 *
 * Each error is added to the form of its block (or of its value), translated; one error on the editor tells that
 * some blocks are not valid.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class EditorValidator
{
  /**
   * Pattern of the CSS classes of a block.
   */
  public const string CSS_CLASS_PATTERN = '/^[A-Za-z0-9_ -]{0,255}\z/';

  /**
   * EditorValidator constructor
   *
   * @param PlacementRules      $placementRules
   * @param ValueFormFactory    $valueForms
   * @param TranslatorInterface $translator
   * @param EditorTexts         $texts          names of the fields in the language of the interface
   */
  public function __construct(
    private readonly PlacementRules $placementRules,
    private readonly ValueFormFactory $valueForms,
    private readonly TranslatorInterface $translator,
    private readonly EditorTexts $texts,
  ) {
  }

  /**
   * validate
   *
   * @param FormInterface<mixed> $editor form of the editor
   * @param EditorState          $state
   *
   * @return void
   */
  public function validate(FormInterface $editor, EditorState $state): void
  {
    $submission = EditorSubmission::fromForm($editor);
    $valid = true;
    foreach ($state->blocks as $key => $block)
    {
      if ($block->fixed && !isset($submission->entries[$key]))
      {
        $editor->addError(new FormError($this->fixedError($block)));
      }
    }
    foreach ($submission->entries as $key => $entry)
    {
      $errors = [...$this->structure($key, $submission, $state), ...$this->settings($entry['form'])];
      foreach ($errors as $error)
      {
        $entry['form']->addError(new FormError($error));
      }
      $valid = $valid && [] === $errors && $this->values($entry['form'], $entry['block']);
    }
    if (!$valid)
    {
      $editor->addError(new FormError($this->translator->trans('content_block.editor.errors.invalid', [], 'austral')));
    }
  }

  /**
   * structure
   *
   * @param string           $key
   * @param EditorSubmission $submission
   * @param EditorState      $state
   *
   * @return list<string> errors
   */
  private function structure(string $key, EditorSubmission $submission, EditorState $state): array
  {
    $entry = $submission->entries[$key];
    $block = $entry['block'];
    if ($block->fixed && ('' !== $entry['parent'] || null !== $entry['slot']))
    {
      return [$this->fixedError($block)];
    }
    $ancestors = $submission->ancestors($key);
    if (null === $ancestors)
    {
      return [$this->placementError(PlacementDecision::REASON_PARENT, $block)];
    }
    $component = $block->component;
    $moved = null === $component || (string) $component->getParent()?->getId() !== $entry['parent'] || $component->getSlot() !== $entry['slot'];
    $model = $block->library ?? $block->editorComponent;
    if (!$moved || null === $model)
    {
      return [];
    }
    $context = $state->context;
    foreach ($ancestors as $index => $ancestorKey)
    {
      $ancestor = $submission->entries[$ancestorKey]['block'];
      if (null !== $ancestor->library || null === $ancestor->editorComponent)
      {
        return [$this->placementError(PlacementDecision::REASON_PARENT, $block)];
      }
      $childKey = $ancestors[$index + 1] ?? $key;
      $context = $context->withParent($ancestor->editorComponent, $submission->entries[$childKey]['slot']);
    }
    $decision = $this->placementRules->canPlace($model, $context);
    if (!$decision->allowed)
    {
      return [$this->placementError((string) $decision->reason, $block)];
    }
    if ([] === $ancestors && null !== $state->maxContainers && \count($submission->children('')) > $state->maxContainers)
    {
      return [$this->placementError(PlacementDecision::REASON_MAX_CONTAINERS, $block)];
    }

    return [];
  }

  /**
   * settings
   *
   * @param FormInterface<mixed> $form block form
   *
   * @return list<string> errors
   */
  private function settings(FormInterface $form): array
  {
    $errors = [];
    $anchor = ContentBlockBlockType::input($form, ContentBlockBlockType::ANCHOR);
    if ('' !== $anchor && null === LinkFactory::anchor($anchor))
    {
      $errors[] = $this->translator->trans('content_block.editor.errors.anchor', [], 'austral');
    }
    if (1 !== preg_match(self::CSS_CLASS_PATTERN, ContentBlockBlockType::input($form, ContentBlockBlockType::CSS_CLASS)))
    {
      $errors[] = $this->translator->trans('content_block.editor.errors.css_class', [], 'austral');
    }

    return $errors;
  }

  /**
   * values
   * The required fields visible in the variant of the block have a value (first level of the block).
   *
   * @param FormInterface<mixed> $form  block form
   * @param EditorBlock          $block
   *
   * @return bool
   */
  private function values(FormInterface $form, EditorBlock $block): bool
  {
    if (null === $block->editorComponent || null !== $block->library || !$form->has(ContentBlockBlockType::VALUES))
    {
      return true;
    }
    $variant = ContentBlockBlockType::input($form, ContentBlockBlockType::VARIANT);
    $variant = '' === $variant ? null : $variant;
    $values = $form->get(ContentBlockBlockType::VALUES);
    $valid = true;
    foreach ($block->editorComponent->getRootFields() as $field)
    {
      $type = $this->valueForms->fieldType($field);
      if (!$field->getIsRequired() || null === $type || !$values->has($field->getId()) || !$field->isVisibleInVariant($variant)
        || \in_array($type::getName(), [ListType::getName(), GroupType::getName()], true))
      {
        continue;
      }
      $valueForm = $values->get($field->getId());
      $value = $valueForm->getData();
      if (!$value instanceof ComponentValueInterface || !$valueForm->isValid())
      {
        continue;
      }
      $resolved = $type->resolve($value, new FieldContext($field, $this->valueForms->options($type, $field), $variant));
      if (null === $resolved || '' === $resolved || [] === $resolved)
      {
        $valueForm->addError(new FormError($this->translator->trans('content_block.editor.errors.required', ['%name%' => $this->texts->name($field)], 'austral')));
        $valid = false;
      }
    }

    return $valid;
  }

  /**
   * fixedError
   *
   * @param EditorBlock $block
   *
   * @return string
   */
  private function fixedError(EditorBlock $block): string
  {
    return $this->translator->trans('content_block.editor.errors.fixed', ['%name%' => $block->name()], 'austral');
  }

  /**
   * placementError
   *
   * @param string      $reason one of the PlacementDecision::REASON_*
   * @param EditorBlock $block
   *
   * @return string
   */
  private function placementError(string $reason, EditorBlock $block): string
  {
    return $this->translator->trans('content_block.editor.errors.placement', [
      '%name%' => $block->name(),
      '%reason%' => $this->translator->trans("content_block.placement.{$reason}", [], 'austral'),
    ], 'austral');
  }
}
