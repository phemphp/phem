import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import PhemController from "../dist/phem_controller.js"
import { page, resetHot } from "../dist/phem_hot.js"
import { answer, mount } from "./support.js"

// A redirect and a reload are Turbo visits: jsdom cannot load a page.
vi.mock("@hotwired/turbo", async (original) => ({ ...(await original()), visit: vi.fn() }))

const URL = "http://127.0.0.1:35729/0123456789abcdef0123456789abcdef"
const HASH = "a".repeat(32)

// The EventSource of the watcher: a test sends its messages and errors.
class FakeSource extends EventTarget {
  static CONNECTING = 0
  static OPEN = 1
  static CLOSED = 2
  static all = []

  constructor(url) {
    super()
    this.url = url
    this.readyState = FakeSource.CONNECTING
    FakeSource.all.push(this)
  }

  open() {
    this.readyState = FakeSource.OPEN
    this.dispatchEvent(new Event("open"))
  }

  send(message) {
    this.dispatchEvent(new MessageEvent("message", { data: JSON.stringify(message) }))
  }

  fail(state = FakeSource.CONNECTING) {
    this.readyState = state
    this.dispatchEvent(new Event("error"))
  }

  close() {
    this.readyState = FakeSource.CLOSED
  }
}

// The channels of all the tabs, in this one jsdom window (see phem_tab_sync.test.js).
class FakeChannel extends EventTarget {
  static open = new Set()

  constructor(name) {
    super()
    this.name = name
    FakeChannel.open.add(this)
  }

  postMessage(data) {
    for (const channel of FakeChannel.open) {
      if (channel === this || channel.name !== this.name) continue

      setTimeout(() => channel.dispatchEvent(new MessageEvent("message", { data: structuredClone(data) })), 0)
    }
  }

  close() {
    FakeChannel.open.delete(this)
  }
}

// The Web Locks of the browser: `held` is a lock of another tab, so this tab waits for it.
function fakeLocks(held = false) {
  const waiting = []
  const locks = {
    // The promise of the lock that this tab holds.
    held: null,
    request(_name, options, callback) {
      if (!held) return (locks.held = Promise.resolve(callback()))

      return new Promise((resolve, reject) => {
        waiting.push(() => resolve(callback()))
        options.signal?.addEventListener("abort", () => reject(new DOMException("aborted", "AbortError")))
      })
    },
    // The other tab closes: this tab gets the lock.
    release: () => waiting.splice(0).forEach((grant) => grant()),
  }
  // jsdom has no Web Locks. A copy of `navigator` would lose `onLine`: the page would be offline.
  Object.defineProperty(navigator, "locks", { value: locks, configurable: true })

  return locks
}

let application
let visibility = "visible"

beforeAll(() => {
  application = Application.start()
  application.register("phem", PhemController)
})

beforeEach(() => {
  vi.stubGlobal("fetch", vi.fn())
  vi.stubGlobal("EventSource", FakeSource)
  vi.stubGlobal("BroadcastChannel", FakeChannel)
  vi.spyOn(document, "visibilityState", "get").mockImplementation(() => visibility)
  visibility = "visible"
  fakeLocks()
})

afterEach(() => {
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
  document.body.innerHTML = ""
  document.head.innerHTML = ""
  resetHot()
  delete navigator.locks
  FakeSource.all = []
  FakeChannel.open.clear()
})

const PAGE = `<p id="label">v1</p>`
const hot = (id = 3) => `data-phem-hot-value='${JSON.stringify({ url: URL, run: "r1", id, document: HASH })}'`
const json = (data, status = 200) => fetch.mockResolvedValueOnce(new Response(JSON.stringify(data), { status, headers: { "Content-Type": "application/json" } }))
const body = (n) => JSON.parse(fetch.mock.calls[n][1].body)
const source = () => vi.waitFor(() => FakeSource.all.at(-1) ?? Promise.reject(new Error("no EventSource")))
// A refresh dispatches no `phem:done`: the tests wait for its effect.
const label = (text) => vi.waitFor(() => expect(document.querySelector("#label").textContent).toBe(text))
const build = (id, ok = true) => ({ type: "build", run: "r1", id, ok, errors: ok ? 0 : 2, warnings: 0 })

