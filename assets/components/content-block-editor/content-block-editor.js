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
 * Editor of the blocks of an area (form theme content-block-editor.html.twig of content-block-bundle).
 *
 * The page is rendered by the server; this component only moves the elements of the form and writes the hidden inputs
 * of the blocks (parent, slot, position, enabled, source), read again by the server when the form of the owner is
 * saved (one POST with its CSRF token). Every place offers only the candidates the server allows there
 * (data-content-block-places: keys of the candidates by place); the server checks them again.
 *
 * Key of a place: "root" for the first level, else "<keyname of the container above>|<id of the EditorComponent of the
 * parent block>|<slot>|<number of layout blocks above, the parent included>" (EditorState::placeKey()).
 *
 * The panels are Asides of design-bundle: "add a container / a block" on the left (moved to the end of the page),
 * the settings of a block on the right (in the block: its inputs stay in the form); opened by their events, closed by
 * their button, Escape or a click outside (the focus goes back to the button that opened them). One is open at a time.
 * A block is an Austral:Card of design-bundle (component collapse: its title opens and closes its body, class
 * is-open); the candidates of the aside "add" are Austral:Tiles buttons.
 *
 * Keyboard: every action is a button (move up / down, duplicate, enable, settings, preview, delete); the changes are
 * announced in a live region. Drag and drop (pointer) moves the blocks and adds the candidates of the aside.
 */
export default class ContentBlockEditor extends abstractComponent {

  static initComponent() {
    super.initComponent("content-block-editor");
  }

  create() {
    this.places = ContentBlockEditor.json(this.element.getAttribute("data-content-block-places"), {});
    this.labels = ContentBlockEditor.json(this.element.getAttribute("data-content-block-labels"), {});
    this.live = this.element.querySelector("[data-content-block-live]");
    this.addPanel = this.element.querySelector("[data-content-block-panel='add']");
    // The aside "add" at the end of the page: fixed on the left over the layout of the admin, whatever the containers
    // of the editor (its events are listened to below)
    if (this.addPanel) {
      document.body.append(this.addPanel);
    }
    this.target = null;
    this.dragged = null;
    this.form = this.element.closest("form");
    this.element.querySelectorAll("[data-content-block-block]").forEach((block) => this.initBlock(block));
    this.element.querySelectorAll(".content-block-block.has-error").forEach((block) => this.expand(block, true));
    this.refresh();
  }

  addEventListener() {
    super.addEventListener();
    DomEventManager.addListener("click", (event) => this.onClick(event), this.element);
    DomEventManager.addListener("change", (event) => this.onChange(event), this.element);
    DomEventManager.addListener("input", (event) => this.onSearch(event), this.element);
    DomEventManager.addListener("dragstart", (event) => this.onDragStart(event), this.element);
    DomEventManager.addListener("dragover", (event) => this.onDragOver(event), this.element);
    DomEventManager.addListener("drop", (event) => this.onDrop(event), this.element);
    DomEventManager.addListener("dragend", () => this.onDragEnd(), this.element);
    if (this.addPanel) {
      this.addExternalListener("click", (event) => this.onClick(event), this.addPanel);
      this.addExternalListener("input", (event) => this.onSearch(event), this.addPanel);
      this.addExternalListener("dragstart", (event) => this.onDragStart(event), this.addPanel);
      this.addExternalListener("dragend", () => this.onDragEnd(), this.addPanel);
    }
    // An aside closed by its button, Escape or a click outside (Aside of design-bundle): no place chosen any more
    this.addExternalListener("component::close.finish", (event) => {
      if (event.detail?.component?.element === this.addPanel) {
        this.target = null;
      }
    }, document);
    if (this.form) {
      // The structure is written again just before the form is sent (also by the ReloadTrigger module)
      this.addExternalListener("submit", () => this.writeStructure(), this.form, true);
    }
  }

  /**
   * The aside "add" was moved to the end of the page: removed with the editor (reload of the content).
   */
  destroy() {
    this.addPanel?.remove();
    super.destroy();
  }

  /* ---------- Events ---------- */

