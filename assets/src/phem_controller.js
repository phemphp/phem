import * as Turbo from "@hotwired/turbo"
import { Controller } from "@hotwired/stimulus"
// Listens on each page: the keyboard of a field that gets the focus after a server round trip.
import "./phem_keyboard.js"
// Listens on each page: the messages of `$reply->announce()` for screen readers.
import "./phem_announcer.js"
// Listens on each page: the keyboard shortcuts of `phem:shortcut`.
import "./phem_shortcut.js"
// Listens on each page: the `phem:modal` links open their page in a modal.
import { closeModalTo, inModalRoute, modalHeaders } from "./phem_modal_links.js"
// The parts that few pages use load when the markup of the page needs them.
import { loadOfflineQueue, loadParts, loadStreamTargets, loadUpload } from "./phem_on_demand.js"
// Listens on each page: clears the Turbo cache of each tab after a logout (`phem_clear_history`).
import { receiveHistoryToken } from "./phem_history.js"
// Keeps the scroll position of `phem:keep-scroll` in each render, and scrolls to a new
// `phem:scroll-into-view` element after the morph of an event.
import { scrollTargets, scrollToNew } from "./phem_scroll.js"
// Preloads the `phem:prefetch="mount"` links of a root and of a morph, and drops the prefetched
// pages after an event that changes data.
import { dropPrefetched, isPreloadedPage, preloadLinks } from "./phem_prefetch.js"
// Listens on each page: keeps a persistent layout between the visits, with a morph of the body
// (see phem_persist.js). The morph listeners of the root are for the morph of an event.
import { layoutMorphing, layoutStates, persistHeader, PERSIST_HEADER, renewStates } from "./phem_persist.js"
// Announces the new text of a `phem:announce` element after the morph of an event.
import { watchAnnounce } from "./phem_announce_changes.js"
import { DialogQuestion } from "./phem_dialog_question.js"
import { PendingQuestions } from "./phem_pending_question.js"
import { flushClientChanges } from "./phem_client_state.js"
import { TEMPORARY_ID } from "./phem_ids.js"
import { fieldsValue, textValue } from "./phem_fields.js"
import { syncHead } from "./phem_head.js"
import { activateScripts } from "./phem_scripts.js"
import { elementById, rootOf } from "./phem_find.js"
import { isComposing, matchesKey } from "./phem_keys.js"
import { TabSync } from "./phem_tab_sync.js"
import { dispatchEarlyEvents, takeEarlyEvents } from "./phem_early_events.js"
import { keepFlash, takeFlash } from "./phem_flash.js"
// The events of the #[Async] handlers run beside the queue.
import { asyncTimeout, AsyncSlots, endSender, holdToast, startSender } from "./phem_async_events.js"
// The loads of the `<Suspense>` boundaries run beside the queue too.
import { fiberOf, joinAnswers, joinRequest, Loads } from "./phem_loads.js"
// The answer of a #[Streamed] handler (see Phem\Http\EventStream).
import { IdleTimeout, isEventStream, readFrames } from "./phem_event_stream.js"
import { FIBER, keptRun, missingComponents } from "./phem_shape.js"

const TEXT_INPUTS = new Set(["text", "search", "email", "url", "tel", "password", "number", "date", "time", "datetime-local", "month", "week", "color", "range"])

function isTextLike(el) {
  return el instanceof HTMLTextAreaElement || (el instanceof HTMLInputElement && TEXT_INPUTS.has(el.type))
}

// The fields of a form as [name, value] pairs, so a name can have more than one value
// (`<select multiple>`, checkboxes). The button that submits the form is a field too. The files
// are [name, File] pairs: a file input with no file gives an empty File, which is left out.
function formFields(form, submitter) {
  const fields = []
  const files = []

  for (const [name, value] of new FormData(form, submitter ?? null)) {
    if (typeof value === "string") fields.push([name, value])
    else if (value.name !== "" || value.size > 0) files.push([name, value])
  }

  return { fields, files }
}

// Whether a submit sends the files of a file input: it has a name and a form. A disabled input
// sends nothing, but a submit locks its form while its files upload.
function isFormFileInput(field) {
  return field instanceof HTMLInputElement && field.type === "file" && field.name !== "" && field.form !== null
}

// The file inputs of a form whose files a submit sends (see formFields()), with a copy of their
// files: the morph does not change them, so the controller empties them when the handler took the
// files (see clearFiles()). A copy, because a browser can change the same FileList when the user
// selects other files.
function sentFileInputs(form) {
  return [...form.elements].filter((f) => isFormFileInput(f) && !f.matches(":disabled") && f.files.length).map((f) => [f, [...f.files]])
}

// The mark of a field of a form that the user touched: the server renders it (see
// Phem\Form\TouchedFieldsExtension), and the controller sets it on each change.
const TOUCHED = "data-phem-touched"

// The names of the touched fields of a form: an event of the form sends them, so the server shows
// the errors of these fields only.
function touchedNames(form) {
  return [...new Set([...form.elements].filter((f) => f.name && f.hasAttribute(TOUCHED)).map((f) => f.name))]
}

// The DOM events that send the fields of the form of their element (see dispatch()).
const FORM_EVENTS = new Set(["submit", "change", "input", "click"])

// The DOM events whose default action a handler replaces: the browser does not open the dropped
// file, and does not show its own context menu.
const CANCELLED_EVENTS = new Set(["drop", "contextmenu"])

// The DOM events that fire many times each second: a new event takes the payload of the event of
// the same handler that waits in the queue (see enqueue()). A poll or a `visible` event that waits
// does not go in the queue two times.
const COALESCED_EVENTS = new Set(["input", "change", "dragover", "scroll", "visible", "poll"])

// The event that JS code dispatches to call the `onCall` handler of its element (or of an
// ancestor), with its detail: the handler gets it in `$e->detail`. The handler event is `call`.
const CALL_EVENT = "phem:call"

// The type of the handler event of a DOM event: `call` for `phem:call`.
function eventType(event) {
  return event.type === CALL_EVENT ? "call" : event.type
}

// The modes of `data-phem-upload` (see phem_upload.js).
const UPLOAD_MODES = new Set(["chunked", "direct"])

// The uploads of `data-phem-upload` that run at the same time, for an event with many files.
const UPLOAD_CONCURRENCY = 3

// The longest wait in ms of a `Retry-After` header before a new try of an event: the queue of the
// page waits, so a longer wait (a maintenance of an hour) fails the event at once.
const MAX_RETRY_AFTER = 30000

// The time in ms of a try of an #[Async] event after which a failure is final: the slow handler
// was probably running (a proxy that stops to wait), and a new try would run it a second time.
const ASYNC_RETRY = 5000

// The longest wait in ms of the browser events of a redirect for a lazy `phem-toast` controller
// (see showFlash()).
const FLASH_WAIT = 3000

// The name of the multipart parts of the files of a drop or a paste (Phem\Event::FILES).
const TRANSFERRED_FILES = "_phem_files[]"

// The data of a drop or a paste, or null for another event.
function transferOf(event) {
  return event.type === "drop" ? (event.dataTransfer ?? null) : event.type === "paste" ? (event.clipboardData ?? null) : null
}

// The multipart parts of the files, with the mode of the `data-phem-upload` of their input (or of
// the element of a drop or a paste): [name, file, mode], with null for a file that goes with the
// event. The files that go up before the event come first, so the progress of the event follows
// their order (see uploadProgress()).
function withUploadModes(files, inputOf) {
  const parts = files.map(([name, file]) => {
    const mode = inputOf(name)?.dataset?.phemUpload ?? null
    return [name, file, UPLOAD_MODES.has(mode) ? mode : null]
  })

  return [...parts.filter(([, , mode]) => mode), ...parts.filter(([, , mode]) => !mode)]
}

// The files of a drop or a paste, as multipart parts (see fetchWithRetry()). The server gives
// them to the handler as a list. A copy: the browser empties the FileList after the event.
function transferredFiles(event) {
  return [...(transferOf(event)?.files ?? [])].map((file) => [TRANSFERRED_FILES, file])
}

// Whether the browser keeps the default action of a cancelled event: a drop of text with no
// files in a text field or an editable element inserts the text.
function keepsDefault(event) {
  const t = event.target
  return event.type === "drop" && !event.dataTransfer?.files?.length && (isTextLike(t) || t.isContentEditable === true)
}

// The form of an element: the form itself, the form of a control (also with a `form` attribute),
// or the form around it.
function formOf(el) {
  return el instanceof HTMLFormElement ? el : (el.form ?? el.closest("form"))
}

// Whether the onChange of an element gets each key of a field, as the `input` event: the element is
// its form, the field is a text field, and the field has no `phem:live` (it sends its own events).
function formTakesKeys(el, field) {
  return el instanceof HTMLFormElement && isTextLike(field) && !field.hasAttribute("data-phem-live")
}

// Whether a `phem:cancel` click stopped a job, or a job whose handler made its call.
function isCancelled(job) {
  for (let each = job; each; each = each.parent) if (each.cancelled) return true

  return false
}

// The error of an event that waited for the connection when its page left: the offline queue
// keeps it for the next load of the page.
class PageLeft extends Error {}

// A URL with no fragment: the key of the events of a page in the offline queue.
function withoutHash(href) {
  const url = new URL(href, window.location.href)
  url.hash = ""
  return url.href
}

// The attribute of the streams of a root while the page has a second root (a page in a modal
// route, see phem_modal_route.js): the root finds their targets in its own element.
const SCOPE = "data-phem-scope"
let scopes = 0

// Marks each stream of `streams` (HTML) with the scope of a root.
function scopeStreams(streams, scope) {
  const template = document.createElement("template")
  template.innerHTML = streams
  for (const stream of template.content.querySelectorAll("turbo-stream")) stream.setAttribute(SCOPE, scope)

  return template.innerHTML
}

// The targets of a stream in `root` (the root itself or an element in it), as Turbo finds them in
// the document.
function targetsIn(root, stream) {
  const id = stream.getAttribute("target")
  if (id) {
    const el = elementById(root, id)
    return el ? [el] : []
  }

  const selector = stream.getAttribute("targets")
  if (!selector) return []

  return [...(root.matches(selector) ? [root] : []), ...root.querySelectorAll(selector)]
}

// The targets of a stream out of all the roots of the page (the layout of the document), as Turbo
// finds them in the document.
function targetsOutOfRoots(stream) {
  const id = stream.getAttribute("target")
  if (id) {
    const el = document.getElementById(id)
    return el && !rootOf(el) ? [el] : []
  }

  const selector = stream.getAttribute("targets")
  if (!selector) return []

  return [...document.querySelectorAll(selector)].filter((el) => !rootOf(el))
}

// The value of a field of a form, to compare it with a later value.
function fieldValue(field) {
  if (field instanceof HTMLInputElement && (field.type === "checkbox" || field.type === "radio")) return field.checked
  if (field instanceof HTMLSelectElement) return [...field.selectedOptions].map((o) => o.value)
  return field.value
}

// The radio buttons of the group of a field: a change of one changes the others. Another field is
// alone.
function groupOf(field) {
  if (!(field instanceof HTMLInputElement) || field.type !== "radio") return [field]

  return [...(field.form?.elements ?? [field])].filter((each) => each.type === "radio" && each.name === field.name)
}

// The elements with an `onVisible` handler (`data-phem-on-visible`): each one sends its event
// when it comes into view, and again each time it comes into view after it left the view. An
// element that is still in view after the update of its event sends it again, but only when the
// update moved it (new items before it): an infinite scroll loads until the items fill the view,
// and stops when the server has no more items. `send(el, end)` sends the event, and returns false
// when it did not go. `end(ok)` runs after the update of the event.
class VisibleTriggers {
  #root
  #send
  #observer = null
  #stopped = false
  // The elements that the observer watches.
  #watched = new Set()
  // The elements in view.
  #inView = new WeakSet()
  // The elements whose view the observer gives again after the update of their event (see #end()).
  #recheck = new WeakSet()
  // The elements whose event runs.
  #running = new WeakSet()

  constructor(root, send) {
    this.#root = root
    this.#send = send
  }

  // Watches the new `onVisible` elements (in `elements`, the trigger elements of the page), and
  // stops for the elements that left the page or lost their handler. After the first render, a
  // morph or a push. The observer starts with the first element.
  scan(elements) {
    if (this.#stopped) return

    const found = elements.filter((el) => el.hasAttribute("data-phem-on-visible"))
    if (!this.#observer) {
      if (typeof IntersectionObserver !== "function" || !found.length) return

      this.#observer = new IntersectionObserver((entries) => entries.forEach((entry) => this.#change(entry)))
    }

    for (const el of this.#watched) {
      if (el.isConnected && this.#root.contains(el) && el.hasAttribute("data-phem-on-visible")) continue

      this.#observer.unobserve(el)
      this.#watched.delete(el)
      this.#inView.delete(el)
    }

    for (const el of found) {
      if (this.#watched.has(el)) continue

      this.#watched.add(el)
      this.#observer.observe(el)
    }
  }

  disconnect() {
    this.#stopped = true
    this.#observer?.disconnect()
    this.#watched.clear()
  }

  #change(entry) {
    const el = entry.target
    const recheck = this.#recheck.delete(el)
    if (!entry.isIntersecting) {
      this.#inView.delete(el)
      return
    }

    if (this.#inView.has(el) && !recheck) return

    this.#inView.add(el)
    if (!this.#stopped && el.isConnected && !this.#running.has(el)) this.#fire(el)
  }

  // Sends the event of the element. Its place before the event shows if the update moved it.
  #fire(el) {
    const before = el.getBoundingClientRect()
    this.#running.add(el)
    const sent = this.#send(el, (ok) => {
      this.#running.delete(el)
      const after = el.getBoundingClientRect()
      if (ok && (after.top !== before.top || after.left !== before.left)) this.#end(el)
    })
    if (!sent) this.#running.delete(el)
  }

  // The update of the event moved the element: the observer gives its view again, and the element
  // sends its event again when it is still in view.
  #end(el) {
    if (this.#stopped || !el.isConnected || !this.#watched.has(el)) return

    this.#recheck.add(el)
    this.#observer.unobserve(el)
    this.#observer.observe(el)
  }
}

// The elements with an `onPoll` handler and a `phem:poll` interval (`data-phem-poll`, in
// milliseconds): each one sends its event at its interval. The period starts at the start of the
// last poll. A poll never starts while the last poll runs: after a slow poll, the next poll goes
// at its end. The polls stop while the tab is hidden and while the browser is offline. When the
// tab is visible again, an element whose interval passed sends its event at once. `send(el, end)`
// sends the event, and returns false when it did not go. `end()` runs at the end of the event.
class Polls {
  #root
  #send
  #stopped = false
  // element => {interval, last, timer, running}
  #polls = new Map()
  #onVisibility = () => (document.hidden ? this.#pause() : this.#start())

