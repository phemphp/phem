import { Controller } from "@hotwired/stimulus"
import { link } from "./phem_aria.js"
import { ClientState, isKept, OPEN_ATTRIBUTES } from "./phem_client_state.js"
import { realId } from "./phem_ids.js"
import { hide, render, show } from "./phem_transition.js"
import { customControlOf, focusControl, isDirty, isDisabledControl, isFilled, isNative, validityOf } from "./phem_validation.js"
import { isComposing } from "./phem_keys.js"
import "./phem_announcer.js"

// The `phem-field` controller: a label, a description and the errors of a form control, with the
// constraint validation of the browser. The state of the field stays after the morph of an event.
//
//     <div data-controller="phem-field">
//         <label data-phem-field-target="label">Name</label>
//         <input name="name" required data-phem-field-target="control" />
//         <p data-phem-field-target="description">Visible on your profile</p>
//         <p data-phem-field-target="error" data-match="valueMissing" hidden>Enter your name.</p>
//         <p data-phem-field-target="error" hidden></p>
//     </div>
//
// The `control` target is an `<input>`, a `<select>`, a `<textarea>` or a custom control. A field
// can have more than one control (for example the slots of `phem-otp-field`): the field is
// invalid when one of them is invalid. The controller reads the validity of the browser
// (`validity`, `validationMessage`) of the controls. A custom control with no `validity` is valid.
//
// The `validationMode` value sets when the field validates: `onSubmit` (the default) when the
// `phem-form` around it submits, and on each change after this submit; `onBlur` when the control
// loses the focus after a change by the user (an invalid field, and a field after a submit, also
// validate on blur with no change); `onChange` on each change, after `validationDebounceTime`
// milliseconds (0 by default). With no `validationMode` value, the field uses the `validationMode`
// value of the `phem-form` around it. In all the modes, an invalid field validates again on each
// change, and Enter in an `<input>` control validates the field (in a `phem-form`, the submit does
// it).
//
// An error that shows after a validation that is not a submit (a blur, a change, Enter) goes to
// the polite live region of the page (phem_announcer.js), a moment later: a screen reader first
// reads the control that gets the focus. A submit announces nothing: it focuses the first invalid
// control, and the screen reader reads its error.
//
// An `error` target with `data-match="<key>"` (a key of `ValidityState`, such as `valueMissing`,
// `typeMismatch` or `customError`) shows when the validation finds this error. With
// `data-match="valid"` it shows when the field is valid, and with `data-match="true"` it always
// shows. An `error` target with no `data-match` shows for all the errors. When it has no text in
// the markup, it gets the `validationMessage` of the control. The errors show and hide with the
// open and the close attributes of phem_transition.js (`data-open`, `data-starting-style`…).
//
// A server error (see docs/forms.md) is a control that the server renders with
// `aria-invalid="true"`, as `phem:bind` and the Symfony form themes do. The field is invalid until
// the user changes the value of this control: a `phem-form` does not submit it, and the control
// gets the message as its custom validity. An `error` target whose id is in the `aria-describedby`
// of the server render (the element of `phem:error`) is the message of the server: it shows while
// the server error stays, and then it shows the errors of the client (an error with no
// `data-match` then shows only in this part). An event that sends the control, with an answer that
// does not change it (the server renders the same HTML), shows the server error again.
//
// The label links to the control: a `<label>` gets `for` when the control has an id, else the
// control gets `aria-labelledby` (an element reference when the label has no id). A click on a
// label that is not a native label of the control focuses the control. The control gets
// `aria-describedby` with the descriptions and the visible errors, after the ids of the server
// render, and `aria-invalid` (`true` when the field is invalid, else `false`). The `disabled` value
// disables the controls.
//
// A control can be the hidden input of a custom control (the checkbox of a `phem-toggle` switch,
// the input of a `phem-radio-group`, see linkInput() in phem_validation.js). The input gives the
// validity, and the custom control gets the focus, `aria-invalid` and `aria-describedby`.
//
// All the parts (the controller element, the labels, the controls, the descriptions and the
// errors) get `data-disabled`, `data-valid` or `data-invalid` (after a validation), `data-dirty`
// (the value is not the value of the server render), `data-touched` (the control lost the focus
// one time), `data-filled` (the control has a value) and `data-focused`.
//
// A `<fieldset>` with a `<legend>` (Base UI Fieldset) needs no controller: a `disabled` fieldset
// disables its controls, and the fields in it get `data-disabled`.
export default class PhemFieldController extends Controller {
  static targets = ["label", "control", "description", "error"]
  static values = {
    validationMode: String,
    validationDebounceTime: Number,
    disabled: Boolean,
  }

