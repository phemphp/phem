// The requests of the events: the body, the uploads before it, the retries and the timeout.

import { IdleTimeout } from "./phem_event_stream.js"
import { modalHeaders } from "./phem_modal_route.js"
import { PERSIST_HEADER, persistHeader } from "./phem_persist.js"
import { missingComponents } from "./phem_state.js"
import { UploadFailed, sendXhr, upload } from "./phem_upload.js"

// The uploads of `data-phem-upload` that run at the same time, for an event with many files.
const UPLOAD_CONCURRENCY = 3

// The longest wait in ms of a `Retry-After` header before a new try of an event: the queue of the
// page waits, so a longer wait (a maintenance of an hour) fails the event at once.
const MAX_RETRY_AFTER = 30000

// The smallest JSON body that the controller compresses: the gzip header and the time to compress
// cost more than they save for a smaller body.
const GZIP_MIN_SIZE = 1024

// The timeout of the request of a response (see IdleTimeout): a stream restarts it at each part.
const idleTimeouts = new WeakMap()

// The timeout of the request of a response, or undefined with no timeout.
export function idleTimeoutOf(response) {
  return idleTimeouts.get(response)
}

// The JSON body of an event, compressed when it is large (see GZIP_MIN_SIZE). Resolves with the
// body and its headers. A Blob can go again with each new try.
async function jsonBody(json) {
  const headers = { "Content-Type": "application/json" }
  const blob = new Blob([json], { type: "application/json" })
  if (blob.size < GZIP_MIN_SIZE || typeof CompressionStream !== "function") return { body: json, headers }

  const body = await new Response(blob.stream().pipeThrough(new CompressionStream("gzip"))).blob()
  return { body, headers: { ...headers, "Content-Encoding": "gzip" } }
}

export class EventRequests {
  #page

  // `page` is the `phem` controller of the root.
  constructor(page) {
    this.#page = page
  }

  // Posts the event with only the signature of a large state. When the server does not have the
  // state (a 409 with `{"state": "required"}`), posts it again with the state. A small state (see
  // `stateInline`) and an event with files always go with the event.
  async fetch(handler, event, bound, onProgress, cancel) {
    if (event.files?.some(([, , mode]) => mode)) {
      try {
        event = await this.#uploadFirst(event, onProgress)
      } catch (e) {
        // The server did not take a file: the event fails with the response of the upload.
        if (e instanceof UploadFailed) return e.response
        throw e
      }

      // The progress of the files that go with the event comes after the uploads.
      const total = event.uploadTotal
      const before = total - event.files.reduce((sum, [, file]) => sum + file.size, 0)
      const progress = onProgress
      onProgress = progress && ((loaded, size) => progress(before + (size > 0 ? loaded / size : 0) * (total - before), total))
    }

    const withState = Boolean(event.files?.length || event.uploads?.length) || this.#page.state.length < this.#page.stateInlineValue
    const response = await this.#fetchWithRetry(handler, event, bound, onProgress, withState, cancel)
    if (withState || response.status !== 409) return response

    const data = await response.clone().json().catch(() => null)
    if (data?.state !== "required") return response

    return this.#fetchWithRetry(handler, event, bound, onProgress, true, cancel)
  }

  // Uploads the files with an upload mode before the event, a few at a time (see
  // phem_upload.js), with the retries of the events. The event sends their tokens in the place of
  // the files.
  async #uploadFirst(event, onProgress) {
    const total = event.files.reduce((sum, [, file]) => sum + file.size, 0)
    const files = event.files.filter(([, , mode]) => mode)
    const loaded = files.map(() => 0)
    const uploads = []
    const options = { retries: this.#page.retriesValue, retryDelay: this.#page.retryDelayValue, waitOnline: () => this.#page.offline.waitOnline() }
    const report = (i, bytes) => {
      loaded[i] = bytes
      onProgress?.(loaded.reduce((sum, n) => sum + n, 0), total)
    }

    let next = 0
    const worker = async () => {
      while (next < files.length) {
        const i = next++
        const [name, file, mode] = files[i]
        uploads[i] = [name, await upload(file, mode, (bytes) => report(i, bytes), options)]
      }
    }
    await Promise.all(Array.from({ length: Math.min(UPLOAD_CONCURRENCY, files.length) }, worker))

    return { ...event, files: event.files.filter(([, , mode]) => !mode), uploads, uploadTotal: total }
  }

