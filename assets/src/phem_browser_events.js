// The events that the browser makes itself, with no DOM event: `visible` (onVisible) and `poll`
// (onPoll).

import { payloadOf } from "./phem_payload.js"
import { Polls } from "./phem_polls.js"
import { VisibleTriggers } from "./phem_visible_triggers.js"

export class BrowserEvents {
  #page
  #visible = null
  #polls = null

  // `page` is the `phem` controller of the root.
  constructor(page) {
    this.#page = page
  }

  start() {
    const root = this.#page.element
    this.#visible = new VisibleTriggers(root, (el, end) => this.#send(el, "visible", end))
    this.#polls = new Polls(root, (el, end) => this.#send(el, "poll", end))
    this.scan()
  }

  stop() {
    this.#visible.disconnect()
    this.#polls.disconnect()
  }

  // Watches the `onVisible` and the `onPoll` elements of the page (see VisibleTriggers and Polls),
  // with one query of the page.
  scan() {
    if (this.#page.inactive) return

    const elements = [...this.#page.element.querySelectorAll("[data-phem-on-visible], [data-phem-on-poll][data-phem-poll]")]
    this.#visible.scan(elements)
    this.#polls.scan(elements)
  }

  // Sends an event that the browser makes itself, with no DOM event: `visible` (onVisible) or
  // `poll` (onPoll). It goes as the other events: `phem:before-queue`, a debounce or a throttle,
  // and the queue. `end(ok)` runs one time, at the end of the event (after its update). Returns
  // false when it did not go: then `end` does not run. A listener of `phem:before-queue` that
  // cancels it drops it: `detail.resume()` does not send it, and the next view or poll sends a
  // new event.
  #send(el, type, end) {
    const { asked, element: root, inactive, queue, timing } = this.#page
    const attr = `data-phem-on-${type}`
    const handler = el.getAttribute(attr)
    if (inactive || !handler || !el.isConnected || !root.contains(el)) return false

    const event = { type, target: el, preventDefault() {} }
    let payload = null
    let dropped = false
    const read = () => (payload ??= payloadOf(root, el, event, type, null))
    const send = () => {
      if (dropped) return

      const data = read()
      timing.schedule(el, attr, handler, type, (ids) => queue.enqueue({ el, attr, handler, payload: data, ids, end }))
    }
    // It does not wait for a lazy controller that asks: it drops, as after a "no" (see AskedEvents).
    if (!asked.allows(el, handler, event, type, read, send, { wait: false })) {
      dropped = true
      return false
    }

    send()
    return true
  }
}
