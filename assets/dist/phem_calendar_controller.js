import { Controller } from "@hotwired/stimulus"
import { ClientState } from "./phem_client_state.js"
import { isComposing } from "./phem_keys.js"
import { setTabStop } from "./phem_roving.js"

// The `phem-calendar` controller: the keyboard of a grid of days that the server renders. The
// days have one tab stop, and the arrow keys move the focus between them.
//
//     <div data-controller="phem-calendar" data-phem-calendar-min-value="2026-01-01" onCall={{ reach }}>
//         <table role="grid">
//             <tr>
//                 <td role="gridcell" data-outside>
//                     <button data-phem-calendar-target="day" data-phem-calendar-date="2026-11-30">30</button>
//                 </td>
//                 <td role="gridcell" aria-selected="true">
//                     <button data-phem-calendar-target="day" data-phem-calendar-date="2026-12-01">1</button>
//                 </td>
//             </tr>
//         </table>
//     </div>
//
// A `day` target is a button with its day in `data-phem-calendar-date` (`2026-12-18`). Only one
// day is in the tab order (`tabindex="0"`): the day that had the focus last, else the selected
// day (the day in a cell with `aria-selected="true"`), else today (`aria-current="date"`), else
// the first day of the month. A day with the `disabled` attribute does not get the focus.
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
  static targets = ["day"]
  static values = {
    min: String,
    max: String,
    weekStartsOn: { type: Number, default: 0 },
  }

  connect() {
    // The day of the tab stop, and the move that waits for the render of its month.
    this.active = null
    this.pending = null
    this.state = new ClientState(this, {
      owns: (el, name) => name === "tabindex" && this.dayTargets.includes(el),
      morphed: () => this.#render(),
    })
    this.state.connect()

    this.listening = new AbortController()
    const options = { signal: this.listening.signal }
    this.element.addEventListener("keydown", this.onKeydown, options)
    this.element.addEventListener("focusin", this.onFocusin, options)

    this.rendered = true
    this.#render()
  }

  disconnect() {
    this.state.disconnect()
    this.listening.abort()
    this.rendered = false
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

  #clamp(date) {
    if (this.minValue && date < this.minValue) return this.minValue
    if (this.maxValue && date > this.maxValue) return this.maxValue

    return date
  }

  #dayOf(el) {
    return this.dayTargets.find((day) => day.contains(el))
  }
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
  const place = (parse(date).getUTCDay() - weekStartsOn + 7) % 7

  if (event.key === "Home") return place === 0 ? undefined : { days: -place, then: { days: 1 } }
  if (event.key === "End") return place === 6 ? undefined : { days: 6 - place, then: { days: -1 } }

  return undefined
}

function parse(date) {
  const [year, month, day] = date.split("-").map(Number)

  return new Date(Date.UTC(year, month - 1, day))
}

function format(date) {
  return date.toISOString().slice(0, 10)
}

// The date after a move. A move of months keeps the day, or takes the last day of a shorter month.
function add(date, move) {
  const at = parse(date)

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
