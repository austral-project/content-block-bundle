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

namespace Austral\ContentBlockBundle\Bridge\Mcp\Read;

use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorCandidate;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorState;
use Austral\ContentBlockBundle\Bridge\Admin\Editor\EditorSubmission;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockBlockType;
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockStylesType;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\ContentBlockBundle\Placement\ParentContext;
use Austral\ContentBlockBundle\Placement\PlacementRules;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Blocks Reader.
 *
 * The blocks of an area read from its editor in the form of the module (ContentBlockEditorType, its EditorState): the
 * blocks as the editor loads them (disabled ones included, the container added by the area), nested in their order
 * (EditorSubmission), and what can be added at each place (the PlacementRules of the editor). The format, read back
 * by the tool that changes the blocks:
 *
 *   {"id": "<id>", "component": "<keyname>" | "library": "<keyname>", "enabled": true, "fixed": false,
 *    "variant": null, "styles": {"<axis>": "<value>" | {"base": "<value>", "<breakpoint>": "<value>"}},
 *    "anchor": null, "cssClass": null, "values": {"<field>": …}, "blocks": [ … ] | "slots": {"<slot>": [ … ]}}
 *
 * "blocks" for a container, "slots" for a layout block, "values" for a block of a component (ValueReader). What can be
 * added: [{"parent": "<id>" | null, "slot": "<slot>" | null, "components": ["<keyname>"], "libraries": ["<keyname>"]}],
 * "max" for the maximum of containers of the first level of a limited area.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class BlocksReader
{
  /**
   * BlocksReader constructor
   *
   * @param ValueReader    $values
   * @param PlacementRules $placementRules
   */
  public function __construct(
    private readonly ValueReader $values,
    private readonly PlacementRules $placementRules,
  ) {
  }

  /**
   * read
   * The blocks of the area and the places where something can be added.
   *
   * @param FormInterface<mixed> $editor  form of the editor of an area (ContentBlockEditorType), its data an EditorState
   * @param Request              $request request of the MCP call (the URLs of the files)
   *
   * @return array{blocks: list<array<string, mixed>>, allowed: list<array<string, mixed>>}
   *
   * @throws \LogicException when the form is not an editor of blocks
   */
  public function read(FormInterface $editor, Request $request): array
  {
    $state = $editor->getData();
    if (!$state instanceof EditorState)
    {
      throw new \LogicException(\sprintf('The form "%s" is not an editor of blocks with its state.', $editor->getName()));
    }
    $submission = EditorSubmission::fromForm($editor);
    $allowed = [$this->place($state, $state->context, null, null)];
    $blocks = $this->blocks($submission, $state, $state->context, '', null, $allowed, $request);

    return ['blocks' => $blocks, 'allowed' => $allowed];
  }

  /**
   * blocks
   * The blocks of a place, sorted as in the editor.
   *
   * @param EditorSubmission           $submission
   * @param EditorState                $state
   * @param ParentContext              $context    the place
   * @param string                     $parent     key of the parent block, '' at the first level
   * @param string|null                $slot
   * @param list<array<string, mixed>> $allowed    places, completed by the places of the blocks
   * @param Request                    $request
   *
   * @return list<array<string, mixed>>
   */
  private function blocks(EditorSubmission $submission, EditorState $state, ParentContext $context, string $parent, ?string $slot, array &$allowed, Request $request): array
  {
    $blocks = [];
    foreach ($submission->children($parent, $slot) as $key)
    {
      $blocks[] = $this->block($submission, $state, $context, $key, $allowed, $request);
    }

    return $blocks;
  }

  /**
   * block
   *
   * @param EditorSubmission           $submission
   * @param EditorState                $state
   * @param ParentContext              $context    the place of the block
   * @param string                     $key
   * @param list<array<string, mixed>> $allowed
   * @param Request                    $request
   *
   * @return array<string, mixed>
   */
  private function block(EditorSubmission $submission, EditorState $state, ParentContext $context, string $key, array &$allowed, Request $request): array
  {
    $entry = $submission->entries[$key];
    $block = $entry['block'];
    $form = $entry['form'];
    $editorComponent = null === $block->library ? $block->editorComponent : null;
    $output = ['id' => $key];
    if (null !== $block->library)
    {
      $output['library'] = $block->library->getKeyname();
    }
    else
    {
      $output['component'] = $editorComponent?->getKeyname();
    }
    $output += [
      'enabled' => $entry['enabled'],
      'fixed' => $block->fixed,
      'variant' => $form->has(ContentBlockBlockType::VARIANT) ? $this->text($form->get(ContentBlockBlockType::VARIANT)->getData()) : null,
      'styles' => $this->styles($form, $state),
      'anchor' => $this->text(ContentBlockBlockType::input($form, ContentBlockBlockType::ANCHOR)),
      'cssClass' => $this->text(ContentBlockBlockType::input($form, ContentBlockBlockType::CSS_CLASS)),
    ];
    if (null !== $editorComponent)
    {
      $values = $form->has(ContentBlockBlockType::VALUES) ? $this->values->values($form->get(ContentBlockBlockType::VALUES), array_values($editorComponent->getRootFields()), $request) : [];
      $output['values'] = [] !== $values ? $values : new \stdClass();
    }
    if (null !== $editorComponent && $block->isLayout())
    {
      $slots = [];
      foreach (array_keys($editorComponent->getSlots()) as $slot)
      {
        $slot = (string) $slot;
        $slotContext = $context->withParent($editorComponent, $slot);
        $allowed[] = $this->place($state, $slotContext, $key, $slot);
        $slots[$slot] = $this->blocks($submission, $state, $slotContext, $key, $slot, $allowed, $request);
      }
      $output['slots'] = [] !== $slots ? $slots : new \stdClass();
    }
    elseif (null !== $editorComponent && $block->isContainer())
    {
      $childContext = $context->withParent($editorComponent);
      if ($block->acceptsBlocks())
      {
        $allowed[] = $this->place($state, $childContext, $key, null);
      }
      $output['blocks'] = $this->blocks($submission, $state, $childContext, $key, null, $allowed, $request);
    }

    return $output;
  }

  /**
   * place
   * What can be added at a place: the keynames of the components and of the libraries allowed there (the places
   * computed by the editor, the PlacementRules for a place it did not reach), and the maximum of containers of the first
   * level.
   *
   * @param EditorState   $state
   * @param ParentContext $context
   * @param string|null   $parent  key of the parent block, null at the first level
   * @param string|null   $slot
   *
   * @return array<string, mixed>
   */
  private function place(EditorState $state, ParentContext $context, ?string $parent, ?string $slot): array
  {
    $keys = $state->placements[EditorState::placeKey($context)] ?? null;
    if (null === $keys)
    {
      $models = array_map(static fn (EditorCandidate $candidate): EditorComponentInterface|LibraryInterface => $candidate->model, $state->candidates);
      $keys = array_map(EditorCandidate::keyOf(...), $this->placementRules->filter($models, $context));
    }
    $place = ['parent' => $parent, 'slot' => $slot, 'components' => [], 'libraries' => []];
    foreach ($keys as $candidateKey)
    {
      $model = $state->candidate($candidateKey)?->model;
      if (null !== $model)
      {
        $place[$model instanceof LibraryInterface ? 'libraries' : 'components'][] = (string) $model->getKeyname();
      }
    }
    if ($context->isRoot() && null !== $state->maxContainers)
    {
      $place['max'] = $state->maxContainers;
    }

    return $place;
  }

  /**
   * styles
   * The styles of a block from its form: {axis: value} or, by breakpoint, {axis: {base: value, <breakpoint>: value}}.
   *
   * @param FormInterface<mixed> $form  block form
   * @param EditorState          $state
   *
   * @return array<string, mixed>|\stdClass
   */
  private function styles(FormInterface $form, EditorState $state): array|\stdClass
  {
    $styles = $form->has(ContentBlockBlockType::STYLES) ? ContentBlockStylesType::styles($form->get(ContentBlockBlockType::STYLES), [], array_map('strval', array_keys($state->breakpoints))) : [];

    return [] !== $styles ? $styles : new \stdClass();
  }

  /**
   * text
   *
   * @param mixed $value
   *
   * @return string|null null for an empty text
   */
  private function text(mixed $value): ?string
  {
    return \is_scalar($value) && '' !== trim((string) $value) ? trim((string) $value) : null;
  }
}
