// The hot reload of `phemc watch` in debug mode (see docs/hot-reload.md). The root element of a
// page has `data-phem-hot-value` only when the watcher runs: `{ url, run, id, document }`. The
// watcher sends a message on its stream (Server-Sent Events) after each build, and after a change
// of a PHP file, a Twig template or an asset. Each root of the page then sends a hot refresh: the
// server renders the page again with its state and the new code, and the page morphs. The answer
// has the document around the root element when it changed (see applyDocument()).
//
// One tab of the origin holds the connection (a Web Lock), and tells the other tabs (a
// BroadcastChannel): a browser allows only 6 connections to a host over HTTP/1.1. When that tab
// closes, or stops trying to connect, another tab takes the lock and connects. A tab that joins
// asks the tab with the connection for the last message. A hidden tab refreshes when it becomes
// visible again, one time for all the messages since then.
//
// The messages: `hello` (each connection), `build` (`ok`, `errors`, `warnings`), `code` and
// `assets`. Each one has the `run` of the watcher and the `id` of the message.

import * as Turbo from "@hotwired/turbo"
import { dropPrefetched } from "./phem_prefetch.js"
import { syncHead } from "./phem_head.js"

const CHANNEL = "phem-hot"
// The tag that takes the place of the root element in the document of the server.
const PLACEHOLDER = "phem-root"
// The ms that the messages of one save wait for the next ones: one refresh for all of them.
const COALESCE = 50
// The ms that the stream tries to connect again after an error, before it stops.
const GIVE_UP = 60000
// The ms that the connection stays open with no root: a Turbo visit to another phem page keeps it.
const IDLE = 1000

// The roots of the document with a hot reload: their controllers.
const roots = new Set()
// The last message of the watcher that the document knows: `{ run, id }`.
let known = null
// The connection of the document: `{ url, close() }`.
let transport = null
let timer = null
let waiting = false
let idle = null

// The full load of the page: a test replaces it (jsdom cannot load a page).
export const page = { reload: () => window.location.reload() }

// Connects a root of the page. Returns its link: `{ applyDocument(html), close() }`.
export function connectHot(controller) {
  const { url, run, id } = controller.hotValue
  if (!known || known.run !== run || id > known.id) known = { run, id }

  roots.add(controller)
  clearTimeout(idle)
  if (transport?.url !== url) {
    transport?.close()
    transport = connect(url)
  }

  return {
    applyDocument: (html, previous) => applyDocument(html, controller.element, previous),
    close: () => leave(controller),
  }
}

// A root leaves the page. With no root left (a visit to a page with no hot reload), the
// connection closes, and another tab can take it.
function leave(controller) {
  roots.delete(controller)
  if (roots.size > 0) return

  clearTimeout(idle)
  idle = setTimeout(() => {
    if (roots.size > 0) return

    transport?.close()
    transport = null
  }, IDLE)
}

// For the tests: a new document.
export function resetHot() {
  transport?.close()
  transport = null
  known = null
  roots.clear()
  clearTimeout(timer)
  timer = null
  clearTimeout(idle)
  idle = null
  waiting = false
}

// Handles a message of the watcher.
function receive(message) {
  if (!message || typeof message.run !== "string" || typeof message.id !== "number") return

  const before = known
  known = { run: message.run, id: message.id }

  if (message.type === "hello") {
    // A build that the page did not get: before the connection, or while the watcher stopped.
    if (before && (before.run !== message.run || message.id > before.id)) schedule()
    return
  }

  if (message.type === "build" && !message.ok) {
    console.warn(`[phem] hot reload: the build failed: ${message.errors} error(s), ${message.warnings} warning(s): see the phemc output`)
    return
  }

  if (message.type === "build" || message.type === "code" || message.type === "assets") schedule()
}

function schedule() {
  clearTimeout(timer)
  timer = setTimeout(refresh, COALESCE)
}

function refresh() {
  timer = null
  if (document.visibilityState === "hidden") {
    if (!waiting) {
      waiting = true
      document.addEventListener("visibilitychange", whenVisible)
    }

    return
  }

  // The pages of the Turbo cache and the prefetched pages show the old code.
  Turbo.cache.clear()
  dropPrefetched()

  for (const root of roots) root.hotRefresh()
}

