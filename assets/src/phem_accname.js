// The accessible name of an element: the name that a screen reader reads, and that the agent
// bridge gives a component (see phem_agent.js). It follows the common steps of the "Accessible
// Name and Description Computation" spec:
//
// 1. `aria-labelledby`: the text of the elements it names (also hidden ones), or the elements of
//    `ariaLabelledByElements`.
// 2. `aria-label`.
// 3. The `<label>` elements of a native control (`labels`), the `<legend>` of a `<fieldset>`, the
//    `<caption>` of a `<table>`, the `alt` of an image.
// 4. The text of the element, for a role that takes its name from its content: a button, a link,
//    a tab, an option, a menu item, a radio, a checkbox, a switch, a heading…
// 5. `title`, then `placeholder`.
//
//     accessibleName(document.querySelector("button")) // "Save"
//
// The text skips the elements with `aria-hidden="true"`, `hidden`, a `<script>`, a `<style>`, a
// `<template>`, and the elements in a `data-agent-hidden` region. A control inside a label (the
// checkbox of `<label><input type="checkbox"> Remember me</label>`) gives no text.

// The roles that take their name from their content.
const CONTENT_ROLES = new Set([
  "button", "cell", "checkbox", "columnheader", "gridcell", "heading", "link", "menuitem", "menuitemcheckbox",
  "menuitemradio", "option", "radio", "row", "rowheader", "switch", "tab", "tooltip", "treeitem",
])

// The native elements that take their name from their content, with no role.
const CONTENT_TAGS = new Set(["button", "a", "summary", "h1", "h2", "h3", "h4", "h5", "h6", "td", "th", "option", "legend", "label"])

// The elements that give no text.
const SKIPPED_TAGS = new Set(["script", "style", "template", "noscript"])

// The native controls of a label: their text is not in the name of the label.
const CONTROL_TAGS = new Set(["input", "select", "textarea"])

// The name of `el`, with no spaces at its ends. An element with no name gives "".
export function accessibleName(el) {
  return collapse(nameOf(el, new Set()))
}

function nameOf(el, seen) {
  if (seen.has(el)) return ""
  seen.add(el)

  const labelledBy = labelledByElements(el)
  if (labelledBy.length > 0) {
    const name = collapse(labelledBy.map((label) => textOf(label, seen, true)).join(" "))
    if (name !== "") return name
  }

  const label = el.getAttribute("aria-label")?.trim()
  if (label) return label

  const native = nativeName(el, seen)
  if (native !== "") return native

  if (takesNameFromContent(el)) {
    const text = collapse(textOf(el, seen, false))
    if (text !== "") return text
  }

  return el.getAttribute("title")?.trim() || el.getAttribute("placeholder")?.trim() || ""
}

// The elements of `aria-labelledby`: its ids, or the element references.
function labelledByElements(el) {
  const ids = el.getAttribute("aria-labelledby")?.trim()
  if (ids) return ids.split(/\s+/).map((id) => el.ownerDocument.getElementById(id)).filter(Boolean)

  return [...(el.ariaLabelledByElements ?? [])]
}

// The name of a native element: its labels, its legend, its caption, its alt.
function nativeName(el, seen) {
  const tag = el.localName
  if (CONTROL_TAGS.has(tag) || tag === "button" || tag === "meter" || tag === "progress" || tag === "output") {
    const labels = [...(el.labels ?? [])]
    if (labels.length > 0) return collapse(labels.map((label) => textOf(label, seen, false)).join(" "))
  }

  if (tag === "fieldset") return firstChildText(el, "legend", seen)
  if (tag === "table") return firstChildText(el, "caption", seen)
  if (tag === "img" || (tag === "input" && el.type === "image")) return el.getAttribute("alt")?.trim() ?? ""
  if (tag === "input" && (el.type === "submit" || el.type === "reset" || el.type === "button")) return el.value

  return ""
}

function firstChildText(el, tag, seen) {
  const child = [...el.children].find((child) => child.localName === tag)

  return child ? collapse(textOf(child, seen, false)) : ""
}

function takesNameFromContent(el) {
  const role = el.getAttribute("role")
  if (role) return CONTENT_ROLES.has(role)

  return CONTENT_TAGS.has(el.localName) && (el.localName !== "a" || el.hasAttribute("href"))
}

// The text of an element and of its children. `referenced`: an element of `aria-labelledby`
// gives its text also when it is hidden.
function textOf(node, seen, referenced) {
  if (node.nodeType === Node.TEXT_NODE) return node.data
  if (node.nodeType !== Node.ELEMENT_NODE) return ""

  if (SKIPPED_TAGS.has(node.localName) || node.closest("[data-agent-hidden]")) return ""
  if (!referenced && (node.hidden || node.getAttribute("aria-hidden") === "true")) return ""

  // A control in the text of a label gives nothing. An element with its own name (an image, an
  // element with `aria-label`) gives that name.
  if (CONTROL_TAGS.has(node.localName)) return ""
  if (node.localName === "img") return ` ${node.getAttribute("alt") ?? ""} `

  const label = node.getAttribute("aria-label")?.trim()
  if (label && !seen.has(node)) return ` ${label} `

  let text = ""
  for (const child of node.childNodes) text += child.nodeType === Node.ELEMENT_NODE && isBlock(child) ? ` ${textOf(child, seen, false)} ` : textOf(child, seen, false)

  return text
}

// A block element puts spaces around its text: "<div>One</div><div>Two</div>" is "One Two".
function isBlock(el) {
  return !["span", "b", "i", "em", "strong", "small", "code", "kbd", "mark", "abbr", "sub", "sup", "u", "s"].includes(el.localName)
}

function collapse(text) {
  return text.replace(/\s+/g, " ").trim()
}
