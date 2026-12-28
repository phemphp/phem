import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import * as Turbo from "@hotwired/turbo"
import PhemController from "../src/phem_controller.js"
import { answer, mount, nextDone, settle, stubDialogs } from "./support.js"

// A page that does not open in the modal is a Turbo visit: jsdom cannot load a page.
vi.mock("@hotwired/turbo", async (original) => ({ ...(await original()), visit: vi.fn() }))

let application

beforeAll(() => {
  stubDialogs()
  application = Application.start()
  application.register("phem", PhemController)
})

beforeEach(() => {
  vi.stubGlobal("fetch", vi.fn())
  Turbo.visit.mockClear()
  document.title = "Gallery"
  // The history entry of the page, as Turbo writes it.
  window.history.replaceState({ turbo: { restorationIdentifier: Turbo.navigator.history.restorationIdentifier, restorationIndex: 0 } }, "", "/")
})

afterEach(async () => {
  // The open modal closes: the next test starts with no modal.
  document.dispatchEvent(new Event("turbo:before-render"))
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
  document.body.innerHTML = ""
})

const ORIGIN = window.location.origin

// The answer of the server to an event.
function json(body) {
  return new Response(JSON.stringify(body), { status: 200, headers: { "Content-Type": "application/json" } })
}

// The full HTML page of the photo: a document with a header and the root of the page.
function photoPage(id, root = `<div id="phem-root" data-controller="phem" data-action="click->phem#dispatch" data-phem-state-value="{}" data-phem-signature-value="p${id}" data-phem-loading-delay-value="0"><phem-c data-phem-c="c1"><h1 id="photo">Photo ${id}</h1><button id="like" data-phem-on-click="c1.like">Like</button></phem-c></div>`) {
  return new Response(`<!DOCTYPE html><html><head><title>Photo ${id}</title></head><body><header id="header">Site</header>${root}</body></html>`, {
    status: 200,
    headers: { "Content-Type": "text/html; charset=utf-8" },
  })
}

// The gallery page: its root with a `phem:modal` link.
async function gallery(links = `<a id="open" href="/photos/42" data-phem-modal>Photo 42</a>`) {
  window.history.replaceState(window.history.state, "", "/gallery")
  await mount(`<button id="star" data-phem-on-click="c1.star">Star</button>${links}`)
}

// The answer of the user to `window.confirm()`: a dialog that shows takes time, and a false at
// once is a dialog that the browser blocked.
function answers(value) {
  return vi.fn(() => {
    const asked = performance.now()
    while (performance.now() - asked < 60);
    return value
  })
}

const dialog = () => document.querySelector("dialog[data-phem-modal-route]")
const modalRoot = () => dialog()?.querySelector('[data-controller~="phem"]') ?? null
const pageRoot = () => document.getElementById("phem-root")

// A click on the link, and the wait for the modal.
async function open(selector = "#open") {
  document.querySelector(selector).click()
  await vi.waitFor(() => expect(modalRoot()).not.toBeNull())
  await settle()
}

describe("the url value of a root", () => {
  it("sends the events to its URL", async () => {
    await mount(`<button id="go" data-phem-on-click="c1.go">Go</button>`, `data-phem-url-value="${ORIGIN}/photos/7"`)
    fetch.mockResolvedValueOnce(json(answer(`<button id="go" data-phem-on-click="c1.go">Go</button>`)))

    const done = nextDone()
    document.getElementById("go").click()
    await done

    expect(fetch.mock.calls[0][0]).toBe(`${ORIGIN}/photos/7`)
  })

  it("does not send the events to another origin", async () => {
    vi.spyOn(console, "error").mockImplementation(() => {})
    await mount(`<button id="go" data-phem-on-click="c1.go">Go</button>`, `data-phem-url-value="https://evil.test/collect"`)
    fetch.mockResolvedValueOnce(json(answer(`<button id="go" data-phem-on-click="c1.go">Go</button>`)))

    const done = nextDone()
    document.getElementById("go").click()
    await done

    expect(fetch.mock.calls[0][0]).toBe(window.location.href)
    expect(console.error).toHaveBeenCalled()
  })

  it("logs a url value of another origin one time", async () => {
    vi.spyOn(console, "error").mockImplementation(() => {})
    await mount(`<button id="go" data-phem-on-click="c1.go">Go</button>`, `data-phem-url-value="https://evil.test/collect"`)

    for (let i = 0; i < 2; i++) {
      fetch.mockResolvedValueOnce(json(answer(`<button id="go" data-phem-on-click="c1.go">Go</button>`)))
      const done = nextDone()
      document.getElementById("go").click()
      await done
    }

    expect(console.error).toHaveBeenCalledOnce()
  })

  it("stays through the morph of the root", async () => {
    await mount(`<button id="go" data-phem-on-click="c1.go">Go</button>`, `data-phem-url-value="${ORIGIN}/photos/7"`)
    const root = pageRoot()
    const morph = new CustomEvent("turbo:before-morph-attribute", { cancelable: true, detail: { attributeName: "data-phem-url-value", mutationType: "remove" } })
    root.dispatchEvent(morph)

    expect(morph.defaultPrevented).toBe(true)
  })

  it("takes the query of the #[Url] properties, and leaves the URL of the browser", async () => {
    window.history.replaceState(window.history.state, "", "/gallery")
    await mount(`<button id="go" data-phem-on-click="c1.go">Go</button>`, `data-phem-url-value="${ORIGIN}/photos/7"`)
    fetch.mockResolvedValueOnce(json(answer(`<button id="go" data-phem-on-click="c1.go">Go</button>`, {}, { query: { values: { tab: "info" } } })))

    const done = nextDone()
    document.getElementById("go").click()
    await done

    expect(pageRoot().getAttribute("data-phem-url-value")).toBe(`${ORIGIN}/photos/7?tab=info`)
    expect(window.location.pathname + window.location.search).toBe("/gallery")
  })

  it("gives the new query to the history entry when the browser shows its URL", async () => {
    window.history.replaceState({ phemModal: { base: "" } }, "", "/photos/7")
    await mount(`<button id="go" data-phem-on-click="c1.go">Go</button>`, `data-phem-url-value="${ORIGIN}/photos/7"`)
    const length = window.history.length
    fetch.mockResolvedValueOnce(json(answer(`<button id="go" data-phem-on-click="c1.go">Go</button>`, {}, { query: { values: { tab: "info" }, push: ["tab"] } })))

    const done = nextDone()
    document.getElementById("go").click()
    await done

    expect(window.location.pathname + window.location.search).toBe("/photos/7?tab=info")
    // The entry of the modal keeps its state, and no entry is added.
    expect(window.history.state.phemModal).toEqual({ base: "" })
    expect(window.history.length).toBe(length)
  })
})