  onClick(event) {
    const button = event.target.closest("button");
    if (!button || !(this.element.contains(button) || this.addPanel?.contains(button))) {
      return;
    }
    const block = button.closest("[data-content-block-block]");
    // The title of the card of a block opens and closes it: the component collapse of design-bundle
    if (button.hasAttribute("data-content-block-add")) {
      // Not to the document: the Aside would close at once (click outside)
      event.stopPropagation();
      this.openAdd(this.zoneOf(button), parseInt(button.getAttribute("data-index") ?? "-1", 10), button);
    }
    else if (button.hasAttribute("data-content-block-candidate-add")) {
      this.addCandidate(button.getAttribute("data-content-block-candidate-add"));
    }
    else if (button.hasAttribute("data-content-block-move")) {
      this.move(block, button.getAttribute("data-content-block-move"), button);
    }
    else if (button.hasAttribute("data-content-block-duplicate")) {
      this.duplicate(block);
    }
    else if (button.hasAttribute("data-content-block-enable")) {
      this.toggleEnabled(block, button);
    }
    else if (button.hasAttribute("data-content-block-settings-open")) {
      event.stopPropagation();
      this.openSettings(button);
    }
    else if (button.hasAttribute("data-content-block-preview")) {
      this.preview(block, button.getAttribute("data-content-block-preview"));
    }
    else if (button.hasAttribute("data-content-block-delete")) {
      this.remove(block);
    }
    else if (button.hasAttribute("data-content-block-row-add")) {
      this.addRow(button.closest("[data-content-block-rows]"));
    }
    else if (button.hasAttribute("data-content-block-row-move")) {
      this.moveRow(button.closest("[data-content-block-row]"), button.getAttribute("data-content-block-row-move"), button);
    }
    else if (button.hasAttribute("data-content-block-row-delete")) {
      this.removeRow(button.closest("[data-content-block-row]"));
    }
    else if (button.hasAttribute("data-content-block-object-add")) {
      this.addObject(button.closest("[data-content-block-objects]"));
    }
    else if (button.hasAttribute("data-content-block-object-move")) {
      this.moveObject(button.closest("[data-content-block-object]"), button.getAttribute("data-content-block-object-move"), button);
    }
    else if (button.hasAttribute("data-content-block-object-remove")) {
      this.removeObject(button.closest("[data-content-block-object]"));
    }
    else if (button.hasAttribute("data-content-block-internal-link-copy")) {
      this.copyInternalLink(button);
    }
    else {
      return;
    }
    event.preventDefault();
  }

  onChange(event) {
    const input = event.target;
    if (input.closest("[data-content-block-variant]") && input.type === "radio") {
      this.applyVariant(input.closest("[data-content-block-block]"));
    }
    if (input.hasAttribute("data-content-block-style-toggle")) {
      this.applyStyleToggle(input);
    }
  }

  onSearch(event) {
    if (!event.target.hasAttribute("data-content-block-search")) {
      return;
    }
    this.filterCandidates();
  }

  /* ---------- Blocks ---------- */

  initBlock(block) {
    this.applyVariant(block);
    block.querySelectorAll("[data-content-block-style-toggle]").forEach((input) => this.applyStyleToggle(input));
  }

  /**
   * Opens or closes the card of a block (the state of the component collapse of design-bundle: class is-open of the
   * card, aria-expanded of its toggle button).
   */
  expand(block, expanded) {
    const card = ContentBlockEditor.cardOf(block);
    const toggle = ContentBlockEditor.toggleOf(block);
    if (!card || !toggle) {
      return;
    }
    toggle.setAttribute("aria-expanded", expanded ? "true" : "false");
    card.classList.toggle("is-open", expanded);
    block.classList.toggle("is-open", expanded);
  }

  applyVariant(block) {
    if (!block) {
      return;
    }
    // The variant chosen and the values of the first level of the block (rows of the layout of its form), not those of
    // the blocks inside it
    const own = ContentBlockEditor.ownPart(block);
    const checked = own.querySelector("[data-content-block-variant] input:checked");
    const variant = checked ? checked.value : null;
    own.querySelectorAll("[data-content-block-variants]").forEach((value) => {
      const variants = (value.getAttribute("data-content-block-variants") || "").split(" ").filter((name) => name !== "");
      value.hidden = variant !== null && variants.length > 0 && !variants.includes(variant);
    });
  }

  applyStyleToggle(input) {
    const name = input.getAttribute("data-content-block-style-toggle");
    const container = input.closest(".content-block-styles");
    const row = container ? container.querySelector("[data-content-block-style-breakpoint='" + CSS.escape(name) + "']") : null;
    if (row) {
      row.hidden = !input.checked;
    }
  }

