import { Controller } from "@hotwired/stimulus"
import { ClientState, isKept } from "./phem_client_state.js"
import { takesText } from "./phem_fields.js"
import { isComposing } from "./phem_keys.js"
import { changeSource } from "./phem_source.js"
import { customValidityOf, focusControl, isFilled, isInvalid } from "./phem_validation.js"

// The attributes of the state, by the part that has them.
const ROOT_ATTRIBUTES = new Set(["data-current", "data-count"])
const ITEM_ATTRIBUTES = new Set(["hidden", "data-active", "data-status", "data-invalid", "aria-labelledby", "aria-describedby"])
const PROGRESS_ATTRIBUTES = new Set(["aria-valuemin", "aria-valuemax", "aria-valuenow", "aria-valuetext", "style"])
const BUTTON_ATTRIBUTES = new Set(["hidden", "data-status"])
const CONTROL_ATTRIBUTES = new Set(["required", "aria-keyshortcuts"])
const VALUE_ATTRIBUTES = new Set(["value", "checked", "selected"])

const BUTTONS = ["previous", "skip", "next", "submit"]

// The elements of a form that hold no answer.
const NO_ANSWERS = "fieldset, button, output, object, input[type=button], input[type=submit], input[type=reset], input[type=image]"

// The text fields in which ArrowUp and ArrowDown have no use when they are empty.
const LINES = new Set(["text", "email", "search", "tel", "url", "password"])

const KEYS = {
  letters: Array.from({ length: 26 }, (_, i) => String.fromCharCode(65 + i)),
  numbers: Array.from({ length: 9 }, (_, i) => String(i + 1)),
}

// The `phem-questionnaire` controller: a form that shows one question at a time.
//
//     <form data-controller="phem-questionnaire" onSubmit={{ save }}>
//         <p data-phem-questionnaire-target="progress">
//             <span data-phem-questionnaire-target="current"></span> of
//             <span data-phem-questionnaire-target="count"></span>
//         </p>
//         <fieldset name="plan" data-phem-questionnaire-target="item" data-phem-questionnaire-required>
//             <legend>Which plan?</legend>
//             <label><input type="radio" name="plan" value="plus" data-phem-questionnaire-target="choice"> Plus</label>
//             <label><input type="radio" name="plan" value="pro" data-phem-questionnaire-target="choice"> Pro</label>
//             <input name="plan" aria-label="Another plan" data-phem-questionnaire-target="input">
//             <p data-phem-questionnaire-target="error" role="alert" hidden>Choose a plan.</p>
//         </fieldset>
//         <fieldset name="notes" data-phem-questionnaire-target="item">…</fieldset>
//         <button type="button" data-phem-questionnaire-target="previous">Previous</button>
//         <button type="button" data-phem-questionnaire-target="skip">Skip</button>
//         <button type="button" data-phem-questionnaire-target="next">Next</button>
//         <button type="submit" data-phem-questionnaire-target="submit">Send</button>
//     </form>
//
// An `item` target is a question: a `<fieldset>` with its own `name`. The `item` value is the name of
// the question that shows. The server render gives the first one (by default, the first question), and
// a render with a new `item` value opens it. A disabled question does not count and does not show, so
// `disabled` removes a question that does not apply. The answers are the form controls in the
// question, native or not: the form sends all of them, also the hidden ones.
//
// "Next" checks the question before it goes on: a question with `data-phem-questionnaire-required`
// needs an answer, and each control needs a valid value (its own `required`, `type="email"`…). An
// optional question with no answer does not stop the user. The submit checks all the questions and
// opens the first one that is not valid, before the `phem` controller sends the event. The form gets
// `novalidate`: the `error` targets of the question show in place of the messages of the browser. An
// `error` target with no text gets the message of the browser.
//
// "Skip" shows on an optional question. It empties the answer and goes to the next question, or
// submits the form on the last one. A skipped question sends nothing.
//
// A `choice` target is a native radio or checkbox, and an `input` target is a text field for another
// answer. In a question with radios there is one answer: a text unchecks the radios, and a radio
// empties the text. An empty `input` sends nothing.
//
// A server error is a question with `data-phem-questionnaire-invalid`, or with a control that has
// `aria-invalid="true"` (as `phem:bind` renders it). After the submit event of the form, the first
// question with a server error opens. An error with the id in the `aria-describedby` of a control (the
// element of `phem:error`) is the message of the server: it shows only for a server error. A server
// error does not stop the user, and it goes away with a new answer.
//
// The keys: Enter in a choice or a text field goes on, and Ctrl+Enter or Cmd+Enter does it from every
// element. ArrowUp and ArrowDown go through the choices and the text field. ArrowLeft and ArrowRight,
// out of a radio or a field, go to the previous and the next question. With the `shortcuts` value
// (`letters` or `numbers`), a key chooses an answer, and the `shortcut` target in the label of the
// choice shows the key.
//
// The question, and each button, gets `data-status` (`unanswered`, `answered` or `skipped`). The
// question that shows has `data-active`, and `data-invalid` with an error. The root gets
// `data-current` and `data-count`, and each `progress` target the `--questionnaire-current` and
// `--questionnaire-count` CSS variables. When another question opens, it gets the focus, and the
// controller dispatches `phem-questionnaire:change`. `next()`, `previous()` and `skip()` are actions.
export default class PhemQuestionnaireController extends Controller {
  static targets = ["item", "title", "description", "choice", "shortcut", "input", "error", "previous", "skip", "next", "submit", "progress", "current", "count"]
  static values = { item: String, shortcuts: String }

