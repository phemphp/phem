import { Controller } from "@hotwired/stimulus"
import { ClientState } from "./phem_client_state.js"
import { setListValue } from "./phem_fields.js"
import { isComposing } from "./phem_keys.js"
import { sendEvents } from "./phem_number.js"
import { setTabStop } from "./phem_roving.js"
import { changeSource } from "./phem_source.js"

// The `phem-calendar` controller: the selection and the keyboard of a grid of days that the server
// renders. A click selects a day in the browser, with no request. The days have one tab stop, and
// the arrow keys move the focus between them.
//
//     <div data-controller="phem-calendar" data-phem-calendar-selected-value="2026-12-01" onCall={{ reach }}>
//         <table role="grid">
//             <tr>
//                 <td role="gridcell" data-outside>
//                     <button data-phem-calendar-target="day" data-phem-calendar-date="2026-11-30">30</button>
//                 </td>
//                 <td role="gridcell" aria-selected="true" data-selected>
//                     <button data-phem-calendar-target="day" data-phem-calendar-date="2026-12-01" data-selected>1</button>
//                 </td>
//             </tr>
//         </table>
//         <input type="hidden" name="date" value="2026-12-01" data-phem-calendar-target="hiddenInput">
//     </div>
//
// A `day` target is a button with its day in `data-phem-calendar-date` (`2026-12-18`). A day with
// the `disabled` attribute does not get the focus, and a click on it does nothing.
//
// The selection is the `selected` value: a day, or the two days of a range with a `/` between
// them (`2026-12-08/2026-12-18`), or an empty text. With the `single` mode (the default), a click
// selects the day, and a click on the selected day clears it. With the `range` mode, the first
// click starts a range of one day, and a later click moves the start (a day before the range) or
// the end (another day). A click on the start or on the end keeps only that day, and a click on a
// range of one day clears it. With the `required` value, a click never clears the selection.
//
// A selected day and its cell (the element with `role="gridcell"` around it) get `data-selected`,
// and the cell gets `aria-selected="true"`. In a range, they also get `data-range-start`,
// `data-range-end` or `data-range-middle`. The server render gives the same attributes, so the
// days do not change when the controller starts.
//
// The `hiddenInput` targets keep the selection for a form or for a bound field (`phem:bind`): an
// `<input>` gets the text of the `selected` value, and a `<select multiple>` the list of its
// days. The `from` and `to` targets are inputs that get the first and the last day of a range. A
// change dispatches `phem-calendar:change` ({ value, from, to, source }, see phem_source.js), and
// sends `input` and `change` on these fields. A bound field that goes back to the value of the
// server (`phem:reset`) sets the selection.
//
// The selection belongs to the browser: the morph of an event keeps it, and a server render with
// a new `selected` value sets it. With the `optimistic` value, the selection belongs to the
// server: a click shows the choice at once, the `onClick` handler of the day saves it, and the
// server render after it wins. An event that fails, or that is not sent, undoes the choice.
//
// Only one day is in the tab order (`tabindex="0"`): the day that had the focus last, else the
// selected day (the day in a cell with `aria-selected="true"`), else today (`aria-current="date"`),
// else the first day of the month.
//
// ArrowLeft and ArrowRight move one day (the other way in a right-to-left calendar), ArrowUp and
// ArrowDown one week, Home and End to the start and to the end of the week (the `weekStartsOn`
// value, 0 for Sunday), PageUp and PageDown one month, and with Shift one year. A move over a
// disabled day goes on in the same direction. The `min` and `max` values are the first and the
// last days of the calendar: a move stops there.
//
// A day of two months can be in the grid two times: the focus goes to the one that is not in a
// `data-outside` cell. When the day of a move is not in the grid, the controller dispatches a
// `phem:call` event on its element with `{ day }` in the detail: the `onCall` handler shows the
// month of the day, and the controller moves the focus to the day after the render.
export default class PhemCalendarController extends Controller {
  static targets = ["day", "hiddenInput", "from", "to"]
  static values = {
    selected: String,
    mode: { type: String, default: "single" },
    required: Boolean,
    optimistic: Boolean,
    min: String,
    max: String,
    weekStartsOn: { type: Number, default: 0 },
  }

