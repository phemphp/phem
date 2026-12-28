// What the morph of an answer or of a push keeps in the page: the values that the user changed, the
// components that the server did not render again, the items of a feed, and the elements and the
// attributes that belong to the client.
//
// They are rules for the morph of an event: the morph of a visit that keeps the layout sets the
// page of the server (see phem_persist.js), but for a `data-phem-ignore` element.

import { fieldValue, groupOf, sameValue } from "./phem_bound_fields.js"
import { TOUCHED, isTextLike } from "./phem_form_data.js"
import { layoutMorphing } from "./phem_persist.js"

export class MorphRules {
  #root
  #fields
  #pushing
  // The values of all the bound fields when the request of the event that the morph renders now
  // left
  #sentBound = null
  // The values of the fields of the forms with no `phem:bind` when the request of the event that
  // the morph renders now left: {submit, values: field => value} (see #keepFormField())
  #sentForm = null
  // The fields that the user changed after the request left, while a morph runs (see
  // #editedFields())
  #edited = null
  // The fields whose value the morph keeps (see #keepValue())
  #keptValues = new WeakSet()

  // `fields` is the BoundFields of the root, and `pushing()` tells whether Turbo renders a push.
  constructor(root, fields, pushing) {
    this.#root = root
    this.#fields = fields
    this.#pushing = pushing
  }

  start(signal) {
    this.end()
    this.#edited = null
    this.#keptValues = new WeakSet()

    for (const rule of [this.#findEdited, this.#keepValue, this.#keepElement, this.#keepFeed]) {
      this.#root.addEventListener("turbo:before-morph-element", rule.bind(this), { signal })
    }

    for (const rule of [this.#keepEdited, this.#keepClient]) {
      this.#root.addEventListener("turbo:before-morph-attribute", rule.bind(this), { signal })
    }
  }

  // Before the morph of an answer: the values of the bound fields (`bound`, see BoundFields) and of
  // the other fields (`values`) when its request left. `submit` tells that the event was a submit.
  begin(bound, values, submit) {
    this.#sentBound = Object.fromEntries(Object.entries(bound).map(([key, { value }]) => [key, value]))
    this.#sentForm = { submit, values }
  }

  // After the morph of the answer.
  end() {
    this.#sentBound = null
    this.#sentForm = null
  }

  // The morph sets a field in steps: the options of a `<select>`, or the radio buttons of a group,
  // one after the other. In the middle, the value of the field is not the old one and not the new
  // one: read all the fields before the first change of the morph.
  #findEdited() {
    if (this.#edited || layoutMorphing()) return

    const edited = this.#editedFields()
    this.#edited = edited
    queueMicrotask(() => {
      this.#edited = null
      this.#keepSent(edited)
    })
  }

  // The morph sets the value of each field of the server render. Keep a bound field that the user
  // changed after the request left: its value is not the value that it had then. A pushed morph
  // runs with no event: it keeps a bound field that the user changed.
  #keepEdited(event) {
    if (layoutMorphing()) return

    const field = event.target instanceof HTMLOptionElement ? event.target.closest("select") : event.target
    const key = field?.getAttribute?.("data-phem-bind")
    if (!key) {
      this.#keepFormField(event, field)
      return
    }

    if (!["value", "checked", "selected"].includes(event.detail.attributeName) || !this.#root.contains(field)) return
    if (this.#edited?.keys.has(key)) event.preventDefault()
  }

  // Finds the fields whose value the morph keeps (see #keepFormField()). The server marks them as
  // touched, so they belong to a Symfony form with live validation: the focused text field (not
  // after a submit: the server can give a new form), and a password field that the server renders
  // with no value (a PasswordType), also when `phem-reveal` shows it as a text field. The other
  // fields, for example a controlled input (`value={{ name }}`), get the value of the server render.
  #keepValue(event) {
    if (layoutMorphing()) return

    const t = event.target
    const next = event.detail.newElement
    if (!(t instanceof HTMLInputElement || t instanceof HTMLTextAreaElement)) return

    const touched = this.#sentForm !== null && next?.localName === t.localName && next.hasAttribute(TOUCHED)
    const focused = touched && !this.#sentForm.submit && t === document.activeElement && isTextLike(t)
    const password = touched && next.type === "password" && t.value !== "" && !next.hasAttribute("value")
    if (focused || password) this.#keptValues.add(t)
    else this.#keptValues.delete(t)
  }

  // The server did not render a component again (its placeholder, see keptElements() in
  // phem_morph_ids.js): keep its element and its content as they are. The same for a
  // `data-phem-ignore` element that the server renders again, because JS owns it. The morph removes
  // it when the server render does not have it.
  // In the morph of a visit (see phem_persist.js), only an element with the same id: the new page
  // can have another JS-owned element at the same place.
  #keepElement(event) {
    const next = event.detail.newElement
    const ignored = next?.hasAttribute?.("data-phem-ignore") && event.target.hasAttribute("data-phem-ignore")
    if (layoutMorphing()) {
      if (ignored && next.id && next.id === event.target.id) event.preventDefault()
      return
    }

    if (ignored || next?.hasAttribute?.("data-phem-keep")) event.preventDefault()
  }

  // The children of a feed element are the items that the browser keeps (see Phem\Feed): the server
  // renders the element with no items, and gives the changes of the items in their own streams. The
  // morph of the same feed element keeps its children. A feed element with another id is a new feed
  // (a component with another key): the morph replaces its children.
  #keepFeed(event) {
    if (layoutMorphing()) return

    const t = event.target
    const next = event.detail.newElement
    if (next?.hasAttribute?.("data-phem-feed")) t._phemSameFeed = t.id === next.id
    else if (!next && t.parentElement?.hasAttribute?.("data-phem-feed") && t.parentElement._phemSameFeed) event.preventDefault()
  }

