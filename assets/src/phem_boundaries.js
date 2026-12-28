// The `<Suspense>` boundaries of a page that show their fallback: each one loads its children with
// an event.

// The boundaries that one load event sends at most: the server takes no more (EventPayload::MAX_LOADS).
const MAX_LOADS = 100

export class Boundaries {
  #page
  // The handlers of the boundaries that loaded, or that load now: one load each.
  #loads = new Set()
  // The boundaries that start to load in this task: {el, handler} (see #send())
  #batch = []
  #observer = null

  // `page` is the `phem` controller of the root.
  constructor(page) {
    this.#page = page
  }

  start() {
    this.#loads = new Set()
    this.#batch = []
    // A `lazy` boundary loads when it comes into view, or a little before.
    this.#observer =
      typeof IntersectionObserver === "function"
        ? new IntersectionObserver(
            (entries) => entries.forEach((entry) => entry.isIntersecting && entry.target.isConnected && this.#load(entry.target)),
            { rootMargin: "200px" },
          )
        : null
    this.scan()
  }

  stop() {
    this.#observer?.disconnect()
  }

  // Loads each `<Suspense>` boundary that shows its fallback (`data-phem-load`, the id of its load
  // handler): at once, or with `data-phem-lazy` when it comes into view. The load is a normal
  // event in the queue, so it sends the newest state. A boundary loads one time: after a failed
  // load, it keeps its fallback.
  scan() {
    for (const el of this.#page.element.querySelectorAll("[data-phem-load]")) {
      if (this.#loads.has(el.getAttribute("data-phem-load"))) continue
      if (el.hasAttribute("data-phem-lazy") && this.#observer) this.#observer.observe(el)
      else this.#load(el)
    }
  }

  // The boundaries that start to load in the same task (when the page starts, after a morph, or
  // when they come into view together) go in one load event (see #send()).
  #load(el) {
    this.#observer?.unobserve(el)
    const handler = el.getAttribute("data-phem-load")
    if (!handler || this.#loads.has(handler)) return

    this.#loads.add(handler)
    this.#batch.push({ el, handler })
    if (this.#batch.length === 1) queueMicrotask(() => this.#send())
  }

  // Sends one load event for the boundaries of #load(): one request, and the server renders
  // them in one pass. The event goes from the first boundary, so its `phem:send` and `phem:done`
  // have the first handler id. Each boundary shows the loading state.
  #send() {
    // More boundaries go in the next load events.
    const batch = this.#batch.splice(0, MAX_LOADS)
    if (this.#batch.length > 0) queueMicrotask(() => this.#send())

    const { loading, queue, run } = this.#page
    const load = { type: "load", value: null, checked: null, key: null, form: null }
    if (batch.length < 2) {
      for (const { el, handler } of batch) queue.enqueue({ el, attr: "data-phem-load", handler, payload: load })
      return
    }

    const [first, ...rest] = batch
    const ends = rest.map(({ el, handler }) => loading.begin(el, handler))
    queue.enqueue({ el: first.el, attr: "data-phem-load", handler: first.handler, payload: { ...load, loads: batch.map(({ handler }) => handler) } })
    queue.add((ok) => {
      ends.forEach((end) => end())
      if (run.aborted) return

      // A boundary with no error slot that throws fails the event of all of them (a server
      // error): load each one alone, so the others show their children.
      if (ok === false) for (const { el, handler } of batch) if (el.isConnected) queue.enqueue({ el, attr: "data-phem-load", handler, payload: load })
    })
  }
}
