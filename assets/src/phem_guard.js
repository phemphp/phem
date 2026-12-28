// The question before the page leaves with unsaved changes (`data-phem-guard`, see docs/forms.md),
// and the visits that the controller itself starts (a redirect or a reload), which ask nothing.

import * as Turbo from "@hotwired/turbo"
import { DIRTY_FIELDS, isDirty } from "./phem_bound_fields.js"
import { DialogQuestion } from "./phem_dialog_question.js"

// Whether the server marks a `data-phem-guard` element unsaved: `data-phem-guard-unsaved` with
// any value but "false" (`data-phem-guard-unsaved={{ false }}` renders "false").
function isUnsaved(guard) {
  return guard.hasAttribute("data-phem-guard") && ![null, "false"].includes(guard.getAttribute("data-phem-guard-unsaved"))
}

export class UnsavedGuard {
  // True when the controller itself leaves the page (a redirect or a reload): no question, and
  // no event (see dispatch() of the controller).
  leaving = false

  #root
  #defaultMessage
  // The URL of the visit that leaves the page, when it is known
  #leavingTo = null
  // The question of a guard in a `<dialog>`, while it asks (see #askDialog())
  #question = null
  // The URL of the link visit that the user confirmed in the dialog: it asks nothing.
  #passed = null
  // The URL of the visit that the user confirmed: when Turbo starts it, the page leaves. A visit
  // that another listener cancels does not start, so the guard asks again.
  #confirmed = null

  // `defaultMessage()` gives the question of a guard with no text of its own.
  constructor(root, defaultMessage) {
    this.#root = root
    this.#defaultMessage = defaultMessage
  }