  /**
   * Moves a block up or down in its place; at the first (last) position, into the previous (next) place of the editor
   * that allows it (another container, a slot of a layout block): the keyboard reaches every allowed place.
   */
  move(block, direction, button) {
    const sibling = direction === "up" ? ContentBlockEditor.previousBlock(block) : ContentBlockEditor.nextBlock(block);
    if (sibling) {
      if (direction === "up") {
        sibling.before(block);
      }
      else {
        sibling.after(block);
      }
      this.afterMove(block, button, null);
      return;
    }
    const zone = this.neighbourZone(block, direction);
    if (!zone) {
      this.say(this.labels.no_move || "");
      return;
    }
    if (direction === "up") {
      zone.append(block);
    }
    else {
      zone.prepend(block);
    }
    this.afterMove(block, button, zone);
  }

  afterMove(block, button, zone) {
    this.refresh();
    button.focus();
    if (zone) {
      this.say((this.labels.moved_to || "").replace("%name%", block.getAttribute("data-name") || "").replace("%place%", zone.getAttribute("aria-label") || ""));
      return;
    }
    this.announce("moved", block);
  }

  /**
   * The place before (up) or after (down) the place of a block, in the order of the page, that allows the block (not
   * inside the block itself), null when there is none.
   */
  neighbourZone(block, direction) {
    const type = block.getAttribute("data-type");
    const current = block.parentElement;
    const zones = Array.from(this.element.querySelectorAll("[data-content-block-zone]")).filter((zone) => !block.contains(zone));
    const index = zones.indexOf(current);
    const candidates = direction === "up" ? zones.slice(0, Math.max(index, 0)).reverse() : zones.slice(index + 1);
    return candidates.find((zone) => (this.places[this.placeKey(zone)] || []).includes(type)) || null;
  }

  toggleEnabled(block, button) {
    const input = ContentBlockEditor.input(block, "enabled");
    const enabled = input.value === "0";
    input.value = enabled ? "1" : "0";
    button.setAttribute("aria-pressed", enabled ? "true" : "false");
    block.classList.toggle("is-disabled", !enabled);
    const status = block.querySelector(":scope > .card-area > .card-header [data-content-block-status]");
    if (status) {
      status.hidden = enabled;
    }
    this.announce(enabled ? "enabled" : "disabled", block);
  }

  remove(block) {
    if (!window.confirm((this.labels.confirm_delete || "").replace("%name%", block.getAttribute("data-name") || ""))) {
      return;
    }
    const focus = ContentBlockEditor.nextBlock(block) || ContentBlockEditor.previousBlock(block);
    this.announce("removed", block);
    block.remove();
    this.refresh();
    if (focus) {
      ContentBlockEditor.toggleOf(focus)?.focus();
    }
  }

  /**
   * Creates a block of a candidate from its prototype, in a zone at an index (-1: at the end).
   */
  createBlock(type, zone, index) {
    const template = this.element.querySelector("template[data-content-block-prototype='" + CSS.escape(type) + "']");
    if (!template || !zone) {
      return null;
    }
    const key = ContentBlockEditor.newKey();
    const container = document.createElement("div");
    container.innerHTML = template.innerHTML.replace(/__block__/g, key);
    const block = container.firstElementChild;
    const blocks = ContentBlockEditor.blocksOf(zone);
    if (index >= 0 && index < blocks.length) {
      blocks[index].before(block);
    }
    else {
      zone.append(block);
    }
    this.initBlock(block);
    return block;
  }

  addCandidate(type) {
    if (!this.target) {
      return;
    }
    const block = this.createBlock(type, this.target.zone, this.target.index);
    this.closePanels();
    if (!block) {
      return;
    }
    this.refresh();
    this.loadComponents();
    this.expand(block, true);
    ContentBlockEditor.toggleOf(block)?.focus();
    this.announce("added", block);
  }

  /**
   * A copy of a block after it, from the prototype of its candidate: the values of its inputs are copied (not the
   * files: the server copies them from the block given in the input "source"), the rows of its lists added, its blocks
   * copied in the same way.
   */
  duplicate(block) {
    const zone = block.parentElement;
    const copy = this.copyBlock(block, zone, ContentBlockEditor.blocksOf(zone).indexOf(block) + 1);
    if (!copy) {
      return;
    }
    this.refresh();
    this.loadComponents();
    ContentBlockEditor.toggleOf(copy)?.focus();
    this.announce("duplicated", block);
  }

