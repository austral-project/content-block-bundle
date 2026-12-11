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

namespace Austral\ContentBlockBundle\Tree;

/**
 * Austral ContentBlock Tree.
 *
 * The blocks of an area of an owner: its containers (any block for a Guideline), each with its blocks. Immutable and
 * serialisable (no entity): the cache of lot 3 keeps it, the internal links as placeholders.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ContentBlockTree implements \JsonSerializable
{
  /**
   * ContentBlockTree constructor
   *
   * @param string      $ownerClass short classname of the owner (Component::objectClassname)
   * @param string      $ownerId
   * @param string      $area
   * @param list<Block> $blocks     blocks of the first level
   */
  public function __construct(
    public string $ownerClass,
    public string $ownerId,
    public string $area,
    public array $blocks = [],
  ) {
  }

  /**
   * isEmpty
   *
   * @return bool
   */
  public function isEmpty(): bool
  {
    return [] === $this->blocks;
  }

  /**
   * isDynamic
   * Whether one of the blocks depends on the request.
   *
   * @return bool
   */
  public function isDynamic(): bool
  {
    foreach ($this->blocks as $block)
    {
      if ($block->isDynamic())
      {
        return true;
      }
    }

    return false;
  }

  /**
   * withBlocks
   *
   * @param list<Block> $blocks
   *
   * @return self
   */
  public function withBlocks(array $blocks): self
  {
    return new self($this->ownerClass, $this->ownerId, $this->area, $blocks);
  }

  /**
   * {@inheritDoc}
   *
   * @return array<string, mixed>
   */
  public function jsonSerialize(): array
  {
    return ['owner' => ['class' => $this->ownerClass, 'id' => $this->ownerId], 'area' => $this->area, 'blocks' => $this->blocks];
  }
}
