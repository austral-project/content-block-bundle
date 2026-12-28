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

/**
 * Austral Value Context.
 *
 * The block whose values ValueWriter writes: its key, whether it is a new block (its rows are new rows: the number of a
 * row sent is ignored), the changes of the call.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @internal
 */
final readonly class ValueContext
{
  /**
   * ValueContext constructor
   *
   * @param string        $block   key of the block
   * @param bool          $new     a new block (added or duplicated by the call)
   * @param EditorChanges $changes
   */
  public function __construct(
    public string $block,
    public bool $new,
    public EditorChanges $changes,
  ) {
  }
}
