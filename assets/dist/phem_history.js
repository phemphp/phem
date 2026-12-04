// Clears the history of the browser after the user changes (a logout), in all the tabs: Turbo
// keeps a copy of the recent pages in memory, and the Back button would show a private page
// again.
//
// The response of the logout sets the `phem_clear_history` cookie, with a new token for each
// logout (see Phem\EventListener\ClearHistoryListener). The cookie stays after a redirect and
// after a full page load. When the response also drops the cookies (`Clear-Site-Data`), the token
// comes in the URL of the redirect (removed from the address bar at once), or in the
// `X-Phem-Clear-History` header of the answer of an event (see receiveHistoryToken()).
//
// - The tab of the next page reads the cookie and writes its token to `localStorage`.
// - Each tab keeps the last token that it handled. For another token, it clears its Turbo cache
//   and dispatches `phem:history-cleared` on `document`.
// - The other tabs get the token at once with the `storage` event. A tab that missed the event (a
//   frozen tab, a page from the back/forward cache) checks when it becomes visible, on `pageshow`,
//   and on `popstate`, before the restore of Turbo.
// - A new document has an empty Turbo cache: it takes the current token and clears nothing.
//
// The cookie expires after 60 seconds, and the token in `localStorage` stays: a tab that reads
// them again finds a token that it handled.

import * as Turbo from "@hotwired/turbo"
import { PhemStorage } from "./phem_storage.js"

const COOKIE = "phem_clear_history"

const storage = new PhemStorage("history-cleared")

// The token that this document handled.
let handled = storage.get()

// Clears the Turbo cache when the cookie, the URL or another tab has a new token.
export function checkHistory() {
  const token = cookieToken() ?? urlToken()
  if (token !== null) {
    // The other tabs get it with the `storage` event.
    storage.set(token)
    clearFor(token)

    return
  }

  clearFor(storage.get())
}

// The token of the answer of an event, or null. Before the visit of a redirect, Turbo must not
// keep the page that the visit leaves.
export function receiveHistoryToken(token, redirect = false) {
  if (typeof token !== "string" || token === "") return

  if (redirect) Turbo.cache.exemptPageFromCache()
  storage.set(token)
  clearFor(token)
}

function clearFor(token) {
  if (token === null || token === handled) return

  handled = token
  Turbo.cache.clear()
  // Turbo keeps the page that a visit left one tick after the render starts, and `turbo:load`
  // can come first: a timer of now runs after the timer of Turbo.
  setTimeout(() => Turbo.cache.clear(), 0)
  document.dispatchEvent(new CustomEvent("phem:history-cleared"))
}

function cookieToken() {
  for (const pair of document.cookie.split(";")) {
    const [name, ...value] = pair.trim().split("=")
    if (name === COOKIE && value.length > 0 && value.join("=") !== "") return value.join("=")
  }

  return null
}

// The token of the URL of a redirect, removed from the address bar.
function urlToken() {
  const url = new URL(window.location.href)
  const token = url.searchParams.get(COOKIE)
  if (token === null) return null

  url.searchParams.delete(COOKIE)
  window.history.replaceState(window.history.state, "", url.href)

  return token === "" ? null : token
}

storage.listen(clearFor)

document.addEventListener("turbo:load", checkHistory)
document.addEventListener("visibilitychange", () => {
  if (document.visibilityState === "visible") checkHistory()
})
window.addEventListener("pageshow", checkHistory)
// The capture phase: before the listener of Turbo, which shows the page of its cache.
window.addEventListener("popstate", checkHistory, true)

checkHistory()
