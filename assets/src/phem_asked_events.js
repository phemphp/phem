// The question before an event goes: the cancelable `phem:before-queue`, the events that a listener
// holds, and the events that wait for a lazy controller that asks.

import { resetField } from "./phem_bound_fields.js"
import { notify } from "./phem_components.js"
import { PendingQuestions } from "./phem_pending_question.js"
import { layoutMorphing } from "./phem_persist.js"

// The events that a listener of `phem:before-queue` cancelled, and that its `detail.resume()` can
// send later (see AskedEvents). A morph or a removal of the element drops its event, and aborts its
// `detail.signal`: the fiber id of a component comes from its index, so after a morph the handler
// can belong to another component, and the event would run on the wrong one. A Turbo visit drops
// all the events when Turbo caches the page (`turbo:before-cache`).
class HeldEvents {
  #held = new Set()

  // Holds the event of `el`: `hold` aborts when it drops. Returns the function that releases it.
  add(el, hold) {
    const entry = { el, hold }
    this.#held.add(entry)

    return () => this.#held.delete(entry)
  }

  // Drops the events whose element passes `test`.
  drop(test) {
    for (const entry of this.#held) {
      if (!test(entry.el)) continue

      this.#held.delete(entry)
      entry.hold.abort()
    }
  }
}

export class AskedEvents {
  #page
  #held = new HeldEvents()
  // The events that wait for the lazy controller that asks before they go (see allows()).
  #questions

  // `page` is the `phem` controller of the root.
  constructor(page) {
    this.#page = page
    this.#questions = new PendingQuestions(page.application)
  }

