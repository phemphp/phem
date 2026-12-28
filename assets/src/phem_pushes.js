// The pushes of #[Broadcast] (see phem_hub_stream.js): Turbo Streams with the changes of another
// request. A push can change the HTML of the page, make a component stale (see Refreshes), change
// an item of a feed, or show a toast.
//
// The pushes that come while an event runs wait for its end: they come after its morph.

import { FIBER, componentOf } from "./phem_components.js"
import { elementById } from "./phem_find.js"
import { preloadLinks } from "./phem_prefetch.js"
import { afterStreams } from "./phem_stream_render.js"

// The number of the last events of a page whose refreshes it knows (see `#sent`).
const MAX_SENT = 20

// The tokens of the last events of this document (`sender` in the answer), of all its roots and
// also of an event that redirected: a pushed toast with one of them does not show (see
// #takeToast()). A root in a modal sends the event, and the root under it gets the push too.
const senders = new Set()

// The pushes of the roots of this document with events that run now (=> number of events), and the
// pushes whose toasts wait for the events of the other roots: the hub can send the push of an
// event to another root (the page under a modal) before the answer of the event gives its token
// (see showToasts()). The events of a root hold its own pushes (see receive()).
const running = new Map()
const waiting = new Set()

// An event of a root of this document gave its token: its pushed toasts do not show.
export function rememberSender(token) {
  if (!token) return

  senders.delete(token)
  senders.add(token)
  if (senders.size > MAX_SENT) senders.delete(senders.values().next().value)
}

// Before an `append` or a `prepend` of a push: removes each element of the target with the id of
// a new element. Turbo removes only the children of the target, and the items of a list are often
// in a component.
function removeDuplicates(target, stream) {
  for (const el of stream.querySelector("template")?.content.children ?? []) {
    elementById(target, el.id)?.remove()
  }
}

export class Pushes {
  #page
  // The toasts of the pushes, `{ detail, targets, sender, after }`: they show when the page is done
  // with their pushes (see showToasts()).
  #toasts = []
  // The last events of this page with refreshes: the token (`sender` in the answer) => the ids of
  // the fibers that the event rendered (`rendered`). A refresh with the token of one of these
  // events does not render again what the event rendered (see #markRefresh()).
  #sent = new Map()
  // The number of events that run now, and the pushes that wait for them.
  #busy = 0
  #held = []
  // The number of pushes that Turbo renders now.
  #rendering = 0

  // `page` is the `phem` controller of the root.
  constructor(page) {
    this.#page = page
  }

  start() {
    this.#toasts = []
    this.#sent = new Map()
    this.#busy = 0
    this.#held = []
    this.#rendering = 0
    // A page from the Turbo cache can have the mark of its last pushes: it has none now.
    this.showPending()
  }

  // The refresh that waited does not run: Turbo must not cache the mark with the page.
  stop() {
    this.#page.element.removeAttribute("data-phem-push-pending")
  }

  // Whether Turbo renders a push now.
  get rendering() {
    return this.#rendering > 0
  }

  // An event of this root starts: the pushes that come wait for its end. Returns the function that
  // ends it.
  hold() {
    // A restart of the page counts the events of its own run only.
    const run = this.#page.run
    this.#busy++
    running.set(this, (running.get(this) ?? 0) + 1)

    return () => {
      if (running.get(this) > 1) running.set(this, running.get(this) - 1)
      else running.delete(this)

      if (!run.aborted) this.#busy--
      if (!run.aborted && !this.#busy && this.#held.length) {
        this.#held.splice(0).forEach((data) => this.apply(data))
        this.showPending()
      }

      // The roots that wait for this event: each one waits again for the events that still run.
      const others = [...waiting]
      waiting.clear()
      for (const pushes of others) pushes.showToasts()
    }
  }

