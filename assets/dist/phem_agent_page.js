import { accessibleName } from "./phem_accname.js"
import { agentMembers } from "./phem_agent_members.js"

// The components of a page that the agent bridge lists (see phem_agent.js), in the order of the
// page:
//
// - the controllers that joined the bridge (see phem_agent_members.js);
// - the native fields that no controller holds: `<input>`, `<textarea>`, `<select>`;
// - the buttons that no controller holds: `<button>`, `role="button"`, `<input type="submit">`,
//   and the elements with a `data-phem-on-click` handler.
//
// A component is `{ el, kind, label, state, actions, disabled, items, closed, itemActions,
// secret, confirm }`. The bridge skips what a person can't see: a component in a `hidden`
// element, a closed `<details>` or `<dialog>`, a closed popover, `display: none`,
// `aria-hidden="true"`, and a `data-agent-hidden` region. A component in an `inert` region, or
// outside an open modal dialog, is disabled. A component with `aria-invalid="true"` (`phem:bind`,
// `phem-field`) gets `invalid` and its `error` in its state.

// The native fields and buttons.
const NATIVE = "input, textarea, select, button, [role=button], [data-phem-on-click]"

// The input types that take a text.
const TEXT_TYPES = new Set(["text", "search", "email", "url", "tel", "password", "number", "date", "datetime-local", "month", "week", "time", "color"])

// The components of `root`, visible to a person, in the order of the page.
export function readComponents(root = document) {
  const members = []
  for (const controller of agentMembers()) {
    const el = controller.element
    if (!el.isConnected || !root.contains(el)) continue

    const agent = controller.agent
    if (agent) members.push({ el, ...agent })
  }

  // A controller in an element of another controller belongs to it (a checkbox in a checkbox
  // group), unless that one holds other components.
  const own = members.filter((member) => !members.some((other) => other !== member && ownedBy(member.el, other)))

  const natives = []
  for (const el of root.querySelectorAll(NATIVE)) {
    if (own.some((member) => member.el === el || ownedBy(el, member))) continue

    const agent = nativeAgent(el)
    if (agent) natives.push({ el, ...agent })
  }

  const components = [...own, ...natives].map(complete).filter((component) => component.visible && !component.el.closest("[data-agent-hidden]"))

  return components.sort((a, b) => (a.el.compareDocumentPosition(b.el) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1))
}

// Whether `el` belongs to the component `member`.
function ownedBy(el, member) {
  if (!member.contains) return member.el !== el && member.el.contains(el)

  return (member.parts ?? []).some((part) => part === el || part.contains(el))
}

// The values that the description of a controller can leave out.
function complete(component) {
  const element = component.element ?? component.el
  const label = accessibleName(element) || (component.name ?? "") || (element === component.el ? "" : accessibleName(component.el))
  const blocked = isBlocked(element)

  return {
    ...component,
    element,
    label,
    state: { ...validity(element), ...component.state },
    actions: component.actions ?? {},
    disabled: Boolean(component.disabled) || blocked,
    visible: component.visible ?? isShown(element),
    items: component.items ?? null,
    closed: Boolean(component.closed),
    itemActions: component.itemActions ?? ["setValue"],
    secret: Boolean(component.secret) || element.closest("[data-agent-secret]") !== null || component.el.closest("[data-agent-secret]") !== null,
    confirm: confirmsOf(component.el, element),
  }
}

// The sentences of the `data-agent-confirm` marks around the component.
function confirmsOf(...elements) {
  const sentences = []
  for (const el of elements) {
    for (let node = el.closest("[data-agent-confirm]"); node; node = node.parentElement?.closest("[data-agent-confirm]")) {
      const sentence = node.getAttribute("data-agent-confirm").trim()
      if (sentence !== "" && !sentences.includes(sentence)) sentences.push(sentence)
    }
  }

  return sentences.length > 0 ? sentences.join("; ") : null
}

// Whether a person can see `el`: no hidden ancestor.
export function isShown(el) {
  if (!el.isConnected) return false

  let child = null
  for (let node = el; node; child = node, node = node.parentElement) {
    if (node.hidden || node.getAttribute("aria-hidden") === "true") return false
    if (node.localName === "details" && !node.open && child?.localName !== "summary") return false
    if (node.localName === "dialog" && !node.open) return false
    if (node.hasAttribute("popover") && !popoverOpen(node)) return false
    if (node.ownerDocument.defaultView.getComputedStyle(node).display === "none") return false
  }

  return true
}

function popoverOpen(el) {
  try {
    return el.matches(":popover-open")
  } catch {
    // A browser with no popovers: the controllers show it with `hidden`.
    return true
  }
}