  copyBlock(block, zone, index) {
    const copy = this.createBlock(block.getAttribute("data-type"), zone, index);
    if (!copy) {
      return null;
    }
    const sourceKey = block.getAttribute("data-content-block-block");
    // A copy of a new block has no source on the server: its files are not copied
    ContentBlockEditor.input(copy, "source").value = sourceKey.startsWith("n") ? "" : sourceKey;
    ContentBlockEditor.input(copy, "enabled").value = ContentBlockEditor.input(block, "enabled").value;
    this.copyFields(ContentBlockEditor.ownPart(block), ContentBlockEditor.ownPart(copy), sourceKey, copy.getAttribute("data-content-block-block"));
    this.applyVariant(copy);
    // The blocks inside it (containers, slots of a layout block)
    ContentBlockEditor.zonesOf(block).forEach((sourceZone) => {
      const copyZone = ContentBlockEditor.zonesOf(copy).find((candidate) => candidate.getAttribute("data-slot") === sourceZone.getAttribute("data-slot"));
      ContentBlockEditor.blocksOf(sourceZone).forEach((child) => this.copyBlock(child, copyZone, -1));
    });
    if (block.classList.contains("is-disabled")) {
      copy.classList.add("is-disabled");
      copy.querySelector("[data-content-block-enable]")?.setAttribute("aria-pressed", "false");
      const status = copy.querySelector("[data-content-block-status]");
      if (status) {
        status.hidden = false;
      }
    }
    return copy;
  }

  /**
   * Copies the values of the inputs of a source (its own part: not the blocks inside it) into a copy, by name: the
   * rows of its lists are added first, with the same order.
   */
  copyFields(source, copy, sourceKey, copyKey) {
    const rename = (name) => name.replace("[" + sourceKey + "]", "[" + copyKey + "]");
    // Rows of the lists, at every depth (in the order of the page: a list before the lists of its rows): one new row by
    // row of the source, the rows matched by element and their names mapped
    const rowNames = {};
    const rowMap = new Map();
    const blockOf = (element) => element.closest("[data-content-block-block]");
    source.querySelectorAll("[data-content-block-rows]").forEach((sourceRows) => {
      const sourceParentRow = sourceRows.parentElement.closest("[data-content-block-row]");
      const parentRow = sourceParentRow && blockOf(sourceParentRow) === blockOf(sourceRows) ? rowMap.get(sourceParentRow) : null;
      const copyRows = copy.querySelectorAll("[data-content-block-rows]").find((element) => {
        const row = element.parentElement.closest("[data-content-block-row]");
        return element.getAttribute("data-content-block-rows") === sourceRows.getAttribute("data-content-block-rows")
          && (parentRow ? row === parentRow : !row || blockOf(row) !== blockOf(element));
      });
      if (!copyRows || copyRows.classList.contains("is-group")) {
        // The row of a group exists in the copy: matched by its place
        const sourceRow = sourceRows.querySelector(":scope > [data-content-block-rows-list] > [data-content-block-row]");
        const copyRow = copyRows ? copyRows.querySelector(":scope > [data-content-block-rows-list] > [data-content-block-row]") : null;
        if (sourceRow && copyRow) {
          rowMap.set(sourceRow, copyRow);
          rowNames["[" + sourceRow.getAttribute("data-content-block-row") + "]"] = "[" + copyRow.getAttribute("data-content-block-row") + "]";
        }
        return;
      }
      sourceRows.querySelectorAll(":scope > [data-content-block-rows-list] > [data-content-block-row]").forEach((row) => {
        const copyRow = this.addRow(copyRows, false);
        if (copyRow) {
          rowMap.set(row, copyRow);
          rowNames["[" + row.getAttribute("data-content-block-row") + "]"] = "[" + copyRow.getAttribute("data-content-block-row") + "]";
        }
      });
    });
    const mapName = (name) => {
      let mapped = rename(name);
      Object.keys(rowNames).forEach((sourceRow) => {
        mapped = mapped.split(sourceRow).join(rowNames[sourceRow]);
      });
      return mapped;
    };
    source.querySelectorAll("input[name], select[name], textarea[name]").forEach((input) => {
      if (input.type === "file" || input.name.endsWith("[]") || (input.type === "hidden" && /\[(type|parent|slot|position|source|enabled)\]$/.test(input.name))) {
        return;
      }
      const target = copy.querySelector("[name='" + CSS.escape(mapName(input.name)) + "']" + (input.type === "radio" || input.type === "checkbox" ? "[value='" + CSS.escape(input.value) + "']" : ""));
      if (!target) {
        return;
      }
      if (input.type === "radio" || input.type === "checkbox") {
        target.checked = input.checked;
      }
      else if (input.tagName === "SELECT" && input.multiple) {
        Array.from(target.options).forEach((option) => {
          option.selected = Array.from(input.selectedOptions).some((selected) => selected.value === option.value);
        });
      }
      else {
        target.value = input.value;
      }
    });
    // The objects of the fields "objects" (several inputs of the same name, in their order)
    source.querySelectorAll("[data-content-block-objects]").forEach((sourceObjects) => {
      const name = mapName(sourceObjects.getAttribute("data-name") || "");
      const copyObjects = copy.querySelectorAll("[data-content-block-objects]").find((element) => element.getAttribute("data-name") === name);
      const list = copyObjects ? copyObjects.querySelector("[data-content-block-objects-list]") : null;
      if (!list) {
        return;
      }
      sourceObjects.querySelectorAll("[data-content-block-object]").forEach((item) => {
        const clone = item.cloneNode(true);
        clone.querySelector("input").name = name;
        list.append(clone);
      });
    });
  }

