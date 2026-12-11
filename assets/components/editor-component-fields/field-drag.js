/*
 * This file is part of the Austral ContentBlock Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { write } from "./field-tree.js";

/**
 * Drag and drop of the fields by their handle ([data-content-block-field-handle]): into the first level or into a
 * group or a list (not into the field itself), before the field under the pointer.
 */
export function enableDrag(tree) {
  let dragged = null;
  const listAt = (target) => {
    const list = target && target.closest ? target.closest("[data-content-block-field-children], [data-collection-container]") : null;
    return list && tree.contains(list) && dragged && !dragged.contains(list) ? list : null;
  };
  tree.addEventListener("dragstart", (event) => {
    const handle = event.target.closest ? event.target.closest("[data-content-block-field-handle]") : null;
    dragged = handle ? handle.closest(".collection-embed-element") : null;
    if (dragged) {
      event.dataTransfer.effectAllowed = "move";
      event.dataTransfer.setData("text/plain", "");
      dragged.classList.add("is-dragged");
    }
  });
  tree.addEventListener("dragover", (event) => {
    if (listAt(event.target)) {
      event.preventDefault();
    }
  });
  tree.addEventListener("drop", (event) => {
    const list = listAt(event.target);
    if (!list) {
      return;
    }
    event.preventDefault();
    const before = Array.from(list.children).find((child) => child !== dragged && child.contains(event.target));
    list.insertBefore(dragged, before || null);
    write(tree);
  });
  tree.addEventListener("dragend", () => {
    dragged?.classList.remove("is-dragged");
    dragged = null;
  });
}
