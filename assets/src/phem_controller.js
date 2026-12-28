import * as Turbo from "@hotwired/turbo"
import { Controller } from "@hotwired/stimulus"
// Listens on each page: the keyboard of a field that gets the focus after a server round trip.
import "./phem_keyboard.js"
// Listens on each page: the messages of `$reply->announce()` for screen readers.
import "./phem_announcer.js"
// Listens on each page: the keyboard shortcuts of `phem:shortcut`.
import "./phem_shortcut.js"
// Listens on each page: the `phem:modal` links open their page in a modal.
import "./phem_modal_route.js"
// Listens on each page: clears the Turbo cache of each tab after a logout (`phem_clear_history`).
import "./phem_history.js"
// Listens on each page: keeps the scroll position of `phem:keep-scroll` in each render.
import "./phem_scroll.js"
// Listens on each page: the `phem:prefetch` links.
import { isPreloadedPage, preloadLinks } from "./phem_prefetch.js"
// Listens on each page: keeps a persistent layout between the visits, with a morph of the body.
import "./phem_persist.js"
import { AskedEvents } from "./phem_asked_events.js"
import { BoundFields } from "./phem_bound_fields.js"
import { Boundaries } from "./phem_boundaries.js"
import { BrowserEvents } from "./phem_browser_events.js"
import { DomEvents } from "./phem_dom_events.js"
import { ErrorMessage } from "./phem_error_message.js"
import { EventQueue } from "./phem_event_queue.js"
import { EventSender } from "./phem_event_sender.js"
import { EventTiming } from "./phem_event_timing.js"
import { CALL_EVENT } from "./phem_event_types.js"
import { showFlash, takeFlash } from "./phem_flash.js"
import { UnsavedGuard } from "./phem_guard.js"
import { HotReload } from "./phem_hot_reload.js"
import { HubStream } from "./phem_hub_stream.js"
import { LoadingState } from "./phem_loading.js"
import { Locks } from "./phem_locks.js"
import { MorphRules } from "./phem_morph_rules.js"
import { OfflineEvents } from "./phem_offline_events.js"
import { finishStream } from "./phem_page_end.js"
import { PageStreams } from "./phem_page_streams.js"
import { Pushes } from "./phem_pushes.js"
import { Refreshes } from "./phem_refreshes.js"
import { TabSync } from "./phem_tab_sync.js"
import { TouchedFields } from "./phem_touched_fields.js"
import { followHash, withoutHash, writeQuery } from "./phem_url.js"

// The controller of the root element of a page. It has the state of the page, its URL and its
// lifecycle, and each other job is a class of its own. An event goes through them in this order:
//
// - DomEvents finds the handler of a DOM event. BrowserEvents and Boundaries make the events that
//   have no DOM event.
// - AskedEvents asks before it goes, and EventTiming makes it wait (a debounce, a throttle).
// - EventQueue runs the events one after the other. OfflineEvents keeps the events that wait for
//   the connection.
// - EventSender sends it (SentEvent, EventRequests), and AppliedAnswer changes the page with the
//   answer: PageStreams renders the HTML, and MorphRules keeps what belongs to the client.
//
// HubStream, Pushes and Refreshes have the changes of the other requests.
//
// The parts live as long as the controller. Each start of the page (see connect()) calls their
// `start()`, which forgets the state of an earlier start, and the end calls their `stop()`.

