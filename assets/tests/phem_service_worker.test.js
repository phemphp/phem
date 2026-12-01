// @vitest-environment node
import { readFileSync } from "node:fs"
import vm from "node:vm"
import { beforeEach, describe, expect, it, vi } from "vitest"

// The service worker is a classic script: it runs here in a context with a fake `self`, a fake
// Cache Storage and a fake `fetch`, after the line of options that Phem\Pwa\ServiceWorkerScript
// puts on top.
const SOURCE = readFileSync(new URL("../dist/phem_service_worker.js", import.meta.url), "utf8")
const ORIGIN = "https://shop.example"

class FakeCache {
  entries = new Map()

  async match(request) {
    return this.entries.get(urlOf(request))?.clone()
  }

  async put(request, response) {
    this.entries.set(urlOf(request), response)
  }

  async delete(request) {
    return this.entries.delete(urlOf(request))
  }

  async keys() {
    return [...this.entries.keys()].map((url) => ({ url }))
  }
}

class FakeCaches {
  stores = new Map()

  async open(name) {
    if (!this.stores.has(name)) this.stores.set(name, new FakeCache())

    return this.stores.get(name)
  }

  async keys() {
    return [...this.stores.keys()]
  }

  async delete(name) {
    return this.stores.delete(name)
  }
}

// The path of a request or of a URL that the worker fetches.
function pathOf(request) {
  return new URL(urlOf(request)).pathname
}

function urlOf(request) {
  return new URL(typeof request === "string" ? request : request.url, ORIGIN).href
}

// A response of the origin. A Response of Node has the type "default".
function basic(body, { status = 200, headers = {}, redirected = false } = {}) {
  const response = new Response(body, { status, headers: { "Content-Type": "text/html; charset=UTF-8", ...headers } })
  Object.defineProperty(response, "type", { value: "basic" })
  Object.defineProperty(response, "redirected", { value: redirected })
  const clone = response.clone.bind(response)
  response.clone = () => basic(clone().body, { status, headers: Object.fromEntries(response.headers), redirected })

  return response
}

// A navigation cannot be a Request of Node (mode "navigate"): the worker reads these members only.
function page(path, { mode = "navigate", accept = "text/html", headers = {}, method = "GET" } = {}) {
  return { url: new URL(path, ORIGIN).href, method, mode, headers: new Headers({ Accept: accept, ...headers }) }
}

let worker

function start(options = {}) {
  const listeners = {}
  const caches = new FakeCaches()
  const fetch = vi.fn(async () => basic("<p>network</p>"))
  const self = {
    location: new URL(`${ORIGIN}/sw.js`),
    addEventListener: (type, listener) => (listeners[type] = listener),
    skipWaiting: vi.fn(async () => {}),
    clients: { claim: vi.fn(async () => {}) },
  }

  const PHEM_PWA = {
    version: "v1",
    scope: "/",
    offlinePage: "/offline",
    precache: ["/offline"],
    cachePages: false,
    maxPages: 50,
    cacheAssets: true,
    assetsPrefix: "/assets/",
    exclude: ["/manifest.webmanifest", "/sw.js"],
    ...options,
  }

  vm.runInNewContext(SOURCE, { self, caches, fetch, URL, Headers, Response, Promise, Set, Math, PHEM_PWA, console })
  worker = { listeners, caches, fetch, self }

  return worker
}

// Dispatches an event to the worker. Gives the response of a fetch (undefined when the worker
// lets the browser handle the request), after the work that the worker waits for.
async function dispatch(type, request) {
  const waits = []
  let response
  const event = { request, waitUntil: (promise) => waits.push(promise), respondWith: (promise) => (response = promise) }

  worker.listeners[type](event)
  const result = response === undefined ? undefined : await response.catch((error) => error)
  await Promise.all(waits)
  // A wait can add another wait (the cache of a page, then its trim).
  await Promise.all(waits)

  return result
}

async function cached(name, path) {
  return (await worker.caches.stores.get(name)?.match(path))?.text()
}

beforeEach(() => start())

