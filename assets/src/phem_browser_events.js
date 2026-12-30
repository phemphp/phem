// The events that the browser sends with no action of the user: the load of a <Suspense>, a poll, an
// element that becomes visible. The server and the tester have the same list (BROWSER_EVENTS in
// Phem\Http\EventPayload).
export const BROWSER_EVENTS = new Set(["load", "poll", "visible"])
