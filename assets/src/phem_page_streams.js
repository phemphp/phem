// The Turbo Streams of a root: the ids that its morph matches, its scope while the page has a second
// root, and the view transition of its handler.

import { componentRoot } from "./phem_components.js"
import { elementById, rootOf } from "./phem_find.js"
import { bindIds, componentIds, dropKeyIds, keptElements, keyIds } from "./phem_morph_ids.js"
import { afterStreams, renderStreamMessage } from "./phem_stream_render.js"

// The attribute of the streams of a root while the page has a second root (a page in a modal
// route, see phem_modal_route.js): the root finds their targets in its own element.
const SCOPE = "data-phem-scope"
let scopes = 0

// Marks each stream of `streams` (HTML) with the scope of a root.
function scopeStreams(streams, scope) {
  const template = document.createElement("template")
  template.innerHTML = streams
  for (const stream of template.content.querySelectorAll("turbo-stream")) stream.setAttribute(SCOPE, scope)

  return template.innerHTML
}

// The targets of a stream in `root` (the root itself or an element in it), as Turbo finds them in
// the document.
function targetsIn(root, stream) {
  const id = stream.getAttribute("target")
  if (id) {
    const el = elementById(root, id)
    return el ? [el] : []
  }

  const selector = stream.getAttribute("targets")
  if (!selector) return []

  return [...(root.matches(selector) ? [root] : []), ...root.querySelectorAll(selector)]
}

// The targets of a stream out of all the roots of the page (the layout of the document), as Turbo
// finds them in the document.
function targetsOutOfRoots(stream) {
  const id = stream.getAttribute("target")
  if (id) {
    const el = document.getElementById(id)
    return el && !rootOf(el) ? [el] : []
  }

  const selector = stream.getAttribute("targets")
  if (!selector) return []

  return [...document.querySelectorAll(selector)].filter((el) => !rootOf(el))
}

export class PageStreams {
  #page
  // The mark of the streams of this root (see SCOPE)
  #scope = ""
  // The state before the event whose streams render now
  #stateBefore = null

  // `page` is the `phem` controller of the root.
  constructor(page) {
    this.#page = page
  }

  start(signal) {
    this.#scope = String(++scopes)

    // The scope first: the morph reads the targets.
    document.addEventListener("turbo:before-stream-render", (event) => this.#scopeTargets(event), { signal })
    document.addEventListener("turbo:before-stream-render", (event) => this.#keyMorph(event), { signal })
  }

  // Renders the streams of a push.
  push(streams) {
    renderStreamMessage(this.#scoped(streams))
  }

  // Renders the streams of an answer, in a view transition when the component of the handler opts
  // in. `stateBefore` is the state before the event, and `sentAt` the time of its request. Resolves
  // after the morph.
  render(streams, handler, stateBefore, sentAt) {
    const root = this.#page.element
    // Each stream of this answer renders with the time of its request: another answer can render
    // at the same time.
    const stamp = (event) => {
      const render = event.detail.render
      event.detail.render = async (element) => {
        root.phemSentAt = sentAt
        try {
          await render(element)
        } finally {
          if (root.phemSentAt === sentAt) root.phemSentAt = null
        }
      }
    }

    // Turbo dispatches `turbo:before-stream-render` while it takes the streams (see #keyMorph()).
    this.#stateBefore = stateBefore
    document.addEventListener("turbo:before-stream-render", stamp)
    try {
      return this.#renderAnswer(streams, handler)
    } finally {
      document.removeEventListener("turbo:before-stream-render", stamp)
      this.#stateBefore = null
    }
  }

  #renderAnswer(streams, handler) {
    const root = this.#page.element
    const el = componentRoot(root, handler).closest("[data-phem-transition]")
    streams = this.#scoped(streams)
    if (!el || !root.contains(el) || !document.startViewTransition || window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
      renderStreamMessage(streams)
      return afterStreams()
    }

    // Turbo renders each stream after the next repaint, but the page must not change before the
    // transition captures it. Take the render of each stream, and run them all in the update of
    // one transition.
    const renders = []
    let transition = null
    const take = (event) => {
      const { newStream, render } = event.detail
      renders.push(() => render(newStream))
      event.detail.render = () => transition.updateCallbackDone
    }

    document.addEventListener("turbo:before-stream-render", take)
    try {
      renderStreamMessage(streams)
    } finally {
      document.removeEventListener("turbo:before-stream-render", take)
    }

    const update = () => Promise.all(renders.map((render) => render()))
    const type = el.dataset.phemTransition
    const types = type && type !== "true" ? type.split(/\s+/) : []

    try {
      transition = document.startViewTransition({ update, types })
    } catch {
      // A browser without transition types takes only the update function.
      transition = document.startViewTransition(update)
    }

    // A transition that the browser skips (a hidden tab, a new transition) rejects `ready`. The
    // update still runs, so the morph is not an error.
    transition.ready.catch(() => {})

    return transition.updateCallbackDone
  }

  // The streams of this root, with its scope while the page has a second root (see #scopeTargets()).
  #scoped(streams) {
    return this.#page.urlValue ? scopeStreams(streams, this.#scope) : streams
  }

  // While the page has a second root (a modal route), each stream of this root finds its targets
  // in this root (see #scoped()), and else out of all the roots (the layout of the document) for
  // the root under the modal, never in the other root: it can have elements with the same ids or
  // the same components.
  #scopeTargets(event) {
    const stream = event.detail.newStream
    if (stream.getAttribute(SCOPE) !== this.#scope) return

    // The layout belongs to the page under the modal: a push of both roots changes it once.
    const root = this.#page.element
    const own = targetsIn(root, stream)
    const targets = own.length || root.closest("[data-phem-modal-route]") ? own : targetsOutOfRoots(stream)
    Object.defineProperty(stream, "targetElements", { value: targets, configurable: true })
  }

  // The morph matches the elements by their id, and else by their position. While the morph of a
  // stream runs, each component and each element with a `key` and no id has an id from its fiber
  // id or its key, in the page and in the server render. So a component or a list item keeps its
  // element (its client attributes, its focus, its JS library) when an item before it goes away.
  // Each bound field gets an id from its key (see bindIds()): the field that the user edits keeps
  // its element, its focus and its value. Two lists with the same keys and no id between them and
  // their component get the same ids: the morph ignores these ids, and matches their items by
  // position. The placeholders of the components that the server did not render again become
  // copies of their elements. Before the `take` of #renderAnswer(), which runs this render.
  #keyMorph(event) {
    const root = this.#page.element
    const stream = event.detail.newStream
    if (stream.getAttribute("method") !== "morph") return

    // A stream of another root: its own root finds its targets. A stream with no target is not a
    // morph of this page.
    const scope = stream.getAttribute(SCOPE)
    if (scope !== null && scope !== this.#scope) return
    if (!stream.hasAttribute("target") && !stream.hasAttribute("targets")) return

    const target = stream.targetElements[0]
    if (!target || !root.contains(target)) return

    // The state before the event, for the runs of kept components: the controller sets the new
    // state before it renders the streams.
    const state = this.#stateBefore ?? this.#page.state
    const render = event.detail.render
    event.detail.render = async (element) => {
      const content = stream.templateElement.content
      componentIds(target)
      if (!keptElements(content, root, state)) {
        dropKeyIds(root)
        console.error("[phem] the page does not have a run of components that the server kept: the page loads again")
        this.#page.reload()
        return
      }

      componentIds(content)
      keyIds(target, target)
      keyIds(content, target)
      bindIds(target)
      bindIds(content)

      try {
        await render(element)
      } finally {
        dropKeyIds(root)
      }
    }
  }

}
