import { Controller } from "@hotwired/stimulus"
import { ClientState } from "./phem_client_state.js"
import { isComposing } from "./phem_keys.js"
import { nearestSnap, snapAfterDrag, snapPositions } from "./phem_snap.js"
import { changeSource } from "./phem_source.js"
import { onControl, swipe } from "./phem_swipe.js"
import { PausableTimers } from "./phem_timers.js"

// The time (ms) after the last scroll before a scroll to a snap is at its end, in a browser with
// no `scrollend` event.
const SCROLL_TIMEOUT = 500

// A scroll position at most this distance (px) from a snap is on the snap.
const ON_SNAP = 1

// The fields of a slide: an arrow key in one of them moves its caret.
const FIELDS = "input, textarea, select, [contenteditable]"

// The key of the timer of the autoplay.
const AUTOPLAY = "autoplay"

// The `phem-carousel` controller: slides in a native scroll container, with buttons, the arrow
// keys, a drag of the mouse and an autoplay. The scroll position and the selected snap stay after
// the morph of an event.
//
//     <div data-controller="phem-carousel" role="region" aria-roledescription="carousel">
//         <div data-phem-carousel-target="viewport">
//             <div>
//                 <div data-phem-carousel-target="item" role="group" aria-roledescription="slide">…</div>
//                 <div data-phem-carousel-target="item" role="group" aria-roledescription="slide">…</div>
//             </div>
//         </div>
//         <button type="button" data-phem-carousel-target="previous" aria-label="Previous slide">…</button>
//         <button type="button" data-phem-carousel-target="next" aria-label="Next slide">…</button>
//         Slide <span data-phem-carousel-target="current">1</span> of <span data-phem-carousel-target="count">2</span>
//     </div>
//
// The `viewport` target is the native scroll container. Its CSS gives the scroll and the snap
// (`overflow-x: auto`, `scroll-snap-type: x mandatory`, and `scroll-snap-align` on the items), so
// the touch, the trackpad and their momentum are native, and the carousel works before the
// controller starts. The controller adds what the browser does not have. An `item` target is a
// slide. A click on a `previous` or a `next` target goes to the snap before or after. The
// `current` target gets the number of the selected snap (from 1), and the `count` target the
// number of snaps.
//
// A snap is a scroll position where a slide stops. The controller computes the snaps from the
// boxes of the items (with their `scroll-margin`), the size of the viewport and the `align` value,
// as the browser does. The slides at the end that the viewport shows together are one snap: 5
// slides of a third of the viewport have 3 snaps.
//
// The values:
//
// - `index`: the selected snap (from 0). The controller sets it. A server render with a new value
//   scrolls to that snap; a morph with the same value keeps the snap of the user;
// - `orientation`: `horizontal` (the default) or `vertical`. It is the axis of the scroll and of
//   the arrow keys;
// - `align`: where a slide stops in the viewport: `start`, `center` (the default) or `end`. Use
//   the same `scroll-snap-align` on the items;
// - `loop`: "next" on the last snap goes to the first snap, and "previous" on the first snap to
//   the last. The scroll goes back through the slides: it is not an endless loop;
// - `autoplay`: the time (ms) between two slides. 0 (the default) is no autoplay.
//
// A `previous` or a `next` target that cannot move gets `aria-disabled="true"` and
// `data-disabled`: it keeps the focus. With `loop`, they move always, unless the carousel has one
// snap.
//
// ArrowLeft and ArrowRight go to the previous and the next snap of a horizontal carousel (the
// keys swap in a right-to-left page), ArrowUp and ArrowDown of a vertical one. A key with a
// modifier, and a key in a field of a slide, do nothing.
//
// A press of the mouse on the viewport and a move of 5 px start a drag: the viewport gets
// `data-dragging` and follows the pointer. Its CSS must turn the snap and the smooth scroll off
// for the drag (`[data-dragging] { scroll-snap-type: none; scroll-behavior: auto }`). The release
// scrolls to the nearest snap, or after a fast move to the next snap in its direction, and
// `data-dragging` goes at the end of that scroll. A press on a field, a button, a link or an
// element with `data-phem-swipe-ignore` starts no drag. A touch and a pen scroll natively.
//
// The CSS `scroll-behavior` of the viewport decides the animation of a scroll to a snap: use
// `scroll-behavior: smooth`, and `auto` for `prefers-reduced-motion: reduce`.
//
// The autoplay goes to the next snap each `autoplay` ms, and from the last snap to the first. It
// waits while the pointer is over the carousel, while the focus is in it, and while the page is
// hidden. It stops after an action of the user: a button, an arrow key, a drag or a scroll to
// another slide. It does not start with `prefers-reduced-motion: reduce`.
//
// The `phem-carousel:select` event tells a change of the selected snap: its detail has `index`,
// `count` (the number of snaps) and `source` (see phem_source.js). A script calls `previous()`,
// `next()` and `scrollTo(index)` on the controller.
export default class PhemCarouselController extends Controller {
  static targets = ["viewport", "item", "previous", "next", "current", "count"]
  static values = {
    index: { type: Number, default: 0 },
    orientation: { type: String, default: "horizontal" },
    align: { type: String, default: "center" },
    loop: { type: Boolean, default: false },
    autoplay: { type: Number, default: 0 },
  }