  connect() {
    // The day of the tab stop, and the move that waits for the render of its month.
    this.active = null
    this.pending = null
    // The selection of the browser, whether the user changed it, and the selection before a
    // choice that the server did not confirm yet.
    this.current = this.selectedValue
    this.edited = false
    this.unconfirmed = null
    this.state = new ClientState(this, {
      // With `optimistic`, the server render sets the selection after each event.
      value: this.optimisticValue ? null : "selected",
      owns: (el, name) => (name === "tabindex" && this.#isDay(el)) || (SELECTION.has(name) && (this.#isDay(el) || this.#isCell(el))),
      morphed: () => this.#render(),
    })
    this.state.connect()

    this.listening = new AbortController()
    const options = { signal: this.listening.signal }
    this.element.addEventListener("keydown", this.onKeydown, options)
    this.element.addEventListener("focusin", this.onFocusin, options)
    this.element.addEventListener("click", this.onClick, options)
    this.element.addEventListener("phem:done", this.onDone, options)
    this.element.addEventListener("phem:drop", this.onDrop, options)
    this.element.addEventListener("phem:reset", this.onReset, options)

    this.rendered = true
    this.#render()
  }

  disconnect() {
    this.state.disconnect()
    this.listening.abort()
    this.rendered = false
  }

  // A server render with a new selection sets it.
  selectedValueChanged() {
    if (!this.rendered || this.selectedValue === this.current) return

    this.current = this.selectedValue
    this.edited = false
    this.#render()
  }

  modeValueChanged() {
    if (this.rendered) this.#render()
  }

  dayTargetConnected() {
    this.#later()
  }

  dayTargetDisconnected() {
    this.#later()
  }

  onFocusin = (event) => {
    const day = this.#dayOf(event.target)
    if (!day || dateOf(day) === this.active) return

    this.active = dateOf(day)
    this.#renderTabStop()
  }

  // A click on a day changes the selection.
  onClick = (event) => {
    const day = this.#dayOf(event.target)
    if (!day || day.disabled) return

    // Safari does not focus a button on a click: the day is the tab stop anyway.
    this.active = dateOf(day)
    this.#renderTabStop()

    const before = this.current
    const next = after(before, dateOf(day), this.modeValue, this.requiredValue)
    if (next === before) return

    if (this.optimisticValue && this.unconfirmed === null) this.unconfirmed = before
    this.#select(next, changeSource())
  }

  // The answer of the server to the click of a day: the render has the selection of the server.
  onDone = (event) => {
    if (!this.optimisticValue || this.unconfirmed === null || !this.#dayOf(event.target)) return

    const before = this.unconfirmed
    this.unconfirmed = null
    if (event.detail?.ok === false) this.#select(before, "programmatic")
  }

  // The click of a day is not sent: the choice is undone.
  onDrop = (event) => {
    if (!this.optimisticValue || this.unconfirmed === null || !this.#dayOf(event.target)) return

    const before = this.unconfirmed
    this.unconfirmed = null
    this.#select(before, "programmatic")
  }

  // The server did not take the value of a bound field: the field has the value of the server.
  onReset = (event) => {
    const field = event.target
    if (!this.hiddenInputTargets.includes(field)) return

    const value = field instanceof HTMLSelectElement ? [...field.selectedOptions].map((option) => option.value).join("/") : field.value
    if (value === this.current) return

    this.current = value
    this.edited = false
    this.selectedValue = value
    this.#render()
  }

  onKeydown = (event) => {
    const day = this.#dayOf(event.target)
    if (!day || event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey || isComposing(event)) return

    const rtl = getComputedStyle(this.element).direction === "rtl"
    const move = moveOf(event, dateOf(day), rtl, this.weekStartsOnValue)
    if (!move) return

    event.preventDefault()
    this.#go(dateOf(day), move)
  }

  // Moves the focus from a day. A day that is not in the grid waits for the render of its month.
  #go(from, move) {
    let date = from
    let step = move

    for (let i = 0; i < 366; i++) {
      const next = this.#clamp(add(date, step))
      if (next === date) return

      date = next
      const day = this.#find(date)

      if (!day) {
        this.pending = { date, move: step.then ?? step }
        this.element.dispatchEvent(new CustomEvent("phem:call", { detail: { day: date } }))

        return
      }

      if (!day.disabled) {
        this.#focus(day)

        return
      }

      // A disabled day: the move goes on in the same direction.
      step = step.then ?? step
    }
  }

  // Sets the selection of the browser.
  #select(value, source) {
    this.current = value
    this.edited = true
    this.selectedValue = value
    this.#renderSelection()

    const fields = [...this.hiddenInputTargets, ...this.fromTargets, ...this.toTargets]
    for (const field of fields) sendEvents(field, "input", "change")

    const [from, to] = parse(value)
    this.dispatch("change", { detail: { value, from, to, source } })
  }

  #focus(day) {
    this.active = dateOf(day)
    this.#renderTabStop()
    day.focus()
  }

