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

namespace Austral\ContentBlockBundle\Placement;

use Austral\ContentBlockBundle\Area\AreaRegistry;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;

/**
 * Austral Placement Rules.
 *
 * What can go where (used by the admin to offer and to check the blocks). A block is placed only when both sides
 * accept it, in this order:
 *
 * 1. the EditorComponent is enabled and has a template for the channel of the owner (the template is the permission);
 * 2. structure: the first level of an area is a container, a container is only at the
 *    first level, a block goes in a container or in a declared slot of a layout block;
 * 3. a Library is accessibleInContent and does not contain the place (loop);
 * 4. parent side: at the first level, the containers accepted by the area (austral_content_block.areas, every
 *    container by default; their maximum number: maxContainers()); below, its "accepts" (the container's, or the
 *    slot's): {"categories": […], "components": […keynames], "layout": bool, "libraries": bool}; no category nor
 *    component: every block. A container accepts the layout blocks by default, a slot refuses them by default; the
 *    libraries are accepted by default;
 * 5. a layout block: at most austral_content_block.layout_max_depth layout blocks in each other;
 * 6. block side, its restrictions: [{"value": "<owner classname>:<all|owner id>", "condition": "include|exclude",
 *    "area": "<area|all>", "container": "<container keyname|all>"}]. "all" as classname matches every owner; the
 *    classname matches the owner or, for a translation, its master. An exclude that matches refuses; when there are
 *    includes, one of them must match.
 *
 * Indirect loops (a library placed in a library that it contains) are refused when the caller gives the libraries
 * containing the place (ParentContext::withLibrary()); the render ignores them anyway (ComponentLoader).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class PlacementRules
{
  /**
   * Value of a restriction or of an area that matches every value.
   */
  public const string ALL = 'all';

  /**
   * PlacementRules constructor
   *
   * @param int          $layoutMaxDepth austral_content_block.layout_max_depth
   * @param AreaRegistry $areas          limits of the areas
   */
  public function __construct(
    private readonly int $layoutMaxDepth = 2,
    private readonly AreaRegistry $areas = new AreaRegistry(),
  ) {
  }

  /**
   * canPlace
   *
   * @param EditorComponentInterface|LibraryInterface $candidate
   * @param ParentContext                             $context
   *
   * @return PlacementDecision
   */
  public function canPlace(EditorComponentInterface|LibraryInterface $candidate, ParentContext $context): PlacementDecision
  {
    $reason = $this->candidateReason($candidate, $context)
      ?? $this->structure($candidate, $context)
      ?? $this->libraryReason($candidate, $context)
      ?? $this->parentReason($candidate, $context)
      ?? ($this->restrictionsAllow($candidate->getRestrictions(), $context) ? null : PlacementDecision::REASON_RESTRICTION);

    return null === $reason ? PlacementDecision::allow() : PlacementDecision::refuse($reason);
  }

  /**
   * maxContainers
   * The maximum number of containers of an area, null without maximum. canPlace() does not count the blocks of the
   * area: the editor does.
   *
   * @param ParentContext $context
   *
   * @return int|null
   */
  public function maxContainers(ParentContext $context): ?int
  {
    return $this->areas->limits($context->ownerClasses, $context->area)->max;
  }

  /**
   * autoContainer
   * The keyname of the container that the editor adds to an area when it has none, null when there is none.
   *
   * @param ParentContext $context
   *
   * @return string|null
   */
  public function autoContainer(ParentContext $context): ?string
  {
    return $this->areas->limits($context->ownerClasses, $context->area)->auto;
  }

  /**
   * candidateReason
   * An EditorComponent is enabled and has a template for the channel of the owner.
   *
   * @param EditorComponentInterface|LibraryInterface $candidate
   * @param ParentContext                             $context
   *
   * @return string|null the reason of the refusal, null when it is accepted
   */
  private function candidateReason(EditorComponentInterface|LibraryInterface $candidate, ParentContext $context): ?string
  {
    if (!$candidate instanceof EditorComponentInterface)
    {
      return null;
    }
    if (!$candidate->getIsEnabled())
    {
      return PlacementDecision::REASON_DISABLED;
    }

    return $candidate->hasTemplate($context->channel) ? null : PlacementDecision::REASON_CHANNEL;
  }

  /**
   * libraryReason
   * A Library is accessibleInContent and does not contain the place.
   *
   * @param EditorComponentInterface|LibraryInterface $candidate
   * @param ParentContext                             $context
   *
   * @return string|null the reason of the refusal, null when it is accepted
   */
  private function libraryReason(EditorComponentInterface|LibraryInterface $candidate, ParentContext $context): ?string
  {
    if (!$candidate instanceof LibraryInterface)
    {
      return null;
    }
    if (!$candidate->getAccessibleInContent())
    {
      return PlacementDecision::REASON_LIBRARY_NOT_IN_CONTENT;
    }

    return \in_array($candidate->getId(), $context->libraryIds, true) ? PlacementDecision::REASON_LOOP : null;
  }

  /**
   * parentReason
   * The containers accepted by the area at its first level; below, the accepts of the parent, the layout blocks and
   * their depth.
   *
   * @param EditorComponentInterface|LibraryInterface $candidate
   * @param ParentContext                             $context
   *
   * @return string|null the reason of the refusal, null when it is accepted
   */
  private function parentReason(EditorComponentInterface|LibraryInterface $candidate, ParentContext $context): ?string
  {
    if ($context->isRoot())
    {
      return $this->areas->limits($context->ownerClasses, $context->area)->accepts($candidate->getKeyname()) ? null : PlacementDecision::REASON_NOT_ACCEPTED;
    }
    $accepts = $this->accepts($context);
    // A container that receives no blocks (allowed content: "blocks": false)
    if (false === ($accepts['blocks'] ?? true) || !$this->isAccepted($candidate, $accepts))
    {
      return PlacementDecision::REASON_NOT_ACCEPTED;
    }
    if (!$candidate instanceof EditorComponentInterface || !$candidate->isLayout())
    {
      return null;
    }
    if (!(bool) ($accepts['layout'] ?? !$context->parent?->isLayout()))
    {
      return PlacementDecision::REASON_LAYOUT;
    }

    return $context->layoutDepth + 1 > $this->layoutMaxDepth ? PlacementDecision::REASON_MAX_DEPTH : null;
  }

  /**
   * filter
   * The candidates that can be placed.
   *
   * @template C of EditorComponentInterface|LibraryInterface
   *
   * @param iterable<C>   $candidates
   * @param ParentContext $context
   *
   * @return list<C>
   */
  public function filter(iterable $candidates, ParentContext $context): array
  {
    $allowed = [];
    foreach ($candidates as $candidate)
    {
      if ($this->canPlace($candidate, $context)->allowed)
      {
        $allowed[] = $candidate;
      }
    }

    return $allowed;
  }

  /**
   * structure
   * The reason why the structure refuses the block, null when it accepts it.
   *
   * @param EditorComponentInterface|LibraryInterface $candidate
   * @param ParentContext                             $context
   *
   * @return string|null
   */
  private function structure(EditorComponentInterface|LibraryInterface $candidate, ParentContext $context): ?string
  {
    $isContainer = $candidate instanceof EditorComponentInterface && $candidate->getIsContainer();
    if ($context->isRoot())
    {
      if ($isContainer)
      {
        return null;
      }

      return PlacementDecision::REASON_CONTAINER_REQUIRED;
    }
    if ($isContainer)
    {
      return PlacementDecision::REASON_CONTAINER_NOT_ALLOWED;
    }
    $parent = $context->parent;
    if (null !== $parent && $parent->isLayout())
    {
      return null !== $context->slot && \array_key_exists($context->slot, $parent->getSlots()) ? null : PlacementDecision::REASON_SLOT;
    }
    if (null !== $parent && $parent->getIsContainer())
    {
      return null === $context->slot ? null : PlacementDecision::REASON_SLOT;
    }

    return PlacementDecision::REASON_PARENT;
  }

  /**
   * accepts
   * The accepts of the parent: of the container, or of the slot of the layout block.
   *
   * @param ParentContext $context
   *
   * @return array<string, mixed>
   */
  private function accepts(ParentContext $context): array
  {
    $parent = $context->parent;
    if (null === $parent)
    {
      return [];
    }
    if ($parent->isLayout())
    {
      $accepts = $parent->getSlots()[(string) $context->slot]['accepts'] ?? [];

      return \is_array($accepts) ? $accepts : [];
    }

    return $parent->getAccepts();
  }

  /**
   * isAccepted
   *
   * @param EditorComponentInterface|LibraryInterface $candidate
   * @param array<string, mixed>                      $accepts
   *
   * @return bool
   */
  private function isAccepted(EditorComponentInterface|LibraryInterface $candidate, array $accepts): bool
  {
    if ($candidate instanceof LibraryInterface)
    {
      return (bool) ($accepts['libraries'] ?? true);
    }
    $categories = \is_array($accepts['categories'] ?? null) ? $accepts['categories'] : [];
    $components = \is_array($accepts['components'] ?? null) ? $accepts['components'] : [];
    if ([] === $categories && [] === $components)
    {
      return true;
    }

    return \in_array($candidate->getCategory(), $categories, true) || \in_array($candidate->getKeyname(), $components, true);
  }

  /**
   * restrictionsAllow
   *
   * @param array<int, array<string, mixed>> $restrictions
   * @param ParentContext                    $context
   *
   * @return bool
   */
  private function restrictionsAllow(array $restrictions, ParentContext $context): bool
  {
    $hasInclude = false;
    $included = false;
    foreach ($restrictions as $restriction)
    {
      $matches = $this->restrictionMatches($restriction, $context);
      if ('exclude' === ($restriction['condition'] ?? null))
      {
        if ($matches)
        {
          return false;
        }

        continue;
      }
      $hasInclude = true;
      $included = $included || $matches;
    }

    return !$hasInclude || $included;
  }

  /**
   * restrictionMatches
   *
   * @param array<string, mixed> $restriction
   * @param ParentContext        $context
   *
   * @return bool
   */
  private function restrictionMatches(array $restriction, ParentContext $context): bool
  {
    [$classname, $scope] = array_pad(explode(':', (string) ($restriction['value'] ?? ''), 2), 2, self::ALL);
    if (self::ALL !== $classname && !\in_array($classname, $context->ownerClasses, true))
    {
      return false;
    }
    if (self::ALL !== $scope && '' !== $scope && !\in_array($scope, $context->ownerIds, true))
    {
      return false;
    }
    $area = (string) ($restriction['area'] ?? self::ALL);
    if (self::ALL !== $area && '' !== $area && $area !== $context->area)
    {
      return false;
    }
    $container = (string) ($restriction['container'] ?? self::ALL);

    return self::ALL === $container || '' === $container || $container === $context->containerKeyname;
  }
}
