import { Controller } from "@hotwired/stimulus"
import { ClientState } from "./phem_client_state.js"
import { atEnd, keyOf, position, restore } from "./phem_scroll.js"

// A part of a pixel does not count as content out of the view.
const EDGE = 2

// The time (ms) after the last scroll before the scroll stops, in a browser with no `scrollend`
// event.
const SCROLL_STOP = 100

// The events that the browser sends with no action of the user (see phem_event_types.js).
const BROWSER_EVENTS = new Set(["load", "poll", "visible"])

// The attributes of the overflow state, as in phem-scroll-area.
const OVERFLOW_ATTRIBUTES = new Set(["data-overflow-y-start", "data-overflow-y-end"])

// The `phem-message-scroller` controller: the scroll of a conversation. It follows the new messages
// while the user is at the end, and never moves a user who reads an old message.
//
//     <div data-controller="phem-message-scroller">
//         <div data-phem-message-scroller-target="viewport" tabindex="0" role="region" aria-label="Messages">
//             <div data-phem-message-scroller-target="content" role="log">
//                 <div id="message-1" data-phem-message-scroller-target="item" data-phem-message-scroller-anchor>…</div>
//                 <div id="message-2" data-phem-message-scroller-target="item">…</div>
//             </div>
//         </div>
//         <button data-phem-message-scroller-target="end" inert>Scroll to the end</button>
//     </div>
//
// The `viewport` scrolls the `content`, and each message is an `item`. The controller finds a message
// again by the `id` or the `key` of its item, or of an element around it, so a render can replace it.
//
// - At the end of the messages, the viewport stays at the end when a message comes or grows (the
//   `autoScroll` value). A new last message that is taller than the viewport shows from its start.
//   A scroll up stops it, and so does a selection of text. A scroll to the end starts it again.
// - In another place, the element at the top of the viewport stays at its place: when older messages
//   come before it, when an image loads, when the viewport gets another size.
// - An item with `data-phem-message-scroller-anchor` starts a turn, for example the question of the
//   user. A new one goes to the top of the viewport, with its `scroll-margin-top` above it, and the
//   answer grows below it. The content gets the `min-height` that this needs. A user who reads an old
//   message moves only for an event of their own, not for a push or a poll.
//
// The `defaultScrollPosition` value is the first position: `end` (the default), `start`, or
// `last-anchor`, the start of the last turn. The message of the hash of the URL comes first.
//
// A viewport with `flex-direction: column-reverse` opens at its end before the scripts run. The
// controller sets `column`: a scroll position from the start stays the same when the end grows. It also
// turns off the scroll anchoring and the smooth scroll of the browser: they would move the viewport too.
//
// A click on the `start` or on the `end` part scrolls there. The part has `data-visible` while there
// are messages on that side, and is `inert` when there are none. The controller element and the
// viewport have `data-overflow-y-start` and `data-overflow-y-end`, as in phem-scroll-area. A change
// of one of them dispatches `phem-message-scroller:change`: { atStart, atEnd }.
export default class PhemMessageScrollerController extends Controller {
  static targets = ["viewport", "content", "item", "start", "end"]
  static values = {
    autoScroll: { type: Boolean, default: true },
    defaultScrollPosition: { type: String, default: "end" },
  }

  // The items of the last update (see identityOf()), and the end of the last one in the content.
  #items = new Set()
  #extent = 0

  // The scroll position of the last update or scroll: the top, the highest top, whether the user is
  // at the end, the element at the top of the viewport, and the place of each item in view.
  #top = 0
  #max = 0
  #atEnd = false
  #view = null
  #places = new Map()

  // The item that starts the last turn: {el, name}. A render can replace its element.
  #turn = null

  // A smooth scroll to the end runs.
  #moving = false
  #stopping = null

  // The events of the user that wait for their answer.
  #events = new Set()
  #pending = false
  #state = ""

  connect() {
    this.state = new ClientState(this, {
      owns: (el, name) => this.#owns(el, name),
      morphed: () => this.update(),
    })
    this.state.connect()

    this.listening = new AbortController()
    const options = { signal: this.listening.signal }
    const passive = { ...options, passive: true }
    this.element.addEventListener("click", this.onClick, options)
    this.element.addEventListener("scroll", this.onScroll, { ...passive, capture: true })
    this.element.addEventListener("scrollend", this.onScrollEnd, { ...passive, capture: true })
    this.element.addEventListener("wheel", this.onInput, passive)
    this.element.addEventListener("touchstart", this.onInput, passive)
    document.addEventListener("phem:queue", this.onQueue, options)
    document.addEventListener("phem:drop", this.onDone, options)
    document.addEventListener("phem:done", this.onDone, options)

    // The items and the viewport, not the content: its size comes from them, and a change of its
    // `min-height` in the callback would be a loop.
    if (typeof ResizeObserver === "function") {
      this.resizing = new ResizeObserver(() => this.update())
      for (const el of [...this.viewportTargets, ...this.itemTargets]) this.resizing.observe(el, { box: "border-box" })
    }

    this.#items.clear()
    this.#turn = null
    this.update()
  }