  /* ---------- Rows of the lists ---------- */

  addRow(rows, focus = true) {
    if (!rows) {
      return null;
    }
    const list = rows.querySelector(":scope > [data-content-block-rows-list]");
    const template = rows.querySelector(":scope > template[data-content-block-row-prototype]");
    const max = parseInt(rows.getAttribute("data-max") || "0", 10);
    if (!list || !template || (max > 0 && list.children.length >= max)) {
      return null;
    }
    const placeholder = rows.getAttribute("data-content-block-rows");
    const container = document.createElement("div");
    container.innerHTML = template.innerHTML.split(placeholder).join(ContentBlockEditor.newKey());
    const row = container.firstElementChild;
    list.append(row);
    this.refreshRows(rows);
    if (focus) {
      this.loadComponents();
      row.querySelector("input, select, textarea")?.focus();
    }
    return row;
  }

  moveRow(row, direction, button) {
    const sibling = direction === "up" ? row.previousElementSibling : row.nextElementSibling;
    if (!sibling) {
      return;
    }
    if (direction === "up") {
      sibling.before(row);
    }
    else {
      sibling.after(row);
    }
    this.refreshRows(row.closest("[data-content-block-rows]"));
    button.focus();
  }

  removeRow(row) {
    const rows = row.closest("[data-content-block-rows]");
    row.remove();
    this.refreshRows(rows);
  }

  refreshRows(rows) {
    if (!rows) {
      return;
    }
    const list = rows.querySelector(":scope > [data-content-block-rows-list]");
    Array.from(list ? list.children : []).forEach((row, index) => {
      // Its own input (in the row of a form-bundle field), not those of the rows of its lists
      const position = Array.from(row.querySelectorAll("[data-content-block-row-position]")).find((input) => input.closest("[data-content-block-row]") === row);
      if (position) {
        position.value = String(index);
      }
    });
    const max = parseInt(rows.getAttribute("data-max") || "0", 10);
    const add = rows.querySelector(":scope > [data-content-block-row-add]");
    if (add && list) {
      add.disabled = max > 0 && list.children.length >= max;
    }
  }

  /* ---------- Objects of a field "objects" (ordered) ---------- */

  addObject(objects) {
    const select = objects ? objects.querySelector("[data-content-block-objects-select]") : null;
    const list = objects ? objects.querySelector("[data-content-block-objects-list]") : null;
    const template = objects ? objects.querySelector("template[data-content-block-object-prototype]") : null;
    const max = parseInt(objects?.getAttribute("data-max") || "0", 10);
    if (!select || !list || !template || select.value === "" || (max > 0 && list.children.length >= max)) {
      return;
    }
    if (Array.from(list.children).some((item) => item.getAttribute("data-value") === select.value)) {
      return;
    }
    const container = document.createElement("div");
    container.innerHTML = template.innerHTML;
    const item = container.firstElementChild;
    item.setAttribute("data-value", select.value);
    item.querySelector("[data-content-block-object-label]").textContent = select.selectedOptions[0]?.textContent || select.value;
    item.querySelector("input").value = select.value;
    list.append(item);
    select.value = "";
    this.say(item.querySelector("[data-content-block-object-label]").textContent);
  }

