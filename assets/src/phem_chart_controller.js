import { Controller } from "@hotwired/stimulus"
import { ClientState } from "./phem_client_state.js"
import { changeSource } from "./phem_source.js"

// The distance (px) from the row to the popup.
const OFFSET = 8

// The attributes of the page that the controller changes, by target.
const OWNED = {
  popup: ["hidden", "style"],
  cursor: ["hidden", "style"],
  dot: ["hidden", "style"],
  item: ["hidden", "style"],
  mark: ["data-active"],
  plot: ["tabindex"],
}

// The `phem-chart` controller: shows the numbers of a chart at the pointer. The server draws the
// chart, and a table has its numbers: the controller only reads the table.
//
//     <div data-controller="phem-chart">
//         <table class="sr-only">
//             <tr data-phem-chart-target="row" data-phem-chart-x="25" data-phem-chart-y="40">
//                 <th>January</th><td data-phem-chart-y="40">186</td><td data-phem-chart-y="70">80</td>
//             </tr>
//             …
//         </table>
//         <div data-phem-chart-target="plot" role="img" aria-label="Visitors">…</div>
//         <div data-phem-chart-target="cursor" hidden></div>
//         <div data-phem-chart-target="popup" aria-hidden="true" hidden>
//             <b data-phem-chart-target="label"></b>
//             <p data-phem-chart-target="item" data-phem-chart-series="0">Desktop <b data-phem-chart-target="value"></b></p>
//         </div>
//         <span data-phem-chart-target="status" role="status" class="sr-only"></span>
//     </div>
//
// A `row` has its place in the plot, in percent from the start and from the top. The pointer in the
// plot makes the nearest row active, on the `axis` value: `x` (the default), `y` (horizontal bars),
// `angle` (a radar: the nearest direction from the center of the plot), or `none`: then only a `mark` with
// a `data-phem-chart-index` (a slice of a pie, a ring) makes its row active.
//
// The plot takes the focus when the chart has a popup. The arrow keys go to the next row and to the row
// before, Home and End to the first and the last one, and Escape hides the popup. The `status` then has
// the text of the row, for a screen reader.
//
// For the active row, the controller shows the `popup` next to the pointer, or next to the row for the
// keyboard, in the controller element. It writes the header of the row in each `label`, and a cell in
// the `value` of the `item` with its index (`data-phem-chart-series`). An item with an empty cell does
// not show. The `cursor` and each `dot` get the place of the row in `--chart-x` and `--chart-y`: a dot
// has the `data-phem-chart-y` of the cell with its index, and its `data-phem-chart-x` when it has one. A row with a `data-phem-chart-color` gives it
// to the items in `--chart-color`. The mark of the row has `data-active`.
//
// The `index` value is the state: the active row, or -1. The morph of an event keeps it. Each change
// dispatches `phem-chart:change`: { index, label, source }.
export default class PhemChartController extends Controller {
  static targets = ["plot", "row", "mark", "popup", "cursor", "dot", "label", "item", "value", "status"]
  static values = {
    index: { type: Number, default: -1 },
    axis: { type: String, default: "x" },
  }

