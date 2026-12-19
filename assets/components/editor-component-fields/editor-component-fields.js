/*
 * This file is part of the Austral ContentBlock Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { DomEventManager } from "@austral/design";
import abstractComponent from "@austral/design/core/abstract/abstractComponent";
import { nest, write } from "./field-tree.js";
import { addField } from "./field-add.js";
import { enableDrag } from "./field-drag.js";
import { applySlot } from "./field-slot.js";

/**
 * Tree of the fields of an EditorComponent (fieldset "fields" of the form of EditorComponentAdmin,
 * [data-content-block-field-tree]): the flat collection shown as a tree (field-tree.js), the buttons "add a field"
 * opening the aside of the field types (Austral:Aside of design-bundle, #content-block-field-types, the types are
 * Austral:Tiles buttons) and the field added from
 * the prototype of the type chosen (field-add.js), drag and drop (field-drag.js), what a slot accepts
 * (field-slot.js), the deletion of a field, the keyname of a field made from its name. The parent and the position of
 * every field are written again before the form is sent.
 */
export default class EditorComponentFields extends abstractComponent {

  static initComponent() {
    super.initComponent("content-block-field-tree");
  }

  create() {
    this.aside = this.element.querySelector("[data-content-block-field-types-panel]");
    this.parent = null;
    nest(this.element);
    write(this.element);
    this.element.querySelectorAll(".collection-embed-element").forEach((entry) => applySlot(entry));
    enableDrag(this.element);
  }

  addEventListener() {
    super.addEventListener();
    // Capture: before the listeners of design-bundle (delete of an entry, click outside the aside)
    DomEventManager.addListener("click", (event) => this.onClick(event), this.element, true);
    DomEventManager.addListener("change", (event) => {
      if (event.target.matches?.("input[data-content-block-slot-switch]")) {
        applySlot(event.target.closest(".collection-embed-element"));
      }
    }, this.element);
    DomEventManager.addListener("input", (event) => {
      if (event.target.matches?.("[data-content-block-field-types-search]")) {
        this.filter(event.target.value);
      }
      else if (event.target.matches?.("input[name$='[name]']")) {
        this.fillKeyname(event.target);
      }
    }, this.element);
    const form = this.element.closest("form");
    if (form) {
      this.addExternalListener("submit", () => write(this.element), form, true);
    }
  }

  onClick(event) {
    const target = event.target.closest ? event.target : null;
    const add = target?.closest("[data-content-block-field-add]");
    const type = target?.closest("[data-content-block-field-type-add]");
    const remove = target?.closest("[data-delete]");
    if (add) {
      this.stop(event);
      this.parent = add.getAttribute("data-content-block-field-add") || "";
      this.filter("");
      DomEventManager.dispatch("component::action.open", {button: add}, this.aside);
    }
    else if (type && this.parent !== null) {
      this.stop(event);
      const entry = addField(this.element, type.getAttribute("data-content-block-field-type-add"), this.parent);
      if (entry) {
        applySlot(entry);
      }
      this.parent = null;
      DomEventManager.dispatch("component::action.close", {}, this.aside);
      entry?.querySelector("input[type='text']")?.focus();
    }
    else if (remove && remove.closest(".collection-embed-element")) {
      this.stop(event);
      remove.closest(".collection-embed-element").remove();
      write(this.element);
    }
  }

  /**
   * The types of the aside matching the words searched.
   */
  filter(text) {
    const search = this.aside?.querySelector("[data-content-block-field-types-search]");
    if (search && search.value !== text) {
      search.value = text;
    }
    const words = text.toLowerCase().split(/\s+/).filter((word) => word !== "");
    let total = 0;
    this.aside?.querySelectorAll("[data-content-block-field-family]").forEach((family) => {
      let visible = 0;
      family.querySelectorAll("[data-content-block-field-type-item]").forEach((item) => {
        // The tile of the type (Austral:Tiles: the button in its item)
        const tile = item.closest(".tile") || item;
        tile.hidden = !words.every((word) => (item.getAttribute("data-search") || "").includes(word));
        visible += tile.hidden ? 0 : 1;
      });
      family.hidden = visible === 0;
      total += visible;
    });
    const empty = this.aside?.querySelector("[data-content-block-field-types-empty]");
    if (empty) {
      empty.hidden = total > 0;
    }
  }

  /**
   * The keyname of a field follows its name while it is empty or still the one made from the name (as in 3.1): a
   * keyname typed by the user is kept.
   */
  fillKeyname(name) {
    const entry = name.closest(".collection-embed-element");
    const keyname = entry ? Array.from(entry.querySelectorAll("input[name$='[keyname]']")).find((input) => input.closest(".collection-embed-element") === entry) : null;
    if (!keyname || (keyname.value !== "" && keyname.value !== keyname.dataset.keynameAuto)) {
      return;
    }
    keyname.value = EditorComponentFields.keyname(name.value);
    keyname.dataset.keynameAuto = keyname.value;
  }

  /**
   * The keyname made from a name: lowercase letters without their accents, digits and "_" ("Code postal" =>
   * "code_postal").
   */
  static keyname(name) {
    return name.normalize("NFD")
      .replace(/[\u0300-\u036f]/g, "")
      .toLowerCase()
      .replace(/œ/g, "oe")
      .replace(/æ/g, "ae")
      .replace(/ß/g, "ss")
      .replace(/[^a-z0-9]+/g, "_")
      .replace(/^_+|_+$/g, "");
  }

  stop(event) {
    event.preventDefault();
    event.stopPropagation();
    event.stopImmediatePropagation();
  }
}

DomEventManager.addListener("component::initialize", () => {
  EditorComponentFields.initComponent();
});
