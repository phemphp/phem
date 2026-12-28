// Keeps a persistent layout (`#[Component(persistent: true)]`) between the visits of the pages
// that render it.
//
// The server renders the element of a persistent component with its identity
// (`data-phem-persist`: the class, or "<class>@<key>") and, for a class component, its signed
// state (`data-phem-persist-state`, see Phem\State\PersistedState).
//
// - Each request of a visit sends these states in the `X-Phem-Persist` header (also a Turbo form,
//   whose redirect keeps the headers, the prefetches of Turbo and the preloads of
//   phem_prefetch.js): the server renders the layout of the next page with the state of this one.
//   A header above 4 KB is not sent: the layout of the next page starts fresh, with a warning in
//   the console.
// - Each event sends them too, and its answer gives them back signed again (see renewStates()):
//   they get no older than the state of the page.
// - When the new page has the same persistent elements (the same identities, in the same order),
//   the client morphs the `<body>` in place of a replace. So the elements of the layout stay:
//   their scroll, an open menu, a playing `<audio>` and their Stimulus controllers. After the
//   morph, `phem:layout-kept` on `document` tells the phem controller to start again as a new
//   page.
// - The Back and Forward buttons restore a snapshot of the cache. When its layout state is not
//   the state of the current page, the client gets the page from the server with the header, and
//   renders that page in place of the snapshot. When the request fails, the snapshot renders.
// - A page with a persistent element is not a preview of a later visit: its snapshot in the
//   cache can have an old layout state. A restoration visit still uses it.
//
// A persistent element in a modal route (`data-phem-modal-route`) does not count.
//
// The morph needs Turbo 8.0.14 or later (`Turbo.morphBodyElements`). With an older Turbo, the
// visit replaces the body: the layout keeps its state, but not its elements.

import * as Turbo from "@hotwired/turbo"
import { TEMPORARY_ID } from "./phem_ids.js"

export const PERSIST_HEADER = "X-Phem-Persist"
// As Phem\State\PersistedState::MAX_HEADER.
const MAX_HEADER = 4096

const PERSIST = "data-phem-persist"
const PERSIST_STATE = "data-phem-persist-state"
const PLACEHOLDER = "meta[name=turbo-permanent-placeholder][content]"

// True while the morph of a visit runs (see layoutMorphing()).
let morphing = false
// The action of the last visit: Turbo forgets its current visit after the render.
let visitAction = null
// The request of the page of a restored snapshot (see refreshSnapshot()): a newer visit aborts it.
// Turbo makes the render of the newer visit wait for the render of the snapshot.
let refreshing = null

// The persistent elements of a body: not the ones of a modal route.
export function persistentElements(body = document.body) {
  if (!body) return []

  return [...body.querySelectorAll(`[${PERSIST}]`)].filter((el) => !el.closest("[data-phem-modal-route]"))
}

// The value of the header for the current page, or null: no element with a signed state, or more
// than 4 KB (then a warning, and the layout of the next page starts fresh). An event does not warn.
export function persistHeader({ quiet = false } = {}) {
  const entries = new Map()
  for (const el of persistentElements()) {
    const identity = el.getAttribute(PERSIST)
    const state = el.getAttribute(PERSIST_STATE)
    if (identity && state && !entries.has(identity)) entries.set(identity, `${encodeURIComponent(identity)}=${encodeURIComponent(state)}`)
  }

  if (entries.size === 0) return null

  const value = [...entries.values()].join(", ")
  if (value.length > MAX_HEADER) {
    if (!quiet) console.warn(`[phem] the state of the persistent layouts is above ${MAX_HEADER} bytes: the next page renders them fresh`, [...entries.keys()])
    return null
  }

  return value
}

// The identities and the JSON of the layout states of the page, as one text: a preview of a page
// with another text has an old layout state (see phem_applied_answer.js).
export function layoutStates() {
  return persistentElements()
    .map((el) => `${el.getAttribute(PERSIST)}=${stateJson(el)}`)
    .join("\n")
}