  connect() {
    this.valid = null
    this.keys = new Set()
    this.message = ""
    this.submitted = false
    this.touched = false
    this.focused = this.#controlOf(document.activeElement) !== null
    this.edits = 0
    this.sent = []
    this.custom = new Set()
    this.disabledByField = new Set()

    this.state = new ClientState(this, {
      owns: (el, name) => this.#owns(el, name),
      morphed: () => this.#render({ animate: false }),
    })
    this.state.connect()

    this.listening = new AbortController()
    const options = { signal: this.listening.signal }
    this.element.addEventListener("focusin", this.onFocusin, options)
    this.element.addEventListener("focusout", this.onFocusout, options)
    this.element.addEventListener("input", this.onChange, options)
    this.element.addEventListener("change", this.onChange, options)
    this.element.addEventListener("click", this.onClick, options)
    this.element.addEventListener("keydown", this.onKeydown, options)
    this.element.addEventListener("invalid", this.onInvalid, { ...options, capture: true })
    this.element.addEventListener("turbo:before-morph-element", this.onBeforeMorph, options)
    this.element.addEventListener("phem:link", this.onLink, options)

    for (const el of this.controlTargets) readControl(el)
    for (const el of this.errorTargets) readError(el)

    this.rendered = true
    this.#render({ animate: false })
    connected.add(this)
    listenToEvents()
  }

  disconnect() {
    connected.delete(this)
    this.state.disconnect()
    this.listening.abort()
    clearTimeout(this.timer)
    clearTimeout(this.announceTimer)
    this.rendered = false
  }

  // Validates the field and shows its errors. Returns whether it is valid. `submit` is the submit
  // of the form (`phem-form`): in the `onSubmit` mode, the field then validates on each change.
  // Another validation announces the errors that it shows.
  validate({ submit = false } = {}) {
    clearTimeout(this.timer)
    if (submit) this.submitted = true

    const server = this.#serverError
    this.#syncCustomValidity(server)

    const result = validityOf(this.controlTargets)
    // The custom validity of a server error is not an error of the client.
    if (server) result.keys.delete("customError")

    this.keys = result.keys
    this.valid = server ? result.keys.size === 0 : result.valid
    this.message = result.message
    this.invalidControl = result.control ?? (server ? this.controlTargets.find(hasServerError) : null) ?? null

    const before = this.shown
    this.#render({ animate: true })

    if (!submit) this.#announce(before)

    return !server && this.valid
  }

  // The first control with the error of the server render, or null. An error of the browser does
  // not count (see `phem-form`, which focuses it after a submit).
  get serverErrorControl() {
    return this.controlTargets.find(hasServerError) ?? null
  }

  disabledValueChanged() {
    if (this.rendered) this.#render({ animate: false })
  }

  // A target that the morph adds gets the state.
  controlTargetConnected(el) {
    readControl(el)
    if (this.rendered) this.#render({ animate: false })
  }

  errorTargetConnected(el) {
    readError(el)
    if (this.rendered) this.#render({ animate: false })
  }

  labelTargetConnected() {
    if (this.rendered) this.#render({ animate: false })
  }

  descriptionTargetConnected() {
    if (this.rendered) this.#render({ animate: false })
  }

  // A custom control that connects after the field gets the attributes of its input.
  onLink = (event) => {
    if (this.controlTargets.includes(event.target)) this.#render({ animate: false })
  }

  // The server render of a control or of an error, before the morph changes it. A part that the
  // morph keeps has the server render of before.
  onBeforeMorph = (event) => {
    const next = event.detail?.newElement
    if (!next || isKept(event)) return

    if (this.controlTargets.includes(event.target)) serverOf.set(event.target, serverControl(next))
    else if (this.errorTargets.includes(event.target)) readError(event.target, next)
  }

