import { afterEach, beforeEach, describe, expect, it, vi } from "vitest"

// jsdom does not run Turbo: the mock keeps the calls, and its morph copies the new body.
const { turbo } = vi.hoisted(() => ({
  turbo: {
    cache: { exemptPageFromPreview: vi.fn() },
    morphBodyElements: vi.fn(),
    navigator: { currentVisit: null },
  },
}))

vi.mock("@hotwired/turbo", () => turbo)

const { PERSIST_HEADER, layoutMorphing, layoutStates, persistHeader, persistentElements, renewStates } = await import("../dist/phem_persist.js")

const origin = window.location.origin

function layout(state, { identity = "App\\Ui\\AppLayout", id = "", content = "Inbox" } = {}) {
  const value = state === null ? "" : ` data-phem-persist-state='${state}|1765000000.abc'`

  return `<div class="app"${id ? ` id="${id}"` : ""} data-phem-persist="${identity}"${value}><nav>Nav</nav><main>${content}</main></div>`
}

function body(html) {
  const el = document.createElement("body")
  el.innerHTML = html

  return el
}

// The `turbo:before-fetch-request` event of a GET request of Turbo. Turbo gives the requests of a
// frame the `Turbo-Frame` header.
function fetchRequest(url, { method = "GET", target = document.documentElement, frame = null } = {}) {
  const headers = { Accept: "text/html" }
  if (frame) headers["Turbo-Frame"] = frame
  const detail = { url: new URL(url, origin), fetchOptions: { method, headers }, resume() {} }
  target.dispatchEvent(new CustomEvent("turbo:before-fetch-request", { bubbles: true, cancelable: true, detail }))

  return detail.fetchOptions.headers
}

// The `turbo:before-render` event of a visit to `newBody`.
function beforeRender(newBody, action = "advance") {
  turbo.navigator.currentVisit = { action }
  const replace = vi.fn()
  const resume = vi.fn()
  const event = new CustomEvent("turbo:before-render", { cancelable: true, detail: { newBody, render: replace, resume, renderMethod: "replace" } })
  document.dispatchEvent(event)

  return { event, replace, resume }
}

beforeEach(() => {
  vi.stubGlobal("fetch", vi.fn())
  turbo.morphBodyElements.mockImplementation((current, next) => {
    // Idiomorph keeps the elements with the same id: the mock keeps the persistent element and
    // copies its attributes and content.
    const kept = [...current.querySelectorAll("[data-phem-persist]")]
    kept.forEach((el, i) => {
      const other = next.querySelectorAll("[data-phem-persist]")[i]
      for (const { name, value } of [...other.attributes]) el.setAttribute(name, value)
      el.innerHTML = other.innerHTML
    })
  })
})

afterEach(() => {
  document.body.innerHTML = ""
  document.head.querySelectorAll('meta[name="turbo-cache-control"]').forEach((m) => m.remove())
  turbo.navigator.currentVisit = null
  vi.unstubAllGlobals()
  vi.clearAllMocks()
  vi.restoreAllMocks()
})

