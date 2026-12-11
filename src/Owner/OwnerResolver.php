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

namespace Austral\ContentBlockBundle\Owner;

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Tree\ContentBlockTree;
use Austral\Contracts\Translate\TranslateMasterInterface;

/**
 * Austral Owner Resolver.
 *
 * Which entity carries the blocks of a render austral_content_block(object, area). Blocks are attached to the exact
 * entity (objectClassname + objectId), never copied between a master and its translations. Three cases:
 *
 * 1. a classic entity implementing ComponentsInterface: its blocks;
 * 2. a translation (TranslateChildInterface implementing ComponentsInterface) passed directly: its blocks; a master
 *    (TranslateMasterInterface) that is not itself an owner: the blocks of its current translation
 *    (getTranslateCurrent(); the referent translation when there is no current one or when the current one is not
 *    saved yet, a copy of the referent made by entity-translate-bundle);
 * 3. the master AND its translations are owners (blocks shared by the languages on the master, blocks by language on
 *    the translations): use different area names on the master and on the translation. When both carry blocks in the
 *    same area, the object passed wins (the master first): its translation is used only when the master has no block
 *    in this area.
 *
 * "Carries the area" means "has at least one block in this area": both candidates are loaded in the same two queries.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class OwnerResolver
{
  /**
   * candidates
   * The owners that may carry the blocks of an object, by order of priority.
   *
   * @param object $object
   *
   * @return list<ComponentsInterface>
   */
  public function candidates(object $object): array
  {
    $candidates = [];
    if ($object instanceof ComponentsInterface)
    {
      $candidates[] = $object;
    }
    if ($object instanceof TranslateMasterInterface)
    {
      $translation = $object->getTranslateCurrent();
      if (null === $translation || $translation->getIsCreate())
      {
        $translation = $object->getTranslateReferent();
      }
      if ($translation instanceof ComponentsInterface && $translation !== $object)
      {
        $candidates[] = $translation;
      }
    }

    return $candidates;
  }

  /**
   * choose
   * The tree of the first candidate that has blocks in the area, the tree of the first candidate when none has.
   *
   * @param list<ComponentsInterface>                      $candidates
   * @param array<string, array<string, ContentBlockTree>> $trees      trees by owner key ("<short classname>:<id>") and area
   * @param string                                         $area
   *
   * @return array{owner: ComponentsInterface, tree: ContentBlockTree}|null null without candidate
   */
  public function choose(array $candidates, array $trees, string $area): ?array
  {
    $first = null;
    foreach ($candidates as $candidate)
    {
      $tree = $trees["{$candidate->getClassname()}:{$candidate->getId()}"][$area] ?? new ContentBlockTree($candidate->getClassname(), $candidate->getId(), $area);
      $first ??= ['owner' => $candidate, 'tree' => $tree];
      if (!$tree->isEmpty())
      {
        return ['owner' => $candidate, 'tree' => $tree];
      }
    }

    return $first;
  }
}