  disconnect() {
    this.state.disconnect()
    this.listening.abort()
    this.listening = null
    this.resizing?.disconnect()
    clearTimeout(this.#stopping)
    this.#moving = false
    this.#events.clear()
    this.#state = ""
  }

  viewportTargetConnected(el) {
    this.#connected(el)
  }

  itemTargetConnected(el) {
    this.#connected(el)
  }

  viewportTargetDisconnected(el) {
    this.#disconnected(el)
  }

  itemTargetDisconnected(el) {
    this.#disconnected(el)
  }

  startTargetConnected() {
    if (this.listening) this.#later()
  }

  endTargetConnected() {
    if (this.listening) this.#later()
  }

  scrollToStart() {
    if (!this.hasViewportTarget) return

    this.#moving = false
    this.viewportTarget.scrollTo({ top: 0, behavior: scrollBehavior() })
  }

  // The user is at the end from now on, so a message that comes during the scroll does not stop it.
  scrollToEnd() {
    if (!this.hasViewportTarget) return

    this.#atEnd = true
    this.#moving = !atEnd(this.viewportTarget)
    if (!this.#moving) return

    this.viewportTarget.scrollTo({ top: maxOf(this.viewportTarget), behavior: scrollBehavior() })
    if (!("onscrollend" in window)) this.#stopLater()
  }

  onClick = (event) => {
    if (event.defaultPrevented) return

    if (this.startTargets.some((el) => el.contains(event.target))) this.scrollToStart()
    if (this.endTargets.some((el) => el.contains(event.target))) this.scrollToEnd()
  }

  // The controller knows the positions that it sets: another one is a scroll of the user. The first
  // move up counts, also one of less than a pixel, or a growing message holds the user at the end.
  onScroll = (event) => {
    const viewport = this.#viewport
    if (event.target !== viewport || this.#items.size === 0) return

    // iOS scrolls past the end and back.
    const top = Math.min(viewport.scrollTop, maxOf(viewport))
    if (top < this.#top) {
      this.#atEnd = false
      this.#moving = false
    } else if (top > this.#top && top >= this.#max - EDGE) {
      // The highest top of the last update: a message can grow in the same frame.
      this.#atEnd = true
    }

    this.#top = top
    this.#look()
    this.#render()
    if (!("onscrollend" in window)) this.#stopLater()
  }

  onScrollEnd = (event) => {
    if (event.target === this.#viewport) this.#stop()
  }

  // The user takes the scroll during a smooth scroll to the end.
  onInput = (event) => {
    if (!this.#moving || !this.#viewport?.contains(event.target)) return

    this.#moving = false
    this.#atEnd = false
  }

  onQueue = (event) => {
    if (!BROWSER_EVENTS.has(event.detail.type)) this.#events.add(event.detail.id)
  }

  onDone = (event) => {
    for (const id of event.detail.ids ?? []) this.#events.delete(id)
  }

  // The messages or the sizes changed: sets the scroll position before the browser paints.
  update() {
    this.#pending = false
    // A viewport that does not show keeps its state (a closed tab or dialog).
    const viewport = this.#viewport
    if (!viewport || !this.hasContentTarget || viewport.clientHeight === 0) return

    setStyle(viewport, "flex-direction", "column")
    setStyle(viewport, "overflow-anchor", "none")
    setStyle(viewport, "scroll-behavior", "auto")

    const items = this.#shown()
    const known = this.#items
    const names = items.map((el) => this.#identityOf(el))
    if (this.#turn && !this.#turn.el?.isConnected) this.#turn.el = items[names.indexOf(this.#turn.name)] ?? null

    if (items.length > 0) {
      // With no message of the last update, it is another conversation.
      if (!names.some((name) => known.has(name))) this.#open(items)
      else this.#change(items, names)
    }

    this.#items = new Set(names)
    this.#extent = this.#extentOf(items)
    this.#remember(items, names)
    this.#render()
  }

  #open(items) {
    const viewport = this.#viewport
    this.#turn = null
    this.#makeSpace()

    const target = this.#hashTarget()
    const anchor = items.findLast(isAnchor)
    if (target) this.#show(target)
    else if (this.defaultScrollPositionValue === "start") viewport.scrollTop = 0
    else if (this.defaultScrollPositionValue === "last-anchor" && anchor) this.#show(anchor)
    else viewport.scrollTop = maxOf(viewport)

    this.#atEnd = atEnd(viewport)
  }

  #change(items, names) {
    const viewport = this.#viewport
    const known = this.#items
    const last = items.at(-1)
    const growth = this.#extentOf(items) - this.#extent

    // An item can take the place of another one, for example the final render of a streamed answer:
    // the content does not grow, and nothing moves.
    const anchor = newTurn(items, names, known)
    const isTurn = anchor !== null && growth > anchor.offsetHeight / 2
    if (anchor) this.#turn = isTurn || this.#turn ? { el: anchor, name: names[items.indexOf(anchor)] } : null
    this.#makeSpace()

    if (isTurn && (this.#atEnd || this.#events.size > 0)) {
      this.#moving = false
      this.#show(anchor)
      this.#atEnd = atEnd(viewport)
      return
    }

    // The smooth scroll to the end continues, and its stop sets the last pixels.
    if (this.#moving) return

    if (!this.#atEnd || !this.autoScrollValue || this.#selecting()) {
      this.#keepPlace(items, names)
      this.#atEnd = this.#atEnd && atEnd(viewport)
      return
    }

    const isTall = !known.has(names.at(-1)) && last.offsetHeight > viewport.clientHeight && growth > viewport.clientHeight
    if (isTall) this.#show(last)
    else viewport.scrollTop = maxOf(viewport)

    this.#atEnd = atEnd(viewport)
  }

  // The element at the top of the viewport stays at its place. When older messages come after it (it is
  // the button that loads them), or when it goes away, the first message below them stays.
  #keepPlace(items, names) {
    const older = lastOlder(names, this.#items)
    if (older < 0 && this.#view && restore(this.#view)) return

    const index = names.findIndex((name, at) => at > older && this.#places.has(name))
    if (index >= 0) this.#viewport.scrollTop += this.#placeOf(items[index]) - this.#places.get(names[index])
    else if (this.#view) restore(this.#view)
  }

  // The distance from the top of the viewport to the item.
  #placeOf(item) {
    return item.getBoundingClientRect().top - this.#viewport.getBoundingClientRect().top
  }

  // Scrolls to the start of an element, with its `scroll-margin-top` and the `scroll-padding-top` of
  // the viewport, as a link to it does.
  #show(el) {
    this.#viewport.scrollTop = this.#topOf(el)
  }

  #topOf(el) {
    const viewport = this.#viewport
    const top = el.getBoundingClientRect().top - viewport.getBoundingClientRect().top - viewport.clientTop + viewport.scrollTop
    const margin = parseFloat(getComputedStyle(el).scrollMarginTop) || 0
    const padding = parseFloat(getComputedStyle(viewport).scrollPaddingTop) || 0

    return Math.max(0, top - margin - padding)
  }

  // The `min-height` of the content with which the last turn can be at the top of the viewport. The
  // turn is then at the end of the scroll, and the answer grows in the free space.
  #makeSpace() {
    const viewport = this.#viewport
    const content = this.contentTarget
    const turn = this.#turn?.el
    if (!turn) {
      setStyle(content, "min-height", "")
      return
    }

    const start = content.getBoundingClientRect().top - viewport.getBoundingClientRect().top - viewport.clientTop + viewport.scrollTop
    const after = parseFloat(getComputedStyle(viewport).paddingBottom) || 0
    setStyle(content, "box-sizing", "border-box")
    setStyle(content, "min-height", `${Math.ceil(this.#topOf(turn) + viewport.clientHeight - start - after)}px`)
  }

  #remember(items, names) {
    const viewport = this.#viewport
    this.#top = Math.min(viewport.scrollTop, maxOf(viewport))
    this.#max = maxOf(viewport)
    this.#look(items, names)
  }

  // What is in view now.
  #look(items = this.#shown(), names = items.map((el) => this.#identityOf(el))) {
    const viewport = this.#viewport
    const { top, bottom } = viewport.getBoundingClientRect()
    this.#view = position(viewport)
    this.#places.clear()

    items.forEach((item, index) => {
      const box = item.getBoundingClientRect()
      if (box.bottom > top && box.top < bottom) this.#places.set(names[index], box.top - top)
    })
  }

  // An item with no box, for example an empty one with `display: none`, is not a message yet.
  #shown() {
    return this.itemTargets.filter((el) => el.offsetHeight > 0)
  }

  #render() {
    const viewport = this.#viewport
    const last = this.#shown().at(-1)
    const box = viewport.getBoundingClientRect()
    // The free space below the last message is not content.
    const isBelow = last !== undefined && last.getBoundingClientRect().bottom > box.top + viewport.clientTop + viewport.clientHeight + EDGE
    const isAbove = viewport.scrollTop > EDGE

    for (const el of [this.element, viewport]) {
      el.toggleAttribute("data-overflow-y-start", isAbove)
      el.toggleAttribute("data-overflow-y-end", isBelow)
    }

    for (const el of this.startTargets) this.#showButton(el, isAbove)
    for (const el of this.endTargets) this.#showButton(el, isBelow)

    const state = `${isAbove} ${isBelow}`
    if (state === this.#state) return

    this.#state = state
    this.dispatch("change", { detail: { atStart: !isAbove, atEnd: !isBelow } })
  }

  #showButton(el, visible) {
    // An inert button loses the focus: the messages get it, so the keyboard can scroll them.
    if (!visible && el.contains(document.activeElement)) this.#viewport.focus({ preventScroll: true })

    el.toggleAttribute("data-visible", visible)
    el.toggleAttribute("inert", !visible)
  }

  #stopLater() {
    clearTimeout(this.#stopping)
    this.#stopping = setTimeout(() => this.#stop(), SCROLL_STOP)
  }

  // The scroll stopped. A message can grow during a smooth scroll to the end.
  #stop() {
    const viewport = this.#viewport
    if (!viewport || !this.listening) return

    if (this.#moving) viewport.scrollTop = maxOf(viewport)
    this.#moving = false
    this.#atEnd ||= atEnd(viewport)
    this.#remember()
    this.#render()
  }

  #connected(el) {
    if (!this.listening) return

    this.resizing?.observe(el, { box: "border-box" })
    this.#later()
  }

  #disconnected(el) {
    if (!this.listening) return

    this.resizing?.unobserve(el)
    this.#later()
  }