  connect() {
    this.pointer = null
    this.state = new ClientState(this, {
      value: "index",
      owns: (el, name) => Object.entries(OWNED).some(([target, names]) => names.includes(name) && this.#targets(target).includes(el)),
      morphed: () => this.#render(),
    })
    this.state.connect()

    this.listening = new AbortController()
    const options = { signal: this.listening.signal }
    this.element.addEventListener("pointerdown", this.onPointer, options)
    this.element.addEventListener("pointermove", this.onPointer, options)
    this.element.addEventListener("pointerout", this.onPointerout, options)
    this.element.addEventListener("keydown", this.onKeydown, options)
    this.element.addEventListener("focusout", this.onFocusout, options)
    // A touch shows the popup until the next touch out of the plot.
    document.addEventListener("pointerdown", this.onOutside, options)

    this.connected = true
    this.#render()
  }

  disconnect() {
    this.connected = false
    this.listening.abort()
    this.state.disconnect()
  }

  // A server render with a new `index` value, or a change by a script.
  indexValueChanged() {
    if (this.connected) this.#render()
  }

  // The popup can come after the chart.
  popupTargetConnected() {
    if (this.connected) this.#render()
  }

  popupTargetDisconnected() {
    if (this.connected) this.#render()
  }

  onPointer = (event) => {
    if (!this.#inPlot(event.target)) return

    const index = this.#rowAt(event)
    this.pointer = index < 0 ? null : { x: event.clientX, y: event.clientY }
    this.#activate(index)
  }

  onPointerout = (event) => {
    if (event.pointerType === "touch" || !this.#inPlot(event.target) || this.#inPlot(event.relatedTarget)) return

    this.#activate(-1)
  }

  onOutside = (event) => {
    if (this.indexValue >= 0 && !this.#inPlot(event.target)) this.#activate(-1)
  }

  onFocusout = (event) => {
    if (event.target === this.#plot && this.pointer === null) this.#activate(-1)
  }

  onKeydown = (event) => {
    if (event.target !== this.#plot || event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return

    const index = this.#indexOfKey(event.key)
    if (index === null) return

    event.preventDefault()
    this.pointer = null
    this.#activate(index)
    this.#announce()
  }

  // The row for a key, or null for another key.
  #indexOfKey(key) {
    const last = this.rowTargets.length - 1
    const current = this.indexValue
    if (last < 0 || !this.hasPopupTarget) return null

    if (key === "Home") return 0
    if (key === "End") return last
    // Escape also closes a dialog around the chart: it hides the popup first.
    if (key === "Escape") return current < 0 ? null : -1

    const [back, forward] = this.axisValue !== "y" && this.#rtl ? ["ArrowRight", "ArrowLeft"] : ["ArrowLeft", "ArrowRight"]
    if (key === forward || key === "ArrowDown") return Math.min(last, current + 1)
    if (key === back || key === "ArrowUp") return current < 0 ? last : Math.max(0, current - 1)

    return null
  }

  // The index of the row for a point, or -1.
  #rowAt(event) {
    if (this.axisValue === "none") {
      const mark = this.markTargets.find((el) => el.contains(event.target))

      return mark ? Number(mark.getAttribute("data-phem-chart-index")) : -1
    }

    const box = this.#plot.getBoundingClientRect()
    if (this.axisValue === "angle") return this.#rowAtAngle(((event.clientX - box.left) / box.width) * 100, ((event.clientY - box.top) / box.height) * 100)

    const isY = this.axisValue === "y"
    const start = isY ? event.clientY - box.top : this.#rtl ? box.right - event.clientX : event.clientX - box.left
    const place = (start / (isY ? box.height : box.width)) * 100
    let nearest = -1
    let distance = Infinity

    this.rowTargets.forEach((row, index) => {
      const away = Math.abs(numberOf(row, isY ? "y" : "x") - place)
      if (away < distance) [nearest, distance] = [index, away]
    })

    return nearest
  }

  // The index of the row in the direction of a point, from the center of the plot, or -1.
  #rowAtAngle(x, y) {
    const angle = Math.atan2(y - 50, x - 50)
    let nearest = -1
    let distance = Infinity

    this.rowTargets.forEach((row, index) => {
      const away = Math.abs(Math.atan2(numberOf(row, "y") - 50, numberOf(row, "x") - 50) - angle)
      // The short way around the center.
      const turn = Math.min(away, 2 * Math.PI - away)
      if (turn < distance) [nearest, distance] = [index, turn]
    })

    return nearest
  }

  #activate(index) {
    if (index < 0) this.pointer = null

    const changed = index !== this.indexValue
    if (changed) {
      this.indexValue = index
      if (this.hasStatusTarget) this.statusTarget.textContent = ""
    }

    this.#render()
    if (changed) this.dispatch("change", { detail: { index, label: labelOf(this.rowTargets[index]), source: changeSource() } })
  }

  #render() {
    const plot = this.#plot
    if (!plot) return

    if (this.hasPopupTarget) set(plot, "tabindex", "0")
    else plot.removeAttribute("tabindex")

    const index = this.indexValue
    const row = this.rowTargets[index] ?? null
    const cells = row ? [...row.querySelectorAll("td")] : []

    for (const mark of this.markTargets) mark.toggleAttribute("data-active", row !== null && Number(mark.getAttribute("data-phem-chart-index")) === index)

    for (const cursor of this.cursorTargets) {
      cursor.hidden = row === null
      if (row) place(cursor, numberOf(row, "x"), numberOf(row, "y"))
    }

    for (const dot of this.dotTargets) {
      const cell = cells[seriesOf(dot)]
      const y = cell?.getAttribute("data-phem-chart-y") ?? null
      dot.hidden = y === null
      if (y !== null) place(dot, Number(cell.getAttribute("data-phem-chart-x") ?? row.getAttribute("data-phem-chart-x")), Number(y))
    }

    for (const popup of this.popupTargets) {
      popup.hidden = row === null
      if (row) this.#fill(row, cells)
      if (row) this.#position(popup, row)
    }
  }

  // The texts of the row. They come from the data of the app: they are texts, not HTML.
  #fill(row, cells) {
    for (const label of this.labelTargets) write(label, labelOf(row))

    const color = row.getAttribute("data-phem-chart-color")

    for (const item of this.itemTargets) {
      const text = cells[seriesOf(item)]?.textContent.trim() ?? ""
      item.hidden = text === ""
      if (color !== null) item.style.setProperty("--chart-color", color)

      for (const value of this.valueTargets) {
        if (item.contains(value)) write(value, text)
      }
    }
  }

