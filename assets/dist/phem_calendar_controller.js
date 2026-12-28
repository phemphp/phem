import { Controller } from "@hotwired/stimulus"
import { addDays, addMonths, browserDay, labelsOf, monthOf, toDate, toDay, weekNumber, weeksOf } from "./phem_calendar_months.js"
import { CalendarParts } from "./phem_calendar_parts.js"
import { daysOf, isDay } from "./phem_calendar_text.js"
import { ClientState, isKept, renderedSince, renderMark } from "./phem_client_state.js"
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
// A part out of the element shows the selection, or changes it: a text, a field, or a button with
// `data-phem-calendar-for` and the `id` of the element (see phem_calendar_parts.js). select() is
// their method, for a script too: it selects a day, a range or nothing, and shows its month. It
// needs a selection that belongs to the browser: with the `optimistic` value, only the handler of
// a day can change it.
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
// `data-outside` cell.
//
// With the `month` value (the first month of the calendar, `2026-12`), the controller shows the
// other months itself, with no request. The server renders the first months, and the controller
// builds the weeks of a new month from a copy of a week and of a day of the grid:
//
// - a `month` target is the element of a month: it gets the month in `data-month`. The second
//   `month` target shows the month after the first one, and so on;
// - a `weeks` target (in a `month` target) is the element of the weeks: its children are the
//   weeks, and each week has its days in elements with `role="gridcell"`. A `weekNumber` target
//   in a week gets the number of the week;
// - a `title` target gets the title of the month (`December 2026`), and a `grid` target gets it
//   as its `aria-label`;
// - the `previous` and `next` targets are buttons that show the month before and after. At the
//   `min` and `max` values, they get `aria-disabled="true"` and `data-disabled`;
// - the `monthSelect` and `yearSelect` targets are `<select>` elements of the month (1 to 12)
//   and of the year. The `monthName` and `yearName` targets get their texts.
//
// A day of a new month gets `data-outside` on its cell when it is of another month,
// `data-today` and `aria-current="date"` for today, `data-disabled` and `disabled` for a day out
// of `min` and `max` or in the `disabled` value (a list of days), and `data-<name>` for each name
// of the `modifiers` value ({ booked: [days] }). Its `aria-label` is the name of the day in the
// `locale` value. With the `outsideDays` value at false, the cell of a day of another month gets
// `data-hidden` and has no button. The `fixedWeeks` value gives 6 weeks to each month. The month
// belongs to the browser: the morph of an event keeps it, with the focus on its day, and a server
// render with a new `month` value sets it.
//
// Today is the `today` value, or else the day of the browser. The server does not know the time
// zone of the user: the controller moves the marks of the server render to the day of the browser.
//
// A copy of a day keeps the handler of this day, with its argument: do not use the `month` value
// when the days have an `onClick` handler (the `optimistic` value).
//
// With no `month` value, the server shows the months. When the day of a move is not in the
// grid, the controller dispatches a `phem:call` event on its element with `{ day }` in the
// detail: the `onCall` handler shows the month of the day, and the controller moves the focus to
// the day when a render shows it. The move waits until the event is done.
export default class PhemCalendarController extends Controller {
  static targets = ["day", "hiddenInput", "from", "to", "month", "weeks", "weekNumber", "title", "grid", "previous", "next", "monthSelect", "yearSelect", "monthName", "yearName"]
  static values = {
    selected: String,
    mode: { type: String, default: "single" },
    required: Boolean,
    optimistic: Boolean,
    min: String,
    max: String,
    weekStartsOn: { type: Number, default: 0 },
    month: String,
    fixedWeeks: Boolean,
    outsideDays: { type: Boolean, default: true },
    today: String,
    disabled: Array,
    modifiers: Object,
    locale: String,
  }