  start(signal) {
    this.leaving = false
    this.#leavingTo = null
    this.#question = null
    this.#passed = null
    this.#confirmed = null

    this.#root.addEventListener("phem:leave", (event) => this.#onLeave(event), { signal })
    window.addEventListener("beforeunload", (event) => this.#onUnload(event), { signal })
    document.addEventListener("turbo:click", (event) => this.#onClick(event), { signal })
    document.addEventListener("turbo:before-visit", (event) => this.#onVisit(event), { signal })
    document.addEventListener("turbo:visit", (event) => this.#onStart(event), { signal })
    // A visit that ends with this root in the page did not leave it: a morph refresh of Turbo (a
    // redirect to the same page, a reload) or a visit of an anchor of the page keeps the root.
    document.addEventListener("turbo:load", () => {
      if (this.#root.isConnected) this.leaving = false
    }, { signal })
    // The dialog closes before Turbo clones the page: the snapshot does not show it.
    document.addEventListener("turbo:before-cache", () => this.stop(), { signal })
  }

  // Whether the dialog of a guard asks now.
  get asking() {
    return this.#question !== null
  }

  // Closes the dialog that asks.
  stop() {
    this.#question?.abort()
  }

  // Visits a URL, and sends no event until the page leaves (see dispatch() of the controller). A listener of
  // `turbo:before-visit` that cancels the visit keeps the page: its events work again.
  leave(url, options) {
    this.leaving = true
    this.#leavingTo = new URL(url, window.location.href)
    let before = null
    const listen = (event) => (before = event)
    document.addEventListener("turbo:before-visit", listen, { once: true })

    try {
      if (options) Turbo.visit(url, options)
      else Turbo.visit(url)
    } finally {
      document.removeEventListener("turbo:before-visit", listen)
    }

    if (before?.defaultPrevented) this.leaving = false
  }

  // The `data-phem-guard` element that asks before the page leaves, or null: the closest guard of
  // a dirty bound field or file input (the server does not have its value yet), else a guard that
  // the server marks unsaved with `data-phem-guard-unsaved` (it has the values, but they are not
  // saved).
  find() {
    for (const field of this.#root.querySelectorAll(DIRTY_FIELDS)) {
      const guard = field.closest("[data-phem-guard]")
      if (guard && this.#root.contains(guard) && isDirty(field)) return guard
    }

    for (const guard of [this.#root, ...this.#root.querySelectorAll("[data-phem-guard-unsaved]")]) {
      if (isUnsaved(guard)) return guard
    }

    return null
  }

  // The browser asks before it unloads the page: a page cannot show its own question.
  #onUnload(event) {
    if (this.leaving) {
      // A redirect to a file of the app (a download) does not unload the page: the page stays,
      // so its events and its guard work again. A page of another site (a payment) unloads the
      // page: the page sends no event while it loads.
      if (this.#leavingTo?.origin === window.location.origin) setTimeout(() => (this.leaving = false))
      return
    }

    if (!this.find()) return

    event.preventDefault()
    event.returnValue = ""
  }

  // A click on a Turbo link asks in the dialog of the guard: the options of its visit are known,
  // so the visit can start again after a confirm.
  #onClick(event) {
    if (event.defaultPrevented || this.leaving) return

    const guard = this.find()
    if (guard && this.#askDialog(guard, event.target, event.detail.url)) {
      // Turbo follows no link, and the browser neither.
      event.preventDefault()
      event.detail.originalEvent?.preventDefault()
    }
  }

  // Any other visit (a script, a Turbo form) asks with `window.confirm()`: its options are not
  // known, so the guard cannot start it again.
  #onVisit(event) {
    if (this.leaving) return

    const { url } = event.detail
    const passed = this.#passed === url
    this.#passed = null
    this.#confirmed = passed ? url : null
    if (passed) return

    const guard = this.find()
    if (!guard) return

    if (window.confirm(this.#messageOf(guard))) this.#confirmed = url
    else event.preventDefault()
  }

  #onStart(event) {
    if (null === this.#confirmed || event.detail?.url !== this.#confirmed) return

    this.leaving = true
    this.#leavingTo = new URL(this.#confirmed, window.location.href)
  }

  // A modal route asks before the page in it leaves (see mayLeave() in phem_modal_route.js):
  // the message of the guard of a dirty field, or of an unsaved guard.
  #onLeave(event) {
    // The user confirmed: no other question until the page leaves.
    if (event.detail.confirmed) {
      this.leaving = true
      this.#leavingTo = null
      return
    }

    const guard = this.find()
    if (guard) event.detail.message = this.#messageOf(guard)
  }

  #messageOf(guard) {
    return guard.getAttribute("data-phem-guard") || this.#defaultMessage()
  }

  // Asks the question of a guard in the `<dialog>` of its `data-phem-guard-dialog` selector (see
  // phem_dialog_question.js), with the label `data-phem-guard-accept`, for a click on `link`. When
  // the user confirms, the link loads with the options that Turbo gives it (see Turbo's
  // followedLinkToLocation()), and no second question. False when the guard has no dialog, or
  // when the dialog cannot ask: `window.confirm()` asks on `turbo:before-visit`.
  #askDialog(guard, link, url) {
    const question = DialogQuestion.find(guard.getAttribute("data-phem-guard-dialog"), "data-phem-guard")
    if (!question) return false

    const action = ["advance", "replace", "restore"].find((a) => a === link.getAttribute("data-turbo-action")) ?? "advance"
    const acceptsStreamResponse = link.hasAttribute("data-turbo-stream")
    const asking = new AbortController()
    const confirm = () => {
      this.#passed = url
      Turbo.visit(url, { action, acceptsStreamResponse })
    }

    if (!question.ask(this.#messageOf(guard), guard.getAttribute("data-phem-guard-accept"), { confirm, signal: asking.signal })) return false

    // A new question replaces the open question. The question ends when the dialog closes.
    this.#question?.abort()
    this.#question = asking
    question.dialog.addEventListener("close", () => {
      if (this.#question === asking) this.#question = null
    }, { once: true })

    return true
  }
}
