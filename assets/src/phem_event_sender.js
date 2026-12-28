// Sends the events of a page, one at a time (see phem_event_queue.js).

import { EventRequests } from "./phem_event_requests.js"
import { SentEvent } from "./phem_sent_event.js"

export class EventSender {
  #page
  #requests

  // `page` is the `phem` controller of the root.
  constructor(page) {
    this.#page = page
    this.#requests = new EventRequests(page)
  }

  // Sends an event, and changes the page with its answer (see SentEvent for the options). The
  // pushes that come while it runs wait for its end. Resolves with false after a server error.
  async send(options) {
    const release = this.#page.pushes.hold()
    try {
      return await new SentEvent(this.#page, this.#requests, options).send()
    } finally {
      release()
    }
  }
}
