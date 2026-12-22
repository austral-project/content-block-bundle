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

namespace Austral\ContentBlockBundle\Bridge\Admin\Form;

use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorBlock;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorState;
use Austral\ContentBlockBundle\Bridge\Admin\FieldForm\FieldFormContext;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentTypeInterface;
use Austral\ContentBlockBundle\Field\Type\GroupType;
use Austral\FormBundle\Field\SymfonyField;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral ContentBlock Rows Type.
 *
 * The rows of a field "list" (added, removed and sorted in the editor) or "group" (one row). A row loaded is named
 * "r<row>", a row added by the editor "n…" (prototype named by prototypeName()); the rows are numbered again in the
 * order of their positions when the block is saved. The value of the list itself (option list_value) is the parent of
 * the values of its rows. The view of a group gives its direction (layout of its children in the editor) and whether it
 * is a slot (the editor shows the drop zone of its blocks after its fields).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends AbstractType<mixed>
 */
final class ContentBlockRowsType extends AbstractType
{
  /**
   * Prefix of the name of a row loaded.
   */
  public const string ROW_PREFIX = 'r';

  /**
   * Most rows of a list without option max (the rows submitted beyond are ignored).
   */
  public const int MAX_ROWS = 200;

  /**
   * ContentBlockRowsType constructor
   *
   * @param FormFactoryInterface $formFactory
   */
  public function __construct(private readonly FormFactoryInterface $formFactory)
  {
  }

  /**
   * prototypeName
   * The name of the prototype of a row of a field, replaced by the key of the row in the editor.
   *
   * @param EditorComponentTypeInterface $field
   *
   * @return string
   */
  public static function prototypeName(EditorComponentTypeInterface $field): string
  {
    return '__r'.preg_replace('/[^A-Za-z0-9]/', '', $field->getId()).'__';
  }

  /**
   * {@inheritDoc}
   */
  public function buildForm(FormBuilderInterface $builder, array $options): void
  {
    /** @var EditorBlock $block */
    $block = $options['block'];
    /** @var ComponentValueInterface $listValue */
    $listValue = $options['list_value'];
    $rows = $block->rows($listValue);
    if ($this->isGroup($options['field']))
    {
      $rows = [$rows[0] ?? 0];
    }
    $mapper = FormMapperFields::mapper('rows');
    foreach ($rows as $row)
    {
      $mapper->add($this->rowField(self::ROW_PREFIX.$row, $options, $row));
    }
    FormMapperFields::add($builder, $mapper);
    $builder->addEventListener(FormEvents::PRE_SUBMIT, fn (FormEvent $event) => $this->preSubmit($event, $options));
  }

  /**
   * preSubmit
   * The rows removed in the browser are removed from the form (not for a group), the rows added ("n…") are created,
   * up to the most rows of the field.
   *
   * @param FormEvent            $event
   * @param array<string, mixed> $options options of the rows
   *
   * @return void
   */
  private function preSubmit(FormEvent $event, array $options): void
  {
    $form = $event->getForm();
    $data = $event->getData();
    $data = \is_array($data) ? $data : [];
    foreach ($form as $name => $child)
    {
      if (!isset($data[$name]) && !$this->isGroup($options['field']))
      {
        $form->remove((string) $name);
      }
    }
    $max = $this->isGroup($options['field']) ? 1 : $this->max($options['field']);
    foreach (array_keys($data) as $name)
    {
      $name = (string) $name;
      if ($form->has($name))
      {
        continue;
      }
      if (1 !== preg_match(EditorBlock::NEW_KEY_PATTERN, $name) || \count($form) >= $max)
      {
        unset($data[$name]);
        continue;
      }
      FormMapperFields::addField($form, $this->rowField($name, $options, null));
    }
    $event->setData($data);
  }