  constructor(root, send) {
    this.#root = root
    this.#send = send
    document.addEventListener("visibilitychange", this.#onVisibility)
  }

  // Starts the polls of the new elements (in `elements`, the trigger elements of the page), and
  // stops the polls of the elements that left the page, or whose interval changed. After the
  // first render, a morph or a push.
  scan(elements) {
    if (this.#stopped) return

    for (const [el, poll] of this.#polls) {
      if (el.isConnected && this.#root.contains(el) && el.hasAttribute("data-phem-on-poll") && this.#interval(el) === poll.interval) continue

      clearTimeout(poll.timer)
      this.#polls.delete(el)
    }

    for (const el of elements) {
      const interval = el.hasAttribute("data-phem-on-poll") ? this.#interval(el) : 0
      if (this.#polls.has(el) || !interval) continue

      const poll = { interval, last: performance.now(), timer: null, running: false }
      this.#polls.set(el, poll)
      if (!document.hidden) this.#wait(el, poll, interval)
    }
  }

  disconnect() {
    this.#stopped = true
    document.removeEventListener("visibilitychange", this.#onVisibility)
    this.#pause()
    this.#polls.clear()
  }

  #interval(el) {
    const ms = Number(el.getAttribute("data-phem-poll"))
    return Number.isInteger(ms) && ms > 0 ? ms : 0
  }

  #wait(el, poll, ms) {
    clearTimeout(poll.timer)
    poll.timer = setTimeout(() => this.#tick(el, poll), ms)
  }

  #tick(el, poll) {
    poll.timer = null
    if (!el.isConnected || this.#polls.get(el) !== poll) {
      if (this.#polls.get(el) === poll) this.#polls.delete(el)
      return
    }

    poll.last = performance.now()
    // The next poll goes one interval after the start of this poll, and never before its end.
    poll.running = navigator.onLine !== false && this.#send(el, () => {
      poll.running = false
      if (!this.#stopped && this.#polls.get(el) === poll && !document.hidden) this.#wait(el, poll, Math.max(0, poll.last + poll.interval - performance.now()))
    })
    if (!poll.running) this.#wait(el, poll, poll.interval)
  }

  #pause() {
    for (const poll of this.#polls.values()) {
      clearTimeout(poll.timer)
      poll.timer = null
    }
  }

  // The tab is visible again: a poll whose interval passed goes at once.
  #start() {
    for (const [el, poll] of this.#polls) {
      if (poll.timer !== null || poll.running) continue

      const left = poll.last + poll.interval - performance.now()
      if (left <= 0) this.#tick(el, poll)
      else this.#wait(el, poll, left)
    }
  }
}

// Resolves after Turbo renders the streams of renderStreamMessage(): a <turbo-stream> waits for
// the next repaint (an animation frame, or a task when the page is hidden), then it renders.
// A callback of the same kind that starts later runs after it.
function afterStreams() {
  return new Promise((resolve) => (document.visibilityState === "hidden" ? setTimeout(resolve, 0) : requestAnimationFrame(() => setTimeout(resolve, 0))))
}

// Renders Turbo Streams, and keeps the focus that the user moves while they render.
//
// Turbo (withPreservedFocus()) reads the element with the focus when the render starts. After
// the next animation frame, it gives the focus to the element with its id again. This is for a
// `replace` that removes the element with the focus. The morph keeps the element, so the restore
// takes the focus from the element that the user went to before this frame: a second arrow key
// in a radio group with `phem:live`, before the morph of the answer of the first one.
//
// In that frame only, phem blocks the restore one time when the focus is on another element.
// The element with the id gets the focus again when the focus is lost (on `<body>`), also when
// the morph replaced it with a new element with the same id.
function renderStreamMessage(streams) {
  const before = document.activeElement
  const id = before instanceof Element && before !== document.body ? before.id : ""
  if (id === "") {
    Turbo.renderStreamMessage(streams)
    return
  }

  // Before the callbacks of Turbo in the frame: Turbo adds them while the render starts.
  const restore = { id, blocked: false }
  const frame = requestAnimationFrame(() => blockRestore(restore))

  try {
    Turbo.renderStreamMessage(streams)
  } catch (e) {
    cancelAnimationFrame(frame)
    throw e
  }

  // After the restore of Turbo: a microtask after its callback in the same frame.
  requestAnimationFrame(() => setTimeout(() => unblockRestore(restore), 0))
}

// The restores of Turbo that the frame blocks (see renderStreamMessage()), and the focus()
// methods that phem replaced to block them.
const blockedRestores = new Set()
const focusMethods = new Map()

// The prototypes that give focus() to the elements.
function focusPrototypes() {
  return [globalThis.HTMLElement, globalThis.SVGElement, globalThis.MathMLElement]
    .filter((type) => type !== undefined && Object.hasOwn(type.prototype, "focus"))
    .map((type) => type.prototype)
}

// Until unblockRestore(), the first focus() of an element with the id of the restore does nothing
// while another element has the focus. It dispatches no `focusout` or `focusin`.
function blockRestore(restore) {
  blockedRestores.add(restore)
  if (focusMethods.size > 0) return

  for (const prototype of focusPrototypes()) {
    const focus = prototype.focus
    const blocking = function (...args) {
      if (isBlockedRestore(this)) return

      return focus.apply(this, args)
    }

    focusMethods.set(prototype, { focus, blocking })
    prototype.focus = blocking
  }
}

function unblockRestore(restore) {
  blockedRestores.delete(restore)
  if (blockedRestores.size > 0) return

  // A focus() that a script set after phem stays.
  for (const [prototype, { focus, blocking }] of focusMethods) {
    if (prototype.focus === blocking) prototype.focus = focus
  }

  focusMethods.clear()
}

function isBlockedRestore(el) {
  const active = document.activeElement
  if (active === null || active === document.body || active === el) return false

  for (const restore of blockedRestores) {
    if (restore.blocked || restore.id !== el.id) continue

    restore.blocked = true
    return true
  }

  return false
}

// The option that a single <select> shows with no change: the default one, or the first one.
function defaultOption(select) {
  const options = [...select.options]
  return options.findLast((o) => o.defaultSelected) ?? options.find((o) => !o.disabled) ?? null
}

// The fields that can be dirty: the bound fields, and the file inputs of a form. The files go with
// the submit only, so a file input is dirty while it has files.
const DIRTY_FIELDS = '[data-phem-bind], input[type="file"][name]'

// A hidden input has no default value of its own: its `value` sets its `value` attribute. So
// phem_bind() also renders the server value of a bound hidden input in `data-phem-value`: the
// field is dirty when its value is another one, and a reset gives it back.
const SERVER_VALUE = "data-phem-value"

// The hidden inputs with no `data-phem-value` that a script changed since the server render: the
// script (a controller of a custom control, such as a radio group or a slider) sends their `input`
// or `change` event, and the field is dirty until the morph gives it the value of the server again
// (a morph that keeps the value of the client keeps it dirty).
const editedHidden = new WeakSet()
const isHidden = (el) => el instanceof HTMLInputElement && el.type === "hidden"
for (const type of ["input", "change"]) document.addEventListener(type, (event) => isHidden(event.target) && editedHidden.add(event.target), true)
document.addEventListener("turbo:morph-element", (event) => {
  const { target, detail } = event
  if (isHidden(target) && target.value === (detail?.newElement?.getAttribute?.("value") ?? "")) editedHidden.delete(target)
}, true)

// Whether the server marks a `data-phem-guard` element unsaved: `data-phem-guard-unsaved` with
// any value but "false" (`data-phem-guard-unsaved={{ false }}` renders "false").
function isUnsaved(guard) {
  return guard.hasAttribute("data-phem-guard") && ![null, "false"].includes(guard.getAttribute("data-phem-guard-unsaved"))
}

// Whether the user changed a bound field: its value is not the value of the server render. A file
// input is dirty while it has files that a submit sends.
function isDirty(field) {
  if (isHidden(field)) return field.hasAttribute(SERVER_VALUE) ? field.value !== field.getAttribute(SERVER_VALUE) : editedHidden.has(field)
  if (field instanceof HTMLInputElement && field.type === "file") return isFormFileInput(field) && field.files.length > 0
  if (field instanceof HTMLInputElement && (field.type === "checkbox" || field.type === "radio")) return field.checked !== field.defaultChecked
  if (field instanceof HTMLSelectElement) {
    if (field.multiple) return [...field.options].some((o) => o.selected !== o.defaultSelected)
    return field.selectedOptions[0] !== defaultOption(field)
  }

  return textValue(field) !== field.defaultValue
}

// Gives a bound field the value of the server render again.
function resetField(field) {
  if (field instanceof HTMLInputElement && (field.type === "checkbox" || field.type === "radio")) field.checked = field.defaultChecked
  else if (field instanceof HTMLSelectElement && field.multiple) for (const o of field.options) o.selected = o.defaultSelected
  else if (field instanceof HTMLSelectElement) {
    const option = defaultOption(field)
    if (option) option.selected = true
  } else field.value = isHidden(field) ? (field.getAttribute(SERVER_VALUE) ?? field.value) : field.defaultValue

  if (isHidden(field)) editedHidden.delete(field)
}

// The start of the id that an element with a `key` or a fiber id gets while a morph runs (see
// keyIds() and componentIds()). The ARIA links of the controllers do not use it (phem_ids.js).
const KEY_ID = TEMPORARY_ID

// The events that the browser sends with no action of the user (see scrollToNew() and
// watchAnnounce()). The tester has the same list (BROWSER_EVENTS in Phem\Test\ComponentTester).
const BROWSER_EVENTS = new Set(["load", "poll", "visible"])

// An event of the user that ran a handler, which can change data: not a refresh (no handler), a
// `phem:live` event (only the bound values), or an event of the browser (see BROWSER_EVENTS).
function changesData(handler, event) {
  return handler !== null && !event.live && !BROWSER_EVENTS.has(event.type)
}

// The load handlers of a load event (see sendLoads()).
function boundariesOf(handler, event) {
  return event.loads ?? [handler]
}

// The timeout of the request of a response (see IdleTimeout): a stream restarts it at each part.
const idleTimeouts = new WeakMap()

// The wait before a refresh: the refreshes that come in this time go in one event.
const REFRESH_WAIT = 50

// The maximum number of stale components of an event (EventPayload::MAX_STALE on the server).
// With more, the controller marks the content of the root element: one id renders all of them.
const MAX_STALE = 100
// The items of feeds that one event sends at most (see markFeed()): the server takes no more (EventPayload::MAX_FEEDS).
const MAX_FEEDS = 100
// The boundaries that one load event sends at most: the server takes no more (EventPayload::MAX_LOADS).
const MAX_LOADS = 100

// The wait before a new connection to the hub after it refused one (an expired token).
const STREAM_RETRY = 5000

// The connections in a row that the hub refuses before it opens one: then the page stops, because
// it has no hub at its URL, or the hub never accepts its token.
const STREAM_ATTEMPTS = 3

// The number of the last events of a page whose refreshes it knows (see `sent`).
const MAX_SENT = 20

// The tokens of the last events of this document (`sender` in the answer), of all its roots and
// also of an event that redirected: a pushed toast with one of them does not show (see
// takeToast()). A root in a modal sends the event, and the root under it gets the push too.
const senders = new Set()

// The roots of this document with events that run now (root => number of events), and the roots
// whose pushed toasts wait for the events of the other roots: the hub can send the push of an
// event to another root (the page under a modal) before the answer of the event gives its token
// (see showToasts()). The events of a root hold its own pushes (see receive()).
const busyRoots = new Map()
const waiting = new Set()

// Whether a root of the document other than `root` has an event that runs now.
function othersRunning(root) {
  for (const other of busyRoots.keys()) if (other !== root) return true

  return false
}

function rememberSender(token) {
  if (!token) return

  senders.delete(token)
  senders.add(token)
  if (senders.size > MAX_SENT) senders.delete(senders.values().next().value)
}

// The DOM event of a refresh: an event with no handler.
const REFRESH_EVENT = { type: "refresh", value: null, checked: null, key: null, form: null, refresh: true }

// Gives each element with a `key` (`data-phem-key`) and no id in `root` an id from its key: the id
// of its closest ancestor with an id (or of `target`), its tag and its key. The parents come
// first, so the id of a nested item has the ids of its parents.
function keyIds(root, target) {
  for (const el of root.querySelectorAll("[data-phem-key]")) {
    if (el.hasAttribute("id")) continue

    const scope = el.parentElement?.closest("[id]") ?? target
    el.id = `${KEY_ID}${scope.id}/${el.localName}:${el.getAttribute("data-phem-key")}`
  }
}

// Gives each bound field with no id in `root` an id from its key, and from its value for a checkbox
// or a radio button, so the morph matches the field and its parents by id. The fiber id of a
// component comes from its index: when a component goes away, the next component of its class
// gets its fiber id, and the morph can match the parent of an edited field with another element.
// A key and value that more than one field has get no id.
function bindIds(root) {
  const fields = new Map()
  for (const field of root.querySelectorAll("[data-phem-bind]:not([id])")) {
    const choice = field instanceof HTMLInputElement && (field.type === "checkbox" || field.type === "radio")
    const id = `${KEY_ID}bind:${field.getAttribute("data-phem-bind")}${choice ? `=${field.value}` : ""}`
    fields.set(id, fields.has(id) ? null : field)
  }

  for (const [id, field] of fields) if (field) field.id = id
}

function dropKeyIds(root) {
  for (const el of root.querySelectorAll(`[id^="${KEY_ID}"]`)) el.removeAttribute("id")
}

// Gives each component with no id in `root` (and `root` itself) an id from its fiber id, so the
// morph matches it by id.
function componentIds(root) {
  const selector = `[${FIBER}]:not([id])`
  const components = [...root.querySelectorAll(selector)]
  if (root.matches?.(selector)) components.push(root)

  for (const el of components) el.id = `${KEY_ID}${el.getAttribute(FIBER)}`
}

// Replaces the placeholder of each component that the server did not render again (a
// `<template data-phem-keep>`, valid in each parent, also in a `<table>` and a `<select>`) with
// an empty copy of its element in the page, with `data-phem-keep`: the morph matches the copy with
// the element by its id, and keeps the element as it is. A placeholder `<first>..<last>` is a run
// of components (see keptRun()). False when no state has a run: the state before the event, and for
// the content of a load that joined, the state after the load.
function keptElements(content, page, states) {
  // The elements of the page by fiber id. One search for all the placeholders: a search for each
  // one reads a long list again for each of its rows. The first element of an id wins.
  let elements = null
  const elementOf = (id) => {
    elements ??= new Map([...page.querySelectorAll(`[${FIBER}]`)].reverse().map((el) => [el.getAttribute(FIBER), el]))
    return elements.get(id)
  }

  for (const placeholder of content.querySelectorAll("template[data-phem-keep]")) {
    const keep = placeholder.getAttribute("data-phem-keep")
    const ids = keep.includes("..") ? keptIn(states, ...keep.split("..")) : [keep]
    if (!ids) return false

    const copies = []
    for (const id of ids) {
      const el = elementOf(id)
      if (!el) continue

      const copy = el.cloneNode(false)
      copy.setAttribute("data-phem-keep", "")
      copies.push(copy)
    }

    if (copies.length) placeholder.replaceWith(...copies)
  }

  return true
}

// The run of kept components in the first state that has it.
function keptIn(states, first, last) {
  for (const state of states) {
    const ids = keptRun(state, first, last)
    if (ids) return ids
  }

  return null
}

// The fiber ids of the components with an element in the page of `root`.
function componentsOf(root) {
  const ids = new Set()
  for (const el of document.querySelectorAll(`[${FIBER}]`)) {
    // The components of the layout are out of all the roots.
    if (root.contains(el) || !rootOf(el)) ids.add(el.getAttribute(FIBER))
  }

  return ids
}

// The element of the component around an element: its root element with the fiber id, or its
// `<phem-c>`.
function componentOf(el) {
  return el?.closest?.(`[${FIBER}]`) ?? null
}

// Before an `append` or a `prepend` of a push: removes each element of the target with the id of
// a new element. Turbo removes only the children of the target, and the items of a list are often
// in a component.
function removeDuplicates(target, stream) {
  for (const el of stream.querySelector("template")?.content.children ?? []) {
    elementById(target, el.id)?.remove()
  }
}

function sameValue(a, b) {
  return JSON.stringify(a) === JSON.stringify(b)
}

// The name of a query pair ("tags%5B%5D=a" is "tags"), or null when it is not valid.
function queryName(pair) {
  try {
    const name = decodeURIComponent(pair.split("=")[0].replace(/\+/g, " "))
    const bracket = name.indexOf("[")
    return bracket > 0 ? name.slice(0, bracket) : name
  } catch {
    return null
  }
}

// The query pairs of a value: none for null, `key[]=v` for each item of a list, and `key[k]=v`
// for each key of an object (an array with keys on the server).
function queryPairs(name, value) {
  return nestedPairs(encodeURIComponent(name), value)
}

function nestedPairs(key, value) {
  if (value === null || value === undefined) return []
  if (Array.isArray(value)) return value.map((v) => `${key}[]=${encodeURIComponent(v)}`)
  if (typeof value === "object") return Object.entries(value).flatMap(([k, v]) => nestedPairs(`${key}[${encodeURIComponent(k)}]`, v))
  return [`${key}=${encodeURIComponent(value)}`]
}

// The state is a JSON object with one entry on each line, in the order of the keys (see
// Phem\State\StateJson). An event response has only the entries that changed: key => the JSON text
// of the value, a patch of its JSON text (see applyPatch()), or null for an entry that the state
// does not have any more. The controller sets them and joins the lines again, with no JSON encoder, so the text is the text that the server
// signed. A state with another form counts as empty: then the response has all the entries.
function applyStateChanges(state, changes) {
  const entries = new Map()

  if (state.startsWith("{\n") && state.endsWith("\n}")) {
    for (const line of state.slice(2, -2).split(",\n")) {
      const end = line.indexOf('"', 1)
      entries.set(line.slice(1, end), line.slice(end + 2))
    }
  }

  for (const [key, value] of Object.entries(changes)) {
    if (value === null) entries.delete(key)
    else if (Array.isArray(value)) entries.set(key, applyPatch(entries.get(key) ?? "", value))
    else entries.set(key, value)
  }

  const keys = [...entries.keys()].sort()
  return keys.length ? `{\n${keys.map((key) => `"${key}":${entries.get(key)}`).join(",\n")}\n}` : "{}"
}

// A patch of the JSON text of an entry (see Phem\State\TextPatch): splices [index, count, ...parts]
// on the parts between its commas, in the order of their indexes. One pass over the parts, with no
// spread: a splice of a large value can have more new parts than a call can have arguments.
function applyPatch(text, patch) {
  const parts = text.split(",")
  const out = []
  let at = 0

  for (const splice of patch) {
    while (at < splice[0]) out.push(parts[at++])
    for (let i = 2; i < splice.length; i++) out.push(splice[i])
    at = splice[0] + splice[1]
  }

  while (at < parts.length) out.push(parts[at++])

  return out.join(",")
}

// The smallest JSON body that the controller compresses: the gzip header and the time to compress
// cost more than they save for a smaller body.
const GZIP_MIN_SIZE = 1024

// The JSON body of an event, compressed when it is large (see GZIP_MIN_SIZE). Resolves with the
// body and its headers. A Blob can go again with each new try.
async function jsonBody(json) {
  const headers = { "Content-Type": "application/json" }
  const blob = new Blob([json], { type: "application/json" })
  if (blob.size < GZIP_MIN_SIZE || typeof CompressionStream !== "function") return { body: json, headers }

  const body = await new Response(blob.stream().pipeThrough(new CompressionStream("gzip"))).blob()
  return { body, headers: { ...headers, "Content-Encoding": "gzip" } }
}

// With the Symfony profiler (debug mode), logs each event with the link to its Phem panel. The
// server sends the `X-Debug-Token-Link` header only when the profiler is on.
function logProfile(handler, event, response) {
  const link = response.headers.get("X-Debug-Token-Link")
  if (!link) return

  const url = new URL(link, window.location.href)
  url.searchParams.set("panel", "phem")
  console.debug(`[phem] ${event.live ? "phem:live" : event.refresh ? "phem:refresh" : handler} → ${response.status}`, url.href)
}

// The answer 409 of a hot refresh: the state of the page does not fit the changed code. The
// console tells why before the page loads again.
async function logHotReload(response) {
  let reason = null
  try {
    reason = (await response.clone().json())?.reason ?? null
  } catch {}

  console.warn(`[phem] hot reload: the page loads again${reason ? `: ${reason}` : ""}`)
}

// Whether a link URL changes only the hash of the page.
function isHashOfPage(href) {
  const link = String(href ?? "")
  if (!link.includes("#")) return false

  const url = new URL(link, window.location.href)
  const page = window.location

  return url.origin === page.origin && url.pathname === page.pathname && url.search === page.search
}

function showLoading(el, on) {
  if (on) el.setAttribute("aria-busy", "true")
  else el.removeAttribute("aria-busy")
  el.classList.toggle("phem-loading", on)
}

const BUTTON_INPUTS = new Set(["submit", "button", "reset", "image"])

// The mark of a locked control in a snapshot of the Turbo cache: the name of its lock (see
// endCachedLoading()).
const CACHED_LOCK = "data-phem-cached-lock"

// The kinds of lock of a form control while its submit runs. A button gets `aria-disabled="true"`,
// so it keeps the focus (a disabled button loses it, as in Base UI), and a click on it does nothing
// (`blocksClick`). A text field becomes read-only, and any other control becomes disabled.
const LOCKS = {
  button: {
    name: "button",
    isOn: (control) => control.getAttribute("aria-disabled") === "true",
    set: (control, on) => (on ? control.setAttribute("aria-disabled", "true") : control.removeAttribute("aria-disabled")),
    blocksClick: true,
  },
  text: {
    name: "text",
    isOn: (control) => control.readOnly,
    set: (control, on) => (control.readOnly = on),
    blocksClick: false,
  },
  other: {
    name: "other",
    isOn: () => false,
    set: (control, on) => (control.disabled = on),
    blocksClick: false,
  },
}

// The lock of a form control (see LOCKS).
function lockOf(control) {
  if (control instanceof HTMLButtonElement || (control instanceof HTMLInputElement && BUTTON_INPUTS.has(control.type))) return LOCKS.button

  // A range or color input ignores `readonly`.
  return isTextLike(control) && control.type !== "range" && control.type !== "color" ? LOCKS.text : LOCKS.other
}

// Locks a form control, with its lock or the given lock. Returns the lock, or null when the page
// already locked the control.
function lockControl(control, lock = lockOf(control)) {
  if (control.disabled || lock.isOn(control)) return null

  lock.set(control, true)

  return lock
}

// The end of a streamed page (see Phem\Http\PageStream): the `<Suspense>` boundaries that the
// scripts of the stream did not put in the page (a CSP that blocks the scripts), and the state of
// the page, in the attributes of the root element. False when the stream failed: the page has no
// state.
function finishStream(root) {
  for (const template of document.querySelectorAll("template[data-phem-for]")) {
    const target = root.querySelector(`[data-phem-c="${template.getAttribute("data-phem-for")}"]`)
    if (target) {
      activateScripts(template.content)
      target.replaceWith(template.content)
    }

    if (template.nextElementSibling?.localName === "script") template.nextElementSibling.remove()
    template.remove()
  }

  // The <Head> tags of the boundaries (see phem_head.js).
  syncHead()

  const state = document.querySelector("template[data-phem-root-state]")
  const failed = !state || state.hasAttribute("data-phem-stream-error")
  if (state && !failed) {
    for (const { name, value } of state.attributes) if (name !== "data-phem-root-state") root.setAttribute(name, value)
  }

  state?.remove()
  root.removeAttribute("data-phem-streaming")

  return !failed
}

// The events that a listener of `phem:before-queue` cancelled, and that its `detail.resume()` can
// send later (see allowed()). A morph or a removal of the element drops its event, and aborts its
// `detail.signal`: the fiber id of a component comes from its index, so after a morph the handler
// can belong to another component, and the event would run on the wrong one. A Turbo visit drops
// all the events when Turbo caches the page (`turbo:before-cache`).
class HeldEvents {
  #held = new Set()

  // Holds the event of `el`: `hold` aborts when it drops. Returns the function that releases it.
  add(el, hold) {
    const entry = { el, hold }
    this.#held.add(entry)

    return () => this.#held.delete(entry)
  }

  // Drops the events whose element passes `test`.
  drop(test) {
    for (const entry of this.#held) {
      if (!test(entry.el)) continue

      this.#held.delete(entry)
      entry.hold.abort()
    }
  }
}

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
  // gets them back (see stateForCache). Each attribute counts alone: a morph can set one before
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