function whenVisible() {
  if (document.visibilityState === "hidden") return

  document.removeEventListener("visibilitychange", whenVisible)
  waiting = false
  refresh()
}

// The connection of the document: one EventSource for all the tabs of the origin when the browser
// has Web Locks and BroadcastChannel, else one for each tab.
function connect(url) {
  if (typeof BroadcastChannel !== "function" || !navigator.locks) {
    const source = openSource(url, receive, () => {})

    return { url, close: () => source.close() }
  }

  const channel = new BroadcastChannel(CHANNEL)
  const lock = new AbortController()
  let source = null
  let release = null
  // The last message of the watcher, in the tab with the connection.
  let last = null

  channel.addEventListener("message", (event) => {
    if (event.data?.url !== url) return

    // A tab that joins: the last message tells it whether it missed a build.
    if (event.data.ask) {
      if (source && last) channel.postMessage({ url, message: { type: "hello", run: last.run, id: last.id } })
      return
    }

    receive(event.data.message)
  })

  navigator.locks
    .request(`${CHANNEL} ${url}`, { signal: lock.signal }, () => {
      source = openSource(
        url,
        (message) => {
          last = message
          receive(message)
          channel.postMessage({ url, message })
        },
        // The connection stopped: another tab can take the lock (a page loads again).
        () => {
          source = null
          release?.()
        },
      )

      // The tab holds the lock until it closes the connection.
      return new Promise((resolve) => (release = resolve))
    })
    .catch(() => {})

  channel.postMessage({ url, ask: true })

  return {
    url,
    close() {
      lock.abort()
      source?.close()
      release?.()
      channel.close()
    },
  }
}

// The EventSource of the stream. The browser connects again after an error (`retry: 2000`), for
// GIVE_UP ms. A refused connection (a 404: the watcher has another token now) stops at once.
// `onStop` runs when the source stops.
function openSource(url, onMessage, onStop) {
  const source = new EventSource(url)
  let failing = null

  source.addEventListener("open", () => (failing = null))
  source.addEventListener("message", (event) => {
    try {
      onMessage(JSON.parse(event.data))
    } catch {}
  })
  source.addEventListener("error", () => {
    if (source.readyState === EventSource.CLOSED) {
      console.warn("[phem] hot reload: phemc watch is not at its address any more. Load the page once to connect again.")
      onStop()
      return
    }

    failing ??= Date.now()
    if (Date.now() - failing < GIVE_UP) return

    source.close()
    console.warn("[phem] hot reload: phemc watch does not answer: the page stopped trying. Load the page to connect again.")
    onStop()
  })

  return source
}

// Puts the document of the answer of a hot refresh in the page: the HTML of the page around the
// root element, with `<phem-root>` in its place (see Phem\HotReload\HotDocument). `previous` is
// the document that the page had, when the server still has it: the nodes of the page that are not
// in it come from a script (a modal route, the web debug toolbar, an announcer), and stay. The
// root element stays too. Returns false when the page loads again.
export async function applyDocument(html, root, previous = null) {
  const doc = parse(html)
  const before = previous === null ? null : parse(previous)

  // A JavaScript module cannot run again: the page loads again.
  if (scriptsChanged(doc, before, root)) {
    console.info("[phem] hot reload: a JavaScript file changed: the page loads again")
    page.reload()

    return false
  }

  await swapStyles(doc, before)
  replaceHeadTags(doc, before)
  syncAttributes(document.documentElement, doc.documentElement, before?.documentElement)
  syncAttributes(document.body, doc.body, before?.body)
  morphBody(doc, before, root)
  syncHead()

  return true
}

function parse(html) {
  return new DOMParser().parseFromString(html, "text/html")
}

// Whether the JavaScript changed. With the previous document, the two documents of the server
// tell. Without it, only a script of the new document that the page does not have counts: the page
// also has the scripts that the server added after the render (the web debug toolbar).
function scriptsChanged(doc, before, root) {
  const next = scriptKeys(doc, null)
  if (before) return next.join("\n") !== scriptKeys(before, null).join("\n")

  const current = new Set(scriptKeys(document, root))

  return next.some((key) => !current.has(key))
}

