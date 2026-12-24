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
use Austral\ContentBlockBundle\Bridge\Admin\Form\ContentBlockEditorType;
use Symfony\Component\Form\FormInterface;

/**
 * Austral Editor Submission.
 *
 * The structure of an editor as submitted (or as loaded before a submission): for each block of the form, its parent
 * block (key, '' at the first level), its slot, its position and its state. Read by the validation and the save of
 * the editor, and by the view of the editor (tree of the blocks after an invalid submission).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EditorSubmission
{
  /**
   * EditorSubmission constructor
   *
   * @param array<string, array{form: FormInterface<mixed>, block: EditorBlock, parent: string, slot: string|null, position: int, enabled: bool, source: string}> $entries by key
   */
  private function __construct(public readonly array $entries)
  {
  }

  /**
   * fromForm
   *
   * @param FormInterface<mixed> $editor form of the editor (ContentBlockEditorType)
   *
   * @return self
   */
  public static function fromForm(FormInterface $editor): self
  {
    $entries = [];
    if (!$editor->has(ContentBlockEditorType::BLOCKS))
    {
      return new self([]);
    }
    foreach ($editor->get(ContentBlockEditorType::BLOCKS) as $key => $form)
    {
      $block = $form->getConfig()->getOption('block');
      if (!$block instanceof EditorBlock)
      {
        continue;
      }
      $slot = ContentBlockBlockType::input($form, ContentBlockBlockType::SLOT);
      $position = ContentBlockBlockType::input($form, ContentBlockBlockType::POSITION);
      $entries[(string) $key] = [
        'form' => $form,
        'block' => $block,
        'parent' => ContentBlockBlockType::input($form, ContentBlockBlockType::PARENT),
        'slot' => '' === $slot ? null : $slot,
        'position' => is_numeric($position) ? (int) $position : 0,
        'enabled' => '0' !== ContentBlockBlockType::input($form, ContentBlockBlockType::ENABLED),
        'source' => ContentBlockBlockType::input($form, ContentBlockBlockType::SOURCE),
      ];
    }

    return new self($entries);
  }

  /**
   * children
   * The keys of the blocks placed in a parent (and a slot), sorted by position then key; a fixed block first.
   *
   * @param string      $parent '' for the first level
   * @param string|null $slot
   *
   * @return list<string>
   */
  public function children(string $parent, ?string $slot = null): array
  {
    $children = array_filter($this->entries, static fn (array $entry): bool => $entry['parent'] === $parent && $entry['slot'] === $slot);
    uksort($children, static fn (string $a, string $b): int => [!$children[$a]['block']->fixed, $children[$a]['position'], $a] <=> [!$children[$b]['block']->fixed, $children[$b]['position'], $b]);

    return array_map('strval', array_keys($children));
  }

  /**
   * siblings
   * The blocks grouped by parent and slot, each group sorted.
   *
   * @return list<list<string>>
   */
  public function siblings(): array
  {
    $groups = [];
    foreach ($this->entries as $entry)
    {
      $groups[$entry['parent']."\0".(string) $entry['slot']] = [$entry['parent'], $entry['slot']];
    }

    return array_values(array_map(fn (array $group): array => $this->children($group[0], $group[1]), $groups));
  }

  /**
   * ancestors
   * The keys of the ancestors of a block, from the first level to its parent; null when its parents loop or one of
   * them is not in the form.
   *
   * @param string $key
   *
   * @return list<string>|null
   */
  public function ancestors(string $key): ?array
  {
    $ancestors = [];
    $parent = $this->entries[$key]['parent'] ?? '';
    while ('' !== $parent)
    {
      if (!isset($this->entries[$parent]) || $parent === $key || \in_array($parent, $ancestors, true))
      {
        return null;
      }
      array_unshift($ancestors, $parent);
      $parent = $this->entries[$parent]['parent'];
    }

    return $ancestors;
  }
}