describe("phem_persist", () => {
  it("sends one encoded entry for each persistent element with a state, and none for a modal route", () => {
    document.body.innerHTML = `
      ${layout('{"collapsed":true,"name":"Zoë"}')}
      ${layout('{"open":1}', { identity: "App\\Ui\\Menu@main" })}
      ${layout(null, { identity: "App\\Ui\\Footer" })}
      <div data-phem-modal-route>${layout('{"x":1}', { identity: "App\\Ui\\Modal" })}</div>`

    const value = persistHeader()

    expect(value).toBe(
      `${encodeURIComponent("App\\Ui\\AppLayout")}=${encodeURIComponent('{"collapsed":true,"name":"Zoë"}|1765000000.abc')}, ` +
        `${encodeURIComponent("App\\Ui\\Menu@main")}=${encodeURIComponent('{"open":1}|1765000000.abc')}`,
    )
    expect(/^[\x20-\x7e]*$/.test(value)).toBe(true)
    expect(persistentElements().map((el) => el.getAttribute("data-phem-persist"))).toEqual(["App\\Ui\\AppLayout", "App\\Ui\\Menu@main", "App\\Ui\\Footer"])
  })

  it("sends no header above 4 KB, and warns, except for an event", () => {
    const warn = vi.spyOn(console, "warn").mockImplementation(() => {})
    document.body.innerHTML = layout(`{"notes":"${"x".repeat(4100)}"}`)

    expect(persistHeader({ quiet: true })).toBeNull()
    expect(warn).not.toHaveBeenCalled()
    expect(persistHeader()).toBeNull()
    expect(warn).toHaveBeenCalledOnce()
    expect(fetchRequest("/settings")[PERSIST_HEADER]).toBeUndefined()
  })

  it("adds the header to a request of the origin of the page only, also of a Turbo form", () => {
    document.body.innerHTML = `${layout('{"collapsed":true}')}<turbo-frame id="list"><a href="/list">List</a></turbo-frame>`

    expect(fetchRequest("/settings")[PERSIST_HEADER]).toBe(persistHeader())
    expect(fetchRequest("/settings")["Accept"]).toBe("text/html")
    expect(fetchRequest("https://other.example/settings")[PERSIST_HEADER]).toBeUndefined()
    // A fetch follows the redirect of the form with the same headers.
    expect(fetchRequest("/settings", { method: "POST" })[PERSIST_HEADER]).toBe(persistHeader())
    expect(fetchRequest("/list", { target: document.querySelector("turbo-frame a"), frame: "list" })[PERSIST_HEADER]).toBeUndefined()
    // A link or a form in a frame that targets `_top` is a visit.
    expect(fetchRequest("/list", { target: document.querySelector("turbo-frame a") })[PERSIST_HEADER]).toBe(persistHeader())
  })

  it("clones the page for the cache of Turbo before the morph changes it", async () => {
    document.body.innerHTML = layout('{"collapsed":true}', { content: "Home" })
    const { event } = beforeRender(body(layout('{"collapsed":true}', { content: "Settings" })))

    // As Turbo: the timer of the clone starts before the render.
    let clone
    setTimeout(() => (clone = document.body.cloneNode(true)))
    await event.detail.render(document.body, event.detail.newBody)

    expect(clone.textContent).toContain("Home")
    expect(document.body.textContent).toContain("Settings")
  })

  it("sets the render of a visit to a page with the same persistent elements: a morph with matching ids", async () => {
    document.body.innerHTML = layout('{"collapsed":true}')
    const kept = document.querySelector("[data-phem-persist]")
    const next = body(`<p>A banner</p>${layout('{"collapsed":true}', { content: "Settings" })}`)
    const keptEvent = vi.fn()
    document.addEventListener("phem:layout-kept", keptEvent, { once: true })

    const { event, replace } = beforeRender(next)
    expect(event.defaultPrevented).toBe(false)
    expect(event.detail.render).not.toBe(replace)

    let ids
    turbo.morphBodyElements.mockImplementationOnce((current, newBody) => {
      ids = [current.querySelector("[data-phem-persist]").id, newBody.querySelector("[data-phem-persist]").id]
      expect(layoutMorphing()).toBe(true)
    })
    await event.detail.render(document.body, next)

    expect(ids[0]).toMatch(/^phem-key:persist:/)
    expect(ids[1]).toBe(ids[0])
    expect(kept.hasAttribute("id")).toBe(false)
    expect(layoutMorphing()).toBe(false)
    expect(keptEvent).toHaveBeenCalledOnce()
    expect(replace).not.toHaveBeenCalled()
  })

  it("keeps a data-turbo-permanent element in its place", async () => {
    document.body.innerHTML = `${layout('{"collapsed":true}')}<audio id="player" data-turbo-permanent></audio>`
    const player = document.getElementById("player")
    // Turbo puts a placeholder in the new body, and moves the element of the page there after the
    // render (see Bardo in Turbo).
    const next = body(`${layout('{"collapsed":true}')}<meta name="turbo-permanent-placeholder" content="player">`)

    const { event } = beforeRender(next)
    turbo.morphBodyElements.mockImplementationOnce((current, newBody) => {
      expect(newBody.querySelector("#player")).not.toBeNull()
      expect(newBody.querySelector("meta")).toBeNull()
    })
    await event.detail.render(document.body, next)

    // Turbo's Bardo: the element of the page goes in the place of its placeholder.
    player.replaceWith(player.cloneNode(true))
    document.querySelector('meta[name="turbo-permanent-placeholder"]').replaceWith(player)
    expect(document.querySelectorAll("#player")).toHaveLength(1)
    expect(document.getElementById("player")).toBe(player)
  })

  it("does not set the render for other persistent elements, or for a page without them", () => {
    document.body.innerHTML = layout('{"collapsed":true}')

    for (const next of [body(layout('{"x":1}', { identity: "App\\Ui\\AdminLayout" })), body("<p>Plain</p>")]) {
      const { event, replace } = beforeRender(next)
      expect(event.detail.render).toBe(replace)
    }

    document.body.innerHTML = "<p>Plain</p>"
    const { event, replace } = beforeRender(body("<p>Other</p>"))
    expect(event.detail.render).toBe(replace)
  })

  it("renders a restored snapshot at once when it has the current layout state", () => {
    document.body.innerHTML = layout('{"collapsed":true}')

    const { event, resume } = beforeRender(body(layout('{"collapsed":true}', { content: "Old" })), "restore")

    expect(event.defaultPrevented).toBe(false)
    expect(resume).not.toHaveBeenCalled()
    expect(fetch).not.toHaveBeenCalled()
  })

  it("gets the page for a restored snapshot with another layout state, and renders its body", async () => {
    document.body.innerHTML = layout('{"collapsed":true}')
    fetch.mockResolvedValueOnce(new Response(`<html><body class="page"><p>Fresh</p>${layout('{"collapsed":true}', { content: "New" })}</body></html>`, { status: 200, headers: { "Content-Type": "text/html; charset=utf-8" } }))
    const snapshot = body(layout('{"collapsed":false}', { content: "Old" }))

    const { event, resume } = beforeRender(snapshot, "restore")

    expect(event.defaultPrevented).toBe(true)
    await vi.waitFor(() => expect(resume).toHaveBeenCalledOnce())
    const [url, options] = fetch.mock.calls[0]
    expect(url).toBe(window.location.href)
    expect(options.headers[PERSIST_HEADER]).toBe(persistHeader())
    expect(options.headers.Accept).toBe("text/html, application/xhtml+xml")
    expect(snapshot.getAttribute("class")).toBe("page")
    expect(snapshot.querySelector("p").textContent).toBe("Fresh")
    expect(snapshot.querySelector("main").textContent).toBe("New")
  })

  it("renders the snapshot as it is when the request of the page fails", async () => {
    vi.spyOn(console, "warn").mockImplementation(() => {})
    document.body.innerHTML = layout('{"collapsed":true}')
    const snapshot = body(layout('{"collapsed":false}', { content: "Old" }))

    for (const failure of [() => fetch.mockRejectedValueOnce(new TypeError("offline")), () => fetch.mockResolvedValueOnce(new Response("{}", { status: 200, headers: { "Content-Type": "application/json" } }))]) {
      failure()
      const { resume } = beforeRender(snapshot, "restore")

      await vi.waitFor(() => expect(resume).toHaveBeenCalledOnce())
      expect(snapshot.querySelector("main").textContent).toBe("Old")
    }
  })

  it("exempts a page with a persistent element from the previews, but not a page with its own cache control", () => {
    document.body.innerHTML = layout('{"collapsed":true}')
    document.dispatchEvent(new Event("turbo:load"))
    expect(turbo.cache.exemptPageFromPreview).toHaveBeenCalledOnce()

    const meta = document.createElement("meta")
    meta.setAttribute("name", "turbo-cache-control")
    meta.setAttribute("content", "no-cache")
    document.head.append(meta)
    document.dispatchEvent(new Event("turbo:load"))
    expect(turbo.cache.exemptPageFromPreview).toHaveBeenCalledOnce()

    meta.remove()
    document.body.innerHTML = "<p>Plain</p>"
    document.dispatchEvent(new Event("turbo:load"))
    expect(turbo.cache.exemptPageFromPreview).toHaveBeenCalledOnce()
  })

  it("gives the identities and the JSON of the layout states, with no signature", () => {
    document.body.innerHTML = `${layout('{"a":1}')}${layout(null, { identity: "App\\Ui\\Footer" })}`

    expect(layoutStates()).toBe('App\\Ui\\AppLayout={"a":1}\nApp\\Ui\\Footer=')
  })

  it("puts a renewed value on the element that still has its state", () => {
    document.body.innerHTML = `${layout('{"a":1}')}${layout('{"b":1}', { identity: "App\\Ui\\Menu" })}`

    renewStates({ "App\\Ui\\AppLayout": '{"a":1}|1765000999.new', "App\\Ui\\Menu": '{"b":2}|1765000999.new', "App\\Ui\\Gone": "{}|1.x" })

    const [app, menu] = persistentElements()
    expect(app.getAttribute("data-phem-persist-state")).toBe('{"a":1}|1765000999.new')
    expect(menu.getAttribute("data-phem-persist-state")).toBe('{"b":1}|1765000000.abc')
  })

  it("does not take a render after a restore visit for a restore", () => {
    document.body.innerHTML = layout('{"collapsed":true}')
    document.dispatchEvent(new CustomEvent("turbo:visit", { detail: { action: "restore" } }))
    document.dispatchEvent(new Event("turbo:load"))

    // The 422 page of a Turbo form: Turbo renders it with no visit.
    turbo.navigator.currentVisit = null
    const event = new CustomEvent("turbo:before-render", { cancelable: true, detail: { newBody: body(layout('{"collapsed":false}')), render: vi.fn(), resume: vi.fn() } })
    document.dispatchEvent(event)

    expect(event.defaultPrevented).toBe(false)
    expect(fetch).not.toHaveBeenCalled()
  })

  it("aborts the request of a restored snapshot when a newer visit starts, and renders the snapshot as it is", async () => {
    const warn = vi.spyOn(console, "warn").mockImplementation(() => {})
    document.body.innerHTML = layout('{"collapsed":true}')
    let signal
    fetch.mockImplementationOnce((url, options) => {
      signal = options.signal

      return new Promise((resolve, reject) => signal.addEventListener("abort", () => reject(new DOMException("Aborted", "AbortError"))))
    })
    const snapshot = body(layout('{"collapsed":false}', { content: "Old" }))
    const { event, resume } = beforeRender(snapshot, "restore")
    const render = event.detail.render

    document.dispatchEvent(new CustomEvent("turbo:visit", { detail: { action: "advance" } }))
    await vi.waitFor(() => expect(resume).toHaveBeenCalledOnce())

    // Turbo renders the newer page after this render: the render stays the morph.
    expect(signal.aborted).toBe(true)
    expect(warn).not.toHaveBeenCalled()
    expect(event.detail.render).toBe(render)
    expect(snapshot.querySelector("main").textContent).toBe("Old")
  })

  it("replaces the body when Turbo has no morph (before 8.0.14), and still gets the page for a restored snapshot with another layout state", async () => {
    const morph = turbo.morphBodyElements
    turbo.morphBodyElements = undefined

    try {
      document.body.innerHTML = layout('{"collapsed":true}')
      const advance = beforeRender(body(layout('{"collapsed":true}')))
      expect(advance.event.defaultPrevented).toBe(false)
      expect(advance.event.detail.render).toBe(advance.replace)

      fetch.mockResolvedValueOnce(new Response(`<html><body>${layout('{"collapsed":true}', { content: "New" })}</body></html>`, { status: 200, headers: { "Content-Type": "text/html" } }))
      const snapshot = body(layout('{"collapsed":false}', { content: "Old" }))
      const { event, replace, resume } = beforeRender(snapshot, "restore")

      expect(event.defaultPrevented).toBe(true)
      expect(event.detail.render).toBe(replace)
      await vi.waitFor(() => expect(resume).toHaveBeenCalledOnce())
      expect(snapshot.querySelector("main").textContent).toBe("New")
    } finally {
      turbo.morphBodyElements = morph
    }
  })

  it("renders the snapshot as it is when the page answers with an error or a redirect", async () => {
    document.body.innerHTML = layout('{"collapsed":true}')
    const snapshot = body(layout('{"collapsed":false}', { content: "Old" }))
    const redirected = new Response(`<html><body><p>Log in</p></body></html>`, { status: 200, headers: { "Content-Type": "text/html" } })
    Object.defineProperty(redirected, "redirected", { value: true })

    for (const response of [new Response("<html><body>Error</body></html>", { status: 500, headers: { "Content-Type": "text/html" } }), redirected]) {
      fetch.mockResolvedValueOnce(response)
      const { resume } = beforeRender(snapshot, "restore")

      await vi.waitFor(() => expect(resume).toHaveBeenCalledOnce())
      expect(snapshot.querySelector("main").textContent).toBe("Old")
    }
  })

  it("replaces a page from the server with other persistent elements than its snapshot", async () => {
    document.body.innerHTML = layout('{"collapsed":true}')
    const { event, replace } = beforeRender(body(layout('{"collapsed":true}')))
    const other = body(layout('{"x":1}', { identity: "App\\Ui\\AdminLayout" }))

    await event.detail.render(document.body, other)

    expect(replace).toHaveBeenCalledWith(document.body, other)
    expect(turbo.morphBodyElements).not.toHaveBeenCalled()
  })

  it("gives no temporary id to persistent elements with their own id", async () => {
    document.body.innerHTML = layout('{"collapsed":true}', { id: "app" })
    const next = body(layout('{"collapsed":true}', { id: "app" }))
    const { event } = beforeRender(next)

    let ids
    turbo.morphBodyElements.mockImplementationOnce((current, newBody) => {
      ids = [current.querySelector("[data-phem-persist]").id, newBody.querySelector("[data-phem-persist]").id]
    })
    await event.detail.render(document.body, next)

    expect(ids).toEqual(["app", "app"])
    expect(document.querySelector("[data-phem-persist]").id).toBe("app")
  })

  it("matches persistent elements with other ids, and gives each the id of the new page", async () => {
    for (const [currentId, nextId] of [["app", "shell"], ["app", ""], ["", "shell"]]) {
      document.body.innerHTML = layout('{"collapsed":true}', { id: currentId })
      const kept = document.querySelector("[data-phem-persist]")
      const next = body(`<p>A banner</p>${layout('{"collapsed":true}', { id: nextId })}`)
      const { event } = beforeRender(next)

      let ids
      turbo.morphBodyElements.mockImplementationOnce((current, newBody) => {
        ids = [current.querySelector("[data-phem-persist]").id, newBody.querySelector("[data-phem-persist]").id]
      })
      await event.detail.render(document.body, next)

      expect(ids[0]).toMatch(/^phem-key:persist:/)
      expect(ids[1]).toBe(ids[0])
      expect(document.querySelector("[data-phem-persist]")).toBe(kept)
      expect(kept.getAttribute("id")).toBe(nextId || null)
    }
  })
})