describe("the hot reload", () => {
  it("connects only when the page has the value", async () => {
    await mount(PAGE)
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(FakeSource.all).toEqual([])
  })

  it("renders the page again with its state after a build", async () => {
    await mount(PAGE, hot())
    const stream = await source()
    expect(stream.url).toBe(URL)

    json(answer('<p id="label">v2</p>'))
    stream.send(build(4))
    stream.send({ type: "code", run: "r1", id: 5 })
    await label("v2")

    expect(fetch).toHaveBeenCalledOnce()
    expect(body(0).handler).toBeNull()
    expect(body(0).event).toMatchObject({ type: "refresh", refresh: true, hot: true, document: HASH })
    expect(body(0).stale).toEqual(["c1"])
  })

  it("sends the items of the feeds again", async () => {
    await mount(`<ul id="c1-messages" data-phem-feed><li id="c1-messages-1" data-phem-item="t1">One</li><li id="c1-messages-2" data-phem-item="t2">Two</li></ul>`, hot())
    const stream = await source()

    json(answer(""))
    stream.send({ type: "assets", run: "r1", id: 4 })
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledOnce())

    expect(body(0).feeds).toEqual([
      { feed: "c1-messages", token: "t1", op: "update" },
      { feed: "c1-messages", token: "t2", op: "update" },
    ])
  })

  it("does nothing after a failed build", async () => {
    await mount(PAGE, hot())
    const stream = await source()
    const warn = vi.spyOn(console, "warn").mockImplementation(() => {})

    stream.send(build(4, false))
    // A later build proves that the page got the failed one first.
    json(answer('<p id="label">v2</p>'))
    stream.send(build(5))
    await label("v2")

    expect(warn).toHaveBeenCalledWith("[phem] hot reload: the build failed: 2 error(s), 0 warning(s): see the phemc output")
    expect(fetch).toHaveBeenCalledOnce()
  })

  it("renders again after a hello with a newer build than the page", async () => {
    await mount(PAGE, hot(3))
    const stream = await source()

    // The page has the last build: nothing.
    stream.send({ type: "hello", run: "r1", id: 3 })
    // A build after the render of the page, before the connection.
    json(answer('<p id="label">v2</p>'))
    stream.send({ type: "hello", run: "r1", id: 4 })
    await label("v2")

    expect(fetch).toHaveBeenCalledOnce()
  })

  it("renders again after a hello of another run of the watcher", async () => {
    await mount(PAGE, hot(3))
    const stream = await source()

    json(answer('<p id="label">v2</p>'))
    stream.send({ type: "hello", run: "r2", id: 1 })
    await label("v2")

    expect(fetch).toHaveBeenCalledOnce()
  })

  it("waits until a hidden page is visible", async () => {
    await mount(PAGE, hot())
    const stream = await source()
    visibility = "hidden"

    stream.send(build(4))
    stream.send(build(5))
    // A message after the wait of the first ones.
    await new Promise((resolve) => setTimeout(resolve, 100))
    expect(fetch).not.toHaveBeenCalled()

    json(answer('<p id="label">v2</p>'))
    visibility = "visible"
    document.dispatchEvent(new Event("visibilitychange"))
    await label("v2")

    expect(fetch).toHaveBeenCalledOnce()
  })

  it("keeps the page after a render error, and logs the profiler link", async () => {
    await mount(PAGE, hot())
    const stream = await source()
    const warn = vi.spyOn(console, "warn").mockImplementation(() => {})

    fetch.mockResolvedValueOnce(new Response("Error", { status: 500, headers: { "X-Debug-Token-Link": "/_profiler/abc" } }))
    stream.send(build(4))
    await vi.waitFor(() => expect(warn).toHaveBeenCalledWith("[phem] hot reload: the render failed (500)", "/_profiler/abc"))

    expect(document.querySelector("[data-phem-error]")).toBeNull()
    expect(document.querySelector("#label").textContent).toBe("v1")
  })

  it("tells why the page loads again", async () => {
    await mount(PAGE, hot())
    const stream = await source()
    const warn = vi.spyOn(console, "warn").mockImplementation(() => {})
    const reload = vi.spyOn(PhemController.prototype, "reload").mockImplementation(() => {})

    json({ reload: true, reason: "The state of <App\\Ui\\Signup> that the browser sent does not fit the class: …" }, 409)
    stream.send(build(4))
    await vi.waitFor(() => expect(reload).toHaveBeenCalledOnce())

    expect(warn).toHaveBeenCalledWith("[phem] hot reload: the page loads again: The state of <App\\Ui\\Signup> that the browser sent does not fit the class: …")
    expect(reload).toHaveBeenCalledOnce()
  })

  it("stops at once when the watcher refuses the connection", async () => {
    await mount(PAGE, hot())
    const stream = await source()
    const warn = vi.spyOn(console, "warn").mockImplementation(() => {})

    stream.fail(FakeSource.CLOSED)

    expect(warn).toHaveBeenCalledWith("[phem] hot reload: phemc watch is not at its address any more. Load the page once to connect again.")
  })

  it("stops after a minute of errors", async () => {
    await mount(PAGE, hot())
    const stream = await source()
    const warn = vi.spyOn(console, "warn").mockImplementation(() => {})
    const now = vi.spyOn(Date, "now").mockReturnValue(1000)

    stream.fail()
    now.mockReturnValue(31000)
    stream.fail()
    expect(stream.readyState).toBe(FakeSource.CONNECTING)

    // A connection again: the time starts again.
    stream.open()
    now.mockReturnValue(62000)
    stream.fail()
    expect(stream.readyState).toBe(FakeSource.CONNECTING)

    now.mockReturnValue(122000)
    stream.fail()
    expect(stream.readyState).toBe(FakeSource.CLOSED)
    expect(warn).toHaveBeenCalledOnce()
  })
})

