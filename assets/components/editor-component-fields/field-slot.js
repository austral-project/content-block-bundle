/*
 * This file is part of the Austral ContentBlock Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { own } from "./field-tree.js";

/**
 * What a slot group accepts ([data-content-block-slot-accepts]) is shown when its switch "can receive blocks"
 * ([data-content-block-slot-switch]) is on: the rows of the entry itself.
 */
export function applySlot(entry) {
  const input = own(entry, "input[data-content-block-slot-switch]");
  if (!input) {
    return;
  }
  Array.from(entry.querySelectorAll("[data-content-block-slot-accepts]")).filter((row) => row.closest(".collection-embed-element") === entry).forEach((row) => {
    row.classList.toggle("is-hidden-by-slot", !input.checked);
  });
}