  moveObject(item, direction, button) {
    const sibling = direction === "up" ? item.previousElementSibling : item.nextElementSibling;
    if (!sibling) {
      return;
    }
    if (direction === "up") {
      sibling.before(item);
    }
    else {
      sibling.after(item);
    }
    button.focus();
  }

  removeObject(item) {
    const list = item.parentElement;
    item.remove();
    list?.closest("[data-content-block-objects]")?.querySelector("[data-content-block-objects-select]")?.focus();
  }

  /* ---------- Panels ---------- */

  openAdd(zone, index, opener) {
    if (!zone || !this.addPanel) {
      return;
    }
    this.closePanels();
    this.target = {zone, index};
    const key = this.placeKey(zone);
    const allowed = this.places[key] || [];
    this.addPanel.querySelectorAll("[data-content-block-candidate]").forEach((item) => {
      item.toggleAttribute("data-allowed", allowed.includes(item.getAttribute("data-content-block-candidate")));
    });
    // The title of the Austral:Aside (Austral:Title: its text)
    const title = this.addPanel.querySelector("[data-aside-title] .value");
    if (title) {
      title.textContent = key === "root" ? this.labels.add_container : this.labels.add_block;
    }
    const search = this.addPanel.querySelector("[data-content-block-search]");
    if (search) {
      search.value = "";
    }
    this.filterCandidates();
    // Opened by the Aside of design-bundle: the focus goes back to the button when it closes
    DomEventManager.dispatch("component::action.open", {button: opener}, this.addPanel);
    (search || this.addPanel.querySelector("button"))?.focus();
  }

  filterCandidates() {
    const search = this.addPanel?.querySelector("[data-content-block-search]");
    const words = (search ? search.value : "").toLowerCase().split(/\s+/).filter((word) => word !== "");
    let visible = 0;
    this.addPanel?.querySelectorAll("[data-content-block-category]").forEach((group) => {
      let groupVisible = 0;
      group.querySelectorAll("[data-content-block-candidate]").forEach((item) => {
        const match = item.hasAttribute("data-allowed") && words.every((word) => (item.getAttribute("data-search") || "").includes(word));
        // The tile of the candidate (Austral:Tiles: the button in its item)
        (item.closest(".tile") || item).hidden = !match;
        groupVisible += match ? 1 : 0;
      });
      group.hidden = groupVisible === 0;
      visible += groupVisible;
    });
    const empty = this.addPanel?.querySelector("[data-content-block-panel-empty]");
    if (empty) {
      empty.hidden = visible > 0;
    }
  }

  /**
   * The settings of a block (an Aside of design-bundle on the right): opened, or closed when it is open.
   */
  openSettings(opener) {
    const panel = document.getElementById(opener.getAttribute("aria-controls"));
    const wasOpen = panel && panel.classList.contains("open");
    this.closePanels();
    if (panel && !wasOpen) {
      DomEventManager.dispatch("component::action.open", {button: opener}, panel);
    }
  }

  /**
   * Closes the asides of the editor (Aside of design-bundle: the focus goes back to the button that opened them).
   */
  closePanels() {
    [this.addPanel, ...this.element.querySelectorAll("[data-content-block-settings]")].forEach((panel) => {
      if (panel && panel.classList.contains("open")) {
        DomEventManager.dispatch("component::action.close", {}, panel);
      }
    });
    this.target = null;
  }

  /* ---------- Preview ---------- */

  preview(block, url) {
    const dialog = document.createElement("dialog");
    dialog.className = "content-block-preview-dialog";
    dialog.setAttribute("aria-label", block.getAttribute("data-name") || "");
    // Its close button: an Austral:Button of the page (template [data-content-block-preview-close])
    const close = ContentBlockEditor.fromTemplate(this.element.querySelector(":scope > template[data-content-block-preview-close]"));
    if (!close) {
      return;
    }
    const frame = document.createElement("iframe");
    // No script, no form, no navigation of the admin in the preview
    frame.setAttribute("sandbox", "");
    frame.setAttribute("referrerpolicy", "same-origin");
    frame.title = block.getAttribute("data-name") || "";
    frame.src = url;
    dialog.append(close, frame);
    close.addEventListener("click", () => dialog.close());
    dialog.addEventListener("close", () => dialog.remove());
    document.body.append(dialog);
    dialog.showModal();
  }

  copyInternalLink(button) {
    const select = button.parentElement.querySelector("[data-content-block-internal-link-select]");
    if (!select || select.value === "" || !navigator.clipboard) {
      return;
    }
    navigator.clipboard.writeText(select.value).then(() => this.say(select.value));
  }

