// The events that wait for their debounce or their throttle (`phem:debounce`, `phem:throttle`).

import { notify } from "./phem_components.js"

export class EventTiming {
  #root
  #debounce
  // element => (handler attribute => {send, timer}): the events that wait
  #pending = new Map()
  // element => (handler attribute => the time of the last event that the throttle let go)
  #sentAt = new WeakMap()
  // The id of the last DOM event that makes an event (see schedule())
  #lastId = 0

  // `debounce()` gives the ms of the debounce of a text field with none of its own.
  constructor(root, debounce) {
    this.#root = root
    this.#debounce = debounce
  }

  // Forgets the events of an earlier start of the page.
  start() {
    this.#lastId = 0
    this.#pending = new Map()
    this.#sentAt = new WeakMap()
  }

  // Drops the events that wait.
  stop() {
    for (const pending of this.#pending.values()) pending.forEach(({ timer }) => clearTimeout(timer))
    this.#pending.clear()
  }

  // Sends an event after its wait (debounce or throttle), or at once. The DOM event gets an id:
  // `phem:queue` gives it in the dispatch of the DOM event, so a Stimulus action of the element
  // knows its event. A held event gets it later, when `detail.resume()` of `phem:before-queue`
  // sends it (see AskedEvents). `send(ids)` gets the ids of the DOM events that the event carries:
  // more than one when the DOM event replaced or joined an event that waits.
  schedule(el, attr, handler, type, send) {
    const id = ++this.#lastId
    const wait = this.#waitOf(el, type)
    notify(this.#root, el, handler, "queue", { id, type })

    if (wait) {
      this.#defer(el, attr, wait, id, send, handler)
    } else {
      // The waiting events first, so the server gets all the input before this event.
      this.flush()
      send(new Set([id]))
    }
  }

  // The wait of an event: {debounce: ms or "blur"}, {throttle: ms}, or null to send it at once.
  #waitOf(el, type) {
    if (type === "submit" || type === "focusout") return null

    const { phemDebounce: debounce, phemThrottle: throttle } = el.dataset
    if (throttle !== undefined) {
      const ms = Number(throttle)
      return ms > 0 ? { throttle: ms } : null
    }

    // An event that the browser makes itself has no blur: it goes at once.
    if (debounce === "blur") return type === "visible" || type === "poll" ? null : { debounce }
    if (debounce !== undefined) {
      const ms = Number(debounce)
      return ms > 0 ? { debounce: ms } : null
    }

    // An `input` event comes from a text input (see handlerElement() in phem_handlers.js).
    return type === "input" && this.#debounce() > 0 ? { debounce: this.#debounce() } : null
  }

  // Makes an event wait for its debounce or its throttle. A new event of the same handler and
  // element replaces the event that waits, and the event carries the ids of both DOM events.
  #defer(el, attr, wait, id, send, handler) {
    const pending = this.#pending.get(el) ?? new Map()
    this.#pending.set(el, pending)
    const entry = pending.get(attr)

    if (wait.throttle) {
      if (entry) {
        // Keep the time of the throttle: send the newest event then.
        entry.send = send
        entry.ids.add(id)
        return
      }

      const left = (this.#sentAt.get(el)?.get(attr) ?? -Infinity) + wait.throttle - performance.now()
      pending.set(attr, { send, handler, ids: new Set([id]), timer: left > 0 ? setTimeout(() => this.#release(el, attr), left) : null })
      if (left <= 0) this.#release(el, attr)
      return
    }

    clearTimeout(entry?.timer)
    const timer = wait.debounce === "blur" ? null : setTimeout(() => this.#release(el, attr), wait.debounce)
    pending.set(attr, { send, handler, ids: (entry?.ids ?? new Set()).add(id), timer })
  }

  // Sends the waiting event of a handler of an element.
  #release(el, attr) {
    const pending = this.#pending.get(el)
    const entry = pending?.get(attr)
    if (!entry) return

    clearTimeout(entry.timer)
    pending.delete(attr)
    if (!pending.size) this.#pending.delete(el)

    // A morph or a push removed the element while its event waited: the fiber id of a component
    // comes from its index, so the handler can belong to another component now (see AskedEvents).
    if (!el.isConnected || !this.#root.contains(el)) {
      notify(this.#root, el, entry.handler, "drop", { ids: [...entry.ids] })
      return
    }

    const sent = this.#sentAt.get(el) ?? new Map()
    sent.set(attr, performance.now())
    this.#sentAt.set(el, sent)
    entry.send(entry.ids)
  }

  // Sends the waiting events of an element and of the elements around it (the form of a field), or
  // of all the elements, in the order they came.
  flush(target = null) {
    for (const [el, pending] of [...this.#pending]) {
      if (target === null || el.contains(target)) for (const attr of [...pending.keys()]) this.#release(el, attr)
    }
  }
}
