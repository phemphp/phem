// Modal routes: a click on a `phem:modal` link (`data-phem-modal`) opens the page of the link in a
// modal `<dialog>` over the page, and the URL of the browser becomes the URL of the link.
//
//     <a href="/photos/42" data-phem-modal>…</a>
//
// After the click:
//
//     <dialog data-phem-modal-route aria-label="Photo 42">
//         <button type="button" data-phem-modal-close aria-label="Close">×</button>
//         <div data-controller="phem" data-phem-url-value="http://localhost/photos/42" …>…</div>
//     </dialog>
//
// The module fetches the page with the `X-Phem-Modal: 1` header, and puts the root element of the
// page (`<Root>`) in the dialog, with no document around it: no layout, no header. The root keeps
// its state, so its events work: they go to the URL of the link (the `url` value of the root, see
// phem_controller.js), with the same header (see modalHeaders()): a page that renders less in a
// modal renders the same tree in its events, so its components find their state. The root of the
// page under the modal gets its own URL in its `url` value while the modal is open, so its events
// still go to its page. The title of the document is the title of the page in the modal while the
// modal is open.
//
// The modal has its own history entry: Back closes it, and Forward opens it again. Escape, a tap on
// the backdrop and the close button go back in the history to the page under the modal, also
// after other entries of the modal (a link to another page or to a fragment in the modal). The
// `<Head>` tags of the page in the modal win while it is open (see phem_head.js), and the
// scripts of the page run. A reload, a
// visit and a link that opens in a new tab show the full page of the URL. A `phem:modal` link in
// the modal replaces the page in the modal, with a new history entry.
//
// The page of the link shows in full (a Turbo visit) when its response is not a page of the same
// origin with a root: an error, a redirect to another origin, or a page with no `<Root>`. A click
// with a modifier key, on a link with a `target` or a `download`, or on a link to another origin
// is not a modal route: the browser follows it.
import * as Turbo from "@hotwired/turbo"
import { onBackdropTap } from "./phem_backdrop.js"
import { syncHead } from "./phem_head.js"
import { dialogScrollLock } from "./phem_modal.js"
import { activateScripts } from "./phem_scripts.js"
import { ROOT } from "./phem_find.js"

const LINK = "a[data-phem-modal][href]"
const DIALOG = "data-phem-modal-route"
// The header of the requests of a page in a modal: the fetch of the page, and the events of its root.
const MODAL_HEADER = "X-Phem-Modal"
const URL_VALUE = "data-phem-url-value"
// The stylesheets and the styles of the page in the modal that the document did not have.
const ASSET = "data-phem-modal-asset"
const STYLES = 'link[rel~="stylesheet"], style'
// A `window.confirm()` that gives false in less milliseconds did not show: the browser blocks it.
const BLOCKED_DIALOG = 50

// Whether the root `root` is the root of a page in a modal route.
export function inModalRoute(root) {
  return root.closest(`[${DIALOG}]`) !== null
}

// The headers of a request of the root `root`: the header of a modal for a root in a modal route.
export function modalHeaders(root) {
  return inModalRoute(root) ? { [MODAL_HEADER]: "1" } : {}
}

// A redirect of a handler of the page in the modal to the page under the modal (the same path,
// with no query or the same query, and any fragment) closes the modal, as Back does: the page
// under keeps its state and its query, and the guard of the page in the modal does not ask. A
// redirect with another query visits it. Gives the root of the page under the modal, or null when
// the redirect is a visit.
export function closeModalTo(root, url) {
  if (!open || !open.dialog.open || !open.dialog.contains(root)) return null

  const base = pageRoot()
  const under = new URL(base?.getAttribute(URL_VALUE) ?? open.from.url, window.location.href)
  if (under.origin !== url.origin || under.pathname !== url.pathname) return null
  if (url.search !== "" && url.search !== under.search) return null

  open.leaving = true
  open.dialog.close()

  return base
}

// The open modal: {dialog, from, depth, length, index, leaving, pinned, stop, unlock}, or null. `from` is the page
// under the modal: {base, url, title, index}. The history entries of the modal keep it, with their
// depth: the number of entries of the modal up to this one (`phemModalDepth`). A close goes back
// to the entry of the page under the modal: to its `index` with the Navigation API, or else by the
// depth. `length` is the length of the history at the last change of the depth, and `index` the
// index of the entry of the modal (Navigation API). `leaving` is true after the user confirmed the
// question of a `data-phem-guard`.
let open = null
// The fetch of the page that opens now, or null.
let loading = null