  /* ---------- Drag and drop ---------- */

  onDragStart(event) {
    const handle = event.target.closest?.("[data-content-block-handle]");
    const candidate = event.target.closest?.("[data-content-block-candidate-add]");
    if (handle) {
      const block = handle.closest("[data-content-block-block]");
      this.dragged = {block, type: block.getAttribute("data-type")};
      block.classList.add("is-dragged");
    }
    else if (candidate) {
      this.dragged = {block: null, type: candidate.getAttribute("data-content-block-candidate-add")};
    }
    else {
      return;
    }
    event.dataTransfer.effectAllowed = "move";
    event.dataTransfer.setData("text/plain", this.dragged.type);
  }

  onDragOver(event) {
    const zone = this.dropZone(event);
    if (!zone) {
      return;
    }
    event.preventDefault();
    event.dataTransfer.dropEffect = "move";
    this.element.querySelectorAll(".is-drop-target").forEach((element) => element.classList.remove("is-drop-target"));
    zone.classList.add("is-drop-target");
  }

  onDrop(event) {
    const zone = this.dropZone(event);
    if (!zone) {
      return;
    }
    event.preventDefault();
    const before = ContentBlockEditor.blocksOf(zone).find((block) => {
      const box = block.getBoundingClientRect();
      return event.clientY < box.top + box.height / 2 && block !== this.dragged.block;
    });
    const index = before ? ContentBlockEditor.blocksOf(zone).indexOf(before) : -1;
    if (this.dragged.block) {
      if (before) {
        before.before(this.dragged.block);
      }
      else {
        zone.append(this.dragged.block);
      }
      this.refresh();
      this.announce("moved", this.dragged.block);
    }
    else {
      this.target = {zone, index};
      this.addCandidate(this.dragged.type);
    }
    this.onDragEnd();
  }

  onDragEnd() {
    this.element.querySelectorAll(".is-drop-target, .is-dragged").forEach((element) => element.classList.remove("is-drop-target", "is-dragged"));
    this.dragged = null;
  }

  /**
   * The zone under the pointer where the dragged block or candidate is allowed, null otherwise (and never inside the
   * dragged block itself).
   */
  dropZone(event) {
    if (!this.dragged) {
      return null;
    }
    const zone = event.target.closest?.("[data-content-block-zone]");
    if (!zone || !this.element.contains(zone) || (this.dragged.block && this.dragged.block.contains(zone))) {
      return null;
    }
    return (this.places[this.placeKey(zone)] || []).includes(this.dragged.type) ? zone : null;
  }

  /* ---------- Structure ---------- */

  /**
   * The key of a place (see the class).
   */
  placeKey(zone) {
    const parentKey = zone.getAttribute("data-parent") || "";
    if (parentKey === "") {
      return "root";
    }
    let container = "";
    let depth = 0;
    let block = zone.closest("[data-content-block-block]");
    while (block && this.element.contains(block)) {
      if (container === "" && (block.getAttribute("data-container-keyname") || "") !== "") {
        container = block.getAttribute("data-container-keyname");
      }
      if (block.getAttribute("data-layout") === "1") {
        depth++;
      }
      block = block.parentElement ? block.parentElement.closest("[data-content-block-block]") : null;
    }
    return [container, zone.getAttribute("data-parent-component") || "", zone.getAttribute("data-slot") || "", String(depth)].join("|");
  }

  /**
   * Writes the parent, slot and position of every block from its place in the page, and the insertion buttons.
   */
  refresh() {
    this.writeStructure();
    this.element.querySelectorAll("[data-content-block-zone]").forEach((zone) => {
      zone.querySelectorAll(":scope > .content-block-insert").forEach((button) => button.remove());
      ContentBlockEditor.blocksOf(zone).forEach((block, index) => {
        const button = index > 0 ? this.insertButton(zone, index) : null;
        if (button) {
          block.before(button);
        }
      });
      zone.classList.toggle("is-empty", ContentBlockEditor.blocksOf(zone).length === 0);
    });
    this.element.querySelectorAll("[data-content-block-rows]").forEach((rows) => this.refreshRows(rows));
  }

  writeStructure() {
    this.element.querySelectorAll("[data-content-block-zone]").forEach((zone) => {
      const parentKey = zone.getAttribute("data-parent") || "";
      const slot = zone.getAttribute("data-slot") || "";
      ContentBlockEditor.blocksOf(zone).forEach((block, index) => {
        ContentBlockEditor.input(block, "parent").value = parentKey;
        ContentBlockEditor.input(block, "slot").value = slot;
        ContentBlockEditor.input(block, "position").value = String(index);
      });
    });
  }

