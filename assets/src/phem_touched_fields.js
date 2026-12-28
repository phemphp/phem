// The marks of the touched fields that the controller sets (`data-phem-touched`), until the server
// sets them (see TOUCHED in phem_form_data.js).

import { TOUCHED } from "./phem_form_data.js"
import { layoutMorphing } from "./phem_persist.js"

export class TouchedFields {
  #root
  // The fields that the controller marked as touched, and the server not yet.
  #marked = new WeakSet()

  constructor(root) {
    this.#root = root
  }

  start(signal) {
    this.#marked = new WeakSet()
    this.#root.addEventListener("turbo:before-morph-element", (event) => {
      if (!layoutMorphing() && event.detail.newElement?.hasAttribute?.(TOUCHED)) this.#marked.delete(event.target)
    }, { signal })
  }

  // A field of a form that the user changes is touched, also while its event waits.
  mark(field) {
    if (!field.name || !field.form || !this.#root.contains(field.form) || field.hasAttribute(TOUCHED)) return

    field.setAttribute(TOUCHED, "")
    this.#marked.add(field)
  }

  // The field has its value again: the user did not touch it.
  unmark(field) {
    if (this.#marked.delete(field)) field.removeAttribute(TOUCHED)
  }
}
