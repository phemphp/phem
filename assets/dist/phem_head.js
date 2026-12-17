// The `<Head>` tags of the page (see Phem\Rendering\HeadTags). Each `<Head>` renders a
// `<template data-phem-head="depth">` with its tags where it stands. A morph, a stream or a push
// changes these templates with the rest of the page, and syncHead() then puts the winning tags in
// `document.head`: the deepest tag wins, and with the same depth the last tag in the page wins.
// syncHead() changes only the tags with `data-phem-head`: the server puts them in the place of
// `{{ head() }}`.

// The attributes of a `<meta>` tag that make its key, in this order.
const META_KEYS = ["name", "property", "http-equiv"]

// The key of the duplicates of a tag, or null for a tag that has no key (a `<link>`).
export function headKey(el) {
  const tag = el.localName
  if (tag === "title") return "title"
  if (tag !== "meta") return null

  for (const attribute of META_KEYS) {
    const value = el.getAttribute(attribute)
    if (value !== null) return `meta:${attribute}:${value.toLowerCase()}`
  }

  return el.hasAttribute("charset") ? "meta:charset" : null
}

// The templates of the page that the browser shows. While a page is open in a modal route
// (phem_modal_route.js), the templates of the page under it do not count: only the templates of
// the `<head>` (the defaults of the document, such as its stylesheets) and of the modal. The modal
// keeps the `<head>` templates of the document of its page after them: with the same depth, they
// win. A modal that fades out after its close (data-phem-modal-closing) does not count, with or
// without an open modal: its page is gone.
function templates() {
  const all = [...document.querySelectorAll("template[data-phem-head]")].filter((template) => !template.closest("dialog[data-phem-modal-closing]"))
  const modal = document.querySelector("dialog[data-phem-modal-route]:not([data-phem-modal-closing])")
  if (!modal) return all

  return all.filter((template) => document.head.contains(template) || modal.contains(template))
}

// The winning tags of the templates of the page, by their key. A tag with no key is its own key:
// two `<link>` tags are duplicates only when they are the same.
function winners() {
  const tags = new Map()
  const depths = new Map()

  for (const template of templates()) {
    const depth = Number(template.getAttribute("data-phem-head"))

    for (const tag of template.content.children) {
      const copy = tag.cloneNode(true)
      copy.setAttribute("data-phem-head", "")
      const key = headKey(tag) ?? copy.outerHTML

      // The first tag of a key gives its place, and the deepest tag gives its HTML.
      if (!depths.has(key) || depth >= depths.get(key)) {
        tags.set(key, copy)
        depths.set(key, depth)
      }
    }
  }

  return tags
}

// Puts the winning tags of the page in `document.head`. A tag that did not change stays: a
// `<link rel="stylesheet">` does not load again. The templates stay: the `<Head>` of the document
// is in `<head>`, and its tags win again when the tags of the page go away.
export function syncHead() {
  const tags = winners()
  const current = [...document.head.querySelectorAll("[data-phem-head]:not(template)")]
  let last = current.at(-1) ?? null

  for (const el of current) {
    const key = headKey(el) ?? el.outerHTML
    const tag = tags.get(key)

    if (!tag) {
      if (el === last) last = el.previousElementSibling
      el.remove()
    } else if (tag.outerHTML !== el.outerHTML) {
      el.replaceWith(tag)
      if (el === last) last = tag
    }

    tags.delete(key)
  }

  // The new keys go after the tags of the server, or at the end of the <head>.
  for (const tag of tags.values()) {
    if (last?.isConnected) last.after(tag)
    else document.head.append(tag)

    last = tag
  }
}

// After each stream of Turbo: the morph of an event, a push and a refresh change the templates.
document.addEventListener("turbo:before-stream-render", (event) => {
  const render = event.detail.render
  event.detail.render = async (element) => {
    try {
      await render(element)
    } finally {
      syncHead()
    }
  }
})