  connect() {
    // A visit between two pages with the same persistent layout morphs the body: the root element
    // stays, with the URL, the state and the signature of the new page. It starts again as a new
    // page. A root in a modal route belongs to another page.
    if (!this.restartOnLayout) {
      this.restartOnLayout = () => {
        if (!this.element.isConnected || this.element.closest("[data-phem-modal-route]")) return

        // A page with a persistent layout is often not in the cache: no `turbo:before-cache`.
        if (!this.inactive) this.dropForCache()
        this.disconnect()
        this.connect()
      }
      document.addEventListener("phem:layout-kept", this.restartOnLayout)
    }

    // A streamed page has its state at its end: Stimulus starts after the parse of the page, but
    // an application can start it before. The actions of the root element do nothing before the
    // state: an inline script of the page keeps the events of the user (see sendEarlyEvents()).
    this.inactive = true
    // The stream of the page failed: the page has no events (see refuseSubmit()).
    this.failed = false
    // A preview of Turbo (a page that the browser cached or that a link prefetched) shows until
    // the new page renders: it sends no event and loads no boundary. The root of the new page
    // connects then.
    if (document.documentElement.hasAttribute("data-turbo-preview")) return

    // A preload that the Back button restored as the page is the same: the client gets the page
    // again (see phem_prefetch.js). A morph of that refresh keeps this element, so Stimulus does
    // not connect it again: the root starts after the refresh.
    if (isPreloadedPage()) {
      this.waitRefresh = () => {
        if (isPreloadedPage()) return

        document.removeEventListener("turbo:load", this.waitRefresh)
        this.waitRefresh = null
        this.connect()
      }
      document.addEventListener("turbo:load", this.waitRefresh)

      return
    }

    if (this.element.hasAttribute("data-phem-streaming")) {
      if (document.readyState === "loading") {
        this.waitStream = () => {
          this.waitStream = null
          this.connect()
        }
        document.addEventListener("DOMContentLoaded", this.waitStream, { once: true })
        return
      }

      if (!finishStream(this.element)) {
        console.error("[phem] the stream of the page failed: the page has no events")
        // The page does not show the browser events of the redirect, and no later page does.
        takeFlash(this.element)
        this.failed = true
        if (takeEarlyEvents().length) this.showError(null, null)
        return
      }
    }

    // The root is active from now: it takes the state that the server render, the end of a
    // stream or a morph of the root gave to the attribute while it was inactive.
    this.cachingState = false
    this.takeState()

    this.inactive = false
    // Each start has its own run: an answer of an earlier run does not change the page (see
    // sendNow()).
    this.run = {}
    this.connectHot()
    this.showFlash()
    // A root that Turbo did not render: a page in a modal, or the boundaries of a stream.
    preloadLinks(this.element)
    loadParts()
    this.queue = Promise.resolve()
    // The events of the user in the queue, in their order: they keep their bound values while one
    // of them waits for the connection, and the offline queue keeps them (see saveOfflineQueue()).
    this.jobs = new Set()
    // All the events in the queue, also the events of the browser: a `phem:cancel` click stops
    // them (see cancelEvents()).
    this.queued = new Set()
    // The job of the queue that runs now (see saveOfflineQueue()).
    this.runningJob = null
    // The events of the #[Async] handlers start in a turn of the queue, and run beside it.
    this.asyncSlots = new AsyncSlots((start) => (this.queue = this.queue.then(start)))
    // The text that the #[Streamed] handlers sent to the page (StreamTargets), or null before the
    // first chunk.
    this.streamTargets = null
    // The OfflineQueue, or null while it loads or with no `data-phem-offline-queue-value`.
    this.offlineQueue = null
    if (this.offlineQueueValue) this.queue = this.startOfflineQueue()
    // element => (handler attribute => {send, timer}): the events that wait for a debounce or a throttle
    this.pending = new Map()
    // element => (handler attribute => the time of the last event that the throttle let go)
    this.sentAt = new WeakMap()
    // element => (handler attribute => {handler, payload}): the input and change events in the
    // queue that did not start yet
    this.waiting = new Map()

    this.flushOnBlur = (event) => this.flush(event.target)
    this.element.addEventListener("focusout", this.flushOnBlur)

    // element => the number of its events that show the loading state
    this.loading = new Map()
    // The events that show the loading state now: {handler, el, upload}, where upload is
    // {progress} for an event with files, or null
    this.running = new Set()
    // form => (control => its lock, see LOCKS), for each locked form
    this.locked = new Map()
    this.endCachedLoading()
    // The id of the last DOM event that makes an event (see schedule())
    this.lastId = 0

    // The morph of an earlier event sets the attributes of the server render: show the loading
    // state again on an element with an event that still runs, lock a locked control again, and
    // show the offline state again on the root element.
    this.keepLoading = (event) => {
      const t = event.target
      if (this.loading.has(t)) showLoading(t, true)
      if (t.hasAttribute("data-phem-loading")) t.hidden = !this.isLoading(t)
      if (t.hasAttribute("data-phem-progress")) this.showProgress(t)
      if (t === this.element) this.showOffline()

      for (const controls of this.locked.values()) controls.get(t)?.set(t, true)
    }
    this.element.addEventListener("turbo:morph-element", this.keepLoading)
    // The morph of a visit that keeps the layout (see phem_persist.js): the elements get the
    // attributes of the new page, so the loading states and the locks of this page end before it.
    this.stopForLayout = () => {
      if (layoutMorphing()) this.stopLoading()
    }
    this.element.addEventListener("turbo:before-morph-element", this.stopForLayout)

    // A click on a locked button does nothing. The button keeps `aria-disabled` in place of
    // `disabled`, so it keeps the focus (as in Base UI), and the browser still sends its click:
    // a `phem:click` button of the form, a submit or reset button, and the Enter of a text field
    // (the implicit submit clicks the default button). A `phem:lock` element is locked in the same
    // way. The listener is on the document: a button with `form="…"` can be out of the root
    // element.
    this.blockLocked = (event) => {
      const blocks = (control) => control && [...this.locked.values()].some((controls) => controls.get(control)?.blocksClick)
      if (!blocks(event.target.closest?.("button, input")) && !blocks(event.target.closest?.("[data-phem-lock]"))) return

      event.preventDefault()
      event.stopImmediatePropagation()
    }
    document.addEventListener("click", this.blockLocked, true)

    // The values of all the bound fields when the request of the event that the morph renders
    // now left.
    this.sentBound = null
    // The fields that the user changed after the request left, while a morph runs (see
    // editedFields()). The morph sets a field in steps: the options of a `<select>`, or the radio
    // buttons of a group, one after the other. In the middle, the value of the field is not the
    // old one and not the new one: read all the fields before the first change of the morph.
    this.edited = null
    this.findEdited = () => {
      if (this.edited || layoutMorphing()) return

      const edited = this.editedFields()
      this.edited = edited
      queueMicrotask(() => {
        this.edited = null
        this.keepSent(edited)
      })
    }
    this.element.addEventListener("turbo:before-morph-element", this.findEdited)
    // The morph sets the value of each field of the server render. Keep a bound field that the
    // user changed after the request left: its value is not the value that it had then.
    // A pushed morph runs with no event: it keeps a bound field that the user changed.
    this.keepEdited = (event) => {
      if (layoutMorphing()) return

      const field = event.target instanceof HTMLOptionElement ? event.target.closest("select") : event.target
      const key = field?.getAttribute?.("data-phem-bind")
      if (!key) {
        this.keepFormField(event, field)
        return
      }

      if (!["value", "checked", "selected"].includes(event.detail.attributeName) || !this.element.contains(field)) return
      if (this.edited?.keys.has(key)) event.preventDefault()
    }
    this.element.addEventListener("turbo:before-morph-attribute", this.keepEdited)

    // The values of the fields of the forms with no `phem:bind` when the request of the event that
    // the morph renders now left: {submit, values: field => value} (see keepFormField()).
    this.sentForm = null
    // The fields whose value the morph keeps (see keepFormField()). The server marks them as
    // touched, so they belong to a Symfony form with live validation: the focused text field (not
    // after a submit: the server can give a new form), and a password field that the server
    // renders with no value (a PasswordType), also when `phem-reveal` shows it as a text field.
    // The other fields, for example a controlled input (`value={{ name }}`), get the value of the
    // server render.
    this.keptValues = new WeakSet()
    // The fields that the controller marked as touched, and the server not yet (see dispatch()).
    this.clientMarks = new WeakSet()
    this.keepValue = (event) => {
      if (layoutMorphing()) return

      const t = event.target
      const next = event.detail.newElement
      if (next?.hasAttribute?.(TOUCHED)) this.clientMarks.delete(t)
      if (!(t instanceof HTMLInputElement || t instanceof HTMLTextAreaElement)) return

      const touched = this.sentForm !== null && next?.localName === t.localName && next.hasAttribute(TOUCHED)
      const focused = touched && !this.sentForm.submit && t === document.activeElement && isTextLike(t)
      const password = touched && next.type === "password" && t.value !== "" && !next.hasAttribute("value")
      if (focused || password) this.keptValues.add(t)
      else this.keptValues.delete(t)
    }
    this.element.addEventListener("turbo:before-morph-element", this.keepValue)

    // The server did not render a component again (its placeholder, see keptElements()): keep its
    // element and its content as they are. The same for a `data-phem-ignore` element that the
    // server renders again, because JS owns it. The morph removes it when the server render does
    // not have it.
    // In the morph of a visit (see phem_persist.js), only an element with the same id: the new
    // page can have another JS-owned element at the same place.
    this.keepKept = (event) => {
      const next = event.detail.newElement
      if (layoutMorphing()) {
        if (next?.hasAttribute?.("data-phem-ignore") && event.target.hasAttribute("data-phem-ignore") && next.id && next.id === event.target.id) event.preventDefault()
        return
      }

      if (next?.hasAttribute?.("data-phem-keep")) event.preventDefault()
      else if (next?.hasAttribute?.("data-phem-ignore") && event.target.hasAttribute("data-phem-ignore")) event.preventDefault()
    }
    this.element.addEventListener("turbo:before-morph-element", this.keepKept)

    // The children of a feed element are the items that the browser keeps (see Phem\Feed): the
    // server renders the element with no items, and gives the changes of the items in their own
    // streams. The morph of the same feed element keeps its children. A feed element with another
    // id is a new feed (a component with another key): the morph replaces its children.
    this.keepFeed = (event) => {
      if (layoutMorphing()) return

      const t = event.target
      const next = event.detail.newElement
      if (next?.hasAttribute?.("data-phem-feed")) t._phemSameFeed = t.id === next.id
      else if (!next && t.parentElement?.hasAttribute?.("data-phem-feed") && t.parentElement._phemSameFeed) event.preventDefault()
    }
    this.element.addEventListener("turbo:before-morph-element", this.keepFeed)

    // A morph or a removal of the element of a held event drops it (see HeldEvents). A stream that
    // does not morph (a push that removes or replaces an element) drops the events of the
    // elements that left the page.
    this.heldEvents = new HeldEvents()
    // The events that wait for the lazy controller that asks before they go (see allowed()).
    this.pendingQuestions = new PendingQuestions(this.application)
    this.dropMorphed = (event) => {
      if (layoutMorphing()) return

      const target = event.target
      const removed = !event.detail.newElement
      // An item that the feed keeps (see keepFeed) stays in the page.
      if (removed && event.defaultPrevented) return
      this.heldEvents.drop((el) => el === target || (removed && target.contains(el)))
    }
    this.element.addEventListener("turbo:before-morph-element", this.dropMorphed)
    this.dropDetached = (event) => {
      const render = event.detail.render
      event.detail.render = async (element) => {
        try {
          await render(element)
        } finally {
          this.heldEvents.drop((el) => !el.isConnected)
        }
      }
    }
    document.addEventListener("turbo:before-stream-render", this.dropDetached)

    // Turbo caches the page before a visit renders a new page: no answer can send a held event
    // now. Its signal aborts before Turbo clones the page, so a question of the event (a
    // `phem-confirm` dialog) closes, and the snapshot does not show it.
    this.dropForCache = () => {
      this.heldEvents.drop(() => true)
      this.guardQuestion?.abort()
      // The handlers of the page stop: the snapshot has no part of their text.
      this.streamTargets?.releaseAll()
    }
    document.addEventListener("turbo:before-cache", this.dropForCache)

    // The snapshot keeps the state and the signature of its render: the Back button restores the
    // page with them. Turbo clones the page in a timer that it starts after this event, so
    // stateValueChanged() and signatureValueChanged() do not take the attributes before. A timer
    // in a timer of now runs after the clone: a root that the visit keeps (a morph of the same
    // page) takes its state again, and a later morph of the root gives its new state. The locks of
    // the events that run now get a mark, for endCachedLoading().
    this.stateForCache = () => {
      this.cachingState = true
      const locked = [...this.locked.values()].flatMap((controls) => [...controls])
      for (const [control, lock] of locked) control.setAttribute(CACHED_LOCK, lock.name)
      this.element.setAttribute("data-phem-state-value", this.state)
      this.element.setAttribute("data-phem-signature-value", this.signature)
      setTimeout(() => setTimeout(() => {
        this.cachingState = false
        for (const [control] of locked) control.removeAttribute(CACHED_LOCK)
        if (!this.inactive && this.element.isConnected) this.takeState()
      }))
    }
    document.addEventListener("turbo:before-cache", this.stateForCache)

    // The attributes in the `data-phem-client` list of an element belong to the client (a Stimulus
    // controller): the morph does not change them.
    // The `url` value of the root belongs to the client too (see phem_modal_route.js).
    this.keepClient = (event) => {
      const name = event.detail.attributeName
      const names = event.target.getAttribute?.("data-phem-client")
      if (names && names.split(/\s+/).includes(name)) event.preventDefault()
      else if (event.target === this.element && name === "data-phem-url-value") event.preventDefault()
    }
    this.element.addEventListener("turbo:before-morph-attribute", this.keepClient)

    // While the page has a second root (a modal route), each stream of this root finds its targets
    // in this root (see scoped()), and else out of all the roots (the layout of the document) for
    // the root under the modal, never in the other root: it can have elements with the same ids or the same components.
    // Before keyMorph, which reads them.
    this.streamScope = String(++scopes)
    this.scopeTargets = (event) => {
      const stream = event.detail.newStream
      if (stream.getAttribute(SCOPE) !== this.streamScope) return

      // The layout belongs to the page under the modal: a push of both roots changes it once.
      const own = targetsIn(this.element, stream)
      const targets = own.length || this.element.closest("[data-phem-modal-route]") ? own : targetsOutOfRoots(stream)
      Object.defineProperty(stream, "targetElements", { value: targets, configurable: true })
    }
    document.addEventListener("turbo:before-stream-render", this.scopeTargets)

    // The morph matches the elements by their id, and else by their position. While the morph of a
    // stream runs, each component and each element with a `key` and no id has an id from its fiber
    // id or its key, in the page and in the server render. So a component or a list item keeps its
    // element (its client attributes, its focus, its JS library) when an item before it goes away.
    // Each bound field gets an id from its key (see bindIds()): the field that the user edits keeps
    // its element, its focus and its value. Two lists with the same keys and no id between them and
    // their component get the same ids: the morph ignores these ids, and matches their items by
    // position. The placeholders of the components that the server did not render again become
    // copies of their elements. Before the `take` of renderStreams(), which runs this render.
    this.keyMorph = (event) => {
      const stream = event.detail.newStream
      if (stream.getAttribute("method") !== "morph") return

      // A stream of another root: its scope gives its targets after this listener. A stream with
      // no target is not a morph of this page.
      const scope = stream.getAttribute(SCOPE)
      if (scope !== null && scope !== this.streamScope) return
      if (!stream.hasAttribute("target") && !stream.hasAttribute("targets")) return

      const target = stream.targetElements[0]
      if (!target || !this.element.contains(target)) return

      // The state before the event, for the runs of kept components: the controller sets the
      // new state before it renders the streams.
      const states = this.statesBefore ?? [this.state]
      const job = this.renderingJob
      const render = event.detail.render
      event.detail.render = async (element) => {
        const content = stream.templateElement.content
        componentIds(target)
        if (!keptElements(content, this.element, states)) {
          dropKeyIds(this.element)
          console.error("[phem] the page does not have a run of components that the server kept: the page loads again")
          this.reload()
          return
        }

        const again = this.streamTargets?.beforeMorph(content, job) ?? []
        componentIds(content)
        keyIds(target, target)
        keyIds(content, target)
        bindIds(target)
        bindIds(content)
        try {
          const rendered = render(element)
          // Now, before the next chunk: the morph has no wait.
          this.streamTargets?.afterMorph()
          await rendered
        } finally {
          dropKeyIds(this.element)
          for (const id of again) this.stale.add(id)
          if (again.length) this.scheduleRefresh()
        }
      }
    }
    document.addEventListener("turbo:before-stream-render", this.keyMorph)

    // The first render can drop a value of the URL that does not fit its property: never a new
    // history entry here.
    this.updateUrl(this.queryValue, false)

    this.showOffline = () => this.element.classList.toggle("phem-offline", !navigator.onLine)
    this.showOffline()
    window.addEventListener("online", this.showOffline)
    window.addEventListener("offline", this.showOffline)
    // The events in the queue keep the bound values of the time the browser went offline.
    this.queueOffline = () => this.goOffline([...this.jobs])
    window.addEventListener("offline", this.queueOffline)

    // The `phem-dirty` class of the bound fields that the user changed, and of the file inputs with files.
    this.showDirty = () => this.markDirty()
    this.element.addEventListener("input", this.showDirty)
    this.element.addEventListener("change", this.showDirty)
    this.showDirty()

    // True when the controller itself leaves the page (a redirect or a reload): no question, and
    // no event (see dispatch()). `leavingTo` is the URL of the visit, when it is known.
    this.leaving = false
    this.leavingTo = null
    // The browser asks before it unloads the page: a page cannot show its own question.
    this.guardUnload = (event) => {
      if (this.leaving) {
        // A redirect to a file of the app (a download) does not unload the page: the page stays,
        // so its events and its guard work again. A page of another site (a payment) unloads the
        // page: the page sends no event while it loads.
        if (this.leavingTo?.origin === window.location.origin) setTimeout(() => (this.leaving = false))
        return
      }

      if (!this.unsavedGuard()) return

      event.preventDefault()
      event.returnValue = ""
    }
    // The question of a guard in a `<dialog>`, while it asks (see askGuardDialog()).
    this.guardQuestion = null
    // A click on a Turbo link asks in the dialog of the guard: the options of its visit are known,
    // so the visit can start again after a confirm.
    this.guardClick = (event) => {
      if (event.defaultPrevented || this.leaving) return

      const guard = this.unsavedGuard()
      if (guard && this.askGuardDialog(guard, event.target, event.detail.url)) {
        // Turbo follows no link, and the browser neither.
        event.preventDefault()
        event.detail.originalEvent?.preventDefault()
      }
    }
    // A link that changes only the hash (`href="#"`, `href="#notes"`) starts no visit: Turbo 8
    // loads the page again for it, and the focus goes to <body>. The browser does its native jump.
    // With `data-turbo-action="replace"`, the jump replaces the history entry.
    this.hashClick = (event) => {
      const url = event.detail?.url
      if (!isHashOfPage(url)) return

      event.preventDefault()
      if (event.target.closest?.("[data-turbo-action]")?.getAttribute("data-turbo-action") !== "replace") return

      event.detail.originalEvent?.preventDefault()
      window.location.replace(url)
    }
    // The URL of the link visit that the user confirmed in the dialog: it asks nothing.
    this.passed = null
    // The URL of the visit that the user confirmed: when Turbo starts it, the page leaves. A visit
    // that another listener cancels does not start, so the guard asks again.
    this.confirmed = null
    // Any other visit (a script, a Turbo form) asks with `window.confirm()`: its options are not
    // known, so the guard cannot start it again.
    this.guardVisit = (event) => {
      if (this.leaving) return

      const { url } = event.detail
      const passed = this.passed === url
      this.passed = null
      this.confirmed = passed ? url : null
      if (passed) return

      const guard = this.unsavedGuard()
      if (!guard) return

      if (window.confirm(guard.getAttribute("data-phem-guard") || this.guardMessageValue)) this.confirmed = url
      else event.preventDefault()
    }
    this.guardStart = (event) => {
      if (null === this.confirmed || event.detail?.url !== this.confirmed) return

      this.leaving = true
      this.leavingTo = new URL(this.confirmed, window.location.href)
    }
    // A visit that ends with this root in the page did not leave it: a morph refresh of Turbo (a
    // redirect to the same page, a reload) or a visit of an anchor of the page keeps the root.
    this.stayed = () => {
      if (this.element.isConnected) this.leaving = false
    }
    // A modal route asks before the page in it leaves (see mayLeave() in phem_modal_route.js):
    // the message of the guard of a dirty field, or of an unsaved guard.
    this.guardLeave = (event) => {
      // The user confirmed: no other question until the page leaves.
      if (event.detail.confirmed) {
        this.leaving = true
        this.leavingTo = null
        return
      }

      const guard = this.unsavedGuard()
      if (guard) event.detail.message = guard.getAttribute("data-phem-guard") || this.guardMessageValue
    }
    this.element.addEventListener("phem:leave", this.guardLeave)
    window.addEventListener("beforeunload", this.guardUnload)
    document.addEventListener("turbo:click", this.hashClick)
    document.addEventListener("turbo:click", this.guardClick)
    document.addEventListener("turbo:before-visit", this.guardVisit)
    document.addEventListener("turbo:visit", this.guardStart)
    document.addEventListener("turbo:load", this.stayed)

    // The `<Suspense>` boundaries that load now, or that did not load: one load each.
    this.loads = new Loads()
    // The boundaries that start to load in this task: {el, handler} (see sendLoads())
    this.loadBatch = []
    // A `lazy` boundary loads when it comes into view, or a little before.
    this.boundaryObserver =
      typeof IntersectionObserver === "function"
        ? new IntersectionObserver(
            (entries) => entries.forEach((entry) => entry.isIntersecting && entry.target.isConnected && this.loadBoundary(entry.target)),
            { rootMargin: "200px" },
          )
        : null
    this.loadBoundaries()

    // The `onVisible` and `onPoll` events: the browser sends them itself (see sendOwn()).
    this.visibleTriggers = new VisibleTriggers(this.element, (el, end) => this.sendOwn(el, "visible", end))
    this.polls = new Polls(this.element, (el, end) => this.sendOwn(el, "poll", end))
    this.watchTriggers()

    // The ids of the stale components (see the header): the next event sends them.
    this.stale = new Set()
    // The items that pushes gave to the feeds of the page (see markFeed()): the next event sends them.
    this.feedItems = []
    // The toasts of the pushes, `{ detail, targets, after }`: they show when the page is done with
    // their pushes (see showToasts()).
    this.toasts = []
    // The last events of this page with refreshes: the token (`sender` in the answer) => the ids of
    // the fibers that the event rendered (`rendered`). A refresh with the token of one of these
    // events does not render again what the event rendered (see markRefresh()).
    this.sent = new Map()
    // The number of events that run now, and the pushes that wait for them.
    this.busy = 0
    this.held = []
    // The number of pushes that Turbo renders now (see keepEdited).
    this.pushing = 0
    this.refreshTimer = null
    // The refresh that waits or runs: its number, or 0 (see scheduleRefresh()).
    this.refreshing = 0
    this.refreshes = 0
    // The number of the last refresh that ended, or 0.
    this.refreshed = 0
    this.streamTimer = null
    // The connections in a row that the hub refused before it opened one (see openStream()).
    this.streamFailures = 0
    // A page from the Turbo cache can have the mark of its last pushes: it has none now.
    this.showPushPending()
    this.openStream()

    // An event of another tab of this page: the content of the root element is stale.
    this.tabSync = this.syncTabsValue && TabSync.supported() ? new TabSync(() => this.markContentStale() && this.scheduleRefresh(), new URL(this.pageUrl()).pathname) : null

    this.sendEarlyEvents()
  }

