// The DOM events of a page: each one finds the element with its handler, asks (see AskedEvents),
// waits for its debounce or its throttle (see EventTiming), and joins the queue of the events.

import { CALL_EVENT, eventType } from "./phem_event_types.js"
import { isTextLike } from "./phem_form_data.js"
import { handlerElement, liveElement } from "./phem_handlers.js"
import { isComposing, matchesKey } from "./phem_keys.js"
import { payloadOf } from "./phem_payload.js"

// The DOM events whose default action a handler replaces: the browser does not open the dropped
// file, and does not show its own context menu.
const CANCELLED_EVENTS = new Set(["drop", "contextmenu"])

// Whether the browser keeps the default action of a cancelled event: a drop of text with no
// files in a text field or an editable element inserts the text.
function keepsDefault(event) {
  const t = event.target
  return event.type === "drop" && !event.dataTransfer?.files?.length && (isTextLike(t) || t.isContentEditable === true)
}

export class DomEvents {
  #page

  // `page` is the `phem` controller of the root.
  constructor(page) {
    this.#page = page
  }

  dispatch(event) {
    const { element, queue, touched } = this.#page

    // `phem:cancel`: the click stops the events of the handler, with no request.
    if (event.type === "click") {
      const cancel = event.target.closest?.("[data-phem-cancel]")
      if (cancel && element.contains(cancel)) queue.cancel(cancel)
    }

    // An element is a drop target only when its dragover is cancelled: the drop must find its
    // handler, also through a `phem:stop` element (see handlerElement()).
    if (event.type === "dragover" && handlerElement(element, { type: "drop", target: event.target })) event.preventDefault()

    if (event.type === "input" || event.type === "change") touched.mark(event.target)

    const found = handlerElement(element, event)
    if (found) {
      this.#handle(event, found)
      return
    }

    if (event.type === CALL_EVENT) {
      this.#warnNoHandler(event)
      return
    }

    // Its "handler" is the key of the field: the server gets null (see EventRequests).
    const live = liveElement(element, event)
    if (live) this.#schedule(live, "data-phem-live", live.getAttribute("data-phem-bind"), event.type, { type: event.type, live: true })
  }

  #handle(event, { el, attr }) {
    const { asked, element, guard, locks, touched } = this.#page

    const key = event.type === "keydown" || event.type === "keyup"
    // The Enter that chooses a word of an input method (Japanese, Chinese, Korean) is not a key
    // of the user for the page.
    if (key && isComposing(event)) return

    // `phem:key="Enter"`: the other keys do not send the event, and keep their default action.
    const filter = el.getAttribute("data-phem-key-filter")
    if (filter !== null && key && !matchesKey(filter, event)) return

    if (event.type === "submit") event.preventDefault()
    // The first submit of this form, or the first event of a `phem:lock` element, still runs.
    if ((event.type === "submit" || el.hasAttribute("data-phem-lock")) && locks.has(el)) return

    if ((CANCELLED_EVENTS.has(event.type) && !keepsDefault(event)) || el.hasAttribute("data-phem-prevent")) event.preventDefault()

    // The answer of an event redirected, and the page leaves: an event now would run on the
    // server again (a second click on "Save" while the next page loads makes a second order).
    if (guard.leaving) return

    // The detail of a call as it is at the time of the call, as the request sends it: JSON.
    let detail = null
    if (event.type === CALL_EVENT) {
      try {
        detail = JSON.parse(JSON.stringify(event.detail ?? null) ?? "null")
      } catch (e) {
        console.error("[phem] the detail of a phem:call event cannot be JSON: the handler does not run", e, event.target)
        return
      }
    }

    // The payload of the DOM event: after the listeners of `phem:before-queue`, which can change
    // the fields, and before a cancel resets them (see AskedEvents).
    const type = eventType(event)
    const handler = el.getAttribute(attr)
    let payload = null
    const read = () => (payload ??= payloadOf(element, el, event, type, detail))
    const send = () => this.#schedule(el, attr, handler, type, read())

    if (asked.allows(el, handler, event, type, read, send)) send()
    else touched.unmark(event.target)
  }

  #schedule(el, attr, handler, type, payload) {
    const { queue, timing } = this.#page
    timing.schedule(el, attr, handler, type, (ids) => queue.enqueue({ el, attr, handler, payload, ids }))
  }

  #warnNoHandler(event) {
    const stopped = event.target.closest?.("[data-phem-on-call]")
    console.warn(
      stopped && this.#page.element.contains(stopped)
        ? "[phem] a phem:stop element keeps this phem:call event from the onCall handler around it"
        : "[phem] a phem:call event has no onCall handler: dispatch it on the element of the handler, or on an element in it",
      event.target,
    )
  }
}
