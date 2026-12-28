// The error of an event: `phem:error`, and the default message of the page.

import { componentRoot } from "./phem_components.js"

export class ErrorMessage {
  #root
  #text
  #element = null

  // `text()` gives the default message.
  constructor(root, text) {
    this.#root = root
    this.#text = text
  }

  // Dispatches `phem:error`, then shows the default message when no listener prevents it. `ids` are
  // the ids of the DOM events of the request (the `id` of their `phem:queue`).
  show(handler, status, ids = []) {
    const event = new CustomEvent("phem:error", { detail: { handler, status, ids: [...ids] }, bubbles: true, cancelable: true })
    if (!componentRoot(this.#root, handler).dispatchEvent(event)) return

    this.hide()

    // Outside the root element, so the morph does not remove it.
    const el = document.createElement("div")
    el.className = "phem-error"
    el.setAttribute("role", "alert")
    el.textContent = this.#text()
    el.addEventListener("click", () => this.hide())
    document.body.append(el)
    this.#element = el
  }

  hide() {
    this.#element?.remove()
    this.#element = null
  }
}
