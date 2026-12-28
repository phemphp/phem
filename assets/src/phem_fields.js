// The value of a form field, from all of its elements: a group of checkboxes or of radio buttons
// has more than one. The `phem` controller sends it for a bound field (`phem:bind`), and
// `phem-depends` reads it to show its panels.
//
// - a checkbox: `true` or `false`, or with `list` the checked values of the group;
// - a group of radio buttons: the value of the checked button, or `null`;
// - a `<select multiple>`: the selected values;
// - another field: its value.
//
// A bound group of checkboxes (`data-phem-bind-list`) is a list, also with one checkbox.
export function fieldsValue(fields, { list = fields[0]?.hasAttribute("data-phem-bind-list") ?? false } = {}) {
  const [first] = fields
  if (first instanceof HTMLInputElement && first.type === "checkbox") return list ? fields.filter((f) => f.checked).map((f) => f.value) : first.checked
  if (first instanceof HTMLInputElement && first.type === "radio") return fields.find((f) => f.checked)?.value ?? null
  if (first instanceof HTMLSelectElement && first.multiple) return [...first.selectedOptions].map((o) => o.value)

  return textValue(first)
}

// Gives a list of values to a `<select multiple>`, in their order: the field of a custom control
// that binds a list (`phem:bind`), such as the chosen values of a combobox or the values of a range
// slider. The options of the server render stay, so the field is dirty only when the values are
// not the values of the server: an option of the server whose value is in the list is selected
// (each option gives one value), the others lose their selection, and a value with no such option
// gets a new option. An option that the browser made and that has no value leaves. The options go
// in the order of the values, and an option of the server that lost its selection keeps its place
// between the other ones: when the field gets the values of the server again (`phem:reset`), they
// have their order. Returns true when the value of the field changed.
export function setListValue(select, values) {
  const before = fieldsValue([select])
  const server = [...select.options].filter((option) => option.defaultSelected)
  const free = [...server]

  const order = []
  for (const value of values.map(String)) {
    const at = free.findIndex((option) => option.value === value)
    const option = at >= 0 ? free.splice(at, 1)[0] : new Option(value, value, false, true)
    option.selected = true
    order.push(option)
  }

  for (const option of [...select.options]) if (!option.defaultSelected && !order.includes(option)) option.remove()

  const options = [...order]
  for (const option of free.reverse()) {
    option.selected = false

    // The next option of the server is already in its place.
    const next = options.indexOf(server[server.indexOf(option) + 1])
    options.splice(next < 0 ? options.length : next, 0, option)
  }

  if (options.some((option, i) => select.options[i] !== option)) select.append(...options)

  const after = fieldsValue([select])

  return before.length !== after.length || before.some((value, i) => value !== after[i])
}

// The value of a text field. A controller can show a text that is not the value of the user, and
// give the value of the user in `phemValue` (the inline completion of `phem-combobox`).
export function textValue(field) {
  return typeof field.phemValue === "string" ? field.phemValue : field.value
}

// The input types that do not take text.
const NO_TEXT_INPUTS = new Set(["button", "checkbox", "color", "file", "hidden", "image", "radio", "range", "reset", "submit"])

// Whether the user types text in an element: a text field, a textarea or an editable element.
export function takesText(el) {
  if (!(el instanceof Element)) return false
  if (el.isContentEditable || el.getAttribute("contenteditable") === "true" || el.getAttribute("contenteditable") === "" || el instanceof HTMLTextAreaElement) return true

  return el instanceof HTMLInputElement && !NO_TEXT_INPUTS.has(el.type)
}
