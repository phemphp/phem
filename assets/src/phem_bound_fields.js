// The fields of a root that the user edits: the bound fields (`phem:bind`), the fields of the other
// forms, and whether the user changed them.
//
//     const fields = new BoundFields(root)
//     fields.values()    // key => { value, dirty }
//     fields.markDirty() // the `phem-dirty` classes
//
// A field is dirty when its value is not the value of the server render.

import { FIBER } from "./phem_components.js"
import { fieldsValue, textValue } from "./phem_fields.js"
import { isFormFileInput } from "./phem_form_data.js"

// The option that a single <select> shows with no change: the default one, or the first one.
function defaultOption(select) {
  const options = [...select.options]
  return options.findLast((o) => o.defaultSelected) ?? options.find((o) => !o.disabled) ?? null
}

// The fields that can be dirty: the bound fields, and the file inputs of a form. The files go with
// the submit only, so a file input is dirty while it has files.
export const DIRTY_FIELDS = '[data-phem-bind], input[type="file"][name]'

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

// Whether the user changed a bound field: its value is not the value of the server render. A file
// input is dirty while it has files that a submit sends.
export function isDirty(field) {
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
export function resetField(field) {
  if (field instanceof HTMLInputElement && (field.type === "checkbox" || field.type === "radio")) field.checked = field.defaultChecked
  else if (field instanceof HTMLSelectElement && field.multiple) for (const o of field.options) o.selected = o.defaultSelected
  else if (field instanceof HTMLSelectElement) {
    const option = defaultOption(field)
    if (option) option.selected = true
  } else field.value = isHidden(field) ? (field.getAttribute(SERVER_VALUE) ?? field.value) : field.defaultValue

  if (isHidden(field)) editedHidden.delete(field)
}

// The value of a field of a form, to compare it with a later value.
export function fieldValue(field) {
  if (field instanceof HTMLInputElement && (field.type === "checkbox" || field.type === "radio")) return field.checked
  if (field instanceof HTMLSelectElement) return [...field.selectedOptions].map((o) => o.value)
  return field.value
}

// The radio buttons of the group of a field: a change of one changes the others. Another field is
// alone.
export function groupOf(field) {
  if (!(field instanceof HTMLInputElement) || field.type !== "radio") return [field]

  return [...(field.form?.elements ?? [field])].filter((each) => each.type === "radio" && each.name === field.name)
}

export function sameValue(a, b) {
  return JSON.stringify(a) === JSON.stringify(b)
}

// The values that the user changed (key => value), of the values() of BoundFields.
export function dirtyValues(values) {
  return Object.fromEntries(Object.entries(values).filter(([, { dirty }]) => dirty).map(([key, { value }]) => [key, value]))
}

export class BoundFields {
  #root

  constructor(root) {
    this.#root = root
  }

  // The bound fields of a key ("<fiber>.<property>"): a group of checkboxes or radio buttons has more than one.
  of(key) {
    return [...this.#root.querySelectorAll("[data-phem-bind]")].filter((f) => f.getAttribute("data-phem-bind") === key)
  }

  // The values of the bound fields: key => {value, dirty}, where dirty tells that the user changed it.
  values() {
    const keys = new Map()
    for (const field of this.#root.querySelectorAll("[data-phem-bind]")) {
      const key = field.getAttribute("data-phem-bind")
      keys.set(key, [...(keys.get(key) ?? []), field])
    }

    const values = {}
    for (const [key, fields] of keys) values[key] = { value: fieldsValue(fields), dirty: fields.some(isDirty) }

    return values
  }

  // The bound values that the user changed: key => value.
  dirtyValues() {
    return dirtyValues(this.values())
  }

  // The values of the fields of the forms with no `phem:bind`: field => value.
  formValues() {
    const values = new Map()
    for (const form of this.#root.querySelectorAll("form")) {
      for (const field of form.elements) if (field.name && !field.hasAttribute("data-phem-bind")) values.set(field, fieldValue(field))
    }

    return values
  }

  // The password inputs of the page: their form field names, and their bound keys.
  passwords() {
    const inputs = [...this.#root.querySelectorAll('input[type="password"]')]

    return {
      names: new Set(inputs.map((input) => input.name).filter(Boolean)),
      keys: new Set(inputs.map((input) => input.getAttribute("data-phem-bind")).filter(Boolean)),
    }
  }

  // Gives the `phem-dirty` class to each bound field that the user changed and to each file input
  // with files, and to each component, form, guard and root element with one. The server render
  // has no such class, so it runs after each morph.
  markDirty() {
    const fields = [...this.#root.querySelectorAll(DIRTY_FIELDS)]
    const dirty = fields.filter(isDirty)

    for (const field of fields) field.classList.toggle("phem-dirty", dirty.includes(field))
    for (const el of [this.#root, ...this.#root.querySelectorAll(`[${FIBER}], form, [data-phem-guard]`)]) {
      el.classList.toggle("phem-dirty", dirty.some((field) => el.contains(field)))
    }
  }

  // After the morph: a field that still has the value that the request sent, and not the value of
  // the server render, has a value that the server did not take. It gets the server value again.
  // Each field that changes dispatches `phem:reset`, so a controller that shows the value (for
  // example `phem-count`) shows it again.
  resetRejected(bound) {
    for (const [key, value] of Object.entries(bound)) {
      const fields = this.of(key)
      if (!fields.some(isDirty) || !sameValue(fieldsValue(fields), value)) continue

      fields.forEach(resetField)
      for (const field of fields) field.dispatchEvent(new CustomEvent("phem:reset", { bubbles: true }))
    }
  }
}
