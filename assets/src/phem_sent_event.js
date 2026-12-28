// One event that goes to the server: what it sends, its request, and what the page does with an
// event that the server did not take. AppliedAnswer changes the page with its answer.

import { AppliedAnswer } from "./phem_applied_answer.js"
import { dirtyValues } from "./phem_bound_fields.js"
import { flushClientChanges } from "./phem_client_state.js"
import { componentRoot, notify } from "./phem_components.js"
import { idleTimeoutOf } from "./phem_event_requests.js"
import { StreamTargets, isEventStream, readFrames } from "./phem_event_stream.js"
import { formFields, formOf, touchedNames } from "./phem_form_data.js"
import { PageLeft } from "./phem_offline_events.js"

// With the Symfony profiler (debug mode), logs each event with the link to its Phem panel. The
// server sends the `X-Debug-Token-Link` header only when the profiler is on.
function logProfile(handler, event, response) {
  const link = response.headers.get("X-Debug-Token-Link")
  if (!link) return

  const url = new URL(link, window.location.href)
  url.searchParams.set("panel", "phem")
  console.debug(`[phem] ${event.live ? "phem:live" : event.refresh ? "phem:refresh" : handler} → ${response.status}`, url.href)
}

// The answer 409 of a hot refresh: the state of the page does not fit the changed code. The
// console tells why before the page loads again.
async function logHotReload(response) {
  let reason = null
  try {
    reason = (await response.clone().json())?.reason ?? null
  } catch {}

  console.warn(`[phem] hot reload: the page loads again${reason ? `: ${reason}` : ""}`)
}

// The seconds of the `Retry-After` header of a response, or null.
function retryAfterOf(response) {
  const seconds = Number.parseInt(response.headers.get("Retry-After") ?? "", 10)

  return Number.isNaN(seconds) ? null : seconds
}

export class SentEvent {
  // What the event sends, from the time it starts (see #read()): the bound values that changed, and
  // the values of all the bound fields and of the other fields, to find the ones that change later.
  bound = {}
  values = {}
  formValues = new Map()
  sentAt = 0
  // The marks of the stale components that it sends (see Refreshes)
  marks = null

  #page
  #requests
  #beforeRender
  #onProgress
  #onDone
  // The run of the root when the event starts: a visit with a persistent layout starts a new run
  // (see connect() of the controller).
  #run
  #replay
  #job
  // The bound values of an event that waited for the connection, or null
  #waited
  // The `phem:stream` elements of a #[Streamed] handler
  #targets = null

  // `el` sends the event of `handler` (null for a refresh), and `ids` are the ids of the DOM events
  // that it carries (see EventTiming). `beforeRender()` runs when the last response arrives, before
  // the page changes. `onProgress` gets the progress of an upload, and `onDone(ok)` the result of
  // the `phem:done` of the event. `bound` replaces the bound values of the page (an event that
  // waited for the connection), `replay` is the segment of the offline queue of the event (see
  // OfflineEvents), and `job` its job in the queue.
  constructor(page, requests, { el, handler, event, ids = new Set(), beforeRender = () => {}, onProgress = null, onDone = () => {}, bound = null, replay = null, job = null }) {
    this.el = el
    this.handler = handler
    this.event = event
    this.ids = ids
    this.#page = page
    this.#requests = requests
    this.#beforeRender = beforeRender
    this.#onProgress = onProgress
    this.#onDone = onDone
    this.#run = page.run
    this.#replay = replay
    this.#job = job
    this.#waited = bound
  }

  async send() {
    this.#read()

    if (this.event.live && !Object.keys(this.bound).length) {
      // The field has its server value again: nothing to send.
      this.#beforeRender()
      this.done({ ok: true, status: null })
      return
    }

    // The marks when the event starts: the server renders the stale components again.
    this.marks = this.#page.refreshes.marks()
    const { stale, feeds } = this.marks
    this.event = { ...this.event, ...(stale.length ? { stale } : {}), ...(feeds.length ? { feeds } : {}) }
    this.notify("send")

    const response = await this.#fetch()
    if (response) return this.#receive(response)
  }

