// The snap positions of a scroll container: the math of `phem-carousel`. The functions use
// numbers only, with no DOM.
//
//     const positions = snapPositions(items, view, max, "center")
//     const index = nearestSnap(positions, viewport.scrollLeft)

// The speed (px/ms) of a fast release of a drag: it goes to the next snap in its direction.
const SPEED = 0.5

// Two positions that are less than this distance (px) apart are one snap.
const SAME = 1

// The scroll positions where an item stops, sorted. `items` is a list of `{ start, size }` on the
// scroll axis: the snap area of each item (its border box with its `scroll-margin`), from the
// start of the content. `view` is the size of the viewport, and `max` the largest scroll
// position. `align` is the place of an item in the viewport: `start`, `center` or `end`. The
// items at an edge that give the same position after the clamp are one snap. A list with no item
// gives `[0]`.
export function snapPositions(items, view, max, align = "center") {
  const limit = Math.max(0, max)
  const all = items.map(({ start, size }) => {
    let position = start
    if (align === "center") position = start - (view - size) / 2
    else if (align === "end") position = start - (view - size)

    return clamp(position, 0, limit)
  })

  all.sort((a, b) => a - b)

  const positions = []
  for (const position of all) {
    if (positions.length === 0 || position - positions.at(-1) >= SAME) positions.push(position)
  }

  return positions.length > 0 ? positions : [0]
}

// The index of the position nearest to `position`.
export function nearestSnap(positions, position) {
  let nearest = 0

  for (let i = 1; i < positions.length; i++) {
    if (Math.abs(positions[i] - position) < Math.abs(positions[nearest] - position)) nearest = i
  }

  return nearest
}

// The index of the snap after the release of a drag at `position`: the nearest one. After a fast
// release, it is the next snap in the direction of the scroll from `from`, the snap at the start
// of the drag. `speed` (px/ms) is the speed of the scroll position: more than 0 when the position
// grows.
export function snapAfterDrag(positions, position, speed = 0, from = nearestSnap(positions, position)) {
  const nearest = nearestSnap(positions, position)
  if (Math.abs(speed) < SPEED) return nearest

  const next = speed > 0 ? Math.max(nearest, from + 1) : Math.min(nearest, from - 1)

  return clamp(next, 0, positions.length - 1)
}

function clamp(value, min, max) {
  return Math.max(min, Math.min(value, max))
}
