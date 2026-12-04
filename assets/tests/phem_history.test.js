import { afterEach, beforeEach, describe, expect, it, vi } from "vitest"

const { clear, exemptPageFromCache } = vi.hoisted(() => ({ clear: vi.fn(), exemptPageFromCache: vi.fn() }))

// jsdom has no Turbo cache: the test counts the calls.
vi.mock("@hotwired/turbo", () => ({ cache: { clear, exemptPageFromCache } }))

const KEY = "phem-history-cleared"

function setCookie(value) {
  document.cookie = `phem_clear_history=${value}; path=/`
}

function removeCookie() {
  document.cookie = "phem_clear_history=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT"
}

// One module for all the tests, as one document: each test uses its own tokens.
const { checkHistory, receiveHistoryToken } = await import("../dist/phem_history.js")

let cleared

function onCleared() {
  cleared++
}

beforeEach(() => {
  // The second clear of each clear waits for a timer: the tests count the first one.
  vi.useFakeTimers()
  cleared = 0
  document.addEventListener("phem:history-cleared", onCleared)
})

afterEach(() => {
  document.removeEventListener("phem:history-cleared", onCleared)
  removeCookie()
  vi.clearAllTimers()
  vi.useRealTimers()
  clear.mockClear()
  exemptPageFromCache.mockClear()
  vi.restoreAllMocks()
})

describe("phem_history", () => {
  it("clears the Turbo cache for the token of the cookie, one time", () => {
    setCookie("a1")

    document.dispatchEvent(new Event("turbo:load"))

    expect(clear).toHaveBeenCalledTimes(1)
    expect(cleared).toBe(1)
    expect(localStorage.getItem(KEY)).toBe("a1")

    document.dispatchEvent(new Event("turbo:load"))
    checkHistory()

    expect(clear).toHaveBeenCalledTimes(1)
  })

  it("clears the Turbo cache for the token of another tab", () => {
    localStorage.setItem(KEY, "b1")
    window.dispatchEvent(new StorageEvent("storage", { key: KEY, newValue: "b1" }))

    expect(clear).toHaveBeenCalledTimes(1)
    expect(cleared).toBe(1)

    // The same token again: nothing to clear.
    window.dispatchEvent(new StorageEvent("storage", { key: KEY, newValue: "b1" }))

    expect(clear).toHaveBeenCalledTimes(1)
  })

  it("ignores the storage events of other keys", () => {
    window.dispatchEvent(new StorageEvent("storage", { key: "phem-other", newValue: "c1" }))

    expect(clear).not.toHaveBeenCalled()
  })

  it("checks a token that it missed when the tab becomes visible", () => {
    // A frozen tab: it got no storage event.
    localStorage.setItem(KEY, "d1")
    let visibility = "hidden"
    vi.spyOn(document, "visibilityState", "get").mockImplementation(() => visibility)

    document.dispatchEvent(new Event("visibilitychange"))
    expect(clear).not.toHaveBeenCalled()

    visibility = "visible"
    document.dispatchEvent(new Event("visibilitychange"))

    expect(clear).toHaveBeenCalledTimes(1)
  })

  it("checks a token that it missed on pageshow", () => {
    localStorage.setItem(KEY, "e1")

    window.dispatchEvent(new Event("pageshow"))

    expect(clear).toHaveBeenCalledTimes(1)
  })

  it("clears the cache on popstate before the restore of Turbo", () => {
    localStorage.setItem(KEY, "f1")
    const calls = []
    const restore = () => calls.push(clear.mock.calls.length)
    window.addEventListener("popstate", restore)

    window.dispatchEvent(new PopStateEvent("popstate"))
    window.removeEventListener("popstate", restore)

    expect(calls).toEqual([1])
  })

  it("ignores an empty cookie and the other cookies", () => {
    document.cookie = "phem_clear_history_other=g1; path=/"
    setCookie("")

    checkHistory()

    expect(clear).not.toHaveBeenCalled()
    document.cookie = "phem_clear_history_other=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT"
  })

  it("clears the cache when the storage cannot keep the token", () => {
    vi.spyOn(Storage.prototype, "setItem").mockImplementation(() => {
      throw new Error("QuotaExceededError")
    })
    setCookie("h1")

    checkHistory()

    expect(clear).toHaveBeenCalledTimes(1)
  })

  it("takes the token of the URL and removes it from the address bar", () => {
    window.history.replaceState({ turbo: { restorationIdentifier: "r1" } }, "", "/login?next=%2Fhome&phem_clear_history=j1#form")

    checkHistory()

    expect(clear).toHaveBeenCalledTimes(1)
    expect(localStorage.getItem(KEY)).toBe("j1")
    expect(window.location.pathname + window.location.search + window.location.hash).toBe("/login?next=%2Fhome#form")
    expect(window.history.state).toEqual({ turbo: { restorationIdentifier: "r1" } })
  })

  it("clears the cache for the token of an event answer", () => {
    receiveHistoryToken("k1")

    expect(clear).toHaveBeenCalledTimes(1)
    expect(cleared).toBe(1)
    expect(localStorage.getItem(KEY)).toBe("k1")

    document.dispatchEvent(new Event("turbo:load"))

    expect(clear).toHaveBeenCalledTimes(1)
  })

  it("keeps the page out of the cache before the visit of a redirect", () => {
    receiveHistoryToken("l1", true)

    expect(exemptPageFromCache).toHaveBeenCalledTimes(1)
    expect(clear).toHaveBeenCalledTimes(1)

    receiveHistoryToken("l2")

    expect(exemptPageFromCache).toHaveBeenCalledTimes(1)
  })

  it("clears the cache again on the next tick, after Turbo keeps the left page", () => {
    setCookie("m1")
    document.dispatchEvent(new Event("turbo:load"))
    expect(clear).toHaveBeenCalledTimes(1)

    vi.runAllTimers()

    expect(clear).toHaveBeenCalledTimes(2)
    expect(cleared).toBe(1)
  })

  it("ignores an event answer with no token", () => {
    receiveHistoryToken(null, true)
    receiveHistoryToken("")
    document.dispatchEvent(new Event("turbo:load"))

    expect(clear).not.toHaveBeenCalled()
  })

  it("takes the current token in a new document, with no clear", async () => {
    localStorage.setItem(KEY, "i1")
    vi.resetModules()

    await import("../dist/phem_history.js")

    expect(clear).not.toHaveBeenCalled()
  })
})