// The key of a history entry of Turbo.
function entryKey(state) {
  return state?.turbo?.restorationIdentifier ?? ""
}

// A URL with no fragment.
function withoutHash(href) {
  const url = new URL(href, window.location.href)
  url.hash = ""
  return url.href
}

// Whether the browser shows the page of the open modal, maybe with another fragment.
function showsModalPage() {
  const url = open.dialog.querySelector(ROOT)?.getAttribute(URL_VALUE)
  return url !== undefined && url !== null && withoutHash(url) === withoutHash(window.location.href)
}

// The index of the history entry of the browser, or null without the Navigation API.
function entryIndex() {
  return window.navigation?.currentEntry?.index ?? null
}

// Goes back in the history to the entry of the page under the modal.
function backToPage() {
  const index = entryIndex()
  const back = index !== null && typeof open.from.index === "number" ? index - open.from.index : open.depth
  window.history.go(-Math.max(back, 1))
}

// Goes back to the entry of the modal after a Back or a Forward that the user cancelled. `entries`
// is the distance with no Navigation API.
function returnToModal(entries) {
  const index = entryIndex()
  const distance = index !== null && open.index !== null ? open.index - index : entries
  if (distance !== 0) window.history.go(distance)
}

// The question of a `data-phem-guard` of the page in the modal (see `phem:leave` in
// phem_controller.js): true when the page can leave, because it has no dirty field and no unsaved
// guard, or the user confirmed. The question is `window.confirm()`: the popstate of Back needs an
// answer at once. A browser that blocks the dialogs (a sandboxed frame, or the user stopped the
// dialogs of the page) gives false at once: the page leaves, so the user is never kept in the modal.
function mayLeave() {
  if (!open || open.leaving) return true

  const detail = {}
  open.dialog.querySelector(ROOT)?.dispatchEvent(new CustomEvent("phem:leave", { detail }))
  if (!detail.message) return true

  const asked = performance.now()
  if (!window.confirm(detail.message) && performance.now() - asked >= BLOCKED_DIALOG) return false

  open.leaving = true

  return true
}

// Closes the dialog when the page can leave. The close goes back in the history (see create()).
function requestClose(dialog) {
  if (mayLeave()) dialog.close()
}

// The key of the history entry of the page that the document shows (Turbo keeps it). With no
// history of Turbo, the entries have no key.
function shownKey() {
  const history = Turbo.navigator?.history
  return history?.started ? history.restorationIdentifier : ""
}

// The URL and the title of the page that the document shows, for a modal that opens again: a
// #[Url] property can have changed them since the modal entry was written. Turbo keeps the URL
// (see updateUrl() of phem_controller.js).
function shownPage() {
  const url = Turbo.session?.view?.lastRenderedLocation?.href
  return url ? { url, title: document.title } : { title: document.title }
}

// The root of the page under the modal.
function pageRoot() {
  for (const root of document.querySelectorAll(ROOT)) if (!root.closest(`[${DIALOG}]`)) return root

  return null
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

  // Turbo does not visit the link, and the browser neither. A link in the modal leaves its page.
  event.preventDefault()
  if (!mayLeave()) return

  const from = open?.from ?? { base: entryKey(window.history.state), url: window.location.href, title: document.title, index: entryIndex() }
  show(link.href, from, { push: true, link })
})