// Whether a person can't use `el`: it is in an `inert` region, or outside an open modal dialog.
function isBlocked(el) {
  if (el.closest("[inert]")) return true

  let modal = null
  try {
    modal = el.ownerDocument.querySelector("dialog:modal")
  } catch {
    modal = null
  }

  return modal !== null && !modal.contains(el)
}

// The description of a native field or button, or null.
function nativeAgent(el) {
  const tag = el.localName
  if (el.getAttribute("aria-hidden") === "true") return null

  if (tag === "input") return inputAgent(el)
  if (tag === "textarea") return textAgent(el, "textarea")
  if (tag === "select") return selectAgent(el)

  return buttonAgent(el)
}

function inputAgent(el) {
  const type = el.type
  if (type === "hidden" || type === "file" || type === "image") return null

  if (type === "checkbox" || type === "radio") {
    return {
      kind: type,
      state: { checked: el.checked },
      disabled: el.disabled,
      actions: {
        setChecked: (checked) => {
          if (typeof checked !== "boolean") throw new Error(`setChecked takes true or false, not ${JSON.stringify(checked)}.`)
          if (type === "radio" && !checked) throw new Error("A radio can't be unchecked: check another radio of its group.")

          if (el.checked !== checked) {
            el.checked = checked
            fire(el)
          }
        },
      },
    }
  }

  if (type === "submit" || type === "reset" || type === "button") return buttonAgent(el)
  if (type === "range") return rangeAgent(el)
  if (!TEXT_TYPES.has(type)) return null

  return {
    ...textAgent(el, "input"),
    secret: type === "password" || el.autocomplete === "one-time-code",
  }
}

function textAgent(el, kind) {
  const set = (value) => {
    if (typeof value !== "string" && typeof value !== "number") throw new Error(`setValue takes a text, not ${JSON.stringify(value)}.`)

    el.value = String(value)
    fire(el)
  }

  return {
    kind,
    state: { value: el.value },
    disabled: el.disabled || el.readOnly,
    actions: { setValue: set, clear: () => set("") },
  }
}

function rangeAgent(el) {
  return {
    kind: "slider",
    state: { value: Number(el.value) },
    disabled: el.disabled,
    actions: {
      setValue: (value) => {
        if (typeof value !== "number" || Number.isNaN(value)) throw new Error(`setValue takes a number, not ${JSON.stringify(value)}.`)

        el.value = String(value)
        fire(el)
      },
    },
  }
}

function selectAgent(el) {
  const options = () => [...el.options].filter((option) => !option.hidden)

  return {
    kind: "select",
    state: { value: el.multiple ? options().filter((option) => option.selected).map((option) => option.value) : el.value },
    disabled: el.disabled,
    items: () => options().map((option) => ({ value: option.value, label: option.label, disabled: option.disabled })),
    closed: true,
    actions: {
      setValue: (value) => {
        const values = el.multiple ? [value].flat() : [value]
        for (const option of options()) option.selected = values.includes(option.value)
        fire(el)
      },
    },
  }
}

function buttonAgent(el) {
  const tag = el.localName
  const native = tag === "button" || tag === "input"
  if (!native && el.getAttribute("role") !== "button" && !el.hasAttribute("data-phem-on-click")) return null

  return {
    kind: "button",
    state: {},
    disabled: el.disabled === true || el.getAttribute("aria-disabled") === "true",
    actions: { press: () => el.click() },
  }
}

// The error of a field or a control, when it is invalid (`aria-invalid="true"`): the text of its
// `aria-errormessage`, else of the shown `error` targets of `phem-field` in its
// `aria-describedby`, else the message of the browser.
function validity(el) {
  if (el.getAttribute("aria-invalid") !== "true") return {}

  const messages = (name) => {
    const ids = el.getAttribute(name)?.trim()

    return ids ? ids.split(/\s+/).map((id) => el.ownerDocument.getElementById(id)).filter(Boolean) : []
  }
  let elements = messages("aria-errormessage")
  if (elements.length === 0) elements = messages("aria-describedby").filter((message) => message.matches("[data-phem-field-target~='error']") && isShown(message))
  const error = elements.map((message) => message.textContent.trim()).join(" ") || (el.validationMessage ?? "")

  return { invalid: true, ...(error ? { error } : {}) }
}

// The events of a change of a field by a person: `phem:bind`, the handlers and the controllers see
// it.
function fire(el) {
  el.dispatchEvent(new Event("input", { bubbles: true }))
  el.dispatchEvent(new Event("change", { bubbles: true }))
}