  connect() {
    this.snaps = [0]
    this.selected = null
    this.target = null
    this.ready = false
    this.dragging = false
    this.hovering = false
    this.focused = false
    this.playing = false
    this.frame = null
    this.timer = null
    this.source = null
    this.timers = new PausableTimers(() => this.#advance())

    this.state = new ClientState(this, {
      value: "index",
      owns: (el, name) => this.#owns(el, name),
      morphed: () => this.update(),
    })
    this.state.connect()

    this.listening = new AbortController()
    const options = { signal: this.listening.signal }
    const passive = { ...options, capture: true, passive: true }
    this.element.addEventListener("scroll", this.onScroll, passive)
    if ("onscrollend" in window) this.element.addEventListener("scrollend", this.onScrollEnd, passive)
    this.element.addEventListener("click", this.onClick, options)
    this.element.addEventListener("keydown", this.onKeydown, options)
    this.element.addEventListener("pointerdown", this.onPointerDown, options)
    this.element.addEventListener("dragstart", this.onDragStart, options)
    this.element.addEventListener("pointerenter", this.onPointerEnter, options)
    this.element.addEventListener("pointerleave", this.onPointerLeave, options)
    this.element.addEventListener("focusin", this.onFocusIn, options)
    this.element.addEventListener("focusout", this.onFocusOut, options)
    document.addEventListener("visibilitychange", this.onVisibilityChange, options)

    if (typeof ResizeObserver === "function") {
      this.resizing = new ResizeObserver(() => this.update())

      for (const el of [...this.viewportTargets, ...this.itemTargets]) this.resizing.observe(el)
    }

    this.update()
    this.#play()
  }

  disconnect() {
    this.state.disconnect()
    this.listening.abort()
    this.listening = null
    // A target that connects before the next `connect()` does not start this observer again.
    this.resizing?.disconnect()
    this.resizing = null
    this.stopDrag?.()
    this.stopDrag = null
    cancelAnimationFrame(this.frame)
    this.frame = null
    clearTimeout(this.timer)
    this.timer = null
    this.timers.clear()
  }

  viewportTargetConnected(el) {
    this.#observe(el)
  }

  // A morph that adds or removes a slide gives new snaps.
  itemTargetConnected(el) {
    this.#observe(el)
  }

  itemTargetDisconnected(el) {
    this.resizing?.unobserve(el)
    if (this.listening) this.update()
  }

  // A new server render, or a script, sets the snap.
  indexValueChanged(index) {
    if (!this.listening || !this.ready || index === this.selected) return

    this.scrollTo(index)
  }

  orientationValueChanged() {
    if (this.listening) this.update()
  }

  alignValueChanged() {
    if (this.listening) this.update()
  }

  loopValueChanged() {
    if (this.listening) this.update()
  }

  autoplayValueChanged() {
    if (this.listening) this.#play()
  }

  // Goes to the snap before the selected one. With `loop`, the first snap goes to the last.
  previous() {
    const index = this.#index
    if (index > 0) this.scrollTo(index - 1)
    else if (this.loopValue) this.scrollTo(this.snaps.length - 1)
  }

  // Goes to the snap after the selected one. With `loop`, the last snap goes to the first.
  next() {
    const index = this.#index
    if (index < this.snaps.length - 1) this.scrollTo(index + 1)
    else if (this.loopValue) this.scrollTo(0)
  }

  // Scrolls to a snap (from 0). The CSS `scroll-behavior` of the viewport decides the animation,
  // unless `instant` is true. `behavior` is the behavior of the scroll in place of the CSS.
  scrollTo(index, { instant = false, behavior = null } = {}) {
    const viewport = this.#viewport
    if (!viewport) return

    const to = clamp(Math.round(Number(index)) || 0, 0, this.snaps.length - 1)

    // A carousel with no size (in a closed popup) cannot scroll: its next layout goes to the snap.
    if (this.#size(viewport) <= 0) {
      this.#wait()
      if (this.indexValue !== to) this.indexValue = to

      return
    }

    const position = this.snaps[to]
    const moves = Math.abs(position - this.#position(viewport)) >= ON_SNAP
    const how = instant ? "instant" : behavior

    // A scroll that is not the release of a drag ends the drag at once.
    clearTimeout(this.timer)
    this.timer = null
    if (behavior === null && !this.dragging) viewport.removeAttribute("data-dragging")

    // The scroll events of the animation do not change the selection.
    this.target = moves && how !== "instant" ? to : null

    if (moves) {
      const vertical = this.#vertical
      const raw = !vertical && this.#rtl ? -position : position
      viewport.scrollTo({ [vertical ? "top" : "left"]: raw, ...(how ? { behavior: how } : {}) })
    }

    if (this.target !== null && !("onscrollend" in window)) this.#endLater()
    this.#render()
  }

  // The render waits for the next frame. A scroll with no target is a scroll of the user: the
  // nearest snap is the selected one.
  onScroll = (event) => {
    const viewport = this.#viewport
    if (event.target !== viewport) return

    this.source = changeSource()

    if (this.target !== null) {
      if (Math.abs(this.snaps[this.target] - this.#position(viewport)) < ON_SNAP) this.#arrive()
      else if (!("onscrollend" in window)) this.#endLater()
    }

    this.#schedule()
  }

  onScrollEnd = (event) => {
    if (event.target !== this.#viewport) return

    this.#arrive()
    this.#schedule()
  }

  onClick = (event) => {
    if (!this.#mine(event.target)) return

    const previous = this.previousTargets.some((el) => el.contains(event.target))
    const next = !previous && this.nextTargets.some((el) => el.contains(event.target))
    if (!previous && !next) return

    const button = (previous ? this.previousTargets : this.nextTargets).find((el) => el.contains(event.target))
    if (button.getAttribute("aria-disabled") === "true" || button.disabled) return

    this.#stop()
    if (previous) this.previous()
    else this.next()
  }

  // The arrow keys of the axis of the carousel.
  onKeydown = (event) => {
    if (event.defaultPrevented || isComposing(event) || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return
    if (!this.#mine(event.target) || event.target.closest?.(FIELDS)) return

    const vertical = this.#vertical
    const [back, forward] = vertical ? ["ArrowUp", "ArrowDown"] : this.#rtl ? ["ArrowRight", "ArrowLeft"] : ["ArrowLeft", "ArrowRight"]
    if (event.key !== back && event.key !== forward) return

    event.preventDefault()
    this.#stop()
    if (event.key === back) this.previous()
    else this.next()
  }

  // A press of the mouse on the viewport starts a drag. A touch and a pen scroll natively.
  onPointerDown = (event) => {
    const viewport = this.#viewport
    if (!viewport || event.pointerType !== "mouse" || event.button !== 0 || this.stopDrag) return
    if (!viewport.contains(event.target) || !this.#mine(event.target) || onControl(viewport, event.target)) return

    const vertical = this.#vertical
    const rtl = !vertical && this.#rtl
    const start = vertical ? viewport.scrollTop : viewport.scrollLeft
    const from = this.#index
    // The CSS of the viewport decides the animation of the release: `data-dragging` turns it off.
    const smooth = getComputedStyle(viewport).scrollBehavior === "smooth"

    this.stopDrag = swipe(event, vertical ? ["up", "down"] : ["left", "right"], {
      strict: true,
      end: () => (this.stopDrag = null),
      move: (movement) => {
        if (!this.dragging) {
          this.dragging = true
          this.#arrive()
          this.#stop()
          viewport.setAttribute("data-dragging", "")
        }

        if (vertical) viewport.scrollTop = start - movement.y
        else viewport.scrollLeft = start - movement.x
      },
      release: ({ direction, speed }) => {
        this.dragging = false

        // The scroll position grows with a move to the start of the axis.
        const grows = vertical ? "up" : rtl ? "right" : "left"
        const index = snapAfterDrag(this.snaps, this.#position(viewport), direction === grows ? speed : -speed, from)
        this.scrollTo(index, { behavior: smooth ? "smooth" : "instant" })
        if (this.target === null) viewport.removeAttribute("data-dragging")
      },
      cancel: () => {
        this.dragging = false
        this.scrollTo(nearestSnap(this.snaps, this.#position(viewport)), { instant: true })
        viewport.removeAttribute("data-dragging")
      },
    })
  }

  // The browser does not start its own drag of an image of a slide.
  onDragStart = (event) => {
    if (this.stopDrag) event.preventDefault()
  }

  onPointerEnter = () => {
    this.hovering = true
    this.#sync()
  }

  onPointerLeave = () => {
    this.hovering = false
    this.#sync()
  }

  onFocusIn = () => {
    this.focused = true
    this.#sync()
  }

  onFocusOut = (event) => {
    this.focused = this.element.contains(event.relatedTarget)
    this.#sync()
  }

  onVisibilityChange = () => this.#sync()

  // Computes the snaps from the layout, then renders the state. A carousel with no size (in a
  // closed popup) waits for its next layout.
  update() {
    const viewport = this.#viewport
    if (!viewport || !this.listening) return

    const snaps = this.#measure(viewport)
    if (snaps === null) {
      this.#wait()

      return
    }

    // The render of a scroll of the user waits for its frame: it keeps its source, and the new
    // sizes do not move the viewport back.
    const scrolling = this.frame !== null

    const changed = !same(snaps, this.snaps)
    this.snaps = snaps

    if (!this.ready) {
      // The first layout: the snap of the server render.
      this.ready = true
      this.scrollTo(this.indexValue, { instant: true })

      return
    }

    // New sizes keep the selected snap, also when the browser does not snap again.
    if (changed && !scrolling && this.target === null && !this.dragging && this.selected !== null) {
      this.scrollTo(this.selected, { instant: true })

      return
    }

    if (!scrolling) this.#render()
  }

  // The next layout is as the first one: it goes to the snap of the `index` value.
  #wait() {
    this.ready = false
    this.#arrive()
  }

  // The snaps, or null when the viewport has no size. All the reads come first.
  #measure(viewport) {
    const vertical = this.#vertical
    const rtl = !vertical && this.#rtl
    const view = this.#size(viewport)
    if (view <= 0) return null

    const total = vertical ? viewport.scrollHeight : viewport.scrollWidth
    const position = this.#position(viewport)
    const box = viewport.getBoundingClientRect()

    const items = this.itemTargets.map((el) => {
      const rect = el.getBoundingClientRect()
      const style = getComputedStyle(el)
      let start, size, before, after

      if (vertical) {
        start = rect.top - (box.top + viewport.clientTop) + position
        size = rect.height
        before = style.scrollMarginTop
        after = style.scrollMarginBottom
      } else if (rtl) {
        start = box.left + viewport.clientLeft + view - rect.right + position
        size = rect.width
        before = style.scrollMarginRight
        after = style.scrollMarginLeft
      } else {
        start = rect.left - (box.left + viewport.clientLeft) + position
        size = rect.width
        before = style.scrollMarginLeft
        after = style.scrollMarginRight
      }

      // The snap area: the border box with its `scroll-margin`.
      const marginStart = parseFloat(before) || 0
      const marginEnd = parseFloat(after) || 0

      return { start: start - marginStart, size: size + marginStart + marginEnd }
    })

    return snapPositions(items, view, total - view, this.alignValue)
  }

  // Renders the selected snap: the value, the buttons, the status parts and the event.
  #render(source = changeSource(), scrolled = false) {
    const viewport = this.#viewport
    if (!viewport || !this.ready) return

    const count = this.snaps.length
    const selected = this.target ?? nearestSnap(this.snaps, this.#position(viewport))
    const changed = this.selected !== null && selected !== this.selected
    this.selected = selected

    if (this.indexValue !== selected) this.indexValue = selected

    const loop = this.loopValue && count > 1
    for (const el of this.previousTargets) disable(el, !loop && selected <= 0)
    for (const el of this.nextTargets) disable(el, !loop && selected >= count - 1)
    for (const el of this.currentTargets) setText(el, String(selected + 1))
    for (const el of this.countTargets) setText(el, String(count))

    if (!changed) return

    // A scroll of the user to another slide stops the autoplay. A new snap after a change of the
    // sizes does not: the selected slide stays.
    if (scrolled && this.target === null) this.#stop()

    this.dispatch("select", { detail: { index: selected, count, source } })
  }

  // One render in the next frame, for all the scroll events of the frame.
  #schedule() {
    if (this.frame !== null) return

    this.frame = requestAnimationFrame(() => {
      this.frame = null
      if (this.listening) this.#render(this.source ?? changeSource(), true)
    })
  }

  // The end of a scroll to a snap. The drag that it ends is over.
  #arrive() {
    clearTimeout(this.timer)
    this.timer = null
    this.target = null

    if (!this.dragging) this.#viewport?.removeAttribute("data-dragging")
  }

  // With no `scrollend` event, a scroll to a snap ends 500 ms after its last scroll event.
  #endLater() {
    clearTimeout(this.timer)
    this.timer = setTimeout(() => {
      this.timer = null
      if (!this.listening) return

      this.#arrive()
      this.#schedule()
    }, SCROLL_TIMEOUT)
  }

  // Starts the autoplay again, with the full time.
  #play() {
    this.timers.clear()
    this.playing = this.autoplayValue > 0 && !reducedMotion()
    if (!this.playing) return

    this.timers.set(AUTOPLAY, this.autoplayValue)
    this.#sync()
  }

  // The time runs while nothing holds the carousel: the pointer, the focus, a hidden page.
  #sync() {
    if (!this.playing) return

    if (this.hovering || this.focused || document.hidden) this.timers.pause(AUTOPLAY)
    else this.timers.resume(AUTOPLAY)
  }

  // An action of the user stops the autoplay until the next connect.
  #stop() {
    this.playing = false
    this.timers.clear()
  }

  // The next snap of the autoplay. The last snap goes to the first, also with no `loop`.
  #advance() {
    if (!this.listening || !this.playing) return

    // A carousel with no size shows no slide: it keeps its snap.
    const index = this.#index
    if (this.ready && this.snaps.length > 1) this.scrollTo(index < this.snaps.length - 1 ? index + 1 : 0)

    this.timers.set(AUTOPLAY, this.autoplayValue)
    this.#sync()
  }

  #observe(el) {
    this.resizing?.observe(el)
    if (this.listening) this.update()
  }

  // The disabled state of the buttons, and the mark of a drag.
  #owns(el, name) {
    if (name === "aria-disabled" || name === "data-disabled") return this.previousTargets.includes(el) || this.nextTargets.includes(el)

    return name === "data-dragging" && this.viewportTargets.includes(el)
  }

  // Whether the element is in this carousel, and not in a carousel of a slide.
  #mine(target) {
    return target.closest?.(`[data-controller~="${this.identifier}"]`) === this.element
  }

