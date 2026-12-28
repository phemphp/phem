// The attribute of the fiber id of a component: on its root element, or on its `<phem-c>` when
// the component renders a text, more than one element or another component.
export const FIBER = "data-phem-c"

// The shape of the page in its state (the `_tree` entry, see Phem\State\TreeShape): the fibers from
// the page down, separated by a comma. Each one is 8 base64url characters of its id, 8 of its hash
// or none, its depth, and `c` for a consumer.

// The fiber ids of a run of kept components: `first`, then the next children of its parent up to
// `last`. Null when the shape does not have the run.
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
// full HTML when the page shows them, and no placeholder (see keptElements() of the phem
// controller). The components in a missing component are missing too: they are not in the list. A
// component around the root has no hash, and no element. `ids` are the components of the page.
export function missingComponents(state, ids) {
  return missingIn(shapeEntries(state), ids)
}

// The missing components that are in the components `tops` (fiber ids) of a state.
export function missingInside(state, tops, ids) {
  const inside = []
  let depth = Infinity
  for (const entry of shapeEntries(state)) {
    if (shapeDepth(entry) > depth) inside.push(entry)
    else depth = tops.includes(shapeId(entry)) ? shapeDepth(entry) : Infinity
  }

  return missingIn(inside, ids)
}

// The components of the HTML in `root`.
export function componentsIn(root) {
  return new Set([...root.querySelectorAll(`[${FIBER}]`)].map((el) => el.getAttribute(FIBER)))
}

function missingIn(entries, ids) {
  const missing = []
  let missingDepth = Infinity

  for (const entry of entries) {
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