describe("the reload of a root", () => {
  it("keeps the history entry of the modal for the page under it", async () => {
    await gallery()
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()

    application.getControllerForElementAndIdentifier(pageRoot(), "phem").reload()

    expect(Turbo.visit).toHaveBeenCalledExactlyOnceWith(`${ORIGIN}/gallery`, {})
  })

  it("replaces the history entry of the page in the modal", async () => {
    await gallery()
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()

    application.getControllerForElementAndIdentifier(modalRoot(), "phem").reload()

    expect(Turbo.visit).toHaveBeenCalledExactlyOnceWith(`${ORIGIN}/photos/42`, { action: "replace" })
  })
})

describe("the streams of two roots", () => {
  it("morph only the components of the root of the event", async () => {
    await gallery()
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()

    const like = (markup) => `<h1 id="photo">${markup}</h1><button id="like" data-phem-on-click="c1.like">Like</button>`
    fetch.mockResolvedValueOnce(json(answer(like("Liked"))))
    const done = nextDone()
    modalRoot().querySelector("#like").click()
    await done

    expect(modalRoot().querySelector("#photo").textContent).toBe("Liked")
    // The gallery has a component `c1` too: it does not change.
    expect(pageRoot().querySelector("#star")).not.toBeNull()
  })

  it("leave the page under the modal alone in a morph of the modal", async () => {
    await gallery(`<p data-phem-c="k1">Gallery kept</p><a id="open" href="/photos/42" data-phem-modal>Photo 42</a>`)
    const root = `<div id="phem-root" data-controller="phem" data-action="click->phem#dispatch" data-phem-state-value="{}" data-phem-signature-value="p42" data-phem-loading-delay-value="0"><phem-c data-phem-c="c1"><p data-phem-c="k1">Photo kept</p><button id="like" data-phem-on-click="c1.like">Like</button></phem-c></div>`
    fetch.mockResolvedValueOnce(photoPage(42, root))
    await open()
    const kept = modalRoot().querySelector("[data-phem-c=k1]")
    // The modal root connects after the root of the gallery, which has a `k1` too: the morph of
    // the modal does not touch the gallery, not even for a moment.
    const changes = []
    const observer = new MutationObserver((records) => changes.push(...records))
    observer.observe(pageRoot(), { subtree: true, attributes: true, childList: true })

    fetch.mockResolvedValueOnce(json(answer(`<template data-phem-keep="k1"></template><button id="like" data-phem-on-click="c1.like">Liked</button>`)))
    const done = nextDone()
    modalRoot().querySelector("#like").click()
    await done

    expect(modalRoot().querySelector("[data-phem-c=k1]")).toBe(kept)
    expect(kept.textContent).toBe("Photo kept")
    expect(modalRoot().querySelector("#like").textContent).toBe("Liked")
    expect(pageRoot().querySelector("[data-phem-c=k1]").textContent).toBe("Gallery kept")
    observer.disconnect()
    expect(changes.filter((r) => r.attributeName !== "aria-busy" && r.attributeName !== "class")).toEqual([])
    expect(Turbo.visit).not.toHaveBeenCalled()
  })

  it("let the page under the modal send its events to its own URL", async () => {
    await gallery()
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()

    fetch.mockResolvedValueOnce(json(answer(`<button id="star" data-phem-on-click="c1.star">Starred</button>`)))
    const done = nextDone()
    pageRoot().querySelector("#star").click()
    await done

    expect(fetch.mock.calls[1][0]).toBe(`${ORIGIN}/gallery`)
    expect(pageRoot().querySelector("#star").textContent).toBe("Starred")
    expect(modalRoot().querySelector("#photo").textContent).toBe("Photo 42")
  })
})

