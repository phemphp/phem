// The events of the user that wait for the connection: they keep their bound values, and with
// `data-phem-offline-queue-value` the browser keeps them for the next load of the page, which
// sends them (see phem_offline_queue.js).

import { componentRoot } from "./phem_components.js"
import { inModalRoute } from "./phem_modal_route.js"
import { OfflineQueue } from "./phem_offline_queue.js"
import { withoutHash } from "./phem_url.js"

// The error of an event that waited for the connection when its page left: the offline queue
// keeps it for the next load of the page.
export class PageLeft extends Error {}

export class OfflineEvents {
  #page
  // The events of the user in the queue, in their order (see EventQueue): they keep their bound
  // values while one of them waits for the connection, and the storage keeps them (see #save()).
  #jobs = new Set()
  // The job that runs now (see waitOnline()).
  #running = null
  #storage = null

  // `page` is the `phem` controller of the root.
  constructor(page) {
    this.#page = page
  }

  start(signal) {
    const page = this.#page
    this.#jobs = new Set()
    this.#running = null
    this.#storage = page.offlineQueueValue && OfflineQueue.supported() ? new OfflineQueue() : null

    // The events in the queue keep the bound values of the time the browser went offline.
    window.addEventListener("offline", () => this.wait([...this.#jobs]), { signal })

    // The events that an earlier load of this page did not send go first.
    if (this.#storage) {
      const replay = this.#storage.take(withoutHash(page.pageUrl()), page.offlineQueueMaxAgeValue, inModalRoute(page.element)).then(
        (records) => this.#replay(records),
        (e) => console.warn("[phem] the offline queue could not be read", e),
      )
      page.queue.add(() => replay)
    }
  }

  // The events that wait for the connection stay in the storage: the next load of the page sends
  // them, not this controller.
  stop() {
    if (!this.#storage) return

    if ([...this.#jobs].some((job) => job.offline)) for (const job of this.#jobs) job.left = true
    this.#storage.close()
    this.#storage = null
  }

  // An event of the user joins the queue.
  add(job) {
    this.#jobs.add(job)
    if (job.replay || !navigator.onLine) this.wait([job])
  }

  // An event leaves the queue: it ended, or the user stopped it.
  delete(...jobs) {
    if (jobs.filter((job) => this.#jobs.delete(job)).length) this.#save()
  }

  // The event that runs now, or null.
  run(job) {
    this.#running = job
  }

  // The event ended.
  ended(job) {
    if (this.#running === job) this.#running = null
    this.delete(job)
  }

  // The events of these jobs wait for the connection: they go in the offline queue. A job that
  // has no bound values gets the values of now; a job that runs has the values that it sends
  // (see SentEvent).
  wait(jobs) {
    let now = null
    for (const job of jobs) {
      if (!this.#jobs.has(job)) continue

      job.bound ??= now ??= this.#page.fields.dirtyValues()
      job.offline = true
    }

    this.#save()
  }

  // Waits until the browser is online. The event that waits goes in the offline queue. It throws
  // PageLeft when the page left with it (see stop()).
  async waitOnline() {
    const job = this.#running
    if (job) this.wait([job])
    await new Promise((resolve) => window.addEventListener("online", resolve, { once: true }))
    if (job?.left) throw new PageLeft("the page left: the next load of the page sends the event")
  }

  // The server did not take an event of a replay (a `409`: the state is too old, or the page
  // changed): the page does not load again, and the other events of the segment do not go. When
  // the server took no event of the segment, the page gets its own state again.
  dropReplay(segment, status) {
    segment.dropped = true
    if (segment.sent === 0) {
      this.#page.state = segment.before.state
      this.#page.signature = segment.before.signature
      if (segment.content) this.#page.refreshes.unmark(segment.content)
    }

    const detail = { events: segment.events - segment.done, status }
    console.warn("[phem] the server did not take the events of the offline queue", detail)
    this.#page.element.dispatchEvent(new CustomEvent("phem:replay-failed", { detail, bubbles: true }))
  }

  // Before the first event of a segment: the page takes the signed state of the segment. The
  // page shows the render of the state of now, so the first event renders all the content again.
  startReplay(segment) {
    segment.before = { state: this.#page.state, signature: this.#page.signature }
    this.#page.state = segment.state
    this.#page.signature = segment.signature
    segment.content = this.#page.refreshes.markContent()
    this.#page.element.dispatchEvent(new CustomEvent("phem:replay", { detail: { events: segment.events }, bubbles: true }))
  }

  // Sends the events of the records that an earlier load of this page kept (see OfflineQueue),
  // the oldest record first. A segment of events starts from its own signed state: the state of
  // the record, or of the event that starts it. Resolves at the end of the replay: the events
  // that came in the meantime wait for it, and come after it in the offline queue.
  #replay(records) {
    const { element, queue } = this.#page
    const later = [...this.#jobs]
    this.#jobs.clear()

    const replay = queue.first(() => {
      for (const record of records) {
        let segment = null
        for (const { handler, event, bound, state, signature } of record.events ?? []) {
          const first = segment === null || state !== undefined
          if (first) segment = { state: state ?? record.state, signature: signature ?? record.signature, events: 0, done: 0, sent: 0, dropped: false }

          segment.events++
          queue.enqueue({ el: componentRoot(element, handler), attr: "data-phem-replay", handler, payload: event, replay: { segment, bound, first } })
        }
      }
    })

    for (const job of later) this.#jobs.add(job)
    this.#save()

    return replay
  }

  // Writes the events of the user in the queue to the offline queue while one of them waits for
  // the connection, with the signed state before the first of them. It removes the record when
  // none waits. An event that runs now is in the record too: its state is the state before it.
  // The first event of a replay segment that did not start yet carries the state of its segment.
  #save() {
    if (!this.#storage) return

    const jobs = [...this.#jobs]
    if (!jobs.some((job) => job.offline)) {
      this.#storage.remove()
      return
    }

    // A password does not go in the storage of the browser: the events wait in the page only.
    const passwords = this.#page.fields.passwords()
    if (jobs.some(({ payload, bound }) => (payload.form ?? []).some(([name, value]) => passwords.names.has(name) && value !== "") || Object.entries(bound ?? {}).some(([key, value]) => passwords.keys.has(key) && value !== ""))) {
      console.warn("[phem] an event that waits for the connection has a password: the offline queue does not keep the events")
      this.#storage.remove()
      return
    }

    let now = null
    const events = jobs.map((job) => {
      // The file inputs stay in the page: the files go with the event.
      const { fileInputs, ...event } = job.payload
      const entry = { handler: job.handler, event, bound: job.bound ?? (now ??= this.#page.fields.dirtyValues()) }
      const segment = job.replay?.first && job !== this.#running ? job.replay.segment : null

      return segment ? { ...entry, state: segment.state, signature: segment.signature } : entry
    })
    this.#storage.save({ url: withoutHash(this.#page.pageUrl()), modal: inModalRoute(this.#page.element), state: this.#page.state, signature: this.#page.signature, events })
  }
}