  start(signal) {
    this.#held = new HeldEvents()
    this.#questions = new PendingQuestions(this.#page.application)

    // A morph or a removal of the element of a held event drops it (see HeldEvents).
    this.#page.element.addEventListener("turbo:before-morph-element", (event) => this.#onMorph(event), { signal })
    // A stream that does not morph (a push that removes or replaces an element) drops the events of
    // the elements that left the page.
    document.addEventListener("turbo:before-stream-render", (event) => this.#onStream(event), { signal })
    // Turbo caches the page before a visit renders a new page: no answer can send a held event
    // now. Its signal aborts before Turbo clones the page, so a question of the event (a
    // `phem-confirm` dialog) closes, and the snapshot does not show it.
    document.addEventListener("turbo:before-cache", () => this.stop(), { signal })
  }

  // Drops all the held events.
  stop() {
    this.#held.drop(() => true)
  }

  // Dispatches the cancelable `phem:before-queue` on the element of a handler, before its event goes.
  // A listener that cancels it (as `phem-confirm` does) stops the event: the DOM event does not do
  // its default action, and a field that changed gets the value of the server render again.
  //
  // A built-in controller that asks (`phem-confirm`, see phem_pending_question.js) can be lazy:
  // when the closest asking element does not have it yet, the event waits as a cancelled one.
  // `phem:before-queue` goes when the controller connects, and its listener asks then. When it
  // does not connect in ASK_WAIT ms, `window.confirm()` asks in its place. With `wait: false` (an
  // event of the browser, see BrowserEvents), such an event drops at once, as after a "no".
  //
  // `detail.resume()` sends the event that the listener cancelled, later (for example after the
  // user confirms in a `<dialog>`): with the payload of the DOM event, and with no new
  // `phem:before-queue`. It sends the event one time only. It does nothing when the event was not
  // cancelled, when it dropped, or when the page has no events. In the dispatch, it undoes the
  // cancel: the event goes as if no listener cancelled it. `detail.signal` aborts when the event
  // drops (see HeldEvents): then resume() does nothing.
  //
  // `detail.drop()` drops the event that the listener cancelled: the user said no. The event
  // drops, as after a morph of its element: `detail.signal` aborts, and the element gets
  // `phem:drop`, so a `phem-optimistic` change of the DOM event goes back.
  allows(el, handler, event, type, read, send, { wait = true } = {}) {
    const page = this.#page
    const root = page.element
    const hold = new AbortController()
    let before = null
    // The event waits for the controller that asks (see PendingQuestions).
    let waiting = false
    let dispatching = false
    let resumed = false
    let release = () => {}
    const held = () => waiting || !!before?.defaultPrevented
    hold.signal.addEventListener("abort", () => {
      release()
      notify(root, el, handler, "drop")
    }, { once: true })
    const drop = () => {
      if (!resumed && held()) hold.abort()
    }
    const resume = () => {
      // The page leaves after a redirect: the held event does not go (see dispatch() of the controller).
      if (page.guard.leaving && !resumed && held()) hold.abort()
      if (resumed || !held() || hold.signal.aborted || page.inactive || !el.isConnected) return
      // The first submit of this form, or the first event of a `phem:lock` element, still runs.
      if ((event.type === "submit" || el.hasAttribute("data-phem-lock")) && page.locks.has(el)) return

      resumed = true
      release()
      if (!dispatching) send()
    }

    // The event cannot go any more: no question for it.
    const gone = () => page.guard.leaving || page.inactive || !el.isConnected
    // Sends a waiting event that the user accepted. When resume() refuses it (a lock that came
    // while it waited), it drops, so a `phem-optimistic` change goes back.
    const accept = () => {
      resume()
      if (!resumed) hold.abort()
    }

    // Dispatches `phem:before-queue`. True when no listener holds the event.
    const ask = () => {
      before = new CustomEvent("phem:before-queue", { detail: { handler, type, resume, drop, signal: hold.signal }, bubbles: true, cancelable: true })
      dispatching = true
      const allowed = el.dispatchEvent(before) || resumed
      dispatching = false

      return allowed
    }

    const pending = this.#questions.find(el)
    if (pending && !wait) {
      this.#questions.skip(pending)
      return false
    }

    if (pending) {
      waiting = true
      this.#questions.wait(pending, el, hold.signal, {
        // The controller connected: its listener asks now. `waiting` stays true in the dispatch,
        // so a resume() of the listener counts.
        ready: () => {
          if (gone()) {
            hold.abort()
          } else if (ask()) {
            // resume() in the dispatch did the checks. Else no listener held it: it goes, with
            // the checks of resume().
            if (resumed) send()
            else accept()
          }

          waiting = false
        },
        timeout: (message) => {
          if (gone()) hold.abort()
          else if (window.confirm(message)) accept()
          else drop()

          waiting = false
        },
        drop,
      })
    } else if (ask()) {
      return true
    }

    // resume() sends the values of the DOM event, from before the reset of the field.
    read()
    // A listener that dropped the event in the dispatch (`window.confirm()` said no).
    if (!hold.signal.aborted) release = this.#held.add(el, hold)

    event.preventDefault()
    if (event.type === "input" || event.type === "change") {
      // The field that changed: the element, or a field of a form with the handler. All the radio
      // buttons of the group: the radio button that was checked is checked again.
      const field = el instanceof HTMLFormElement ? event.target : el
      const radios = field.type === "radio" && field.name ? [...(field.form ?? root).querySelectorAll('input[type="radio"]')].filter((r) => r.name === field.name) : [field]
      radios.forEach(resetField)
      page.fields.markDirty()
    }

    return false
  }

  #onMorph(event) {
    if (layoutMorphing()) return

    const target = event.target
    const removed = !event.detail.newElement
    // An item that the feed keeps (see MorphRules) stays in the page.
    if (removed && event.defaultPrevented) return

    this.#held.drop((el) => el === target || (removed && target.contains(el)))
  }

  #onStream(event) {
    const render = event.detail.render
    event.detail.render = async (element) => {
      try {
        await render(element)
      } finally {
        this.#held.drop((el) => !el.isConnected)
      }
    }
  }
}