  // Sends the events that the user made while the page streamed (see phem_early_events.js). The
  // timer lets the other controllers connect first, as in showFlash(): a `phem-confirm` asks before
  // its event goes.
  sendEarlyEvents() {
    const run = this.run

    setTimeout(() => {
      const events = takeEarlyEvents()
      if (run === this.run) dispatchEarlyEvents(events)
    })
  }

  // Dispatches the browser events of a redirect to this page (see phem_flash.js), one time, on
  // the root element. Stimulus connects the root element before its children: the timer lets the
  // `phem-toast` controller and the controllers of the application connect first. A lazy
  // `phem-toast` controller loads its module first (at most FLASH_WAIT ms).
  showFlash() {
    const events = takeFlash(this.element)
    if (events.length === 0) return

    const started = Date.now()
    const dispatch = () => {
      const viewports = [...document.querySelectorAll('[data-controller~="phem-toast"]')]
      if (Date.now() - started < FLASH_WAIT && viewports.some((el) => !this.application.getControllerForElementAndIdentifier(el, "phem-toast"))) {
        setTimeout(dispatch, 20)
        return
      }

      // A fast second visit removed this page: the next page shows the events.
      if (!this.element.isConnected) {
        keepFlash(events)
        return
      }

      for (const { name, detail } of events) this.element.dispatchEvent(new CustomEvent(`phem:${name}`, { detail, bubbles: true }))
    }

    setTimeout(dispatch)
  }

  disconnect() {
    // The events of this run do not change the page after a stop: also when the next start waits
    // (a preview, a preload, a stream). See sendNow().
    this.run = {}
    if (this.restartOnLayout) document.removeEventListener("phem:layout-kept", this.restartOnLayout)
    this.restartOnLayout = null
    if (this.waitStream) document.removeEventListener("DOMContentLoaded", this.waitStream)
    this.waitStream = null
    if (this.waitRefresh) document.removeEventListener("turbo:load", this.waitRefresh)
    this.waitRefresh = null
    if (this.inactive) return

    this.source?.close()
    this.source = null
    this.hot?.close()
    this.hot = null
    this.tabSync?.close()
    this.tabSync = null
    clearTimeout(this.refreshTimer)
    clearTimeout(this.streamTimer)
    // The refresh that waited does not run: Turbo must not cache the mark with the page.
    this.element.removeAttribute("data-phem-push-pending")
    this.element.removeEventListener("turbo:morph-element", this.keepLoading)
    this.element.removeEventListener("turbo:before-morph-element", this.stopForLayout)
    document.removeEventListener("click", this.blockLocked, true)
    this.element.removeEventListener("turbo:before-morph-element", this.findEdited)
    this.element.removeEventListener("turbo:before-morph-attribute", this.keepEdited)
    this.element.removeEventListener("turbo:before-morph-element", this.keepValue)
    this.element.removeEventListener("turbo:before-morph-element", this.keepKept)
    this.element.removeEventListener("turbo:before-morph-element", this.keepFeed)
    this.element.removeEventListener("turbo:before-morph-element", this.dropMorphed)
    document.removeEventListener("turbo:before-stream-render", this.dropDetached)
    document.removeEventListener("turbo:before-cache", this.dropForCache)
    document.removeEventListener("turbo:before-cache", this.stateForCache)
    this.heldEvents.drop(() => true)
    this.stopLoading()
    this.element.removeEventListener("turbo:before-morph-attribute", this.keepClient)
    document.removeEventListener("turbo:before-stream-render", this.scopeTargets)
    document.removeEventListener("turbo:before-stream-render", this.keyMorph)
    this.element.removeEventListener("focusout", this.flushOnBlur)
    for (const pending of this.pending.values()) pending.forEach(({ timer }) => clearTimeout(timer))
    this.pending.clear()
    window.removeEventListener("online", this.showOffline)
    window.removeEventListener("offline", this.showOffline)
    window.removeEventListener("offline", this.queueOffline)
    this.element.removeEventListener("input", this.showDirty)
    this.element.removeEventListener("change", this.showDirty)
    this.element.removeEventListener("phem:leave", this.guardLeave)
    window.removeEventListener("beforeunload", this.guardUnload)
    document.removeEventListener("turbo:click", this.hashClick)
    document.removeEventListener("turbo:click", this.guardClick)
    document.removeEventListener("turbo:before-visit", this.guardVisit)
    document.removeEventListener("turbo:visit", this.guardStart)
    document.removeEventListener("turbo:load", this.stayed)
    this.guardQuestion?.abort()
    this.boundaryObserver?.disconnect()
    this.visibleTriggers.disconnect()
    this.polls.disconnect()
    this.hideError()
    // The events that wait for the connection stay in the offline queue: the next load of the
    // page sends them, not this controller.
    if (this.offlineQueue) {
      if ([...this.jobs].some((job) => job.offline)) for (const job of this.jobs) job.left = true
      this.offlineQueue.close()
      this.offlineQueue = null
    }
    // An event that still runs does not start the triggers or the polls again (see watchTriggers()).
    this.inactive = true
  }

  // Opens the EventSource of a page with #[Broadcast] (see the header).
  openStream() {
    if (!this.streamValue || typeof EventSource !== "function") return

    const source = new EventSource(this.streamValue, { withCredentials: true })
    let lost = false

    source.addEventListener("message", (event) => this.receive(event.data))
    source.addEventListener("error", () => {
      lost = true
      if (source.readyState !== EventSource.CLOSED || this.source !== source) return

      // The hub refused the connection (an expired token): EventSource does not connect again.
      // A refresh renews the token (an event sets the cookie), then the controller connects again.
      this.source = null
      clearTimeout(this.streamTimer)

      // The hub refused all the connections since the last open one: the URL has no hub (no
      // FrankenPHP, or no `mercure` directive), or the hub does not accept the token. A refresh
      // does not change that: stop.
      if (++this.streamFailures >= STREAM_ATTEMPTS) {
        console.warn(`[phem] the Mercure hub at ${this.streamValue.split("?")[0]} refused ${STREAM_ATTEMPTS} connections: the page gets no pushes. Run the application with FrankenPHP and the \`mercure\` directive in its Caddyfile, or set phem.mercure.hub_url to the URL of your hub. Check the subscriber key and the cookie of the hub.`)
        return
      }

      this.streamTimer = setTimeout(() => {
        this.markContentStale()
        const refresh = this.beginRefresh()
        // A job of an earlier run (see connect()) does not run: the page changed.
        const run = this.run
        this.queue = this.queue
          .then(() => (run === this.run ? this.send(this.element, null, REFRESH_EVENT, () => {}) : null))
          .catch((e) => console.error("[phem]", e))
          .finally(() => this.endRefresh(refresh))
          .then(() => this.element.isConnected && !this.source && this.openStream())
      }, STREAM_RETRY)
    })

    source.addEventListener("open", () => {
      this.streamFailures = 0
      if (!lost) return
      lost = false
      // The `local` transport of the hub has no history: the updates of the lost time are lost.
      if (this.markContentStale()) this.scheduleRefresh()
    })

    this.source = source
  }

  // A push: it waits while an event runs, so it comes after the morph of the event.
  receive(data) {
    if (this.busy) this.held.push(data)
    else this.applyPush(data)
    this.showPushPending()
  }

  // `data-phem-push-pending` on the root element while the page is not done with its pushes: a
  // push waits for an event, Turbo renders it, its refresh waits or runs, or its toast did not
  // show yet (see showToasts()). A test with a real browser waits until the attribute goes away
  // (see Phem\Test\BrowserHub).
  showPushPending() {
    this.element.toggleAttribute("data-phem-push-pending", this.held.length > 0 || this.pushing > 0 || this.refreshing > 0 || this.toasts.length > 0)
  }

  // Renders the Turbo Streams of a push. In the root element, each stream marks the component
  // whose own HTML it changes: the component around the target, or around its parent for an
  // action that changes the parent (remove, replace, before, after).
  applyPush(data) {
    const message = document.createElement("template")
    message.innerHTML = data
    let refresh = false
    const toasts = []
    // The actions of Phem: they change no HTML, and return whether a component is stale.
    const own = {
      "phem-refresh": (stream, target) => this.markRefresh(stream, target),
      "phem-feed": (stream) => this.markFeed(stream),
      "phem-toast": (stream) => this.takeToast(stream, toasts),
    }

    for (const stream of message.content.querySelectorAll("turbo-stream")) {
      const action = stream.getAttribute("action")
      const target = elementById(this.element, stream.getAttribute("target"))
      const inRoot = target !== null

      if (Object.hasOwn(own, action)) {
        stream.remove()
        refresh = own[action](stream, target) || refresh
        continue
      }

      if (!inRoot) continue

      this.markStale(["remove", "replace", "before", "after"].includes(action) ? target.parentElement : target)
      if (action === "append" || action === "prepend") removeDuplicates(target, stream)
    }

    if (message.content.querySelector("turbo-stream")) {
      console.debug("[phem] push", data)
      this.pushing++
      try {
        renderStreamMessage(this.scoped(message.innerHTML))
      } catch (e) {
        // The push did not render: the page is not busy with it.
        this.pushing--
        this.showPushPending()
        throw e
      }
      afterStreams().then(() => {
        this.pushing--
        this.markDirty()
        this.showPushPending()
        this.showToasts()
        // The push can show or remove an `onVisible` or an `onPoll` element, and add a
        // `phem:prefetch="mount"` link.
        if (!this.inactive && this.element.isConnected) {
          this.watchTriggers()
          preloadLinks(this.element)
          loadParts()
        }
      })
    }

    if (refresh) this.scheduleRefresh()
    // A toast waits for the refresh that waits or runs now: of this push, or of a push before it.
    for (const toast of toasts) this.toasts.push({ ...toast, after: this.refreshing })
    this.showToasts()
  }

  // Keeps the toast of a push (see Phem\Stream\PageToasts) in `toasts`, for
  // showToasts(). Not a toast of an event of this document (`data-phem-sender`, see `senders`):
  // the event showed its own toasts. Returns false: a toast makes no component stale.
  takeToast(stream, toasts) {
    const sender = stream.getAttribute("data-phem-sender")
    if (senders.has(sender ?? "")) return false

    try {
      const toast = { detail: JSON.parse(stream.getAttribute("data-phem-toast")), targets: stream.getAttribute("targets"), sender }
      const show = () => {
        this.toasts.push({ ...toast, after: this.refreshing })
        this.showToasts()
      }
      // The #[Async] handler of the toast still runs: its answer has the toast too.
      if (!holdToast(sender, show)) toasts.push(toast)
    } catch (e) {
      console.error("[phem] A pushed toast has no valid detail.", e)
    }

    return false
  }

  // Dispatches the `phem:toast` events of the pushes on the root element, for the `phem-toast`
  // controller, when Turbo rendered the pushes and the refresh that waited when each toast came
  // ended: the toast shows the new page, and its `anchor` can be a new element. A later refresh
  // does not hold it. A toast of the `targets` selector (the instances of a component with
  // #[Broadcast]) shows only when the page has one of them then. A toast with the token of an
  // event (`sender`) also waits while an event of another root of the document runs: it can be
  // the event of the toast (the page in a modal), whose answer did not give its token yet.
  showToasts() {
    if (!this.toasts.length || this.pushing > 0 || !this.element.isConnected) return

    // The toasts show in their order: a toast that is not ready holds the toasts after it.
    const others = othersRunning(this)
    const isReady = ({ after, sender }) => after <= this.refreshed && (sender === null || !others)
    const waits = this.toasts.findIndex((toast) => !isReady(toast))
    const ready = waits === -1 ? this.toasts : this.toasts.slice(0, waits)
    this.toasts = waits === -1 ? [] : this.toasts.slice(waits)
    if (others && this.toasts.some(({ sender }) => sender !== null)) waiting.add(this)
    this.showPushPending()

    for (const { detail, targets, sender } of ready) {
      if (senders.has(sender ?? "")) continue
      if (targets !== null && !this.element.querySelector(targets)) continue

      this.element.dispatchEvent(new CustomEvent("phem:toast", { detail, bubbles: true }))
    }
  }

  // Marks the components of a refresh as stale: the component around the target, the components of
  // the `targets` selector (the instances of a component with #[Broadcast]), or the content of the
  // root element for a refresh with neither. A refresh of an event of this page (`data-phem-sender`)
  // skips a component that the event rendered with all the components in it: the refresh would
  // render nothing new. Returns whether one is stale.
  markRefresh(stream, target) {
    const rendered = this.sent.get(stream.getAttribute("data-phem-sender") ?? "")
    const fresh = (el) => rendered !== undefined && el !== null && [el, ...el.querySelectorAll(`[${FIBER}]`)].every((c) => rendered.has(c.getAttribute(FIBER)))

    const selector = stream.getAttribute("targets")
    if (selector === null) {
      if (!stream.hasAttribute("target")) return !fresh(this.element.querySelector(`[${FIBER}]`)) && this.markContentStale()
      return !fresh(componentOf(target)) && this.markStale(target)
    }

    let refresh = false
    for (const component of this.element.querySelectorAll(selector)) {
      if (fresh(component)) continue
      refresh = this.markStale(component) || refresh
    }

    return refresh
  }

  // A change of a feed in another request (see Phem\Stream\FeedPush), for the instances of the
  // `targets` selector that show the feed. A deleted item leaves the page at once. A new or a
  // changed item goes back to the server with the refresh: the server renders it in the feed with
  // the access rules of this user. A push of an event of this page skips a component that the
  // event rendered: its handler changed the feed. Returns whether one is stale.
  markFeed(stream) {
    const rendered = this.sent.get(stream.getAttribute("data-phem-sender") ?? "")
    const name = stream.getAttribute("data-phem-feed")
    const operation = stream.getAttribute("data-phem-feed-op")
    let refresh = false

    for (const component of this.element.querySelectorAll(stream.getAttribute("targets") ?? ":not(*)")) {
      const fiber = component.getAttribute(FIBER)
      const feed = elementById(component, `${fiber}-${name}`)
      if (rendered?.has(fiber) || !feed) continue

      if (operation === "delete") {
        elementById(feed, `${feed.id}-${stream.getAttribute("data-phem-feed-key")}`)?.remove()
        continue
      }

      this.feedItems.push({ feed: feed.id, token: stream.getAttribute("data-phem-item"), op: operation })
      refresh = this.markStale(component) || refresh
    }

    return refresh
  }

  // Marks the component around an element as stale. Returns false when the element is not in a component.
  markStale(el) {
    const component = componentOf(el)
    if (!component || !this.element.contains(component)) return false

    this.stale.add(component.getAttribute(FIBER))

    // Too many for one event: the content of the root element renders all of them.
    if (this.stale.size > MAX_STALE) {
      this.stale.clear()
      this.markContentStale()
    }

    return true
  }

  // The hot reload of `phemc watch` (debug mode only): the module loads only when the page has
  // the value. See phem_hot.js.
  connectHot() {
    // The hash of the document of the page in the browser (see applyHotDocument()).
    this.hotDocument = this.hotValue.document ?? null
    if (typeof this.hotValue.url !== "string") return

    const run = this.run
    import("./phem_hot.js")
      .then((hot) => {
        if (run === this.run && !this.inactive) this.hot = hot.connectHot(this)
      })
      .catch((e) => console.error("[phem] hot reload", e))
  }

  // After a build of `phemc watch`: the page renders again with its state and the new code. The
  // items of the feeds render again too (MAX_FEEDS at most): an event keeps them. A hot refresh
  // that waits in the queue takes the next messages: no second one.
  hotRefresh() {
    if (this.inactive || !this.element.isConnected || this.hotWaits) return

    this.markContentStale()
    for (const item of this.element.querySelectorAll("[data-phem-feed] > [data-phem-item]")) {
      if (this.feedItems.length >= MAX_FEEDS) break
      if (rootOf(item) !== this.element) continue

      this.feedItems.push({ feed: item.parentElement.id, token: item.getAttribute("data-phem-item"), op: "update" })
    }

    const run = this.run
    this.hotWaits = true
    this.queue = this.queue
      .then(() => {
        this.hotWaits = false
        if (run === this.run) return this.send(this.element, null, { ...REFRESH_EVENT, hot: true, document: this.hotDocument }, () => {})
      })
      .catch((e) => console.error("[phem]", e))
  }

  // The document around the root element in the answer of a hot refresh: only the root of the URL
  // of the browser changes it (not the root of a modal route).
  async applyHotDocument(data) {
    if (!data.documentHash || this.hasUrlValue || !this.hot) return

    if (await this.hot.applyDocument(data.document, data.previousDocument ?? null)) this.hotDocument = data.documentHash
  }

  // Marks the content of the root element (its first component) as stale. Returns false when it has none.
  markContentStale() {
    const content = this.element.querySelector(`[${FIBER}]`)
    if (content) this.stale.add(content.getAttribute(FIBER))
    return content !== null
  }

  // Sends one refresh after REFRESH_WAIT, for all the refreshes until then. It goes in the queue
  // of the events, so it waits for the event that runs.
  scheduleRefresh() {
    clearTimeout(this.refreshTimer)
    const refresh = this.beginRefresh()
    this.refreshTimer = setTimeout(() => {
      // A job of an earlier run (see connect()) does not run: the page changed.
      const run = this.run
      this.queue = this.queue
        .then(() => (run === this.run && this.stale.size ? this.send(this.element, null, REFRESH_EVENT, () => {}) : null))
        .catch((e) => console.error("[phem]", e))
        .finally(() => this.endRefresh(refresh))
    }, REFRESH_WAIT)
  }

  // A refresh starts to wait: the page shows `data-phem-push-pending` until its end. Returns its number.
  beginRefresh() {
    this.refreshing = ++this.refreshes
    this.showPushPending()
    return this.refreshing
  }

  // A refresh ended. A newer refresh started since then: the page waits for that one still.
  endRefresh(refresh) {
    this.refreshed = Math.max(this.refreshed, refresh)
    if (this.refreshing === refresh) {
      this.refreshing = 0
      this.showPushPending()
    }

    this.showToasts()
  }

  // Loads each `<Suspense>` boundary that shows its fallback (`data-phem-load`, the id of its load
  // handler): at once, or with `data-phem-lazy` when it comes into view. The load starts in a turn
  // of the queue, so it sends the newest state, and runs beside it (see Loads). A boundary loads
  // one time: after a failed load, it keeps its fallback.
  loadBoundaries() {
    const boundaries = [...this.element.querySelectorAll("[data-phem-load]")]
    this.loads.keep(new Set(boundaries.map((el) => el.getAttribute("data-phem-load"))))

    for (const el of boundaries) {
      if (this.loads.has(el.getAttribute("data-phem-load"))) continue
      if (el.hasAttribute("data-phem-lazy") && this.boundaryObserver) this.boundaryObserver.observe(el)
      else this.loadBoundary(el)
    }
  }

