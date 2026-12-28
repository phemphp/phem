// The source of a change: what made it. The controllers give it in the `source` of the detail of
// their change events, so an app can tell a person from a script or an agent.
//
//     this.dispatch("change", { detail: { value, source: changeSource() } })
//
// The sources are `keyboard`, `mouse`, `touch` and `pen` (a person, from the DOM event that the
// browser dispatches now), `agent` (a step of the agent bridge, see phem_agent.js) and
// `programmatic` (a script: a call of a method, an event that a script dispatched, a change after a
// round trip).
//
// withSource() gives a source to the changes of a function, also when a script dispatches the DOM
// events of the change (as the agent bridge does):
//
//     withSource("agent", () => controller.agent.actions.setValue("fuji"))

let scoped = null

// Runs `fn` with `source` as the source of its changes, and returns its result. The source ends
// with the synchronous part of `fn`: a change after an `await` is `programmatic`.
export function withSource(source, fn) {
  const previous = scoped
  scoped = source

  try {
    return fn()
  } finally {
    scoped = previous
  }
}

// The source of the change that happens now.
export function changeSource() {
  if (scoped !== null) return scoped

  // The DOM event that the browser dispatches now. An event of a script is not trusted.
  const event = globalThis.window?.event
  if (!event?.isTrusted) return "programmatic"

  return eventSource(event)
}

// The pointer types of the sources.
const POINTERS = new Set(["mouse", "touch", "pen"])

// The source of a trusted DOM event.
function eventSource(event) {
  if (POINTERS.has(event.pointerType)) return event.pointerType

  if (event.type.startsWith("key")) return "keyboard"

  // A click with no pointer comes from the keyboard (Enter or Space on a button) or from a screen
  // reader: `detail` is 0.
  if (event.type === "click") return event.detail === 0 ? "keyboard" : "mouse"

  if (event.type.startsWith("touch")) return "touch"
  if (event.type.startsWith("mouse") || event.type === "wheel" || event.type === "contextmenu") return "mouse"

  // Another event (`input`, `change`, `focus`…) comes from the last key or pointer.
  return lastInput
}

// The source of the last key or pointer press of the page.
let lastInput = "keyboard"

globalThis.document?.addEventListener("keydown", () => (lastInput = "keyboard"), { capture: true })
globalThis.document?.addEventListener("pointerdown", (event) => (lastInput = POINTERS.has(event.pointerType) ? event.pointerType : "mouse"), { capture: true })
