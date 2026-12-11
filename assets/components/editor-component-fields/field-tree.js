/*
 * This file is part of the Austral ContentBlock Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

/**
 * The tree of the fields from the flat collection: each entry (.collection-embed-element) has its parent (hidden
 * input [data-content-block-field-parent]: the reference of a group or a list, empty at the first level) and its
 * position; a group or a list has the place of its children ([data-content-block-field-children="<its reference>"]).
 */

const ENTRY = ".collection-embed-element";

/**
 * The first element of an entry matching a selector that is its own (not in the entries of its children).
 */
export function own(entry, selector) {
  return Array.from(entry.querySelectorAll(selector)).find((element) => element.closest(ENTRY) === entry) || null;
}

/**
 * The container of the entries of the first level.
 */
export function rootList(tree) {
  return tree.querySelector("[data-collection-container]");
}

/**
 * The place of the entries of a parent: its children, or the first level ("" parent).
 */
export function listOf(tree, parent) {
  return parent === "" ? rootList(tree) : tree.querySelector("[data-content-block-field-children='" + CSS.escape(parent) + "']");
}

/**
 * Moves the entries (in the order of the page: a parent before its children) into the place of their parent.
 */
export function nest(tree) {
  const root = rootList(tree);
  Array.from(root ? root.children : []).forEach((entry) => {
    const parent = own(entry, "[data-content-block-field-parent]")?.value || "";
    const list = parent === "" ? null : listOf(tree, parent);
    if (list && !entry.contains(list)) {
      list.append(entry);
    }
  });
}

/**
 * Writes the parent and the position of every entry from its place in the page; the buttons "add a field" of the
 * deepest level are hidden (data-content-block-field-tree: the most levels).
 */
export function write(tree) {
  const max = parseInt(tree.getAttribute("data-content-block-field-tree"), 10) || 0;
  const lists = [rootList(tree), ...tree.querySelectorAll("[data-content-block-field-children]")].filter((list) => list);
  lists.forEach((list) => {
    const parent = list.getAttribute("data-content-block-field-children") || "";
    Array.from(list.children).filter((child) => child.matches(ENTRY)).forEach((entry, index) => {
      const parentInput = own(entry, "[data-content-block-field-parent]");
      const position = own(entry, "[data-collection-sortabled]");
      if (parentInput) {
        parentInput.value = parent;
      }
      if (position) {
        position.value = String(index);
      }
      const add = own(entry, "[data-content-block-field-add]");
      if (add && max > 0) {
        add.hidden = depth(entry) >= max;
      }
    });
  });
}

/**
 * The level of an entry (1 at the first level).
 */
export function depth(entry) {
  let level = 1;
  for (let list = entry.parentElement?.closest("[data-content-block-field-children]"); list; list = list.parentElement?.closest("[data-content-block-field-children]")) {
    level++;
  }
  return level;
}