describe("install and activate", () => {
  it("keeps the offline page and the precache, then takes the place of the old worker", async () => {
    start({ precache: ["/offline", "/"] })

    await dispatch("install")

    expect(await cached("phem-pwa-precache-v1", "/offline")).toBe("<p>network</p>")
    expect(await cached("phem-pwa-precache-v1", "/")).toBe("<p>network</p>")
    expect(worker.self.skipWaiting).toHaveBeenCalled()
  })

  it("does not install when a page of the precache fails", async () => {
    worker.fetch.mockResolvedValue(basic("Not found", { status: 404 }))

    await expect(dispatch("install")).rejects.toThrow('The service worker cannot get "/offline": 404.')
    expect(worker.self.skipWaiting).not.toHaveBeenCalled()
  })

  it("keeps a redirected page with no redirect, so it can answer a navigation", async () => {
    worker.fetch.mockResolvedValueOnce(basic("<p>offline</p>", { redirected: true }))

    await dispatch("install")

    const kept = await worker.caches.stores.get("phem-pwa-precache-v1").match("/offline")
    expect(kept.redirected).toBe(false)
    expect(await kept.text()).toBe("<p>offline</p>")
  })

  it("keeps no private page in the precache, except the offline page", async () => {
    start({ precache: ["/offline", "/"] })
    const private_ = { headers: { "X-Phem-Pwa-Cache": "no" } }

    // The precache of an earlier start, when the user was anonymous.
    await (await worker.caches.open("phem-pwa-precache-v1")).put("/", basic("<p>anonymous</p>"))

    // The worker starts when the user is logged in: the first page gets the precache again.
    worker.fetch
      .mockResolvedValueOnce(basic("<p>a</p>"))
      .mockResolvedValueOnce(basic("<p>private offline</p>", private_))
      .mockResolvedValueOnce(basic("<p>private</p>", private_))
    await dispatch("fetch", page("/a"))

    expect(await cached("phem-pwa-precache-v1", "/")).toBeUndefined()
    expect(await cached("phem-pwa-precache-v1", "/offline")).toBe("<p>private offline</p>")
  })

  it("keeps no page of the precache when one fails", async () => {
    start({ precache: ["/offline", "/"] })
    worker.fetch.mockResolvedValueOnce(basic("<p>offline</p>")).mockResolvedValueOnce(basic("Error", { status: 500 }))

    await expect(dispatch("install")).rejects.toThrow('"/": 500')
    expect(await cached("phem-pwa-precache-v1", "/offline")).toBeUndefined()
  })

  it("removes the precache of the other versions and the caches that are off", async () => {
    start({ cacheAssets: false })
    for (const name of ["phem-pwa-precache-v0", "phem-pwa-precache-v1", "phem-pwa-pages", "phem-pwa-assets", "app-cache"]) {
      await worker.caches.open(name)
    }

    await dispatch("activate")

    expect(await worker.caches.keys()).toEqual(["phem-pwa-precache-v1", "app-cache"])
    expect(worker.self.clients.claim).toHaveBeenCalled()
  })
})

describe("the requests that go to the network", () => {
  it.each([
    ["an event", page("/cart", { method: "POST", headers: { "X-Phem-Event": "1" } })],
    ["a GET event", page("/cart", { mode: "cors", accept: "application/json", headers: { "X-Phem-Event": "1" } })],
    ["an upload", page("/cart", { mode: "cors", headers: { "X-Phem-Upload": "1" } })],
    ["the Mercure stream", page("/.well-known/mercure?topic=a", { mode: "cors", accept: "text/event-stream" })],
    ["another origin", page("https://cdn.example/app.css", { mode: "cors", accept: "text/css" })],
    ["the manifest", page("/manifest.webmanifest", { mode: "cors", accept: "*/*" })],
    ["a JSON request", page("/api/items", { mode: "cors", accept: "application/json" })],
    ["a range of a video", page("/assets/intro-1a2b.mp4", { mode: "no-cors", accept: "*/*", headers: { Range: "bytes=0-" } })],
  ])("%s", async (_, request) => {
    expect(await dispatch("fetch", request)).toBeUndefined()
  })

  it("a page out of the scope", async () => {
    start({ scope: "/app/" })

    expect(await dispatch("fetch", page("/admin"))).toBeUndefined()
  })
})

