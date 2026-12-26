import { addDays } from "./phem_calendar_months.js"
import { selectionOf, textOf } from "./phem_calendar_text.js"
import { sendEvents } from "./phem_number.js"

// The parts of a `phem-calendar` that are out of its element: the calendar of a date picker is in a
// popup, and its date is in the trigger. A part is an element anywhere in the page with
// `data-phem-calendar-for` and the `id` of the calendar, as the detached triggers of a popup
// (phem_triggers.js).
//
//     <span data-phem-calendar-for="due" placeholder="Pick a date"></span>
//     <input data-phem-calendar-for="due">
//     <button type="button" data-phem-calendar-for="due" data-phem-calendar-select="7">In a week</button>
//     <div id="due" data-controller="phem-calendar">…</div>
//
// - A button with `data-phem-calendar-select` selects its days with a click: a day (`2026-12-18`),
//   or a number of days from today (`0`, `7`, `-1`), or two of them for a range (`-6/0`).
// - An `<input>` has the text of the selection. The text that the user types selects its day, and a
//   text that is not a day selects nothing. The text belongs to the browser, as the selection: the
//   morph of an event keeps it.
// - Any other element shows the text of the selection, or its `placeholder` with `data-placeholder`.
//
// `data-phem-calendar-date-style` is the style of the text: `short`, `medium`, `long` (the default)
// or `full`.
export class CalendarParts {
  #controller
  // The field that the user types in, and whether the controller writes in a field.
  #typing = null
  #writing = false

  constructor(controller) {
    this.#controller = controller
  }

  // The name of the attribute of a part, for the ClientState.
  get attribute() {
    return `data-${this.#controller.identifier}-for`
  }

  // The listeners of the document run before the handlers of the page: an event that the same click
  // sends has the new selection. An event can also add a part.
  connect(signal) {
    const options = { capture: true, signal }
    document.addEventListener("click", this.#onClick, options)
    document.addEventListener("input", this.#onInput, options)
    document.addEventListener("change", this.#onChange, options)

    document.addEventListener("phem:done", () => this.render(), { signal })

    // The user typed before the controller connected.
    const typed = this.#all.find((el) => isField(el) && el.value !== el.defaultValue)
    if (typed) this.#controller.select(this.#selectionOf(typed))
  }

  // Shows the selection in the texts and in the fields. `changed` sends the events of the fields.
  render(changed = false) {
    const fields = []

    for (const el of this.#all) {
      if (isField(el)) {
        if (this.#renderField(el)) fields.push(el)
      } else if (!el.hasAttribute(SELECT)) {
        this.#renderText(el)
      }
    }

    if (!changed) return

    this.#writing = true
    for (const field of fields) sendEvents(field, "input", "change")
    this.#writing = false
  }

  // Whether the client owns an attribute of a part: the morph of an event keeps the text of a field.
  owns(el, name) {
    if (el.getAttribute(this.attribute) !== this.#controller.element.id) return false

    return name === "data-placeholder" || (name === "value" && isField(el))
  }

  #onClick = (event) => {
    const button = this.#of(event.target)
    const selects = button?.hasAttribute(SELECT) === true && button.getAttribute("aria-disabled") !== "true"

    // The choice of a day ends the typing, also with no blur of the field.
    if (selects || this.#controller.element.contains(event.target)) this.#typing = null
    if (!selects) return

    this.#controller.select(button.getAttribute(SELECT).split("/").map((day) => this.#dayOf(day)).join("/"))
  }

  #onInput = (event) => {
    const field = this.#of(event.target)
    if (!field || !isField(field) || this.#writing) return

    this.#typing = field
    this.#controller.select(this.#selectionOf(field))
  }

  // The user leaves the field: it gets the text of the selection, if there is one.
  #onChange = (event) => {
    const field = this.#of(event.target)
    if (!field || !isField(field) || this.#writing) return

    this.#typing = null
    if (this.#controller.current) field.value = this.#textOf(field)
  }

  // Gives a field the text of the selection, and says if its text changed. A text that already gives
  // the selection stays: the user typed it.
  #renderField(field) {
    if (field === this.#typing || this.#selectionOf(field) === this.#controller.current) return false

    field.value = this.#textOf(field)

    return true
  }

  #renderText(el) {
    const text = this.#textOf(el)
    const shown = text || (el.getAttribute("placeholder") ?? "")

    if (el.textContent !== shown) el.textContent = shown
    el.toggleAttribute("data-placeholder", text === "")
  }

  // The selection of the text of a field, or an empty string for a text that selects nothing.
  #selectionOf(field) {
    const selection = selectionOf(field.value, field.getAttribute(DATE_STYLE), this.#controller.localeValue)

    return (selection && this.#controller.resolve(selection)) || ""
  }

  #textOf(el) {
    return textOf(this.#controller.current, el.getAttribute(DATE_STYLE), this.#controller.localeValue)
  }

  // A number of days from today is a day.
  #dayOf(text) {
    return /^[+-]?\d{1,5}$/.test(text) ? addDays(this.#controller.today, Number(text)) : text
  }

  // The part around a node, or null.
  #of(node) {
    const id = this.#controller.element.id
    const part = id && node instanceof Element ? node.closest(`[${this.attribute}]`) : null

    return part?.getAttribute(this.attribute) === id ? part : null
  }

  get #all() {
    const id = this.#controller.element.id
    if (!id) return []

    return [...document.querySelectorAll(`[${this.attribute}]`)].filter((el) => el.getAttribute(this.attribute) === id)
  }
}

const SELECT = "data-phem-calendar-select"
const DATE_STYLE = "data-phem-calendar-date-style"

function isField(el) {
  return el instanceof HTMLInputElement
}