  // The boundaries that start to load in the same task (when the page starts, after a morph, or
  // when they come into view together) go in one load event (see sendLoads()).
  loadBoundary(el) {
    this.boundaryObserver?.unobserve(el)
    const handler = el.getAttribute("data-phem-load")
    if (!handler || this.loads.has(handler)) return

    this.loads.start(handler)
    this.loadBatch.push({ el, handler })
    if (this.loadBatch.length === 1) queueMicrotask(() => this.sendLoads())
  }

  // Sends one load event for the boundaries of loadBoundary(): one request, and the server renders
  // them in one pass. The event goes from the first boundary, so its `phem:send` and `phem:done`
  // have the first handler id. Each boundary shows the loading state.
  sendLoads() {
    // More boundaries go in the next load events.
    const batch = this.loadBatch.splice(0, MAX_LOADS)
    if (this.loadBatch.length > 0) queueMicrotask(() => this.sendLoads())

    if (!batch.length) return

    const ends = batch.slice(1).map(({ el, handler }) => this.startLoading(el, handler))
    const handlers = batch.map(({ handler }) => handler)
    this.sendLoad(batch[0].el, handlers, (result) => {
      ends.forEach((end) => end())

      // A boundary with no error slot that throws fails the event of all of them (a server
      // error): load each one alone, so the others show their children.
      if (result === false && batch.length > 1) for (const { el, handler } of batch) if (el.isConnected) this.sendLoad(el, [handler])
    })
  }

  // Sends the load event of some boundaries, from the element of the first one. `end(result)` runs
  // at its end, with false after a server error.
  sendLoad(el, handlers, end = () => {}) {
    const run = this.run
    for (const handler of handlers) this.loads.start(handler)

    const load = { type: "load", value: null, checked: null, key: null, form: null, ...(handlers.length > 1 ? { loads: handlers } : {}) }
    this.enqueue(el, "data-phem-load", handlers[0], load, new Set(), (ok, result) => {
      if (run !== this.run) return

      const again = this.loads.end(handlers)
      end(result)
      if (again) this.loadBoundaries()
    })
  }

  // Watches the `onVisible` and the `onPoll` elements of the page (see VisibleTriggers and Polls),
  // with one query of the page.
  watchTriggers() {
    if (this.inactive) return

    const elements = [...this.element.querySelectorAll("[data-phem-on-visible], [data-phem-on-poll][data-phem-poll]")]
    this.visibleTriggers.scan(elements)
    this.polls.scan(elements)
  }

  // Sends an event that the browser makes itself, with no DOM event: `visible` (onVisible) or
  // `poll` (onPoll). It goes as the other events: `phem:before-queue`, a debounce or a throttle,
  // and the queue. `end(ok)` runs one time, at the end of the event (after its update). Returns
  // false when it did not go: then `end` does not run. A listener of `phem:before-queue` that
  // cancels it drops it: `detail.resume()` does not send it, and the next view or poll sends a
  // new event.
  sendOwn(el, type, end) {
    const attr = `data-phem-on-${type}`
    const handler = el.getAttribute(attr)
    if (this.inactive || !handler || !el.isConnected || !this.element.contains(el)) return false

    const event = { type, target: el, preventDefault() {} }
    let payload = null
    let dropped = false
    const read = () => (payload ??= this.payload(el, event, type, null))
    const send = () => !dropped && this.schedule(el, attr, handler, type, read(), end)
    // It does not wait for a lazy controller that asks: it drops, as after a "no" (see allowed()).
    if (!this.allowed(el, handler, event, type, read, send, { wait: false })) {
      dropped = true
      return false
    }

    send()
    return true
  }

  // data-action="click->phem#dispatch input->phem#dispatch ..." on the root element.
  dispatch(event) {
    if (this.inactive) {
      if (event.type === CALL_EVENT) console.warn("[phem] a phem:call event came before the page has its state, or on a page with no events: the handler does not run", event.target)
      if (event.type === "submit") this.refuseSubmit(event)
      return
    }

    const type = eventType(event)

    // `phem:cancel`: the click stops the events of the handler, with no request.
    if (event.type === "click") {
      const cancel = event.target.closest?.("[data-phem-cancel]")
      if (cancel && this.element.contains(cancel)) this.cancelEvents(cancel)
    }

    // An element is a drop target only when its dragover is cancelled: the drop must find its
    // handler, also through a `phem:stop` element (see handlerElement()).
    if (event.type === "dragover" && this.handlerElement({ type: "drop", target: event.target })) event.preventDefault()

    // A field of a form that the user changes is touched, also while its event waits.
    const changed = event.target
    if ((event.type === "input" || event.type === "change") && changed.name && changed.form && this.element.contains(changed.form) && !changed.hasAttribute(TOUCHED)) {
      changed.setAttribute(TOUCHED, "")
      this.clientMarks.add(changed)
    }

    const el = this.handlerElement(event)
    if (!el && event.type === CALL_EVENT) {
      const stopped = event.target.closest?.("[data-phem-on-call]")
      console.warn(
        stopped && this.element.contains(stopped)
          ? "[phem] a phem:stop element keeps this phem:call event from the onCall handler around it"
          : "[phem] a phem:call event has no onCall handler: dispatch it on the element of the handler, or on an element in it",
        event.target,
      )
      return
    }

    if (!el) {
      const live = this.liveElement(event)
      // Its "handler" is the key of the field: the server gets null (see fetchWithRetry()).
      if (live) this.schedule(live, "data-phem-live", live.getAttribute("data-phem-bind"), event.type, { type: event.type, live: true })
      return
    }

    const key = event.type === "keydown" || event.type === "keyup"
    // The Enter that chooses a word of an input method (Japanese, Chinese, Korean) is not a key
    // of the user for the page.
    if (key && isComposing(event)) return

    // `phem:key="Enter"`: the other keys do not send the event, and keep their default action.
    const filter = el.getAttribute("data-phem-key-filter")
    if (filter !== null && key && !matchesKey(filter, event)) return

    if (event.type === "submit") {
      event.preventDefault()
      // The first submit of this form still runs.
      if (this.locked.has(el)) return
    }

    // `phem:lock`: the first event of the element still runs.
    if (el.hasAttribute("data-phem-lock") && this.locked.has(el)) return

    if ((CANCELLED_EVENTS.has(event.type) && !keepsDefault(event)) || el.hasAttribute("data-phem-prevent")) event.preventDefault()

    // The answer of an event redirected, and the page leaves: an event now would run on the
    // server again (a second click on "Save" while the next page loads makes a second order).
    if (this.leaving) return

    // The detail of a call as it is at the time of the call, as the request sends it: JSON.
    let detail = null
    if (event.type === CALL_EVENT) {
      try {
        detail = JSON.parse(JSON.stringify(event.detail ?? null) ?? "null")
      } catch (e) {
        console.error("[phem] the detail of a phem:call event cannot be JSON: the handler does not run", e, event.target)
        return
      }
    }

    // The payload of the DOM event: after the listeners of `phem:before-queue`, which can change
    // the fields, and before a cancel resets them (see allowed()).
    const attr = el._phemAttr
    const handler = el.getAttribute(attr)
    let payload = null
    const read = () => (payload ??= this.payload(el, event, type, detail))
    const send = () => this.schedule(el, attr, handler, type, read())

    if (!this.allowed(el, handler, event, type, read, send)) {
      // The field has its value again: the user did not touch it.
      if (this.clientMarks.delete(changed)) changed.removeAttribute(TOUCHED)
      return
    }

    send()
  }

  // The submit of a form with a handler on a page with no events: a Turbo preview, or a page whose
  // stream failed. The browser would load the page again, and the user would lose the fields. A
  // form with an `action` or another method (`get`, `dialog`) has its own way to submit: it keeps
  // it. The server gives the method `post` to a form with no method.
  refuseSubmit(event) {
    const { target: form, submitter } = event
    const method = submitter?.getAttribute("formmethod") ?? form.getAttribute("method") ?? "post"
    // The handler can be on an element around the form.
    const el = this.handlerElement(event)
    if (!el || form.hasAttribute("action") || submitter?.hasAttribute("formaction") || method.toLowerCase() !== "post") return

    event.preventDefault()
    // The page stays with no events: the user must know that the submit did not go.
    if (this.failed) this.showError(el.getAttribute(el._phemAttr), null)
  }

  // The payload of the DOM event of a handler element.
  // `type` is the type of the handler event (see eventType()), and `detail` the detail of a call.
  payload(el, event, type, detail) {
    // A submit, a change or a click of an element in a form sends the fields of the form, so its
    // handler can submit a Symfony form with them. The change and the click send the touched
    // fields too. The files go with the submit only.
    const submit = event.type === "submit"
    const form = FORM_EVENTS.has(event.type) ? formOf(el) : null
    const { fields, files } = form && this.element.contains(form) ? formFields(form, submit ? event.submitter : null) : { fields: null, files: [] }
    const payload = {
      type,
      // The text of the user: a controller can show another text (see phem_fields.js).
      value: "value" in el ? textValue(el) : null,
      checked: "checked" in el ? el.checked : null,
      key: event.key ?? null,
      form: fields,
    }

    if (fields && !submit) payload.touched = touchedNames(form)

    // An element in an item of a feed: the server loads the item again, so its handler is in the
    // render (see Phem\Rendering\FeedBinder). Not in the event data: fetchWithRetry() sends it.
    const item = el.closest("[data-phem-item]")
    const feed = item?.parentElement
    if (item && feed?.hasAttribute("data-phem-feed") && this.element.contains(feed)) {
      payload.item = { feed: feed.id, token: item.getAttribute("data-phem-item") }
    }

    // Not in the JSON: fetchWithRetry() sends the files as parts of a multipart body. The handler
    // can take them: then the controller empties their inputs (see clearFiles()).
    if (submit && files.length) {
      payload.fileInputs = sentFileInputs(form)
      payload.files = withUploadModes(files, (name) => payload.fileInputs.find(([input]) => input.name === name)?.[0])
    }

    // The text of a drop or a paste: the paste fires before the browser inserts it in the field.
    const transfer = transferOf(event)
    if (transfer) payload.text = transfer.getData?.("text/plain") ?? ""

    const transferred = transferredFiles(event)
    if (transferred.length) payload.files = withUploadModes(transferred, () => el)

    // The data of the JS code that calls the handler: it goes as JSON.
    if (type === "call") payload.detail = detail

    return payload
  }

  // Dispatches the cancelable `phem:before-queue` on the element of a handler, before its event goes.
  // A listener that cancels it (as `phem-confirm` does) stops the event: the DOM event does not do
  // its default action, and a field that changed gets the value of the server render again.
  //
  // A built-in controller that asks (`phem-confirm`, see phem_pending_question.js) can be lazy:
  // when the closest asking element does not have it yet, the event waits as a cancelled one.
  // `phem:before-queue` goes when the controller connects, and its listener asks then. When it
  // does not connect in ASK_WAIT ms, `window.confirm()` asks in its place. With `wait: false` (an
  // event of the browser, see sendOwn()), such an event drops at once, as after a "no".
  //
  // `detail.resume()` sends the event that the listener cancelled, later (for example after the
  // user confirms in a `<dialog>`): with the payload of the DOM event, and with no new
  // `phem:before-queue`. It sends the event one time only. It does nothing when the event was not
  // cancelled, when it dropped, or when the page has no events. In the dispatch, it undoes the
  // cancel: the event goes as if no listener cancelled it. `detail.signal` aborts when the event
  // drops (see HeldEvents): then resume() does nothing.
  //
  // `detail.drop()` drops the event that the listener cancelled: the user said no. The event
  // drops, as after a morph of its element: `detail.signal` aborts, and the element gets
  // `phem:drop`, so a `phem-optimistic` change of the DOM event goes back.
  allowed(el, handler, event, type, read, send, { wait = true } = {}) {
    const hold = new AbortController()
    let before = null
    // The event waits for the controller that asks (see PendingQuestions).
    let waiting = false
    let dispatching = false
    let resumed = false
    let release = () => {}
    const held = () => waiting || !!before?.defaultPrevented
    hold.signal.addEventListener("abort", () => {
      release()
      this.notify(el, handler, "drop")
    }, { once: true })
    const drop = () => {
      if (!resumed && held()) hold.abort()
    }
    const resume = () => {
      // The page leaves after a redirect: the held event does not go (see dispatch()).
      if (this.leaving && !resumed && held()) hold.abort()
      if (resumed || !held() || hold.signal.aborted || this.inactive || !el.isConnected) return
      // The first submit of this form, or the first event of a `phem:lock` element, still runs.
      if ((event.type === "submit" || el.hasAttribute("data-phem-lock")) && this.locked.has(el)) return

      resumed = true
      release()
      if (!dispatching) send()
    }

    // The event cannot go any more: no question for it.
    const gone = () => this.leaving || this.inactive || !el.isConnected
    // Sends a waiting event that the user accepted. When resume() refuses it (a lock that came
    // while it waited), it drops, so a `phem-optimistic` change goes back.
    const accept = () => {
      resume()
      if (!resumed) hold.abort()
    }

    // Dispatches `phem:before-queue`. True when no listener holds the event.
    const ask = () => {
      before = new CustomEvent("phem:before-queue", { detail: { handler, type, resume, drop, signal: hold.signal }, bubbles: true, cancelable: true })
      dispatching = true
      const allowed = el.dispatchEvent(before) || resumed
      dispatching = false

      return allowed
    }

    const pending = this.pendingQuestions.find(el)
    if (pending && !wait) {
      this.pendingQuestions.skip(pending)
      return false
    }

    if (pending) {
      waiting = true
      this.pendingQuestions.wait(pending, el, hold.signal, {
        // The controller connected: its listener asks now. `waiting` stays true in the dispatch,
        // so a resume() of the listener counts.
        ready: () => {
          if (gone()) {
            hold.abort()
          } else if (ask()) {
            // resume() in the dispatch did the checks. Else no listener held it: it goes, with
            // the checks of resume().
            if (resumed) send()
            else accept()
          }

          waiting = false
        },
        timeout: (message) => {
          if (gone()) hold.abort()
          else if (window.confirm(message)) accept()
          else drop()

          waiting = false
        },
        drop,
      })
    } else if (ask()) {
      return true
    }

    // resume() sends the values of the DOM event, from before the reset of the field.
    read()
    // A listener that dropped the event in the dispatch (`window.confirm()` said no).
    if (!hold.signal.aborted) release = this.heldEvents.add(el, hold)

    event.preventDefault()
    if (event.type === "input" || event.type === "change") {
      // The field that changed: the element, or a field of a form with the handler. All the radio
      // buttons of the group: the radio button that was checked is checked again.
      const field = el instanceof HTMLFormElement ? event.target : el
      const radios = field.type === "radio" && field.name ? [...(field.form ?? this.element).querySelectorAll('input[type="radio"]')].filter((r) => r.name === field.name) : [field]
      radios.forEach(resetField)
      this.markDirty()
    }

    return false
  }

  // Sends an event after its wait (debounce or throttle), or at once. The DOM event gets an id:
  // `phem:queue` gives it in the dispatch of the DOM event, so a Stimulus action of the element
  // knows its event. A held event gets it later, when `detail.resume()` of `phem:before-queue`
  // sends it (see allowed()). The event that carries it gives it in `ids` (more than one when the DOM event
  // replaced or joined an event that waits).
  // `end(ok)` runs at the end of the event (see enqueue()).
  schedule(el, attr, handler, type, payload, end = null) {
    const id = ++this.lastId
    const send = (ids) => this.enqueue(el, attr, handler, payload, ids, end)
    const wait = this.timing(el, type)
    const timeout = asyncTimeout(el, attr)
    if (timeout !== null) payload.async = timeout
    this.notify(el, handler, "queue", { id, type })

    if (wait) {
      this.defer(el, attr, wait, id, send, handler)
    } else {
      // The waiting events first, so the server gets all the input before this event.
      this.flush()
      send(new Set([id]))
    }
  }

  // Puts an event in the queue. An event of COALESCED_EVENTS that waits in the queue for the same
  // handler and element takes the new payload, and the new event does not go in the queue. The
  // live events of a group of bound fields (the checkboxes of a list) count as the events of its
  // first field: a "select all" that changes 100 checkboxes sends one event.
  // `end(ok, result)` runs at the end of the event, after its update, also when it failed (ok is
  // false). `result` is false after a server error (see send()).
  // `replay` is the event of an earlier load of the page (see replayOfflineQueue()), and `parent`
  // the job whose handler made the call of the event (see runCalls()). Returns the job of the event,
  // or null when the event joined one that waits.
  //
  // An event with `payload.async` (the handler is #[Async]) starts in its turn, but the events
  // after it do not wait for its end (see AsyncSlots). A replay keeps the order of its events. The
  // load of a `<Suspense>` boundary does the same (see Loads).
  enqueue(el, attr, handler, payload, ids = new Set(), end = null, replay = null, parent = null) {
    const coalesce = !replay && !parent && COALESCED_EVENTS.has(payload.type)
    const group = payload.live ? (this.boundFields(handler)[0] ?? el) : el
    const waiting = coalesce ? (this.waiting.get(group) ?? new Map()) : null
    const old = waiting?.get(attr)
    // A `phem:cancel` click stopped the waiting event: the new event waits on its own.
    if (old && old.handler === handler && !old.cancelled) {
      old.payload = payload
      for (const id of ids) old.ids.add(id)
      if (end) old.ends.push(end)
      // The new payload takes the bound values of now.
      if (old.offline || !navigator.onLine) {
        old.bound = this.dirtyBound()
        this.goOffline([old])
      }

      return null
    }

    // `bound` is the bound values of the event: from the time the browser went offline for an
    // event that waits, so the values that the user types later go with the later events.
    // `abort` stops the request of the event (see cancelEvents()).
    const job = { el, handler, payload, ids, ends: end ? [end] : [], bound: replay?.bound ?? null, offline: false, left: false, replay, parent, abort: new AbortController(), cancelled: false }
    this.queued.add(job)
    let ok = false
    if (coalesce) {
      waiting.set(attr, job)
      this.waiting.set(group, waiting)
    }

    // The events of the user keep their bound values while they wait for the connection, and the
    // offline queue keeps them: the browser sends the others again itself.
    if (!BROWSER_EVENTS.has(payload.type)) {
      this.jobs.add(job)
      if (replay || !navigator.onLine) this.goOffline([job])
    }

    const upload = payload.files ? { progress: 0 } : null
    const loads = payload.type === "load" && !boundariesOf(handler, payload).some((boundary) => this.loads.isInQueue(boundary))
    const beside = (payload.async !== undefined || loads) && !replay
    // The component of an #[Async] handler stays usable: only the element of the event is busy.
    const done = this.startLoading(el, handler, upload, beside && !loads ? (parent ? [] : [el]) : undefined)
    // After formFields(): a disabled control is not in the form data.
    const unlock = parent ? () => {} : payload.type === "submit" && el instanceof HTMLFormElement ? this.lockForm(el) : el.hasAttribute("data-phem-lock") ? this.lockTrigger(el) : () => {}
    const onProgress = upload && ((loaded, total) => this.uploadProgress(el, handler, payload.files, upload, loaded, total))

    // The run of the root when the event joins the queue: a visit that keeps the layout starts
    // another run (see connect()), and the events of the page before it do not run.
    const run = this.run
    const start = (release = () => {}) => {
      if (waiting?.get(attr) === job) {
        waiting.delete(attr)
        if (!waiting.size) this.waiting.delete(group)
      }

      // The page left with the event in the offline queue (see disconnect()), a visit kept the
      // layout (another run), or the server did not take an earlier event of the same replay.
      if (job.left || run !== this.run || job.replay?.segment.dropped) return

      // A `phem:cancel` click stopped the event while it waited: it does not go.
      if (isCancelled(job)) {
        this.notify(el, job.handler, "drop", { ids: [...job.ids] })
        return
      }

      // An event that waited for an event that redirected: the page leaves, and the event would
      // run on the server again (a second click on "Pay" while the first one runs).
      if (this.leaving) {
        this.notify(el, job.handler, "drop", { ids: [...job.ids] })
        return
      }

      if (job.replay?.first) this.startReplay(job.replay.segment)

      const options = { bound: job.bound, replay: job.replay?.segment ?? null, job, release }
      const onDone = (result) => (ok = result)
      if (loads) {
        // Its boundaries left the page while it waited for a place: the server renders nothing.
        if (!boundariesOf(handler, payload).some((boundary) => this.element.querySelector(`[data-phem-load="${boundary}"]`))) {
          this.notify(el, handler, "drop", { ids: [...ids] })
          return
        }

        const load = this.loads.leave(boundariesOf(handler, payload), this.state, { formValues: this.formValues(), sentAt: performance.now() })

        // The pushes wait for its content.
        return this.send(el, handler, payload, () => {}, null, ids, onDone, { ...options, load })
      }

      // The locks of an #[Async] event stay to its end: its answer does not render the page.
      if (beside) return this.sendNow(el, job.handler, job.payload, () => {}, onProgress, job.ids, onDone, options)

      this.runningJob = job

      return this.send(el, job.handler, job.payload, unlock, onProgress, job.ids, onDone, options)
    }

    let result
    const settle = (sent) =>
      sent
        .then((value) => (result = value))
        .catch((e) => {
          ok = false
          console.error("[phem]", e)
        })
        .finally(() => {
          this.queued.delete(job)
          if (this.runningJob === job) this.runningJob = null
          if (job.replay) {
            job.replay.segment.done++
            if (ok) job.replay.segment.sent++
          }

          if (this.jobs.delete(job)) this.saveOfflineQueue()
          this.streamTargets?.release(job)
          unlock()
          done()
          for (const end of job.ends) end(ok, result)
        })

    if (!beside) {
      this.queue = settle(this.queue.then(() => start()))
      return job
    }

    const slots = this.asyncSlots
    this.queue = this.queue.then(() => {
      settle(slots.run(handler, start))
    })

    return job
  }