// Puts the values that the answer of an event signed again (identity => value) on their
// elements. An element whose state changed since the request keeps its value: the morph of the
// answer gave it a newer one.
export function renewStates(values) {
  for (const el of persistentElements()) {
    const value = values[el.getAttribute(PERSIST)]
    if (typeof value === "string" && jsonOf(value) === stateJson(el)) el.setAttribute(PERSIST_STATE, value)
  }
}

// Whether the morph of a visit runs now: the morph listeners of the phem controller are for the
// morph of an event.
export function layoutMorphing() {
  return morphing
}

// The identities of the persistent elements of a body, in their order.
function identities(body) {
  return persistentElements(body).map((el) => el.getAttribute(PERSIST))
}

function sameIdentities(a, b) {
  return a.length > 0 && a.length === b.length && a.every((identity, i) => identity === b[i])
}

// The JSON of a signed state: the part before the last "|".
function jsonOf(value) {
  const at = value.lastIndexOf("|")

  return at === -1 ? value : value.slice(0, at)
}

function stateJson(el) {
  return jsonOf(el?.getAttribute(PERSIST_STATE) ?? "")
}

// Whether each persistent element of the body has the layout state of the current page.
function sameStates(body) {
  const current = persistentElements()
  const next = persistentElements(body)

  return current.every((el, i) => stateJson(el) === stateJson(next[i]))
}

// The morph matches the elements by their id, and else by their position: the old and the new
// element of an identity get the same temporary id when they do not have the same id. So the
// layout keeps its element also when the new page renders other elements before it, or gives it
// another id. Returns [old element, new element, id of the new page (or null)] for each.
function matchIds(currentBody, newBody) {
  const current = persistentElements(currentBody)
  const next = persistentElements(newBody)
  const marked = []

  current.forEach((el, i) => {
    const other = next[i]
    if (el.id && el.id === other.id) return

    marked.push([el, other, other.getAttribute("id")])
    const id = `${TEMPORARY_ID}persist:${i}:${el.getAttribute(PERSIST)}`
    el.setAttribute("id", id)
    other.setAttribute("id", id)
  })

  return marked
}

// After the morph, the element of each identity has the id of the new page.
function restoreIds(marked) {
  for (const [el, other, id] of marked) {
    for (const element of [el, other]) {
      if (id === null) element.removeAttribute("id")
      else element.setAttribute("id", id)
    }
  }
}

// Turbo puts a placeholder in the new body for each `data-turbo-permanent` element of both pages,
// and moves the element of the page there after the render. A morph does not move it: the new
// body gets a copy of the element in place of the placeholder (the morph keeps the element of the
// page), and after the morph, a placeholder takes the place of the element, so Turbo puts it back
// in the same place.
function holdPermanent(currentBody, newBody) {
  const held = []
  for (const placeholder of newBody.querySelectorAll(PLACEHOLDER)) {
    const id = placeholder.getAttribute("content")
    const el = [...currentBody.querySelectorAll("[data-turbo-permanent][id]")].find((e) => e.id === id)
    if (!el) continue

    placeholder.replaceWith(el.cloneNode(false))
    held.push(el)
  }

  return held
}

function releasePermanent(held) {
  for (const el of held) {
    if (!el.isConnected) continue

    const placeholder = document.createElement("meta")
    placeholder.setAttribute("name", "turbo-permanent-placeholder")
    placeholder.setAttribute("content", el.id)
    el.before(placeholder)
    el.remove()
  }
}

