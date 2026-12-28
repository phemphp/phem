// The ids that match the elements of a morph (see phem_page_streams.js). While the morph of a stream
// runs, each component, each element with a `key` and each bound field with no id has an id from its
// fiber id or its key, in the page and in the server render.

import { FIBER } from "./phem_components.js"
import { TEMPORARY_ID } from "./phem_ids.js"
import { keptRun } from "./phem_state.js"

// The start of the id that an element with a `key` or a fiber id gets while a morph runs (see
// keyIds() and componentIds()). The ARIA links of the controllers do not use it (phem_ids.js).
const KEY_ID = TEMPORARY_ID

// Gives each element with a `key` (`data-phem-key`) and no id in `root` an id from its key: the id
// of its closest ancestor with an id (or of `target`), its tag and its key. The parents come
// first, so the id of a nested item has the ids of its parents.
export function keyIds(root, target) {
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
export function bindIds(root) {
  const fields = new Map()
  for (const field of root.querySelectorAll("[data-phem-bind]:not([id])")) {
    const choice = field instanceof HTMLInputElement && (field.type === "checkbox" || field.type === "radio")
    const id = `${KEY_ID}bind:${field.getAttribute("data-phem-bind")}${choice ? `=${field.value}` : ""}`
    fields.set(id, fields.has(id) ? null : field)
  }

  for (const [id, field] of fields) if (field) field.id = id
}

export function dropKeyIds(root) {
  for (const el of root.querySelectorAll(`[id^="${KEY_ID}"]`)) el.removeAttribute("id")
}

// Gives each component with no id in `root` (and `root` itself) an id from its fiber id, so the
// morph matches it by id.
export function componentIds(root) {
  const selector = `[${FIBER}]:not([id])`
  const components = [...root.querySelectorAll(selector)]
  if (root.matches?.(selector)) components.push(root)

  for (const el of components) el.id = `${KEY_ID}${el.getAttribute(FIBER)}`
}

// Replaces the placeholder of each component that the server did not render again (a
// `<template data-phem-keep>`, valid in each parent, also in a `<table>` and a `<select>`) with
// an empty copy of its element in the page, with `data-phem-keep`: the morph matches the copy with
// the element by its id, and keeps the element as it is. A placeholder `<first>..<last>` is a run
// of components (see keptRun()). False when the state before the event does not have a run.
export function keptElements(content, page, state) {
  // The elements of the page by fiber id. One search for all the placeholders: a search for each
  // one reads a long list again for each of its rows. The first element of an id wins.
  let elements = null
  const elementOf = (id) => {
    elements ??= new Map([...page.querySelectorAll(`[${FIBER}]`)].reverse().map((el) => [el.getAttribute(FIBER), el]))
    return elements.get(id)
  }

  for (const placeholder of content.querySelectorAll("template[data-phem-keep]")) {
    const keep = placeholder.getAttribute("data-phem-keep")
    const ids = keep.includes("..") ? keptRun(state, ...keep.split("..")) : [keep]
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
