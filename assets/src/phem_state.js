// The signed state of a page, as the text that the server signed: the changes of an answer, and the
// shape of its tree of components (its `_tree` entry, see Phem\State\TreeShape). The shape has the
// fibers from the page down, separated by a comma: each one is 8 base64url characters of its id, 8
// of its hash or none, its depth, and `c` for a consumer.

import { FIBER } from "./phem_components.js"
import { rootOf } from "./phem_find.js"

// The state is a JSON object with one entry on each line, in the order of the keys (see
// Phem\State\StateJson). An event response has only the entries that changed: key => the JSON text
// of the value, a patch of its JSON text (see applyPatch()), or null for an entry that the state
// does not have any more. The controller sets them and joins the lines again, with no JSON encoder, so the text is the text that the server
// signed. A state with another form counts as empty: then the response has all the entries.
export function applyStateChanges(state, changes) {
  const entries = new Map()

  if (state.startsWith("{\n") && state.endsWith("\n}")) {
    for (const line of state.slice(2, -2).split(",\n")) {
      const end = line.indexOf('"', 1)
      entries.set(line.slice(1, end), line.slice(end + 2))
    }
  }

  for (const [key, value] of Object.entries(changes)) {
    if (value === null) entries.delete(key)
    else if (Array.isArray(value)) entries.set(key, applyPatch(entries.get(key) ?? "", value))
    else entries.set(key, value)
  }

  const keys = [...entries.keys()].sort()
  return keys.length ? `{\n${keys.map((key) => `"${key}":${entries.get(key)}`).join(",\n")}\n}` : "{}"
}

// A patch of the JSON text of an entry (see Phem\State\TextPatch): splices [index, count, ...parts]
// on the parts between its commas, in the order of their indexes. One pass over the parts, with no
// spread: a splice of a large value can have more new parts than a call can have arguments.
function applyPatch(text, patch) {
  const parts = text.split(",")
  const out = []
  let at = 0

  for (const splice of patch) {
    while (at < splice[0]) out.push(parts[at++])
    for (let i = 2; i < splice.length; i++) out.push(splice[i])
    at = splice[0] + splice[1]
  }

  while (at < parts.length) out.push(parts[at++])

  return out.join(",")
}

// The fiber ids of a run of kept components: `first`, then the next children of its parent up to
// `last`, in the shape of a state. Null when the shape does not have the run.
export function keptRun(state, first, last) {
  const entries = shapeEntries(state)
  const start = entries.findIndex((entry) => shapeId(entry) === first)
  if (start < 0) return null

  const depth = shapeDepth(entries[start])
  const ids = []
  for (const entry of entries.slice(start)) {
    const d = shapeDepth(entry)
    if (d < depth) break
    if (d > depth) continue

    ids.push(shapeId(entry))
    if (ids.at(-1) === last) return ids
  }

  return null
}

// The fiber ids of the components of a state that have no element in the page: their parent rendered
// them and did not print them (a closed panel that only reads its children). The server sends their
// full HTML when the page shows them, and no placeholder (see keptElements() in phem_morph_ids.js). The components in a
// missing component are missing too: they are not in the list. A component around the root has no
// hash, and no element.
export function missingComponents(state, root) {
  const ids = new Set()
  for (const el of document.querySelectorAll(`[${FIBER}]`)) {
    // The components of the layout are out of all the roots.
    if (root.contains(el) || !rootOf(el)) ids.add(el.getAttribute(FIBER))
  }

  const missing = []
  let missingDepth = Infinity

  for (const entry of shapeEntries(state)) {
    const depth = shapeDepth(entry)
    if (depth > missingDepth) continue

    missingDepth = Infinity
    if (!shapeHasHash(entry)) continue

    const id = shapeId(entry)
    if (ids.has(id)) continue

    missing.push(id)
    missingDepth = depth
  }

  return missing
}

function shapeEntries(state) {
  return /^"_tree":"([^"]*)"/m.exec(state)?.[1].split(",") ?? []
}

function shapeId(entry) {
  const bytes = atob(entry.slice(0, 8).replace(/-/g, "+").replace(/_/g, "/"))
  return `phem${[...bytes].map((c) => c.charCodeAt(0).toString(16).padStart(2, "0")).join("")}`
}

function shapeDepth(entry) {
  const code = entry.endsWith("c") ? entry.slice(0, -1) : entry
  return Number(code.slice(code.length > 16 ? 16 : 8))
}

function shapeHasHash(entry) {
  return (entry.endsWith("c") ? entry.length - 1 : entry.length) > 16
}