  // Puts the popup after the point, or before it when the controller element has no space there.
  #position(popup, row) {
    const plot = this.#plot.getBoundingClientRect()
    const frame = this.element.getBoundingClientRect()
    const origin = popup.offsetParent?.getBoundingClientRect() ?? plot
    const { offsetWidth: width, offsetHeight: height } = popup

    // A round chart has the same direction in each language.
    const mirrored = this.#rtl && !["none", "angle"].includes(this.axisValue)
    const x = (mirrored ? 100 - numberOf(row, "x") : numberOf(row, "x")) / 100
    const at = { x: plot.left + x * plot.width, y: plot.top + (numberOf(row, "y") / 100) * plot.height }

    // The popup stays on the row on its axis, and follows the pointer on the other one.
    if (this.pointer && this.axisValue !== "x") at.x = this.pointer.x
    if (this.pointer && this.axisValue !== "y") at.y = this.pointer.y

    // Next to the cursor, not over it: the cursor of bars has the width of all the bars of the row.
    const cursor = this.axisValue === "x" && this.hasCursorTarget ? this.cursorTarget.getBoundingClientRect() : { left: at.x, right: at.x }
    const after = cursor.right + OFFSET
    const before = cursor.left - OFFSET - width
    const left = this.#rtl ? (before < frame.left ? after : before) : after + width > frame.right ? before : after

    const clamp = (value, start, end) => Math.max(start, Math.min(value, end))
    const px = (value) => `${Math.round(value)}px`
    popup.style.translate = `${px(clamp(left, frame.left, frame.right - width) - origin.left)} ${px(clamp(at.y - height / 2, frame.top, frame.bottom - height) - origin.top)}`
  }

  #announce() {
    const row = this.rowTargets[this.indexValue]
    if (!this.hasStatusTarget || !row) return

    const texts = this.itemTargets.filter((item) => !item.hidden).map((item) => item.textContent.replace(/\s+/g, " ").trim())
    const label = labelOf(row)
    // An item can have the name of the row in it: a slice of a pie.
    write(this.statusTarget, [...(texts.some((text) => text.startsWith(label)) ? [] : [label]), ...texts].join(", "))
  }

  #inPlot(el) {
    return el instanceof Node && this.#plot?.contains(el) === true
  }

  #targets(name) {
    return this[`${name}Targets`]
  }

  get #plot() {
    return this.hasPlotTarget ? this.plotTarget : null
  }

  get #rtl() {
    return getComputedStyle(this.element).direction === "rtl"
  }
}

const numberOf = (row, axis) => Number(row.getAttribute(`data-phem-chart-${axis}`))

const seriesOf = (el) => Number(el.getAttribute("data-phem-chart-series"))

const labelOf = (row) => row?.querySelector("th")?.textContent.trim() ?? null

function place(el, x, y) {
  el.style.setProperty("--chart-x", `${x}%`)
  el.style.setProperty("--chart-y", `${y}%`)
}

function set(el, name, value) {
  if (el.getAttribute(name) !== value) el.setAttribute(name, value)
}

// A write of the same text is a change for the morph and for a screen reader.
function write(el, text) {
  if (el.textContent !== text) el.textContent = text
}
