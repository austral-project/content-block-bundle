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

use Austral\ContentBlockBundle\Entity\Interfaces\ComponentsInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\EditorComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\GuidelineInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\LibraryInterface;
use Austral\Contracts\Translate\TranslateChildInterface;

/**
 * Austral Parent Context.
 *
 * Where a block would be placed: the owner (its short classname and id, and the ones of its master for a
 * translation: a restriction "Library:all" applies to the blocks of a LibraryTranslate), the area, the channel of the
 * owner, the parent (null for the first level of the area), the slot of a layout block, the container above it, the
 * number of layout blocks above it and the libraries that contain it (loop).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ParentContext
{
  /**
   * ParentContext constructor
   *
   * @param list<string>                  $ownerClasses     short classnames of the owner and of its master
   * @param list<string>                  $ownerIds         ids of the owner and of its master
   * @param string                        $area
   * @param string                        $channel
   * @param bool                          $anyRootBlock     the owner is a Guideline: the first level is not a container
   * @param EditorComponentInterface|null $parent           container or layout block, null for the first level
   * @param string|null                   $slot             slot of the layout block
   * @param string|null                   $containerKeyname keyname of the container above the place
   * @param int                           $layoutDepth      number of layout blocks above the place (the parent included)
   * @param list<string>                  $libraryIds       ids of the libraries that contain the place
   */
  public function __construct(
    public array $ownerClasses,
    public array $ownerIds,
    public string $area,
    public string $channel,
    public bool $anyRootBlock = false,
    public ?EditorComponentInterface $parent = null,
    public ?string $slot = null,
    public ?string $containerKeyname = null,
    public int $layoutDepth = 0,
    public array $libraryIds = [],
  ) {
  }

  /**
   * forOwner
   * The first level of an area of an owner.
   *
   * @param ComponentsInterface $owner
   * @param string              $area
   *
   * @return self
   */
  public static function forOwner(ComponentsInterface $owner, string $area = ComponentsInterface::DEFAULT_AREA): self
  {
    $classes = [$owner->getClassname()];
    $ids = [$owner->getId()];
    $libraryIds = [];
    if ($owner instanceof TranslateChildInterface)
    {
      $master = $owner->getMaster();
      $classes[] = $master->getClassname();
      $ids[] = $master->getId();
      if ($master instanceof LibraryInterface)
      {
        $libraryIds[] = $master->getId();
      }
    }

    return new self(
      ownerClasses: array_values(array_unique($classes)),
      ownerIds: array_values(array_unique($ids)),
      area: $area,
      channel: $owner->getContentBlockChannel(),
      anyRootBlock: $owner instanceof GuidelineInterface,
      libraryIds: $libraryIds,
    );
  }

  /**
   * withParent
   * The place inside a container or a slot of a layout block.
   *
   * @param EditorComponentInterface $parent
   * @param string|null              $slot   slot of a layout block
   *
   * @return self
   */
  public function withParent(EditorComponentInterface $parent, ?string $slot = null): self
  {
    return new self(
      ownerClasses: $this->ownerClasses,
      ownerIds: $this->ownerIds,
      area: $this->area,
      channel: $this->channel,
      anyRootBlock: $this->anyRootBlock,
      parent: $parent,
      slot: $slot,
      containerKeyname: $parent->getIsContainer() ? $parent->getKeyname() : $this->containerKeyname,
      layoutDepth: $this->layoutDepth + ($parent->isLayout() ? 1 : 0),
      libraryIds: $this->libraryIds,
    );
  }

  /**
   * withLibrary
   * The place inside a library (its blocks), to refuse the library itself there.
   *
   * @param string $libraryId
   *
   * @return self
   */
  public function withLibrary(string $libraryId): self
  {
    return new self(
      ownerClasses: $this->ownerClasses,
      ownerIds: $this->ownerIds,
      area: $this->area,
      channel: $this->channel,
      anyRootBlock: $this->anyRootBlock,
      parent: $this->parent,
      slot: $this->slot,
      containerKeyname: $this->containerKeyname,
      layoutDepth: $this->layoutDepth,
      libraryIds: array_values(array_unique([...$this->libraryIds, $libraryId])),
    );
  }

  /**
   * isRoot
   *
   * @return bool
   */
  public function isRoot(): bool
  {
    return null === $this->parent;
  }
}
