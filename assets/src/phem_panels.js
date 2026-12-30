// The sizes of the panels of `phem-resizable`: a move of the line between two panels, with the
// limits of all the panels. The functions know no DOM: a panel is
// `{ size, min, max, collapsed }` in px, and `collapsed` is its size when it is collapsed, or null
// for a panel that does not collapse.
//
//     movePanels(panels, 0, 40)    // the line after the panel 0 goes 40 px forward
//     panelLimits(panels, 0)       // the lowest and the highest size that the panel 0 can have
//
// The panels on one side of the line grow and the panels on the other side shrink, by the same
// amount. The nearest panel of a side changes first, and the next one only when the nearest is at
// its limit. A panel that collapses has no size between its `collapsed` size and its `min` size:
// the line jumps over this gap when the pointer is past its middle.

import { clamp } from "./phem_layout.js"

// A smaller difference is an error of the floating point.
const EPSILON = 0.001

// Whether the panel is smaller than its `min` size, so collapsed.
export function isCollapsed({ size, min, collapsed }) {
  return collapsed !== null && size < min - EPSILON
}

// The sizes of the panels after the line after the panel `index` moves by `delta` px, or as near as
// the limits let it. With `jump` (a key), a move that ends in the gap of a panel that collapses goes
// to the other side of the gap, so a small step always gets over it.
export function movePanels(panels, index, delta, { jump = false } = {}) {
  const sizes = panels.map((panel) => panel.size)
  const [growing, shrinking] = sidesOf(panels, index, delta)
  const amounts = common(growAmounts(growing), shrinkAmounts(shrinking))
  const amount = nearest(amounts, Math.abs(delta), jump)
  if (amount <= EPSILON) return sizes

  let left = amount
  for (const panel of growing) {
    const change = Math.min(left, panel.max - panel.size)
    sizes[panels.indexOf(panel)] += change
    left -= change
  }

  left = amount
  for (const panel of shrinking) {
    const room = panel.size - floorOf(panel)
    const stops = left > panel.size - panel.min + EPSILON
    const change = stops ? room : Math.min(left, room)
    sizes[panels.indexOf(panel)] -= change
    left -= change
  }

  return sizes
}

// The lowest and the highest size of the panel `index` that a move of the line after it gives.
export function panelLimits(panels, index) {
  const panel = panels[index]
  const [, after] = sidesOf(panels, index, 1)
  const lowest = Math.min(panel.size - floorOf(panel), sum(after.map((other) => other.max - other.size)))
  const highest = Math.min(panel.max - panel.size, sum(after.map((other) => other.size - floorOf(other))))

  return { min: panel.size - lowest, max: panel.size + highest }
}

// The panels that grow and the panels that shrink, from the nearest to the line.
function sidesOf(panels, index, delta) {
  const before = panels.slice(0, index + 1).reverse()
  const after = panels.slice(index + 1)

  return delta > 0 ? [before, after] : [after, before]
}

function floorOf(panel) {
  return panel.collapsed ?? panel.min
}

// The amounts that a side can grow by, as a list of `[from, to]`.
function growAmounts(panels) {
  const amounts = [[0, 0]]
  let done = 0

  for (const panel of panels) {
    const from = isCollapsed(panel) ? panel.min - panel.size : 0
    amounts.push([done + from, done + panel.max - panel.size])
    done += panel.max - panel.size
  }

  return amounts
}

// The amounts that a side can shrink by, as a list of `[from, to]`.
function shrinkAmounts(panels) {
  const amounts = [[0, 0]]
  let done = 0

  for (const panel of panels) {
    if (!isCollapsed(panel)) amounts.push([done, done + panel.size - panel.min])

    done += panel.size - floorOf(panel)
    amounts.push([done, done])
  }

  return amounts
}

// The amounts that are in the two lists.
function common(a, b) {
  return a.flatMap(([from, to]) => b.map(([start, end]) => [Math.max(from, start), Math.min(to, end)])).filter(([from, to]) => from <= to + EPSILON)
}

// The amount of the list that is the nearest to `wanted`.
function nearest(amounts, wanted, jump) {
  const candidates = amounts.map(([from, to]) => clamp(wanted, from, to))
  const best = candidates.reduce((found, amount) => (Math.abs(amount - wanted) < Math.abs(found - wanted) ? amount : found), 0)
  if (best > EPSILON || wanted <= EPSILON || !jump) return best

  // The first amount after the gap, or no move.
  const next = candidates.filter((amount) => amount > EPSILON)

  return next.length > 0 ? Math.min(...next) : 0
}

function sum(values) {
  return values.reduce((total, value) => total + value, 0)
}