  // One render for all the days of a morph.
  #later() {
    if (!this.rendered || this.queued) return

    this.queued = true
    queueMicrotask(() => {
      this.queued = false
      if (this.rendered) this.#render()
    })
  }

  #render() {
    this.#renderSelection()

    const pending = this.pending
    this.pending = null

    if (pending && this.#keepsFocus()) {
      const day = this.#find(pending.date)

      if (day && !day.disabled) {
        this.#focus(day)

        return
      }

      // The day is disabled: the move goes on from it.
      if (day) {
        this.#go(pending.date, pending.move)
        if (this.pending || this.element.contains(document.activeElement)) return
      }
    }

    this.#renderTabStop()

    // The morph removed the day with the focus: the tab stop takes it.
    if (pending && this.#keepsFocus() && !this.element.contains(document.activeElement)) this.#stop()?.focus()
  }

  // Whether the focus is still in the calendar, or nowhere (the morph removed its day).
  #keepsFocus() {
    const focused = document.activeElement

    return !focused || focused === document.body || this.element.contains(focused)
  }

  // The attributes of the selected days and of their cells, and the fields of the selection.
  #renderSelection() {
    const [from, to] = parse(this.current)
    const range = this.modeValue === "range"

    for (const day of this.dayTargets) {
      const date = dateOf(day)
      const selected = from !== null && date >= from && date <= to
      const cell = this.#cellOf(day)

      for (const el of cell ? [day, cell] : [day]) {
        el.toggleAttribute("data-selected", selected)
        el.toggleAttribute("data-range-start", range && selected && date === from)
        el.toggleAttribute("data-range-end", range && selected && date === to)
        el.toggleAttribute("data-range-middle", range && selected && date !== from && date !== to)
      }

      if (selected) cell?.setAttribute("aria-selected", "true")
      else cell?.removeAttribute("aria-selected")
    }

    // The fields keep the values of the server render until the user changes the selection.
    if (!this.edited) return

    const days = from === null ? [] : range ? [from, to] : [from]
    for (const field of this.hiddenInputTargets) {
      if (field instanceof HTMLSelectElement) setListValue(field, days)
      else field.value = this.current
    }

    for (const field of this.fromTargets) field.value = from ?? ""
    for (const field of this.toTargets) field.value = to ?? ""
  }

  #renderTabStop() {
    const stop = this.#stop()
    if (stop) this.active = dateOf(stop)

    setTabStop(this.dayTargets, stop)
  }

  // The day in the tab order.
  #stop() {
    const days = this.dayTargets.filter((day) => !day.disabled)
    const inside = days.filter((day) => !this.#within(day, "[data-outside]"))

    return (
      this.#find(this.active, days) ??
      inside.find((day) => this.#within(day, '[aria-selected="true"]')) ??
      inside.find((day) => day.getAttribute("aria-current") === "date") ??
      inside[0] ??
      days[0]
    )
  }

  // The day target of a date: the one of its own month first.
  #find(date, days = this.dayTargets) {
    const found = days.filter((day) => dateOf(day) === date)

    return found.find((day) => !this.#within(day, "[data-outside]")) ?? found[0]
  }

  // Whether the day, or an element around it in the calendar, matches the selector.
  #within(day, selector) {
    const found = day.closest(selector)

    return found !== null && this.element.contains(found)
  }

  #isDay(el) {
    return el.matches?.('[data-phem-calendar-target~="day"]') === true && this.element.contains(el)
  }

  #isCell(el) {
    return el.matches?.('[role="gridcell"]') === true && this.element.contains(el)
  }

  // The cell of a day: the element with `role="gridcell"` around it, in the calendar.
  #cellOf(day) {
    const cell = day.closest('[role="gridcell"]')

    return cell !== null && cell !== day && this.element.contains(cell) ? cell : null
  }

  #clamp(date) {
    if (this.minValue && date < this.minValue) return this.minValue
    if (this.maxValue && date > this.maxValue) return this.maxValue

    return date
  }

  #dayOf(el) {
    return this.dayTargets.find((day) => day.contains(el))
  }
}