  // The attributes in the `data-phem-client` list of an element belong to the client (a Stimulus
  // controller): the morph does not change them. The `url` value of the root belongs to the client
  // too (see phem_modal_route.js).
  #keepClient(event) {
    const name = event.detail.attributeName
    const names = event.target.getAttribute?.("data-phem-client")
    if (names && names.split(/\s+/).includes(name)) event.preventDefault()
    else if (event.target === this.#root && name === "data-phem-url-value") event.preventDefault()
  }

  // The morph of a field of a form with no `phem:bind` (a Symfony form): the value stays in the
  // page. The morph keeps the value that the user changed after the request left, and the values
  // of #keepValue(). A field that keeps its value keeps its touched mark.
  #keepFormField(event, field) {
    if (!this.#sentForm || !field?.name || !field.form || !this.#root.contains(field)) return

    const { attributeName, mutationType } = event.detail
    const changed = this.#edited?.fields.has(field) ?? false
    if (attributeName === TOUCHED) {
      if (mutationType === "remove" && changed) event.preventDefault()
      return
    }

    if (!["value", "checked", "selected"].includes(attributeName)) return

    if (changed || this.#keptValues.has(field)) event.preventDefault()
  }

  // The fields that the user changed after the request left: the keys of the bound fields, and the
  // fields of the forms with no `phem:bind`. A pushed morph has no request: the bound fields that
  // the user changed.
  #editedFields() {
    const keys = new Set()
    const fields = new Set()

    if (this.#sentBound || this.#pushing()) {
      for (const [key, { value, dirty }] of Object.entries(this.#fields.values())) {
        if (this.#sentBound ? key in this.#sentBound && !sameValue(value, this.#sentBound[key]) : dirty) keys.add(key)
      }
    }

    for (const [field, value] of this.#sentForm?.values ?? []) {
      if (!sameValue(fieldValue(field), value)) for (const each of groupOf(field)) fields.add(each)
    }

    return { keys, fields }
  }

  // After a morph: the next stream of the answer compares a field with the value that this morph
  // gave it. A field that the user changed keeps the value that it had when the request left.
  #keepSent({ keys, fields }) {
    if (!this.#sentBound || !this.#sentForm) return

    for (const [key, { value }] of Object.entries(this.#fields.values())) if (key in this.#sentBound && !keys.has(key)) this.#sentBound[key] = value
    for (const field of this.#sentForm.values.keys()) if (!fields.has(field)) this.#sentForm.values.set(field, fieldValue(field))
  }
}
