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

use Austral\ContentBlockBundle\Area\AreaRegistry;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorBlock;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorState;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorStateFactory;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorSubmission;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorValidator;
use Austral\ContentBlockBundle\DependencyInjection\Configuration;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Placement\ParentContext;
use Psr\Log\LoggerInterface;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\DataMapperInterface;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Austral ContentBlock Editor Type.
 *
 * The editor of the blocks of one area of an owner, in the form of the owner (field ContentBlockField of
 * form-bundle). Its data is the object of the form, turned into the EditorState of the area when it is set
 * (EditorStateFactory: the blocks and their values, the candidates and their places). Its children: "blocks", one
 * ContentBlockBlockType by block, named by the id of its Component, or by the key of a block added in the browser
 * ("n…", from the prototype of its EditorComponent or Library, see finishView()).
 *
 * Submission (one POST of the form of the owner, its CSRF token): the blocks removed in the browser are removed from
 * the form, the blocks added are created from their candidate (a key of an unknown candidate is ignored), then the
 * EditorValidator checks the structure, the settings and the required values. The save is done by EditorSaver when
 * the admin saves the owner (AdminEvents::FORM_SAVE_BEFORE).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends AbstractType<EditorState|null>
 */
final class ContentBlockEditorType extends AbstractType implements DataMapperInterface
{
  /**
   * Name of the form of the blocks.
   */
  public const string BLOCKS = 'blocks';

  /**
   * Name of the prototypes of the blocks, replaced by the key of a new block in the editor.
   */
  public const string PROTOTYPE_NAME = '__block__';

  /**
   * Pattern of the name of an area.
   */
  public const string AREA_PATTERN = Configuration::AREA_PATTERN;