  connect() {
    // The day of the tab stop, and the move that waits for the render of its month.
    this.active = null
    this.pending = null
    // Whether a day had the focus before the morph of an event.
    this.morphsFocus = false
    // The selection of the browser, whether the user changed it, and the selection before a
    // choice that the server did not confirm yet.
    this.current = this.selectedValue
    this.edited = false
    this.unconfirmed = null
    this.parts = new CalendarParts(this)
    this.state = new ClientState(this, {
      // With `optimistic`, the server render sets the selection after each event.
      value: this.optimisticValue ? ["month"] : ["selected", "month"],
      owns: (el, name) => (name === "tabindex" && this.#isDay(el)) || (SELECTION.has(name) && (this.#isDay(el) || this.#isCell(el))) || this.parts.owns(el, name),
      morphed: () => this.#render(),
      triggers: this.parts,
    })
    this.state.connect()

    this.listening = new AbortController()
    const options = { signal: this.listening.signal }
    this.element.addEventListener("keydown", this.onKeydown, options)
    this.element.addEventListener("focusin", this.onFocusin, options)
    this.element.addEventListener("click", this.onClick, options)
    this.element.addEventListener("change", this.onChange, options)
    this.element.addEventListener("phem:done", this.onDone, options)
    this.element.addEventListener("phem:drop", this.onDrop, options)
    this.element.addEventListener("phem:reset", this.onReset, options)
    this.element.addEventListener("turbo:before-morph-element", this.onBeforeMorph, options)

    this.rendered = true
    this.parts.connect(this.listening.signal)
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

  // A server render with a new month shows it.
  monthValueChanged() {
    if (this.rendered) this.#render()
  }

  // The day of the user.
  get today() {
    return this.todayValue || browserDay()
  }

  // Selects a day (`2026-12-18`), a range (`2026-12-08/2026-12-18`), or nothing with an empty
  // string, and shows its month. A value that resolve() refuses changes nothing.
  select(value, { source = changeSource() } = {}) {
    const next = this.optimisticValue ? null : this.resolve(value)
    if (next === null) return

    const [from, to] = daysOf(next)
    this.active = from

    if (next !== this.current) this.#select(next, source)
    if (from !== null && !this.#isShown(from) && !this.#isShown(to)) this.#showMonthOf(from)
    else this.#renderTabStop()
  }

  // The selection of a value, in the mode of the calendar, or null when a click can't make it: a
  // disabled day, or no day in a `required` calendar.
  resolve(value) {
    const [from, to] = daysOf(value)
    if (from === null) return this.requiredValue ? null : ""
    if ([from, to].some((date) => !this.#isEnabled(date) || this.#find(date)?.disabled)) return null
    if (this.modeValue === "range") return [from, to].sort().join("/")

    return from === to ? from : null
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

  // A click on a day changes the selection, and a click on a button of the months shows a month.
  onClick = (event) => {
    const step = this.previousTargets.some((button) => button.contains(event.target)) ? -1 : this.nextTargets.some((button) => button.contains(event.target)) ? 1 : 0

    if (step !== 0) {
      const button = event.target.closest('[data-phem-calendar-target~="previous"], [data-phem-calendar-target~="next"]')
      if (this.monthValue && button?.getAttribute("aria-disabled") !== "true") this.#show(addMonths(this.monthValue, step))

      return
    }

    const day = this.#dayOf(event.target)
    if (!day || day.disabled) return

    // Safari does not focus a button on a click: the day is the tab stop anyway.
    this.active = dateOf(day)
    this.#renderTabStop()

    const before = this.current
    const next = after(before, dateOf(day), this.modeValue, this.requiredValue)
    if (next === before) return

    if (this.optimisticValue && this.unconfirmed === null) this.unconfirmed = { value: before, mark: renderMark() }
    this.#select(next, changeSource())
  }

  // A select of a month shows the month, or the year, of its value.
  onChange = (event) => {
    const select = event.target
    const isMonth = this.monthSelectTargets.includes(select)
    if (!this.monthValue || (!isMonth && !this.yearSelectTargets.includes(select))) return

    const index = Math.max(0, this.monthTargets.findIndex((el) => el.contains(select)))
    const shown = addMonths(this.monthValue, index)
    const month = isMonth ? `${shown.slice(0, 4)}-${String(select.value).padStart(2, "0")}` : `${String(select.value).padStart(4, "0")}-${shown.slice(5, 7)}`

    this.#show(addMonths(month, -index), true)
  }

  // The answer of the server to the click of a day: the render has the selection of the server. With
  // no render, the server kept its selection: the choice is undone, as for an event that failed.
  onDone = (event) => {
    if (this.#endsMove(event)) return
    if (!this.optimisticValue || this.unconfirmed === null || !this.#dayOf(event.target)) return

    const { value, mark } = this.unconfirmed
    this.unconfirmed = null
    const { ok, redirect } = event.detail ?? {}
    if (ok === false || (!redirect && !renderedSince(this.element, mark))) this.#select(value, "programmatic")
  }

  // The click of a day is not sent: the choice is undone.
  onDrop = (event) => {
    if (this.#endsMove(event)) return
    if (!this.optimisticValue || this.unconfirmed === null || !this.#dayOf(event.target)) return

    const { value } = this.unconfirmed
    this.unconfirmed = null
    this.#select(value, "programmatic")
  }

  // The end of the event of a move to a day out of the grid (`phem:call` on the element): the
  // last render of the move.
  #endsMove(event) {
    if (event.target !== this.element) return false
    if (this.pending) this.#render(true)

    return true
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
    // The render before this event gave the other fields the choice of the user.
    this.#renderFields()
  }

  // The morph puts the months of the server render back: it removes a day of another month, and its
  // focus.
  onBeforeMorph = (event) => {
    if (event.target === this.element && !isKept(event) && this.#dayOf(document.activeElement)) this.morphsFocus = true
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
      let day = this.#find(date)

      // The browser shows the month of the day.
      if (!day && this.monthValue) {
        this.#show(monthOf(date))
        day = this.#find(date)
        if (!day) return
      }

      if (!day) {
        this.pending = { date, move: step.then ?? step }
        this.#showMonthOf(date)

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
    this.parts.render(true)

    const fields = [...this.hiddenInputTargets, ...this.fromTargets, ...this.toTargets]
    for (const field of fields) sendEvents(field, "input", "change")

    const [from, to] = daysOf(value)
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

  // Shows the month of a day: the server shows it when there is no `month` value.
  #showMonthOf(date) {
    if (this.monthValue) this.#show(monthOf(date))
    else this.element.dispatchEvent(new CustomEvent("phem:call", { detail: { day: date } }))
  }

  // Shows a month as the first month of the calendar, in the range of `min` and `max`.
  #show(month, force = false) {
    const count = Math.max(1, this.monthTargets.length)
    let first = month

    if (this.maxValue) {
      const last = addMonths(monthOf(this.maxValue), 1 - count)
      if (first > last) first = last
    }

    if (this.minValue && first < monthOf(this.minValue)) first = monthOf(this.minValue)

    this.monthValue = first
    this.#renderMonths(force)
    this.#renderSelection()
    this.#renderTabStop()
  }

  // The months of the browser: the weeks, the titles, the selects and the buttons. A month that
  // already shows its month keeps the render of the server.
  #renderMonths(force = false) {
    if (!this.monthValue) return

    const months = this.monthTargets
    const labels = labelsOf(this.localeValue)

    months.forEach((el, index) => {
      const month = addMonths(this.monthValue, index)
      const changed = el.getAttribute("data-month") !== month

      if (changed) {
        el.setAttribute("data-month", month)
        for (const weeks of this.#partsOf(el, "weeks")) this.#renderWeeks(weeks, month, labels)
      }

      if (changed || force) this.#renderCaption(el, month, labels)
    })

    const first = this.minValue ? monthOf(this.minValue) : null
    const last = this.maxValue ? monthOf(this.maxValue) : null
    const stops = [
      [this.previousTargets, first !== null && addMonths(this.monthValue, -1) < first],
      [this.nextTargets, last !== null && addMonths(this.monthValue, months.length) > last],
    ]

    for (const [buttons, disabled] of stops) {
      for (const button of buttons) {
        button.toggleAttribute("data-disabled", disabled)
        if (disabled) button.setAttribute("aria-disabled", "true")
        else button.removeAttribute("aria-disabled")
      }
    }
  }

  // The weeks of a month, from the copies of a week and of a day of the grid.
  #renderWeeks(weeks, month, labels) {
    const week = weeks.firstElementChild
    const sample = this.dayTargets.find((day) => weeks.contains(day)) ?? this.dayTargets[0]
    const cell = sample ? this.#cellOf(sample) : null
    if (!week || !cell) return

    // The cell of the number of the week: the child of the week around the `weekNumber` target.
    const number = [...week.children].find((child) => this.weekNumberTargets.some((target) => child.contains(target)))

    const rows = weeksOf(month, this.weekStartsOnValue, this.fixedWeeksValue).map((days) => {
      const row = week.cloneNode(false)

      if (number) {
        const copy = number.cloneNode(true)
        const target = copy.matches('[data-phem-calendar-target~="weekNumber"]') ? copy : copy.querySelector('[data-phem-calendar-target~="weekNumber"]')
        target.textContent = String(weekNumber(days[0], this.weekStartsOnValue)).padStart(2, "0")
        row.append(copy)
      }

      row.append(...days.map((date) => this.#cellFor(cell.cloneNode(true), date, month, labels)))

      return row
    })

    weeks.replaceChildren(...rows)
  }

  // The cell of a day of a month, from a copy of a cell.
  #cellFor(cell, date, month, labels) {
    const day = cell.querySelector('[data-phem-calendar-target~="day"]')
    const outside = monthOf(date) !== month
    const disabled = !this.#isEnabled(date)

    for (const name of [...SELECTION, "data-hidden", ...Object.keys(this.modifiersValue).map((name) => `data-${name}`)]) cell.removeAttribute(name)
    for (const name of [...SELECTION, "tabindex"]) day.removeAttribute(name)

    if (cell.hasAttribute("data-day")) cell.setAttribute("data-day", date)
    cell.toggleAttribute("data-outside", outside)

    if (outside && !this.outsideDaysValue) {
      cell.setAttribute("data-hidden", "")
      cell.removeAttribute("data-today")
      cell.removeAttribute("data-disabled")
      cell.replaceChildren()

      return cell
    }

    cell.toggleAttribute("data-disabled", disabled)

    for (const [name, days] of Object.entries(this.modifiersValue)) {
      if (Array.isArray(days) && days.includes(date)) cell.setAttribute(`data-${name}`, "")
    }

    day.setAttribute("data-phem-calendar-date", date)
    day.setAttribute("aria-label", labels.day(date))
    day.disabled = disabled
    day.toggleAttribute("data-disabled", disabled)
    day.textContent = String(Number(date.slice(8, 10)))
    this.#renderToday(day, cell)

    return cell
  }

  // The marks of today on a day and on its cell.
  #renderToday(day, cell) {
    const today = dateOf(day) === this.today
    cell?.toggleAttribute("data-today", today)

    if (today) day.setAttribute("aria-current", "date")
    else day.removeAttribute("aria-current")
  }

  // The title of a month, and its selects.
  #renderCaption(el, month, labels) {
    const title = labels.title(month)
    const year = Number(month.slice(0, 4))
    const first = this.minValue ? monthOf(this.minValue) : null
    const last = this.maxValue ? monthOf(this.maxValue) : null

    for (const target of this.#partsOf(el, "title")) target.textContent = title
    for (const target of this.#partsOf(el, "grid")) target.setAttribute("aria-label", title)

    for (const select of this.#partsOf(el, "monthSelect")) {
      for (const option of select.options) {
        const each = `${month.slice(0, 4)}-${String(option.value).padStart(2, "0")}`
        option.disabled = (first !== null && each < first) || (last !== null && each > last)
      }

      select.value = String(Number(month.slice(5, 7)))
      for (const target of this.#partsOf(el, "monthName")) target.textContent = select.selectedOptions[0]?.textContent ?? ""
    }

    for (const select of this.#partsOf(el, "yearSelect")) {
      addYears(select, year)

      select.value = String(year)
    }

    for (const target of this.#partsOf(el, "yearName")) target.textContent = String(year)
  }

  // The targets of a name in a month.
  #partsOf(el, name) {
    return this[`${name}Targets`].filter((target) => el.contains(target))
  }

  // `last` is the render at the end of the event of a move: the move does not wait any more.
  #render(last = false) {
    const hadFocus = this.morphsFocus
    this.morphsFocus = false

    this.#renderMonths()
    this.#renderSelection()

    this.parts.render()

    // The server marked its day.
    if (this.monthValue) {
      for (const day of this.dayTargets) this.#renderToday(day, this.#cellOf(day))
    }

    const pending = this.pending
    let waits = false

    if (pending && this.#keepsFocus()) {
      const day = this.#find(pending.date)

      if (day && !day.disabled) {
        this.pending = null
        this.#focus(day)

        return
      }

      // The day is disabled: the move goes on from it.
      if (day) {
        this.pending = null
        this.#go(pending.date, pending.move)
        if (this.pending || this.element.contains(document.activeElement)) return
      }

      // The answer of an event can render in steps: the month of the day can come in a later one.
      waits = !day && !last
    }

    if (!waits) this.pending = null
    this.#renderTabStop()

    // The morph removed the day with the focus: the tab stop takes it.
    if ((pending || hadFocus) && !waits && this.#keepsFocus() && !this.element.contains(document.activeElement)) this.#stop()?.focus()
  }

  // Whether the focus is still in the calendar, or nowhere (the morph removed its day).
  #keepsFocus() {
    const focused = document.activeElement

    return !focused || focused === document.body || this.element.contains(focused)
  }

  // The attributes of the selected days and of their cells, and the fields of the selection.
  #renderSelection() {
    const [from, to] = daysOf(this.current)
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
    if (this.edited) this.#renderFields()
  }

  // The values of the hidden fields of the selection.
  #renderFields() {
    const [from, to] = daysOf(this.current)
    const days = from === null ? [] : this.modeValue === "range" ? [from, to] : [from]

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

  // Whether the user can select a day.
  #isEnabled(date) {
    return isDay(date) && !(this.minValue && date < this.minValue) && !(this.maxValue && date > this.maxValue) && !this.disabledValue.includes(date)
  }

  // Whether a month of the calendar has the day.
  #isShown(date) {
    const day = this.#find(date)

    return day !== undefined && !this.#within(day, "[data-outside]")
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

// The selection after a click on a day.
function after(value, date, mode, required) {
  const [from, to] = daysOf(value)

  if (mode !== "range") return date === from && !required ? "" : date

  if (from === null) return `${date}/${date}`
  if (date === from && date === to) return required ? value : ""
  if (date === from || date === to) return `${date}/${date}`

  return date < from ? `${date}/${to}` : `${from}/${date}`
}

// A year that a select of years does not have gets an option in its place. The years between it and
// the first or the last year of the select get one too.
function addYears(select, year) {
  const yearOf = (option) => (option.value === "" ? NaN : Number(option.value))
  const years = [...select.options].map(yearOf).filter(Number.isInteger)
  if (years.includes(year)) return

  if (years.length === 0) years.push(year)
  const from = Math.min(year, Math.max(...years) + 1)
  const to = Math.max(year, Math.min(...years) - 1)

  for (let each = from; each <= to; each++) {
    const next = [...select.options].find((option) => yearOf(option) > each)
    select.insertBefore(new Option(String(each), String(each)), next ?? null)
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
  const place = (toDate(date).getUTCDay() - weekStartsOn + 7) % 7

  if (event.key === "Home") return place === 0 ? undefined : { days: -place, then: { days: 1 } }
  if (event.key === "End") return place === 6 ? undefined : { days: 6 - place, then: { days: -1 } }

  return undefined
}

// The date after a move. A move of months keeps the day, or takes the last day of a shorter month.
function add(date, move) {
  const at = toDate(date)

  if (move.days) return addDays(date, move.days)

  const day = at.getUTCDate()
  at.setUTCDate(1)
  at.setUTCMonth(at.getUTCMonth() + move.months)
  at.setUTCDate(Math.min(day, new Date(Date.UTC(at.getUTCFullYear(), at.getUTCMonth() + 1, 0)).getUTCDate()))

  return toDay(at)
}