  // The answer of an event of this page gave its token (`sender`), before the pushes that wait for
  // the event. `rendered` is the ids of the fibers that the event rendered.
  remember(sender, rendered) {
    if (!sender) return

    this.#sent.set(sender, new Set(rendered))
    if (this.#sent.size > MAX_SENT) this.#sent.delete(this.#sent.keys().next().value)
    rememberSender(sender)
  }

  // A push: it waits while an event runs, so it comes after the morph of the event.
  receive(data) {
    if (this.#busy) this.#held.push(data)
    else this.apply(data)
    this.showPending()
  }

  // `data-phem-push-pending` on the root element while the page is not done with its pushes: a
  // push waits for an event, Turbo renders it, its refresh waits or runs, or its toast did not
  // show yet (see showToasts()). A test with a real browser waits until the attribute goes away
  // (see Phem\Test\BrowserHub).
  showPending() {
    this.#page.element.toggleAttribute("data-phem-push-pending", this.#held.length > 0 || this.#rendering > 0 || this.#page.refreshes.waiting > 0 || this.#toasts.length > 0)
  }

  // Renders the Turbo Streams of a push. In the root element, each stream marks the component
  // whose own HTML it changes: the component around the target, or around its parent for an
  // action that changes the parent (remove, replace, before, after).
  apply(data) {
    const message = document.createElement("template")
    message.innerHTML = data
    let refresh = false
    const toasts = []
    // The actions of Phem: they change no HTML, and return whether a component is stale.
    const own = {
      "phem-refresh": (stream, target) => this.#markRefresh(stream, target),
      "phem-feed": (stream) => this.#markFeed(stream),
      "phem-toast": (stream) => this.#takeToast(stream, toasts),
    }

    for (const stream of message.content.querySelectorAll("turbo-stream")) {
      const action = stream.getAttribute("action")
      const target = elementById(this.#page.element, stream.getAttribute("target"))
      const inRoot = target !== null

      if (Object.hasOwn(own, action)) {
        stream.remove()
        refresh = own[action](stream, target) || refresh
        continue
      }

      if (!inRoot) continue

      this.#page.refreshes.mark(["remove", "replace", "before", "after"].includes(action) ? target.parentElement : target)
      if (action === "append" || action === "prepend") removeDuplicates(target, stream)
    }

    if (message.content.querySelector("turbo-stream")) {
      console.debug("[phem] push", data)
      this.#rendering++
      try {
        this.#page.streams.push(message.innerHTML)
      } catch (e) {
        // The push did not render: the page is not busy with it.
        this.#rendering--
        this.showPending()
        throw e
      }
      afterStreams().then(() => {
        this.#rendering--
        this.#page.fields.markDirty()
        this.showPending()
        this.showToasts()
        // The push can show or remove an `onVisible` or an `onPoll` element, and add a
        // `phem:prefetch="mount"` link.
        if (!this.#page.inactive && this.#page.element.isConnected) {
          this.#page.browserEvents.scan()
          preloadLinks(this.#page.element)
        }
      })
    }

    if (refresh) this.#page.refreshes.schedule()
    // A toast waits for the refresh that waits or runs now: of this push, or of a push before it.
    for (const toast of toasts) this.#toasts.push({ ...toast, after: this.#page.refreshes.waiting })
    this.showToasts()
  }

  // Keeps the toast of a push (see Phem\Stream\PageToasts) in `toasts`, for
  // showToasts(). Not a toast of an event of this document (`data-phem-sender`, see `senders`):
  // the event showed its own toasts. Returns false: a toast makes no component stale.
  #takeToast(stream, toasts) {
    const sender = stream.getAttribute("data-phem-sender")
    if (senders.has(sender ?? "")) return false

    try {
      toasts.push({ detail: JSON.parse(stream.getAttribute("data-phem-toast")), targets: stream.getAttribute("targets"), sender })
    } catch (e) {
      console.error("[phem] A pushed toast has no valid detail.", e)
    }

    return false
  }

  // Dispatches the `phem:toast` events of the pushes on the root element, for the `phem-toast`
  // controller, when Turbo rendered the pushes and the refresh that waited when each toast came
  // ended: the toast shows the new page, and its `anchor` can be a new element. A later refresh
  // does not hold it. A toast of the `targets` selector (the instances of a component with
  // #[Broadcast]) shows only when the page has one of them then. A toast with the token of an
  // event (`sender`) also waits while an event of another root of the document runs: it can be
  // the event of the toast (the page in a modal), whose answer did not give its token yet.
  showToasts() {
    if (!this.#toasts.length || this.#rendering > 0 || !this.#page.element.isConnected) return

    // The toasts show in their order: a toast that is not ready holds the toasts after it.
    const others = [...running.keys()].some((pushes) => pushes !== this)
    const isReady = ({ after, sender }) => this.#page.refreshes.hasEnded(after) && (sender === null || !others)
    const waits = this.#toasts.findIndex((toast) => !isReady(toast))
    const ready = waits === -1 ? this.#toasts : this.#toasts.slice(0, waits)
    this.#toasts = waits === -1 ? [] : this.#toasts.slice(waits)
    if (others && this.#toasts.some(({ sender }) => sender !== null)) waiting.add(this)
    this.showPending()

    for (const { detail, targets, sender } of ready) {
      if (senders.has(sender ?? "")) continue
      if (targets !== null && !this.#page.element.querySelector(targets)) continue

      this.#page.element.dispatchEvent(new CustomEvent("phem:toast", { detail, bubbles: true }))
    }
  }

  // Marks the components of a refresh as stale: the component around the target, the components of
  // the `targets` selector (the instances of a component with #[Broadcast]), or the content of the
  // root element for a refresh with neither. A refresh of an event of this page (`data-phem-sender`)
  // skips a component that the event rendered with all the components in it: the refresh would
  // render nothing new. Returns whether one is stale.
  #markRefresh(stream, target) {
    const rendered = this.#sent.get(stream.getAttribute("data-phem-sender") ?? "")
    const fresh = (el) => rendered !== undefined && el !== null && [el, ...el.querySelectorAll(`[${FIBER}]`)].every((c) => rendered.has(c.getAttribute(FIBER)))

    const selector = stream.getAttribute("targets")
    if (selector === null) {
      if (!stream.hasAttribute("target")) return !fresh(this.#page.element.querySelector(`[${FIBER}]`)) && this.#page.refreshes.markContent() !== null
      return !fresh(componentOf(target)) && this.#page.refreshes.mark(target)
    }

    let refresh = false
    for (const component of this.#page.element.querySelectorAll(selector)) {
      if (fresh(component)) continue
      refresh = this.#page.refreshes.mark(component) || refresh
    }

    return refresh
  }

  // A change of a feed in another request (see Phem\Stream\FeedPush), for the instances of the
  // `targets` selector that show the feed. A deleted item leaves the page at once. A new or a
  // changed item goes back to the server with the refresh: the server renders it in the feed with
  // the access rules of this user. A push of an event of this page skips a component that the
  // event rendered: its handler changed the feed. Returns whether one is stale.
  #markFeed(stream) {
    const rendered = this.#sent.get(stream.getAttribute("data-phem-sender") ?? "")
    const name = stream.getAttribute("data-phem-feed")
    const operation = stream.getAttribute("data-phem-feed-op")
    let refresh = false

    for (const component of this.#page.element.querySelectorAll(stream.getAttribute("targets") ?? ":not(*)")) {
      const fiber = component.getAttribute(FIBER)
      const feed = elementById(component, `${fiber}-${name}`)
      if (rendered?.has(fiber) || !feed) continue

      if (operation === "delete") {
        elementById(feed, `${feed.id}-${stream.getAttribute("data-phem-feed-key")}`)?.remove()
        continue
      }

      this.#page.refreshes.addFeedItem(feed.id, stream.getAttribute("data-phem-item"), operation)
      refresh = this.#page.refreshes.mark(component) || refresh
    }

    return refresh
  }
}
