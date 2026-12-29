// The `phem:modal` links of each page. The modal itself is in phem_modal_route.js, and it loads
// only for a page that has a `phem:modal` link (see phem_on_demand.js). This module has what each
// page needs before that:
//
// - a click on a link waits for the modal, so the browser does not follow the link;
// - Back and Forward to a history entry of a modal, after a reload of the page, wait for it too;
// - the roots know if they are in a modal.
import * as Turbo from "@hotwired/turbo"
import { loadModalRoute } from "./phem_on_demand.js"

const LINK = "a[data-phem-modal][href]"
export const DIALOG = "data-phem-modal-route"
// The header of the requests of a page in a modal: the fetch of the page, and the events of its root.
export const MODAL_HEADER = "X-Phem-Modal"

// The module of the modal, or null until a link or a history entry needs it.
let route = null
// The last click or history entry that waits for the module, or null.
let waiting = null

// Whether the root `root` is the root of a page in a modal route.
export function inModalRoute(root) {
  return root.closest(`[${DIALOG}]`) !== null
}

// The headers of a request of the root `root`: the header of a modal for a root in a modal route.
export function modalHeaders(root) {
  return inModalRoute(root) ? { [MODAL_HEADER]: "1" } : {}
}

// Closes the modal for a redirect to the page under it (see closeModalTo() in phem_modal_route.js).
// Gives the root of that page, or null when the redirect is a visit.
export function closeModalTo(root, url) {
  return route?.closeModalTo(root, url) ?? null
}

// Calls `use` with the module of the modal: at once when it is there. A newer click or history
// entry, or a visit, drops the ones that wait. When the module does not load, the page of the URL
// shows in full.
async function withRoute(use, url, options = {}) {
  if (route) return use(route)

  const token = (waiting = {})
  try {
    route = await loadModalRoute()
  } catch (e) {
    console.error("[phem] the code of the modal routes failed to load", e)
  }

  if (waiting !== token) return

  waiting = null
  if (route) use(route)
  else Turbo.visit(url, options)
}

// Whether a click on a link opens its page in a modal.
function opensModal(event, link) {
  // An `<a>` of SVG has no URL in `href` (an SVGAnimatedString).
  if (!(link instanceof HTMLAnchorElement)) return false
  if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return false
  if (link.hasAttribute("download") || (link.target && link.target !== "_self")) return false

  return new URL(link.href, window.location.href).origin === window.location.origin
}

document.addEventListener("click", (event) => {
  const link = event.target.closest?.(LINK)
  if (!link || !opensModal(event, link)) return

  // Turbo does not visit the link, and the browser neither.
  event.preventDefault()
  withRoute((modal) => modal.openLink(link), link.href)
})

// Back and Forward. The listener runs before the one of Turbo: Turbo does not restore the page
// under the modal, because the document still shows it, and it does not replace the state of a
// history entry of the modal.
function onPopState(event) {
  if (route) {
    route.onPopState(event)
    return
  }

  waiting = null
  if (!event.state?.phemModal) return

  // No modal opened in this document yet: a reload, then Back or Forward.
  event.stopImmediatePropagation()
  withRoute((modal) => modal.restoreModal(event.state.phemModal), window.location.href, { action: "replace" })
}

// The listeners of `window` run in their order, also a capture listener in Chromium. Turbo starts
// its history when it loads, before this module: its listener moves after this one.
window.addEventListener("popstate", onPopState)
const turboHistory = Turbo.navigator?.history
if (turboHistory?.started && typeof turboHistory.onPopState === "function") {
  window.removeEventListener("popstate", turboHistory.onPopState, false)
  window.addEventListener("popstate", turboHistory.onPopState, false)
}

// A Turbo visit renders a new page: the modal of the page that leaves does not open in it.
document.addEventListener("turbo:before-render", () => (waiting = null))
