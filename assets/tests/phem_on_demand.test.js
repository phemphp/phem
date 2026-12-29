import { afterEach, beforeEach, describe, expect, it, vi } from "vitest"
import { answer, click, nextDone, settle, stubDialogs } from "./support.js"

vi.mock("@hotwired/turbo", async (original) => ({ ...(await original()), visit: vi.fn() }))

const PARTS = ["modal_route", "upload", "stream_targets", "offline_queue"]

// The parts whose files the page asked for, and the ones whose files do not load.
let loaded
let broken
let application
let Turbo
// The listeners that a copy of the client adds to the page: they go with the copy.
let listeners

const opened = () => vi.waitFor(() => expect(document.querySelector("dialog[data-phem-modal-route]")).not.toBeNull())
const dialog = () => document.querySelector("dialog[data-phem-modal-route]")

function photoPage() {
  return new Response(`<!DOCTYPE html><html><head><title>Photo</title></head><body><div data-controller="phem" data-phem-state-value="{}" data-phem-signature-value="p"><phem-c data-phem-c="c1"><h1>Photo</h1></phem-c></div></body></html>`, { status: 200, headers: { "Content-Type": "text/html" } })
}

// A new copy of the client for each test: no part is there yet.
beforeEach(async () => {
  vi.resetModules()
  loaded = []
  broken = new Set()
  for (const part of PARTS) {
    vi.doMock(`../src/phem_${part}.js`, async (original) => {
      loaded.push(part)
      if (broken.has(part)) throw new TypeError("Failed to fetch dynamically imported module")

      return original()
    })
  }

  listeners = []
  for (const target of [document, window]) {
    const add = target.addEventListener
    vi.spyOn(target, "addEventListener").mockImplementation(function (...args) {
      listeners.push([target, args])
      add.apply(target, args)
    })
  }

  stubDialogs()
  vi.stubGlobal("fetch", vi.fn())
  window.history.replaceState(null, "", "/gallery")
  const { Application } = await import("@hotwired/stimulus")
  Turbo = await import("@hotwired/turbo")
  Turbo.visit.mockClear()
  const { default: PhemController } = await import("../src/phem_controller.js")
  application = Application.start()
  application.register("phem", PhemController)
})

afterEach(async () => {
  document.dispatchEvent(new Event("turbo:before-render"))
  application.stop()
  document.body.innerHTML = ""
  await settle()
  for (const [target, args] of listeners) target.removeEventListener(...args)

  vi.restoreAllMocks()
  vi.unstubAllGlobals()
})

async function mount(markup, attributes = "") {
  const { mount } = await import("./support.js")
  await mount(markup, attributes)
}