  // An event that sends the values of the controls joins the queue (`phem:queue`). Each event gets
  // its own `phem:done`, also when two submits wait in the queue.
  onQueue = (event) => {
    if (!this.#sends(event.target)) return

    this.sent.push({ target: event.target, edits: this.edits })
    if (this.sent.length > MAX_SENT) this.sent.shift()
  }

  // The server renders a part again only when its HTML changes: an answer with no morph of a
  // control keeps its server render, so a server error shows again (Base UI shows the `errors` of
  // each submit). A change of the user during the request keeps its value. An event that sent no
  // request (no `status`) and a redirect keep the state.
  onDone = (event) => {
    const at = this.sent.findIndex((sent) => sent.target === event.target)
    if (at < 0) return

    const [{ edits }] = this.sent.splice(at, 1)
    const { ok, status, redirect } = event.detail ?? {}
    if (ok !== true || status == null || redirect || edits !== this.edits) return

    const restored = this.controlTargets.filter((el) => serverOf.get(el)?.changed)
    if (restored.length === 0) return

    for (const el of restored) serverOf.get(el).changed = false
    this.#render({ animate: true })
  }

  // Whether an event of `target` sends the values of the controls: phem sends a bound control
  // with each event, and another control with the events of its form and with its own events.
  #sends(target) {
    if (!(target instanceof Node)) return false
    if (this.controlTargets.some((el) => el.contains(target) || el.hasAttribute("data-phem-bind"))) return true

    const form = this.#form

    return form !== null && form.contains(target)
  }

  onFocusin = (event) => {
    if (!this.#controlOf(event.target) || this.focused) return

    this.focused = true
    this.#render({ animate: false })
  }

  // The focus that goes to another control of the field (a slot of `phem-otp-field`) stays in the
  // field.
  onFocusout = (event) => {
    if (!this.#controlOf(event.target) || this.#controlOf(event.relatedTarget)) return

    this.focused = false
    this.touched = true

    // A blur with no change does not validate: the user can go through an empty field.
    const edited = this.edits > 0 || this.submitted || this.valid === false
    if (this.#mode === "onBlur" && edited) this.validate()
    else this.#render({ animate: false })
  }

  // A change of the user ends the server error of the control.
  onChange = (event) => {
    const control = this.#controlOf(event.target)
    if (!control) return

    const server = serverOf.get(control)
    if (server) server.changed = true
    this.edits++

    if (this.#mode === "onChange") this.#later()
    else if (this.submitted || this.valid === false) this.validate()
    else this.#render({ animate: true })
  }

  // Enter in an `<input>` control validates the field, in all the modes: the user ends the value.
  // In a `phem-form`, Enter submits the form, and the submit validates the field.
  onKeydown = (event) => {
    if (event.key !== "Enter" || event.defaultPrevented || isComposing(event)) return
    if (event.target.tagName !== "INPUT" || !this.controlTargets.includes(event.target)) return

    this.touched = true
    if (event.target.form?.matches("[data-controller~='phem-form']")) return

    this.validate()
  }

  // The interactive validation of a form with no `phem-form` (no `novalidate`).
  onInvalid = (event) => {
    if (!this.#controlOf(event.target)) return

    this.validate({ submit: true })
  }

  onClick = (event) => {
    const label = this.labelTargets.find((el) => el.contains(event.target))
    const [control] = this.controlTargets
    if (!label || !control || isDisabledControl(control)) return
    if (label instanceof HTMLLabelElement && label.control) return
    if (event.target.closest("a, button, input, select, textarea, [contenteditable]")) return

    focusControl(control)
  }

  // Announces the errors that this validation shows, and that did not show `before`, a moment
  // later. An error that hides before this time is not announced.
  #announce(before) {
    const added = [...this.shown].filter((el) => !before.has(el))
    const pending = [...(this.announcing ?? []), ...added].filter((el) => this.shown.has(el))
    clearTimeout(this.announceTimer)
    this.announcing = pending
    if (pending.length === 0) return

    this.announceTimer = setTimeout(() => {
      const errors = this.announcing.filter((el) => this.shown.has(el) && el.isConnected)
      const message = errors.map((el) => el.textContent.trim()).filter(Boolean).join(" ")
      this.announcing = []

      if (message) window.dispatchEvent(new CustomEvent("phem:announce", { detail: message }))
    }, ANNOUNCE_DELAY)
  }

  #later() {
    clearTimeout(this.timer)
    const wait = this.validationDebounceTimeValue
    if (wait <= 0) {
      this.validate()

      return
    }

    this.#render({ animate: false })
    this.timer = setTimeout(() => this.validate(), wait)
  }

  // The mode of the field, else of the form around it.
  get #mode() {
    if (this.validationModeValue) return this.validationModeValue

    const form = this.element.closest("[data-phem-form-validation-mode-value]")

    return form?.getAttribute("data-phem-form-validation-mode-value") || "onSubmit"
  }

  // Whether a control has the error of the server render, and the user did not change it.
  get #serverError() {
    return this.controlTargets.some(hasServerError)
  }

  // The `error` targets whose id is in the `aria-describedby` of the server render of a control.
  get #serverParts() {
    const ids = new Set(this.controlTargets.flatMap((el) => idsOf(serverOf.get(el)?.describedBy)))

    return this.errorTargets.filter((el) => el.id && ids.has(el.id))
  }