describe("two roots on the page", () => {
  it("drop the answer of an event of the modal that closed while the event ran", async () => {
    await gallery(`<p id="gallery-c1">Gallery</p><a id="open" href="/photos/42" data-phem-modal>Photo 42</a>`)
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()
    let reply
    fetch.mockReturnValueOnce(new Promise((resolve) => (reply = resolve)))

    modalRoot().querySelector("#like").click()
    await settle()
    document.dispatchEvent(new Event("turbo:before-render"))
    reply(json(answer(`<h1 id="photo">Liked</h1>`)))
    await settle()
    await new Promise((resolve) => requestAnimationFrame(() => setTimeout(resolve, 0)))

    expect(pageRoot().querySelector("#gallery-c1").textContent).toBe("Gallery")
    expect(pageRoot().querySelector("#photo")).toBeNull()
  })

  it("never morph the other root when the target is not in the root of the stream", async () => {
    await gallery(`<p data-phem-c="c9">Gallery c9</p><a id="open" href="/photos/42" data-phem-modal>Photo 42</a>`)
    document.body.insertAdjacentHTML("beforeend", `<p id="notice">Old notice</p>`)
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()

    const streams = `<turbo-stream action="replace" method="morph" targets="[data-phem-c=c9]"><template><p data-phem-c="c9">Modal c9</p></template></turbo-stream>` +
      `<turbo-stream action="update" target="notice"><template>Modal notice</template></turbo-stream>`
    fetch.mockResolvedValueOnce(json({ streams, changes: {}, signature: "s2" }))
    const done = nextDone()
    modalRoot().querySelector("#like").click()
    await done

    expect(pageRoot().querySelector("[data-phem-c=c9]").textContent).toBe("Gallery c9")
    // The layout belongs to the page under the modal.
    expect(document.getElementById("notice").textContent).toBe("Old notice")
  })

  it("apply a push of both roots to the layout one time", async () => {
    await gallery()
    document.body.insertAdjacentHTML("beforeend", `<ul id="notifications"></ul>`)
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()
    const push = `<turbo-stream action="append" target="notifications"><template><li>New photo</li></template></turbo-stream>`

    for (const root of [pageRoot(), modalRoot()]) application.getControllerForElementAndIdentifier(root, "phem").pushes.apply(push)
    await new Promise((resolve) => requestAnimationFrame(() => setTimeout(resolve, 0)))

    expect(document.querySelectorAll("#notifications li")).toHaveLength(1)
  })

  it("apply a push of the modal to the list of the modal, with the same id in the gallery", async () => {
    await gallery(`<ul id="comments"><li id="m1">Gallery 1</li></ul><a id="open" href="/photos/42" data-phem-modal>Photo 42</a>`)
    const root = `<div id="phem-root" data-controller="phem" data-phem-state-value="{}" data-phem-signature-value="p42"><phem-c data-phem-c="c1"><ul id="comments"><li id="m1">Modal 1</li></ul></phem-c></div>`
    fetch.mockResolvedValueOnce(photoPage(42, root))
    await open()
    const modal = application.getControllerForElementAndIdentifier(modalRoot(), "phem")

    modal.pushes.apply(`<turbo-stream action="append" target="comments"><template><li id="m1">Modal 1 again</li><li id="m2">Modal 2</li></template></turbo-stream>`)
    await new Promise((resolve) => requestAnimationFrame(() => setTimeout(resolve, 0)))

    expect([...modalRoot().querySelectorAll("#comments li")].map((li) => li.textContent)).toEqual(["Modal 1 again", "Modal 2"])
    expect([...pageRoot().querySelectorAll("#comments li")].map((li) => li.textContent)).toEqual(["Gallery 1"])
    expect(modal.refreshes.marks().stale).toContain("c1")
  })

  it("skip a morph stream with no target", async () => {
    await gallery()
    const stream = document.createElement("turbo-stream")
    stream.setAttribute("method", "morph")

    expect(() => document.dispatchEvent(new CustomEvent("turbo:before-stream-render", { detail: { newStream: stream, render: () => {} } }))).not.toThrow()
  })
})