  // Dispatches `phem:<name>` for the event.
  notify(name, detail = {}) {
    notify(this.#page.element, this.el, this.handler, name, { ids: [...this.ids], ...detail })
  }

  // The end of the event.
  done(detail) {
    this.#onDone(detail.ok === true)
    this.notify("done", detail)
  }

  // The end of an event that the server did not take: no morph.
  failed(status) {
    this.done({ ok: false, status })
  }

  // Reads the values of the page when the event starts: the newest values. The request sends the
  // fields that changed. A state value of a built-in controller that changes after this time
  // keeps its client value through the morph of the answer (see phem_client_state.js).
  #read() {
    const { element, fields } = this.#page
    this.values = fields.values()
    flushClientChanges()
    this.sentAt = performance.now()

    // The fields of the form of a change or a click when the event starts, as the bound fields:
    // a field that the user changed while the event waited goes with it. A submit locks its form.
    // An event that waited for the connection keeps the fields of its time.
    if (this.event.form && this.event.type !== "submit" && !this.#waited) {
      const form = formOf(this.el)
      if (form && element.contains(form)) this.event = { ...this.event, form: formFields(form, null).fields, touched: touchedNames(form) }
    }

    this.formValues = fields.formValues()
    this.bound = this.#waited ?? dirtyValues(this.values)
    // The values that the event sends, also when it waits for the connection later.
    if (this.#job) this.#job.bound = this.bound
  }

  // The response of the server, or null: then the event ended.
  async #fetch() {
    try {
      return await this.#requests.fetch(this.handler, this.event, this.bound, this.#onProgress, this.#job?.abort.signal ?? null)
    } catch (e) {
      this.#beforeRender()
      this.#notSent(e)

      return null
    }
  }

  // The request failed with no response.
  #notSent(e) {
    // The next load of the page sends the event (see OfflineEvents).
    if (e instanceof PageLeft) return

    // A `phem:cancel` click stopped the request: no error message.
    if (this.#job?.cancelled) {
      this.done({ ok: false, status: null, cancelled: true })
      return
    }

    // The root left the page while the event ran: no error message on another page.
    if (this.#hasLeft()) {
      this.failed(null)
      return
    }

    if (this.event.hot) {
      console.warn("[phem] hot reload: the server does not answer", e)
      this.failed(null)
      return
    }