  // Sends the calls of `$reply->then()` of the answer of `job`: each one is an event of the
  // queue, or beside it when its method is #[Async]. The text that the handler streamed stays
  // until the answer of the last one. Resolves at the end of all of them, with false when one
  // failed. A call of an event of the browser (a poll) has its type: it does not scroll the page,
  // and does not count as an action of the user.
  async runCalls(job, calls = []) {
    const { type, fileInputs } = job.payload
    let last = null
    const ends = calls.map(
      ({ handler, async, data, signature }) =>
        new Promise((end) => {
          const payload = { type: BROWSER_EVENTS.has(type) ? type : "then", call: { data, signature }, ...(async === undefined ? {} : { async }), ...(fileInputs ? { fileInputs } : {}) }
          last = this.enqueue(this.componentRoot(handler), "data-phem-then", handler, payload, new Set(), end, null, job)
        }),
    )
    if (last) this.streamTargets?.pass(job, last)

    return (await Promise.all(ends)).every(Boolean)
  }

  // The events of these jobs wait for the connection: they go in the offline queue. A job that
  // has no bound values gets the values of now; a job that runs has the values that it sends
  // (see sendNow()).
  goOffline(jobs) {
    let now = null
    for (const job of jobs) {
      if (!this.jobs.has(job)) continue

      job.bound ??= now ??= this.dirtyBound()
      job.offline = true
    }

    this.saveOfflineQueue()
  }

  // Writes the events of the user in the queue to the offline queue while one of them waits for
  // the connection, with the signed state before the first of them. It removes the record when
  // none waits. An event that runs now is in the record too: its state is the state before it.
  // The first event of a replay segment that did not start yet carries the state of its segment.
  saveOfflineQueue() {
    if (!this.offlineQueue) return

    const jobs = [...this.jobs]
    if (!jobs.some((job) => job.offline)) {
      this.offlineQueue.remove()
      return
    }

    // A password does not go in the storage of the browser: the events wait in the page only.
    const passwords = this.passwordFields()
    if (jobs.some(({ payload, bound }) => (payload.form ?? []).some(([name, value]) => passwords.names.has(name) && value !== "") || Object.entries(bound ?? {}).some(([key, value]) => passwords.keys.has(key) && value !== ""))) {
      console.warn("[phem] an event that waits for the connection has a password: the offline queue does not keep the events")
      this.offlineQueue.remove()
      return
    }

    let now = null
    const events = jobs.map((job) => {
      // The file inputs stay in the page: the files go with the event.
      const { fileInputs, ...event } = job.payload
      const entry = { handler: job.handler, event, bound: job.bound ?? (now ??= this.dirtyBound()) }
      const segment = job.replay?.first && job !== this.runningJob ? job.replay.segment : null

      return segment ? { ...entry, state: segment.state, signature: segment.signature } : entry
    })
    this.offlineQueue.save({ url: withoutHash(this.pageUrl()), modal: inModalRoute(this.element), state: this.state, signature: this.signature, events })
  }

  // The password inputs of the page: their form field names, and their bound keys.
  passwordFields() {
    const inputs = [...this.element.querySelectorAll('input[type="password"]')]

    return {
      names: new Set(inputs.map((input) => input.name).filter(Boolean)),
      keys: new Set(inputs.map((input) => input.getAttribute("data-phem-bind")).filter(Boolean)),
    }
  }

  // Loads the offline queue. The events that an earlier load of this page did not send go first
  // (see replayOfflineQueue()): the events of this load wait for them.
  async startOfflineQueue() {
    const run = this.run

    let records = []
    try {
      const { OfflineQueue } = await loadOfflineQueue()
      if (run !== this.run || !OfflineQueue.supported()) return

      this.offlineQueue = new OfflineQueue()
      records = await this.offlineQueue.take(withoutHash(this.pageUrl()), this.offlineQueueMaxAgeValue, inModalRoute(this.element))
    } catch (e) {
      console.warn("[phem] the offline queue could not be read", e)
    }

    // Also with no record: an event can wait for the connection since before the queue loaded.
    return this.replayOfflineQueue(records)
  }

  // Sends the events of the records that an earlier load of this page kept (see OfflineQueue),
  // the oldest record first. A segment of events starts from its own signed state: the state of
  // the record, or of the event that starts it. Resolves at the end of the replay: the events
  // that came in the meantime wait for it, and come after it in the offline queue.
  replayOfflineQueue(records) {
    const tail = this.queue
    const later = [...this.jobs]
    this.queue = Promise.resolve()
    this.jobs.clear()

    for (const record of records) {
      let segment = null
      for (const { handler, event, bound, state, signature } of record.events ?? []) {
        const first = segment === null || state !== undefined
        if (first) segment = { state: state ?? record.state, signature: signature ?? record.signature, events: 0, done: 0, sent: 0, dropped: false }
        segment.events++
        this.enqueue(this.componentRoot(handler), "data-phem-replay", handler, event, new Set(), null, { segment, bound, first })
      }
    }

    for (const job of later) this.jobs.add(job)
    this.saveOfflineQueue()

    const replay = this.queue
    this.queue = tail

    return replay
  }

  // Before the first event of a segment: the page takes the signed state of the segment. The
  // page shows the render of the state of now, so the first event renders all the content again.
  startReplay(segment) {
    segment.before = { state: this.state, signature: this.signature }
    this.state = segment.state
    this.signature = segment.signature
    segment.content = this.markContentStale() ? this.element.querySelector(`[${FIBER}]`).getAttribute(FIBER) : null
    this.element.dispatchEvent(new CustomEvent("phem:replay", { detail: { events: segment.events }, bubbles: true }))
  }

  // The server did not take an event of a replay (a `409`: the state is too old, or the page
  // changed): the page does not load again, and the other events of the segment do not go. When
  // the server took no event of the segment, the page gets its own state again.
  dropReplay(segment, status) {
    segment.dropped = true
    if (segment.sent === 0) {
      this.state = segment.before.state
      this.signature = segment.before.signature
      if (segment.content) this.stale.delete(segment.content)
    }

    const detail = { events: segment.events - segment.done, status }
    console.warn("[phem] the server did not take the events of the offline queue", detail)
    this.element.dispatchEvent(new CustomEvent("phem:replay-failed", { detail, bubbles: true }))
  }

  // The bound values that the user changed: key => value.
  dirtyBound() {
    return Object.fromEntries(Object.entries(this.boundValues()).filter(([, { dirty }]) => dirty).map(([key, { value }]) => [key, value]))
  }

  // The wait of an event: {debounce: ms or "blur"}, {throttle: ms}, or null to send it at once.
  timing(el, type) {
    if (type === "submit" || type === "focusout") return null

    const { phemDebounce: debounce, phemThrottle: throttle } = el.dataset
    if (throttle !== undefined) {
      const ms = Number(throttle)
      return ms > 0 ? { throttle: ms } : null
    }

    // An event that the browser makes itself has no blur: it goes at once.
    if (debounce === "blur") return type === "visible" || type === "poll" ? null : { debounce }
    if (debounce !== undefined) {
      const ms = Number(debounce)
      return ms > 0 ? { debounce: ms } : null
    }

    // An `input` event comes from a text input (see handlerElement()).
    return type === "input" && this.debounceValue > 0 ? { debounce: this.debounceValue } : null
  }

  // Makes an event wait for its debounce or its throttle. A new event of the same handler and
  // element replaces the event that waits, and the event carries the ids of both DOM events.
  defer(el, attr, wait, id, send, handler) {
    const pending = this.pending.get(el) ?? new Map()
    this.pending.set(el, pending)
    const entry = pending.get(attr)

    if (wait.throttle) {
      if (entry) {
        // Keep the time of the throttle: send the newest event then.
        entry.send = send
        entry.ids.add(id)
        return
      }

      const left = (this.sentAt.get(el)?.get(attr) ?? -Infinity) + wait.throttle - performance.now()
      pending.set(attr, { send, handler, ids: new Set([id]), timer: left > 0 ? setTimeout(() => this.release(el, attr), left) : null })
      if (left <= 0) this.release(el, attr)
      return
    }

    clearTimeout(entry?.timer)
    const timer = wait.debounce === "blur" ? null : setTimeout(() => this.release(el, attr), wait.debounce)
    pending.set(attr, { send, handler, ids: (entry?.ids ?? new Set()).add(id), timer })
  }

  // Sends the waiting event of a handler of an element.
  release(el, attr) {
    const pending = this.pending.get(el)
    const entry = pending?.get(attr)
    if (!entry) return

    clearTimeout(entry.timer)
    pending.delete(attr)
    if (!pending.size) this.pending.delete(el)

    // A morph or a push removed the element while its event waited: the fiber id of a component
    // comes from its index, so the handler can belong to another component now (see HeldEvents).
    if (!el.isConnected || !this.element.contains(el)) {
      this.notify(el, entry.handler, "drop", { ids: [...entry.ids] })
      return
    }

    const sent = this.sentAt.get(el) ?? new Map()
    sent.set(attr, performance.now())
    this.sentAt.set(el, sent)
    entry.send(entry.ids)
  }

  // Sends the waiting events of an element and of the elements around it (the form of a field), or
  // of all the elements, in the order they came.
  flush(target = null) {
    for (const [el, pending] of [...this.pending]) {
      if (target === null || el.contains(target)) for (const attr of [...pending.keys()]) this.release(el, attr)
    }
  }

  // `phem:lock`: locks the element while its event runs, as a button of a form that submits (see
  // LOCKS). It gets `aria-disabled="true"`, keeps the focus, and a click on it does nothing.
  // Returns the function that ends it.
  lockTrigger(el) {
    if (this.locked.has(el)) return () => {}

    const lock = lockControl(el, LOCKS.button)
    if (!lock) return () => {}

    const controls = new Map([[el, lock]])
    this.locked.set(el, controls)

    return () => {
      if (this.locked.get(el) !== controls) return
      this.locked.delete(el)
      lock.set(el, false)
    }
  }

  // Locks the controls of a form while its submit event runs. Returns the function that ends it.
  lockForm(form) {
    if (form.dataset.phemDisable === "false") return () => {}

    const controls = new Map()
    for (const control of form.elements) {
      // The Stop button of the event stays usable. A disabled `<fieldset>` disables all its controls: the
      // text fields and the buttons in it would lose the focus. Each control has its own lock.
      if (control instanceof HTMLFieldSetElement || control.hasAttribute("data-phem-cancel")) continue

      const lock = lockControl(control)
      if (lock) controls.set(control, lock)
    }

    this.locked.set(form, controls)

    return () => {
      if (this.locked.get(form) !== controls) return
      this.locked.delete(form)
      controls.forEach((lock, control) => lock.set(control, false))
    }
  }

  // Shows the loading state of an event after the delay, on its element and its component (or on
  // `targets`). Returns the function that ends it.
  startLoading(el, handler, upload = null, targets = new Set([el, componentOf(el) ?? this.element])) {
    const event = { handler, el, upload }
    const run = this.run
    let shown = false

    const timer = setTimeout(() => {
      if (run !== this.run) return

      shown = true
      targets.forEach((t) => this.markLoading(t, 1))
      this.running.add(event)
      this.showLoadingElements()
    }, this.loadingDelayValue)

    return () => {
      clearTimeout(timer)
      // The end of the run ended it (see stopLoading()).
      if (!shown || run !== this.run) return

      targets.forEach((t) => this.markLoading(t, -1))
      this.running.delete(event)
      this.showLoadingElements()
    }
  }

  // Ends the loading states and the locks of a page that the Back button restored from the Turbo
  // cache: the events that ran when the user left the page do not end on it. A lock has a mark,
  // because the server can render `aria-disabled`, `readonly` or `disabled` too.
  endCachedLoading() {
    for (const el of [this.element, ...this.element.querySelectorAll(".phem-loading")]) if (el.classList.contains("phem-loading")) showLoading(el, false)
    this.showLoadingElements()

    // A button with `form="…"` can be out of the root element.
    for (const control of document.querySelectorAll(`[${CACHED_LOCK}]`)) {
      LOCKS[control.getAttribute(CACHED_LOCK)]?.set(control, false)
      control.removeAttribute(CACHED_LOCK)
    }
  }

  // Ends the loading states and the locks of the events of this run. A visit that keeps the layout
  // keeps its elements, and an event of the page before it does not change them any more.
  stopLoading() {
    // First: a stream gives its element the `aria-busy` of a loading state back.
    this.streamTargets?.releaseAll()
    if (!this.loading.size && !this.running.size && !this.locked.size) return

    for (const el of this.loading.keys()) showLoading(el, false)
    this.loading.clear()
    this.running.clear()
    this.showLoadingElements()

    for (const controls of this.locked.values()) controls.forEach((lock, control) => lock.set(control, false))
    this.locked.clear()
  }

  // Shows each `phem:loading` and `phem:progress` element with an event that runs, and hides the
  // others.
  showLoadingElements() {
    for (const t of this.element.querySelectorAll("[data-phem-loading]")) t.hidden = !this.isLoading(t)
    for (const t of this.element.querySelectorAll("[data-phem-progress]")) this.showProgress(t)
  }

  // The event that runs for the handler of a `phem:loading` or `phem:progress` element, or null.
  // The scope of the element is the fiber of its component and the fingerprint of the handler. A
  // handler id is `<fiber>.<fingerprint>`, with `~<n>` for the same handler two times. The event
  // matches when it has the same fingerprint, and one component is in the other: a child can get
  // the handler as a prop, and send the event or show the element. With `upload`, only an event
  // with files matches.
  runningEvent(el, scope, upload = false) {
    for (const event of this.running) {
      if (upload && !event.upload) continue
      if (this.inScope(el, scope, event.handler, event.el)) return event
    }

    return null
  }

  // True when the event of `handler`, sent by `source`, has the scope of the element `el` (see
  // runningEvent()).
  inScope(el, scope, handler, source) {
    const fiber = scope.slice(0, scope.indexOf("."))
    const fingerprint = scope.slice(fiber.length + 1)
    if (handler === null || handler.slice(handler.indexOf(".") + 1).split("~")[0] !== fingerprint) return false

    return handler.startsWith(`${fiber}.`) || this.componentRoot(scope).contains(source) || this.componentRoot(handler).contains(el)
  }

  // `phem:cancel={{ ask }}`: stops the `ask` events of the scope of the element. An event that
  // runs stops its request: the next `append()` of the handler throws Phem\StreamClosed on the
  // server, the `phem:stream` elements get their content back, and `phem:done` has
  // `cancelled: true`. An event that waits in the queue does not go (`phem:drop`), and so do the
  // calls of the event (see runCalls()).
  cancelEvents(el) {
    const scope = el.getAttribute("data-phem-cancel")
    if (!scope) return

    let saved = false
    for (const job of this.queued) {
      if (job.cancelled || !(isCancelled(job) || this.inScope(el, scope, job.handler, job.el))) continue

      job.cancelled = true
      job.abort.abort(new DOMException("The user stopped the event.", "AbortError"))
      // The offline queue does not send it after a reload.
      saved = this.jobs.delete(job) || saved
    }

    if (saved) this.saveOfflineQueue()
  }

  isLoading(el) {
    return this.runningEvent(el, el.dataset.phemLoading) !== null
  }

  // Shows a `phem:progress` element with the progress of its upload, or hides it.
  showProgress(el) {
    const event = this.runningEvent(el, el.dataset.phemProgress, true)
    el.hidden = !event
    if (!event) return

    const { progress } = event.upload
    el.style.setProperty("--phem-progress", String(progress))
    if (el instanceof HTMLProgressElement) el.value = progress * el.max
  }

  // A step of an upload: show it on the `phem:progress` elements, and dispatch
  // `phem:upload-progress` on the element that sent the event.
  uploadProgress(el, handler, files, upload, loaded, total) {
    upload.progress = total > 0 ? Math.min(loaded / total, 1) : 0
    for (const t of this.element.querySelectorAll("[data-phem-progress]")) this.showProgress(t)

    // The body has the JSON of the event and the headers of the parts too: share the progress
    // between the files by their size, in their order.
    let sent = upload.progress * files.reduce((sum, [, file]) => sum + file.size, 0)
    const detail = {
      handler,
      loaded,
      total,
      progress: upload.progress,
      files: files.map(([field, file]) => {
        const part = Math.min(sent, file.size)
        sent -= part
        return { field, file, loaded: Math.round(part), progress: file.size > 0 ? part / file.size : Math.floor(upload.progress) }
      }),
    }

    const target = el.isConnected ? el : this.componentRoot(handler)
    target.dispatchEvent(new CustomEvent("phem:upload-progress", { detail, bubbles: true }))
  }

  markLoading(el, delta) {
    const count = (this.loading.get(el) ?? 0) + delta
    if (count > 0) this.loading.set(el, count)
    else this.loading.delete(el)
    showLoading(el, count > 0)
  }

  // A bound field with `phem:live`, when no handler gets the event: a text field sends on
  // `input`, the other fields on `change`.
  liveElement(event) {
    const el = event.target
    if (!(el instanceof Element) || !el.hasAttribute("data-phem-live") || !el.hasAttribute("data-phem-bind") || !this.element.contains(el)) return null
    if (event.type !== (isTextLike(el) ? "input" : "change")) return null
    return el
  }

  // The closest element with a handler for the event. `phem:stop` keeps the events of an element
  // from the handlers around it: the event goes to the element and its content only.
  handlerElement(event) {
    const stop = event.target.closest?.("[data-phem-stop]")
    const find = (name) => {
      const el = event.target.closest?.(`[data-phem-on-${name}]`)
      if (el && this.element.contains(el) && !(stop && stop !== el && el.contains(stop))) {
        el._phemAttr = `data-phem-on-${name}`
        return el
      }

      return null
    }

    switch (event.type) {
      // onChange fires on each key of a text input. The onChange of a form gets each key of
      // its text fields too, but not of a `phem:live` field: it sends its own events, and the form
      // gets its native change.
      case "input": {
        const el = find("input")
        if (el) return el
        const change = find("change")
        return change && (isTextLike(change) || formTakesKeys(change, event.target)) ? change : null
      }
      case "change": {
        const el = find("change")
        return el && !isTextLike(el) && !formTakesKeys(el, event.target) ? el : null
      }
      // A scroll does not bubble: only the element that scrolls gets it.
      case "scroll":
        return event.target.hasAttribute?.("data-phem-on-scroll") ? find("scroll") : null
      case CALL_EVENT:
        return find("call")
      default:
        return find(event.type)
    }
  }

