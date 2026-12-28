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

namespace Austral\ContentBlockBundle\Bridge\Mcp\Write;

use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorBlock;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockBlockType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockEditorType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockRowType;
use Austral\ContentBlockBundle\Bridge\Mcp\Schema\ValueSchemaFactory;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\McpBundle\Translation\McpTranslator;
use Symfony\Component\Form\FormInterface;

/**
 * Austral Editor Errors.
 *
 * The errors of an invalid submission of the editor of the blocks (the rules of the editor: placement, settings,
 * required values, the constraints of the forms of the values, the files of entity-file-bundle), given to the AI by
 * operation, block and field: the operation that changed the block last, the field by keyname ("items[1].label"), an
 * input of a value with several inputs after it ("title.tag").
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final class EditorErrors
{
  /**
   * EditorErrors constructor
   *
   * @param ValueSchemaFactory $schemas
   * @param McpTranslator      $translator
   */
  public function __construct(
    private readonly ValueSchemaFactory $schemas,
    private readonly McpTranslator $translator,
  ) {
  }

  /**
   * collect
   * The errors of the form of the module added to the changes.
   *
   * @param FormInterface<mixed> $form    form of the module, submitted and invalid
   * @param FormInterface<mixed> $editor  form of the editor of the area, child of $form
   * @param EditorChanges        $changes
   *
   * @return void
   */
  public function collect(FormInterface $form, FormInterface $editor, EditorChanges $changes): void
  {
    $blocks = $editor->has(ContentBlockEditorType::BLOCKS) ? $editor->get(ContentBlockEditorType::BLOCKS) : null;
    // The editor tells that some blocks are not valid: their errors are given
    $invalid = $this->translator->trans('content_block.editor.errors.invalid');
    foreach ($form->getErrors(true) as $error)
    {
      $forms = [];
      $blockForm = $error->getOrigin();
      while (null !== $blockForm && null !== $blocks && $blockForm->getParent() !== $blocks)
      {
        array_unshift($forms, $blockForm);
        $blockForm = $blockForm->getParent();
      }
      $block = $blockForm?->getConfig()->getOption('block');
      if (null === $blockForm || !$block instanceof EditorBlock)
      {
        if ($error->getOrigin() !== $editor || $error->getMessage() !== $invalid)
        {
          $changes->addMessage(null, null, $error->getOrigin()?->getName(), $error->getMessage());
        }
        continue;
      }
      $key = (string) $blockForm->getName();
      $changes->addMessage($changes->changedBy($key), $key, $this->field($block, $forms), $error->getMessage());
    }
  }

  /**
   * field
   * The field of an error as the AI names it, from the forms between the block and the origin of the error.
   *
   * @param EditorBlock                $block
   * @param list<FormInterface<mixed>> $forms
   *
   * @return string|null null for the block
   */
  private function field(EditorBlock $block, array $forms): ?string
  {
    if ([] === $forms)
    {
      return null;
    }
    if (ContentBlockBlockType::VALUES !== $forms[0]->getName())
    {
      return implode('.', array_map(static fn (FormInterface $form): string => (string) $form->getName(), $forms));
    }
    $fields = [];
    foreach ($block->editorComponent?->getFields() ?? [] as $field)
    {
      $fields[$field->getId()] = (string) $field->getKeyname();
    }
    $label = '';
    $value = null;
    foreach (\array_slice($forms, 1) as $form)
    {
      $name = (string) $form->getName();
      if (isset($fields[$name]))
      {
        $label .= ('' !== $label ? '.' : '').$fields[$name];
        $value = $form;
      }
      elseif ($form->has(ContentBlockRowType::POSITION))
      {
        // A row: its index in the rows sent
        $label .= '['.$form->get(ContentBlockRowType::POSITION)->getData().']';
      }
      elseif (null !== $value && $value->getConfig()->getOption('mapper') instanceof FormMapper && \count($this->schemas->exposedFields($value)) > 1)
      {
        // An input of a value with several inputs
        $label .= ".{$name}";
      }
    }

    return '' !== $label ? $label : null;
  }
}