    console.error("[phem] event failed (network error)", e)
    this.#error(null)
  }

  // The root left the page while the event ran (a modal that closed, a visit): its answer has no
  // page to change, not even an error message or a redirect. Its streams would find the components
  // of another root. A visit that kept the layout keeps the root element, but it is another page
  // now (another run).
  #hasLeft() {
    return this.#run.aborted || !this.#page.element.isConnected
  }

  // Ends the event when the root left the page. Also after the read of a body, which can take time.
  #endsLeft(response) {
    if (!this.#hasLeft()) return false

    this.done({ ok: response.ok, status: response.status })
    return true
  }

  async #receive(response) {
    // The answer of a #[Streamed] handler: the locks stay until the end of the stream.
    const streamed = response.ok && isEventStream(response)
    if (!streamed) this.#beforeRender()
    logProfile(this.handler, this.event, response)

    if (this.#endsLeft(response)) {
      // The handler of a stream stops at its next chunk (see Phem\StreamClosed).
      idleTimeoutOf(response)?.stop()
      if (streamed) response.body?.cancel().catch(() => {})
      return
    }

    if (response.status === 409 || response.status === 429) {
      if (this.event.hot && response.status === 409) await logHotReload(response)
      this.#refused(response.status, retryAfterOf(response))
      return
    }

    if (!response.ok) return this.#serverError(response)

    // The chunks of a #[Streamed] handler go into their `phem:stream` elements while it runs. The
    // last frame has the answer, or the status of an error.
    this.#targets = streamed ? new StreamTargets(this.#page.element) : null
    const text = streamed ? await this.#readStream(response) : await this.#readText(response)
    if (text === null) return

    const data = this.#parse(response, text)
    if (data === null) return

    this.#targets?.end()

    return new AppliedAnswer(this.#page, this, response, data).apply()
  }

  // A server error. Resolves with false (see send() of EventSender).
  async #serverError(response) {
    const text = await response.text()
    if (this.#endsLeft(response)) return

    if (this.event.hot) {
      // A render error after a change of the code: the page stays, and the next change tries
      // again. The profiler shows the error.
      console.warn(`[phem] hot reload: the render failed (${response.status})`, response.headers.get("X-Debug-Token-Link") ?? text)
      this.failed(response.status)
      return false
    }

    this.#refused(response.status, null, text)
    return false
  }

  // The text of an answer, or null: then the event ended.
  async #readText(response) {
    const text = await response.text()
    idleTimeoutOf(response)?.stop()

    return this.#endsLeft(response) ? null : text
  }

  // The answer in the last frame of a stream, or null: then the event ended.
  async #readStream(response) {
    const frame = await this.#readFrames(response)
    this.#beforeRender()
    if (this.#endsLeft(response)) return null

    // A `phem:cancel` click stopped the stream: no error message, and no answer.
    if (this.#job?.cancelled) {
      this.#targets.restore()
      this.done({ ok: false, status: null, cancelled: true })
      return null
    }

    if (frame.error) {
      this.#targets.restore()
      console.error("[phem] event failed (the stream ended with no answer)", frame.error)
      this.#error(null)
      return null
    }

    if (frame.event === "error") {
      this.#targets.restore()
      const { status = 500, retryAfter = null } = JSON.parse(frame.data)
      this.#refused(status, retryAfter)
      return null
    }

    return frame.data
  }

  // Reads the stream of a #[Streamed] handler: applies its chunks, and returns its last frame
  // (`answer` or `error`), or `{error}` when the stream broke or ended with no answer (the
  // network, a timeout, a `phem:cancel` click). The page applies no chunk after it left.
  async #readFrames(response) {
    const idle = idleTimeoutOf(response)

    try {
      for await (const frame of readFrames(response.body, () => idle?.restart())) {
        if (frame.event !== "chunk") return frame
        if (this.#hasLeft()) return { error: new Error("the page left") }

        const chunk = JSON.parse(frame.data)
        const el = this.#targets.apply(chunk)
        el?.dispatchEvent(new CustomEvent("phem:chunk", { detail: { handler: this.handler, target: chunk.target }, bubbles: true }))
      }

      return { error: new Error("the stream ended with no answer") }
    } catch (e) {
      return { error: e }
    } finally {
      idle?.stop()
    }
  }

  // The answer of the server, or null: then the event ended.
  #parse(response, text) {
    let data
    try {
      data = JSON.parse(text)
    } catch {
      // A PHP error that PHP prints before the handler (an HTML page with a 200) is not an answer.
      this.#targets?.restore()
      console.error(`[phem] event failed (${response.status}): the response is not JSON`, text)
      this.#error(response.status)
      return null
    }

    // The state is not valid any more: in a stream, the status of the response is 200 already.
    if (data.reload === true) {
      this.#targets?.restore()
      this.#refused(409)
      return null
    }

    return data
  }

  // The end of an event that the server did not take, with its status: no morph.
  #refused(status, retryAfter = null, text = "") {
    if (status === 409) {
      this.#stateRefused()
      return
    }

    if (status === 429) {
      // A #[RateLimit] of the page: the server did not run the handler, and the page does not
      // change. `phem:rate-limited` tells the page, with the seconds to wait (`Retry-After`).
      const detail = { handler: this.handler, retryAfter }
      console.warn("[phem] too many events: the event was dropped", detail)
      componentRoot(this.#page.element, this.handler).dispatchEvent(new CustomEvent("phem:rate-limited", { detail, bubbles: true }))
      this.failed(429)
      return
    }

    console.error(`[phem] event failed (${status})`, text)
    this.#error(status)
  }

  // The state is not valid any more (a new build, or a new secret), or the page that a refresh
  // renders is not there any more (a 404 of its render): load the page again.
  #stateRefused() {
    this.failed(409)

    if (this.#replay) {
      // The page shows the render of the state of now: a reload does not help.
      this.#page.offline.dropReplay(this.#replay, 409)
      return
    }

    // A refresh comes from a push, not from the user: it does not drop the changes of a
    // `data-phem-guard`, it shows the error, and the user can copy the changes first. In debug
    // mode, a hot refresh tells why first (see logHotReload()).
    if (this.event.refresh && this.#page.guard.find()) this.#page.error.show(this.handler, 409, this.ids)
    else this.#page.reload()
  }

  // Shows the error of the event, and ends it.
  #error(status) {
    this.#page.error.show(this.handler, status, this.ids)
    this.failed(status)
  }
}