  // The message of the server: the text of its `error` targets, else the text of the elements of
  // the `aria-describedby` of the server render that are not descriptions.
  #serverMessage(parts) {
    const text = (els) => els.map((el) => el.textContent.trim()).filter(Boolean).join(" ")
    // A part of the server can show a message of the client: its server text is the message.
    const given = parts.map((el) => serverTextOf.get(el) ?? "").filter(Boolean).join(" ")
    if (given) return given

    const ids = this.controlTargets.flatMap((el) => idsOf(serverOf.get(el)?.describedBy))
    const described = ids.map((id) => document.getElementById(id)).filter((el) => el && !this.descriptionTargets.includes(el))

    return text(described) || "This value is not valid."
  }

  // The controls with a server error get its message as their custom validity, so a form does not
  // submit them.
  #syncCustomValidity(server) {
    const message = server ? this.#serverMessage(this.#serverParts) : ""

    for (const el of this.controlTargets) {
      if (typeof el.setCustomValidity !== "function") continue

      if (hasServerError(el)) {
        el.setCustomValidity(message)
        this.custom.add(el)
      } else if (this.custom.delete(el)) el.setCustomValidity("")
    }
  }

  #render({ animate }) {
    const controls = this.controlTargets
    const server = this.#serverError
    this.#syncCustomValidity(server)
    this.#disable(controls)

    const invalid = server || this.valid === false
    const state = {
      "data-disabled": this.disabledValue || (controls.length > 0 && controls.every(isDisabledControl)),
      "data-valid": !server && this.valid === true,
      "data-invalid": invalid,
      "data-dirty": controls.some(isDirty),
      "data-touched": this.touched,
      "data-filled": controls.some(isFilled),
      "data-focused": this.focused,
    }

    for (const el of this.#parts) {
      for (const [name, on] of Object.entries(state)) el.toggleAttribute(name, on)
    }

    const serverParts = this.#serverParts
    const shown = new Set(this.errorTargets.filter((el) => this.#shows(el, server, serverParts)))
    this.shown = shown
    const message = server ? this.#serverMessage(serverParts) : this.message

    for (const el of this.errorTargets) {
      const open = shown.has(el)
      if (open) this.#write(el, server, serverParts, message)

      if (!animate) render(el, open)
      else if (open) show(el)
      else if (!el.hidden) hide(el)
    }

    // `aria-invalid="false"` until the field is invalid. The custom control of a hidden input
    // gets the attributes: a screen reader does not read the input.
    for (const el of controls) {
      const custom = customControlOf(el)

      for (const part of custom ? [el, custom] : [el]) {
        part.setAttribute("aria-invalid", String(invalid))
        this.#describe(part, serverParts, shown)
      }
    }

    if (controls[0]) {
      for (const label of this.labelTargets) linkLabel(controls[0], label)
    }
  }

  // The text of an error that shows: the message of the server in its part, the text of the
  // markup, or else the message of the validation. The part of the server shows the message of the
  // client after the server error ends.
  #write(el, server, serverParts, message) {
    const given = serverTextOf.get(el)
    const own = serverParts.includes(el) ? server : Boolean(given)
    if (!own) {
      if (el.textContent !== message) el.textContent = message

      return
    }

    // The text of the server render, with its elements (a link, an icon). A part of the server
    // that showed a message of the client gets it again.
    if (el.textContent.trim() !== (given ?? "")) el.innerHTML = serverHtmlOf.get(el) ?? ""
  }

  // Whether an error shows.
  #shows(el, server, serverParts) {
    // The error part of the server shows the server error, and else the errors of the client.
    if (serverParts.includes(el) && server) return true

    const match = el.getAttribute("data-match")
    if (match === "true") return true
    if (match === "valid") return !server && this.valid === true
    if (match) return this.valid === false && this.keys.has(match)
    // The part of the server shows the errors with no `data-match`: an error with no `data-match`
    // shows only in a field with no part of the server, so a message does not show two times.
    if (serverParts.length > 0 && !serverParts.includes(el)) return false

    return this.valid === false
  }

  // The `disabled` value disables the native controls. A control that the field disabled gets its
  // state again when the value is false.
  #disable(controls) {
    for (const el of controls) {
      if (!isNative(el)) continue

      if (this.disabledValue && !el.disabled) {
        el.disabled = true
        this.disabledByField.add(el)
      } else if (!this.disabledValue && this.disabledByField.delete(el)) el.disabled = false
    }
  }

  // `aria-describedby`: the ids of the server render (without a message of the server that is
  // hidden), then the descriptions and the visible errors. With an id on each element, the
  // attribute has the ids. Else the control gets element references.
  #describe(control, serverParts, shown) {
    const items = []
    for (const id of idsOf(serverOf.get(control)?.describedBy)) {
      const el = document.getElementById(id)
      if (el && serverParts.includes(el) && !shown.has(el)) continue

      items.push(el ?? id)
    }

    const parts = [...this.descriptionTargets, ...this.errorTargets.filter((el) => shown.has(el) && !serverParts.includes(el))]
    for (const el of parts) {
      if (!items.includes(el)) items.push(el)
    }

    if (items.every((item) => typeof item === "string" || item.id)) {
      const ids = items.map((item) => (typeof item === "string" ? item : item.id))
      if (ids.length) control.setAttribute("aria-describedby", ids.join(" "))
      else control.removeAttribute("aria-describedby")

      return
    }

    if ("ariaDescribedByElements" in control) control.ariaDescribedByElements = items.filter((item) => typeof item !== "string")
  }

  // The attributes of the state.
  #owns(el, name) {
    if (STATE_ATTRIBUTES.has(name)) return this.#parts.includes(el)
    if (this.errorTargets.includes(el)) return OPEN_ATTRIBUTES.has(name)

    return false
  }

  get #parts() {
    return [this.element, ...this.labelTargets, ...this.controlTargets, ...this.descriptionTargets, ...this.errorTargets]
  }

  get #form() {
    return this.controlTargets[0]?.form ?? this.element.closest("form")
  }

  #controlOf(el) {
    if (!(el instanceof Node)) return null

    return this.controlTargets.find((control) => control.contains(el) || customControlOf(control)?.contains(el)) ?? null
  }
}