describe("the tabs of the hot reload", () => {
  it("tells the other tabs of each message", async () => {
    const tab = new FakeChannel("phem-hot")
    const messages = []
    tab.addEventListener("message", (event) => event.data.message && messages.push(event.data))
    await mount(PAGE, hot())
    const stream = await source()

    json(answer(""))
    stream.send(build(4))

    await vi.waitFor(() => expect(messages).toEqual([{ url: URL, message: build(4) }]))
  })

  it("tells a tab that joins the last message", async () => {
    const tab = new FakeChannel("phem-hot")
    const messages = []
    tab.addEventListener("message", (event) => event.data.message && messages.push(event.data))
    await mount(PAGE, hot())
    const stream = await source()
    json(answer(""))
    stream.send(build(4))
    await vi.waitFor(() => expect(messages).toHaveLength(1))

    tab.postMessage({ url: URL, ask: true })

    await vi.waitFor(() => expect(messages.at(-1)).toEqual({ url: URL, message: { type: "hello", run: "r1", id: 4 } }))
  })

  it("asks for the last message when it joins, and renders again when it missed a build", async () => {
    fakeLocks(true)
    const tab = new FakeChannel("phem-hot")
    // The tab with the connection got build 4 after the render of this page (build 3).
    tab.addEventListener("message", (event) => {
      if (event.data.ask) tab.postMessage({ url: URL, message: { type: "hello", run: "r1", id: 4 } })
    })

    json(answer('<p id="label">v2</p>'))
    await mount(PAGE, hot(3))

    await label("v2")
    expect(FakeSource.all).toEqual([])
  })

  it("lets another tab take the connection when it stops trying", async () => {
    const locks = fakeLocks()
    await mount(PAGE, hot())
    const stream = await source()
    vi.spyOn(console, "warn").mockImplementation(() => {})
    let released = false
    locks.held.then(() => (released = true))

    stream.fail(FakeSource.CLOSED)

    await vi.waitFor(() => expect(released).toBe(true))
  })

  it("closes the connection when no root is left", async () => {
    await mount(PAGE, hot())
    const stream = await source()

    document.body.innerHTML = ""

    await vi.waitFor(() => expect(stream.readyState).toBe(FakeSource.CLOSED), { timeout: 3000 })
  })

  it("gets the messages from the tab that holds the connection, and takes it when that tab closes", async () => {
    const locks = fakeLocks(true)
    const tab = new FakeChannel("phem-hot")
    await mount(PAGE, hot())
    await new Promise((resolve) => setTimeout(resolve, 0))
    expect(FakeSource.all).toEqual([])

    json(answer('<p id="label">v2</p>'))
    tab.postMessage({ url: URL, message: build(4) })
    await label("v2")

    locks.release()
    expect((await source()).url).toBe(URL)
  })
})