  /**
   * The button "+" between two blocks: adds a block at this place (an Austral:Button of the page, template
   * [data-content-block-insert-prototype], class content-block-insert).
   */
  insertButton(zone, index) {
    const button = ContentBlockEditor.fromTemplate(this.element.querySelector(":scope > template[data-content-block-insert-prototype]"));
    if (!button) {
      return null;
    }
    button.setAttribute("data-index", String(index));
    const label = zone.getAttribute("data-parent") === "" ? this.labels.add_container : this.labels.add_block;
    button.setAttribute("aria-label", label);
    button.title = label;
    return button;
  }

  zoneOf(button) {
    const parentKey = button.getAttribute("data-parent");
    if (parentKey === null) {
      return button.closest("[data-content-block-zone]");
    }
    return Array.from(this.element.querySelectorAll("[data-content-block-zone]")).find((zone) => zone.getAttribute("data-parent") === parentKey && (zone.getAttribute("data-slot") || "") === (button.getAttribute("data-slot") || "")) || null;
  }

  loadComponents() {
    DomEventManager.dispatch("components::load", {timeout: 0});
  }

  announce(name, block) {
    this.say((this.labels[name] || "").replace("%name%", block ? (block.getAttribute("data-name") || "") : ""));
  }

  say(text) {
    if (this.live) {
      this.live.textContent = "";
      window.setTimeout(() => {
        this.live.textContent = text;
      }, 50);
    }
  }

  /* ---------- Helpers ---------- */

  static json(text, fallback) {
    try {
      return JSON.parse(text) || fallback;
    } catch (e) {
      return fallback;
    }
  }

  static newKey() {
    const values = new Uint32Array(2);
    window.crypto.getRandomValues(values);
    return "n" + Array.from(values).map((value) => value.toString(36)).join("").slice(0, 16).padEnd(8, "0");
  }

  /**
   * A hidden input of a block (type, parent, slot, position, enabled, source): its own, not those of the blocks inside it
   * (the inputs are in the rows of form-bundle fields, not children of the block).
   */
  static input(block, name) {
    return Array.from(block.querySelectorAll("[data-content-block-input='" + name + "']")).find((input) => input.closest("[data-content-block-block]") === block) || {value: ""};
  }

  /**
   * The first element of a template (a button rendered by the server), a copy.
   */
  static fromTemplate(template) {
    return template ? template.content.firstElementChild?.cloneNode(true) || null : null;
  }

  /**
   * The card of a block (Austral:Card) and its toggle button (component collapse of design-bundle).
   */
  static cardOf(block) {
    return block ? block.querySelector(":scope > .card-area") : null;
  }

  static toggleOf(block) {
    const card = ContentBlockEditor.cardOf(block);
    return card ? card.querySelector(":scope > .card-header > .card-toggle") : null;
  }

  static blocksOf(zone) {
    return zone ? Array.from(zone.children).filter((child) => child.hasAttribute("data-content-block-block")) : [];
  }

  static zonesOf(block) {
    return Array.from(block.querySelectorAll("[data-content-block-zone]")).filter((zone) => zone.closest("[data-content-block-block]") === block);
  }

  static previousBlock(block) {
    let sibling = block.previousElementSibling;
    while (sibling && !sibling.hasAttribute("data-content-block-block")) {
      sibling = sibling.previousElementSibling;
    }
    return sibling;
  }

  static nextBlock(block) {
    let sibling = block.nextElementSibling;
    while (sibling && !sibling.hasAttribute("data-content-block-block")) {
      sibling = sibling.nextElementSibling;
    }
    return sibling;
  }

  /**
   * The part of a block that is its own (its inputs, values, settings), without the blocks inside it: a clone whose
   * zones are emptied is not needed, the inputs of the blocks inside it are filtered by their block.
   */
  static ownPart(block) {
    return {
      querySelectorAll: (selector) => Array.from(block.querySelectorAll(selector)).filter((element) => element.closest("[data-content-block-block]") === block),
      querySelector: (selector) => Array.from(block.querySelectorAll(selector)).find((element) => element.closest("[data-content-block-block]") === block) || null,
    };
  }
}

DomEventManager.addListener("component::initialize", () => {
  ContentBlockEditor.initComponent();
});