  /**
   * {@inheritDoc}
   */
  public function finishView(FormView $view, FormInterface $form, array $options): void
  {
    /** @var EditorComponentTypeInterface $field */
    $field = $options['field'];
    $view->vars['content_block_field'] = $field;
    $view->vars['content_block_show_label'] = FieldFormContext::labelShown($field);
    $view->vars['content_block_group'] = $this->isGroup($field);
    $view->vars['content_block_max'] = $this->isGroup($field) ? 1 : $this->max($field);
    $view->vars['content_block_prototype_name'] = self::prototypeName($field);
    $view->vars['content_block_prototype'] = null;
    $view->vars['content_block_direction'] = $this->isGroup($field) ? GroupType::direction($field) : null;
    $view->vars['content_block_slot'] = GroupType::isSlot($field);
    $blockView = GroupType::isSlot($field) ? $this->slotBlock($view, $form) : null;
    // The zone of the blocks of a slot: the views of its block, of the blocks of the editor and of the editor (its tree
    // of the blocks); in Twig, view.parent of a block would be its input "parent"
    $view->vars['content_block_slot_zone'] = null !== $blockView ? ['block' => $blockView, 'blocks' => $blockView->parent, 'editor' => $blockView->parent?->parent] : null;
    if (!$this->isGroup($field))
    {
      $prototype = $this->formFactory->createNamed(self::prototypeName($field), ContentBlockRowType::class, null, FormMapperFields::options($this->rowField(self::prototypeName($field), $options, null)) + ['csrf_protection' => false]);
      $view->vars['content_block_prototype'] = $prototype->setParent($form)->createView($view);
    }
  }

  /**
   * slotBlock
   * The view of the block of a group that is a slot: the group is a value of the block or of a group of the block (a
   * group in a list is never a slot); null otherwise. The form theme renders the zone of the blocks of the slot after
   * the rows of the group.
   *
   * @param FormView             $view view of the rows of the group
   * @param FormInterface<mixed> $form
   *
   * @return FormView|null
   */
  private function slotBlock(FormView $view, FormInterface $form): ?FormView
  {
    for ($parent = $form->getParent(), $parentView = $view->parent; null !== $parent && null !== $parentView; $parent = $parent->getParent(), $parentView = $parentView->parent)
    {
      $type = $parent->getConfig()->getType()->getInnerType();
      if ($type instanceof ContentBlockBlockType)
      {
        return $parentView;
      }
      if ($type instanceof self && !$this->isGroup($parent->getConfig()->getOption('field')))
      {
        return null;
      }
    }

    return null;
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setRequired(['field', 'block', 'state', 'list_value'])
      ->setDefaults(['mapped' => false, 'label' => false, 'required' => false, 'error_bubbling' => false])
      ->setAllowedTypes('field', EditorComponentTypeInterface::class)
      ->setAllowedTypes('block', EditorBlock::class)
      ->setAllowedTypes('state', EditorState::class)
      ->setAllowedTypes('list_value', ComponentValueInterface::class);
  }

  /**
   * {@inheritDoc}
   */
  public function getBlockPrefix(): string
  {
    return 'austral_content_block_rows';
  }

  /**
   * rowField
   * The field of a row (its options: rowOptions()).
   *
   * @param string               $name
   * @param array<string, mixed> $options options of the rows
   * @param int|null             $row     null for a new row
   *
   * @return SymfonyField
   */
  private function rowField(string $name, array $options, ?int $row): SymfonyField
  {
    return SymfonyField::create($name, ContentBlockRowType::class, [
      'label' => false,
      'mapped' => false,
      'attr' => ['class' => 'content-block-row-fields'],
      'form_options' => $this->rowOptions($options, $row),
    ]);
  }

  /**
   * rowOptions
   *
   * @param array<string, mixed> $options options of the rows
   * @param int|null             $row     null for a new row
   *
   * @return array<string, mixed>
   */
  private function rowOptions(array $options, ?int $row): array
  {
    return [
      'field' => $options['field'],
      'block' => $options['block'],
      'state' => $options['state'],
      'list_value' => $options['list_value'],
      'row' => $row,
    ];
  }

  /**
   * isGroup
   *
   * @param mixed $field
   *
   * @return bool
   */
  private function isGroup(mixed $field): bool
  {
    return $field instanceof EditorComponentTypeInterface && GroupType::getName() === $field->getType();
  }

  /**
   * max
   * The most rows of a list: its option max, MAX_ROWS without.
   *
   * @param mixed $field
   *
   * @return int
   */
  private function max(mixed $field): int
  {
    $max = $field instanceof EditorComponentTypeInterface ? $field->getOption('max') : null;

    return \is_int($max) && $max > 0 ? min($max, self::MAX_ROWS) : self::MAX_ROWS;
  }
}
