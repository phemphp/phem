import { Controller } from "@hotwired/stimulus"
import { linkWhile } from "./phem_aria.js"
import { ClientState } from "./phem_client_state.js"
import { realId } from "./phem_ids.js"
import { isCollapsed, movePanels, panelLimits } from "./phem_panels.js"
import { changeSource } from "./phem_source.js"

// The attributes of a panel.
const SIZE = "data-phem-resizable-size"
const MIN = "data-phem-resizable-min"
const MAX = "data-phem-resizable-max"
const COLLAPSED = "data-phem-resizable-collapsed-size"

// The entry of a collapsed panel in the `sizes` value.
const IS_COLLAPSED = "collapsed"

// The time (s) that the browser keeps the cookie: one year.
const MAX_AGE = 31_536_000

// The keys that move the line, by orientation: [back, forward].
const ARROWS = { horizontal: ["ArrowLeft", "ArrowRight"], vertical: ["ArrowUp", "ArrowDown"] }

// The `phem-resizable` controller: panels in a row or in a column, with a handle between two panels
// that changes their sizes, with the pointer and the keys.
//
//     <div data-controller="phem-resizable" style="display: flex">
//         <div data-phem-resizable-target="panel" data-phem-resizable-size="25%" data-phem-resizable-min="160px">…</div>
//         <div data-phem-resizable-target="handle" aria-label="Resize"></div>
//         <div data-phem-resizable-target="panel">…</div>
//     </div>
//
// The controller element is a flex container, in the direction of the `orientation` value
// (`horizontal`, the default, or `vertical`). A panel can have these attributes. A size is a percent
// (`25%`, or `25`) or a CSS length (`px`, `rem`, `em`, `vw`, `vh`):
//
// - `data-phem-resizable-size`: the first size. The panels without one share the rest.
// - `data-phem-resizable-min` and `data-phem-resizable-max`: the limits of the size.
// - `data-phem-resizable-collapsed-size`: the panel collapses to this size (it can be `0`) when the
//   user drags the handle past the middle between this size and `min`. It gets `data-collapsed`.
//
// A panel whose first size is a length keeps its px when the size of the group changes, and the other
// panels share the rest. The controller sets `flex` and the limits as inline styles: the CSS then
// gives the sizes. Put the same styles in the server render, and the panels do not move on load.
//
// A drag of a handle grows the panel on one side and shrinks the panel on the other side, then the
// next ones when the first is at its limit (phem_panels.js). A handle is a `separator` that takes the
// focus. The arrow keys move it by the `step` value (5, a percent of the group), Home and End give
// the lowest and the highest size to the panel before it, and Enter collapses the panel next to it,
// or expands it. A double click gives the first size to the panel before it. A handle with
// `aria-disabled="true"` does nothing. During a drag, the handle and the controller element have
// `data-dragging`.
//
// The `sizes` value is the state: a JSON list with a percent (`30`), a length (`"240px"`) or
// `"collapsed"` for each panel. It is empty until the user moves a handle. The morph of an event
// keeps it. A server render with a new `sizes` value sets it, and one with a new first size of a
// panel starts again from the first sizes. When a panel comes or goes, the other panels keep their
// proportions.
//
// With the `cookie` value (a name), the sizes of the panels with an `id` go in a cookie, as JSON
// (`{"nav":30}`), so the server can render the next page with them. The cookie wins over the other
// sizes on load.
//
// Each change dispatches `phem-resizable:change`, and the end of a change (the release of the
// pointer, a key) `phem-resizable:commit`: { sizes, reason, source }, with the percent of each panel.
// The reason is `drag`, `keyboard` or `reset` (a double click).
export default class PhemResizableController extends Controller {
  static targets = ["panel", "handle"]
  static values = {
    orientation: { type: String, default: "horizontal" },
    sizes: String,
    step: { type: Number, default: 5 },
    cookie: String,
  }