describe("the parts of the client that load on demand", () => {
  it("loads no part for a page that uses none", async () => {
    await mount(`<button id="add" data-phem-on-click="c1.add">Add</button>`)
    fetch.mockResolvedValueOnce(new Response(JSON.stringify(answer("<p>1</p>")), { headers: { "Content-Type": "application/json" } }))
    const done = nextDone()
    click("#add")
    await done
    await settle()

    expect(loaded).toEqual([])
  })

  it.each([
    [`<a href="/photos/42" data-phem-modal>Photo</a>`, "", "modal_route"],
    [`<input type="file" name="photo">`, "", "upload"],
    [`<p data-phem-stream="c1.text"></p>`, "", "stream_targets"],
    [`<p>Text</p>`, `data-phem-offline-queue-value="true"`, "offline_queue"],
  ])("loads the part that the markup %s %s needs", async (markup, attributes, part) => {
    await mount(markup, attributes)

    await vi.waitFor(() => expect(loaded).toEqual([part]))
  })

  it("loads the part of the markup that an event adds", async () => {
    await mount(`<button id="add" data-phem-on-click="c1.add">Add</button>`)
    fetch.mockResolvedValueOnce(new Response(JSON.stringify(answer(`<input type="file" name="photo">`)), { headers: { "Content-Type": "application/json" } }))
    click("#add")

    await vi.waitFor(() => expect(loaded).toEqual(["upload"]))
  })

  it("opens the modal of a click that comes before its part", async () => {
    await mount("")
    document.body.insertAdjacentHTML("beforeend", `<a id="open" href="/photos/42" data-phem-modal>Photo</a>`)
    fetch.mockResolvedValueOnce(photoPage())

    expect(document.getElementById("open").dispatchEvent(new MouseEvent("click", { bubbles: true, cancelable: true }))).toBe(false)
    await opened()

    expect(loaded).toEqual(["modal_route"])
    expect(fetch).toHaveBeenCalledTimes(1)
  })

  it("opens only the page of the last click", async () => {
    await mount(`<a id="one" href="/photos/1" data-phem-modal>1</a><a id="two" href="/photos/2" data-phem-modal>2</a>`)
    fetch.mockImplementation(async () => photoPage())
    click("#one")
    click("#two")
    await opened()

    expect(fetch.mock.calls.map(([url]) => new URL(url).pathname)).toEqual(["/photos/2"])
  })

  it("does not open the modal in the page of a visit", async () => {
    await mount("")
    document.body.insertAdjacentHTML("beforeend", `<a id="open" href="/photos/42" data-phem-modal>Photo</a>`)
    click("#open")
    document.dispatchEvent(new Event("turbo:before-render"))
    await vi.waitFor(() => expect(loaded).toEqual(["modal_route"]))
    await settle()

    expect(fetch).not.toHaveBeenCalled()
    expect(dialog()).toBeNull()
  })

  it("visits the page of the link when the part does not load", async () => {
    const error = vi.spyOn(console, "error").mockImplementation(() => {})
    broken.add("modal_route")
    await mount(`<a id="open" href="/photos/42" data-phem-modal>Photo</a>`)
    click("#open")
    await vi.waitFor(() => expect(Turbo.visit).toHaveBeenCalled())

    expect(new URL(Turbo.visit.mock.calls[0][0]).pathname).toBe("/photos/42")
    expect(error).toHaveBeenCalled()
  })

  it("handles the history entry of a modal after a reload of the page", async () => {
    await mount("")
    const other = vi.fn()
    window.addEventListener("popstate", other)
    window.dispatchEvent(new PopStateEvent("popstate", { state: { phemModal: { base: "another page", url: "/", title: "" } } }))
    window.removeEventListener("popstate", other)

    expect(other).not.toHaveBeenCalled()
    await vi.waitFor(() => expect(Turbo.visit).toHaveBeenCalledWith(window.location.href, { action: "replace" }))
  })

  it("shows the answer of a streamed handler when the part does not load", async () => {
    vi.spyOn(console, "error").mockImplementation(() => {})
    broken.add("stream_targets")
    await mount(`<button id="ask" data-phem-on-click="c1.ask">Ask</button><p data-phem-stream="c1.text"></p>`)
    const chunk = `event: chunk\ndata: ${JSON.stringify({ fiber: "c1", target: "text", text: "Hel" })}\n\n`
    const frame = `event: answer\ndata: ${JSON.stringify(answer(`<p id="result">Hello</p>`))}\n\n`
    fetch.mockResolvedValueOnce(new Response(chunk + frame, { headers: { "Content-Type": "text/event-stream" } }))
    const done = nextDone()
    click("#ask")

    expect((await done).detail.ok).toBe(true)
    await vi.waitFor(() => expect(document.getElementById("result")?.textContent).toBe("Hello"))
  })

  it("sends the files of an event with no progress when the part does not load", async () => {
    broken.add("upload")
    await mount(`<div id="zone" data-phem-on-drop="c1.add"></div>`)
    document.getElementById("phem-root").setAttribute("data-action", "drop->phem#dispatch")
    await settle()
    fetch.mockResolvedValueOnce(new Response(JSON.stringify(answer("<p>1</p>")), { headers: { "Content-Type": "application/json" } }))
    const drop = new Event("drop", { bubbles: true, cancelable: true })
    drop.dataTransfer = { files: [new File(["x"], "a.txt")], types: [], getData: () => "" }
    const done = nextDone()
    document.getElementById("zone").dispatchEvent(drop)

    expect((await done).detail.ok).toBe(true)
    expect(loaded).toEqual(["upload"])
    expect(fetch.mock.calls[0][1].body.getAll("_phem_files[]")).toHaveLength(1)
  })

  it("keeps an event that waits for the connection since before the offline queue loaded", async () => {
    const saved = []
    vi.doMock("../src/phem_offline_queue.js", async () => {
      await new Promise((resolve) => setTimeout(resolve, 20))

      return {
        OfflineQueue: class {
          static supported = () => true
          take = async () => []
          save = (record) => saved.push(record)
          remove() {}
          close() {}
        },
      }
    })
    vi.spyOn(navigator, "onLine", "get").mockReturnValue(false)
    await mount(`<button id="add" data-phem-on-click="c1.add">Add</button>`, `data-phem-offline-queue-value="true"`)
    click("#add")

    await vi.waitFor(() => expect(saved.at(-1)?.events.map(({ handler }) => handler)).toEqual(["c1.add"]))
  })
})