  // The scroll position on the axis, from the start of the content: more than 0 in a
  // right-to-left page too.
  #position(viewport) {
    return this.#vertical ? viewport.scrollTop : Math.abs(viewport.scrollLeft)
  }

  // The size of the viewport on the axis: 0 when it has no layout.
  #size(viewport) {
    return this.#vertical ? viewport.clientHeight : viewport.clientWidth
  }

  // The snap that "previous" and "next" start from: the target of a scroll that runs, or the
  // selected snap.
  get #index() {
    return this.target ?? this.selected ?? 0
  }

  get #viewport() {
    return this.viewportTargets[0] ?? null
  }

  get #vertical() {
    return this.orientationValue === "vertical"
  }

  get #rtl() {
    return getComputedStyle(this.element).direction === "rtl"
  }
}

// A button that cannot move keeps the focus: `aria-disabled`, not `disabled`.
function disable(el, disabled) {
  if (disabled) {
    if (el.getAttribute("aria-disabled") !== "true") el.setAttribute("aria-disabled", "true")
    if (!el.hasAttribute("data-disabled")) el.setAttribute("data-disabled", "")

    return
  }

  if (el.hasAttribute("aria-disabled")) el.removeAttribute("aria-disabled")
  if (el.hasAttribute("data-disabled")) el.removeAttribute("data-disabled")
}

function setText(el, text) {
  if (el.textContent !== text) el.textContent = text
}

// Two lists of snaps with the same positions.
function same(a, b) {
  return a.length === b.length && a.every((position, i) => Math.abs(position - b[i]) < ON_SNAP)
}

function reducedMotion() {
  return globalThis.matchMedia?.("(prefers-reduced-motion: reduce)").matches === true
}

function clamp(value, min, max) {
  return Math.max(min, Math.min(value, max))
}