  connect() {
    // The controller can connect again: the sizes of the page are then as new.
    this.written = undefined
    this.panels = []
    this.entries = []
    this.firstSizes = new WeakMap()
    this.expanded = new WeakMap()
    this.state = new ClientState(this, {
      value: "sizes",
      owns: (el, name) => this.#owns(el, name),
      morphed: () => this.#sync(),
    })
    this.state.connect()

    this.listening = new AbortController()
    const options = { signal: this.listening.signal }
    this.element.addEventListener("pointerdown", this.onPointerdown, options)
    this.element.addEventListener("keydown", this.onKeydown, options)
    this.element.addEventListener("dblclick", this.onDoubleClick, options)

    this.connected = true
    this.#load()
    this.#sync()

    // A group in a closed tab has no size yet: the sizes come when it shows.
    if (typeof ResizeObserver === "function") {
      this.resizing = new ResizeObserver(() => this.#render())
      this.resizing.observe(this.element)
    }
  }

  disconnect() {
    this.connected = false
    this.#stop()
    this.resizing?.disconnect()
    this.listening.abort()
    this.state.disconnect()
  }

  // A server render with a new `sizes` value, or a change of the value by a script.
  sizesValueChanged() {
    if (this.connected && this.sizesValue !== this.written) this.#sync()
  }

  // The limits of the other direction go away.
  orientationValueChanged() {
    if (!this.connected) return

    for (const panel of this.panels) {
      for (const name of this.#vertical ? ["min-width", "max-width"] : ["min-height", "max-height"]) panel.style.removeProperty(name)
    }

    this.#render()
  }

  // The morph adds and removes the parts one by one: they all change in one step.
  panelTargetConnected() {
    this.#later()
  }

  panelTargetDisconnected() {
    this.#later()
  }

  handleTargetConnected() {
    this.#later()
  }

  handleTargetDisconnected() {
    this.#later()
  }

  onPointerdown = (event) => {
    const handle = this.#handleAt(event.target)
    // One drag at a time: a second finger does not start another drag.
    if (event.button !== 0 || !handle || this.drag || event.isPrimary === false) return

    // No selection of the text of the panels during the drag.
    event.preventDefault()
    const models = this.#measure()

    try {
      handle.setPointerCapture?.(event.pointerId)
    } catch {
      // A synthetic pointer has no capture.
    }

    handle.focus({ preventScroll: true, focusVisible: false })

    const drag = { handle, models, index: this.#indexOf(handle), start: this.#point(event), listening: new AbortController() }
    this.drag = drag
    this.#renderHandles()

    const options = { signal: drag.listening.signal }
    document.addEventListener("pointermove", (move) => {
      if (move.pointerId === event.pointerId) this.#move(models, drag.index, this.#point(move) - drag.start, "drag")
    }, options)

    const end = (up) => {
      if (up.pointerId !== event.pointerId) return

      this.#stop()
      this.#renderHandles()
      this.#commit(models, "drag")
    }
    document.addEventListener("pointerup", end, options)
    document.addEventListener("pointercancel", end, options)
  }

  onKeydown = (event) => {
    const handle = this.handleTargets.find((el) => el === event.target)
    if (!handle || !this.#handleAt(handle) || this.drag || event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey) return

    const index = this.#indexOf(handle)
    const models = this.#measure()
    const delta = this.#keyDelta(event.key, models, index)
    if (delta === null) return

    event.preventDefault()
    this.#move(models, index, delta, "keyboard", { jump: true })
    this.#commit(models, "keyboard")
  }

  // The panel before the handle gets its first size, or the panel after it when only that one has a
  // first size.
  onDoubleClick = (event) => {
    const handle = this.#handleAt(event.target)
    if (!handle || this.drag) return

    const index = this.#indexOf(handle)
    const side = [index, index + 1].find((i) => this.panels[i].hasAttribute(SIZE))
    if (side === undefined) return

    const models = this.#measure()
    const change = this.#pixels(this.panels[side].getAttribute(SIZE), this.panels[side]) - models[side].size
    this.#move(models, index, side === index ? change : -change, "reset")
    this.#commit(models, "reset")
  }

  // The move of the line for a key, in px, or null for another key.
  #keyDelta(key, models, index) {
    const arrows = ARROWS[this.#vertical ? "vertical" : "horizontal"]
    const [back, forward] = this.#rtl ? [...arrows].reverse() : arrows
    const step = (this.stepValue / 100) * spaceOf(models)
    const { size } = models[index]
    const { min, max } = panelLimits(models, index)

    if (key === back) return -step
    if (key === forward) return step
    if (key === "Home") return min - size
    if (key === "End") return max - size
    if (key === "Enter") return this.#toggleDelta(models, index)

    return null
  }

  // Enter collapses the panel before the handle, or expands it: else the panel after it.
  #toggleDelta(models, index) {
    const side = [index, index + 1].find((i) => models[i].collapsed !== null)
    if (side === undefined) return null

    const { size, min, collapsed } = models[side]
    const panel = this.panels[side]
    let wanted = collapsed

    if (isCollapsed(models[side])) {
      const first = panel.hasAttribute(SIZE) ? this.#pixels(panel.getAttribute(SIZE), panel) : 0
      wanted = Math.max(min, this.expanded.has(panel) ? this.expanded.get(panel) * spaceOf(models) : first)
    }

    return side === index ? wanted - size : size - wanted
  }

  // Moves the line after the panel `index` by `delta` px from the sizes of `models`.
  #move(models, index, delta, reason, options) {
    // The panels changed during the drag: the drag has no meaning now.
    if (!this.#hasPanels(this.panelTargets)) {
      this.#stop()

      return
    }

    const sizes = movePanels(models, index, delta, options)
    if (!this.#differs(sizes)) return

    const total = spaceOf(models)
    const entries = sizes.map((size, i) => this.#entryOf(this.panels[i], { ...models[i], size }, total))

    models.forEach((model, i) => {
      if (entries[i] === IS_COLLAPSED && !isCollapsed(model)) this.expanded.set(this.panels[i], model.size / total)
    })

    this.#write(entries)
    this.#render()
    this.dispatch("change", { detail: { sizes: this.#percents(), reason, source: changeSource() } })
  }

  // The end of a change that started with the sizes of `models`.
  #commit(models, reason) {
    if (!this.#differs(models.map((model) => model.size))) return

    this.#store()
    this.dispatch("commit", { detail: { sizes: this.#percents(), reason, source: changeSource() } })
  }

  // Whether the panels have other sizes than `sizes`. The browser rounds a size to a part of a px.
  #differs(sizes) {
    return sizes.length !== this.panels.length || sizes.some((size, i) => Math.abs(size - this.#sizeOf(this.panels[i])) > 0.1)
  }

  // The end of a drag, also when its handle goes away.
  #stop() {
    this.drag?.listening.abort()
    this.drag = null
  }

  #later() {
    if (!this.connected || this.pending) return

    this.pending = true
    queueMicrotask(() => {
      this.pending = false
      if (this.connected) this.#sync()
    })
  }

  // Takes the sizes of the cookie: it is newer than the page of a cache.
  #load() {
    const stored = this.#stored()
    const panels = this.panelTargets
    const entryOf = (panel) => (isEntry(stored[realId(panel)], panel) ? stored[realId(panel)] : undefined)
    if (!panels.some((panel) => entryOf(panel) !== undefined)) return

    this.panels = panels
    this.#remember()
    this.#write(this.#defaults(entryOf))
  }

  // Takes the panels and the state of the page.
  #sync() {
    const panels = this.panelTargets
    const same = this.#hasPanels(panels)
    const kept = new Map(this.panels.map((panel, i) => [panel, this.entries[i]]))
    const reset = panels.some((panel) => this.firstSizes.has(panel) && this.firstSizes.get(panel) !== panel.getAttribute(SIZE))
    this.panels = panels
    this.#remember()

    // The value of the client is for the panels before this change.
    const mine = this.sizesValue !== "" && this.sizesValue === this.written
    if (mine && reset) this.#write(null)
    else if (mine && !same) this.#write(this.#defaults((panel) => kept.get(panel)))
    else if (!mine) this.written = this.sizesValue

    if (this.drag && !(same && !reset && this.handleTargets.includes(this.drag.handle))) this.#stop()

    this.#render()
  }

  // Whether the panels that the controller knows are `panels`.
  #hasPanels(panels) {
    return panels.length === this.panels.length && panels.every((panel, i) => panel === this.panels[i])
  }

  #remember() {
    for (const panel of this.panels) this.firstSizes.set(panel, panel.getAttribute(SIZE))
  }

  #write(entries) {
    this.written = entries === null ? "" : JSON.stringify(entries)
    this.sizesValue = this.written
  }

  // The entries of the `sizes` value, or the first sizes.
  #read() {
    let entries = null

    try {
      entries = JSON.parse(this.sizesValue)
    } catch {
      // An empty value: the first sizes.
    }

    const valid = Array.isArray(entries) && entries.length === this.panels.length && entries.every((entry, i) => isEntry(entry, this.panels[i]))

    return valid ? entries : this.#defaults()
  }

  // The first entry of each panel, or the entry of `given(panel)`. The panels with no size share the
  // rest of the group. With no rest, they get the size of a mean panel.
  #defaults(given = () => undefined) {
    const total = this.#total
    const entries = this.panels.map((panel) => given(panel) ?? this.#firstEntry(panel))
    const open = entries.filter((entry) => entry === null).length
    const used = entries.map((entry, i) => this.#percentOf(entry, this.panels[i], total))
    const rest = 100 - sum(used)
    const share = rest > 0 ? rest / open : sum(used) / Math.max(1, entries.length - open)

    return entries.map((entry) => entry ?? round(share))
  }

  // The entry of the first size of the panel, in its limits, or null.
  #firstEntry(panel) {
    const size = parse(panel.getAttribute(SIZE))
    if (size === null) return null

    const collapsed = parse(panel.getAttribute(COLLAPSED))
    if (collapsed && collapsed.value === size.value && (collapsed.unit === size.unit || size.value === 0)) return IS_COLLAPSED

    const total = this.#total
    if (size.unit === "%" && total === 0) return size.value

    const limit = (name) => (parse(panel.getAttribute(name)) === null ? null : this.#pixels(panel.getAttribute(name), panel))
    const pixels = Math.max(limit(MIN) ?? 0, Math.min(limit(MAX) ?? Infinity, this.#pixels(panel.getAttribute(SIZE), panel)))

    return size.unit === "%" ? round((pixels / total) * 100) : `${round(pixels)}px`
  }

  #percentOf(entry, panel, total) {
    if (entry === null || (total === 0 && typeof entry !== "number")) return 0
    if (typeof entry === "number") return entry

    return ((entry === IS_COLLAPSED ? this.#collapsedSizeOf(panel) : parseFloat(entry)) / total) * 100
  }

  // The entry of a panel for a size in px. A panel whose first size is a length keeps a length.
  #entryOf(panel, model, total) {
    if (isCollapsed(model)) return IS_COLLAPSED

    const first = parse(panel.getAttribute(SIZE))
    const collapsed = parse(panel.getAttribute(COLLAPSED))
    const isLength = first !== null && first.unit !== "%" && !(collapsed && first.value === 0)

    return isLength ? `${round(model.size)}px` : round((model.size / total) * 100)
  }

  #render() {
    this.entries = this.#read()
    this.#renderPanels()
    this.#renderHandles()
  }

  // The panels with a percent share the space that the others leave. The padding and the border of a
  // panel are not in this share: the CSS adds them to it.
  #renderPanels() {
    const total = this.#total
    const shares = this.entries.map((entry) => (typeof entry === "number" ? entry : 0))
    const others = this.entries.map((entry, i) => (typeof entry === "number" ? 0 : this.#percentOf(entry, this.panels[i], total)))
    const space = (total * Math.max(0, 100 - sum(others))) / 100
    const fill = sum(shares) > 0

    this.panels.forEach((panel, i) => {
      const entry = this.entries[i]
      const collapsed = entry === IS_COLLAPSED
      let flex

      if (typeof entry === "number") {
        const share = fill ? entry / sum(shares) : 0
        flex = `${total > 0 ? round(Math.max(0, share * space - this.#frameOf(panel))) : entry} 1 0px`
      } else {
        flex = collapsed ? `0 0 ${this.#limitOf(panel, COLLAPSED)}` : `${fill ? 0 : 1} 1 ${entry}`
      }

      const side = this.#vertical ? "height" : "width"
      setStyle(panel, "flex", flex)
      setStyle(panel, `min-${side}`, collapsed ? "0px" : (this.#limitOf(panel, MIN) ?? "0px"))
      setStyle(panel, `max-${side}`, collapsed ? "" : (this.#limitOf(panel, MAX) ?? ""))
      panel.toggleAttribute("data-collapsed", collapsed)
    })
  }

  // The CSS of a size of the attributes, or null. A percent of the CSS is a percent of the group with
  // its handles, and it needs a group with a height: a percent of the panels is a size in px.
  #limitOf(panel, name) {
    const size = parse(panel.getAttribute(name))
    if (size === null) return null

    return size.unit === "%" && this.#total > 0 ? `${round((size.value / 100) * this.#total)}px` : `${size.value}${size.unit}`
  }

  #renderHandles() {
    const models = this.#measure()
    const total = spaceOf(models)
    this.element.toggleAttribute("data-dragging", this.drag != null)

    for (const handle of this.handleTargets) {
      const index = this.#indexOf(handle)
      const disabled = handle.getAttribute("aria-disabled") === "true"

      if (!handle.hasAttribute("role")) handle.setAttribute("role", "separator")
      if (!handle.hasAttribute("tabindex") && !disabled) handle.setAttribute("tabindex", "0")

      // The line is across the direction of the panels.
      set(handle, "aria-orientation", this.#vertical ? "horizontal" : "vertical")
      handle.toggleAttribute("data-dragging", this.drag?.handle === handle)
      handle.style.touchAction = "none"
      linkWhile(handle, "aria-controls", "ariaControlsElements", this.panels[index], index >= 0)
      if (total === 0 || index < 0 || index >= models.length - 1) continue

      const { min, max } = panelLimits(models, index)
      set(handle, "aria-valuenow", String(Math.round((models[index].size / total) * 100)))
      set(handle, "aria-valuemin", String(Math.round((min / total) * 100)))
      set(handle, "aria-valuemax", String(Math.round((max / total) * 100)))
    }
  }

  // The sizes and the limits of the panels in px (see phem_panels.js). The CSS can give a panel a size
  // out of its limits, in a group that is too small or too large for them.
  #measure() {
    return this.panels.map((panel, i) => {
      const size = this.#sizeOf(panel)
      const limit = (name, none) => (parse(panel.getAttribute(name)) === null ? none : this.#pixels(panel.getAttribute(name), panel))
      const min = Math.max(limit(MIN, 0), this.#frameOf(panel))
      const collapsed = this.#collapsedSizeOf(panel)
      const model = { size, min, max: Math.max(limit(MAX, Infinity), size), collapsed }

      return this.entries[i] === IS_COLLAPSED ? model : { ...model, min: Math.min(min, size), collapsed: collapsed === null ? null : Math.min(collapsed, size) }
    })
  }

  // The size of the panel when it is collapsed, in px, or null. The CSS makes no panel smaller than its
  // padding.
  #collapsedSizeOf(panel) {
    const text = panel.getAttribute(COLLAPSED)

    return parse(text) === null ? null : Math.max(this.#pixels(text, panel), this.#frameOf(panel))
  }

  #percents() {
    const sizes = this.panels.map((panel) => this.#sizeOf(panel))
    const total = sum(sizes)

    return sizes.map((size) => (total > 0 ? Math.round((size / total) * 10000) / 100 : 0))
  }

  // The handle of the point, when it can move: it has a panel on each side.
  #handleAt(target) {
    const handle = this.handleTargets.find((el) => el.contains(target))
    if (!handle || handle.getAttribute("aria-disabled") === "true") return null

    const index = this.#indexOf(handle)

    return index >= 0 && index < this.panels.length - 1 ? handle : null
  }

  // The index of the panel before the handle, or -1.
  #indexOf(handle) {
    return this.panels.findLastIndex((panel) => (panel.compareDocumentPosition(handle) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0)
  }

  // The place of the pointer on the axis of the panels, in px from their start.
  #point(event) {
    if (this.#vertical) return event.clientY

    return this.#rtl ? -event.clientX : event.clientX
  }

  // The space of the panels in px: the group, less its handles and its gaps.
  get #total() {
    const style = getComputedStyle(this.element)
    const gap = parseFloat(this.#vertical ? style.rowGap : style.columnGap) || 0
    const handles = sum(this.handleTargets.map((handle) => this.#sizeOf(handle)))

    return Math.max(0, this.#sizeOf(this.element) - this.#frameOf(this.element) - handles - gap * (this.panels.length + this.handleTargets.length - 1))
  }

  #sizeOf(el) {
    const box = el.getBoundingClientRect()

    return this.#vertical ? box.height : box.width
  }

  #frameOf(el) {
    const style = getComputedStyle(el)
    const sides = this.#vertical ? ["Top", "Bottom"] : ["Left", "Right"]

    return sides.reduce((frame, side) => frame + (parseFloat(style[`padding${side}`]) || 0) + (parseFloat(style[`border${side}Width`]) || 0), 0)
  }

  // A size of the attributes in px.
  #pixels(text, panel) {
    const { value, unit } = parse(text) ?? { value: 0, unit: "px" }

    switch (unit) {
      case "%":
        return (value / 100) * this.#total
      case "rem":
        return value * parseFloat(getComputedStyle(document.documentElement).fontSize)
      case "em":
        return value * parseFloat(getComputedStyle(panel).fontSize)
      case "vw":
        return (value / 100) * window.innerWidth
      case "vh":
        return (value / 100) * window.innerHeight
      default:
        return value
    }
  }

  get #vertical() {
    return this.orientationValue === "vertical"
  }

  get #rtl() {
    return !this.#vertical && getComputedStyle(this.element).direction === "rtl"
  }

  // The sizes of the cookie, by the `id` of the panels.
  #stored() {
    if (!this.cookieValue) return {}

    const prefix = `${this.cookieValue}=`
    const value = document.cookie.split("; ").find((pair) => pair.startsWith(prefix))?.slice(prefix.length)

    try {
      const sizes = JSON.parse(decodeURIComponent(value ?? ""))

      return sizes !== null && typeof sizes === "object" ? sizes : {}
    } catch {
      return {}
    }
  }

  // A panel that is not in the page now keeps its size in the cookie.
  #store() {
    if (!this.cookieValue) return

    const sizes = this.#stored()
    this.panels.forEach((panel, i) => {
      if (realId(panel)) sizes[realId(panel)] = this.entries[i]
    })

    document.cookie = `${this.cookieValue}=${encodeURIComponent(JSON.stringify(sizes))}; path=/; max-age=${MAX_AGE}; samesite=lax`
  }

  #owns(el, name) {
    if (name === "data-dragging") return el === this.element || this.handleTargets.includes(el)
    if (name === "data-collapsed") return this.panelTargets.includes(el)

    return ["aria-valuenow", "aria-valuemin", "aria-valuemax"].includes(name) && this.handleTargets.includes(el)
  }
}

function set(el, name, value) {
  if (el.getAttribute(name) !== value) el.setAttribute(name, value)
}

function setStyle(el, name, value) {
  if (el.style.getPropertyValue(name) !== value) el.style.setProperty(name, value)
}

// The number and the unit of a size (`25%`, `240px`), or null for another text.
function parse(text) {
  const match = /^\s*(\d*\.?\d+)\s*(%|px|rem|em|vw|vh)?\s*$/.exec(text ?? "")

  return match ? { value: Number(match[1]), unit: match[2] ?? "%" } : null
}

// Whether a value of the page or of the cookie is an entry for the panel.
function isEntry(entry, panel) {
  if (typeof entry === "number") return Number.isFinite(entry) && entry >= 0
  if (entry === IS_COLLAPSED) return parse(panel.getAttribute(COLLAPSED)) !== null

  return typeof entry === "string" && /^\d+(\.\d+)?px$/.test(entry)
}

function round(value) {
  return Math.round(value * 1000) / 1000
}

function sum(values) {
  return values.reduce((total, value) => total + value, 0)
}

function spaceOf(models) {
  return sum(models.map((model) => model.size))
}
