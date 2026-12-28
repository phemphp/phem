// The events of the user while the page streams its `<Suspense>` boundaries. The state of the page
// comes at the end of the stream, so the controller starts then. An inline script of the page
// keeps the events until that time (see Phem\Http\EarlyEvents).

// Ends the script, and gives its events: `{event, target, el}`, where `el` is the element of the
// handler (or the field). Their elements lose the loading state that the script showed. With no
// script (a page with no stream), there are no events.
export function takeEarlyEvents() {
  const events = window.phemEarlyEvents?.() ?? []

  for (const { el } of events) {
    el.removeAttribute("aria-busy")
    el.classList.remove("phem-loading")
  }

  return events
}

// Dispatches a copy of each event on its element. The copy of a click does the default action too:
// it checks a checkbox, follows a link or submits a form. An element that left the page with the
// fallback of its boundary gets nothing.
export function dispatchEarlyEvents(events) {
  for (const { event, target } of events) {
    if (target.isConnected) target.dispatchEvent(new event.constructor(event.type, event))
  }
}
