// The browser events of a redirect, for the next page (see phem_applied_answer.js).
//
// - A redirect of an event: the answer has the events. keepFlash() keeps them in
//   `sessionStorage` before the visit. The storage is per tab, and it is not in the DOM: a Turbo
//   snapshot and a copy of the PWA do not have the events. It stays after a full page load.
// - A redirect of a page load, and the toasts of the flash bag of Symfony or of the render of the
//   page: the server renders the events in the `data-phem-flash` attribute of the root element
//   of the page (see Phem\Http\FlashedEvents and Phem\Http\PageRenderer).
//
// takeFlash() gives the events of the two, one time. A Turbo visit to another URL drops the
// kept events: the visit of the redirect did not render a phem root (it was canceled, it was a
// download, or it only changed the hash), so the events must not show on a later page.

const KEY = "phem:flash"

// An entry older than this is from a visit that failed: it is dropped.
const MAX_AGE = 30_000

// The longest wait in ms of the browser events of a redirect for a lazy `phem-toast` controller
// (see showFlash()).
const FLASH_WAIT = 3000

// The entry when `sessionStorage` throws (a private window, a full storage): enough for a Turbo
// visit, which keeps the page of the module.
let memory = null

// Keeps the events of a redirect for the next page: the page of `url`, or with no `url` the next
// page that connects.
export function keepFlash(events, url = null) {
  if (!Array.isArray(events) || events.length === 0) return

  const entry = { at: Date.now(), events, url }

  try {
    sessionStorage.setItem(KEY, JSON.stringify(entry))
    memory = null
  } catch {
    memory = entry
  }
}

// The events for the page of this root element, one time: the events of its `data-phem-flash`
// attribute, then the kept events. A Turbo preview gives none: the real render comes next.
export function takeFlash(root) {
  if (document.documentElement.hasAttribute("data-turbo-preview")) return []

  const events = []
  const attribute = root.getAttribute("data-phem-flash")
  if (attribute !== null) {
    // At once: the Turbo snapshot of the page does not keep the attribute.
    root.removeAttribute("data-phem-flash")
    events.push(...parse(attribute))
  }

  const entry = takeEntry()
  if (entry && Array.isArray(entry.events) && Date.now() - entry.at <= MAX_AGE) events.push(...entry.events)

  return events.filter((event) => event && typeof event.name === "string")
}

// Dispatches the browser events of a redirect to the page of this root, one time, on the root
// element. Stimulus connects the root element before its children: the timer lets the `phem-toast`
// controller and the controllers of the application connect first. A lazy `phem-toast` controller
// loads its module first (at most FLASH_WAIT ms).
export function showFlash(root, application) {
  const events = takeFlash(root)
  if (events.length === 0) return

  const started = Date.now()
  const dispatch = () => {
    const viewports = [...document.querySelectorAll('[data-controller~="phem-toast"]')]
    if (Date.now() - started < FLASH_WAIT && viewports.some((el) => !application.getControllerForElementAndIdentifier(el, "phem-toast"))) {
      setTimeout(dispatch, 20)
      return
    }

    // A fast second visit removed this page: the next page shows the events.
    if (!root.isConnected) {
      keepFlash(events)
      return
    }

    for (const { name, detail } of events) root.dispatchEvent(new CustomEvent(`phem:${name}`, { detail, bubbles: true }))
  }

  setTimeout(dispatch)
}

// Drops the kept events when a Turbo visit goes to another URL than the URL of the redirect.
document.addEventListener("turbo:visit", (event) => {
  const entry = peekEntry()
  if (entry && typeof entry.url === "string" && withoutHash(entry.url) !== withoutHash(event.detail?.url ?? "")) takeEntry()
})

function peekEntry() {
  if (memory) return memory

  try {
    const json = sessionStorage.getItem(KEY)

    return json === null ? null : JSON.parse(json)
  } catch {
    return null
  }
}

function withoutHash(url) {
  try {
    const parsed = new URL(url, window.location.href)
    parsed.hash = ""

    return parsed.href
  } catch {
    return url
  }
}

function takeEntry() {
  if (memory) {
    const entry = memory
    memory = null

    return entry
  }

  try {
    const json = sessionStorage.getItem(KEY)
    if (json === null) return null

    sessionStorage.removeItem(KEY)

    return JSON.parse(json)
  } catch {
    return null
  }
}

function parse(json) {
  try {
    const events = JSON.parse(json)

    return Array.isArray(events) ? events : []
  } catch {
    return []
  }
}
