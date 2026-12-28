import { renderMark } from "./phem_client_state.js"

// The choices of a `phem-combobox` that the browser shows before the server answers (see
// phem_combobox_controller.js): a click on an item that sends an event of phem. Each choice has
// the item, the chip that the browser added for it (or null), and the `parts` that show the state
// of the event. While the event runs, the parts get `data-pending`. A failed event gives them
// `data-failed`, and after FAILED_TIME the choice goes: `revert()` runs. phem shows no error
// message for the event: the parts show the failure.
//
// The answer of the server ends the choice: its morph shows the server render, and `end(mark)` runs
// with the time of the answer (see renderMark() in phem_client_state.js), but not before a redirect.
// A choice stays through the morph of another event (for example a search): the chip stays in the
// page, and the item stays chosen.
export const FAILED_TIME = 1000

export class PendingChoices {
  constructor() {
    this.choices = []
  }

  // On the document: phem dispatches the `phem:done` of an item that the morph removed on the root
  // of its component, and `phem:error` on the root.
  connect() {
    this.connected = true
    if (this.listening) return

    this.listening = new AbortController()
    const options = { signal: this.listening.signal }
    document.addEventListener("phem:receive", this.onReceive, options)
    document.addEventListener("phem:error", this.onError, options)
    document.addEventListener("phem:done", this.onDone, options)
  }

  // A choice that waits keeps its listeners and its timer: a controller that connects again (an
  // element that a morph moved) gets the end of its event. The listeners stop with the last choice.
  disconnect() {
    this.connected = false
    this.#stopWhenIdle()
  }

  // A choice of the DOM event `id` (the id of `phem:queue`).
  add(id, { item, chip = null, parts, revert, end = () => {} }) {
    for (const el of parts) el.setAttribute("data-pending", "")
    this.choices.push({ id, received: false, mark: renderMark(), item, chip, parts, revert, end })
  }

  // The browser keeps the chip of a choice until the answer of its event.
  keeps(chip) {
    return this.choices.some((c) => c.chip === chip && !c.received)
  }

  // The item of a choice is chosen until the answer of its event: the server render does not
  // change its `aria-selected`.
  chooses(item) {
    return this.choices.some((c) => c.item === item && !c.received)
  }

  // The answer came: its morph shows the server render, and removes the chip of the browser.
  onReceive = (event) => {
    for (const choice of this.#of(event)) {
      choice.received = true
      choice.mark = renderMark()
    }
  }

  // The failure of a choice shows on its parts, not in the default message.
  onError = (event) => {
    if (this.#of(event).length > 0) event.preventDefault()
  }

  onDone = (event) => {
    for (const choice of this.#of(event)) {
      for (const el of choice.parts) el.removeAttribute("data-pending")

      if (event.detail?.ok !== false) {
        this.#remove(choice)
        // The page leaves: it keeps the choice.
        if (!event.detail?.redirect) choice.end(choice.mark)

        continue
      }

      for (const el of choice.parts) el.setAttribute("data-failed", "")
      choice.id = null
      setTimeout(() => {
        this.#remove(choice)
        for (const el of choice.parts) el.removeAttribute("data-failed")
        choice.revert()
      }, FAILED_TIME)
    }
  }

  #remove(choice) {
    this.choices = this.choices.filter((c) => c !== choice)
    this.#stopWhenIdle()
  }

  #stopWhenIdle() {
    if (this.connected || this.choices.length > 0 || !this.listening) return

    this.listening.abort()
    this.listening = null
  }

  // The choices of the DOM events that the event of a `phem:receive`, `phem:error` or `phem:done`
  // carries.
  #of(event) {
    const ids = event.detail?.ids ?? []

    return this.choices.filter((c) => c.id !== null && ids.includes(c.id))
  }
}