  // One update for all the items of a render, before the next scroll event.
  #later() {
    if (this.#pending) return

    this.#pending = true
    queueMicrotask(() => {
      if (this.#pending && this.listening) this.update()
      this.#pending = false
    })
  }

  #selecting() {
    const selection = document.getSelection()

    return selection !== null && !selection.isCollapsed && selection.rangeCount > 0 && selection.getRangeAt(0).intersectsNode(this.contentTarget)
  }

  // The message of the hash of the URL, or an element in it.
  #hashTarget() {
    const id = decode(window.location.hash.slice(1))
    const el = id === "" ? null : document.getElementById(id)

    return el && el !== this.contentTarget && this.contentTarget.contains(el) ? el : null
  }

  // The distance from the start of the content to the end of the last item.
  #extentOf(items) {
    return items.length === 0 ? 0 : items.at(-1).getBoundingClientRect().bottom - this.contentTarget.getBoundingClientRect().top
  }

  // The key or the id of an item, or of the closest element around it (a row of a feed). An item with
  // none is its element.
  #identityOf(item) {
    for (let el = item; el && el !== this.contentTarget; el = el.parentElement) {
      const key = keyOf(el)
      if (key) return `${key.name}:${key.value}`
    }

    return item
  }

  #owns(el, name) {
    if (OVERFLOW_ATTRIBUTES.has(name)) return el === this.element || el === this.#viewport
    if (name === "style") return el === this.#viewport || this.contentTargets.includes(el)
    if (name === "inert" || name === "data-visible") return this.startTargets.includes(el) || this.endTargets.includes(el)

    return false
  }

  get #viewport() {
    return this.hasViewportTarget ? this.viewportTarget : null
  }
}