// Back and Forward. The listener runs before the one of Turbo: Turbo does not restore the page
// under the modal, because the document still shows it, and it does not replace the state of a
// history entry of the modal.
function onPopState(event) {
  const from = event.state?.phemModal
  if (open) {
    if (event.state === null && showsModalPage()) {
      // A link to a fragment of the page in the modal: the browser added an entry with no state,
      // or replaced the entry (`data-turbo-action="replace"`), with the same length of the
      // history. It becomes an entry of the modal.
      event.stopImmediatePropagation()
      if (window.history.length !== open.length) open.depth++
      open.length = window.history.length
      open.index = entryIndex()
      window.history.replaceState({ phemModal: open.from, phemModalDepth: open.depth }, "", window.location.href)
    } else if (from?.base === open.from.base) {
      // Another history entry of the same modal: the same page (another fragment) stays. After a
      // close of the user, the history goes on back to the page under the modal.
      event.stopImmediatePropagation()
      const depth = event.state.phemModalDepth ?? 1
      if (!open.dialog.open) {
        backToPage()
      } else if (showsModalPage()) {
        open.depth = depth
        open.index = entryIndex()
      } else if (mayLeave()) {
        open.depth = depth
        show(window.location.href, from, { push: false })
      } else {
        returnToModal(open.depth - depth)
        return
      }

      open.length = window.history.length
    } else if (!from && entryKey(event.state) === open.from.base) {
      // The entry of the page under the modal.
      event.stopImmediatePropagation()
      if (mayLeave()) close()
      else returnToModal(open.depth)
    } else if (mayLeave()) {
      // Another page: Turbo visits it.
      close()
    } else {
      event.stopImmediatePropagation()
      returnToModal(1)
    }

    return
  }

  if (!from) return

  // Forward to a modal of the page that the document shows opens it again. A modal of another
  // page (after a visit from the modal) shows the full page of its URL.
  event.stopImmediatePropagation()
  if (from.base === shownKey()) show(window.location.href, { ...from, ...shownPage() }, { push: false })
  else Turbo.visit(window.location.href, { action: "replace" })
}

// The listeners of `window` run in their order, also a capture listener in Chromium. Turbo starts
// its history when it loads, before this module: its listener moves after this one.
window.addEventListener("popstate", onPopState)
const turboHistory = Turbo.navigator?.history
if (turboHistory?.started && typeof turboHistory.onPopState === "function") {
  window.removeEventListener("popstate", turboHistory.onPopState, false)
  window.addEventListener("popstate", turboHistory.onPopState, false)
}

// A Turbo visit renders a new page: the modal does not stay in the snapshot of the page, nor in
// the new page.
document.addEventListener("turbo:before-cache", () => close({ animate: false }))
document.addEventListener("turbo:before-render", () => close({ animate: false }))

// Fetches the page of `url` and shows its root in the modal over the page `from`. `push` adds a
// history entry.
async function show(url, from, { push, link = null }) {
  loading?.abort()
  const request = new AbortController()
  loading = request
  link?.setAttribute("aria-busy", "true")

  let page = null
  try {
    page = await fetchPage(url, request.signal)
  } catch (e) {
    if (!request.signal.aborted) console.error("[phem] the page of the modal route failed to load", e)
  } finally {
    link?.removeAttribute("aria-busy")
    if (loading === request) loading = null
  }

  if (request.signal.aborted) return

  if (!page) {
    // The user confirmed the question of the guard: the root does not ask it again for the visit.
    if (open?.leaving) open.dialog.querySelector(ROOT)?.dispatchEvent(new CustomEvent("phem:leave", { detail: { confirmed: true } }))
    close()
    Turbo.visit(url, push ? {} : { action: "replace" })
    return
  }

  const depth = push ? (open?.depth ?? 0) + 1 : (window.history.state?.phemModalDepth ?? 1)
  if (push) window.history.pushState({ phemModal: from, phemModalDepth: depth }, "", page.url)
  render(page, from, depth)
}

// The root of the page of `url`, with the elements that a streamed page has after it: {url,
// title, root, streams}, or null when the response is not a page of the same origin with a root.
async function fetchPage(url, signal) {
  const response = await fetch(url, { headers: { Accept: "text/html", [MODAL_HEADER]: "1" }, signal })
  const type = response.headers.get("Content-Type") ?? ""
  if (!response.ok || !type.includes("text/html")) return null

  const final = new URL(response.url || url, window.location.href)
  if (final.origin !== window.location.origin) return null

  final.hash = new URL(url, window.location.href).hash
  const doc = new DOMParser().parseFromString(await response.text(), "text/html")
  const root = doc.querySelector(ROOT)
  if (!root) return null

  // The state and the boundaries of a streamed page come after its root: the controller of the
  // root reads them in the document (see finishStream() in phem_controller.js).
  const streams = root.hasAttribute("data-phem-streaming") ? [...doc.querySelectorAll("template[data-phem-for], template[data-phem-root-state]")] : []

  // The `<Head>` templates of the document of the page: the defaults of its tags (its title).
  const head = [...doc.head.querySelectorAll("template[data-phem-head]")]

  return { url: final.href, title: doc.title, root, streams, head, styles: newStyles(doc) }
}

