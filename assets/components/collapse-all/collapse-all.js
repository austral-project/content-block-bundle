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
 * Button "collapse all / expand all" ([data-content-block-collapse-all], its value the selector of the collapsible
 * cards) at the top of its scope ([data-content-block-collapse-all-scope]: the editor of the blocks, a container block,
 * the tree of the fields of an EditorComponent): the cards of its scope, at every level, except the ones around the
 * button (the card of a container), are all closed when one is open, all opened otherwise (events of the component
 * collapse of design-bundle). Its label follows the cards (labels in data-label-collapse and data-label-expand); hidden
 * without card.
 */
export default class CollapseAll extends abstractComponent {

  static initComponent() {
    super.initComponent("content-block-collapse-all");
  }

  create() {
    this.scope = this.element.closest("[data-content-block-collapse-all-scope]") ?? document;
    this.selector = this.element.getAttribute("data-content-block-collapse-all");
    this.update();
  }

  addEventListener() {
    super.addEventListener();
    DomEventManager.addListener("click", () => this.toggle(), this.element);
    // A card opened or closed alone, added (from an aside moved out of the scope) or deleted: the label follows, after
    // the listeners of the cards
    this.addExternalListener("click", (event) => {
      if (!this.element.contains(event.target)) {
        window.setTimeout(() => this.update());
      }
    }, document);
  }

  /**
   * The collapsible cards of the scope (not the ones of the prototypes: in a template), except the ones around the
   * button.
   *
   * @return {Element[]}
   */
  cards() {
    return [...this.scope.querySelectorAll(this.selector)].filter((card) => card.classList.contains("is-collapsible") && !card.contains(this.element));
  }

  /**
   * Whether one card of the scope is open.
   *
   * @return {boolean}
   */
  hasOpenCard() {
    return this.cards().some((card) => card.classList.contains("is-open"));
  }

  /**
   * Closes all the cards when one is open, opens them all otherwise.
   *
   * @return {void}
   */
  toggle() {
    const event = this.hasOpenCard() ? "component::action.close" : "component::action.open";
    this.cards().forEach((card) => DomEventManager.dispatch(event, {}, card));
    this.update();
  }

  /**
   * The label of the button: "Collapse all" when one card is open, "Expand all" otherwise.
   *
   * @return {void}
   */
  update() {
    const cards = this.cards();
    const label = this.element.getAttribute(cards.some((card) => card.classList.contains("is-open")) ? "data-label-collapse" : "data-label-expand") || "";
    (this.element.querySelector(".entitled") ?? this.element).textContent = label;
    this.element.setAttribute("title", label);
    this.element.hidden = cards.length === 0;
  }
}

DomEventManager.addListener("component::initialize", () => {
  CollapseAll.initComponent();
});
