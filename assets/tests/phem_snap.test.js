import { describe, expect, it } from "vitest"
import { nearestSnap, snapAfterDrag, snapPositions } from "../dist/phem_snap.js"

// `count` items of `size` px, one after the other.
function items(count, size) {
  return Array.from({ length: count }, (_, i) => ({ start: i * size, size }))
}

describe("snapPositions", () => {
  it("puts the start of each item at the start of the viewport", () => {
    expect(snapPositions(items(4, 100), 100, 300, "start")).toEqual([0, 100, 200, 300])
  })

  it("puts the center of each item at the center of the viewport", () => {
    // Items of 100px in a viewport of 200px: 50px on each side of the item.
    expect(snapPositions(items(5, 100), 200, 300, "center")).toEqual([0, 50, 150, 250, 300])
  })

  it("puts the end of each item at the end of the viewport", () => {
    expect(snapPositions(items(4, 100), 200, 200, "end")).toEqual([0, 100, 200])
  })

  it("keeps the positions in the range of the scroll", () => {
    // The first item cannot go to the center, and the last item cannot go to the start.
    expect(snapPositions(items(3, 100), 200, 100, "center")).toEqual([0, 50, 100])
    expect(snapPositions(items(3, 100), 200, 100, "start")).toEqual([0, 100])
  })

  it("makes one snap of the items with the same position", () => {
    // 5 items of a third of the viewport: the last 3 items show together.
    expect(snapPositions(items(5, 100), 300, 200, "start")).toEqual([0, 100, 200])

    // Positions less than 1px apart are one snap.
    expect(snapPositions([{ start: 0, size: 100 }, { start: 100.4, size: 100 }, { start: 200, size: 100 }], 100, 200.4, "start")).toEqual([0, 100.4, 200])
    expect(snapPositions([{ start: 0, size: 100 }, { start: 0.4, size: 100 }], 100, 100, "start")).toEqual([0])
  })

  it("sorts the positions", () => {
    expect(snapPositions([{ start: 200, size: 100 }, { start: 0, size: 100 }, { start: 100, size: 100 }], 100, 200, "start")).toEqual([0, 100, 200])
  })

  it("gives one snap with no item, and with no overflow", () => {
    expect(snapPositions([], 100, 0, "center")).toEqual([0])
    expect(snapPositions(items(2, 50), 100, 0, "start")).toEqual([0])
    expect(snapPositions(items(2, 50), 100, -10, "start")).toEqual([0])
  })
})

describe("nearestSnap", () => {
  it("gives the index of the nearest position", () => {
    const positions = [0, 100, 200]

    expect(nearestSnap(positions, 0)).toBe(0)
    expect(nearestSnap(positions, 49)).toBe(0)
    expect(nearestSnap(positions, 51)).toBe(1)
    expect(nearestSnap(positions, 180)).toBe(2)
    expect(nearestSnap(positions, 900)).toBe(2)
    expect(nearestSnap([0], 40)).toBe(0)
  })
})

describe("snapAfterDrag", () => {
  const positions = [0, 100, 200, 300]

  it("goes to the nearest snap after a slow release", () => {
    expect(snapAfterDrag(positions, 130, 0.1, 1)).toBe(1)
    expect(snapAfterDrag(positions, 160, 0.1, 1)).toBe(2)
    expect(snapAfterDrag(positions, 60, -0.1, 1)).toBe(1)
  })

  it("goes to the next snap in the direction of a fast release", () => {
    // A short and fast drag from the snap 1.
    expect(snapAfterDrag(positions, 110, 0.8, 1)).toBe(2)
    expect(snapAfterDrag(positions, 90, -0.8, 1)).toBe(0)

    // A long and fast drag keeps the snap that it reached.
    expect(snapAfterDrag(positions, 290, 0.8, 1)).toBe(3)
  })

  it("stays in the list", () => {
    expect(snapAfterDrag(positions, 300, 2, 3)).toBe(3)
    expect(snapAfterDrag(positions, 0, -2, 0)).toBe(0)
  })

  it("starts from the nearest snap with no start", () => {
    expect(snapAfterDrag(positions, 110, 0.8)).toBe(2)
  })
})
