import { describe, expect, it } from "vitest"
import { movePanels, panelLimits } from "../dist/phem_panels.js"

const panel = (size, min = 0, max = Infinity, collapsed = null) => ({ size, min, max, collapsed })

describe("movePanels", () => {
  it("moves the space from one side of the line to the other", () => {
    expect(movePanels([panel(200), panel(300)], 0, 50)).toEqual([250, 250])
    expect(movePanels([panel(200), panel(300)], 0, -50)).toEqual([150, 350])
    expect(movePanels([panel(200), panel(300)], 0, 0)).toEqual([200, 300])
  })

  it("stops at the limits of the two sides", () => {
    expect(movePanels([panel(200, 0, 260), panel(300)], 0, 500)).toEqual([260, 240])
    expect(movePanels([panel(200), panel(300, 280)], 0, 500)).toEqual([220, 280])
    expect(movePanels([panel(200, 150), panel(300)], 0, -500)).toEqual([150, 350])
  })

  it("takes the space of the next panels when the nearest is at its limit", () => {
    expect(movePanels([panel(200), panel(100, 50), panel(200, 100)], 0, 120)).toEqual([320, 50, 130])
    expect(movePanels([panel(200, 100), panel(100, 50), panel(200)], 1, -120)).toEqual([130, 50, 320])
    expect(movePanels([panel(100, 0, 500), panel(100, 0, 120), panel(300)], 1, 100)).toEqual([180, 120, 200])
  })

  it("collapses a panel past the middle of its gap", () => {
    const panels = [panel(200, 100, Infinity, 20), panel(300)]

    expect(movePanels(panels, 0, -130)).toEqual([100, 400])
    expect(movePanels(panels, 0, -150)).toEqual([20, 480])
    expect(movePanels(panels, 0, -500)).toEqual([20, 480])
  })

  it("expands a panel past the middle of its gap", () => {
    const panels = [panel(20, 100, 250, 20), panel(480)]

    expect(movePanels(panels, 0, 30)).toEqual([20, 480])
    expect(movePanels(panels, 0, 50)).toEqual([100, 400])
    expect(movePanels(panels, 0, 120)).toEqual([140, 360])
  })

  it("does not collapse a panel when the other side cannot take the space", () => {
    expect(movePanels([panel(200, 100, Infinity, 0), panel(300, 0, 450)], 0, -500)).toEqual([100, 400])
  })

  it("jumps over the gap with a key", () => {
    const small = [panel(100, 100, Infinity, 0), panel(400)]
    expect(movePanels(small, 0, -25)).toEqual([100, 400])
    expect(movePanels(small, 0, -25, { jump: true })).toEqual([0, 500])

    const collapsed = [panel(0, 100, Infinity, 0), panel(500)]
    expect(movePanels(collapsed, 0, 25, { jump: true })).toEqual([100, 400])
    expect(movePanels(collapsed, 0, -25, { jump: true })).toEqual([0, 500])
    expect(movePanels([panel(300), panel(200)], 0, -1e-9, { jump: true })).toEqual([300, 200])
  })

  it("keeps the total and the limits for random panels", () => {
    let seed = 7
    const random = (max) => (seed = (seed * 1103515245 + 12345) & 0x7fffffff) % (max + 1)

    for (let run = 0; run < 3000; run++) {
      const panels = Array.from({ length: 2 + random(3) }, () => {
        const min = random(150)
        const collapsed = random(2) === 0 ? random(min) : null
        const size = collapsed !== null && random(1) === 0 ? collapsed : min + random(300)

        return panel(size, min, random(1) === 0 ? Infinity : Math.max(size, min) + random(200), collapsed)
      })
      const total = panels.reduce((all, { size }) => all + size, 0)
      const sizes = movePanels(panels, random(panels.length - 2), random(1200) - 600, { jump: random(1) === 0 })

      expect(sizes.reduce((all, size) => all + size, 0)).toBeCloseTo(total, 6)
      sizes.forEach((size, i) => {
        const { min, max, collapsed } = panels[i]
        const valid = (size >= min - 1e-6 && size <= max + 1e-6) || (collapsed !== null && Math.abs(size - collapsed) < 1e-6)
        expect(valid, JSON.stringify({ panels, sizes, i })).toBe(true)
      })
    }
  })
})

describe("panelLimits", () => {
  it("gives the lowest and the highest size of the panel", () => {
    expect(panelLimits([panel(200, 100), panel(300, 50)], 0)).toEqual({ min: 100, max: 450 })
    expect(panelLimits([panel(200, 100, 260, 20), panel(300, 50)], 0)).toEqual({ min: 20, max: 260 })
    expect(panelLimits([panel(200), panel(300, 0, 350)], 0)).toEqual({ min: 150, max: 500 })
  })
})
