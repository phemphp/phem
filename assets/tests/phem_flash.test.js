import { afterEach, beforeEach, describe, expect, it, vi } from "vitest"
import { keepFlash, takeFlash } from "../dist/phem_flash.js"

const toast = { name: "toast", detail: { message: "Saved", type: "success" } }
const deleted = { name: "item-deleted", detail: { id: 7 } }

function root(attribute = null) {
  const element = document.createElement("div")
  if (attribute !== null) element.setAttribute("data-phem-flash", attribute)

  return element
}

beforeEach(() => {
  sessionStorage.clear()
})

afterEach(() => {
  vi.restoreAllMocks()
  vi.useRealTimers()
  document.documentElement.removeAttribute("data-turbo-preview")
})

describe("keepFlash() and takeFlash()", () => {
  it("gives the kept events one time, in their order", () => {
    keepFlash([toast, deleted])

    expect(takeFlash(root())).toEqual([toast, deleted])
    expect(takeFlash(root())).toEqual([])
    expect(sessionStorage.getItem("phem:flash")).toBeNull()
  })

  it("drops the kept events on a Turbo visit to another URL", () => {
    keepFlash([toast], "http://localhost:3000/items")

    document.dispatchEvent(new CustomEvent("turbo:visit", { detail: { url: "http://localhost:3000/about" } }))

    expect(takeFlash(root())).toEqual([])
  })

  it("keeps the events for the visit of their URL, with another hash", () => {
    keepFlash([toast], "http://localhost:3000/items")

    document.dispatchEvent(new CustomEvent("turbo:visit", { detail: { url: "http://localhost:3000/items#new" } }))

    expect(takeFlash(root())).toEqual([toast])
  })

  it("keeps the events with no URL for the next page", () => {
    keepFlash([toast])

    document.dispatchEvent(new CustomEvent("turbo:visit", { detail: { url: "http://localhost:3000/about" } }))

    expect(takeFlash(root())).toEqual([toast])
  })

  it("keeps nothing for no events", () => {
    keepFlash([])
    keepFlash(undefined)

    expect(sessionStorage.getItem("phem:flash")).toBeNull()
  })

  it("gives the events of the attribute, and removes it", () => {
    const element = root(JSON.stringify([toast]))

    expect(takeFlash(element)).toEqual([toast])
    expect(element.hasAttribute("data-phem-flash")).toBe(false)
    expect(takeFlash(element)).toEqual([])
  })

  it("gives the events of the attribute before the kept events", () => {
    keepFlash([deleted])

    expect(takeFlash(root(JSON.stringify([toast])))).toEqual([toast, deleted])
  })

  it("ignores an attribute that is not JSON", () => {
    expect(takeFlash(root("{"))).toEqual([])
  })

  it("drops an old entry", () => {
    vi.useFakeTimers()
    keepFlash([toast])
    vi.advanceTimersByTime(31_000)

    expect(takeFlash(root())).toEqual([])
    expect(sessionStorage.getItem("phem:flash")).toBeNull()
  })

  it("takes nothing on a Turbo preview", () => {
    keepFlash([toast])
    const element = root(JSON.stringify([deleted]))
    document.documentElement.setAttribute("data-turbo-preview", "")

    expect(takeFlash(element)).toEqual([])
    expect(element.hasAttribute("data-phem-flash")).toBe(true)

    document.documentElement.removeAttribute("data-turbo-preview")

    expect(takeFlash(element)).toEqual([deleted, toast])
  })

  it("keeps the events in memory when sessionStorage throws", () => {
    vi.spyOn(Storage.prototype, "setItem").mockImplementation(() => {
      throw new DOMException("Full", "QuotaExceededError")
    })
    keepFlash([toast])

    expect(takeFlash(root())).toEqual([toast])
    expect(takeFlash(root())).toEqual([])
  })
})
