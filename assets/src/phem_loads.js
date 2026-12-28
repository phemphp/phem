import { componentsIn, FIBER, missingInside } from "./phem_shape.js"

// The loads of the `<Suspense>` boundaries (see Phem\Suspense), by the id of their load handler.
//
// A load runs beside the queue of the page: the page takes the other events while the server
// renders the content. Its answer goes in the page in a turn of the queue. When another event
// changed the page in the meantime, the server first joins the content with the state of now (see
// Phem\State\JoinedState): the browser sends it the signed state of both.
export class Loads {
  // handler => whether its load runs. The handler of a load that failed stays: the boundary keeps
  // its fallback.
  #boundaries = new Map()

  // The handlers whose content the page did not take: they load again when their load ends.
  #again = new Set()

  // The handlers that load again go in the queue, so the next load is the last one.
  #inQueue = new Set()

  // The loads with no answer in the page yet (see leave()).
  #running = new Set()

  has(handler) {
    return this.#boundaries.has(handler)
  }

  start(handler) {
    this.#boundaries.set(handler, true)
  }

  // The load of these boundaries ended. Returns whether one of them must load again.
  end(handlers) {
    const again = handlers.filter((handler) => this.#again.delete(handler))
    for (const handler of handlers) this.#boundaries.set(handler, false)
    // A load that failed did not arrive.
    for (const load of this.#running) if (load.handlers.some((handler) => handlers.includes(handler))) this.#running.delete(load)
    for (const handler of again) {
      this.#boundaries.delete(handler)
      this.#inQueue.add(handler)
    }

    return again.length > 0
  }

  // Forgets the boundaries that do not show their fallback any more: one of them can show it again
  // (a panel that opens again), and then it loads.
  keep(handlers) {
    for (const [handler, runs] of [...this.#boundaries]) if (!runs && !handlers.has(handler)) this.#boundaries.delete(handler)
    for (const handler of [...this.#inQueue]) if (!this.#boundaries.has(handler) && !handlers.has(handler)) this.#inQueue.delete(handler)
  }

  again(handlers) {
    for (const handler of handlers) this.#again.add(handler)
  }

  isInQueue(handler) {
    return this.#inQueue.has(handler)
  }

  // The load of these boundaries leaves with the state of the page. `sent` is what the answer needs
  // from this time.
  leave(handlers, state, sent) {
    const load = { handlers, state, ...sent, heard: new Set(), refreshed: false }
    this.#running.add(load)

    return load
  }

  // The answer of another event: the events that its handler dispatched (`heard`), and whether it
  // rendered the full page (`refreshed`). The content of the loads that run now does not know it.
  note({ heard = [], refreshed = false }) {
    for (const load of this.#running) {
      for (const event of heard) load.heard.add(event)
      load.refreshed ||= refreshed
    }
  }

  // The answer of the load goes in the page now. Returns whether the page changed since it left.
  arrive(load, state) {
    this.#running.delete(load)

    return load.state !== state || load.refreshed || load.heard.size > 0
  }
}

// The fiber id of the component of a handler.
export function fiberOf(handler) {
  return handler.slice(0, handler.indexOf("."))
}

// What the event that joins a load with the state of now sends: the signed state after the load,
// the events that the content did not hear, and its components with no element.
export function joinRequest(load, state, answer, boundaries, page) {
  const content = document.createElement("template")
  content.innerHTML = contentStreams(answer.streams ?? "", boundaries)
  const ids = new Set()
  for (const stream of content.content.querySelectorAll("turbo-stream > template")) {
    for (const id of componentsIn(stream.content)) ids.add(id)
    for (const kept of stream.content.querySelectorAll("template[data-phem-keep]")) if (page.has(kept.getAttribute("data-phem-keep"))) ids.add(kept.getAttribute("data-phem-keep"))
  }

  return { state, signature: answer.signature, heard: [...load.heard], missing: missingInside(state, boundaries, ids) }
}

// The answer of a load and the answer of the event that joined it, as one answer: the page gets
// the content of the load first, then what changed in it since then.
export function joinAnswers(load, joined) {
  return {
    ...load,
    ...joined,
    streams: contentStreams(load.streams ?? "", joined.joined ?? []) + (joined.streams ?? ""),
    events: [...(load.events ?? []), ...(joined.events ?? [])],
    query: { values: { ...load.query?.values, ...joined.query?.values }, push: [...new Set([...(load.query?.push ?? []), ...(joined.query?.push ?? [])])] },
  }
}

// The streams of a load for the content of some boundaries. A load can also render the components
// around them again, when their data changed: the page has a newer render of them.
function contentStreams(streams, boundaries) {
  const message = document.createElement("template")
  message.innerHTML = streams
  const out = document.createElement("template")
  const inside = new Set()

  for (const stream of message.content.children) {
    const component = /^\[data-phem-c="?([^"\]]+)"?\]$/.exec(stream.getAttribute("targets") ?? "")?.[1]
    if (component === undefined) {
      // A stream of the items of a feed: the id of a feed starts with the id of its component.
      if (inside.has(stream.getAttribute("target")?.split("-")[0])) out.content.append(stream.cloneNode(true))
      continue
    }

    const { content } = stream.querySelector("template")
    for (const id of boundaries) {
      const el = component === id ? null : content.querySelector(`[${FIBER}="${id}"]`)
      if (component !== id && !el) continue

      const own = stream.cloneNode(component === id)
      if (el) {
        const template = document.createElement("template")
        template.content.append(el.cloneNode(true))
        own.setAttribute("targets", `[${FIBER}="${id}"]`)
        own.append(template)
      }

      out.content.append(own)
      inside.add(id)
      for (const each of componentsIn(own.querySelector("template").content)) inside.add(each)
    }
  }

  return out.innerHTML
}