// The attributes of the selection: the morph keeps them.
const SELECTION = new Set(["data-selected", "aria-selected", "data-range-start", "data-range-middle", "data-range-end"])

// The first and the last day of a selection (`2026-12-08`, or `2026-12-08/2026-12-18`), or two
// nulls for no selection.
function parse(value) {
  if (!value) return [null, null]

  const [from, to = from] = value.split("/")

  return [from, to]
}

// The selection after a click on a day.
function after(value, date, mode, required) {
  const [from, to] = parse(value)

  if (mode !== "range") return date === from && !required ? "" : date

  if (from === null) return `${date}/${date}`
  if (date === from && date === to) return required ? value : ""
  if (date === from || date === to) return `${date}/${date}`

  return date < from ? `${date}/${to}` : `${from}/${date}`
}

function dateOf(day) {
  return day.getAttribute("data-phem-calendar-date")
}

// The move of a key from a date: `days` or `months` to add, and `then`, the move that goes on
// over a disabled day when it is not the same move.
function moveOf(event, date, rtl, weekStartsOn) {
  if (event.shiftKey && event.key !== "PageUp" && event.key !== "PageDown") return undefined

  switch (event.key) {
    case "ArrowLeft":
      return { days: rtl ? 1 : -1 }
    case "ArrowRight":
      return { days: rtl ? -1 : 1 }
    case "ArrowUp":
      return { days: -7 }
    case "ArrowDown":
      return { days: 7 }
    case "PageUp":
      return { months: event.shiftKey ? -12 : -1 }
    case "PageDown":
      return { months: event.shiftKey ? 12 : 1 }
  }

  // The place of the day in its week, from 0.
  const place = (toDate(date).getUTCDay() - weekStartsOn + 7) % 7

  if (event.key === "Home") return place === 0 ? undefined : { days: -place, then: { days: 1 } }
  if (event.key === "End") return place === 6 ? undefined : { days: 6 - place, then: { days: -1 } }

  return undefined
}

function toDate(date) {
  const [year, month, day] = date.split("-").map(Number)

  return new Date(Date.UTC(year, month - 1, day))
}

function format(date) {
  return date.toISOString().slice(0, 10)
}

// The date after a move. A move of months keeps the day, or takes the last day of a shorter month.
function add(date, move) {
  const at = toDate(date)

  if (move.days) {
    at.setUTCDate(at.getUTCDate() + move.days)

    return format(at)
  }

  const day = at.getUTCDate()
  at.setUTCDate(1)
  at.setUTCMonth(at.getUTCMonth() + move.months)
  at.setUTCDate(Math.min(day, new Date(Date.UTC(at.getUTCFullYear(), at.getUTCMonth() + 1, 0)).getUTCDate()))

  return format(at)
}
