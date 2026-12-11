/*
 * This file is part of the Austral ContentBlock Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { DomEventManager } from "@austral/design";
import { listOf, write } from "./field-tree.js";

/**
 * Adds a field of a type in a parent ("" at the first level): the prototype of the type (rendered once in the page,
 * [data-content-block-field-prototypes]: its placeholder) with a new key.
 *
 * @return {Element|null} the entry added
 */
export function addField(tree, type, parent) {
  const prototypes = tree.querySelector("[data-content-block-field-prototypes]");
  const template = prototypes ? Array.from(prototypes.children).find((child) => child.matches("template") && child.getAttribute("data-content-block-field-prototype") === type) : null;
  const list = listOf(tree, parent);
  if (!template || !list) {
    return null;
  }
  const holder = document.createElement("div");
  holder.innerHTML = template.innerHTML.split(prototypes.getAttribute("data-content-block-field-prototypes")).join(newKey());
  const entry = holder.firstElementChild;
  if (!entry) {
    return null;
  }
  list.append(entry);
  write(tree);
  DomEventManager.dispatch("components::load", {timeout: 0});
  return entry;
}

function newKey() {
  const values = new Uint32Array(2);
  window.crypto.getRandomValues(values);
  return "n" + Array.from(values).map((value) => value.toString(36)).join("").slice(0, 16);
}