  // The name of a question => its state: `skipped`, `invalid` (it failed the check of the client),
  // `server` (the server render has an error), `answer` (the values after its last change), and
  // `editedAt`, the number of this change.
  #states = new Map()
  #edits = 0
  // The number of the last change that the submit event sent, or null.
  #sent = null
  // The controls that the submit event can lock.
  #locked = new Set()
  // The place of the question that shows, for when it goes away.
  #index = 0
  // error => the message of the browser that the controller wrote in it.
  #messages = new WeakMap()
  // The controls that got `required` from the controller.
  #required = new WeakSet()
  #pending = false

  connect() {
    this.state = new ClientState(this, {
      value: "item",
      owns: (el, name) => this.#owns(el, name),
      morphed: () => this.#render(),
    })
    this.state.connect()

    this.listening = new AbortController()
    const options = { signal: this.listening.signal }
    // Before the `phem` controller and the other submit listeners of the form.
    this.element.addEventListener("submit", this.onSubmit, { ...options, capture: true })
    this.element.addEventListener("click", this.onClick, options)
    this.element.addEventListener("keydown", this.onKeydown, options)
    this.element.addEventListener("input", this.onInput, options)
    this.element.addEventListener("change", this.onInput, options)
    this.element.addEventListener("reset", this.onReset, options)
    this.element.addEventListener("formdata", this.onFormdata, options)
    this.element.addEventListener("phem:queue", this.onQueue, options)
    this.element.addEventListener("phem:send", this.onSend, options)
    this.element.addEventListener("phem:receive", this.onUnlock, options)
    this.element.addEventListener("phem:drop", this.onUnlock, options)
    this.element.addEventListener("phem:done", this.onDone, options)
    this.element.addEventListener("turbo:before-morph-element", this.onBeforeMorph, options)

    // Another controller, such as `phem-depends`, can disable a question or a choice.
    this.disabling = new MutationObserver(() => this.#render())
    this.disabling.observe(this.element, { subtree: true, attributeFilter: ["disabled"] })

    for (const item of this.itemTargets) this.#stateOf(item).server = hasServerError(item)

    // The question with an error of the server comes first, also on a new page.
    const invalid = this.#serverInvalid
    if (invalid) this.itemValue = nameOf(invalid)
    this.#render()
  }

  disconnect() {
    this.state.disconnect()
    this.listening.abort()
    this.listening = null
    this.disabling.disconnect()
    this.rendered = undefined
  }

  // Goes to the next question when the answer is valid. On the last one, it submits the form.
  next() {
    const item = this.#active
    if (!item) return

    if (!this.#check(item)) {
      this.#render()
      this.#focusAnswer(item)
      return
    }

    this.#advance()
  }

  previous() {
    const items = this.#enabled
    const index = items.indexOf(this.#active)
    if (index > 0) this.#open(items[index - 1])
  }

  // Empties the answer of an optional question, and goes on.
  skip() {
    const item = this.#active
    if (!item || isRequired(item)) return

    for (const control of this.#answersOf(item)) empty(control)
    const state = this.#stateOf(item)
    state.editedAt = ++this.#edits
    state.skipped = true
    state.invalid = false
    this.#advance()
  }

  itemValueChanged() {
    if (this.rendered === undefined || this.rendered === this.itemValue) return

    // A render of the server, or a script, opened another question.
    const hadFocus = this.element.contains(document.activeElement)
    this.#render()
    if (hadFocus) this.#active?.focus()
  }

  shortcutsValueChanged() {
    this.#later()
  }

  itemTargetConnected() {
    this.#later()
  }

  itemTargetDisconnected() {
    this.#later()
  }

  choiceTargetConnected() {
    this.#later()
  }

  onClick = (event) => {
    if (event.defaultPrevented) return

    for (const action of ["previous", "skip", "next"]) {
      const button = this[`${action}Targets`].find((el) => el.contains(event.target))
      if (button && !button.disabled && button.getAttribute("aria-disabled") !== "true") this[action]()
    }
  }

  onInput = (event) => {
    const item = this.#itemOf(event.target)
    if (!item) return

    // A text field gives its `change` event later, for example when the submit locks the form: the
    // `input` events were the change of the answer.
    const state = this.#stateOf(item)
    const answer = this.#snapshot(item)
    if (event.type === "change" && answer === state.answer) return

    state.answer = answer
    state.editedAt = ++this.#edits
    state.skipped = false
    this.#keepOneAnswer(item, event.target)

    // The error goes away as soon as the answer is valid.
    if (state.invalid) this.#check(item)
    this.#render()
  }

  onSubmit = (event) => {
    if (event.target !== this.element || event.submitter?.formNoValidate) return

    const invalid = this.#enabled.find((item) => !this.#check(item))
    if (!invalid) return

    event.preventDefault()
    event.stopImmediatePropagation()
    this.#open(invalid, { focus: false })
    this.#focusAnswer(invalid)
    this.dispatch("invalid", { detail: { item: nameOf(invalid) } })
  }

  // The form sends no empty text for another answer, and nothing for a skipped question.
  onFormdata = (event) => {
    for (const item of this.#enabled) {
      if (this.#stateOf(item).skipped) {
        for (const control of item.elements) if (control.name) event.formData.delete(control.name)
        continue
      }

      for (const { name } of this.inputTargets.filter((input) => input.name && item.contains(input))) {
        const values = event.formData.getAll(name)
        const filled = values.filter((value) => typeof value !== "string" || value.trim() !== "")
        if (filled.length === values.length) continue

        event.formData.delete(name)
        for (const value of filled) event.formData.append(name, value)
      }
    }
  }

  onReset = () => {
    // The browser gives the controls their first values after the event.
    setTimeout(() => {
      if (!this.listening) return

      for (const state of this.#states.values()) Object.assign(state, { skipped: false, invalid: false, server: false })
      const first = this.#enabled.find((item) => nameOf(item) === this.state.server) ?? this.#enabled[0]
      if (first && first !== this.#active) this.#open(first, { focus: this.element.contains(document.activeElement) })
      else this.#render()
    })
  }

  onQueue = (event) => {
    if (this.#isSubmit(event)) this.#locked = new Set([...this.element.elements].filter((el) => !el.matches(":disabled")))
  }

  onUnlock = (event) => {
    if (this.#isSubmit(event)) this.#locked = new Set()
  }

  onSend = (event) => {
    if (this.#isSubmit(event)) this.#sent = this.#edits
  }

  // The end of the submit event: the first question with an error of the server opens. When the server
  // gives the same error again, its HTML is the same, and there is no morph.
  onDone = async (event) => {
    this.onUnlock(event)
    if (!this.#isSubmit(event) || this.#sent === null) return

    const edits = this.#sent
    this.#sent = null
    if (event.detail.ok !== true || event.detail.status == null || event.detail.redirect) return

    // The state of the morph comes first.
    await Promise.resolve()
    if (!this.listening) return

    for (const state of this.#states.values()) if (state.editedAt <= edits) state.editedAt = 0
    const invalid = this.#serverInvalid
    if (!invalid) return

    // The focus left the form for another element of the page: it stays there.
    const active = document.activeElement
    const focus = !active || active === document.body || this.element.contains(active)
    this.#open(invalid, { focus: false })
    if (focus) this.#focusAnswer(invalid)
  }

  // The server render of a question, before the morph changes it.
  onBeforeMorph = (event) => {
    const next = event.detail?.newElement
    if (!next || isKept(event) || !this.itemTargets.includes(event.target)) return

    // The event of another part of the page brings back the same error: it is not about the new answer.
    // The server knows a bound answer, so its error is always about the last one.
    const state = this.#stateOf(event.target)
    const server = hasServerError(next)
    if (server !== state.server || event.target.querySelector("[data-phem-bind]")) state.editedAt = 0
    state.server = server
  }

  onKeydown = (event) => {
    const item = this.#active
    if (!item || event.defaultPrevented || isComposing(event)) return

    const { key, target } = event
    if (key === "Enter" && (event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey) {
      event.preventDefault()
      if (!event.repeat) this.next()
      return
    }

    if (event.ctrlKey || event.metaKey || event.altKey) return

    if (key === "Enter") {
      // The form would submit from the first question. A button and a textarea keep their Enter.
      if (!(target instanceof HTMLInputElement) || !item.contains(target) || target.matches(NO_ANSWERS)) return

      event.preventDefault()
      if (!event.repeat) this.next()
      return
    }

    if (key === "ArrowUp" || key === "ArrowDown") {
      if (this.#moveInAnswers(item, target, key === "ArrowDown" ? 1 : -1)) event.preventDefault()
      return
    }

    // The keys below belong to a field or to a widget that has the focus.
    const isChoice = this.choiceTargets.includes(target)
    if (target !== item && !isChoice && !this.#buttons.some((button) => button.contains(target))) return

    if (key === "ArrowLeft" || key === "ArrowRight") {
      if (isChoice && target.type === "radio") return

      event.preventDefault()
      if (event.repeat) return
      if ((key === "ArrowLeft") !== this.#rtl) this.previous()
      else if (this.#isLast(item) === false && (!isRequired(item) || this.#statusOf(item) !== "unanswered")) this.next()
      return
    }

    const index = KEYS[this.shortcutsValue]?.indexOf(key.toUpperCase()) ?? -1
    const choice = this.#choicesOf(item)[index]
    if (!choice) return

    event.preventDefault()
    if (event.repeat) return

    choice.focus()
    choice.click()
  }

  // The next answer of the question, or the previous one, gets the focus: a radio is also checked, as
  // the browser does in a group of radios. Returns false when the key is for the browser.
  #moveInAnswers(item, from, step) {
    const answers = this.#ownControls(item)
    const index = answers.indexOf(from)
    if (answers.length === 0 || (index < 0 && from !== item)) return false
    if (this.inputTargets.includes(from) && !(from instanceof HTMLInputElement && LINES.has(from.type) && from.value === "")) return false

    const to = index < 0
      ? answers.find(hasAnswer) ?? answers.at(step > 0 ? 0 : -1)
      : answers[(index + step + answers.length) % answers.length]
    if (to === from || (from.type === "radio" && to.type === "radio")) return false

    to.focus()
    if (to.type === "radio") to.click()

    return true
  }

  // One answer in a question with radios: the text or the radio.
  #keepOneAnswer(item, changed) {
    const radios = this.#choicesOf(item).filter((choice) => choice.type === "radio")
    if (radios.length === 0) return

    if (radios.includes(changed)) {
      if (changed.checked) for (const input of this.inputTargets) if (item.contains(input)) empty(input)
    } else if (this.inputTargets.includes(changed) && hasAnswer(changed)) {
      for (const radio of radios) radio.checked = false
    }
  }

  #advance() {
    const item = this.#active
    if (!this.#isLast(item)) {
      const items = this.#enabled
      this.#open(items[items.indexOf(item) + 1])
      return
    }

    this.#render()
    const button = this.submitTargets.find((el) => !el.closest("[hidden]"))
    if (button?.disabled || button?.getAttribute("aria-disabled") === "true") return

    this.element.requestSubmit(button)
  }

  #open(item, { focus = true } = {}) {
    const changed = item !== this.#active
    this.itemValue = nameOf(item)
    this.#render()
    if (focus) item.focus()
    if (!changed) return

    this.dispatch("change", { detail: { item: this.itemValue, current: this.#index + 1, count: this.#enabled.length, source: changeSource() } })
  }

  // The control that stops the question, or its first control.
  #focusAnswer(item) {
    const answers = this.#answersOf(item)
    const control = answers.find((el) => hasAnswer(el) && isInvalid(el)) ?? answers.find(isInvalid) ?? answers.find((el) => el.type !== "hidden")
    focusControl(control ?? item)
  }

  // Whether the question is valid. The state keeps the result, for the errors.
  #check(item) {
    const state = this.#stateOf(item)
    state.invalid = !state.skipped && (this.#isMissing(item) || this.#answersOf(item).some(isInvalid))

    return !state.invalid
  }

  #isMissing(item) {
    return isRequired(item) && !this.#answersOf(item).some(hasAnswer)
  }

  #statusOf(item) {
    if (this.#stateOf(item).skipped) return "skipped"

    return this.#answersOf(item).some(hasAnswer) ? "answered" : "unanswered"
  }

  #render() {
    const items = this.#enabled
    const active = items.find((item) => nameOf(item) === this.itemValue) ?? items[Math.min(this.#index, items.length - 1)] ?? null
    const index = items.indexOf(active)
    const focused = document.activeElement
    this.#index = Math.max(0, index)
    if (active) this.itemValue = nameOf(active)
    this.rendered = this.itemValue

    this.element.noValidate = true
    setAttribute(this.element, "data-current", index + 1)
    setAttribute(this.element, "data-count", items.length)

    for (const item of this.itemTargets) this.#renderItem(item, item === active)
    this.#renderButtons(active, index, items.length)
    this.#renderProgress(index + 1, items.length)

    // The part with the focus is hidden now, for example a question that a render disabled.
    if (active && this.element.contains(focused) && focused.closest("[hidden]")) active.focus()
  }

  #renderItem(item, active) {
    const state = this.#stateOf(item)
    const server = isServerInvalid(state)
    const invalid = state.invalid || server

    item.hidden = !active
    item.toggleAttribute("data-active", active)
    item.toggleAttribute("data-invalid", invalid)
    item.setAttribute("data-status", this.#statusOf(item))
    if (!item.hasAttribute("tabindex")) item.tabIndex = -1

    const errors = this.errorTargets.filter((el) => item.contains(el))
    const ofServer = errors.filter((el) => el.id && item.querySelector(`[aria-describedby~="${CSS.escape(el.id)}"]`))
    for (const error of errors) {
      const shown = ofServer.includes(error) ? server : state.invalid || (server && ofServer.length === 0)
      if (shown) this.#write(error, item)
      if (error.hidden === shown) error.hidden = !shown
    }

    // A `<legend>` names its fieldset only as its first child.
    const title = this.titleTargets.find((el) => item.contains(el))
    describe(item, "aria-labelledby", "ariaLabelledByElements", title && !(title.localName === "legend" && title.parentElement === item) ? [title] : [])
    describe(item, "aria-describedby", "ariaDescribedByElements", [...this.descriptionTargets.filter((el) => item.contains(el)), ...errors.filter((el) => !el.hidden)])

    this.#renderChoices(item)
  }

  #renderChoices(item) {
    // A screen reader reads `required` on a control, not on a fieldset. With radios and a text, no
    // control is required alone.
    const answers = this.#answersOf(item)
    const single = answers.length === 1 || answers.every((el) => el.type === "radio")
    for (const control of this.#ownControls(item)) {
      if (isRequired(item) && single && !control.required) {
        control.required = true
        this.#required.add(control)
      } else if (!(isRequired(item) && single) && this.#required.delete(control)) {
        control.required = false
      }
    }

    const keys = KEYS[this.shortcutsValue] ?? []
    const enabled = this.#choicesOf(item)
    for (const choice of this.choiceTargets.filter((el) => item.contains(el))) {
      const key = keys[enabled.indexOf(choice)] ?? null
      if (key !== null) setAttribute(choice, "aria-keyshortcuts", key)
      else choice.removeAttribute("aria-keyshortcuts")

      const label = choice.closest("label")
      for (const el of this.shortcutTargets.filter((shortcut) => label?.contains(shortcut))) {
        setText(el, key ?? "")
        el.hidden = key === null
      }
    }
  }

  #renderButtons(active, index, count) {
    const isLast = index >= count - 1
    const hidden = { previous: index <= 0, skip: !active || isRequired(active), next: isLast, submit: !isLast }
    const status = active ? this.#statusOf(active) : "unanswered"

    for (const name of BUTTONS) {
      for (const button of this[`${name}Targets`]) {
        button.hidden = hidden[name]
        setAttribute(button, "data-status", status)
      }
    }
  }

  #renderProgress(current, count) {
    for (const el of this.currentTargets) setText(el, String(current))
    for (const el of this.countTargets) setText(el, String(count))

    for (const el of this.progressTargets) {
      el.style.setProperty("--questionnaire-current", current)
      el.style.setProperty("--questionnaire-count", count)
      if (el.getAttribute("role") !== "progressbar") continue

      setAttribute(el, "aria-valuemin", Math.min(1, count))
      setAttribute(el, "aria-valuemax", count)
      setAttribute(el, "aria-valuenow", current)

      const text = el.textContent.replace(/\s+/g, " ").trim()
      if (text) setAttribute(el, "aria-valuetext", text)
      else el.removeAttribute("aria-valuetext")
    }
  }

  // An error with no text gets the message of the browser, in the language of the browser.
  #write(error, item) {
    const text = error.textContent.trim()
    if (text !== "" && text !== this.#messages.get(error)) return

    const answers = this.#answersOf(item)
    const invalid = answers.find((el) => hasAnswer(el) && isInvalid(el)) ?? answers.find(isInvalid)
    const message = (invalid && (customValidityOf(invalid)?.message ?? invalid.validationMessage)) || missingMessage(answers[0])
    this.#messages.set(error, message)
    setText(error, message)
  }

  // One render for all the parts of a morph that connect.
  #later() {
    if (this.#pending || this.rendered === undefined) return

    this.#pending = true
    queueMicrotask(() => {
      this.#pending = false
      if (this.listening) this.#render()
    })
  }

  #owns(el, name) {
    if (el === this.element) return ROOT_ATTRIBUTES.has(name)
    if (this.itemTargets.includes(el)) return ITEM_ATTRIBUTES.has(name)
    if (this.errorTargets.includes(el) || this.shortcutTargets.includes(el)) return name === "hidden"
    if (this.progressTargets.includes(el)) return PROGRESS_ATTRIBUTES.has(name)
    if (this.#buttons.includes(el)) return BUTTON_ATTRIBUTES.has(name)
    if (CONTROL_ATTRIBUTES.has(name)) return name === "required" ? this.#required.has(el) : this.choiceTargets.includes(el)

    // The answers with no `phem:bind` belong to the user: an event of the page does not empty them.
    if (!VALUE_ATTRIBUTES.has(name) || !this.#itemOf(el)) return false

    return !(el.closest("select") ?? el).hasAttribute("data-phem-bind")
  }

  #isSubmit(event) {
    const handler = this.element.getAttribute("data-phem-on-submit")

    return event.target === this.element && handler !== null && event.detail?.handler === handler
  }

  #isLast(item) {
    return this.#enabled.at(-1) === item
  }

  #stateOf(item) {
    const name = nameOf(item)
    if (!this.#states.has(name)) this.#states.set(name, { skipped: false, invalid: false, server: false, editedAt: 0 })

    return this.#states.get(name)
  }

  #itemOf(el) {
    return this.itemTargets.find((item) => item.contains(el))
  }

  // The choices of a question that the user can take.
  #choicesOf(item) {
    return this.choiceTargets.filter((el) => item.contains(el) && !this.#isDisabled(el))
  }

  // The enabled form controls of a question.
  #answersOf(item) {
    return [...item.elements].filter((el) => !el.matches(NO_ANSWERS) && !this.#isDisabled(el))
  }

  // The values of the controls of a question, to compare.
  #snapshot(item) {
    return JSON.stringify(this.#answersOf(item).map((el) => {
      if (el.type === "radio" || el.type === "checkbox") return el.checked

      return el instanceof HTMLSelectElement ? [...el.selectedOptions].map((option) => option.value) : el.value
    }))
  }

  // The submit event disables the controls until the server answers: they still have their answers.
  #isDisabled(control) {
    return control.matches(":disabled") && !this.#locked.has(control)
  }

  // The choices and the text fields of the parts, in the order of the page.
  #ownControls(item) {
    return this.#answersOf(item).filter((el) => this.choiceTargets.includes(el) || this.inputTargets.includes(el))
  }

  get #buttons() {
    return BUTTONS.flatMap((name) => this[`${name}Targets`])
  }

  get #enabled() {
    return this.itemTargets.filter((item) => !item.matches(":disabled"))
  }

  get #active() {
    return this.#enabled.find((item) => nameOf(item) === this.itemValue) ?? null
  }

