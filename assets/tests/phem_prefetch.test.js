import { afterEach, beforeEach, describe, expect, it, vi } from "vitest"

// jsdom does not run Turbo: a Map stands for its snapshot cache, with keys as Turbo's
// toCacheKey() (the URL with no hash).
const { snapshots, cache } = vi.hoisted(() => {
  const snapshots = new Map()
  const key = (url) => String(url).replace(/#.*$/, "")
  const cache = {
    has: vi.fn((url) => snapshots.has(key(url))),
    put: vi.fn((url, snapshot) => snapshots.set(key(url), snapshot)),
    evict: vi.fn((k) => snapshots.delete(k)),
  }

  return { snapshots, cache }
})

const { visit } = vi.hoisted(() => ({ visit: vi.fn() }))

vi.mock("@hotwired/turbo", () => ({
  session: { drive: true, view: { snapshotCache: cache } },
  PageSnapshot: { fromHTMLString: (html) => ({ html, element: document.createElement("body") }) },
  visit,
}))

const { PRELOADED, PRELOAD_DELAY, PRELOAD_HEADER, dropPrefetched, isPreloadedPage, preloadLinks } = await import("../dist/phem_prefetch.js")

const origin = window.location.origin

// The pages of the server: path => body. A preload waits for release() when `held`.
let pages
let requests
let held

function respond(url) {
  const path = new URL(url).pathname
  const body = pages[path]

  return new Response(body ?? "", { status: body === undefined ? 404 : 200, headers: { "Content-Type": "text/html; charset=UTF-8" } })
}

// Lets the preloads end.
async function settle() {
  for (let i = 0; i < 5; i++) await Promise.resolve()
  await vi.advanceTimersByTimeAsync(0)
}

beforeEach(() => {
  vi.useFakeTimers()
  pages = { "/cart": "<html><body>Cart</body></html>", "/docs": "<html><body>Docs</body></html>" }
  requests = []
  held = null
  vi.stubGlobal("fetch", vi.fn((url, options) => {
    requests.push({ url: String(url), options })
    if (!held) return Promise.resolve(respond(url))

    return new Promise((resolve) => held.push(() => resolve(respond(url))))
  }))
  document.body.innerHTML = `
    <a id="cart" href="/cart#top" data-phem-prefetch="mount">Cart</a>
    <a id="docs" href="/docs">Docs</a>
  `
})

afterEach(async () => {
  // The next test starts with no wait, no loaded page and no snapshot.
  document.body.innerHTML = ""
  dropPrefetched()
  await vi.advanceTimersByTimeAsync(PRELOAD_DELAY)
  await settle()
  for (const key of [...snapshots.keys()]) snapshots.delete(key)
  vi.clearAllTimers()
  vi.useRealTimers()
  vi.unstubAllGlobals()
  vi.clearAllMocks()
  vi.restoreAllMocks()
})

describe("phem_prefetch", () => {
  it("loads the page of a mount link one time, as a marked preload, and caches it", async () => {
    preloadLinks(document.body)
    preloadLinks(document.body)
    await settle()

    expect(requests).toHaveLength(1)
    expect(requests[0].url).toBe(`${origin}/cart#top`)
    expect(requests[0].options.headers[PRELOAD_HEADER]).toBe("1")
    expect(requests[0].options.headers["X-Sec-Purpose"]).toBe("prefetch")
    expect(snapshots.get(`${origin}/cart`).html).toBe(pages["/cart"])
    expect(snapshots.get(`${origin}/cart`).element.hasAttribute(PRELOADED)).toBe(true)
  })

  it("does not load a page again when the cache of Turbo dropped it", async () => {
    preloadLinks(document.body)
    await settle()
    snapshots.clear()

    preloadLinks(document.body)
    await settle()

    expect(requests).toHaveLength(1)
  })

  it("ignores a mount link with no href, and a link to another site", async () => {
    document.body.innerHTML = `
      <a data-phem-prefetch="mount">No link</a>
      <a href="https://example.com/cart" data-phem-prefetch="mount">Other site</a>
      <div data-turbo="false"><a href="/cart" data-phem-prefetch="mount">No Turbo</a></div>
    `

    expect(() => preloadLinks(document.body)).not.toThrow()
    await settle()

    expect(requests).toHaveLength(0)
  })

  it("keeps the snapshot of a visit", async () => {
    snapshots.set(`${origin}/cart`, { html: "visited" })

    preloadLinks(document.body)
    await settle()

    expect(requests).toHaveLength(0)
    expect(snapshots.get(`${origin}/cart`)).toEqual({ html: "visited" })
  })

  it("does not keep an error page", async () => {
    pages = {}

    preloadLinks(document.body)
    await settle()

    expect(requests).toHaveLength(1)
    expect(snapshots.size).toBe(0)
  })

  it("drops the snapshots that it cached, and loads them again after the events stop", async () => {
    preloadLinks(document.body)
    await settle()

    dropPrefetched()

    expect(snapshots.size).toBe(0)

    // The links load their pages at the end of the wait only.
    preloadLinks(document.body)
    await vi.advanceTimersByTimeAsync(PRELOAD_DELAY - 1)
    dropPrefetched()
    await vi.advanceTimersByTimeAsync(PRELOAD_DELAY - 1)
    await settle()

    expect(requests).toHaveLength(1)

    await vi.advanceTimersByTimeAsync(1)
    await settle()

    expect(requests).toHaveLength(2)
    expect(snapshots.has(`${origin}/cart`)).toBe(true)
  })

  it("does not keep a page that loaded while the data changed", async () => {
    held = []
    preloadLinks(document.body)
    await settle()

    dropPrefetched()
    held.shift()()
    await settle()

    expect(snapshots.size).toBe(0)
  })

  it("gets the page again when Turbo restores a preload as the page, after the dispatch of turbo:load", async () => {
    document.body.setAttribute(PRELOADED, "")

    try {
      expect(isPreloadedPage()).toBe(true)
      document.dispatchEvent(new Event("turbo:load"))

      // Turbo forgets its current visit when the dispatch ends.
      expect(visit).not.toHaveBeenCalled()

      await vi.advanceTimersByTimeAsync(0)
    } finally {
      document.body.removeAttribute(PRELOADED)
    }

    expect(visit).toHaveBeenCalledWith(window.location.href, { action: "replace" })
    expect(requests).toHaveLength(0)
  })

  it("keeps a preload that Turbo shows as a preview", () => {
    document.body.setAttribute(PRELOADED, "")
    document.documentElement.setAttribute("data-turbo-preview", "")

    try {
      expect(isPreloadedPage()).toBe(false)
    } finally {
      document.body.removeAttribute(PRELOADED)
      document.documentElement.removeAttribute("data-turbo-preview")
    }
  })

  it("sends a GET request on the link under the pointer, so Turbo drops the page that it prefetched", () => {
    const link = document.getElementById("docs")
    const requests = []
    const listener = (event) => requests.push(event)
    document.addEventListener("turbo:before-fetch-request", listener)
    vi.spyOn(document, "querySelector").mockImplementation((selector) => (selector === "a[href]:hover" ? link : null))

    try {
      dropPrefetched()
    } finally {
      document.removeEventListener("turbo:before-fetch-request", listener)
    }

    expect(requests).toHaveLength(1)
    expect(requests[0].target).toBe(link)
    expect(requests[0].detail.fetchOptions.method).toBe("GET")
    expect(requests[0].detail.url.href).toBe(window.location.href)
  })
})
