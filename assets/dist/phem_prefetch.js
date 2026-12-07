// The prefetched pages of the links (see `phem:prefetch`).
//
// - On hover (the default), Turbo loads the page of the link under the pointer, and a click uses
//   that request for its visit. The next GET request of Turbo or the `mouseleave` of the link
//   drops it. A Turbo form drops it too, but an event of phem does not use Turbo.
// - A `phem:prefetch="mount"` link (`data-phem-prefetch="mount"`) loads its page when it is in
//   the page: this module puts the page in the snapshot cache of Turbo. A click shows that copy
//   as a preview, then Turbo gets the page again. Turbo's `data-turbo-preload` does not do it:
//   Turbo starts its preloads before phem can mark them (see PRELOAD_HEADER), and it preloads
//   only after a render.
//
// The Back and Forward buttons restore a snapshot of the cache as the page, with no request. A
// preload is only a preview: its body is marked (PRELOADED), and when Turbo restores it as the
// page, the client gets the page again.
//
// After an event of the user runs a handler, the data can change: the prefetched pages are
// dropped, a preload that is still loading is not kept, and the links load their pages again
// after PRELOAD_DELAY with no other change.

import * as Turbo from "@hotwired/turbo"
import { PERSIST_HEADER, persistHeader } from "./phem_persist.js"

const MOUNT = 'a[href][data-phem-prefetch="mount"]'

// The wait after the last change before the links load their pages again: an `onInput` handler
// sends an event for each key.
export const PRELOAD_DELAY = 1000

// The header of a preload: its response does not change the session of the browser (see
// Phem\EventListener\PreloadListener). A new session cookie would make the state of the current
// page invalid.
export const PRELOAD_HEADER = "X-Phem-Preload"

// The attribute of the body of a preloaded snapshot.
export const PRELOADED = "data-phem-preloaded"

// The cache keys (the URL with no hash, as Turbo's toCacheKey()) of the pages that the links
// loaded or load since the last change. A page loads one time: also when Turbo's cache of 10
// snapshots dropped it, so the links do not load their pages again after each answer.
const loaded = new Set()

// The cache keys of the snapshots that this module put in the cache.
const stored = new Set()

// The number of the changes: a preload that started before the last change is not kept.
let generation = 0

let timer = null

whenReady(() => preloadLinks(document.body))
// A visit renders a new page.
document.addEventListener("turbo:load", () => {
  if (isPreloadedPage()) {
    // A page refresh: Turbo does not show the cache again, and gets the page. After the
    // dispatch: Turbo forgets its current visit when `turbo:load` ends, and could not cancel this
    // one for the next click.
    setTimeout(() => {
      if (isPreloadedPage()) Turbo.visit(window.location.href, { action: "replace" })
    }, 0)

    return
  }

  preloadLinks(document.body)
})

// Whether the page is a preloaded snapshot that Turbo restored as the page (not as a preview).
// Its data can be old, and its state can be bound to a session that the browser does not have.
export function isPreloadedPage() {
  return document.body?.hasAttribute(PRELOADED) === true && !document.documentElement.hasAttribute("data-turbo-preview")
}

// Loads the page of each `phem:prefetch="mount"` link in `element` that did not load it yet.
export function preloadLinks(element) {
  // The links load their pages at the end of the wait.
  if (timer !== null) return

  for (const link of element.querySelectorAll(MOUNT)) {
    if (!canPreload(link)) continue

    const url = new URL(link.href)
    const key = cacheKey(url)
    // A snapshot of a visit (for the Back button) stays, as with Turbo's preloads.
    if (loaded.has(key) || (!stored.has(key) && snapshotCache()?.has(url))) continue

    loaded.add(key)
    preload(url, key)
  }
}

// The data changed: drops the prefetched pages. The links load their pages again after
// PRELOAD_DELAY with no other change.
export function dropPrefetched() {
  dropHoverPage()
  generation++

  const cache = snapshotCache()
  for (const key of stored) cache?.evict?.(key)
  stored.clear()
  loaded.clear()

  clearTimeout(timer)
  timer = setTimeout(() => {
    timer = null
    preloadLinks(document.body)
  }, PRELOAD_DELAY)
}

async function preload(url, key) {
  const started = generation

  try {
    const headers = { Accept: "text/html, application/xhtml+xml", "X-Sec-Purpose": "prefetch", [PRELOAD_HEADER]: "1" }
    // The preview has the layout state of now (see phem_persist.js): an event drops it.
    const layout = persistHeader()
    if (layout) headers[PERSIST_HEADER] = layout
    const response = await fetch(url, {
      headers,
      credentials: "same-origin",
      priority: "low",
    })
    // A redirect would show another page as the preview of this URL.
    if (!response.ok || response.redirected || !(response.headers.get("Content-Type") ?? "").includes("text/html")) return

    const html = await response.text()
    const cache = snapshotCache()
    // The data changed while the page loaded, or a visit cached the page.
    if (started !== generation || !cache || (!stored.has(key) && cache.has(url))) return

    const snapshot = Turbo.PageSnapshot.fromHTMLString(html)
    snapshot.element.setAttribute(PRELOADED, "")
    cache.put(url, snapshot)
    stored.add(key)
  } catch (e) {
    // No preview: a click loads the page.
    console.debug("[phem] the preload of a link failed", url.href, e)
  }
}

// The links that Turbo visits and that have a page of their own, as for Turbo's preloads.
function canPreload(link) {
  if (link.origin !== window.location.origin || !["http:", "https:"].includes(link.protocol)) return false
  if (link.pathname + link.search === window.location.pathname + window.location.search) return false
  if (link.hasAttribute("target") || link.hasAttribute("download") || link.hasAttribute("data-turbo-method") || link.hasAttribute("data-turbo-stream")) return false
  // A frame renders its own part, not a page.
  if (link.closest("turbo-frame")) return false

  const turbo = link.closest("[data-turbo]")?.getAttribute("data-turbo")

  return Turbo.session?.drive === false ? turbo === "true" : turbo !== "false"
}

// Turbo drops the page that it prefetched for the link under the pointer on the next GET request
// (see LinkPrefetchObserver). A request on the link tells it, with the URL of the current page,
// which Turbo does not prefetch. A `mouseleave` would also close the hover cards of the link.
function dropHoverPage() {
  const link = document.querySelector("a[href]:hover")
  if (!link) return

  const detail = { url: new URL(window.location.href), fetchOptions: { method: "GET", headers: {} }, resume() {} }
  link.dispatchEvent(new CustomEvent("turbo:before-fetch-request", { bubbles: true, detail }))
}

function snapshotCache() {
  return Turbo.session?.view?.snapshotCache ?? null
}

function cacheKey(url) {
  const key = new URL(url)
  key.hash = ""

  return key.href.replace(/#$/, "")
}

function whenReady(callback) {
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", callback, { once: true })
  } else {
    callback()
  }
}