export default class PhemController extends Controller {
  static values = {
    state: String,
    signature: String,
    loadingDelay: { type: Number, default: 200 },
    errorMessage: { type: String, default: "Something went wrong. Please try again." },
    retries: { type: Number, default: 3 },
    retryDelay: { type: Number, default: 500 },
    // The ms that a try of an event waits for the answer: a server that never answers does not
    // keep the queue of the page. 0 waits with no end. An event with files has no timeout.
    timeout: { type: Number, default: 30000 },
    debounce: { type: Number, default: 150 },
    guardMessage: { type: String, default: "You have unsaved changes. Leave the page?" },
    query: Object,
    stream: String,
    // An event sends a state shorter than this with its signature: the server does not cache it.
    // With no value, the server has no cache, and each event sends the state.
    stateInline: { type: Number, default: Infinity },
    // Keep the events that wait for the connection in IndexedDB: the next load of the page sends them.
    offlineQueue: { type: Boolean, default: false },
    // The seconds that the offline queue keeps the events of a page that does not load again (0
    // for no limit). Older events leave the storage of the browser.
    offlineQueueMaxAge: { type: Number, default: 3600 },
    // After an event of the user, the other tabs of the same page refresh (see TabSync).
    syncTabs: { type: Boolean, default: false },
    // The URL of the page of this root, while the browser shows another URL or another root:
    // a page in a modal route, and the page under it (see phem_modal_route.js). With no value,
    // the root belongs to the URL of the browser.
    url: String,
    // The hot reload of `phemc watch`, in debug mode only: `{ url, run, id, document }` (see
    // phem_hot.js). The server renders it only when the watcher runs.
    hot: Object,
  }

  // The signed state of the page and its signature. The server sends them in the `state` and
  // `signature` values of the root, and the controller keeps them here: the attributes leave the
  // page (see takeState()).
  state = ""
  signature = ""

  // A root starts inactive (see connect()). An inactive root keeps the state in its attributes:
  // it has no listener that puts the state back for the snapshot of the Turbo cache (a preloaded
  // page that waits for its refresh, a stream that waits for the end of the page).
  inactive = true

  // The controller of the listeners and the events of this start of the page (see connect()).
  lifetime = null

  // The server render, the end of a stream and a morph of the root (a persistent layout, a Turbo
  // refresh) give a new state and signature in the attributes. The removal of an attribute gives
  // no value.
  stateValueChanged() {
    if (!this.cachingState && !this.inactive) this.takeState()
  }

  signatureValueChanged() {
    if (!this.cachingState && !this.inactive) this.takeState()
  }

  // Moves the state and the signature of the attributes into memory. A big state does not stay in
  // the DOM, and an event does not write them to the DOM again. The snapshot of the Turbo cache
  // gets them back (see #keepForCache()). Each attribute counts alone: a morph can set one before
  // the other.
  takeState() {
    const state = this.element.getAttribute("data-phem-state-value")
    if (state !== null) {
      this.state = state
      this.element.removeAttribute("data-phem-state-value")
    }

    const signature = this.element.getAttribute("data-phem-signature-value")
    if (signature !== null) {
      this.signature = signature
      this.element.removeAttribute("data-phem-signature-value")
    }
  }

  // The URL of the page of this root: its events go to this URL. A value of another origin does
  // not count: the events go only to the origin of the page.
  pageUrl() {
    if (!this.urlValue) return window.location.href

    const url = new URL(this.urlValue, window.location.href)
    if (url.origin === window.location.origin) return url.href

    return window.location.href
  }

  // A `url` value of another origin does not count (see pageUrl()): one error for each new value.
  urlValueChanged(value) {
    if (!value || new URL(value, window.location.href).origin === window.location.origin) return

    console.error("[phem] the url value of a root has another origin: its events go to the URL of the page", value)
  }

  initialize() {
    const root = this.element

    this.fields = new BoundFields(root)
    this.touched = new TouchedFields(root)
    this.locks = new Locks()
    this.loading = new LoadingState(root, () => this.loadingDelayValue)
    this.error = new ErrorMessage(root, () => this.errorMessageValue)
    this.guard = new UnsavedGuard(root, () => this.guardMessageValue)
    this.timing = new EventTiming(root, () => this.debounceValue)
    this.morphRules = new MorphRules(root, this.fields, () => this.pushes.rendering)

    this.domEvents = new DomEvents(this)
    this.browserEvents = new BrowserEvents(this)
    this.boundaries = new Boundaries(this)
    this.asked = new AskedEvents(this)
    this.queue = new EventQueue(this)
    this.offline = new OfflineEvents(this)
    this.sender = new EventSender(this)
    this.streams = new PageStreams(this)
    this.refreshes = new Refreshes(this)
    this.pushes = new Pushes(this)
    this.hub = new HubStream(this)
    this.hot = new HotReload(this)
    this.tabSync = null
  }

  // The signal of this start of the page: it aborts at its end. An answer of an earlier start does
  // not change the page (see SentEvent).
  get run() {
    return this.lifetime.signal
  }

