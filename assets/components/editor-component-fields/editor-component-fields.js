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

/**
 * Tree of the fields of an EditorComponent (fieldset "fields" of the form of EditorComponentAdmin,
 * [data-content-block-field-tree]).
 *
 * - The buttons "add" of the collections of the tree (the root, the children of a group or a list: CollectionEmbedField of
 *   form-bundle, [data-collection-add]) open the panel of the field types ([data-content-block-field-types-panel]):
 *   the types by family, with a search. A click on a type adds an entry from the prototype of the collection (its
 *   placeholder, data-replace-id of its container, replaced by a new key) with its type chosen, at the end of the
 *   collection, its settings shown.
 * - Each entry shows only the settings of its type: the rows [data-content-block-field-types] list the types they apply
 *   to; only the rows of the entry itself, not those of the entries of its children (the tree is nested).
 * - The deletion of an entry, and the positions of the entries (in the order of the page) written in their inputs
 *   [data-collection-sortabled] when an entry is added and before the form is sent.
 */
export default class EditorComponentFields extends abstractComponent {

  static initComponent() {
    super.initComponent("content-block-field-tree");
  }

  create() {
    this.panel = this.element.querySelector("[data-content-block-field-types-panel]");
    this.target = null;
    this.opener = null;
    this.form = this.element.closest("form");
    this.element.querySelectorAll(".collection-embed-element").forEach((entry) => this.applyType(entry));
  }

  addEventListener() {
    super.addEventListener();
    // Capture: before the listeners of the collection of design-bundle on its buttons (add without type, delete)
    DomEventManager.addListener("click", (event) => this.onClick(event), this.element, true);
    DomEventManager.addListener("change", (event) => this.onChange(event), this.element);
    DomEventManager.addListener("input", (event) => this.onSearch(event), this.element);
    DomEventManager.addListener("keydown", (event) => this.onKeydown(event), this.element);
    if (this.form) {
      this.addExternalListener("submit", () => this.writeAllPositions(), this.form, true);
    }
  }

  /* ---------- Events ---------- */

  onClick(event) {
    const target = event.target;
    if (!target || typeof target.closest !== "function") {
      return;
    }
    const add = target.closest("[data-collection-add]");
    if (add && this.element.contains(add)) {
      EditorComponentFields.stop(event);
      this.open(add.closest("[data-collection]"), add);
      return;
    }
    const remove = target.closest("[data-delete]");
    if (remove && this.element.contains(remove) && remove.closest(".collection-embed-element")) {
      EditorComponentFields.stop(event);
      this.remove(remove.closest(".collection-embed-element"));
      return;
    }
    const type = target.closest("[data-content-block-field-type-add]");
    if (type) {
      EditorComponentFields.stop(event);
      this.addField(type.getAttribute("data-content-block-field-type-add"));
      return;
    }
    if (target.closest("[data-content-block-field-types-close]")) {
      EditorComponentFields.stop(event);
      this.close();
    }
  }

  onChange(event) {
    const select = event.target;
    if (select && select.matches && select.matches("select[data-content-block-field-type]")) {
      this.applyType(select.closest(".collection-embed-element"));
    }
  }

  onSearch(event) {
    if (event.target && event.target.matches && event.target.matches("[data-content-block-field-types-search]")) {
      this.filter();
    }
  }

  onKeydown(event) {
    if (event.key === "Escape" && this.panel && !this.panel.hidden) {
      event.preventDefault();
      this.close();
    }
  }

  /* ---------- Panel of the field types ---------- */

  open(collection, opener) {
    if (!collection || !this.panel) {
      return;
    }
    this.target = collection;
    this.opener = opener;
    const search = this.panel.querySelector("[data-content-block-field-types-search]");
    if (search) {
      search.value = "";
    }
    this.filter();
    this.panel.hidden = false;
    this.element.classList.add("has-field-types-panel");
    (search || this.panel.querySelector("button"))?.focus();
  }

  close(focusOpener = true) {
    if (this.panel) {
      this.panel.hidden = true;
    }
    this.element.classList.remove("has-field-types-panel");
    const opener = this.opener;
    this.opener = null;
    this.target = null;
    if (focusOpener && opener && document.contains(opener)) {
      opener.focus();
    }
  }