  // Posts the event. Sends it again after a network error, a 502 or a 503, with a longer wait
  // each time. The last try returns its response, or throws its network error. An event with
  // files goes with XHR when `onProgress` wants the progress of the upload. The `cancel` signal
  // stops the request (see cancel() of EventQueue).
  async #fetchWithRetry(handler, event, bound, onProgress, withState, cancel) {
    // The file inputs stay in the page (see clearFiles()).
    const { files = [], uploads = [], uploadTotal, fileInputs, stale = [], loads = null, item = null, feeds = [], ...data } = event

    // A `phem:live` event has no handler: the server only sets the bound values. A refresh has
    // no handler either: the server renders the stale components. A load of many boundaries has
    // the list of their handlers.
    const state = withState ? { state: this.#page.state } : {}
    const missing = missingComponents(this.#page.state, this.#page.element)
    const json = JSON.stringify({ ...state, signature: this.#page.signature, handler: data.live ? null : (loads ?? handler), event: data, bound, ...(stale.length ? { stale } : {}), ...(missing.length ? { missing } : {}), ...(item ? { item } : {}), ...(feeds.length ? { feeds } : {}) })

    // An event with files is not compressed: the files are most of the body.
    const multipart = files.length > 0 || uploads.length > 0
    const plain = multipart ? null : await jsonBody(json)
    // The run and the URL of the page of this root: a try does not go to the page of a later run
    // (a visit that kept the layout).
    const run = this.#page.run
    const url = this.#page.pageUrl()

    for (let attempt = 0; ; attempt++) {
      // A try does not start while the browser is offline: the request cannot leave, so the wait
      // does not count as a try.
      while (!navigator.onLine) await this.#page.offline.waitOnline()

      let response = null
      let error = null
      // A root in a modal route renders its page as in the modal (see phem_modal_route.js).
      const headers = { Accept: "application/json", "X-Phem-Event": "1", ...modalHeaders(this.#page.element), ...plain?.headers }
      // The answer signs them again (see phem_persist.js).
      const layout = persistHeader({ quiet: true })
      if (layout) headers[PERSIST_HEADER] = layout
      let body = plain?.body
      if (multipart) {
        // The browser sets the Content-Type, with the boundary of the parts.
        body = new FormData()
        body.append("_phem", json)
        for (const [name, file] of files) body.append(name, file)
        // The files that went up before the event (see Phem\Upload\UploadResolver).
        for (const [field, token] of uploads) body.append("_phem_uploads[]", JSON.stringify({ field, token }))
      }

      // The timeout counts the time with no part of the answer: a stream restarts it (see
      // SentEvent).
      const idle = !files.length && this.#page.timeoutValue > 0 ? new IdleTimeout(this.#page.timeoutValue, cancel) : null
      try {
        // The URL of the page of this root: always the same origin (the URL of the browser, or the
        // URL of a same-origin link, see phem_modal_route.js).
        const signal = idle?.signal ?? cancel ?? undefined
        response = files.length && onProgress ? await sendXhr("POST", url, headers, body, onProgress, cancel) : await fetch(url, { method: "POST", headers, body, signal })
      } catch (e) {
        error = e
      }

      // A stopped request is not tried again.
      if (cancel?.aborted) {
        idle?.stop()
        if (error) throw error
        return response
      }

      if (response && idle) idleTimeouts.set(response, idle)
      else idle?.stop()

      const retryAfter = Number.parseInt(response?.headers.get("Retry-After") ?? "", 10) * 1000
      // A try with no answer in time is not tried again: the server can still run the handler.
      const timeout = error?.name === "TimeoutError"
      const temporary = (error !== null && !timeout) || response.status === 502 || response.status === 503
      if (!temporary || attempt >= this.#page.retriesValue || retryAfter > MAX_RETRY_AFTER) {
        if (error) throw error
        return response
      }

      idle?.stop()
      let delay = this.#page.retryDelayValue * 2 ** attempt
      if (!Number.isNaN(retryAfter)) delay = Math.max(delay, retryAfter)
      console.warn(`[phem] event failed (${error ? "network error" : response.status}), new try in ${delay} ms`)
      await new Promise((resolve) => setTimeout(resolve, delay))
      // The page left during the wait: the last try is the result (see SentEvent).
      if (run.aborted || !this.#page.element.isConnected) {
        if (error) throw error
        return response
      }
    }
  }
}
