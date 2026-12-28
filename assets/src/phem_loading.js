// The loading state of the events that run: `aria-busy` and the `phem-loading` class on the element
// of the event and on its component, the `phem:loading` elements, and the `phem:progress` of an
// upload.
//
//     const end = loading.begin(el, handler, upload) // after the delay
//     end()

import { componentOf, componentRoot, inScope } from "./phem_components.js"

function showLoading(el, on) {
  if (on) el.setAttribute("aria-busy", "true")
  else el.removeAttribute("aria-busy")
  el.classList.toggle("phem-loading", on)
}

export class LoadingState {
  #root
  #delay
  // element => the number of its events that show the loading state
  #loading = new Map()
  // The events that show the loading state now: {handler, el, upload}, where upload is {progress}
  // for an event with files, or null
  #running = new Set()

  // `delay()` gives the ms before the loading state shows.
  constructor(root, delay) {
    this.#root = root
    this.#delay = delay
  }

  // Forgets the events of an earlier start of the page.
  start() {
    this.#loading = new Map()
    this.#running = new Set()
  }

  // Shows the loading state again on an element with an event that still runs, after the morph set
  // the attributes of the server render.
  keep(el) {
    if (this.#loading.has(el)) showLoading(el, true)
    if (el.hasAttribute("data-phem-loading")) el.hidden = !this.#isLoading(el)
    if (el.hasAttribute("data-phem-progress")) this.#showProgress(el)
  }

  // Shows the loading state of an event after the delay. Returns the function that ends it.
  begin(el, handler, upload = null) {
    const targets = new Set([el, componentOf(el) ?? this.#root])
    const event = { handler, el, upload }
    let shown = false

    const timer = setTimeout(() => {
      shown = true
      targets.forEach((t) => this.#mark(t, 1))
      this.#running.add(event)
      this.#showElements()
    }, this.#delay())

    return () => {
      clearTimeout(timer)
      if (!shown) return

      targets.forEach((t) => this.#mark(t, -1))
      this.#running.delete(event)
      this.#showElements()
    }
  }

  // A step of an upload: show it on the `phem:progress` elements, and dispatch
  // `phem:upload-progress` on the element that sent the event.
  uploadProgress(el, handler, files, upload, loaded, total) {
    upload.progress = total > 0 ? Math.min(loaded / total, 1) : 0
    for (const t of this.#root.querySelectorAll("[data-phem-progress]")) this.#showProgress(t)

    // The body has the JSON of the event and the headers of the parts too: share the progress
    // between the files by their size, in their order.
    let sent = upload.progress * files.reduce((sum, [, file]) => sum + file.size, 0)
    const detail = {
      handler,
      loaded,
      total,
      progress: upload.progress,
      files: files.map(([field, file]) => {
        const part = Math.min(sent, file.size)
        sent -= part
        return { field, file, loaded: Math.round(part), progress: file.size > 0 ? part / file.size : Math.floor(upload.progress) }
      }),
    }

    const target = el.isConnected ? el : componentRoot(this.#root, handler)
    target.dispatchEvent(new CustomEvent("phem:upload-progress", { detail, bubbles: true }))
  }

  #mark(el, delta) {
    const count = (this.#loading.get(el) ?? 0) + delta
    if (count > 0) this.#loading.set(el, count)
    else this.#loading.delete(el)
    showLoading(el, count > 0)
  }

  // Shows each `phem:loading` and `phem:progress` element with an event that runs, and hides the
  // others.
  #showElements() {
    for (const t of this.#root.querySelectorAll("[data-phem-loading]")) t.hidden = !this.#isLoading(t)
    for (const t of this.#root.querySelectorAll("[data-phem-progress]")) this.#showProgress(t)
  }

  // The event that runs for the handler of a `phem:loading` or `phem:progress` element, or null.
  // The scope of the element is the fiber of its component and the fingerprint of the handler. A
  // handler id is `<fiber>.<fingerprint>`, with `~<n>` for the same handler two times. The event
  // matches when it has the same fingerprint, and one component is in the other: a child can get
  // the handler as a prop, and send the event or show the element. With `upload`, only an event
  // with files matches.
  #runningEvent(el, scope, upload = false) {
    for (const event of this.#running) {
      if (upload && !event.upload) continue
      if (inScope(this.#root, el, scope, event.handler, event.el)) return event
    }

    return null
  }

  #isLoading(el) {
    return this.#runningEvent(el, el.dataset.phemLoading) !== null
  }

  // Shows a `phem:progress` element with the progress of its upload, or hides it.
  #showProgress(el) {
    const event = this.#runningEvent(el, el.dataset.phemProgress, true)
    el.hidden = !event
    if (!event) return

    const { progress } = event.upload
    el.style.setProperty("--phem-progress", String(progress))
    if (el instanceof HTMLProgressElement) el.value = progress * el.max
  }
}