  // Sends the event of the element `el`. `beforeRender` runs when the last response arrives,
  // before the page changes. `onProgress` gets the progress of an upload. The pushes that come
  // while it runs wait for its end (see receive()). `ids` are the ids of the DOM events that it
  // carries (see schedule()). Resolves with false after a server error. `options.bound` replaces
  // the bound values of the page (an event that waited for the connection), and `options.replay`
  // is the record of the offline queue of the event (see replayOfflineQueue()).
  async send(el, handler, event, beforeRender, onProgress = null, ids = new Set(), onDone = null, options = {}) {
    // A restart (see connect()) counts the events of its own run only.
    const run = this.run
    this.busy++
    busyRoots.set(this, (busyRoots.get(this) ?? 0) + 1)
    try {
      return await this.sendNow(el, handler, event, beforeRender, onProgress, ids, onDone, options)
    } finally {
      if (busyRoots.get(this) > 1) busyRoots.set(this, busyRoots.get(this) - 1)
      else busyRoots.delete(this)
      if (run === this.run) this.busy--
      if (run === this.run && !this.busy && this.held.length) {
        this.held.splice(0).forEach((data) => this.applyPush(data))
        this.showPushPending()
      }

      // The roots that wait for this event: each one waits again for the events that still run.
      const roots = [...waiting]
      waiting.clear()
      for (const root of roots) root.showToasts()
    }
  }

  // `onDone(ok)` gets the result of the `phem:done` of the event. A call whose component left the
  // page is not a failure of the event that made it. `release()` gives the place of an #[Async]
  // event back (see AsyncSlots). `load` is a load that runs beside the queue (see Loads), and
  // `loaded` its answer when this event joins it with the state of now (see takeLoad()).
  async sendNow(el, handler, event, beforeRender, onProgress, ids, onDone, options = {}) {
    const { bound: sentBound = null, replay = null, job = null, release = () => {}, load = null, loaded = null } = options
    // The event of an #[Async] handler: its answer has no state and no HTML.
    const async = event.async !== undefined ? { timeout: event.async * 1000, token: startSender() } : null
    const notify = (name, detail = {}) => {
      if (name === "done") {
        onDone?.(detail.ok === true || detail.dropped === true)
        // The page did not show the answer (it failed, or the page left): a pushed toast shows.
        if (async) endSender(async.token, false)
      }

      this.notify(el, handler, name, { ids: [...ids], ...detail })
    }
    // The run of the root when the event starts: a visit with a persistent layout starts a new
    // run (see connect()).
    const run = this.run

    // The bound fields when the event starts: the newest values. The request sends the fields
    // that changed. A state value of a built-in controller that changes after this time keeps
    // its client value through the morph of the answer (see phem_client_state.js).
    const fields = this.boundValues()
    flushClientChanges()
    const sentAt = load?.sentAt ?? performance.now()
    // The fields of the form of a change or a click when the event starts, as the bound fields:
    // a field that the user changed while the event waited goes with it. A submit locks its form.
    // An event that waited for the connection keeps the fields of its time.
    if (event.form && event.type !== "submit" && !sentBound) {
      const form = formOf(el)
      if (form && this.element.contains(form)) event = { ...event, form: formFields(form, null).fields, touched: touchedNames(form) }
    }

    const formValues = load?.formValues ?? this.formValues()
    // The later events send the bound values that a load does not send.
    const bound = load ? {} : sentBound ?? Object.fromEntries(Object.entries(fields).filter(([, { dirty }]) => dirty).map(([key, { value }]) => [key, value]))
    // The values that the event sends, also when it waits for the connection later.
    if (job) job.bound = bound

    if (event.live && !Object.keys(bound).length) {
      // The field has its server value again: nothing to send.
      beforeRender()
      notify("done", { ok: true, status: null })
      return
    }

    // The stale components when the event starts: the server renders them again. Not after an
    // #[Async] handler or a load: they stay for the next event.
    const beside = async || load
    const stale = beside ? [] : [...this.stale]
    if (stale.length) event = { ...event, stale }
    const feeds = beside ? [] : this.feedItems.slice(0, MAX_FEEDS)
    if (feeds.length) event = { ...event, feeds }
    if (!loaded) notify("send")

    // The end of an event that the server did not take: no morph.
    const failed = (status) => notify("done", { ok: false, status })
    let response
    try {
      response = await this.fetchEvent(handler, event, bound, { onProgress, cancel: job?.abort.signal ?? null, async, job })
    } catch (e) {
      beforeRender()
      // The next load of the page sends the event (see disconnect()).
      if (e instanceof PageLeft) {
        if (async) endSender(async.token, false)
        return
      }

      // A `phem:cancel` click stopped the request: no error message.
      if (job?.cancelled) {
        notify("done", { ok: false, status: null, cancelled: true })
        return
      }

      // The root left the page while the event ran: no error message on another page.
      if (this.inactive || !this.element.isConnected || run !== this.run) {
        failed(null)
        return
      }

      if (event.hot) {
        console.warn("[phem] hot reload: the server does not answer", e)
        failed(null)
        return
      }

      console.error("[phem] event failed (network error)", e)
      this.showError(handler, null, ids)
      failed(null)
      return
    }

    // The answer of a #[Streamed] handler: the locks stay until the end of the stream.
    const streamed = response.ok && isEventStream(response)
    if (!streamed) beforeRender()
    logProfile(handler, event, response)

    // The root left the page while the event ran (a modal that closed, a visit): its answer has no
    // page to change, not even an error message or a redirect. Its streams would find the
    // components of another root. Again after the read of the body, which can take time. A visit
    // that kept the layout keeps the root element, but it is another page now (another run).
    const left = () => {
      if (!this.inactive && this.element.isConnected && run === this.run) return false

      notify("done", { ok: response.ok, status: response.status })
      return true
    }

    if (left()) {
      // The handler of a stream stops at its next chunk (see Phem\StreamClosed).
      idleTimeouts.get(response)?.stop()
      if (streamed) response.body?.cancel().catch(() => {})
      return
    }

    // The end of an event that the server did not take, with its status: no morph.
    const refused = (status, retryAfter = null, text = "") => {
      if (status === 409 && replay) {
        // The page shows the render of the state of now: a reload does not help.
        failed(409)
        this.dropReplay(replay, 409)
        return
      }

      if (status === 409 && load && !loaded && load.state !== this.state) {
        // The state that the load left with is not valid any more (a login in the meantime).
        this.loads.again(boundariesOf(handler, event))
        failed(409)
        return
      }

      if (status === 409) {
        // The state is not valid any more (a new build, or a new secret), or the page that a
        // refresh renders is not there any more (a 404 of its render): load the page again. A
        // refresh comes from a push, not from the user: it does not drop the changes of a
        // `data-phem-guard`, it shows the error, and the user can copy the changes first. In debug
        // mode, a hot refresh tells why first (see logHotReload()).
        failed(409)
        if (event.refresh && this.unsavedGuard()) this.showError(handler, 409, ids)
        else this.reload()
        return
      }

      if (status === 429) {
        // A #[RateLimit] of the page: the server did not run the handler, and the page does not
        // change. `phem:rate-limited` tells the page, with the seconds to wait (`Retry-After`).
        const detail = { handler, retryAfter }
        console.warn("[phem] too many events: the event was dropped", detail)
        this.componentRoot(handler).dispatchEvent(new CustomEvent("phem:rate-limited", { detail, bubbles: true }))
        failed(429)
        return
      }

      console.error(`[phem] event failed (${status})`, text)
      this.showError(handler, status, ids)
      failed(status)
    }

    if (response.status === 409 || response.status === 429) {
      if (event.hot && response.status === 409) await logHotReload(response)
      const retryAfter = Number.parseInt(response.headers.get("Retry-After") ?? "", 10)
      refused(response.status, Number.isNaN(retryAfter) ? null : retryAfter)
      return
    }

    if (!response.ok) {
      const text = await response.text()
      if (left()) return

      if (event.hot) {
        // A render error after a change of the code: the page stays, and the next change tries
        // again. The profiler shows the error.
        console.warn(`[phem] hot reload: the render failed (${response.status})`, response.headers.get("X-Debug-Token-Link") ?? text)
        failed(response.status)
        return false
      }

      refused(response.status, null, text)
      return false
    }

    // The chunks of a #[Streamed] handler go into their `phem:stream` elements while it runs. The
    // last frame has the answer, or the status of an error.
    let text
    if (streamed) {
      const frame = await this.readStream(response, handler, job)
      beforeRender()
      if (left()) return

      // A `phem:cancel` click stopped the stream: no error message, and no answer.
      if (job?.cancelled) {
        this.streamTargets?.release(job)
        notify("done", { ok: false, status: null, cancelled: true })
        return
      }

      if (frame.error) {
        this.streamTargets?.release(job)
        console.error("[phem] event failed (the stream ended with no answer)", frame.error)
        this.showError(handler, null, ids)
        failed(null)
        return
      }

      if (frame.event === "error") {
        this.streamTargets?.release(job)
        const { status = 500, retryAfter = null } = JSON.parse(frame.data)
        refused(status, retryAfter)
        return
      }

      text = frame.data
    } else {
      // A PHP error that PHP prints before the handler (an HTML page with a 200) is not an answer.
      text = await response.text()
      idleTimeouts.get(response)?.stop()
      if (left()) return
    }

    let data
    try {
      data = JSON.parse(text)
    } catch {
      this.streamTargets?.release(job)
      console.error(`[phem] event failed (${response.status}): the response is not JSON`, text)
      this.showError(handler, response.status, ids)
      failed(response.status)
      return
    }

    // The state is not valid any more: in a stream, the status of the response is 200 already.
    if (data.reload === true) {
      this.streamTargets?.release(job)
      refused(409)
      return
    }

    this.hideError()

    // A call of `$reply->then()` whose component is not in the page any more, or a load whose
    // boundaries do not wait for it any more: the ones that still show their fallback load again.
    if (data.dropped) {
      if (load) this.loads.again(boundariesOf(handler, event))
      notify("drop")
      notify("done", { ok: false, status: response.status, dropped: true })
      return
    }

    // A handler that cleared the history (`$reply->clearHistory()`): the header stays when a
    // `Clear-Site-Data` header drops the cookie.
    receiveHistoryToken(response.headers.get("X-Phem-Clear-History"), Boolean(data.redirect))

    // The dev-mode checks of the server: a render() that is not pure, a slow handler.
    for (const warning of data.warnings ?? []) console.warn("[phem]", warning)

    if (data.redirect) {
      // The handler returned a RedirectResponse. Turbo sets window.location for a URL that it
      // cannot visit, so a javascript: URL would run: visit only http(s) URLs.
      const url = new URL(data.redirect, window.location.href)
      if (url.protocol !== "http:" && url.protocol !== "https:") {
        console.error("[phem] redirect to a URL that is not http(s) was blocked", data.redirect)
        failed(response.status)
        return
      }

      // The server got the bound values with the event. `phem:done` comes before the visit, so
      // each `phem:send` gets its `phem:done`.
      this.leaving = true
      this.streamTargets?.forget(job)
      // Before the pushes that wait for this event: the page that leaves does not show its toasts.
      rememberSender(async?.token ?? data.sender)
      if (async) endSender(async.token, true)
      this.announceEvent(handler, event, data)
      notify("done", { ok: true, status: response.status, redirect: url.href })
      if (changesData(handler, event)) dropPrefetched()

      // A redirect of the page in a modal to the page under it closes the modal. The page under
      // shows the browser events of the handler, and renders again for the new data.
      const under = closeModalTo(this.element, url)
      if (under) {
        for (const { name, detail } of data.events ?? []) under.dispatchEvent(new CustomEvent(`phem:${name}`, { detail, bubbles: true }))
        const page = this.application.getControllerForElementAndIdentifier(under, "phem")
        if (changesData(handler, event) && page?.markContentStale()) page.scheduleRefresh()
        return
      }

      // The next page dispatches the browser events of the handler (see showFlash()). A page of
      // another site does not have a phem root: the events are dropped.
      if (url.origin === window.location.origin) keepFlash(data.events, url.href)
      this.leave(url.href)
      return
    }

    this.announceEvent(handler, event, data)

    if (async) {
      endSender(async.token, true)
      rememberSender(async.token)
      notify("receive")
      if (changesData(handler, event)) dropPrefetched()
      this.dispatchEvents(handler, data.events)

      // The offline queue keeps the calls from now, and not the event that made them.
      if (this.jobs.delete(job)) this.saveOfflineQueue()
      const calls = this.runCalls(job, data.calls)
      release()

      // The calls of a replay go after it: its events hold the queue. The page shows the state of
      // now, so it renders the state of the replay with a refresh.
      if (replay && this.stale.size) this.scheduleRefresh()
      const ok = replay ? true : await calls
      notify("done", job.cancelled ? { ok: false, status: null, cancelled: true } : { ok, status: response.status })
      return
    }

    const answer = { data, stale, feeds, fields, bound, formValues, sentAt, job, status: response.status, notify, failed }
    if (!load) return this.applyAnswer(handler, event, answer)

    if (loaded) {
      // The page shows the toasts that the content pushed: this answer has them.
      rememberSender(loaded.data.sender)
      this.loads.again(boundariesOf(handler, event).filter((boundary) => !data.joined?.includes(fiberOf(boundary))))
      return this.applyAnswer(handler, event, { ...answer, data: joinAnswers(loaded.data, data), stateAfterLoad: loaded.state })
    }

    // The next event beside the queue can start.
    release()

    return this.inTurn(() => (left() ? undefined : this.takeLoad(el, handler, event, answer, ids, onDone, options)))
  }

  // Runs `start()` in a turn of the queue, for an event that runs beside it. Resolves with its
  // result.
  inTurn(start) {
    const turn = this.queue.then(start)
    this.queue = turn.catch(() => {})

    return turn
  }

  // The answer of a load, in its turn of the queue. When another event changed the page since the
  // load left, an event with both states joins them, and its answer has what changed in the content.
  takeLoad(el, handler, event, answer, ids, onDone, options) {
    const { load } = options
    const { data, notify } = answer
    const changed = this.loads.arrive(load, this.state)
    // An event that ran in the meantime redirected: the page leaves.
    if (this.leaving) {
      notify("drop")
      notify("done", { ok: false, status: answer.status, dropped: true })
      return
    }

    if (!changed) return this.applyAnswer(handler, event, { ...answer, fields: this.boundValues() })

    const boundaries = boundariesOf(handler, event).map(fiberOf)
    const state = applyStateChanges(load.state, data.changes ?? {})
    const join = { ...event, join: joinRequest(load, state, data, boundaries, componentsOf(this.element)), ...(load.refreshed ? { stale: boundaries } : {}) }

    return this.sendNow(el, handler, join, () => {}, null, ids, onDone, { ...options, loaded: { data, state } })
  }

  // The answer of an event that rendered the page: the page takes its state, its streams and its
  // browser events. `stateAfterLoad` is the state after the load whose content the answer has.
  applyAnswer(handler, event, { data, stale, feeds, fields, bound, formValues, sentAt, job, status, notify, failed, stateAfterLoad = null }) {
    this.loads.note(data)

    for (const id of stale) this.stale.delete(id)
    this.feedItems.splice(0, feeds.length)
    // More pushed items than one event takes: the next refresh sends the others.
    if (this.feedItems.length) {
      for (const { feed } of this.feedItems) this.stale.add(feed.slice(0, feed.indexOf("-")))
      this.scheduleRefresh()
    }
    const stateBefore = this.state
    this.state = applyStateChanges(this.state, data.changes ?? {})
    this.signature = data.signature
    // Before the pushes that wait for this event (see receive()).
    if (data.sender) {
      this.sent.set(data.sender, new Set(data.rendered ?? []))
      if (this.sent.size > MAX_SENT) this.sent.delete(this.sent.keys().next().value)
      rememberSender(data.sender)
    }
    if (data.query) this.updateUrl(data.query, true)
    // A value that the user changed and that the event did not send (a load) stays in its field.
    this.sentBound = Object.fromEntries(Object.entries(fields).map(([key, { value, dirty }]) => [key, event.type === "load" && dirty && !(key in bound) ? undefined : value]))
    this.sentForm = { submit: event.type === "submit", values: formValues }

    // Before the morph, so a listener can stop its own changes of the page.
    notify("receive")
    // The layout state before the morph: a preview with another layout state is old (see below).
    const layoutBefore = layoutStates()
    // Turbo dispatches `turbo:before-stream-render` while renderStreams() runs (see keyMorph).
    this.statesBefore = stateAfterLoad ? [stateBefore, stateAfterLoad] : [stateBefore]
    this.renderingJob = job
    // Only an event of the user scrolls and announces: not a refresh (the changes of another
    // browser), and not the events of the browser (a boundary that loads, a poll, an element that
    // comes into view).
    const byUser = !event.refresh && !BROWSER_EVENTS.has(event.type)
    const scrolls = byUser ? scrollTargets(this.element) : null
    // Only the streams of this answer: Turbo takes them while renderStreams() runs.
    const announces = byUser ? watchAnnounce() : null
    let rendered
    // Each stream of this answer renders with the time of its request: another answer can render
    // at the same time.
    const stamp = (event) => {
      const render = event.detail.render
      event.detail.render = async (element) => {
        this.element.phemSentAt = sentAt
        try {
          await render(element)
        } finally {
          if (this.element.phemSentAt === sentAt) this.element.phemSentAt = null
        }
      }
    }
    document.addEventListener("turbo:before-stream-render", stamp)
    try {
      rendered = data.streams ? this.renderStreams(data.streams, handler) : afterStreams()
    } finally {
      document.removeEventListener("turbo:before-stream-render", stamp)
      this.statesBefore = null
      this.renderingJob = null
      announces?.stop()
    }
    // The render of the answer failed: the event ends as an event that the server did not take.
    const renderFailed = (e) => {
      if (job) this.runCalls(job, data.calls)
      this.sentBound = null
      this.sentForm = null
      failed(status)
      throw e
    }

    return rendered.then(async () => {
      if (event.hot) await this.applyHotDocument(data)
      this.sentBound = null
      this.sentForm = null
      this.resetRejected(bound)
      if (data.clearFiles) this.clearFiles(event)
      this.markDirty()
      if (scrolls) scrollToNew(this.element, scrolls)
      announces?.announce()
      // The values of the persistent layouts, signed again (see phem_persist.js).
      if (data.persist) renewStates(data.persist)
      // The prefetched pages can show the old data or the old layout state (also after a live
      // event). The morph can add a `phem:prefetch="mount"` link.
      if (changesData(handler, event) || layoutStates() !== layoutBefore) dropPrefetched()
      else preloadLinks(this.element)

      // After the morph, so a listener sees the new page.
      this.dispatchEvents(handler, data.events)
      if (job) this.runCalls(job, data.calls)
      notify("done", { ok: true, status: status })

      loadParts()
      // The morph can show a new boundary (also in the children of a boundary that loaded), and
      // new `onVisible` and `onPoll` elements.
      this.loadBoundaries()
      this.watchTriggers()
    }, renderFailed)
  }

  // The StreamTargets of the page. Null when its file does not load: the page shows no chunk, and
  // the answer at the end of the stream still has the result.
  async targetsOfStream() {
    if (this.streamTargets) return this.streamTargets

    try {
      const { StreamTargets } = await loadStreamTargets()

      return (this.streamTargets ??= new StreamTargets(this.element))
    } catch (e) {
      console.error("[phem] the code of the streamed handlers failed to load", e)

      return null
    }
  }

  // Reads the stream of a #[Streamed] handler: applies its chunks, and returns its last frame
  // (`answer` or `error`), or `{error}` when the stream broke or ended with no answer (the
  // network, a timeout, a `phem:cancel` click). The page applies no chunk after it left.
  async readStream(response, handler, job) {
    const run = this.run
    const left = () => this.inactive || !this.element.isConnected || run !== this.run
    const idle = idleTimeouts.get(response)
    // The first chunk loads them.
    let targets

    try {
      for await (const frame of readFrames(response.body, () => idle?.restart())) {
        if (frame.event !== "chunk") return frame
        if (left()) return { error: new Error("the page left") }

        const chunk = JSON.parse(frame.data)
        if (targets === undefined) {
          targets = await this.targetsOfStream()
          if (left()) return { error: new Error("the page left") }
        }

        const el = targets?.apply(chunk, job)
        el?.dispatchEvent(new CustomEvent("phem:chunk", { detail: { handler, target: chunk.target }, bubbles: true }))
      }

      return { error: new Error("the stream ended with no answer") }
    } catch (e) {
      return { error: e }
    } finally {
      idle?.stop()
    }
  }

  // The server ran the handler of an event: the other tabs of this page refresh (see TabSync). Not
  // after a refresh, a `phem:live` event or an event of the browser (a load, a poll, an element
  // that comes into view): they change nothing, and a poll would refresh the other tabs each time.
  // Not after an event that pushed a refresh (`rendered`, not only a toast with a `sender`) while
  // the stream of this page is open: the hub refreshes the other tabs, and the channel would
  // refresh them a second time.
  announceEvent(handler, event, data) {
    if (!this.tabSync || !changesData(handler, event)) return
    if (data.rendered && this.source && this.source.readyState === EventSource.OPEN) return

    this.tabSync.announce()
  }

