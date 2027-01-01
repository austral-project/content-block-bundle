/*
 * This file is part of the Austral ContentBlock Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { Config, DomEventManager } from "@austral/design";
import abstractComponent from "@austral/design/core/abstract/abstractComponent";
import { Collection } from "@austral/design/components/form/fields/collection";

/**
 * Editor of the blocks of an area (form theme content-block-editor.html.twig of content-block-bundle).
 *
 * The page is rendered by the server; this component only moves the elements of the form and writes the hidden inputs
 * of the blocks (parent, slot, position, enabled, source), read again by the server when the form of the owner is
 * saved (one POST with its CSRF token). Every place offers only the candidates the server allows there
 * (data-content-block-places: keys of the candidates by place); the server checks them again. When the first level has
 * its maximum number of containers (data-content-block-max), its buttons "add" and "duplicate" are hidden and a drop is
 * refused.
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
 * announced in a live region. Drag and drop (pointer): the places and the candidates of the aside are sortable lists of
 * design-bundle (group "content-block"); this component refuses a place that does not allow the block
 * ("component::sortable.move") and, after a drop ("component::sortable.end"), writes the structure again or adds the
 * block of the candidate. The deletion of a block is confirmed by the component confirm of design-bundle (its modal;
 * "confirm::accepted"). The link of a field "button" is edited in its Austral:Modal (its inputs stay in the form): its
 * summary is written again when it changes; an internal link is chosen in the selector of the internal links of the
 * editor (Austral:Modal "full"): its groups, the items of a group, the children of an item and the search are read in
 * JSON from the module content-block-link-selector. The rows of a list are an Austral:Form:Fields:Collection of design-bundle (added, sorted,
 * deleted by it): their positions are written again after each change ("component::collection.change").
 */
export default class ContentBlockEditor extends abstractComponent {

  static initComponent() {
    super.initComponent("content-block-editor");
  }

  create() {
    this.places = ContentBlockEditor.json(this.element.getAttribute("data-content-block-places"), {});
    this.labels = ContentBlockEditor.json(this.element.getAttribute("data-content-block-labels"), {});
    this.max = parseInt(this.element.getAttribute("data-content-block-max") ?? "", 10) || null;
    this.live = this.element.querySelector("[data-content-block-live]");
    this.addPanel = this.element.querySelector("[data-content-block-panel='add']");
    // The aside "add" at the end of the page: fixed on the left over the layout of the admin, whatever the containers
    // of the editor (its events are listened to below)
    if (this.addPanel) {
      document.body.append(this.addPanel);
    }
    this.target = null;
    this.form = this.element.closest("form");
    this.linkSelector = this.element.querySelector("[data-content-block-link-selector]");
    this.linkValue = null;
    this.linkText = null;
    this.linkGroup = null;
    this.linkGroupsLoaded = false;
    this.linkSearchTimer = null;
    this.element.querySelectorAll("[data-content-block-block]").forEach((block) => this.initBlock(block));
    this.element.querySelectorAll(".content-block-block.has-error").forEach((block) => this.expand(block, true));
    this.refresh();
  }