  get #serverInvalid() {
    return this.#enabled.find((item) => isServerInvalid(this.#stateOf(item)))
  }

  get #rtl() {
    return getComputedStyle(this.element).direction === "rtl"
  }
}

const nameOf = (item) => item.getAttribute("name") ?? ""

const isRequired = (item) => item.hasAttribute("data-phem-questionnaire-required")

// The server gives an error until the user changes the answer.
const isServerInvalid = (state) => state.server && state.editedAt === 0

const hasServerError = (item) => item.hasAttribute("data-phem-questionnaire-invalid") || item.querySelector('[aria-invalid="true"]') !== null

function hasAnswer(control) {
  return isFilled(control) && (!takesText(control) || control.value.trim() !== "")
}

// Empties a native control, with the events of a change by the user. A control that always has a value (a
// range, a select with no empty option) and the hidden input of a widget keep their value.
function empty(control) {
  const isChoice = control.type === "radio" || control.type === "checkbox"
  if (control.type === "hidden" || (isChoice ? !control.checked : control.value === "")) return

  if (isChoice) {
    control.checked = false
  } else if (control instanceof HTMLSelectElement) {
    if (![...control.options].some((option) => option.value === "")) return
    control.value = ""
  } else {
    control.value = ""
  }

  control.dispatchEvent(new Event("input", { bubbles: true }))
  control.dispatchEvent(new Event("change", { bubbles: true }))
}

// The message of the browser for a required control with no value.
function missingMessage(control) {
  const probe = document.createElement("input")
  probe.type = control && !takesText(control) ? "radio" : "text"
  probe.name = "answer"
  probe.required = true

  return probe.validationMessage || "Choose an answer."
}

// Links a question to its parts with element references. A link of the server render stays.
function describe(el, attribute, property, parts) {
  if (el.getAttribute(attribute) || !(property in el)) return

  const linked = el[property] ?? []
  if (linked.length === parts.length && parts.every((part, i) => linked[i] === part)) return

  el[property] = parts.length > 0 ? parts : null
}

function setAttribute(el, name, value) {
  if (el.getAttribute(name) !== String(value)) el.setAttribute(name, value)
}

function setText(el, text) {
  if (el.textContent !== text) el.textContent = text
}