  // Dispatches the browser events of an answer on the component of its handler.
  dispatchEvents(handler, events = []) {
    const target = this.componentRoot(handler)
    for (const { name, detail } of events) target.dispatchEvent(new CustomEvent(`phem:${name}`, { detail, bubbles: true }))
  }

  // Dispatches `phem:<name>` (`queue`, `send`, `receive` or `done`) for an event, with the `handler` id and `detail`.
  // It starts on the element that sent the event, or on the root of its component when the morph
  // removed that element, and it bubbles.
  notify(el, handler, name, detail = {}) {
    // A refresh has no element that sent it.
    if (handler === null) return

    const target = el.isConnected && this.element.contains(el) ? el : this.componentRoot(handler)
    target.dispatchEvent(new CustomEvent(`phem:${name}`, { detail: { handler, ...detail }, bubbles: true }))
  }

  // Writes the query of the #[Url] properties into the URL. A key keeps its place, a new key goes
  // at the end, and the other keys do not change. With `canPush`, a changed key in `push` adds a
  // history entry.
  //
  // A root with a `url` value writes the query into this value. When the browser shows this URL
  // (a page in a modal route), the history entry of the modal gets the new URL, and no entry is
  // added. The page under a modal does not change the URL of the browser.
  updateUrl({ values = {}, push = [] } = {}, canPush) {
    const keys = Object.keys(values)
    if (!keys.length) return

    const url = new URL(this.pageUrl())
    const out = []
    const before = {}

    for (const pair of url.search.slice(1).split("&")) {
      if (!pair) continue

      const name = queryName(pair)
      if (name === null || !keys.includes(name)) {
        out.push(pair)
        continue
      }

      if (!(name in before)) out.push(...queryPairs(name, values[name]))
      ;(before[name] ??= []).push(pair)
    }

    for (const name of keys) if (!(name in before)) out.push(...queryPairs(name, values[name]))

    const search = out.length ? `?${out.join("&")}` : ""
    if (search === url.search) return

    const changed = (name) => (before[name] ?? []).join("&") !== queryPairs(name, values[name]).join("&")
    const pushes = canPush && push.some((name) => keys.includes(name) && changed(name))
    url.search = search

    if (this.urlValue) {
      const shown = withoutHash(this.urlValue) === withoutHash(window.location.href)
      this.urlValue = url.href
      if (shown) window.history.replaceState(window.history.state, "", url)
      return
    }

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
    this.leave(this.pageUrl(), shown ? { action: "replace" } : {})
  }

  // Visits a URL, and sends no event until the page leaves (see dispatch()). A listener of
  // `turbo:before-visit` that cancels the visit keeps the page: its events work again.
  leave(url, options) {
    this.leaving = true
    this.leavingTo = new URL(url, window.location.href)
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

  // The streams of this root, with its scope while the page has a second root (see scopeTargets).
  scoped(streams) {
    return this.urlValue ? scopeStreams(streams, this.streamScope) : streams
  }

  // Renders the Turbo Streams of a response, in a view transition when the component of the
  // handler opts in. Resolves after the morph.
  renderStreams(streams, handler) {
    const el = this.componentRoot(handler).closest("[data-phem-transition]")
    streams = this.scoped(streams)
    if (!el || !this.element.contains(el) || !document.startViewTransition || window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
      renderStreamMessage(streams)
      return afterStreams()
    }

    // Turbo renders each stream after the next repaint, but the page must not change before the
    // transition captures it. Take the render of each stream, and run them all in the update of
    // one transition.
    const renders = []
    let transition = null
    const take = (event) => {
      const { newStream, render } = event.detail
      renders.push(() => render(newStream))
      event.detail.render = () => transition.updateCallbackDone
    }

    document.addEventListener("turbo:before-stream-render", take)
    try {
      renderStreamMessage(streams)
    } finally {
      document.removeEventListener("turbo:before-stream-render", take)
    }

    const update = () => Promise.all(renders.map((render) => render()))
    const type = el.dataset.phemTransition
    const types = type && type !== "true" ? type.split(/\s+/) : []

    try {
      transition = document.startViewTransition({ update, types })
    } catch {
      // A browser without transition types takes only the update function.
      transition = document.startViewTransition(update)
    }

    // A transition that the browser skips (a hidden tab, a new transition) rejects `ready`. The
    // update still runs, so the morph is not an error.
    transition.ready.catch(() => {})

    return transition.updateCallbackDone
  }

  // Uploads the files with an upload mode before the event, a few at a time (see
  // phem_upload.js), with the retries of the events. The event sends their tokens in the place of
  // the files.
  async uploadFirst(event, onProgress, job) {
    const total = event.files.reduce((sum, [, file]) => sum + file.size, 0)
    const files = event.files.filter(([, , mode]) => mode)
    const loaded = files.map(() => 0)
    const uploads = []
    const options = { retries: this.retriesValue, retryDelay: this.retryDelayValue, waitOnline: () => this.waitOnline(job) }
    const report = (i, bytes) => {
      loaded[i] = bytes
      onProgress?.(loaded.reduce((sum, n) => sum + n, 0), total)
    }

    // The file of the uploads needs the connection too.
    while (!navigator.onLine) await this.waitOnline(job)

    const { upload } = await loadUpload()
    let next = 0
    const worker = async () => {
      while (next < files.length) {
        const i = next++
        const [name, file, mode] = files[i]
        uploads[i] = [name, await upload(file, mode, (bytes) => report(i, bytes), options)]
      }
    }
    await Promise.all(Array.from({ length: Math.min(UPLOAD_CONCURRENCY, files.length) }, worker))

    return { ...event, files: event.files.filter(([, , mode]) => !mode), uploads, uploadTotal: total }
  }

  // Posts the event with only the signature of a large state. When the server does not have the
  // state (a 409 with `{"state": "required"}`), posts it again with the state. A small state (see
  // `stateInline`) and an event with files always go with the event.
  // `options.async` is the token and the timeout of the event of an #[Async] handler, and
  // `options.job` the event in the queue (see enqueue()).
  async fetchEvent(handler, event, bound = {}, { onProgress = null, cancel = null, async = null, job = null } = {}) {
    if (event.files?.some(([, , mode]) => mode)) {
      try {
        event = await this.uploadFirst(event, onProgress, job)
      } catch (e) {
        // The server did not take a file: the event fails with the response of the upload.
        if (e.response) return e.response
        throw e
      }

      // The progress of the files that go with the event comes after the uploads.
      const total = event.uploadTotal
      const before = total - event.files.reduce((sum, [, file]) => sum + file.size, 0)
      const progress = onProgress
      onProgress = progress && ((loaded, size) => progress(before + (size > 0 ? loaded / size : 0) * (total - before), total))
    }

    const withState = Boolean(event.files?.length || event.uploads?.length) || this.state.length < this.stateInlineValue
    // The same page in the second request: another event can end during the first one of an
    // #[Async] event, and the handler works on the page that it started with.
    const page = { state: this.state, signature: this.signature, missing: [...missingComponents(this.state, componentsOf(this.element)), ...(event.join?.missing ?? [])] }
    const response = await this.fetchWithRetry(handler, event, bound, { page, onProgress, withState, cancel, async, job })
    if (withState || response.status !== 409) return response

    const data = await response.clone().json().catch(() => null)
    if (data?.state !== "required") return response

    return this.fetchWithRetry(handler, event, bound, { page, onProgress, withState: true, cancel, async, job })
  }

  // Posts the event. Sends it again after a network error, a 502 or a 503, with a longer wait
  // each time. The last try returns its response, or throws its network error. An event with
  // files goes with XHR when `onProgress` wants the progress of the upload. The `cancel` signal
  // stops the request (see cancelEvents()). `page` is the state of the page, its signature and
  // its missing components.
  async fetchWithRetry(handler, event, bound, { page, onProgress = null, withState, cancel = null, async = null, job = null }) {
    // The file inputs stay in the page (see clearFiles()).
    const { files = [], uploads = [], uploadTotal, fileInputs, stale = [], loads = null, item = null, feeds = [], async: _timeout, call = null, join = null, ...data } = event

    // A `phem:live` event has no handler: the server only sets the bound values. A refresh has
    // no handler either: the server renders the stale components. A load of many boundaries has
    // the list of their handlers.
    const { signature, missing } = page
    // A load that joins has a second state (see takeLoad()): a large one goes as the state of the page.
    const load = join && { signature: join.signature, heard: join.heard, ...(withState || join.state.length < this.stateInlineValue ? { state: join.state } : {}) }
    const json = JSON.stringify({ ...(withState ? { state: page.state } : {}), signature, handler: data.live ? null : (loads ?? handler), event: data, bound, ...(stale.length ? { stale } : {}), ...(missing.length ? { missing } : {}), ...(item ? { item } : {}), ...(feeds.length ? { feeds } : {}), ...(async ? { async: async.token } : {}), ...(call ? { call } : {}), ...(load ? { load } : {}) })

    // An event with files is not compressed: the files are most of the body.
    const multipart = files.length > 0 || uploads.length > 0
    const plain = multipart ? null : await jsonBody(json)
    // The run and the URL of the page of this root: a try does not go to the page of a later run
    // (a visit that kept the layout).
    const run = this.run
    const url = this.pageUrl()

    for (let attempt = 0; ; attempt++) {
      // A try does not start while the browser is offline: the request cannot leave, so the wait
      // does not count as a try.
      while (!navigator.onLine) await this.waitOnline(job)

      let response = null
      let error = null
      // A root in a modal route renders its page as in the modal (see phem_modal_route.js).
      const headers = { Accept: "application/json", "X-Phem-Event": "1", ...modalHeaders(this.element), ...plain?.headers }
      // The answer signs them again (see phem_persist.js).
      const layout = persistHeader({ quiet: true })
      if (layout) headers[PERSIST_HEADER] = layout
      let body = plain?.body
      if (multipart) {
        // The browser sets the Content-Type, with the boundary of the parts.
        body = new FormData()
        body.append("_phem", json)
        for (const [name, file] of files) body.append(name, file)
        // The files that went up before the event (see Phem\Upload\UploadResolver).
        for (const [field, token] of uploads) body.append("_phem_uploads[]", JSON.stringify({ field, token }))
      }

      // The timeout counts the time with no part of the answer: a stream restarts it (see
      // readStream()).
      const timeoutMs = async ? async.timeout : this.timeoutValue
      const idle = !files.length && timeoutMs > 0 ? new IdleTimeout(timeoutMs, cancel) : null
      const startedAt = performance.now()
      try {
        // The URL of the page of this root: always the same origin (the URL of the browser, or the
        // URL of a same-origin link, see phem_modal_route.js).
        const signal = idle?.signal ?? cancel ?? undefined
        // When the file of the uploads does not load, the files go with no progress.
        const xhr = files.length && onProgress ? await loadUpload().catch(() => null) : null
        response = xhr ? await xhr.sendXhr("POST", url, headers, body, onProgress, cancel) : await fetch(url, { method: "POST", headers, body, signal })
      } catch (e) {
        error = e
      }

      // A stopped request is not tried again.
      if (cancel?.aborted) {
        idle?.stop()
        if (error) throw error
        return response
      }

      if (response && idle) idleTimeouts.set(response, idle)
      else idle?.stop()

      const retryAfter = Number.parseInt(response?.headers.get("Retry-After") ?? "", 10) * 1000
      // A try with no answer in time is not tried again: the server can still run the handler.
      const timeout = error?.name === "TimeoutError" || (async !== null && performance.now() - startedAt > ASYNC_RETRY)
      const temporary = !timeout && (error !== null || response.status === 502 || response.status === 503)
      if (!temporary || attempt >= this.retriesValue || retryAfter > MAX_RETRY_AFTER) {
        if (error) throw error
        return response
      }

      idle?.stop()
      let delay = this.retryDelayValue * 2 ** attempt
      if (!Number.isNaN(retryAfter)) delay = Math.max(delay, retryAfter)
      console.warn(`[phem] event failed (${error ? "network error" : response.status}), new try in ${delay} ms`)
      await new Promise((resolve) => setTimeout(resolve, delay))
      // The page left during the wait: the last try is the result (see left() in sendNow()).
      if (run !== this.run || !this.element.isConnected) {
        if (error) throw error
        return response
      }
    }
  }

  // Waits until the browser is online. The event that waits goes in the offline queue. It throws
  // PageLeft when the page left with it (see disconnect()).
  async waitOnline(job) {
    if (job) this.goOffline([job])
    await new Promise((resolve) => window.addEventListener("online", resolve, { once: true }))
    if (job?.left) throw new PageLeft("the page left: the next load of the page sends the event")
  }

  // The morph of a field of a form with no `phem:bind` (a Symfony form): the value stays in the
  // page. The morph keeps the value that the user changed after the request left, and the values
  // of keepValue(). A field that keeps its value keeps its touched mark.
  keepFormField(event, field) {
    if (!this.sentForm || !field?.name || !field.form || !this.element.contains(field)) return

    const { attributeName, mutationType } = event.detail
    const changed = this.edited?.fields.has(field) ?? false
    if (attributeName === TOUCHED) {
      if (mutationType === "remove" && changed) event.preventDefault()
      return
    }

    if (!["value", "checked", "selected"].includes(attributeName)) return

    if (changed || this.keptValues.has(field)) event.preventDefault()
  }

  // The fields that the user changed after the request left: the keys of the bound fields, and the
  // fields of the forms with no `phem:bind`. A pushed morph has no request: the bound fields that
  // the user changed.
  editedFields() {
    const keys = new Set()
    const fields = new Set()

    if (this.sentBound || this.pushing) {
      for (const [key, { value, dirty }] of Object.entries(this.boundValues())) {
        if (this.sentBound ? key in this.sentBound && !sameValue(value, this.sentBound[key]) : dirty) keys.add(key)
      }
    }

    for (const [field, value] of this.sentForm?.values ?? []) {
      if (!sameValue(fieldValue(field), value)) for (const each of groupOf(field)) fields.add(each)
    }

    return { keys, fields }
  }

  // After a morph: the next stream of the answer compares a field with the value that this morph
  // gave it. A field that the user changed keeps the value that it had when the request left.
  keepSent({ keys, fields }) {
    if (!this.sentBound || !this.sentForm) return

    for (const [key, { value }] of Object.entries(this.boundValues())) if (key in this.sentBound && !keys.has(key)) this.sentBound[key] = value
    for (const field of this.sentForm.values.keys()) if (!fields.has(field)) this.sentForm.values.set(field, fieldValue(field))
  }

  // The values of the fields of the forms with no `phem:bind`: field => value.
  formValues() {
    const values = new Map()
    for (const form of this.element.querySelectorAll("form")) {
      for (const field of form.elements) if (field.name && !field.hasAttribute("data-phem-bind")) values.set(field, fieldValue(field))
    }

    return values
  }

  // The bound fields of a key ("<fiber>.<property>"): a group of checkboxes or radio buttons has more than one.
  boundFields(key) {
    return [...this.element.querySelectorAll("[data-phem-bind]")].filter((f) => f.getAttribute("data-phem-bind") === key)
  }

  // The values of the bound fields: key => {value, dirty}, where dirty tells that the user changed it.
  boundValues() {
    const keys = new Map()
    for (const field of this.element.querySelectorAll("[data-phem-bind]")) {
      const key = field.getAttribute("data-phem-bind")
      keys.set(key, [...(keys.get(key) ?? []), field])
    }

    const values = {}
    for (const [key, fields] of keys) values[key] = { value: fieldsValue(fields), dirty: fields.some(isDirty) }

    return values
  }

  // Gives the `phem-dirty` class to each bound field that the user changed and to each file input
  // with files, and to each component, form, guard and root element with one. The server render
  // has no such class, so it runs after each morph.
  markDirty() {
    const fields = [...this.element.querySelectorAll(DIRTY_FIELDS)]
    const dirty = fields.filter(isDirty)

    for (const field of fields) field.classList.toggle("phem-dirty", dirty.includes(field))
    for (const el of [this.element, ...this.element.querySelectorAll(`[${FIBER}], form, [data-phem-guard]`)]) {
      el.classList.toggle("phem-dirty", dirty.some((field) => el.contains(field)))
    }
  }

  // Asks the question of a guard in the `<dialog>` of its `data-phem-guard-dialog` selector (see
  // phem_dialog_question.js), with the label `data-phem-guard-accept`, for a click on `link`. When
  // the user confirms, the link loads with the options that Turbo gives it (see Turbo's
  // followedLinkToLocation()), and no second question. False when the guard has no dialog, or
  // when the dialog cannot ask: `window.confirm()` asks on `turbo:before-visit`.
  askGuardDialog(guard, link, url) {
    const question = DialogQuestion.find(guard.getAttribute("data-phem-guard-dialog"), "data-phem-guard")
    if (!question) return false

    const action = ["advance", "replace", "restore"].find((a) => a === link.getAttribute("data-turbo-action")) ?? "advance"
    const acceptsStreamResponse = link.hasAttribute("data-turbo-stream")
    const asking = new AbortController()
    const confirm = () => {
      this.passed = url
      Turbo.visit(url, { action, acceptsStreamResponse })
    }

    const message = guard.getAttribute("data-phem-guard") || this.guardMessageValue
    if (!question.ask(message, guard.getAttribute("data-phem-guard-accept"), { confirm, signal: asking.signal })) return false

    // A new question replaces the open question. The question ends when the dialog closes.
    this.guardQuestion?.abort()
    this.guardQuestion = asking
    question.dialog.addEventListener("close", () => {
      if (this.guardQuestion === asking) this.guardQuestion = null
    }, { once: true })

    return true
  }

  // The `data-phem-guard` element that asks before the page leaves, or null: the closest guard of
  // a dirty bound field or file input (the server does not have its value yet), else a guard that
  // the server marks unsaved with `data-phem-guard-unsaved` (it has the values, but they are not
  // saved).
  unsavedGuard() {
    for (const field of this.element.querySelectorAll(DIRTY_FIELDS)) {
      const guard = field.closest("[data-phem-guard]")
      if (guard && this.element.contains(guard) && isDirty(field)) return guard
    }

    for (const guard of [this.element, ...this.element.querySelectorAll("[data-phem-guard-unsaved]")]) {
      if (isUnsaved(guard)) return guard
    }

    return null
  }

  // After the morph of a handler that took the files of its submit (`$reply->clearFiles()`): empties
  // the file inputs that sent them, as a full page POST does. An input whose files the user
  // changed after the request left keeps its new files.
  clearFiles(event) {
    for (const [input, files] of event.fileInputs ?? []) {
      if (input.files.length === files.length && files.every((file, i) => input.files[i] === file)) {
        input.value = ""
        // The `phem-upload` controller removes its previews.
        input.dispatchEvent(new CustomEvent("phem:clear-files", { bubbles: true }))
      }
    }
  }

  // After the morph: a field that still has the value that the request sent, and not the value of
  // the server render, has a value that the server did not take. It gets the server value again.
  // Each field that changes dispatches `phem:reset`, so a controller that shows the value (for
  // example `phem-count`) shows it again.
  resetRejected(bound) {
    for (const [key, value] of Object.entries(bound)) {
      const fields = this.boundFields(key)
      if (!fields.some(isDirty) || !sameValue(fieldsValue(fields), value)) continue

      fields.forEach(resetField)
      for (const field of fields) field.dispatchEvent(new CustomEvent("phem:reset", { bubbles: true }))
    }
  }

  // Dispatches `phem:error`, then shows the default message when no listener prevents it. `ids` are
  // the ids of the DOM events of the request (the `id` of their `phem:queue`).
  showError(handler, status, ids = []) {
    const event = new CustomEvent("phem:error", { detail: { handler, status, ids: [...ids] }, bubbles: true, cancelable: true })
    if (!this.componentRoot(handler).dispatchEvent(event)) return

    this.hideError()

    // Outside the root element, so the morph does not remove it.
    const el = document.createElement("div")
    el.className = "phem-error"
    el.setAttribute("role", "alert")
    el.textContent = this.errorMessageValue
    el.addEventListener("click", () => this.hideError())
    document.body.append(el)
    this.errorElement = el
  }

  hideError() {
    this.errorElement?.remove()
    this.errorElement = null
  }

  // The element of the component of a handler: the element with the fiber id at the start of the
  // handler id. The root element when the component is the page, or when the morph removed it.
  componentRoot(handler) {
    if (handler === null) return this.element
    const el = this.element.querySelector(`[${FIBER}="${handler.slice(0, handler.indexOf("."))}"]`)
    return el ?? this.element
  }
}
