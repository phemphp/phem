// The answer of an event changes the page: its state, its URL, its HTML (Turbo Streams), and the
// browser events of the handler. Or the page leaves with a redirect.

import { watchAnnounce } from "./phem_announce_changes.js"
import { componentRoot } from "./phem_components.js"
import { BROWSER_EVENTS, changesData } from "./phem_event_types.js"
import { keepFlash } from "./phem_flash.js"
import { clearFiles } from "./phem_form_data.js"
import { receiveHistoryToken } from "./phem_history.js"
import { closeModalTo } from "./phem_modal_route.js"
import { layoutStates, renewStates } from "./phem_persist.js"
import { dropPrefetched, preloadLinks } from "./phem_prefetch.js"
import { rememberSender } from "./phem_pushes.js"
import { scrollTargets, scrollToNew } from "./phem_scroll.js"
import { applyStateChanges } from "./phem_state.js"
import { afterStreams } from "./phem_stream_render.js"

// Dispatches the browser events of a handler on an element.
function dispatchEvents(el, events) {
  for (const { name, detail } of events ?? []) el.dispatchEvent(new CustomEvent(`phem:${name}`, { detail, bubbles: true }))
}

export class AppliedAnswer {
  #page
  #sent
  #response
  #data

  // `sent` is the SentEvent, and `data` the JSON of its `response`.
  constructor(page, sent, response, data) {
    this.#page = page
    this.#sent = sent
    this.#response = response
    this.#data = data
  }

  // Resolves after the morph.
  apply() {
    const data = this.#data
    this.#page.error.hide()

    // A handler that cleared the history (`$reply->clearHistory()`): the header stays when a
    // `Clear-Site-Data` header drops the cookie.
    receiveHistoryToken(this.#response.headers.get("X-Phem-Clear-History"), Boolean(data.redirect))

    // The dev-mode check of the server: a component with a render() that is not pure.
    for (const warning of data.warnings ?? []) console.warn("[phem]", warning)

    if (!data.redirect) return this.#render()

    this.#redirect()
  }

  // Whether the event ran a handler that can change data.
  get #changes() {
    return changesData(this.#sent.handler, this.#sent.event)
  }

  // The handler returned a RedirectResponse.
  #redirect() {
    const { element, application, guard } = this.#page
    const data = this.#data

    // Turbo sets window.location for a URL that it cannot visit, so a javascript: URL would run:
    // visit only http(s) URLs.
    const url = new URL(data.redirect, window.location.href)
    if (url.protocol !== "http:" && url.protocol !== "https:") {
      console.error("[phem] redirect to a URL that is not http(s) was blocked", data.redirect)
      this.#sent.failed(this.#response.status)
      return
    }

    // The server got the bound values with the event. `phem:done` comes before the visit, so
    // each `phem:send` gets its `phem:done`.
    guard.leaving = true
    // Before the pushes that wait for this event: the page that leaves does not show its toasts.
    rememberSender(data.sender)
    this.#announceToTabs()
    this.#sent.done({ ok: true, status: this.#response.status, redirect: url.href })
    if (this.#changes) dropPrefetched()

    // A redirect of the page in a modal to the page under it closes the modal. The page under
    // shows the browser events of the handler, and renders again for the new data.
    const under = closeModalTo(element, url)
    if (under) {
      dispatchEvents(under, data.events)
      if (this.#changes) application.getControllerForElementAndIdentifier(under, "phem")?.refreshes.scheduleContent()
      return
    }

    // The next page dispatches the browser events of the handler (see showFlash()). A page of
    // another site does not have a phem root: the events are dropped.
    if (url.origin === window.location.origin) keepFlash(data.events, url.href)
    guard.leave(url.href)
  }

  #render() {
    const { element, fields, morphRules, pushes, refreshes, streams } = this.#page
    const { event, handler, values, formValues, sentAt } = this.#sent
    const data = this.#data

    this.#announceToTabs()
    refreshes.done(this.#sent.marks)
    const stateBefore = this.#page.state
    this.#page.state = applyStateChanges(stateBefore, data.changes ?? {})
    this.#page.signature = data.signature
    // Before the pushes that wait for this event (see Pushes).
    pushes.remember(data.sender, data.rendered ?? [])
    if (data.query) this.#page.updateUrl(data.query, true)
    morphRules.begin(values, formValues, event.type === "submit")

    // Before the morph, so a listener can stop its own changes of the page.
    this.#sent.notify("receive")
    // The layout state before the morph: a preview with another layout state is old (see #after()).
    const layout = layoutStates()
    // Only an event of the user scrolls and announces: not a refresh (the changes of another
    // browser), and not the events of the browser (a boundary that loads, a poll, an element that
    // comes into view).
    const byUser = !event.refresh && !BROWSER_EVENTS.has(event.type)
    const scrolls = byUser ? scrollTargets(element) : null
    // Only the streams of this answer: Turbo takes them while render() runs.
    const announces = byUser ? watchAnnounce() : null
    let rendered
    try {
      rendered = data.streams ? streams.render(data.streams, handler, stateBefore, sentAt) : afterStreams()
    } finally {
      announces?.stop()
    }

    return rendered.then(
      async () => {
        if (event.hot) await this.#page.hot.applyDocument(data)
        morphRules.end()
        fields.resetRejected(this.#sent.bound)
        if (data.clearFiles) clearFiles(event.fileInputs ?? [])
        fields.markDirty()
        if (scrolls) scrollToNew(element, scrolls)
        announces?.announce()

        this.#after(layout)
      },
      (e) => {
        // The render of the answer failed: the event ends as an event that the server did not take.
        morphRules.end()
        this.#sent.failed(this.#response.status)
        throw e
      },
    )
  }

  // After the morph. `layout` is the layout state before it.
  #after(layout) {
    const { boundaries, browserEvents, element } = this.#page
    const data = this.#data

    // The values of the persistent layouts, signed again (see phem_persist.js).
    if (data.persist) renewStates(data.persist)
    // The prefetched pages can show the old data or the old layout state (also after a live
    // event). The morph can add a `phem:prefetch="mount"` link.
    if (this.#changes || layoutStates() !== layout) dropPrefetched()
    else preloadLinks(element)

    // After the morph, so a listener sees the new page.
    dispatchEvents(componentRoot(element, this.#sent.handler), data.events)
    this.#sent.done({ ok: true, status: this.#response.status })

    // The morph can show a new boundary (also in the children of a boundary that loaded), and
    // new `onVisible` and `onPoll` elements.
    boundaries.scan()
    browserEvents.scan()
  }

  // The server ran the handler of an event: the other tabs of this page refresh (see TabSync). Not
  // after a refresh, a `phem:live` event or an event of the browser (a load, a poll, an element
  // that comes into view): they change nothing, and a poll would refresh the other tabs each time.
  // Not after an event that pushed a refresh (`rendered`, not only a toast with a `sender`) while
  // the stream of this page is open: the hub refreshes the other tabs, and the channel would
  // refresh them a second time.
  #announceToTabs() {
    const { hub, tabSync } = this.#page
    if (!tabSync || !this.#changes || (this.#data.rendered && hub.isOpen)) return

    tabSync.announce()
  }
}