  addEventListener() {
    super.addEventListener();
    DomEventManager.addListener("click", (event) => this.onClick(event), this.element);
    // Button "Internal link" of the editor of a wysiwyg field (design-bundle): the selector of the internal links
    DomEventManager.addListener("wysiwyg::link-selector", (event) => this.openLinkSelector(event.target, event.target), this.element);
    DomEventManager.addListener("change", (event) => this.onChange(event), this.element);
    DomEventManager.addListener("input", (event) => {
      this.onSearch(event);
      ContentBlockEditor.nameLink(event.target);
    }, this.element);
    DomEventManager.addListener("component::sortable.move", (event) => this.onSortableMove(event), this.element);
    DomEventManager.addListener("component::sortable.end", (event) => this.onSortableEnd(event), this.element);
    DomEventManager.addListener("component::collection.change", (event) => this.onCollectionChange(event), this.element);
    DomEventManager.addListener("confirm::accepted", (event) => this.onConfirm(event), this.element);
    if (this.addPanel) {
      this.addExternalListener("click", (event) => this.onClick(event), this.addPanel);
      this.addExternalListener("input", (event) => this.onSearch(event), this.addPanel);
    }
    // The preview closed: its iframe emptied; its widths (the modal can be moved out of the editor)
    const previewModal = this.element.querySelector("[data-content-block-preview-modal]");
    if (previewModal) {
      this.addExternalListener("modal::" + previewModal.id + "::close.finish", () => {
        previewModal.querySelector("[data-content-block-preview-frame]")?.removeAttribute("src");
      }, document);
      this.addExternalListener("click", (event) => {
        const button = event.target.closest("[data-content-block-preview-size]");
        if (button) {
          this.previewSize(previewModal, button.getAttribute("data-content-block-preview-size"));
        }
      }, previewModal);
      this.observePreview(previewModal);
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
    this.previewObserver?.disconnect();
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
    // An action of the menu of a block (mobile, a toast): the menu is closed
    const menu = button.closest(".content-block-block-toolbar-menu");
    if (menu) {
      DomEventManager.dispatch("component::action.close", {}, menu);
    }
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
    else if (button.hasAttribute("data-content-block-link-choose")) {
      this.openLinkSelector(button);
    }
    else if (button.hasAttribute("data-content-block-link-clear")) {
      this.clearLink(button);
    }
    else if (button.hasAttribute("data-content-block-link-group")) {
      this.showLinkGroup(button.getAttribute("data-content-block-link-group"));
    }
    else if (button.hasAttribute("data-content-block-link-children")) {
      this.toggleLinkChildren(button);
    }
    else if (button.hasAttribute("data-content-block-link-select")) {
      this.selectLink(button.closest("[data-content-block-link-item]"));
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
    if (input.closest("[data-content-block-link]")) {
      this.writeLinkSummary(input.closest(".content-block-value"));
    }
  }

  onSearch(event) {
    if (event.target.hasAttribute("data-content-block-link-selector-search")) {
      window.clearTimeout(this.linkSearchTimer);
      this.linkSearchTimer = window.setTimeout(() => this.showLinkGroup(this.linkGroup), 250);
      return;
    }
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

  /**
   * Deletes a block (confirmed by the component confirm of design-bundle: onConfirm()).
   */
  remove(block) {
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
    if (!this.target || this.isFull(this.target.zone)) {
      return;
    }
    const block = this.createBlock(type, this.target.zone, this.target.index);
    this.closePanels();
    if (!block) {
      return;
    }
    ContentBlockEditor.keepFixedFirst(block.parentElement);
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
        const sourceRow = ContentBlockEditor.rowsOf(sourceRows)[0] ?? null;
        const copyRow = ContentBlockEditor.rowsOf(copyRows)[0] ?? null;
        if (sourceRow && copyRow) {
          rowMap.set(sourceRow, copyRow);
          rowNames["[" + sourceRow.getAttribute("data-content-block-row") + "]"] = "[" + copyRow.getAttribute("data-content-block-row") + "]";
        }
        return;
      }
      ContentBlockEditor.rowsOf(sourceRows).forEach((row) => {
        const copyRow = this.addRow(copyRows);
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
  }

  /* ---------- Rows of the lists ---------- */

  /**
   * Adds a row to a list (its Austral:Form:Fields:Collection, initialized when it is not yet, e.g. in a copy of a block
   * just created), null when the list is full.
   */
  addRow(rows) {
    const element = rows ? rows.querySelector("[data-collection]") : null;
    if (!element) {
      return null;
    }
    if (!element.hasAttribute("data-component-collection-uuid")) {
      Collection.initComponent();
    }
    const collection = Config.getComponentByElement("collection", element);
    const name = JSON.parse(element.getAttribute("data-collection") || "{}").keyname;
    return collection ? collection.elementAdd(name) : null;
  }

  /**
   * The rows of a list or a group, in their order: its own (not the rows of the lists inside them).
   */
  static rowsOf(rows) {
    return rows ? Array.from(rows.querySelectorAll("[data-content-block-row]")).filter((row) => row.parentElement.closest("[data-content-block-rows]") === rows) : [];
  }

  /**
   * Writes again the positions of the rows of a list (after a row is added, moved or deleted).
   */
  refreshRows(rows) {
    ContentBlockEditor.rowsOf(rows).forEach((row, index) => {
      // Its own input (in the row of a form-bundle field), not those of the rows of its lists
      const position = Array.from(row.querySelectorAll("[data-content-block-row-position]")).find((input) => input.closest("[data-content-block-row]") === row);
      if (position) {
        position.value = String(index);
      }
    });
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

  /**
   * Opens the preview of a block in the Austral:Modal "full" of the editor (design-bundle): its iframe (sandbox: no
   * script, no form, no navigation of the admin) loads the URL of the block, emptied when the modal is closed.
   */
  preview(block, url) {
    const modal = this.element.querySelector("[data-content-block-preview-modal]");
    const frame = modal?.querySelector("[data-content-block-preview-frame]");
    if (!frame) {
      return;
    }
    const name = block.getAttribute("data-name") || "";
    if (name) {
      modal.setAttribute("aria-label", name);
    }
    frame.title = name;
    frame.src = url;
    DomEventManager.dispatch("modal::" + modal.id + "::open");
  }

  /**
   * The width of the frame of the preview (mobile, tablet or desktop), kept for the next previews of the editor.
   */
  previewSize(modal, size) {
    const frame = modal.querySelector("[data-content-block-preview-frame]");
    if (!frame) {
      return;
    }
    frame.setAttribute("data-size", size);
    modal.querySelectorAll("[data-content-block-preview-size]").forEach((button) => {
      button.setAttribute("aria-pressed", button.getAttribute("data-content-block-preview-size") === size ? "true" : "false");
    });
  }

  /**
   * The scale of the frame of the preview: it keeps the width of its screen (its media queries) and is reduced to the
   * width of the modal, never enlarged. Written again when the modal opens or the size of the frame or window changes.
   */
  observePreview(modal) {
    const frame = modal.querySelector("[data-content-block-preview-frame]");
    const viewport = frame?.parentElement;
    if (!viewport) {
      return;
    }
    this.previewObserver = new ResizeObserver(() => {
      // Closed modal (display none): no size
      if (viewport.clientWidth && frame.offsetWidth) {
        viewport.style.setProperty("--content-block-preview-scale", String(Math.min(1, viewport.clientWidth / frame.offsetWidth)));
      }
    });
    this.previewObserver.observe(viewport);
    this.previewObserver.observe(frame);
  }

  /* ---------- Links (field "button") ---------- */

  /**
   * Writes the summary of the link of a value again (its type and its target, also in its title), hidden without link.
   */
  writeLinkSummary(value) {
    const summary = value?.querySelector("[data-content-block-link-summary]");
    if (!summary) {
      return;
    }
    const type = value.querySelector("input[type='radio'][name$='[linkType]']:checked");
    let text = "";
    if (type) {
      const field = (name) => value.querySelector("[name$='[" + name + "]']")?.value.trim() || "";
      const key = value.querySelector("[data-content-block-link-key]");
      const targets = {
        internal: key && key.value !== "" ? value.querySelector("[data-content-block-link-label]")?.textContent.trim() : "",
        external: field("linkUrl"),
        file: field("fileReelname") || value.querySelector("input[type='file'][name$='[file]']")?.files?.[0]?.name || "",
        phone: field("linkPhone"),
        email: field("linkEmail"),
      };
      const target = targets[type.value] || "";
      text = (type.closest(".field-item")?.querySelector("label")?.textContent.trim() || type.value) + (target !== "" ? " · " + target : "");
    }
    (summary.querySelector("p") ?? summary).textContent = text;
    summary.title = text;
    summary.hidden = text === "";
  }

  /**
   * "Delete the link": no type checked (its targets hidden by view-by-choices), the targets and the settings emptied,
   * then the modal closed.
   */
  clearLink(button) {
    const value = button.closest(".content-block-value");
    if (!value) {
      return;
    }
    value.querySelectorAll("input[type='radio'][name$='[linkType]']").forEach((radio) => {
      radio.checked = false;
      radio.dispatchEvent(new Event("change", {bubbles: true}));
    });
    ["linkEntityKey", "linkUrl", "linkPhone", "phoneFull", "phoneCountry", "linkEmail", "anchor", "title", "linkPicto"].forEach((name) => {
      const input = value.querySelector("input[name$='[" + name + "]']");
      if (input) {
        input.value = "";
      }
    });
    const target = value.querySelector("input[type='checkbox'][name$='[target]']");
    if (target) {
      target.checked = false;
      target.dispatchEvent(new Event("change", {bubbles: true}));
    }
    this.writeLinkLabel(value, null);
    this.writeLinkSummary(value);
    const modal = button.closest("[data-modal]");
    if (modal) {
      DomEventManager.dispatch("modal::" + modal.id + "::close");
    }
  }

  /**
   * Opens the selector of the internal links (its groups read the first time) for the link of a value, or for the text
   * of a wysiwyg field (its button "Internal link"): the item chosen is then inserted in the text.
   *
   * @param {Element} origin the button of the link of the value, or the textarea of the wysiwyg
   * @param {HTMLTextAreaElement|null} text the textarea of the wysiwyg, null for the link of a value
   */
  openLinkSelector(origin, text = null) {
    if (!this.linkSelector) {
      return;
    }
    this.linkValue = origin.closest(".content-block-value");
    this.linkText = text;
    if (!this.linkGroupsLoaded) {
      this.loadLinkGroups();
    }
    DomEventManager.dispatch("modal::" + this.linkSelector.id + "::open");
  }

  loadLinkGroups() {
    const list = this.linkSelector.querySelector("[data-content-block-link-selector-groups]");
    const template = this.linkSelector.querySelector("[data-content-block-link-selector-group-template]");
    this.linkStatus(this.labels.link_selector_loading);
    this.fetchLinks({}).then((json) => {
      list.replaceChildren();
      (json.groups || []).forEach((group) => {
        const item = ContentBlockEditor.fromTemplate(template);
        const button = item.querySelector("[data-content-block-link-group]");
        button.setAttribute("data-content-block-link-group", group.id);
        (button.querySelector(".entitled") ?? button).textContent = group.label;
        if (group.description) {
          button.title = group.description;
        }
        list.append(item);
      });
      this.linkGroupsLoaded = true;
      this.loadComponents();
      const first = list.querySelector("[data-content-block-link-group]");
      if (first) {
        this.showLinkGroup(first.getAttribute("data-content-block-link-group"));
      }
      else {
        this.linkStatus(this.labels.link_selector_empty);
      }
    }).catch(() => this.linkStatus(this.labels.link_selector_error));
  }

  /**
   * Shows the items of a group (its first level with the children of its items open, or the items that match the
   * search).
   */
  showLinkGroup(group) {
    if (!this.linkSelector || group === null) {
      return;
    }
    this.linkGroup = group;
    this.linkSelector.querySelectorAll("[data-content-block-link-group]").forEach((button) => {
      const current = button.getAttribute("data-content-block-link-group") === group;
      button.classList.toggle("current", current);
      button.setAttribute("aria-pressed", current ? "true" : "false");
    });
    const search = this.linkSelector.querySelector("[data-content-block-link-selector-search]")?.value.trim() || "";
    const list = this.linkSelector.querySelector("[data-content-block-link-selector-list]");
    list.replaceChildren();
    this.linkStatus(this.labels.link_selector_loading);
    this.fetchLinks(search !== "" ? {group: group, search: search} : {group: group}).then((json) => {
      if (this.linkGroup === group) {
        this.writeLinkItems(list, json.items || []);
        this.linkStatus((json.items || []).length === 0 ? this.labels.link_selector_empty : "");
        // The first level and its children (e.g. the home of a site and its pages): the children of each item open
        if (search === "") {
          list.querySelectorAll(":scope > [data-content-block-link-item] > .content-block-link-selector-item-row [data-content-block-link-children]:not([hidden])").forEach((button) => this.toggleLinkChildren(button));
        }
      }
    }).catch(() => this.linkStatus(this.labels.link_selector_error));
  }

  /**
   * Opens or closes the children of an item (read the first time).
   */
  toggleLinkChildren(button) {
    const item = button.closest("[data-content-block-link-item]");
    const children = item?.querySelector(":scope > [data-content-block-link-item-children]");
    if (!children) {
      return;
    }
    const expanded = button.getAttribute("aria-expanded") !== "true";
    button.setAttribute("aria-expanded", expanded ? "true" : "false");
    children.hidden = !expanded;
    if (expanded && !children.hasAttribute("data-loaded")) {
      children.setAttribute("data-loaded", "");
      this.fetchLinks({group: this.linkGroup, parent: item.getAttribute("data-key")}).then((json) => {
        this.writeLinkItems(children, json.items || []);
      }).catch(() => {
        children.removeAttribute("data-loaded");
        this.linkStatus(this.labels.link_selector_error);
      });
    }
  }

  writeLinkItems(list, items) {
    const template = this.linkSelector.querySelector("[data-content-block-link-selector-item-template]");
    items.forEach((data) => {
      const element = ContentBlockEditor.fromTemplate(template);
      element.setAttribute("data-key", data.key);
      element.setAttribute("data-label", data.label);
      const label = element.querySelector("[data-content-block-link-item-label]");
      (label.querySelector("p") ?? label).textContent = data.label;
      const url = element.querySelector("[data-content-block-link-item-url]");
      (url.querySelector("p") ?? url).textContent = data.url || "";
      url.hidden = !data.url;
      const children = element.querySelector("[data-content-block-link-children]");
      children.hidden = !data.hasChildren;
      children.setAttribute("aria-label", children.getAttribute("aria-label") + " : " + data.label);
      const select = element.querySelector("[data-content-block-link-select]");
      select.disabled = !data.enabled;
      select.setAttribute("aria-label", (select.querySelector(".entitled")?.textContent.trim() || "") + " : " + data.label);
      list.append(element);
    });
    this.loadComponents();
  }

  /**
   * Chooses an item for the link of the value that opened the selector, or inserts it as a link in the text of the
   * wysiwyg field (event wysiwyg::link of design-bundle: the placeholder of the internal link), then closes the selector.
   */
  selectLink(item) {
    if (item && this.linkText) {
      DomEventManager.dispatch("wysiwyg::link", {url: "#INTERNAL_LINK_" + item.getAttribute("data-key") + "#", label: item.getAttribute("data-label")}, this.linkText);
      this.say(item.getAttribute("data-label"));
      DomEventManager.dispatch("modal::" + this.linkSelector.id + "::close");
      return;
    }
    const value = this.linkValue;
    const input = value?.querySelector("[data-content-block-link-key]");
    if (!item || !input) {
      return;
    }
    input.value = item.getAttribute("data-key");
    this.writeLinkLabel(value, item.getAttribute("data-label"));
    input.dispatchEvent(new Event("change", {bubbles: true}));
    this.say(item.getAttribute("data-label"));
    DomEventManager.dispatch("modal::" + this.linkSelector.id + "::close");
  }

  writeLinkLabel(value, label) {
    const element = value.querySelector("[data-content-block-link-label]");
    if (element) {
      (element.querySelector("p") ?? element).textContent = label ?? this.labels.link_none ?? "";
    }
  }

  linkStatus(text) {
    const status = this.linkSelector?.querySelector("[data-content-block-link-selector-status]");
    if (status) {
      (status.querySelector("p") ?? status).textContent = text || "";
      status.hidden = !text;
    }
  }

  fetchLinks(parameters) {
    const url = new URL(this.linkSelector.getAttribute("data-content-block-link-selector"), window.location.href);
    Object.entries(parameters).forEach(([name, value]) => url.searchParams.set(name, value));
    return fetch(url.toString(), {headers: {Accept: "application/json"}, credentials: "same-origin"})
      .then((response) => response.ok ? response.json() : Promise.reject(new Error(String(response.status))));
  }

  /* ---------- Drag and drop (sortable lists of design-bundle) ---------- */

  /**
   * The type of a dragged element: a block, or a tile of the aside "add" (its candidate), null otherwise (a row).
   */
  static draggedType(item) {
    if (item?.hasAttribute("data-content-block-block")) {
      return item.getAttribute("data-type");
    }
    return item?.querySelector("[data-content-block-candidate-add]")?.getAttribute("data-content-block-candidate-add") ?? null;
  }

  /**
   * A block or a candidate enters a place: refused when the place does not allow it, is full, is not of this editor, or
   * is inside the block itself.
   */
  onSortableMove(event) {
    const {item, from, to} = event.detail;
    const type = ContentBlockEditor.draggedType(item);
    if (type === null || !to?.hasAttribute("data-content-block-zone")) {
      return;
    }
    if (!this.element.contains(to) || item.contains(to) || (from !== to && this.isFull(to)) || !(this.places[this.placeKey(to)] || []).includes(type)) {
      event.preventDefault();
    }
  }

  /**
   * After a drop: a candidate (a copy of its tile) is replaced by its new block at its place; a block moved writes the
   * structure again; a row moved writes the positions of its list again.
   */
  onSortableEnd(event) {
    const {item, to, clone} = event.detail;
    if (to?.hasAttribute("data-content-block-zone")) {
      if (clone) {
        const type = ContentBlockEditor.draggedType(item);
        const index = ContentBlockEditor.blocksOf(to).filter((block) => block.compareDocumentPosition(item) & Node.DOCUMENT_POSITION_FOLLOWING).length;
        item.remove();
        this.target = {zone: to, index};
        this.addCandidate(type);
        return;
      }
      ContentBlockEditor.keepFixedFirst(to);
      this.refresh();
      this.announce("moved", item);
      return;
    }
    const rows = to?.closest("[data-content-block-rows]");
    if (rows && this.element.contains(rows)) {
      this.refreshRows(rows);
    }
  }

  /**
   * A row added or deleted by the collection of a list: the positions of its rows; a new row gets the focus.
   */
  onCollectionChange(event) {
    const rows = event.target.closest?.("[data-content-block-rows]");
    this.refreshRows(rows);
    if (event.detail?.action === "add") {
      event.detail.entry?.querySelector("input:not([type='hidden']), select, textarea")?.focus();
    }
  }

  /**
   * The deletion of a block confirmed in the modal of the component confirm of design-bundle.
   */
  onConfirm(event) {
    const button = event.detail?.button;
    if (button?.hasAttribute("data-content-block-delete")) {
      this.remove(button.closest("[data-content-block-block]"));
    }
  }

  /* ---------- Structure ---------- */

  /**
   * The first level of the area has its maximum number of containers (never the other places).
   */
  isFull(zone) {
    return this.max !== null && zone.getAttribute("data-parent") === "" && ContentBlockEditor.blocksOf(zone).length >= this.max;
  }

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
   * Writes the parent, slot and position of every block from its place in the page, and the insertion buttons; the
   * buttons that add a container are hidden when the first level is full.
   */
  refresh() {
    this.writeStructure();
    this.element.querySelectorAll("[data-content-block-zone]").forEach((zone) => {
      zone.querySelectorAll(":scope > .content-block-insert").forEach((button) => button.remove());
      ContentBlockEditor.blocksOf(zone).forEach((block, index) => {
        const button = index > 0 && !this.isFull(zone) ? this.insertButton(zone, index) : null;
        if (button) {
          block.before(button);
        }
      });
      zone.classList.toggle("is-empty", ContentBlockEditor.blocksOf(zone).length === 0);
    });
    this.refreshMax();
    this.element.querySelectorAll("[data-content-block-rows]").forEach((rows) => this.refreshRows(rows));
  }

  refreshMax() {
    const zone = this.element.querySelector(":scope > [data-content-block-zone]");
    if (this.max === null || !zone) {
      return;
    }
    const full = this.isFull(zone);
    const footer = this.element.querySelector(":scope > .content-block-editor-footer");
    if (footer) {
      footer.hidden = full;
    }
    ContentBlockEditor.blocksOf(zone).forEach((block) => {
      const button = ContentBlockEditor.ownPart(block).querySelector("[data-content-block-duplicate]");
      if (button) {
        button.hidden = full;
      }
    });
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

  /**
   * The button of the link of a text input has this text in its name: "Edit the link: Site map".
   */
  static nameLink(input) {
    const button = input.closest?.(".field-row")?.querySelector("[data-content-block-link-name]");
    if (!button) {
      return;
    }
    const text = input.value.trim();
    const name = text === "" ? button.getAttribute("data-content-block-link-empty") : button.getAttribute("data-content-block-link-name").replace("%name%", text);
    button.setAttribute("aria-label", name);
    button.title = name;
  }

  announce(name, block) {
    const zone = block?.parentElement?.closest("[data-content-block-zone]");
    const blocks = zone ? ContentBlockEditor.blocksOf(zone) : [];
    this.say((this.labels[name] || "")
      .replace("%name%", block ? (block.getAttribute("data-name") || "") : "")
      .replace("%position%", String(blocks.indexOf(block) + 1))
      .replace("%total%", String(blocks.length)));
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

  /**
   * The block before a block in its place; none before the fixed block of an area (its container "auto"), which stays
   * first.
   */
  static previousBlock(block) {
    let sibling = block.previousElementSibling;
    while (sibling && !sibling.hasAttribute("data-content-block-block")) {
      sibling = sibling.previousElementSibling;
    }
    return sibling && sibling.hasAttribute("data-content-block-fixed") ? null : sibling;
  }

  /**
   * The fixed block of a place (the container "auto" of an area) put back first, after a drop before it.
   */
  static keepFixedFirst(zone) {
    const fixed = zone.querySelector(":scope > [data-content-block-fixed]");
    const first = ContentBlockEditor.blocksOf(zone)[0];
    if (fixed && first && first !== fixed) {
      first.before(fixed);
    }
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
