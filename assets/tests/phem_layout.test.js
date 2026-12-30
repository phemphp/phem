import { describe, expect, it, vi } from "vitest"
import { clamp, setAttribute, setStyle } from "../src/phem_layout.js"

describe("clamp", () => {
  it("keeps the value between the limits", () => {
    expect([-1, 3, 9].map((value) => clamp(value, 0, 5))).toEqual([0, 3, 5])
  })

  it("gives the minimum when the maximum is less than the minimum", () => {
    expect([0, 7, 20].map((value) => clamp(value, 10, 5))).toEqual([10, 10, 10])
  })
})

describe("setAttribute", () => {
  it("writes only a change", () => {
    const el = document.createElement("div")
    const write = vi.spyOn(el, "setAttribute")

    setAttribute(el, "aria-valuenow", 1)
    setAttribute(el, "aria-valuenow", 1)
    setAttribute(el, "aria-valuenow", "1")
    expect(write).toHaveBeenCalledTimes(1)

    setAttribute(el, "aria-valuenow", 2)
    expect(el.getAttribute("aria-valuenow")).toBe("2")
  })
})

describe("setStyle", () => {
  it("writes only a change", () => {
    const el = document.createElement("div")
    const write = vi.spyOn(el.style, "setProperty")

    setStyle(el, "--size", "1px")
    setStyle(el, "--size", "1px")
    expect(write).toHaveBeenCalledTimes(1)

    setStyle(el, "--size", "2px")
    expect(el.style.getPropertyValue("--size")).toBe("2px")
  })
})