// The attributes of the state of the parts.
const STATE_ATTRIBUTES = new Set(["data-disabled", "data-valid", "data-invalid", "data-dirty", "data-touched", "data-filled", "data-focused"])

// control => its server render: `invalid` (`aria-invalid="true"`), `describedBy`, and `changed`
// (the user changed the value after this render). error => the text of its server render.
const serverOf = new WeakMap()
const serverTextOf = new WeakMap()
const serverHtmlOf = new WeakMap()

// The time in milliseconds between an error that shows and its announcement: a screen reader first
// reads the control that gets the focus.
const ANNOUNCE_DELAY = 500

// The events that wait for their answer, for each field (see onQueue()).
const MAX_SENT = 20

// The connected fields get the `phem:queue` and `phem:done` events of the page from one listener.
const connected = new Set()
let listening = false

function listenToEvents() {
  if (listening) return

  listening = true
  window.addEventListener("phem:queue", (event) => {
    for (const field of connected) field.onQueue(event)
  })
  window.addEventListener("phem:done", (event) => {
    for (const field of connected) field.onDone(event)
  })
}

function serverControl(el) {
  return { invalid: el.getAttribute("aria-invalid") === "true", describedBy: el.getAttribute("aria-describedby"), changed: false }
}

// A control with the error of the server render, and the user did not change its value.
function hasServerError(el) {
  const server = serverOf.get(el)

  return server?.invalid === true && !server.changed
}

// The first server render of a control or of an error. A morph updates it (see onBeforeMorph).
function readControl(el) {
  if (!serverOf.has(el)) serverOf.set(el, serverControl(el))
}

function readError(el, next = null) {
  if (next) {
    serverTextOf.set(el, next.textContent.trim())
    serverHtmlOf.set(el, next.innerHTML)

    return
  }

  if (serverTextOf.has(el)) return

  serverTextOf.set(el, el.textContent.trim())
  serverHtmlOf.set(el, el.innerHTML)
}

function idsOf(value) {
  return (value ?? "").split(/\s+/).filter(Boolean)
}

// The label of the control: `for` on a `<label>` when the control has an id, else
// `aria-labelledby` on the control. A label that the markup gives stays. A temporary id of the
// morph (phem_ids.js) is no id: the label must not point to it.
function linkLabel(control, label) {
  if (label instanceof HTMLLabelElement) {
    if (label.htmlFor || label.contains(control)) return

    const id = realId(control)
    if (id) {
      label.htmlFor = id

      return
    }
  }

  if (control.hasAttribute("aria-label")) return

  link(control, "aria-labelledby", "ariaLabelledByElements", label)
}