  connect() {
    // One signal for all the listeners of this start: disconnect() removes them with one call.
    this.lifetime?.abort()
    this.lifetime = new AbortController()
    const { signal } = this.lifetime
    this.inactive = true

    // A visit between two pages with the same persistent layout morphs the body: the root element
    // stays, with the URL, the state and the signature of the new page. It starts again as a new
    // page. A root in a modal route belongs to another page.
    document.addEventListener("phem:layout-kept", () => {
      if (!this.element.isConnected || this.element.closest("[data-phem-modal-route]")) return

      this.disconnect()
      this.connect()
    }, { signal })

    if (this.#isReady(signal)) this.#activate(signal)
  }

  disconnect() {
    // The events of this start do not change the page after a stop: also when the next start waits
    // (a preview, a preload, a stream).
    this.lifetime?.abort()
    if (this.inactive) return

    this.hub.stop()
    this.hot.stop()
    this.tabSync?.close()
    this.tabSync = null
    this.refreshes.stop()
    this.pushes.stop()
    this.asked.stop()
    this.timing.stop()
    this.guard.stop()
    this.boundaries.stop()
    this.browserEvents.stop()
    this.error.hide()
    this.offline.stop()

    // An event that still runs does not start the triggers or the polls again (see BrowserEvents).
    this.inactive = true
  }

  // Whether the page can start now. Else it stays inactive, and connects again when it can.
  #isReady(signal) {
    // A preview of Turbo (a page that the browser cached or that a link prefetched) shows until
    // the new page renders: it sends no event and loads no boundary. The root of the new page
    // connects then.
    if (document.documentElement.hasAttribute("data-turbo-preview")) return false

    // A preload that the Back button restored as the page is the same: the client gets the page
    // again (see phem_prefetch.js). A morph of that refresh keeps this element, so Stimulus does
    // not connect it again: the root starts after the refresh.
    if (isPreloadedPage()) {
      document.addEventListener("turbo:load", () => {
        if (!isPreloadedPage()) this.connect()
      }, { signal })

      return false
    }

    if (!this.element.hasAttribute("data-phem-streaming")) return true

    // A streamed page has its state at its end: Stimulus starts after the parse of the page, but
    // an application can start it before. The actions of the root element do nothing before the
    // state.
    if (document.readyState === "loading") {
      document.addEventListener("DOMContentLoaded", () => this.connect(), { signal })
      return false
    }

    if (finishStream(this.element)) return true

    console.error("[phem] the stream of the page failed: the page has no events")
    // The page does not show the browser events of the redirect, and no later page does.
    takeFlash(this.element)
    return false
  }

  #activate(signal) {
    const root = this.element

    // The root is active from now: it takes the state that the server render, the end of a
    // stream or a morph of the root gave to the attribute while it was inactive.
    this.cachingState = false
    this.takeState()
    this.inactive = false

    this.hot.start(signal)
    showFlash(root, this.application)
    // A root that Turbo did not render: a page in a modal, or the boundaries of a stream.
    preloadLinks(root)

    this.queue.start()
    // Before the other events: the events that an earlier load of this page did not send go first.
    this.offline.start(signal)
    this.timing.start()
    this.loading.start()
    this.locks.start()

    // The rules of the morph before the listener of AskedEvents: it reads what they keep.
    this.touched.start(signal)
    this.morphRules.start(signal)
    this.asked.start(signal)
    this.streams.start(signal)
    this.#listen(signal)
    // After followHash(): the guard does not ask for a link that changes only the hash.
    this.guard.start(signal)

    // The first render can drop a value of the URL that does not fit its property: never a new
    // history entry here.
    this.updateUrl(this.queryValue, false)
    this.#showOffline()
    this.fields.markDirty()

    this.boundaries.start()
    this.browserEvents.start()
    this.refreshes.start()
    this.pushes.start()
    this.hub.start()

