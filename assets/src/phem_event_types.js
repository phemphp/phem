// The types of the events of a page: the DOM events that call a handler, and the events that the
// `phem` controller makes itself.

// The events that the browser sends with no action of the user (see scrollToNew() and
// watchAnnounce()). The server has the same list (Phem\Http\EventPayload::BROWSER_EVENTS).
export const BROWSER_EVENTS = new Set(["load", "poll", "visible"])

// An event of the user that ran a handler, which can change data: not a refresh (no handler), a
// `phem:live` event (only the bound values), or an event of the browser (see BROWSER_EVENTS).
export function changesData(handler, event) {
  return handler !== null && !event.live && !BROWSER_EVENTS.has(event.type)
}

// The event that JS code dispatches to call the `onCall` handler of its element (or of an
// ancestor), with its detail: the handler gets it in `$e->detail`. The handler event is `call`.
export const CALL_EVENT = "phem:call"

// The type of the handler event of a DOM event: `call` for `phem:call`.
export function eventType(event) {
  return event.type === CALL_EVENT ? "call" : event.type
}

// The DOM event of a refresh: an event with no handler.
export const REFRESH_EVENT = { type: "refresh", value: null, checked: null, key: null, form: null, refresh: true }