// The key of a stylesheet: the absolute URL of a `<link>`, or the text of a `<style>`.
function styleKey(el) {
  if (el.localName === "style") return `style:${el.textContent}`

  return new URL(el.getAttribute("href") ?? "", window.location.href).href
}

// The stylesheets in the `<head>` of a fetched page that the document does not have: the page
// can have another document (another layout). The `<Head>` tags are not in the list: they come
// from the templates of the page (see syncHead() in phem_head.js).
function newStyles(doc) {
  // The stylesheets of an earlier page in the modal do not count: render() keeps the ones that
  // this page needs too.
  const have = new Set([...document.querySelectorAll(`:is(${STYLES}):not([${ASSET}])`)].map(styleKey))

  const styles = []
  for (const el of doc.head.querySelectorAll(`:is(${STYLES}):not([data-phem-head])`)) {
    const key = styleKey(el)
    if (have.has(key)) continue

    have.add(key)
    styles.push(el)
  }

  return styles
}

// Shows a fetched page in the modal: a new modal, or the open one with another page.
function render(page, from, depth) {
  const root = document.importNode(page.root, true)
  // The root of the page under the modal keeps its id.
  root.removeAttribute("id")
  root.setAttribute(URL_VALUE, page.url)
  // The scripts of the page run, as in a full load.
  activateScripts(root)
  // The `<Head>` templates of its document go first, as in its page: the templates of the page win.
  const content = [...page.head, root, ...page.streams].map((el) => (el === root ? root : document.importNode(el, true)))
  const titled = content.some((el) => el.matches("template[data-phem-head]") && el.content.querySelector("title")) ||
    [...root.querySelectorAll("template[data-phem-head]")].some((template) => template.content.querySelector("title"))
  if (!titled && page.title) content.unshift(titleTemplate(page.title))

  if (open) {
    for (const el of open.dialog.querySelectorAll(`${ROOT}, template`)) el.remove()

    open.dialog.append(...content)
    // The focus was in the page that went away: it goes to the new page, as at the first open.
    ;(root.querySelector("[autofocus]") ?? open.dialog.querySelector("[data-phem-modal-close]")).focus()
  } else {
    open = create(content, from)
  }

  open.depth = depth
  open.length = window.history.length
  open.index = entryIndex()
  open.leaving = false

  // The stylesheets of the page in the modal, while it is open. A stylesheet of the earlier page
  // that this page needs too stays, so it does not load again.
  const keys = new Set(page.styles.map(styleKey))

  for (const el of document.head.querySelectorAll(`[${ASSET}]`)) {
    if (keys.has(styleKey(el))) keys.delete(styleKey(el))
    else el.remove()
  }

  for (const style of page.styles) {
    if (!keys.has(styleKey(style))) continue

    const copy = document.importNode(style, true)
    copy.setAttribute(ASSET, "")
    document.head.append(copy)
  }

  // The `<Head>` tags of the page in the modal.
  syncHead()
  document.title = page.title || from.title
  if (page.title) open.dialog.setAttribute("aria-label", page.title)
  else open.dialog.removeAttribute("aria-label")
}

// A `<Head>` template with the title of a page that has no `<Head>` title: syncHead() keeps it
// while the modal is open.
function titleTemplate(title) {
  const template = document.createElement("template")
  template.setAttribute("data-phem-head", "0")
  const tag = document.createElement("title")
  tag.textContent = title
  template.content.append(tag)

  return template
}