describe("a phem:modal link", () => {
  it("opens the root of its page in a modal, with the URL of the link", async () => {
    await gallery()
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()

    expect(fetch).toHaveBeenCalledExactlyOnceWith(`${ORIGIN}/photos/42`, expect.objectContaining({ headers: { Accept: "text/html", "X-Phem-Modal": "1" } }))
    expect(window.location.pathname).toBe("/photos/42")
    expect(window.history.state.phemModal.url).toBe(`${ORIGIN}/gallery`)
    expect(dialog().open).toBe(true)
    expect(dialog().getAttribute("aria-label")).toBe("Photo 42")
    expect(document.title).toBe("Photo 42")
    // Only the root: no document, no header. The root of the page keeps its id.
    expect(dialog().querySelector("#header")).toBeNull()
    expect(modalRoot().hasAttribute("id")).toBe(false)
    expect(modalRoot().getAttribute("data-phem-url-value")).toBe(`${ORIGIN}/photos/42`)
    expect(pageRoot().getAttribute("data-phem-url-value")).toBe(`${ORIGIN}/gallery`)
    expect(Turbo.visit).not.toHaveBeenCalled()
  })

  it("closes on Back, and the page under it gets the URL of the browser again", async () => {
    await gallery()
    const base = window.history.state
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()

    window.history.replaceState(base, "", "/gallery")
    window.dispatchEvent(new PopStateEvent("popstate", { state: base }))

    expect(dialog()).toBeNull()
    expect(pageRoot().hasAttribute("data-phem-url-value")).toBe(false)
    expect(document.title).toBe("Gallery")
    expect(Turbo.visit).not.toHaveBeenCalled()
  })

  it("goes back in the history when the user closes the dialog", async () => {
    await gallery()
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()
    const go = vi.spyOn(window.history, "go").mockImplementation(() => {})

    dialog().querySelector("[data-phem-modal-close]").click()
    await settle()

    expect(go).toHaveBeenCalledExactlyOnceWith(-1)
  })

  it("goes back to the page under the modal from the second page of the modal", async () => {
    await gallery()
    const root = `<div id="phem-root" data-controller="phem" data-phem-state-value="{}" data-phem-signature-value="p42"><a id="next" href="/photos/43" data-phem-modal>Next</a></div>`
    fetch.mockResolvedValueOnce(photoPage(42, root))
    await open()
    fetch.mockResolvedValueOnce(photoPage(43))
    dialog().querySelector("#next").click()
    await vi.waitFor(() => expect(document.title).toBe("Photo 43"))
    const go = vi.spyOn(window.history, "go").mockImplementation(() => {})

    dialog().querySelector("[data-phem-modal-close]").click()
    await settle()

    expect(go).toHaveBeenCalledExactlyOnceWith(-2)
  })

  it("stays open after a link to a fragment of its page, and goes back over it", async () => {
    await gallery()
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()
    const entry = window.history.state

    // The browser adds an entry with no state for the fragment.
    window.history.pushState(null, "", "/photos/42#comments")
    window.dispatchEvent(new PopStateEvent("popstate", { state: null }))

    expect(dialog().open).toBe(true)
    expect(window.history.state).toEqual({ phemModal: entry.phemModal, phemModalDepth: 2 })

    // Back to the entry of the modal: the page stays, with no new fetch.
    window.history.replaceState(entry, "", "/photos/42")
    window.dispatchEvent(new PopStateEvent("popstate", { state: entry }))
    expect(fetch).toHaveBeenCalledOnce()
    expect(dialog().open).toBe(true)

    const go = vi.spyOn(window.history, "go").mockImplementation(() => {})
    dialog().querySelector("[data-phem-modal-close]").click()
    await settle()
    expect(go).toHaveBeenCalledExactlyOnceWith(-1)
  })

  it("shows the <Head> tags of the page in the modal while it is open", async () => {
    await gallery()
    const root = `<div id="phem-root" data-controller="phem" data-phem-state-value="{}" data-phem-signature-value="p42"><template data-phem-head="1"><meta name="description" content="Photo 42"></template><h1>Photo 42</h1></div>`
    fetch.mockResolvedValueOnce(photoPage(42, root))
    await open()

    expect(document.head.querySelector('meta[name="description"]')?.getAttribute("content")).toBe("Photo 42")

    document.dispatchEvent(new Event("turbo:before-render"))

    expect(document.head.querySelector('meta[name="description"]')).toBeNull()
    expect(document.title).toBe("Gallery")
  })

  it("runs the scripts of the page in the modal", async () => {
    await gallery()
    const root = `<div id="phem-root" data-controller="phem" data-phem-state-value="{}" data-phem-signature-value="p42"><script id="zoom">window.zoom = true</script></div>`
    fetch.mockResolvedValueOnce(photoPage(42, root))
    const create = vi.spyOn(document, "createElement")
    await open()

    // A copy of the script of DOMParser, which would not run.
    expect(create).toHaveBeenCalledWith("script")
    const script = modalRoot().querySelector("#zoom")
    expect(script.ownerDocument).toBe(document)
    expect(script.textContent).toBe("window.zoom = true")
  })

  it("opens again on Forward", async () => {
    await gallery()
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()
    const entry = window.history.state
    document.dispatchEvent(new Event("turbo:before-render"))
    expect(dialog()).toBeNull()

    fetch.mockResolvedValueOnce(photoPage(42))
    window.dispatchEvent(new PopStateEvent("popstate", { state: entry }))

    await vi.waitFor(() => expect(modalRoot()).not.toBeNull())
    expect(Turbo.visit).not.toHaveBeenCalled()
  })

  it("goes on back when a close of the user lands on an entry of the modal", async () => {
    await gallery()
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()
    const entry = window.history.state
    const go = vi.spyOn(window.history, "go").mockImplementation(() => {})
    dialog().querySelector("[data-phem-modal-close]").click()
    await settle()

    // A wrong count of the entries: the history stops on an entry of the modal.
    window.dispatchEvent(new PopStateEvent("popstate", { state: entry }))

    expect(go).toHaveBeenCalledTimes(2)
    expect(fetch).toHaveBeenCalledOnce()
  })

  it("opens again over the URL that the page under it has now", async () => {
    await gallery()
    const base = window.history.state
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()
    const entry = window.history.state
    window.history.replaceState(base, "", "/gallery")
    window.dispatchEvent(new PopStateEvent("popstate", { state: base }))

    // A #[Url] property of the gallery changes its URL, then Forward opens the modal again.
    const view = Turbo.session.view
    const before = view.lastRenderedLocation
    view.lastRenderedLocation = new URL(`${ORIGIN}/gallery?page=2`)
    document.title = "Gallery 2"
    fetch.mockResolvedValueOnce(photoPage(42))
    window.history.replaceState(entry, "", "/photos/42")
    window.dispatchEvent(new PopStateEvent("popstate", { state: entry }))
    await vi.waitFor(() => expect(modalRoot()).not.toBeNull())
    view.lastRenderedLocation = before

    expect(pageRoot().getAttribute("data-phem-url-value")).toBe(`${ORIGIN}/gallery?page=2`)
    document.dispatchEvent(new Event("turbo:before-render"))
    expect(document.title).toBe("Gallery 2")
  })

  it("replaces the page of the modal with the page of a phem:modal link in it", async () => {
    await gallery()
    const root = `<div id="phem-root" data-controller="phem" data-phem-state-value="{}" data-phem-signature-value="p42"><a id="next" href="/photos/43" data-phem-modal>Next</a></div>`
    fetch.mockResolvedValueOnce(photoPage(42, root))
    await open()

    fetch.mockResolvedValueOnce(photoPage(43))
    dialog().querySelector("#next").click()

    await vi.waitFor(() => expect(document.title).toBe("Photo 43"))
    expect(document.querySelectorAll("dialog[data-phem-modal-route]")).toHaveLength(1)
    expect(dialog().querySelectorAll('[data-controller~="phem"]')).toHaveLength(1)
    expect(window.location.pathname).toBe("/photos/43")
    // The page under the modal is still the gallery.
    expect(window.history.state.phemModal.url).toBe(`${ORIGIN}/gallery`)
  })

  it("finishes a streamed page in the modal", async () => {
    await gallery()
    const root = `<div id="phem-root" data-controller="phem" data-phem-streaming data-phem-loading-delay-value="0">
        <phem-c data-phem-c="c1"><phem-suspense data-phem-c="b1"><p>Loading…</p></phem-suspense></phem-c>
      </div>
      <template data-phem-for="b1"><p id="exif" data-phem-c="b1">f/2.8</p></template>
      <template data-phem-root-state data-phem-state-value="{}" data-phem-signature-value="p42"></template>`
    fetch.mockResolvedValueOnce(photoPage(42, root))
    await open()

    expect(modalRoot().querySelector("#exif").textContent).toBe("f/2.8")
    expect(application.getControllerForElementAndIdentifier(modalRoot(), "phem").signature).toBe("p42")
    expect(modalRoot().hasAttribute("data-phem-signature-value")).toBe(false)
    expect(modalRoot().hasAttribute("data-phem-streaming")).toBe(false)
    expect(document.querySelector("template[data-phem-for], template[data-phem-root-state]")).toBeNull()
  })

  it("visits a page that does not open in a modal", async () => {
    await gallery()
    fetch.mockResolvedValueOnce(new Response("Not found", { status: 404, headers: { "Content-Type": "text/html" } }))

    document.getElementById("open").click()

    await vi.waitFor(() => expect(Turbo.visit).toHaveBeenCalledExactlyOnceWith(`${ORIGIN}/photos/42`, {}))
    expect(dialog()).toBeNull()
    expect(window.location.pathname).toBe("/gallery")
  })

  it("visits a page with no root", async () => {
    await gallery()
    fetch.mockResolvedValueOnce(new Response("<html><body><p>Static</p></body></html>", { status: 200, headers: { "Content-Type": "text/html" } }))

    document.getElementById("open").click()

    await vi.waitFor(() => expect(Turbo.visit).toHaveBeenCalledOnce())
    expect(dialog()).toBeNull()
  })

  it("does not open an SVG link", async () => {
    await gallery(`<svg><a id="map" href="/photos/42" data-phem-modal><text>Map</text></a></svg>`)

    // The handlers of Turbo read `href` as a string: jsdom gives an SVG link none. The click stops
    // after the listener of the modal routes on the document, before the visit of Turbo.
    const map = document.getElementById("map")
    Object.defineProperty(map, "href", { value: `${ORIGIN}/photos/42` })
    const stop = (event) => event.stopPropagation()
    document.addEventListener("click", stop)
    map.dispatchEvent(new MouseEvent("click", { bubbles: true, cancelable: true }))
    document.removeEventListener("click", stop)
    await settle()

    expect(fetch).not.toHaveBeenCalled()
  })

  it("loads the stylesheets of a page with another document while it is open", async () => {
    await gallery()
    document.head.insertAdjacentHTML("beforeend", `<link rel="stylesheet" href="/app.css">`)
    fetch.mockResolvedValueOnce(
      new Response(
        `<html><head><title>Photo 42</title><link rel="stylesheet" href="/app.css"><link rel="stylesheet" href="/admin.css"><style>.photo{max-width:100%}</style></head><body><div data-controller="phem" data-phem-state-value="{}" data-phem-signature-value="p42"><h1>Photo 42</h1></div></body></html>`,
        { status: 200, headers: { "Content-Type": "text/html" } },
      ),
    )
    await open()

    expect([...document.head.querySelectorAll('link[rel="stylesheet"]')].map((l) => l.getAttribute("href"))).toEqual(["/app.css", "/admin.css"])
    expect(document.head.querySelector("style[data-phem-modal-asset]")?.textContent).toBe(".photo{max-width:100%}")

    document.dispatchEvent(new Event("turbo:before-render"))
    expect(document.head.querySelector("style[data-phem-modal-asset]")).toBeNull()

    expect([...document.head.querySelectorAll('link[rel="stylesheet"]')].map((l) => l.getAttribute("href"))).toEqual(["/app.css"])
    document.head.querySelector('link[href="/app.css"]').remove()
  })

  it("keeps the stylesheet that the next page in the modal needs too", async () => {
    await gallery()
    const admin = (id, next = "") =>
      new Response(
        `<html><head><title>Photo ${id}</title><link rel="stylesheet" href="/admin.css"></head><body><div data-controller="phem" data-phem-state-value="{}" data-phem-signature-value="p${id}">${next}<h1>Photo ${id}</h1></div></body></html>`,
        { status: 200, headers: { "Content-Type": "text/html" } },
      )
    fetch.mockResolvedValueOnce(admin(42, `<a id="next" href="/photos/43" data-phem-modal>Next</a>`))
    await open()
    const link = document.head.querySelector('link[href="/admin.css"]')

    fetch.mockResolvedValueOnce(admin(43))
    dialog().querySelector("#next").click()
    await vi.waitFor(() => expect(document.title).toBe("Photo 43"))

    expect(document.head.querySelectorAll('link[href="/admin.css"]')).toHaveLength(1)
    expect(document.head.querySelector('link[href="/admin.css"]')).toBe(link)
  })

  it("does not count a fragment that replaces the history entry", async () => {
    await gallery()
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()
    const entry = window.history.state

    // `data-turbo-action="replace"`: the browser replaces the entry, with no state.
    window.history.replaceState(null, "", "/photos/42#exif")
    window.dispatchEvent(new PopStateEvent("popstate", { state: null }))

    expect(window.history.state).toEqual({ phemModal: entry.phemModal, phemModalDepth: 1 })
    const go = vi.spyOn(window.history, "go").mockImplementation(() => {})
    dialog().querySelector("[data-phem-modal-close]").click()
    await settle()
    expect(go).toHaveBeenCalledExactlyOnceWith(-1)
  })

  it("does not open a page that still loads when the user closes the modal", async () => {
    await gallery()
    const root = `<div id="phem-root" data-controller="phem" data-phem-state-value="{}" data-phem-signature-value="p42"><a id="next" href="/photos/43" data-phem-modal>Next</a></div>`
    fetch.mockResolvedValueOnce(photoPage(42, root))
    await open()
    let answer
    fetch.mockReturnValueOnce(new Promise((resolve) => (answer = resolve)))
    vi.spyOn(window.history, "go").mockImplementation(() => {})

    dialog().querySelector("#next").click()
    dialog().querySelector("[data-phem-modal-close]").click()
    await settle()
    answer(photoPage(43))
    await settle()

    expect(window.location.pathname).toBe("/photos/42")
    expect(document.title).toBe("Photo 42")
  })

  it("gives the close button the label of the app", async () => {
    await gallery()
    pageRoot().setAttribute("data-phem-modal-close-label", "Cerrar")
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()

    expect(dialog().querySelector("[data-phem-modal-close]").getAttribute("aria-label")).toBe("Cerrar")
  })

  it("asks the guard of the page in the modal before it closes", async () => {
    await gallery()
    const root = `<div id="phem-root" data-controller="phem" data-action="input->phem#dispatch" data-phem-state-value="{}" data-phem-signature-value="p42"><form data-phem-guard="Discard the caption?"><input name="caption" data-phem-bind="c1.caption" value=""></form></div>`
    fetch.mockResolvedValueOnce(photoPage(42, root))
    await open()
    const input = dialog().querySelector("input")
    input.value = "Sunset"
    input.dispatchEvent(new Event("input", { bubbles: true }))
    const go = vi.spyOn(window.history, "go").mockImplementation(() => {})
    const confirm = answers(false)
    vi.stubGlobal("confirm", confirm)

    dialog().querySelector("[data-phem-modal-close]").click()
    await settle()

    expect(confirm).toHaveBeenCalledExactlyOnceWith("Discard the caption?")
    expect(dialog().open).toBe(true)
    expect(go).not.toHaveBeenCalled()

    // Back: the user keeps the page, and the history goes forward to the modal again.
    const base = { turbo: { restorationIdentifier: window.history.state.phemModal.base, restorationIndex: 0 } }
    window.dispatchEvent(new PopStateEvent("popstate", { state: base }))
    expect(dialog()).not.toBeNull()
    expect(go).toHaveBeenCalledExactlyOnceWith(1)

    confirm.mockReturnValue(true)
    dialog().querySelector("[data-phem-modal-close]").click()
    await settle()
    expect(go).toHaveBeenLastCalledWith(-1)
  })

  it("keeps the <Head> stylesheet of the document of the page under the modal", async () => {
    document.head.insertAdjacentHTML("beforeend", `<template data-phem-head="0"><link rel="stylesheet" href="/app.css"></template><link rel="stylesheet" href="/app.css" data-phem-head>`)
    await gallery()
    fetch.mockResolvedValueOnce(
      new Response(
        `<html><head><title>Photo 42</title><template data-phem-head="0"><link rel="stylesheet" href="/admin.css"></template></head><body><div data-controller="phem" data-phem-state-value="{}" data-phem-signature-value="p42"><h1>Photo 42</h1></div></body></html>`,
        { status: 200, headers: { "Content-Type": "text/html" } },
      ),
    )
    await open()

    const hrefs = () => [...document.head.querySelectorAll('link[rel="stylesheet"][data-phem-head]')].map((l) => l.getAttribute("href"))
    expect(hrefs()).toEqual(["/app.css", "/admin.css"])

    document.dispatchEvent(new Event("turbo:before-render"))
    expect(hrefs()).toEqual(["/app.css"])
    for (const el of document.head.querySelectorAll("[data-phem-head]")) el.remove()
  })

  it("closes when the browser blocks the question of the guard", async () => {
    await gallery()
    const root = `<div id="phem-root" data-controller="phem" data-action="input->phem#dispatch" data-phem-state-value="{}" data-phem-signature-value="p42"><form data-phem-guard="Discard?"><input data-phem-bind="c1.caption" value=""></form></div>`
    fetch.mockResolvedValueOnce(photoPage(42, root))
    await open()
    const input = dialog().querySelector("input")
    input.value = "Sunset"
    input.dispatchEvent(new Event("input", { bubbles: true }))
    // A blocked dialog gives false at once.
    vi.stubGlobal("confirm", vi.fn(() => false))
    const go = vi.spyOn(window.history, "go").mockImplementation(() => {})

    dialog().querySelector("[data-phem-modal-close]").click()
    await settle()

    expect(go).toHaveBeenCalledExactlyOnceWith(-1)
  })

  it("keeps the question of the guard when the user confirmed a leave that did not happen", async () => {
    await gallery()
    const root = `<div id="phem-root" data-controller="phem" data-action="input->phem#dispatch" data-phem-state-value="{}" data-phem-signature-value="p42"><form data-phem-guard="Discard?"><input data-phem-bind="c1.caption" value=""></form><a id="next" href="/photos/43" data-phem-modal>Next</a></div>`
    fetch.mockResolvedValueOnce(photoPage(42, root))
    await open()
    const input = dialog().querySelector("input")
    input.value = "Sunset"
    input.dispatchEvent(new Event("input", { bubbles: true }))
    vi.stubGlobal("confirm", answers(true))
    const controller = application.getControllerForElementAndIdentifier(modalRoot(), "phem")
    fetch.mockReturnValueOnce(new Promise(() => {}))

    dialog().querySelector("#next").click()

    expect(controller.guard.leaving).toBe(false)
  })

  it("gives the page under the modal its current title when it closes", async () => {
    // The `<Head>` of the document gives the default title, and the server prints the title of
    // the page with `{{ head() }}`.
    document.head.querySelector("title")?.remove()
    document.head.insertAdjacentHTML("beforeend", `<template data-phem-head="0"><title>Phem</title></template><title data-phem-head>(2) Gallery</title>`)
    await gallery(`<template data-phem-head="1"><title>(2) Gallery</title></template><a id="open" href="/photos/42" data-phem-modal>Photo 42</a>`)
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()
    expect(document.title).toBe("Photo 42")

    // A push of the gallery changes its <Head> while the modal is open.
    pageRoot().querySelector("template[data-phem-head]").content.querySelector("title").textContent = "(3) Gallery"
    document.dispatchEvent(new Event("turbo:before-render"))

    expect(document.title).toBe("(3) Gallery")
    for (const el of document.head.querySelectorAll("[data-phem-head]")) el.remove()
  })

  it("keeps the default title of the document of the page in the modal after a morph", async () => {
    document.head.querySelector("title")?.remove()
    document.head.insertAdjacentHTML("beforeend", `<template data-phem-head="0"><title>Phem</title></template><title data-phem-head>Gallery</title>`)
    await gallery(`<template data-phem-head="1"><title>Gallery</title></template><a id="open" href="/photos/42" data-phem-modal>Photo 42</a>`)
    fetch.mockResolvedValueOnce(
      new Response(
        `<html><head><template data-phem-head="0"><title>Admin</title></template><title data-phem-head>Admin</title></head><body><div id="phem-root" data-controller="phem" data-action="click->phem#dispatch" data-phem-state-value="{}" data-phem-signature-value="p42" data-phem-loading-delay-value="0"><phem-c data-phem-c="c1"><button id="like" data-phem-on-click="c1.like">Like</button></phem-c></div></body></html>`,
        { status: 200, headers: { "Content-Type": "text/html" } },
      ),
    )
    await open()
    expect(document.title).toBe("Admin")

    fetch.mockResolvedValueOnce(json(answer(`<button id="like" data-phem-on-click="c1.like">Liked</button>`)))
    const done = nextDone()
    modalRoot().querySelector("#like").click()
    await done
    await new Promise((resolve) => requestAnimationFrame(() => setTimeout(resolve, 0)))

    expect(document.title).toBe("Admin")
    document.dispatchEvent(new Event("turbo:before-render"))
    expect(document.title).toBe("Gallery")
    for (const el of document.head.querySelectorAll("[data-phem-head]")) el.remove()
  })

  it("drops a redirect whose body came after the modal closed", async () => {
    await gallery()
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()
    // The headers come at once, and the body after the close.
    let send
    const body = new ReadableStream({ start: (controller) => (send = controller) })
    fetch.mockResolvedValueOnce(new Response(body, { status: 200, headers: { "Content-Type": "application/json" } }))

    modalRoot().querySelector("#like").click()
    await settle()
    document.dispatchEvent(new Event("turbo:before-render"))
    send.enqueue(new TextEncoder().encode(JSON.stringify({ redirect: "/elsewhere", changes: {}, signature: "s2" })))
    send.close()
    await settle()
    await settle()

    expect(Turbo.visit).not.toHaveBeenCalled()
  })

  it("gives the ids of the page in the modal to the document", async () => {
    await gallery(`<label for="caption">Gallery caption</label><input id="caption"><a id="open" href="/photos/42" data-phem-modal>Photo 42</a>`)
    const root = `<div id="phem-root" data-controller="phem" data-phem-state-value="{}" data-phem-signature-value="p42"><label for="caption">Caption</label><input id="caption"></div>`
    fetch.mockResolvedValueOnce(photoPage(42, root))
    await open()

    expect(document.getElementById("caption")).toBe(modalRoot().querySelector("input"))
    expect(modalRoot().querySelector("label").control).toBe(modalRoot().querySelector("input"))
  })

  it("shows no error message for an event of a modal that closed", async () => {
    await gallery()
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()
    let reply
    fetch.mockReturnValueOnce(new Promise((resolve) => (reply = resolve)))
    vi.spyOn(console, "error").mockImplementation(() => {})

    modalRoot().querySelector("#like").click()
    await settle()
    document.dispatchEvent(new Event("turbo:before-render"))
    reply(new Response("Error", { status: 500 }))
    await settle()
    await settle()

    expect(document.querySelector(".phem-error")).toBeNull()
  })

  it("asks no second question after the user confirmed the guard", async () => {
    await gallery()
    const root = `<div id="phem-root" data-controller="phem" data-action="input->phem#dispatch" data-phem-state-value="{}" data-phem-signature-value="p42"><form data-phem-guard="Discard?"><input data-phem-bind="c1.caption" value=""></form><a id="next" href="/photos/43" data-phem-modal>Next</a></div>`
    fetch.mockResolvedValueOnce(photoPage(42, root))
    await open()
    const input = dialog().querySelector("input")
    input.value = "Sunset"
    input.dispatchEvent(new Event("input", { bubbles: true }))
    vi.stubGlobal("confirm", vi.fn(() => true))
    const controller = application.getControllerForElementAndIdentifier(modalRoot(), "phem")
    fetch.mockResolvedValueOnce(new Response("Not found", { status: 404, headers: { "Content-Type": "text/html" } }))

    dialog().querySelector("#next").click()

    expect(confirm).toHaveBeenCalledOnce()
    await vi.waitFor(() => expect(Turbo.visit).toHaveBeenCalledOnce())
    expect(controller.guard.leaving).toBe(true)
  })

  it("gives the focus to the new page of the modal", async () => {
    await gallery()
    const root = `<div id="phem-root" data-controller="phem" data-phem-state-value="{}" data-phem-signature-value="p42"><a id="next" href="/photos/43" data-phem-modal>Next</a></div>`
    fetch.mockResolvedValueOnce(photoPage(42, root))
    await open()
    dialog().querySelector("#next").focus()

    fetch.mockResolvedValueOnce(photoPage(43))
    dialog().querySelector("#next").click()
    await vi.waitFor(() => expect(document.title).toBe("Photo 43"))

    expect(document.activeElement).toBe(dialog().querySelector("[data-phem-modal-close]"))
  })

  it("goes forward to the fragment of the page after a cancelled Back", async () => {
    await gallery()
    const root = `<div id="phem-root" data-controller="phem" data-action="input->phem#dispatch" data-phem-state-value="{}" data-phem-signature-value="p42"><form data-phem-guard="Discard?"><input data-phem-bind="c1.caption" value=""></form></div>`
    const navigation = { currentEntry: { index: 0 } }
    vi.stubGlobal("navigation", navigation)
    const base = window.history.state
    fetch.mockResolvedValueOnce(photoPage(42, root))
    document.getElementById("open").click()
    await vi.waitFor(() => expect(modalRoot()).not.toBeNull())
    navigation.currentEntry.index = 1
    const input = dialog().querySelector("input")
    input.value = "Sunset"
    input.dispatchEvent(new Event("input", { bubbles: true }))

    // A fragment link: a new entry at index 2.
    navigation.currentEntry.index = 2
    window.history.pushState(null, "", "/photos/42#comments")
    window.dispatchEvent(new PopStateEvent("popstate", { state: null }))

    // Back to the gallery, and the user keeps the page: forward to the entry of the fragment.
    vi.stubGlobal("confirm", answers(false))
    const go = vi.spyOn(window.history, "go").mockImplementation(() => {})
    navigation.currentEntry.index = 0
    window.dispatchEvent(new PopStateEvent("popstate", { state: base }))

    expect(go).toHaveBeenCalledExactlyOnceWith(2)
  })

  it("lets the browser open a new tab", async () => {
    await gallery(`<a id="open" href="/photos/42" data-phem-modal>Photo</a><a id="blank" href="/photos/42" target="_blank" data-phem-modal>Tab</a>`)

    const ctrl = new MouseEvent("click", { bubbles: true, cancelable: true, ctrlKey: true })
    document.getElementById("open").dispatchEvent(ctrl)
    const blank = new MouseEvent("click", { bubbles: true, cancelable: true })
    document.getElementById("blank").dispatchEvent(blank)
    await settle()

    expect(fetch).not.toHaveBeenCalled()
    expect(dialog()).toBeNull()
  })

  it("does not stay in the snapshot of the page", async () => {
    await gallery()
    fetch.mockResolvedValueOnce(photoPage(42))
    await open()

    document.dispatchEvent(new Event("turbo:before-cache"))

    expect(dialog()).toBeNull()
    expect(pageRoot().hasAttribute("data-phem-url-value")).toBe(false)
  })
})