const isAnchor = (el) => el.hasAttribute("data-phem-message-scroller-anchor")

const maxOf = (el) => Math.max(0, el.scrollHeight - el.clientHeight)

const scrollBehavior = () => (window.matchMedia?.("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth")

// The last new anchor that comes after the known messages, or null.
function newTurn(items, names, known) {
  const index = items.findLastIndex(isAnchor)
  if (index < 0 || known.has(names[index])) return null

  return isOlder(index, names, known) ? null : items[index]
}

// The index of the last new item that is an older message, or -1.
function lastOlder(names, known) {
  return names.findLastIndex((name, index) => !known.has(name) && isOlder(index, names, known))
}

// Whether a new item comes before the known messages. A row can stay before the older messages (the
// button that loads them), and a row can stay after a new message (someone who types): an older message
// has more known items after it than before it, or the same number.
function isOlder(index, names, known) {
  const before = names.slice(0, index).filter((name) => known.has(name)).length
  const after = names.slice(index).filter((name) => known.has(name)).length

  return after >= before
}

// A hash with a `%` that is not an escape is the id as it is.
function decode(hash) {
  try {
    return decodeURIComponent(hash)
  } catch {
    return hash
  }
}

function setStyle(el, name, value) {
  if (el.style.getPropertyValue(name) !== value) el.style.setProperty(name, value)
}
