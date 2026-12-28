// The locks of the controls while an event runs: the controls of a form that submits, and an element
// with `phem:lock`.

import { isTextLike } from "./phem_form_data.js"

const BUTTON_INPUTS = new Set(["submit", "button", "reset", "image"])

// The kinds of lock of a form control while its submit runs. A button gets `aria-disabled="true"`,
// so it keeps the focus (a disabled button loses it, as in Base UI), and a click on it does nothing
// (`blocksClick()`). A text field becomes read-only, and any other control becomes disabled.
const LOCKS = {
  button: {
    isOn: (control) => control.getAttribute("aria-disabled") === "true",
    set: (control, on) => (on ? control.setAttribute("aria-disabled", "true") : control.removeAttribute("aria-disabled")),
    blocksClick: true,
  },
  text: {
    isOn: (control) => control.readOnly,
    set: (control, on) => (control.readOnly = on),
    blocksClick: false,
  },
  other: {
    isOn: () => false,
    set: (control, on) => (control.disabled = on),
    blocksClick: false,
  },
}

// The lock of a form control (see LOCKS).
function lockOf(control) {
  if (control instanceof HTMLButtonElement || (control instanceof HTMLInputElement && BUTTON_INPUTS.has(control.type))) return LOCKS.button

  // A range or color input ignores `readonly`.
  return isTextLike(control) && control.type !== "range" && control.type !== "color" ? LOCKS.text : LOCKS.other
}

// Locks a form control, with its lock or the given lock. Returns the lock, or null when the page
// already locked the control.
function lockControl(control, lock = lockOf(control)) {
  if (control.disabled || lock.isOn(control)) return null

  lock.set(control, true)

  return lock
}

export class Locks {
  // form or element => (control => its lock, see LOCKS)
  #locked = new Map()

  // Forgets the locks of an earlier start of the page.
  start() {
    this.#locked = new Map()
  }

  // Whether the event of a form or of an element runs.
  has(el) {
    return this.#locked.has(el)
  }

  // Locks a locked control again, after the morph set the attributes of the server render.
  keep(control) {
    for (const controls of this.#locked.values()) controls.get(control)?.set(control, true)
  }

  // Whether a click on `target` does nothing. The button keeps `aria-disabled` in place of
  // `disabled`, so it keeps the focus (as in Base UI), and the browser still sends its click: a
  // `phem:click` button of the form, a submit or reset button, and the Enter of a text field (the
  // implicit submit clicks the default button). A `phem:lock` element is locked in the same way.
  blocksClick(target) {
    const blocks = (control) => control && [...this.#locked.values()].some((controls) => controls.get(control)?.blocksClick)

    return Boolean(blocks(target.closest?.("button, input")) || blocks(target.closest?.("[data-phem-lock]")))
  }

  // Locks the controls of a form while its submit event runs. Returns the function that ends it.
  lockForm(form) {
    if (form.dataset.phemDisable === "false") return () => {}

    const controls = new Map()
    for (const control of form.elements) {
      // The Stop button of the event stays usable. A disabled `<fieldset>` disables all its controls: the
      // text fields and the buttons in it would lose the focus. Each control has its own lock.
      if (control instanceof HTMLFieldSetElement || control.hasAttribute("data-phem-cancel")) continue

      const lock = lockControl(control)
      if (lock) controls.set(control, lock)
    }

    this.#locked.set(form, controls)

    return () => {
      if (this.#locked.get(form) !== controls) return
      this.#locked.delete(form)
      controls.forEach((lock, control) => lock.set(control, false))
    }
  }

  // `phem:lock`: locks the element while its event runs, as a button of a form that submits (see
  // LOCKS). It gets `aria-disabled="true"`, keeps the focus, and a click on it does nothing.
  // Returns the function that ends it.
  lockElement(el) {
    if (this.#locked.has(el)) return () => {}

    const lock = lockControl(el, LOCKS.button)
    if (!lock) return () => {}

    const controls = new Map([[el, lock]])
    this.#locked.set(el, controls)

    return () => {
      if (this.#locked.get(el) !== controls) return
      this.#locked.delete(el)
      lock.set(el, false)
    }
  }
}
