// The events of the #[Async] handlers (see Phem\Attribute\Async). Such an event runs beside the
// queue of the page: the page takes the other events while the handler runs. Its answer has no
// state and no HTML, only the calls of `$reply->then()`, and they go through the queue.

// The attribute of a handler element, for the `click` handler of an #[Async] method:
// `data-phem-async-click="<timeout>"`, with the timeout in seconds (0 for no limit).
export function asyncTimeout(el, attr) {
  if (!attr.startsWith("data-phem-on-")) return null

  const timeout = el.getAttribute(attr.replace("-on-", "-async-"))

  return timeout === null ? null : Number(timeout)
}

// The events that run at the same time on a page. A browser opens six connections to a server with
// HTTP/1.1: the other events of the page and the stream of its pushes need one each.
const MAX_RUNNING = 4

// The places of the events that run beside the queue. A handler runs one time at the same time: a
// second click on its button waits for the first one.
export class AsyncSlots {
  #turn
  #running = new Set()
  #waiting = []

  // `turn(start)` runs `start()` in a turn of the queue of the page.
  constructor(turn) {
    this.#turn = turn
  }

  // Runs `start(release)`, now or when it gets a place, and resolves with its result. Call it in a
  // turn of the queue: the event starts with the state that the events before it left. The place
  // is free after `release()`, or at the end of `start()`.
  run(handler, start) {
    return new Promise((resolve) => {
      const entry = { handler }
      const release = () => this.#release(entry)
      // Async: an error of start() is an error of run().
      entry.start = () => resolve((async () => start(release))().finally(release))

      if (this.#isFree(handler)) {
        this.#running.add(entry)
        entry.start()
      } else {
        this.#waiting.push(entry)
      }
    })
  }

  #isFree(handler) {
    return this.#running.size < MAX_RUNNING && ![...this.#running].some((entry) => entry.handler === handler)
  }

  #release(entry) {
    if (!this.#running.delete(entry)) return

    for (const next of [...this.#waiting]) {
      if (!this.#isFree(next.handler)) continue

      this.#waiting.splice(this.#waiting.indexOf(next), 1)
      this.#running.add(next)
      this.#turn(next.start)
    }
  }
}

// The tokens of the events that run beside the queue, of all the roots of the document. The hub
// can push a toast of the handler while it runs, and the answer has the same toast: the pushed one
// waits for the answer (token => the functions that show the toasts).
const senders = new Map()

// A new token for an event: the server gives it to the pushed toasts of its handler (see
// Phem\Stream\SenderToken).
export function startSender() {
  const token = [...crypto.getRandomValues(new Uint8Array(12))].map((byte) => byte.toString(16).padStart(2, "0")).join("")
  senders.set(token, [])

  return token
}

// Keeps a pushed toast when the event of its token runs. Returns whether it did: `show()` runs
// later, when the event fails.
export function holdToast(token, show) {
  const held = senders.get(token)
  held?.push(show)

  return held !== undefined
}

// The end of the event of a token. `answered`: the page has its answer, with its toasts.
export function endSender(token, answered) {
  const held = senders.get(token) ?? []
  senders.delete(token)
  if (!answered) for (const show of held) show()
}