describe("the document of a hot refresh", () => {
  const ROOT = (attributes = hot()) => `<div id="phem-root" data-controller="phem" data-phem-state-value="{}" data-phem-signature-value="s1" ${attributes}><phem-c data-phem-c="c1">${PAGE}</phem-c></div>`

  async function mountDocument(head, after = "") {
    document.head.innerHTML = head
    document.body.innerHTML = `${ROOT()}${after}`
    await new Promise((resolve) => setTimeout(resolve, 0))

    return source()
  }

  const DOC = (head, after = "") => `<!DOCTYPE html><html><head>${head}</head><body><phem-root></phem-root>${after}</body></html>`

  it("morphs the body around the root element", async () => {
    const stream = await mountDocument("", `<footer id="footer">One</footer>`)
    const root = document.querySelector("#phem-root")

    json(answer('<p id="label">v2</p>', {}, { document: DOC("", `<footer id="footer">Two</footer><aside>New</aside>`), documentHash: "b".repeat(32) }))
    stream.send(build(4))
    await vi.waitFor(() => expect(document.querySelector("#footer").textContent).toBe("Two"))

    expect(document.querySelector("aside").textContent).toBe("New")
    expect(document.querySelector("#phem-root")).toBe(root)
    await label("v2")
    expect(document.querySelector("phem-root")).toBeNull()

    // The next hot refresh sends the new hash.
    json(answer('<p id="label">v2</p>'))
    stream.send(build(5))
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(2))
    expect(body(1).event.document).toBe("b".repeat(32))
  })

  it("loads a new stylesheet before it removes the old one", async () => {
    const stream = await mountDocument(`<link rel="stylesheet" href="/app-1.css">`)
    const old = document.head.querySelector("link")

    json(answer(PAGE, {}, { document: DOC(`<link rel="stylesheet" href="/app-2.css">`), documentHash: "b".repeat(32) }))
    stream.send(build(4))
    const next = await vi.waitFor(() => document.head.querySelector('link[href="/app-2.css"]') ?? Promise.reject(new Error("no new link")))

    expect(old.isConnected).toBe(true)
    next.dispatchEvent(new Event("load"))
    await vi.waitFor(() => expect(old.isConnected).toBe(false))
    expect([...document.head.querySelectorAll("link")]).toEqual([next])
  })

  it("loads the page again after a change of the JavaScript", async () => {
    const reload = vi.spyOn(page, "reload").mockImplementation(() => {})
    vi.spyOn(console, "info").mockImplementation(() => {})
    const map = (app) => `<script type="importmap">${JSON.stringify({ imports: { app, "/assets/app.css": "data:application/javascript," } })}</script>`
    const stream = await mountDocument(map("/assets/app-1.js"))

    json(answer(PAGE, {}, { document: DOC(map("/assets/app-2.js")), documentHash: "b".repeat(32) }))
    stream.send(build(4))

    await vi.waitFor(() => expect(reload).toHaveBeenCalledOnce())
  })

  it("does not load the page again after a change of a CSS entry of the import map", async () => {
    const reload = vi.spyOn(page, "reload").mockImplementation(() => {})
    const map = (css) => `<script type="importmap">${JSON.stringify({ imports: { app: "/assets/app-1.js", [css]: "data:application/javascript," } })}</script>`
    const stream = await mountDocument(map("/assets/app-1.css"))

    // The new footer proves that the page got the document.
    json(answer(PAGE, {}, { document: DOC(map("/assets/app-2.css"), `<footer id="footer">Two</footer>`), documentHash: "b".repeat(32) }))
    stream.send(build(4))
    await vi.waitFor(() => expect(document.querySelector("#footer")?.textContent).toBe("Two"))

    expect(reload).not.toHaveBeenCalled()
  })

  it("keeps the elements that a script or the server added after the render", async () => {
    const reload = vi.spyOn(page, "reload").mockImplementation(() => {})
    const stream = await mountDocument(`<link rel="modulepreload" href="/assets/page.js" data-phem-head="">`, `<footer id="footer">One</footer>`)
    // A modal route, the web debug toolbar, and the lock of a modal.
    const dialog = document.createElement("dialog")
    document.body.prepend(dialog)
    document.body.insertAdjacentHTML("beforeend", `<script>Sfjs.loadToolbar("abc")</script><div class="sf-toolbar">Toolbar</div>`)
    const toolbar = document.querySelector(".sf-toolbar")
    document.body.style.pointerEvents = "none"

    json(answer(PAGE, {}, { document: DOC("", `<footer id="footer">Two</footer>`), documentHash: "b".repeat(32) }))
    stream.send(build(4))
    await vi.waitFor(() => expect(document.querySelector("#footer").textContent).toBe("Two"))

    expect(reload).not.toHaveBeenCalled()
    expect(document.body.firstElementChild).toBe(dialog)
    expect(toolbar.isConnected).toBe(true)
    expect(document.querySelector('script').textContent).toBe('Sfjs.loadToolbar("abc")')
    expect(document.body.style.pointerEvents).toBe("none")
    expect(dialog.hasAttribute("id")).toBe(false)
    expect(document.querySelector("#phem-root").textContent).toBe("v1")
  })

  it("removes what the previous document had, and keeps what a script added", async () => {
    const reload = vi.spyOn(page, "reload").mockImplementation(() => {})
    const head = `<link rel="stylesheet" href="/app-1.css"><script>window.inline = 1</script>`
    const stream = await mountDocument(head, `<aside>Old</aside><footer id="footer">One</footer>`)
    document.body.className = "light"
    document.body.style.pointerEvents = "none"
    const modal = document.createElement("link")
    Object.assign(modal, { rel: "stylesheet", href: "/modal.css" })
    document.head.append(modal)
    document.body.insertAdjacentHTML("beforeend", `<div data-phem-announcer role="status"></div>`)

    const previous = `<!DOCTYPE html><html><head>${head}</head><body class="light"><phem-root></phem-root><aside>Old</aside><footer id="footer">One</footer></body></html>`
    const next = `<!DOCTYPE html><html><head><link rel="stylesheet" href="/app-2.css" disabled>${head.replace("app-1", "app-2")}</head><body class="dark"><phem-root></phem-root><footer id="footer">Two</footer></body></html>`
    json(answer(PAGE, {}, { document: next, documentHash: "b".repeat(32), previousDocument: previous }))
    stream.send(build(4))
    const link = await vi.waitFor(() => document.head.querySelector('link[href="/app-2.css"]:not([disabled])') ?? Promise.reject(new Error("no new link")))
    link.dispatchEvent(new Event("load"))
    await vi.waitFor(() => expect(document.querySelector("#footer").textContent).toBe("Two"))

    expect(reload).not.toHaveBeenCalled()
    expect(document.querySelector("aside")).toBeNull()
    expect(document.querySelector("[data-phem-announcer]")).not.toBeNull()
    expect(document.body.className).toBe("dark")
    expect(document.body.style.pointerEvents).toBe("none")
    expect(document.head.querySelector('link[href="/app-1.css"]')).toBeNull()
    expect(modal.isConnected).toBe(true)
  })

  it("changes the other tags of the head, and keeps the tags of the page", async () => {
    const stream = await mountDocument(`<meta name="color-scheme" content="light"><template data-phem-head="0"><title>Old</title></template><title data-phem-head="">Page</title>`)

    json(answer(PAGE, {}, { document: DOC(`<meta name="color-scheme" content="dark"><template data-phem-head="0"><title>New</title></template>`), documentHash: "b".repeat(32) }))
    stream.send(build(4))
    await vi.waitFor(() => expect(document.title).toBe("New"))

    expect(document.head.querySelector('meta[name="color-scheme"]').content).toBe("dark")
    expect(document.head.querySelectorAll('meta[name="color-scheme"]')).toHaveLength(1)
    expect(document.title).toBe("New")
  })
})