// The render of a visit between two pages with the same persistent elements: a morph of the body.
async function morphLayout(currentBody, newBody) {
  // Turbo clones the page for its cache in a timer that it started before this render. The morph
  // changes the elements of the page, so it waits for the clone: without this, the cache has the
  // new page at the URL of the old one, and the Back button shows it.
  await new Promise((resolve) => setTimeout(resolve))

  const marked = matchIds(currentBody, newBody)
  const held = holdPermanent(currentBody, newBody)
  morphing = true

  try {
    Turbo.morphBodyElements(currentBody, newBody)
  } finally {
    morphing = false
    restoreIds(marked)
    releasePermanent(held)
  }

  document.dispatchEvent(new CustomEvent("phem:layout-kept"))
}

// Gets the current page with the layout state of the page, and puts its body in the body of the
// snapshot. When the request fails, or a newer visit starts, the snapshot stays as it is.
async function refreshSnapshot(newBody) {
  const headers = { Accept: "text/html, application/xhtml+xml" }
  const value = persistHeader()
  if (value) headers[PERSIST_HEADER] = value

  const controller = new AbortController()
  refreshing = controller

  try {
    const response = await fetch(window.location.href, { headers, credentials: "same-origin", signal: controller.signal })
    if (!response.ok || response.redirected || !(response.headers.get("Content-Type") ?? "").includes("text/html")) return

    const html = await response.text()
    if (controller.signal.aborted) return

    const body = new DOMParser().parseFromString(html, "text/html").body
    for (const { name } of [...newBody.attributes]) newBody.removeAttribute(name)
    for (const { name, value } of [...body.attributes]) newBody.setAttribute(name, value)
    newBody.replaceChildren(...body.childNodes)
  } catch (e) {
    if (!controller.signal.aborted) console.warn("[phem] the page with the current layout state did not load: the cached page shows", e)
  } finally {
    if (refreshing === controller) refreshing = null
  }
}

// The pages with a persistent element are not previews (see the header).
document.addEventListener("turbo:load", () => {
  if (persistentElements().length === 0 || document.head.querySelector('meta[name="turbo-cache-control"]')) return

  Turbo.cache.exemptPageFromPreview()
})

document.addEventListener("turbo:visit", (event) => {
  visitAction = event.detail?.action ?? null
  // A newer visit: the snapshot that waits renders as it is, and the newer page renders after it.
  refreshing?.abort()
})

// A render after the visit (the 422 page of a Turbo form) is not part of it.
document.addEventListener("turbo:load", () => {
  visitAction = null
})

// The requests of the visits, of the Turbo forms and of the prefetches of Turbo send the layout
// state. A fetch follows a redirect with the same headers: the page after a form gets them too.
// A frame renders its own part, not a page: Turbo gives its requests the `Turbo-Frame` header. A
// form or a link in a frame that targets `_top` is a visit.
document.addEventListener("turbo:before-fetch-request", (event) => {
  const { fetchOptions, url } = event.detail ?? {}
  if (!fetchOptions || fetchOptions.headers?.["Turbo-Frame"]) return
  if (!url || new URL(url, window.location.href).origin !== window.location.origin) return

  const value = persistHeader()
  if (value) fetchOptions.headers = { ...fetchOptions.headers, [PERSIST_HEADER]: value }
})

document.addEventListener("turbo:before-render", (event) => {
  const newBody = event.detail?.newBody
  if (!newBody || !sameIdentities(identities(document.body), identities(newBody))) return

  // An older Turbo has no morph: the visit replaces the body, but a restored snapshot still gets
  // the current layout state (below).
  if (typeof Turbo.morphBodyElements === "function") {
    const replace = event.detail.render
    event.detail.render = async (currentBody, nextBody) => {
      // The page of the server can have other persistent elements than the snapshot.
      if (sameIdentities(identities(currentBody), identities(nextBody))) await morphLayout(currentBody, nextBody)
      else await replace?.(currentBody, nextBody)
    }
  }

  const action = Turbo.navigator?.currentVisit?.action ?? visitAction
  if (action !== "restore" || sameStates(newBody)) return

  event.preventDefault()
  refreshSnapshot(newBody).finally(() => event.detail.resume())
})