// The JavaScript of a document, outside the root element: the JavaScript entries of the import
// map, the scripts and the preloaded modules. A CSS entry of the import map (AssetMapper) changes
// with its stylesheet: it does not count. The tags of `<Head>` (`data-phem-head`) do not count:
// syncHead() puts them.
function scriptKeys(doc, root) {
  const keys = []
  for (const el of doc.querySelectorAll("script:not([data-phem-head]), link[rel=modulepreload]:not([data-phem-head])")) {
    if (root?.contains(el)) continue

    if (el.localName === "link") keys.push(`preload ${el.getAttribute("href")}`)
    else if (el.type === "importmap") keys.push(`importmap ${importMapKey(el.textContent)}`)
    else keys.push(`script ${el.type} ${el.getAttribute("src") ?? el.textContent}`)
  }

  return keys.sort()
}

function importMapKey(json) {
  let map
  try {
    map = JSON.parse(json)
  } catch {
    return json
  }

  const css = (path) => /\.css(\?|#|$)/.test(path)
  const imports = Object.entries(map?.imports ?? {}).filter(([name, path]) => !css(name) && !css(String(path)))

  return JSON.stringify(imports.sort(([a], [b]) => (a < b ? -1 : 1)))
}

// The stylesheets of the `<head>`, by key: the URL of a `<link>`, or the text of a `<style>`. The
// tags of `<Head>` (`data-phem-head`) and of a modal route (`data-phem-modal-asset`) do not count.
function styles(doc) {
  const map = new Map()
  for (const el of doc.head.querySelectorAll("link[rel=stylesheet]:not([data-phem-head], [data-phem-modal-asset]), style:not([data-phem-head], [data-phem-modal-asset])")) {
    map.set(el.localName === "style" ? `style ${el.textContent}` : new URL(el.getAttribute("href") ?? "", window.location.href).href, el)
  }

  return map
}

// The new stylesheets load first, then the old ones go: the page does not show without styles. A
// stylesheet that is not in the previous document came from a script (Turbo, a modal route): it
// stays.
async function swapStyles(doc, before) {
  const current = styles(document)
  const next = styles(doc)
  const owned = before ? styles(before) : null
  const loads = []
  let last = [...current.values()].at(-1) ?? null

  for (const [key, el] of next) {
    if (current.has(key)) {
      last = current.get(key)
      continue
    }

    const copy = document.importNode(el, true)
    // A `<link>` with no URL, or a disabled one, never loads.
    if (copy.localName === "link" && copy.getAttribute("href") && !copy.disabled) loads.push(loaded(copy))
    if (last?.isConnected) last.after(copy)
    else document.head.append(copy)
    last = copy
  }

  await Promise.all(loads)

  for (const [key, el] of current) {
    if (!next.has(key) && (!owned || owned.has(key))) el.remove()
  }
}

// Resolves when a `<link>` loaded its stylesheet, or failed to.
function loaded(link) {
  return new Promise((resolve) => {
    link.addEventListener("load", resolve, { once: true })
    link.addEventListener("error", resolve, { once: true })
  })
}

// The other tags of the `<head>`: not the scripts and the stylesheets, and not the tags that
// syncHead() puts. A tag that did not change stays.
function headTags(doc) {
  return [...doc.head.children].filter((el) => !el.matches("script, link[rel=stylesheet], link[rel=modulepreload], style, [data-phem-modal-asset]") && !(el.hasAttribute("data-phem-head") && el.localName !== "template"))
}

// A tag that is not in the previous document came from a script: it stays.
function replaceHeadTags(doc, before) {
  const next = new Set(headTags(doc).map((el) => el.outerHTML))
  const owned = before ? new Set(headTags(before).map((el) => el.outerHTML)) : null
  const kept = new Set()

  for (const el of headTags(document)) {
    if (next.has(el.outerHTML)) kept.add(el.outerHTML)
    else if (!owned || owned.has(el.outerHTML)) el.remove()
  }

  for (const el of headTags(doc)) {
    if (!kept.has(el.outerHTML)) document.head.append(document.importNode(el, true))
  }
}

// The attributes of `<html>` and `<body>` that the change of the document changed. Only with the
// previous document: the other attributes come from a script (the lock of a modal sets the style
// of the body).
function syncAttributes(el, next, before) {
  if (!before) return

  const names = new Set([...before.getAttributeNames(), ...next.getAttributeNames()])

  for (const name of names) {
    const value = next.getAttribute(name)
    if (value === before.getAttribute(name)) continue

    if (value === null) el.removeAttribute(name)
    else el.setAttribute(name, value)
  }
}

// The body around the root element morphs: the root element stays as it is, and so do the
// elements that a script added to the body (they are not in the previous document, or not in the
// new one without it). In the new body, an empty element with the id of each of them keeps its
// place: the morph finds it by its id, and does not change it.
function morphBody(doc, before, root) {
  const placeholder = doc.body.querySelector(PLACEHOLDER)
  if (!placeholder || !document.body.contains(root)) return

  const live = [...document.body.children]
  const next = [...doc.body.children]
  const reference = before ? [...before.body.children] : next
  const ours = align(live, reference, root)
  const theirs = before ? align(reference, next, root) : new Map(next.map((el) => [el, el]))

  const kept = new Set([root])
  const ids = []
  const hold = (el) => {
    if (!el.id) {
      el.id = `phem-hot-${ids.length}`
      ids.push(el)
    }

    return doc.createElement(el.localName)
  }

  // Each element of a script goes after the element before it in the page.
  let anchor = null
  for (const el of live) {
    const match = ours.get(el)
    if (match) {
      anchor = theirs.get(match) ?? anchor
      continue
    }

    if (el.contains(root)) continue

    const copy = Object.assign(hold(el), { id: el.id })
    if (anchor?.isConnected) anchor.after(copy)
    else doc.body.prepend(copy)
    anchor = copy
    kept.add(el)
  }

  placeholder.replaceWith(Object.assign(hold(root), { id: root.id }))

  try {
    Turbo.morphChildren(document.body, doc.body, { callbacks: { beforeNodeMorphed: (el) => !kept.has(el) } })
  } finally {
    for (const el of ids) el.removeAttribute("id")
  }
}

// The pairs of the children of two bodies that are the same element (the longest common sequence,
// by likeness): the element with the root element, an element with the same id, then the same tag
// with the most of the same class and attributes.
function align(a, b, root) {
  const score = (x, y) => likeness(x, y, root)
  const best = Array.from({ length: a.length + 1 }, () => new Array(b.length + 1).fill(0))

  for (let i = a.length - 1; i >= 0; i--) {
    for (let j = b.length - 1; j >= 0; j--) {
      const s = score(a[i], b[j])
      best[i][j] = Math.max(best[i + 1][j], best[i][j + 1], s > 0 ? s + best[i + 1][j + 1] : 0)
    }
  }

  const pairs = new Map()
  let i = 0
  let j = 0
  while (i < a.length && j < b.length) {
    const s = score(a[i], b[j])
    if (s > 0 && best[i][j] === s + best[i + 1][j + 1]) {
      pairs.set(a[i++], b[j++])
    } else if (best[i + 1][j] >= best[i][j + 1]) {
      i++
    } else {
      j++
    }
  }

  return pairs
}

function likeness(x, y, root) {
  const holds = (el) => el === root || el.contains(root) || el.localName === PLACEHOLDER || el.querySelector(PLACEHOLDER) !== null
  if (holds(x) || holds(y)) return holds(x) && holds(y) ? 100 : 0
  if (x.localName !== y.localName) return 0

  const id = x.getAttribute("id")
  if (id || y.getAttribute("id")) return id === y.getAttribute("id") ? 50 : 0

  const names = (el) => el.getAttributeNames().sort().join(" ")

  return 1 + (x.getAttribute("class") === y.getAttribute("class") ? 4 : 0) + (names(x) === names(y) ? 2 : 0)
}