describe("the pages", () => {
  it("come from the network, with no copy by default", async () => {
    const response = await dispatch("fetch", page("/products"))

    expect(await response.text()).toBe("<p>network</p>")
    expect(worker.caches.stores.has("phem-pwa-pages")).toBe(false)
  })

  it("show the offline page when the network fails", async () => {
    worker.fetch.mockResolvedValueOnce(basic("<p>offline</p>"))
    await dispatch("install")
    worker.fetch.mockRejectedValue(new TypeError("Failed to fetch"))

    const response = await dispatch("fetch", page("/products"))

    expect(await response.text()).toBe("<p>offline</p>")
  })

  it("fail as with no worker, with no offline page", async () => {
    start({ offlinePage: null, precache: [] })
    worker.fetch.mockRejectedValue(new TypeError("Failed to fetch"))

    expect(await dispatch("fetch", page("/products"))).toBeInstanceOf(TypeError)
  })

  it("keep a copy of each page with cachePages, for a navigation and a Turbo visit", async () => {
    start({ cachePages: true })
    worker.fetch.mockResolvedValueOnce(basic("<p>offline</p>"))
    await dispatch("install")
    worker.fetch.mockResolvedValueOnce(basic("<p>products</p>"))
    await dispatch("fetch", page("/products"))
    worker.fetch.mockRejectedValue(new TypeError("Failed to fetch"))

    const visit = page("/products", { mode: "cors", accept: "text/vnd.turbo-stream.html, text/html, application/xhtml+xml" })

    expect(await (await dispatch("fetch", visit)).text()).toBe("<p>products</p>")
    expect(await (await dispatch("fetch", page("/other"))).text()).toBe("<p>offline</p>")
  })

  it("keep no page that the server does not let the browser store", async () => {
    start({ cachePages: true })

    worker.fetch.mockResolvedValueOnce(basic("<p>secret</p>", { headers: { "Cache-Control": "no-store, private" } }))
    await dispatch("fetch", page("/account"))
    worker.fetch.mockResolvedValueOnce(basic("Error", { status: 500 }))
    await dispatch("fetch", page("/broken"))
    worker.fetch.mockResolvedValueOnce(basic("<p>login</p>", { redirected: true }))
    await dispatch("fetch", page("/orders"))
    worker.fetch.mockResolvedValueOnce(basic("{}", { headers: { "Content-Type": "application/json" } }))
    await dispatch("fetch", page("/data"))

    expect(await (await worker.caches.open("phem-pwa-pages")).keys()).toEqual([])
  })

  it("keep no page that used the session, unless the server lets the worker keep it", async () => {
    start({ cachePages: true })
    worker.fetch.mockResolvedValueOnce(basic("<p>offline</p>"))
    await dispatch("install")

    worker.fetch.mockResolvedValueOnce(basic("<p>account</p>", { headers: { "X-Phem-Pwa-Cache": "no" } }))
    await dispatch("fetch", page("/account"))
    worker.fetch.mockResolvedValueOnce(basic("<p>notes</p>"))
    await dispatch("fetch", page("/notes"))

    expect((await (await worker.caches.open("phem-pwa-pages")).keys()).map(({ url }) => new URL(url).pathname)).toEqual(["/notes"])

    worker.fetch.mockRejectedValue(new TypeError("Failed to fetch"))

    expect(await (await dispatch("fetch", page("/account"))).text()).toBe("<p>offline</p>")
    expect(await (await dispatch("fetch", page("/notes"))).text()).toBe("<p>notes</p>")
  })

  it("remove the older copy of a page that the server does not let the worker keep any more", async () => {
    start({ cachePages: true })
    worker.fetch.mockResolvedValueOnce(basic("<p>offline</p>"))
    await dispatch("install")

    // An anonymous visit keeps a copy. After the login, the page used the session.
    worker.fetch.mockResolvedValueOnce(basic("<p>anonymous</p>"))
    await dispatch("fetch", page("/dashboard"))
    worker.fetch.mockResolvedValueOnce(basic("<p>private</p>", { headers: { "X-Phem-Pwa-Cache": "no" } }))
    await dispatch("fetch", page("/dashboard"))

    expect(await (await worker.caches.open("phem-pwa-pages")).keys()).toEqual([])

    worker.fetch.mockRejectedValue(new TypeError("Failed to fetch"))

    expect(await (await dispatch("fetch", page("/dashboard"))).text()).toBe("<p>offline</p>")
  })

  it("keep the copy of a Turbo visit when a full load sends no-store (a streamed page)", async () => {
    start({ cachePages: true })
    worker.fetch.mockResolvedValueOnce(basic("<p>offline</p>"))
    await dispatch("install")

    worker.fetch.mockResolvedValueOnce(basic("<p>turbo</p>"))
    await dispatch("fetch", page("/feed"))
    worker.fetch.mockResolvedValueOnce(basic("<p>streamed</p>", { headers: { "Cache-Control": "no-store, private" } }))
    await dispatch("fetch", page("/feed"))

    worker.fetch.mockRejectedValue(new TypeError("Failed to fetch"))

    expect(await (await dispatch("fetch", page("/feed"))).text()).toBe("<p>turbo</p>")
  })

  it("read the header of the server with no case and no spaces, and only the value no", async () => {
    start({ cachePages: true })
    worker.fetch.mockResolvedValueOnce(basic("<p>offline</p>"))
    await dispatch("install")

    for (const [path, value] of [["/a", "No"], ["/b", " no "], ["/c", "yes"], ["/d", "nostore"]]) {
      worker.fetch.mockResolvedValueOnce(basic(`<p>${path}</p>`, { headers: { "X-Phem-Pwa-Cache": value } }))
      await dispatch("fetch", page(path))
    }

    expect((await (await worker.caches.open("phem-pwa-pages")).keys()).map(({ url }) => new URL(url).pathname)).toEqual(["/c", "/d"])
  })

  it("keep at most maxPages, the newest ones", async () => {
    start({ cachePages: true, maxPages: 2 })

    for (const path of ["/a", "/b", "/a", "/c"]) await dispatch("fetch", page(path))

    expect((await (await worker.caches.open("phem-pwa-pages")).keys()).map(({ url }) => new URL(url).pathname)).toEqual(["/a", "/c"])
  })

  it("get the precache again one time after a start of the worker", async () => {
    worker.fetch.mockResolvedValue(basic("<p>new</p>"))

    await dispatch("fetch", page("/a"))
    await dispatch("fetch", page("/b"))

    expect(await cached("phem-pwa-precache-v1", "/offline")).toBe("<p>new</p>")
    expect(worker.fetch.mock.calls.map(([request]) => pathOf(request))).toEqual(["/a", "/offline", "/b"])
  })
})