    // An event of another tab of this page: the content of the root element is stale.
    this.tabSync = this.syncTabsValue && TabSync.supported() ? new TabSync(() => this.refreshes.scheduleContent(), new URL(this.pageUrl()).pathname) : null
  }

  #listen(signal) {
    const root = this.element

    root.addEventListener("focusout", (event) => this.timing.flush(event.target), { signal })

    // The morph of an earlier event sets the attributes of the server render: show the loading
    // state again on an element with an event that still runs, lock a locked control again, and
    // show the offline state again on the root element.
    root.addEventListener("turbo:morph-element", ({ target }) => {
      this.loading.keep(target)
      this.locks.keep(target)
      if (target === root) this.#showOffline()
    }, { signal })

    // A click on a locked button does nothing. The listener is on the document: a button with
    // `form="…"` can be out of the root element.
    document.addEventListener("click", (event) => {
      if (!this.locks.blocksClick(event.target)) return

      event.preventDefault()
      event.stopImmediatePropagation()
    }, { capture: true, signal })

    // The `phem-dirty` class of the bound fields that the user changed, and of the file inputs with
    // files.
    for (const type of ["input", "change"]) root.addEventListener(type, () => this.fields.markDirty(), { signal })
    for (const type of ["online", "offline"]) window.addEventListener(type, () => this.#showOffline(), { signal })

    document.addEventListener("turbo:before-cache", () => this.#keepForCache(), { signal })
    document.addEventListener("turbo:click", followHash, { signal })
  }

  #showOffline() {
    this.element.classList.toggle("phem-offline", !navigator.onLine)
  }

  // The snapshot of Turbo keeps the state and the signature of its render: the Back button restores
  // the page with them. Turbo clones the page in a timer that it starts after this event, so
  // stateValueChanged() and signatureValueChanged() do not take the attributes before. A timer
  // in a timer of now runs after the clone: a root that the visit keeps (a morph of the same
  // page) takes its state again, and a later morph of the root gives its new state.
  #keepForCache() {
    this.cachingState = true
    this.element.setAttribute("data-phem-state-value", this.state)
    this.element.setAttribute("data-phem-signature-value", this.signature)

    setTimeout(() => setTimeout(() => {
      this.cachingState = false
      if (!this.inactive && this.element.isConnected) this.takeState()
    }))
  }

  // data-action="click->phem#dispatch input->phem#dispatch ..." on the root element.
  dispatch(event) {
    if (!this.inactive) this.domEvents.dispatch(event)
    else if (event.type === CALL_EVENT) console.warn("[phem] a phem:call event came before the page has its state, or on a page with no events: the handler does not run", event.target)
  }

  // A build of `phemc watch` (see phem_hot.js).
  hotRefresh() {
    this.hot.refresh()
  }

  // Writes the query of the #[Url] properties into the URL (see writeQuery()). With `canPush`, a
  // changed key in `push` adds a history entry.
  //
  // A root with a `url` value writes the query into this value. When the browser shows this URL
  // (a page in a modal route), the history entry of the modal gets the new URL, and no entry is
  // added. The page under a modal does not change the URL of the browser.
  updateUrl({ values = {}, push = [] } = {}, canPush) {
    const url = new URL(this.pageUrl())
    const changed = writeQuery(url, values)
    if (changed === null) return

    if (this.urlValue) {
      const shown = withoutHash(this.urlValue) === withoutHash(window.location.href)
      this.urlValue = url.href
      if (shown) window.history.replaceState(window.history.state, "", url)
      return
    }

    const pushes = canPush && push.some((name) => changed.includes(name))
    const history = Turbo.navigator?.history
    if (history) {
      if (pushes) history.push(url)
      else history.replace(url, history.restorationIdentifier)
    } else {
      window.history[pushes ? "pushState" : "replaceState"](window.history.state, "", url)
    }

    // Turbo keeps the snapshot of the page for the URL of its last render: the snapshot of this
    // state is for the new URL, not for the URL that loaded the page.
    const view = Turbo.session?.view
    if (view) view.lastRenderedLocation = url
  }

  // Loads the page again, with no question of a `data-phem-guard`. The page under a modal (its
  // URL is not the URL of the browser) loads in a new history entry: the entry of the modal stays.
  reload() {
    const shown = !this.urlValue || withoutHash(this.urlValue) === withoutHash(window.location.href)
    this.guard.leave(this.pageUrl(), shown ? { action: "replace" } : {})
  }
}
