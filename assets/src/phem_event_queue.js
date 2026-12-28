// The events of a page run one after the other: each one sends the state of the answer before it.

import { inScope, notify } from "./phem_components.js"
import { BROWSER_EVENTS } from "./phem_event_types.js"

// The DOM events that fire many times each second: a new event takes the payload of the event of
// the same handler that waits in the queue (see enqueue()). A poll or a `visible` event that waits
// does not go in the queue two times.
const COALESCED_EVENTS = new Set(["input", "change", "dragover", "scroll", "visible", "poll"])

export class EventQueue {
  #page
  // Resolves at the end of the last event
  #end = Promise.resolve()
  // All the events in the queue, also the events of the browser: a `phem:cancel` click stops them
  // (see cancel()).
  #jobs = new Set()
  // element => (handler attribute => job): the events of COALESCED_EVENTS in the queue that did
  // not start yet
  #waiting = new Map()

  // `page` is the `phem` controller of the root.
  constructor(page) {
    this.#page = page
  }

  // Forgets the events of an earlier start of the page: they do not run (see #send()).
  start() {
    this.#end = Promise.resolve()
    this.#jobs = new Set()
    this.#waiting = new Map()
  }

  // Runs a task after the events in the queue, with the result of the last one. The task must not
  // throw: the next events would not run. Resolves with its result.
  add(task) {
    return (this.#end = this.#end.then(task))
  }

  // Runs the events that `enqueue()` puts in the queue before the events that are in it now.
  // Resolves at their end.
  first(enqueue) {
    const end = this.#end
    this.#end = Promise.resolve()
    enqueue()
    const done = this.#end
    this.#end = end

    return done
  }

  // Puts an event in the queue. An event of COALESCED_EVENTS that waits in the queue for the same
  // handler and element takes the new payload, and the new event does not go in the queue. The
  // live events of a group of bound fields (the checkboxes of a list) count as the events of its
  // first field: a "select all" that changes 100 checkboxes sends one event.
  // `ids` are the ids of the DOM events that it carries (see EventTiming). `end(ok)` runs at the
  // end of the event, after its update, also when it failed (ok is false). `replay` is the event of
  // an earlier load of the page (see OfflineEvents).
  enqueue({ el, attr, handler, payload, ids = new Set(), end = null, replay = null }) {
    const { fields, offline } = this.#page
    const coalesce = !replay && COALESCED_EVENTS.has(payload.type)
    const group = payload.live ? (fields.of(handler)[0] ?? el) : el
    const old = coalesce ? this.#waiting.get(group)?.get(attr) : null
    // A `phem:cancel` click stopped the waiting event: the new event waits on its own.
    if (old && old.handler === handler && !old.cancelled) {
      this.#join(old, payload, ids, end)
      return
    }

    // `bound` is the bound values of the event: from the time the browser went offline for an
    // event that waits, so the values that the user types later go with the later events.
    // `abort` stops the request of the event (see cancel()).
    const job = { el, handler, payload, ids, ends: end ? [end] : [], bound: replay?.bound ?? null, offline: false, left: false, replay, abort: new AbortController(), cancelled: false }
    this.#jobs.add(job)
    const start = coalesce ? this.#wait(group, attr, job) : () => {}

    // The events of the user keep their bound values while they wait for the connection, and the
    // offline queue keeps them: the browser sends the others again itself.
    if (!BROWSER_EVENTS.has(payload.type)) offline.add(job)

    this.#push(job, start)
  }

  // `phem:cancel={{ ask }}`: stops the `ask` events of the scope of the element. An event that
  // runs stops its request: the next `append()` of the handler throws Phem\StreamClosed on the
  // server, the `phem:stream` elements get their content back, and `phem:done` has
  // `cancelled: true`. An event that waits in the queue does not go (`phem:drop`).
  cancel(el) {
    const scope = el.getAttribute("data-phem-cancel")
    if (!scope) return

    const stopped = [...this.#jobs].filter((job) => !job.cancelled && inScope(this.#page.element, el, scope, job.handler, job.el))
    for (const job of stopped) {
      job.cancelled = true
      job.abort.abort(new DOMException("The user stopped the event.", "AbortError"))
    }

    // The offline queue does not send them after a reload.
    this.#page.offline.delete(...stopped)
  }

  // A waiting event takes the payload of a new event.
  #join(job, payload, ids, end) {
    job.payload = payload
    for (const id of ids) job.ids.add(id)
    if (end) job.ends.push(end)
    if (!job.offline && navigator.onLine) return

    // The new payload takes the bound values of now.
    job.bound = this.#page.fields.dirtyValues()
    this.#page.offline.wait([job])
  }

  // The event waits for a newer event of its element and handler. Returns the function that ends
  // the wait: the event starts.
  #wait(group, attr, job) {
    const waiting = this.#waiting
    const jobs = waiting.get(group) ?? new Map()
    jobs.set(attr, job)
    waiting.set(group, jobs)

    return () => {
      if (jobs.get(attr) !== job) return

      jobs.delete(attr)
      if (!jobs.size) waiting.delete(group)
    }
  }

  // Shows the loading state of an event and locks its controls from now, and runs it after the
  // events before it.
  #push(job, start) {
    const { loading, locks, offline } = this.#page
    const { el, handler, payload } = job
    // The run of the root when the event joins the queue: a visit that keeps the layout starts
    // another run, and the events of the page before it do not run.
    const run = this.#page.run

    const upload = payload.files ? { progress: 0 } : null
    const done = loading.begin(el, handler, upload)
    // After formFields(): a disabled control is not in the form data.
    const unlock = payload.type === "submit" && el instanceof HTMLFormElement ? locks.lockForm(el) : el.hasAttribute("data-phem-lock") ? locks.lockElement(el) : () => {}
    const onProgress = upload && ((loaded, total) => loading.uploadProgress(el, handler, payload.files, upload, loaded, total))
    let ok = false

    this.add(async () => {
      try {
        start()

        return await this.#send(job, run, { beforeRender: unlock, onProgress, onDone: (result) => (ok = result) })
      } catch (e) {
        ok = false
        console.error("[phem]", e)
      } finally {
        this.#jobs.delete(job)
        if (job.replay) {
          job.replay.segment.done++
          if (ok) job.replay.segment.sent++
        }

        offline.ended(job)
        unlock()
        done()
        for (const end of job.ends) end(ok)
      }
    })
  }

  // Sends an event when its turn comes, or drops it.
  #send(job, run, callbacks) {
    const { element, guard, offline, sender } = this.#page

    // The page left with the event in the offline queue, a visit kept the layout (another run),
    // or the server did not take an earlier event of the same replay.
    if (job.left || run.aborted || job.replay?.segment.dropped) return

    // A `phem:cancel` click stopped the event while it waited: it does not go. Or it waited for an
    // event that redirected: the page leaves, and the event would run on the server again (a
    // second click on "Pay" while the first one runs).
    if (job.cancelled || guard.leaving) {
      notify(element, job.el, job.handler, "drop", { ids: [...job.ids] })
      return
    }

    if (job.replay?.first) offline.startReplay(job.replay.segment)
    offline.run(job)

    return sender.send({ el: job.el, handler: job.handler, event: job.payload, ids: job.ids, bound: job.bound, replay: job.replay?.segment ?? null, job, ...callbacks })
  }
}
