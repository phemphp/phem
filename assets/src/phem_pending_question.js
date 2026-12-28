// The question that `phem-confirm` asks with no `message` value.
export const CONFIRM_MESSAGE = "Are you sure?"

// The built-in controllers that ask the user before an event of a handler goes: they listen to
// `phem:before-queue` from connect(), and dispatch `<identifier>:connect` at its end. A lazy
// controller connects after its file loads: until then, its event waits (see allowed() of the
// `phem` controller). `key` is its key in controllers.json. When it does not connect,
// window.confirm() asks the text of its Stimulus value `value`, or `message` with no value. A test
// checks that the controller has this value, with this default.
export const ASKERS = {
  "phem-confirm": { key: "confirm", value: "message", message: CONFIRM_MESSAGE },
}
const SELECTOR = Object.keys(ASKERS).map((id) => `[data-controller~="${id}"]`).join(", ")

// The ms that an event waits for its controller, before window.confirm() asks in its place.
export const ASK_WAIT = 5000

// The events that wait for the controller that asks before they go. Only the closest asking
// element asks (as `phem-confirm` does), so only its controllers count.
export class PendingQuestions {
  #application
  // A handler element → the drop() of its waiting event: one question for each element.
  #waiting = new WeakMap()
  // The asking elements whose events cannot wait (see skip()).
  #skipped = new WeakSet()

  constructor(application) {
    this.#application = application
  }

  // The asking controller that the event of `el` waits for: `{ element, identifier }` of the
  // closest asking element, when a controller that it names is not connected. Null when the
  // closest asking element has its controllers (they ask themselves), or with no asking element.
  find(el) {
    const element = el.closest(SELECTOR)
    if (!element) return null

    const identifiers = (element.getAttribute("data-controller") ?? "").split(/\s+/)
    const identifier = identifiers.find((id) => id in ASKERS && !this.#connected(element, id))

    return identifier ? { element, identifier } : null
  }

  // Waits for the controller of `pending`, for the event of the handler element `el`. `ready()`
  // runs in a microtask after the controller connects (Stimulus connects the controllers of one
  // load in the same task: a question in the middle would stop the others). `timeout(message)`
  // runs after the wait. An abort of `signal` (the event dropped) stops the wait. A newer wait of
  // the same handler element calls the `drop()` of the older event: a double click asks one time,
  // with the latest values.
  wait({ element, identifier }, el, signal, { ready, timeout, drop }) {
    this.#waiting.get(el)?.()
    this.#waiting.set(el, drop)

    const stop = new AbortController()
    const timer = setTimeout(() => {
      stop.abort()
      this.#notConnected(element, identifier, "window.confirm() asks in its place")
      // The value of now: a morph can change it while the event waits.
      timeout(this.#message(element, identifier))
    }, ASK_WAIT)

    stop.signal.addEventListener("abort", () => {
      clearTimeout(timer)
      if (this.#waiting.get(el) === drop) this.#waiting.delete(el)
    }, { once: true })
    element.addEventListener(`${identifier}:connect`, () => {
      stop.abort()
      queueMicrotask(() => signal.aborted || ready())
    }, { signal: stop.signal, once: true })
    signal.addEventListener("abort", () => stop.abort(), { signal: stop.signal, once: true })
  }

  // An event of `pending` that cannot wait (onVisible, onPoll) drops. When the controller does not
  // connect in ASK_WAIT ms, the browser logs it one time for the asking element, as for a click.
  skip({ element, identifier }) {
    if (this.#skipped.has(element)) return

    this.#skipped.add(element)
    setTimeout(() => {
      if (element.isConnected && !this.#connected(element, identifier)) this.#notConnected(element, identifier, "its onVisible and onPoll events drop")
    }, ASK_WAIT)
  }

  #connected(element, identifier) {
    return !!this.#application.getControllerForElementAndIdentifier(element, identifier)
  }

  #message(element, identifier) {
    const { value, message } = ASKERS[identifier]

    return element.getAttribute(`data-${identifier}-${value}-value`) ?? message
  }

  #notConnected(element, identifier, consequence) {
    console.error(`[phem] ${identifier} did not connect in ${ASK_WAIT / 1000} s: is "${ASKERS[identifier].key}" enabled in assets/controllers.json? ${consequence}`, element)
  }
}
