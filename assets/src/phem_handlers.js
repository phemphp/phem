// The element whose handler gets a DOM event (`data-phem-on-<type>`), and the bound field that sends
// its own events (`phem:live`).

import { CALL_EVENT } from "./phem_event_types.js"
import { isTextLike } from "./phem_form_data.js"

// Whether the onChange of an element gets each key of a field, as the `input` event: the element is
// its form, the field is a text field, and the field has no `phem:live` (it sends its own events).
function formTakesKeys(el, field) {
  return el instanceof HTMLFormElement && isTextLike(field) && !field.hasAttribute("data-phem-live")
}

// The closest element with a handler for the event. `phem:stop` keeps the events of an element
// from the handlers around it: the event goes to the element and its content only. Returns
// `{ el, attr }`, where `attr` is the attribute with the id of the handler, or null.
export function handlerElement(root, event) {
  const stop = event.target.closest?.("[data-phem-stop]")
  const find = (name) => {
    const attr = `data-phem-on-${name}`
    const el = event.target.closest?.(`[${attr}]`)
    const found = el && root.contains(el) && !(stop && stop !== el && el.contains(stop))

    return found ? { el, attr } : null
  }

  switch (event.type) {
    // onChange fires on each key of a text input. The onChange of a form gets each key of
    // its text fields too, but not of a `phem:live` field: it sends its own events, and the form
    // gets its native change.
    case "input": {
      const input = find("input")
      if (input) return input

      const change = find("change")
      return change && (isTextLike(change.el) || formTakesKeys(change.el, event.target)) ? change : null
    }
    case "change": {
      const change = find("change")
      return change && !isTextLike(change.el) && !formTakesKeys(change.el, event.target) ? change : null
    }
    // A scroll does not bubble: only the element that scrolls gets it.
    case "scroll":
      return event.target.hasAttribute?.("data-phem-on-scroll") ? find("scroll") : null
    case CALL_EVENT:
      return find("call")
    default:
      return find(event.type)
  }
}

// A bound field with `phem:live`, when no handler gets the event: a text field sends on
// `input`, the other fields on `change`.
export function liveElement(root, event) {
  const el = event.target
  if (!(el instanceof Element) || !el.hasAttribute("data-phem-live") || !el.hasAttribute("data-phem-bind") || !root.contains(el)) return null
  if (event.type !== (isTextLike(el) ? "input" : "change")) return null
  return el
}