// Opens a new modal with `content` over the page `from`.
function create(content, from) {
  // The events of the page under the modal still go to its URL.
  const base = pageRoot()
  const pinned = base !== null && !base.hasAttribute(URL_VALUE) ? base : null
  pinned?.setAttribute(URL_VALUE, from.url)

  const dialog = document.createElement("dialog")
  dialog.setAttribute(DIALOG, "")
  const button = document.createElement("button")
  button.type = "button"
  button.setAttribute("data-phem-modal-close", "")
  // The label of the app, in its language: `<Root data-phem-modal-close-label="Cerrar">`.
  button.setAttribute("aria-label", base?.getAttribute("data-phem-modal-close-label") || "Close")
  button.textContent = "×"
  dialog.append(button, ...content)
  // First in the page: an id that is in the two pages (a field of the same component) gives the
  // element of the modal to `getElementById()`, to a `<label for>`, to a `form="…"` and to the
  // lookups of the controllers. The page under the modal is inert while the modal is open.
  document.body.prepend(dialog)

  // Escape, the close button and a tap on the backdrop close the dialog: the history goes back to
  // the page under the modal, and the popstate listener removes the dialog.
  const stop = new AbortController()
  button.addEventListener("click", () => requestClose(dialog), { signal: stop.signal })
  onBackdropTap(dialog, () => requestClose(dialog), stop.signal)
  // Escape: the guard of the page can keep the dialog open.
  dialog.addEventListener("cancel", (event) => mayLeave() || event.preventDefault(), { signal: stop.signal })
  // A page that still loads for the modal does not open after the close.
  dialog.addEventListener("close", () => {
    loading?.abort()
    if (open?.dialog === dialog) backToPage()
  }, { signal: stop.signal })

  const unlock = dialogScrollLock()
  dialog.showModal()

  return { dialog, from, depth: 1, length: window.history.length, index: null, leaving: false, pinned, stop, unlock }
}

// Removes the open modal. With `animate`, the dialog stays until its close transitions end (see
// phem.css). A Turbo render removes it at once: the dialog does not go in the snapshot.
function close({ animate = true } = {}) {
  loading?.abort()
  if (!open) return

  const { dialog, from, pinned, stop, unlock } = open
  open = null
  stop.abort()
  unlock()
  if (dialog.open) dialog.close()
  if (animate) removeAfterTransitions(dialog)
  else dialog.remove()

  // The page under the modal belongs to the URL of the browser again. A #[Url] property that
  // changed while the modal was open gives its URL to the history entry of the page.
  if (pinned?.isConnected) {
    const url = pinned.getAttribute(URL_VALUE)
    pinned.removeAttribute(URL_VALUE)
    if (url && !window.history.state?.phemModal && entryKey(window.history.state) === from.base && url !== window.location.href) replaceUrl(url)
  }

  // The `<Head>` tags and the stylesheets of the page under the modal again. The title of the page
  // under the modal first: syncHead() then puts its current `<Head>` title, when it has one.
  for (const el of document.head.querySelectorAll(`[${ASSET}]`)) el.remove()

  document.title = from.title
  syncHead()
}

// Removes a closed dialog when its close transitions end. While it fades, the page is the page
// again: the dialog is inert, its `<Head>` tags do not count (`data-phem-modal-closing`, see
// phem_head.js), and its elements give up their ids, so `getElementById()` and a `<label for>`
// find the elements of the page. The browser starts a transition when it reads the
// new styles. It waits only for the animations of the dialog and of its backdrop: an animation of
// the page in the modal does not hold the close.
function removeAfterTransitions(dialog) {
  dialog.inert = true
  dialog.setAttribute("data-phem-modal-closing", "")
  for (const el of dialog.querySelectorAll("[id]")) el.removeAttribute("id")

  if (typeof dialog.getAnimations !== "function") return dialog.remove()

  getComputedStyle(dialog).getPropertyValue("opacity")
  const running = dialog.getAnimations({ subtree: true }).filter((animation) => animation.effect?.target === dialog && animation.effect.getTiming().iterations !== Infinity)
  if (running.length === 0) return dialog.remove()

  Promise.allSettled(running.map((animation) => animation.finished)).then(() => dialog.remove())
}

// Gives `url` to the history entry of the page, as updateUrl() of phem_controller.js does.
function replaceUrl(href) {
  const url = new URL(href)
  const history = Turbo.navigator?.history
  if (history) history.replace(url, history.restorationIdentifier)
  else window.history.replaceState(window.history.state, "", url)

  const view = Turbo.session?.view
  if (view) view.lastRenderedLocation = url
}