describe("the assets", () => {
  it("come from the cache after the first load", async () => {
    const request = page("/assets/app-3f2a1c.js", { mode: "no-cors", accept: "*/*" })
    worker.fetch.mockResolvedValueOnce(basic("console.log(1)", { headers: { "Content-Type": "text/javascript" } }))

    expect(await (await dispatch("fetch", request)).text()).toBe("console.log(1)")
    expect(await (await dispatch("fetch", request)).text()).toBe("console.log(1)")
    expect(worker.fetch).toHaveBeenCalledTimes(1)
  })

  it("remove the files that no page loaded for the longest time", async () => {
    const asset = (path) => page(path, { mode: "no-cors", accept: "*/*" })
    worker.fetch.mockImplementation(async () => basic("x", { headers: { "Content-Type": "text/javascript" } }))

    for (let i = 0; i < 500; i++) await dispatch("fetch", asset(`/assets/file-${i}.js`))
    // A page loads the first file again, then a new file.
    await dispatch("fetch", asset("/assets/file-0.js"))
    await dispatch("fetch", asset("/assets/new.js"))

    const paths = (await (await worker.caches.open("phem-pwa-assets")).keys()).map(({ url }) => new URL(url).pathname)
    expect(paths).toHaveLength(500)
    expect(paths).toContain("/assets/file-0.js")
    expect(paths).not.toContain("/assets/file-1.js")
    expect(paths.slice(-2)).toEqual(["/assets/file-0.js", "/assets/new.js"])
  })

  it("go to the network with cacheAssets off", async () => {
    start({ cacheAssets: false })

    expect(await dispatch("fetch", page("/assets/app-3f2a1c.js", { mode: "no-cors", accept: "*/*" }))).toBeUndefined()
  })
})