  filter() {
    const search = this.panel?.querySelector("[data-content-block-field-types-search]");
    const words = (search ? search.value : "").toLowerCase().split(/\s+/).filter((word) => word !== "");
    let visible = 0;
    this.panel?.querySelectorAll("[data-content-block-field-family]").forEach((family) => {
      let familyVisible = 0;
      family.querySelectorAll("[data-content-block-field-type-item]").forEach((item) => {
        const match = words.every((word) => (item.getAttribute("data-search") || "").includes(word));
        item.hidden = !match;
        familyVisible += match ? 1 : 0;
      });
      family.hidden = familyVisible === 0;
      visible += familyVisible;
    });
    const empty = this.panel?.querySelector("[data-content-block-field-types-empty]");
    if (empty) {
      empty.hidden = visible > 0;
    }
  }

  /* ---------- Entries ---------- */

  /**
   * Adds an entry of a type at the end of the collection chosen: its prototype (data-collection of design-bundle) with
   * the placeholder of the collection replaced by a new key (the prototypes of its children keep theirs).
   */
  addField(type) {
    const collection = this.target;
    const container = collection ? collection.querySelector(":scope > [data-collection-container]") : null;
    if (!collection || !container || !type) {
      return;
    }
    let parameters = {};
    try {
      parameters = JSON.parse(collection.getAttribute("data-collection") || "{}");
    } catch {
      return;
    }
    const template = (parameters.templates || {})[parameters.keyname];
    const placeholder = container.getAttribute("data-replace-id") || "__name__";
    if (typeof template !== "string") {
      return;
    }
    const key = EditorComponentFields.newKey();
    const parsed = new DOMParser().parseFromString(template.split(placeholder).join(key), "text/html");
    const entry = parsed.body.firstElementChild;
    if (!entry) {
      return;
    }
    entry.setAttribute("data-embed-id", key);
    const select = EditorComponentFields.own(entry, "select[data-content-block-field-type]")[0];
    if (select) {
      // Chosen in the markup: the select of design-bundle reads it when it is initialised (components::load)
      select.querySelectorAll("option").forEach((option) => {
        option.selected = option.value === type;
        option.toggleAttribute("selected", option.value === type);
      });
      select.value = type;
    }
    container.append(entry);
    this.applyType(entry);
    this.writePositions(container);
    this.refreshButtons(collection);
    this.close(false);
    DomEventManager.dispatch("components::load", {timeout: 0});
    EditorComponentFields.own(entry, "input[type='text']")[0]?.focus();
  }

  remove(entry) {
    const container = entry.parentElement;
    const collection = container ? container.closest("[data-collection]") : null;
    DomEventManager.dispatch("component::delete", {element: entry, embed: entry}, container);
    entry.remove();
    if (container) {
      this.writePositions(container);
    }
    if (collection) {
      this.refreshButtons(collection);
    }
  }

  /**
   * Shows the settings of the type of an entry (its own rows: not the rows of the entries of its children).
   */
  applyType(entry) {
    if (!entry) {
      return;
    }
    const select = EditorComponentFields.own(entry, "select[data-content-block-field-type]")[0];
    const type = select ? select.value : "";
    EditorComponentFields.own(entry, "[data-content-block-field-types]").forEach((row) => {
      const types = (row.getAttribute("data-content-block-field-types") || "").split(" ").filter((name) => name !== "");
      row.classList.toggle("is-hidden-by-type", !types.includes(type));
    });
  }

  writePositions(container) {
    Array.from(container.children).filter((child) => child.classList.contains("collection-embed-element")).forEach((entry, index) => {
      const input = EditorComponentFields.own(entry, "[data-collection-sortabled]")[0];
      if (input) {
        input.value = String(index);
      }
    });
  }

  writeAllPositions() {
    this.element.querySelectorAll("[data-collection-container]").forEach((container) => this.writePositions(container));
  }

  refreshButtons(collection) {
    const container = collection.querySelector(":scope > [data-collection-container]");
    const count = container ? Array.from(container.children).filter((child) => child.classList.contains("collection-embed-element")).length : 0;
    collection.querySelectorAll(":scope > .toggle-view").forEach((element) => element.classList.toggle("hide", count === 0));
  }

  /* ---------- Helpers ---------- */

  /**
   * The elements of an entry that are its own: not in the entries of its children.
   */
  static own(entry, selector) {
    return Array.from(entry.querySelectorAll(selector)).filter((element) => element.closest(".collection-embed-element") === entry);
  }

  static stop(event) {
    event.preventDefault();
    event.stopPropagation();
    event.stopImmediatePropagation();
  }

  static newKey() {
    const values = new Uint32Array(2);
    window.crypto.getRandomValues(values);
    return "n" + Array.from(values).map((value) => value.toString(36)).join("").slice(0, 16);
  }
}

DomEventManager.addListener("component::initialize", () => {
  EditorComponentFields.initComponent();
});
