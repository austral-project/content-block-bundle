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

/**
 * Austral Placement Decision.
 *
 * Whether a block can be placed somewhere and, when it cannot, why (one of the REASON_* constants, translated with
 * the key "content_block.placement.<reason>", domain austral).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class PlacementDecision
{
  /**
   * The EditorComponent is disabled.
   */
  public const string REASON_DISABLED = 'disabled';

  /**
   * The EditorComponent has no template for the channel of the owner.
   */
  public const string REASON_CHANNEL = 'channel';

  /**
   * The first level of an area is a container.
   */
  public const string REASON_CONTAINER_REQUIRED = 'container_required';

  /**
   * A container is only placed at the first level of an area.
   */
  public const string REASON_CONTAINER_NOT_ALLOWED = 'container_not_allowed';

  /**
   * The parent is not a container nor a layout block.
   */
  public const string REASON_PARENT = 'parent';

  /**
   * The slot is not a slot of the layout block.
   */
  public const string REASON_SLOT = 'slot';

  /**
   * The parent (its accepts), or the area at its first level, does not accept the block.
   */
  public const string REASON_NOT_ACCEPTED = 'not_accepted';

  /**
   * The area has its maximum number of containers (checked by the editor, not by PlacementRules::canPlace()).
   */
  public const string REASON_MAX_CONTAINERS = 'max_containers';

  /**
   * The parent does not accept the layout blocks (default of the slots).
   */
  public const string REASON_LAYOUT = 'layout';

  /**
   * The layout blocks are deeper than austral_content_block.layout_max_depth.
   */
  public const string REASON_MAX_DEPTH = 'max_depth';

  /**
   * The restrictions of the block refuse this owner, area or container.
   */
  public const string REASON_RESTRICTION = 'restriction';

  /**
   * The library is reserved to the layout (accessibleInContent false).
   */
  public const string REASON_LIBRARY_NOT_IN_CONTENT = 'library_not_in_content';

  /**
   * The library would contain itself.
   */
  public const string REASON_LOOP = 'loop';

  /**
   * PlacementDecision constructor
   *
   * @param bool        $allowed
   * @param string|null $reason  one of the REASON_* constants when it is refused
   */
  private function __construct(
    public bool $allowed,
    public ?string $reason = null,
  ) {
  }

  /**
   * allow
   *
   * @return self
   */
  public static function allow(): self
  {
    return new self(true);
  }

  /**
   * refuse
   *
   * @param string $reason one of the REASON_* constants
   *
   * @return self
   */
  public static function refuse(string $reason): self
  {
    return new self(false, $reason);
  }

  /**
   * getMessageKey
   * Translation key of the reason (domain austral), null when it is allowed.
   *
   * @return string|null
   */
  public function getMessageKey(): ?string
  {
    return null !== $this->reason ? "content_block.placement.{$this->reason}" : null;
  }
}