  /**
   * ContentBlockEditorType constructor
   *
   * @param EditorStateFactory   $stateFactory
   * @param EditorValidator      $validator
   * @param FormFactoryInterface $formFactory
   * @param AreaRegistry         $areas
   * @param bool                 $debug        an area not declared: an exception (debug), a warning in the logs otherwise
   * @param LoggerInterface|null $logger
   */
  public function __construct(
    private readonly EditorStateFactory $stateFactory,
    private readonly EditorValidator $validator,
    private readonly FormFactoryInterface $formFactory,
    private readonly AreaRegistry $areas,
    private readonly bool $debug = false,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function buildForm(FormBuilderInterface $builder, array $options): void
  {
    $builder->setDataMapper($this);
    $area = (string) $options['area'];
    $owner = (string) $options['owner'];
    $builder->addEventListener(FormEvents::PRE_SET_DATA, fn (FormEvent $event) => $this->preSetData($event, $area, $owner));
    $builder->addEventListener(FormEvents::PRE_SUBMIT, $this->preSubmit(...));
    $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
      $state = $event->getForm()->getData();
      if ($state instanceof EditorState)
      {
        $this->validator->validate($event->getForm(), $state);
      }
    });
  }

  /**
   * preSetData
   * The object of the form turned into the state of the editor of the area, and the form of each block.
   *
   * @param FormEvent $event
   * @param string    $area
   * @param string    $owner mode of the owner (EditorStateFactory::OWNER_*)
   *
   * @return void
   */
  private function preSetData(FormEvent $event, string $area, string $owner): void
  {
    $data = $event->getData();
    if (!$data instanceof EditorState)
    {
      $ownerObject = \is_object($data) ? EditorStateFactory::owner($data, $owner) : null;
      if ($ownerObject instanceof ComponentsInterface)
      {
        $this->checkArea($ownerObject, $area);
      }
      $data = $ownerObject instanceof ComponentsInterface ? $this->stateFactory->create($ownerObject, $area) : null;
      $event->setData($data);
    }
    $form = $event->getForm();
    if (null === $data)
    {
      return;
    }
    $form->add(self::BLOCKS, FormType::class, ['mapped' => false, 'label' => false, 'required' => false, 'error_bubbling' => false]);
    foreach ($data->blocks as $key => $block)
    {
      $form->get(self::BLOCKS)->add($key, ContentBlockBlockType::class, ['block' => $block, 'state' => $data]);
    }
  }

  /**
   * checkArea
   * The area of the editor is declared for the class of the owner (austral_content_block.areas): an exception in
   * debug, a warning in the logs otherwise (the editor is shown).
   *
   * @param ComponentsInterface $owner
   * @param string              $area
   *
   * @return void
   *
   * @throws \LogicException in debug, when the area is not declared for the owner
   */
  private function checkArea(ComponentsInterface $owner, string $area): void
  {
    $classes = ParentContext::forOwner($owner, $area)->ownerClasses;
    if ($this->areas->isDeclared($classes, $area))
    {
      return;
    }
    $message = \sprintf('The area "%s" of the content blocks of "%s" is not declared: add it to "austral_content_block.areas.%s".', $area, $classes[0], $classes[0]);
    if ($this->debug)
    {
      throw new \LogicException($message);
    }
    $this->logger?->warning($message, ['area' => $area, 'owner' => $classes[0]]);
  }

  /**
   * preSubmit
   * The blocks removed in the browser are removed from the form (deleted by EditorSaver), the blocks added are created
   * from their candidate; a key of an unknown candidate, or of a block of another owner, is ignored.
   *
   * @param FormEvent $event
   *
   * @return void
   */
  private function preSubmit(FormEvent $event): void
  {
    $form = $event->getForm();
    $state = $form->getData();
    $submitted = $event->getData();
    if (!$state instanceof EditorState || !$form->has(self::BLOCKS))
    {
      return;
    }
    $submitted = \is_array($submitted) ? $submitted : [];
    $blocksData = \is_array($submitted[self::BLOCKS] ?? null) ? $submitted[self::BLOCKS] : [];
    $blocks = $form->get(self::BLOCKS);
    // Removed in the browser: not saved, deleted by EditorSaver
    foreach ($blocks as $key => $child)
    {
      if (!isset($blocksData[$key]))
      {
        $blocks->remove((string) $key);
      }
    }
    // Added in the browser: created from their candidate
    foreach ($blocksData as $key => $blockData)
    {
      $key = (string) $key;
      if ($blocks->has($key))
      {
        continue;
      }
      $type = \is_array($blockData) && \is_string($blockData[ContentBlockBlockType::TYPE] ?? null) ? $blockData[ContentBlockBlockType::TYPE] : '';
      $candidate = $state->candidate($type);
      if (1 !== preg_match(EditorBlock::NEW_KEY_PATTERN, $key) || null === $candidate)
      {
        unset($blocksData[$key]);
        continue;
      }
      $blocks->add($key, ContentBlockBlockType::class, ['block' => EditorBlock::fromCandidate($key, $candidate), 'state' => $state]);
    }
    $submitted[self::BLOCKS] = $blocksData;
    $event->setData($submitted);
  }

  /**
   * finishView
   * The tree of the blocks (from the form: as submitted after an invalid submission) and the prototype of a new
   * block of each candidate.
   *
   * {@inheritDoc}
   */
  public function finishView(FormView $view, FormInterface $form, array $options): void
  {
    $state = $form->getData();
    $view->vars['content_block_state'] = $state instanceof EditorState ? $state : null;
    $view->vars['content_block_area'] = $options['area'];
    $view->vars['content_block_tree'] = [];
    $view->vars['content_block_prototypes'] = [];
    if (!$state instanceof EditorState || !$form->has(self::BLOCKS))
    {
      return;
    }
    $view->vars['content_block_tree'] = $this->tree(EditorSubmission::fromForm($form));
    $blocksView = $view[self::BLOCKS];
    $prototypes = [];
    $placeable = array_merge([], ...array_values($state->placements));
    foreach ($state->candidates as $key => $candidate)
    {
      if (!\in_array($key, $placeable, true))
      {
        continue;
      }
      $prototype = $this->formFactory->createNamed(self::PROTOTYPE_NAME, ContentBlockBlockType::class, null, [
        'block' => EditorBlock::fromCandidate(self::PROTOTYPE_NAME, $candidate),
        'state' => $state,
        'csrf_protection' => false,
      ]);
      $prototypes[$key] = $prototype->setParent($form->get(self::BLOCKS))->createView($blocksView);
    }
    $view->vars['content_block_prototypes'] = $prototypes;
  }

  /**
   * tree
   * The keys of the blocks by parent ('' for the first level) and slot ('' for a container), sorted.
   *
   * @param EditorSubmission $submission
   *
   * @return array<string, array<string, list<string>>>
   */
  private function tree(EditorSubmission $submission): array
  {
    $tree = [];
    foreach (['', ...array_keys($submission->entries)] as $key)
    {
      $key = (string) $key;
      $block = $submission->entries[$key]['block'] ?? null;
      $slots = null !== $block && $block->isLayout() ? array_map('strval', array_keys($block->editorComponent?->getSlots() ?? [])) : [null];
      foreach ($slots as $slot)
      {
        $tree[$key][(string) $slot] = $submission->children($key, $slot);
      }
    }

    return $tree;
  }

  /**
   * {@inheritDoc}
   */
  public function configureOptions(OptionsResolver $resolver): void
  {
    $resolver->setDefaults([
      'area' => ComponentsInterface::DEFAULT_AREA,
      'owner' => EditorStateFactory::OWNER_AUTO,
      'data_class' => EditorState::class,
      'empty_data' => null,
      'required' => false,
      'error_bubbling' => false,
    ])
      ->setAllowedTypes('area', 'string')
      ->setAllowedValues('area', static fn (string $area): bool => 1 === preg_match(self::AREA_PATTERN, $area))
      ->setAllowedValues('owner', [EditorStateFactory::OWNER_AUTO, EditorStateFactory::OWNER_OBJECT, EditorStateFactory::OWNER_TRANSLATION]);
  }

  /**
   * {@inheritDoc}
   */
  public function getBlockPrefix(): string
  {
    return 'austral_content_block_editor';
  }

  /**
   * mapDataToForms
   * The children are unmapped: their data is the one of their options.
   *
   * @param mixed                              $viewData
   * @param \Traversable<FormInterface<mixed>> $forms
   *
   * @return void
   */
  public function mapDataToForms(mixed $viewData, \Traversable $forms): void
  {
    foreach ($forms as $form)
    {
      $form->setData($form->getConfig()->getData());
    }
  }

  /**
   * mapFormsToData
   * Nothing: the editor is saved by EditorSaver.
   *
   * @param \Traversable<FormInterface<mixed>> $forms
   * @param mixed                              $viewData
   *
   * @return void
   */
  public function mapFormsToData(\Traversable $forms, mixed &$viewData): void
  {
  }
}
