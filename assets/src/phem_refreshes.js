// The refreshes of a page: the server renders its stale components again. A push of #[Broadcast] or
// another tab makes a component stale, and the next event sends the id of its fiber: an event of
// the user, or else an event with no handler (see REFRESH_EVENT) that goes a moment later.

import { FIBER, componentOf } from "./phem_components.js"
import { REFRESH_EVENT } from "./phem_event_types.js"
import { rootOf } from "./phem_find.js"

// The wait before a refresh: the refreshes that come in this time go in one event.
const REFRESH_WAIT = 50

// The maximum number of stale components of an event (EventPayload::MAX_STALE on the server).
// With more, the controller marks the content of the root element: one id renders all of them.
const MAX_STALE = 100

// The items of feeds that one event sends at most (see addFeedItem()): the server takes no more (EventPayload::MAX_FEEDS).
const MAX_FEEDS = 100

export class Refreshes {
  #page
  // The ids of the stale components
  #stale = new Set()
  // The items that pushes gave to the feeds of the page: {feed, token, op}
  #feedItems = []
  #timer = null
  // The number of the refresh that waits or runs, or 0, the number of refreshes, and the number of
  // the last refresh that ended, or 0
  #waiting = 0
  #count = 0
  #ended = 0

  // `page` is the `phem` controller of the root.
  constructor(page) {
    this.#page = page
  }

  start() {
    this.#stale = new Set()
    this.#feedItems = []
    this.#timer = null
    this.#waiting = 0
    this.#count = 0
    this.#ended = 0
  }

  // The refresh that waits does not run.
  stop() {
    clearTimeout(this.#timer)
  }

  // The number of the refresh that waits or runs now, or 0.
  get waiting() {
    return this.#waiting
  }

  // Whether the refresh with this number (see `waiting`) ended. Always for 0.
  hasEnded(refresh) {
    return refresh <= this.#ended
  }

  // Marks the component around an element as stale. Returns false when the element is not in a component.
  mark(el) {
    const component = componentOf(el)
    if (!component || !this.#page.element.contains(component)) return false

    this.#stale.add(component.getAttribute(FIBER))

    // Too many for one event: the content of the root element renders all of them.
    if (this.#stale.size > MAX_STALE) {
      this.#stale.clear()
      this.markContent()
    }

    return true
  }

  // Marks the content of the root element (its first component) as stale. Returns its id, or null
  // when the root has none.
  markContent() {
    const id = this.#page.element.querySelector(`[${FIBER}]`)?.getAttribute(FIBER) ?? null
    if (id !== null) this.#stale.add(id)

    return id
  }

  // Marks the content and the items of the feeds, which an event keeps (MAX_FEEDS at most).
  markAll() {
    const root = this.#page.element
    this.markContent()

    for (const item of root.querySelectorAll("[data-phem-feed] > [data-phem-item]")) {
      if (this.#feedItems.length >= MAX_FEEDS) break
      if (rootOf(item) !== root) continue

      this.addFeedItem(item.parentElement.id, item.getAttribute("data-phem-item"), "update")
    }
  }

  // The component with this id is not stale any more.
  unmark(id) {
    this.#stale.delete(id)
  }

  // A new or a changed item of a feed: the next event sends it, and the server renders it.
  addFeedItem(feed, token, op) {
    this.#feedItems.push({ feed, token, op })
  }

  // The marks of now, for an event: {stale, feeds}. They stay until its answer (see done()).
  marks() {
    return { stale: [...this.#stale], feeds: this.#feedItems.slice(0, MAX_FEEDS) }
  }

  // The server rendered the marks of an event.
  done({ stale, feeds }) {
    for (const id of stale) this.#stale.delete(id)
    this.#feedItems.splice(0, feeds.length)
    if (!this.#feedItems.length) return

    // More pushed items than one event takes: the next refresh sends the others.
    for (const { feed } of this.#feedItems) this.#stale.add(feed.slice(0, feed.indexOf("-")))
    this.schedule()
  }

  // Sends one refresh after REFRESH_WAIT, for all the refreshes until then. It goes in the queue
  // of the events, so it waits for the event that runs.
  schedule() {
    clearTimeout(this.#timer)
    const refresh = this.#begin()
    this.#timer = setTimeout(() => this.#send(refresh, () => this.#stale.size > 0), REFRESH_WAIT)
  }

  // Refreshes the content of the page.
  scheduleContent() {
    if (this.markContent() !== null) this.schedule()
  }

  // Refreshes the content of the page at once, also when it has no component. Resolves at the end.
  now() {
    this.markContent()

    return this.#send(this.#begin())
  }

  #send(refresh, needed = () => true) {
    const { element, queue, run, sender } = this.#page

    return queue.add(async () => {
      try {
        // A job of an earlier run does not run: the page changed.
        if (!run.aborted && needed()) await sender.send({ el: element, handler: null, event: REFRESH_EVENT })
      } catch (e) {
        console.error("[phem]", e)
      } finally {
        // The refreshes of a new start have their own numbers.
        if (!run.aborted) this.#end(refresh)
      }
    })
  }

  // A refresh starts to wait: the page shows `data-phem-push-pending` until its end. Returns its number.
  #begin() {
    this.#waiting = ++this.#count
    this.#page.pushes.showPending()
    return this.#waiting
  }

  // A refresh ended. A newer refresh started since then: the page waits for that one still.
  #end(refresh) {
    this.#ended = Math.max(this.#ended, refresh)
    if (this.#waiting === refresh) {
      this.#waiting = 0
      this.#page.pushes.showPending()
    }

    this.#page.pushes.showToasts()
  }
}
