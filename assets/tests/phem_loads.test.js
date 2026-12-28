import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import * as Turbo from "@hotwired/turbo"
import PhemController from "../src/phem_controller.js"
import { fiberOf, joinAnswers, joinRequest, Loads } from "../src/phem_loads.js"
import { answer, click, mount, settle } from "./support.js"

// A redirect and a reload are Turbo visits: jsdom cannot load a page.
vi.mock("@hotwired/turbo", async (original) => ({ ...(await original()), visit: vi.fn() }))

let application

beforeAll(() => {
  application = Application.start()
  application.register("phem", PhemController)
})

// The requests that wait for the server, in their order: {body, answer(data, status), fail(error)}.
let requests

beforeEach(() => {
  requests = []
  Turbo.visit.mockClear()
  vi.stubGlobal(
    "fetch",
    vi.fn(
      (url, { body }) =>
        new Promise((resolve, reject) => {
          requests.push({
            body: JSON.parse(body),
            answer: (data, status = 200) => resolve(new Response(JSON.stringify(data), { status, headers: { "Content-Type": "application/json" } })),
            fail: reject,
          })
        }),
    ),
  )
})

afterEach(async () => {
  document.body.innerHTML = ""
  await settle()
  for (const request of requests) request.answer({}, 500)
  await settle()
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
})

const ADD = `<button id="add" data-phem-on-click="c1.add">0</button>`
const boundary = (id, html) => `<phem-c data-phem-c="${id}">${html ?? `<phem-suspense data-phem-load="${id}.load"><p>Loading ${id}…</p></phem-suspense>`}</phem-c>`
const stream = (id, html) => `<turbo-stream action="replace" method="morph" targets="[data-phem-c=${id}]"><template>${boundary(id, html)}</template></turbo-stream>`
const loaded = (id, html, extra = {}) => ({ streams: stream(id, html), changes: { [id]: '{"status":"loaded"}' }, signature: `s-${id}`, ...extra })
const clicked = (count, rest) => answer(`<button id="add" data-phem-on-click="c1.add">${count}</button>${rest}`, { c1: `{"count":${count}}` }, { signature: `s-click-${count}` })
const joined = (ids, extra = {}) => ({ streams: "", changes: Object.fromEntries(ids.map((id) => [id, '{"status":"loaded"}'])), signature: "s-joined", joined: ids, ...extra })

// The request number `count` of the page, when it left.
async function sent(count) {
  await vi.waitFor(() => expect(requests.length).toBe(count))

  return requests[count - 1]
}

const text = (selector) => document.querySelector(selector)?.textContent
const shows = (selector, value) => vi.waitFor(() => expect(text(selector)).toBe(value))
const events = (name) => {
  const seen = []
  document.body.addEventListener(name, (e) => seen.push(e.detail))

  return seen
}

describe("a load that runs beside the other events", () => {
  it("goes in the page with its own answer when nothing changed", async () => {
    await mount(`${ADD}${boundary("b1")}`)
    const load = await sent(1)
    expect(load.body).toMatchObject({ handler: "b1.load", event: { type: "load" }, bound: {} })

    load.answer(loaded("b1", "<p id='report'>Rows 3</p>"))
    await shows("#report", "Rows 3")

    click("#add")
    expect((await sent(2)).body).toMatchObject({ handler: "c1.add", signature: "s-b1", state: '{\n"b1":{"status":"loaded"}\n}' })
  })

  it("lets a click run, and then joins its content with the state of now", async () => {
    await mount(`${ADD}${boundary("b1")}`)
    const [sends, dones] = [events("phem:send"), events("phem:done")]
    const load = await sent(1)
    click("#add")
    const add = await sent(2)
    add.answer(clicked(1, boundary("b1")))
    await shows("#add", "1")
    expect(text("phem-suspense")).toBe("Loading b1…")

    load.answer(loaded("b1", "<p id='report'>Rows 3</p>", { events: [{ name: "loaded", detail: 1 }], query: { values: { page: "1", year: "2026" }, push: [] } }))
    const join = await sent(3)
    expect(join.body).toMatchObject({
      handler: "b1.load",
      event: { type: "load" },
      state: '{\n"c1":{"count":1}\n}',
      signature: "s-click-1",
      load: { state: '{\n"b1":{"status":"loaded"}\n}', signature: "s-b1", heard: [] },
    })
    expect(join.body).not.toHaveProperty("stale")
    expect(document.getElementById("report")).toBeNull()

    join.answer(joined(["b1"]))
    await shows("#report", "Rows 3")
    expect(text("#add")).toBe("1")
    expect(sends.map(({ handler }) => handler)).toEqual(["c1.add"])
    await vi.waitFor(() => expect(dones).toEqual([expect.objectContaining({ handler: "c1.add", ok: true }), expect.objectContaining({ handler: "b1.load", ok: true })]))

    click("#add")
    expect((await sent(4)).body).toMatchObject({ signature: "s-joined", state: '{\n"b1":{"status":"loaded"},\n"c1":{"count":1}\n}' })
  })

  it("holds the next events while it joins", async () => {
    await mount(`${ADD}${boundary("b1")}`)
    const load = await sent(1)
    click("#add")
    ;(await sent(2)).answer(clicked(1, boundary("b1")))
    await shows("#add", "1")
    load.answer(loaded("b1", "<p id='report'>Rows 3</p>"))
    const join = await sent(3)
    click("#add")
    await settle()
    expect(requests.length).toBe(3)

    join.answer(joined(["b1"]))
    expect((await sent(4)).body).toMatchObject({ handler: "c1.add", signature: "s-joined" })
  })

  it("waits for the event that runs when its answer comes", async () => {
    await mount(`${ADD}${boundary("b1")}`)
    const load = await sent(1)
    click("#add")
    const add = await sent(2)
    load.answer(loaded("b1", "<p id='report'>Rows 3</p>"))
    await settle()
    expect(requests.length).toBe(2)

    add.answer(clicked(1, boundary("b1")))
    expect((await sent(3)).body.load.signature).toBe("s-b1")
  })

  it("runs with the other loads, four at a time", async () => {
    await mount(`${ADD}${["b1", "b2", "b3", "b4", "b5"].map((id) => `<div id="in-${id}"></div>`).join("")}`)
    for (const id of ["b1", "b2", "b3", "b4", "b5"]) {
      document.getElementById(`in-${id}`).innerHTML = boundary(id)
      controller().loadBoundaries()
      await settle()
    }

    expect(requests.map(({ body }) => body.handler)).toEqual(["b1.load", "b2.load", "b3.load", "b4.load"])
    requests[1].answer(loaded("b2", "<p id='two'>Two</p>"))
    await shows("#two", "Two")
    expect((await sent(5)).body.handler).toBe("b5.load")

    requests[0].answer(loaded("b1", "<p id='one'>One</p>"))
    expect((await sent(6)).body).toMatchObject({ handler: "b1.load", load: { signature: "s-b1" }, signature: "s-b2" })
  })

  it("keeps the text that the user typed during the load", async () => {
    const field = `<input id="name" data-phem-bind="c1.name" value="">`
    await mount(`${field}${boundary("b1")}`)
    const load = await sent(1)
    document.getElementById("name").value = "Ada"
    load.answer({ ...loaded("b1", ""), streams: answer(`${field}${boundary("b1", "<p id='report'>Rows 3</p>")}`).streams })

    await shows("#report", "Rows 3")
    expect(document.getElementById("name").value).toBe("Ada")
  })

  it("does not send the bound values: they go with the next event", async () => {
    await mount(`<input id="name" data-phem-bind="c1.name" value="">${ADD}`)
    document.getElementById("name").value = "Ada"
    document.querySelector("[data-phem-c=c1]").insertAdjacentHTML("beforeend", boundary("b1"))
    controller().loadBoundaries()
    expect((await sent(1)).body.bound).toEqual({})

    click("#add")
    expect((await sent(2)).body.bound).toEqual({ "c1.name": "Ada" })
  })

  it("leaves out what it rendered around its boundary when it joins", async () => {
    await mount(`${ADD}${boundary("b1")}`)
    const load = await sent(1)
    click("#add")
    ;(await sent(2)).answer(clicked(1, boundary("b1")))
    await shows("#add", "1")

    load.answer({ ...loaded("b1", ""), streams: answer(`${ADD}${boundary("b1", "<p id='report'>Rows 3</p>")}`).streams })
    ;(await sent(3)).answer(joined(["b1"]))
    await shows("#report", "Rows 3")
    expect(text("#add"), "the render of the click is newer").toBe("1")
  })

  it("renders the content again after a refresh of the full page", async () => {
    await mount(`${ADD}${boundary("b1")}`)
    const load = await sent(1)
    click("#add")
    ;(await sent(2)).answer({ streams: "", changes: {}, signature: "s-refresh", refreshed: true })
    await settle()
    load.answer(loaded("b1", "<p id='report'>Rows 3</p>"))
    const join = await sent(3)

    expect(join.body.stale).toEqual(["b1"])
    join.answer(joined(["b1"], { streams: stream("b1", "<p id='report'>Rows 4</p>") }))
    await shows("#report", "Rows 4")
  })

  it("sends a large state with its signature only, and both states when the server needs them", async () => {
    await mount(`${ADD}${boundary("b1")}`, `data-phem-state-inline-value="10"`)
    const load = await sent(1)
    click("#add")
    ;(await sent(2)).answer(clicked(1, boundary("b1")))
    await shows("#add", "1")
    load.answer(loaded("b1", "<p id='report'>Rows 3</p>"))

    const join = await sent(3)
    expect(join.body).not.toHaveProperty("state")
    expect(join.body.load).toEqual({ signature: "s-b1", heard: [] })
    join.answer({ state: "required" }, 409)
    const again = await sent(4)
    expect(again.body.state).toBe('{\n"c1":{"count":1}\n}')
    expect(again.body.load.state).toBe('{\n"b1":{"status":"loaded"}\n}')
    again.answer(joined(["b1"]))
    await shows("#report", "Rows 3")
  })
})

describe("a load whose content the page does not take", () => {
  it("ends when the boundary left the page", async () => {
    await mount(`${ADD}${boundary("b1")}`)
    const [drops, dones] = [events("phem:drop"), events("phem:done")]
    const load = await sent(1)
    click("#add")
    ;(await sent(2)).answer(clicked(1, ""))
    await shows("#add", "1")
    load.answer(loaded("b1", "<p id='report'>Rows 3</p>"))
    ;(await sent(3)).answer({ dropped: true })

    await vi.waitFor(() => expect(dones.at(-1)).toMatchObject({ handler: "b1.load", ok: false, dropped: true }))
    expect(drops).toEqual([expect.objectContaining({ handler: "b1.load" })])
    await settle()
    expect(requests.length).toBe(3)
    expect(document.getElementById("report")).toBeNull()

    // The page shows it again: it loads.
    click("#add")
    ;(await sent(4)).answer(clicked(2, boundary("b1")))
    expect((await sent(5)).body.handler).toBe("b1.load")
  })

  it("does not leave when its boundary left the page while it waited for a place", async () => {
    const dropped = events("phem:drop")
    await mount(`${ADD}${["b1", "b2", "b3", "b4", "b5", "b6"].map((id) => `<div id="in-${id}"></div>`).join("")}`)
    for (const id of ["b1", "b2", "b3", "b4", "b5", "b6"]) {
      document.getElementById(`in-${id}`).innerHTML = boundary(id)
      controller().loadBoundaries()
      await settle()
    }

    document.getElementById("in-b5").innerHTML = ""
    requests[0].answer(loaded("b1", "<p id='one'>One</p>"))
    expect((await sent(5)).body.handler).toBe("b6.load")
    expect(dropped).toMatchObject([{ handler: "b5.load" }])
  })

  it("loads again in the queue after an event that the content did not hear", async () => {
    await mount(`${ADD}${boundary("b1")}${boundary("b2")}`)
    const load = await sent(1)
    expect(load.body.handler).toEqual(["b1.load", "b2.load"])
    click("#add")
    ;(await sent(2)).answer({ streams: "", changes: {}, signature: "s-add", heard: ["f1", "f2"] })
    await settle()
    load.answer({ streams: stream("b1", "<p id='cart'>0 items</p>") + stream("b2", "<p id='report'>Rows 3</p>"), changes: {}, signature: "s-load" })
    const join = await sent(3)
    expect(join.body.load.heard).toEqual(["f1", "f2"])

    join.answer(joined(["b2"]))
    await shows("#report", "Rows 3")
    expect(text("phem-suspense"), "not the content of before the event").toBe("Loading b1…")
    const again = await sent(4)
    expect(again.body).toMatchObject({ handler: "b1.load", signature: "s-joined" })
    expect(again.body).not.toHaveProperty("load")

    // No event changes the page during this load: it is the last one.
    click("#add")
    await settle()
    expect(requests.length).toBe(4)
    again.answer(loaded("b1", "<p id='cart'>1 item</p>"))
    await shows("#cart", "1 item")
    expect((await sent(5)).body.handler).toBe("c1.add")
  })

  it("loads again when the state that it left with is not valid any more", async () => {
    vi.spyOn(console, "error").mockImplementation(() => {})
    await mount(`${ADD}${boundary("b1")}`)
    const load = await sent(1)
    click("#add")
    ;(await sent(2)).answer(clicked(1, boundary("b1")))
    await shows("#add", "1")
    load.answer({ reload: true }, 409)

    expect((await sent(3)).body).toMatchObject({ handler: "b1.load", signature: "s-click-1" })
    expect(Turbo.visit).not.toHaveBeenCalled()
  })

  it("keeps the fallback after an error, also when the event that joins it fails", async () => {
    vi.spyOn(console, "error").mockImplementation(() => {})
    window.addEventListener("phem:error", (e) => e.preventDefault(), { once: true })
    await mount(`${ADD}${boundary("b1")}`)
    const dones = events("phem:done")
    const load = await sent(1)
    click("#add")
    ;(await sent(2)).answer(clicked(1, boundary("b1")))
    await shows("#add", "1")
    load.answer(loaded("b1", "<p id='report'>Rows 3</p>"))
    ;(await sent(3)).answer({}, 500)
    await vi.waitFor(() => expect(dones.at(-1)).toMatchObject({ handler: "b1.load", ok: false, status: 500 }))
    await settle()

    expect(text("phem-suspense")).toBe("Loading b1…")
    expect(requests.length).toBe(3)
    click("#add")
    expect((await sent(4)).body).toMatchObject({ handler: "c1.add", signature: "s-click-1" })
  })

  it("drops when the page leaves", async () => {
    await mount(`${ADD}${boundary("b1")}`)
    const dones = events("phem:done")
    const load = await sent(1)
    click("#add")
    ;(await sent(2)).answer({ redirect: "/orders" })
    await vi.waitFor(() => expect(Turbo.visit).toHaveBeenCalled())
    load.answer(loaded("b1", "<p id='report'>Rows 3</p>"))

    await vi.waitFor(() => expect(dones.at(-1)).toMatchObject({ handler: "b1.load", dropped: true }))
    expect(requests.length).toBe(2)
  })
})

describe("Loads", () => {
  it("knows the boundaries that load, that failed, and that show their fallback again", () => {
    const loads = new Loads()
    loads.start("b1.load")
    loads.keep(new Set())
    expect(loads.has("b1.load"), "its load runs").toBe(true)

    expect(loads.end(["b1.load"])).toBe(false)
    loads.keep(new Set(["b1.load"]))
    expect(loads.has("b1.load"), "it shows its fallback after an error").toBe(true)

    loads.keep(new Set())
    expect(loads.has("b1.load")).toBe(false)

    loads.start("b1.load")
    loads.again(["b1.load"])
    expect(loads.end(["b1.load"])).toBe(true)
    expect(loads.has("b1.load")).toBe(false)
    expect(loads.isInQueue("b1.load")).toBe(true)
    loads.keep(new Set(["b1.load"]))
    expect(loads.isInQueue("b1.load")).toBe(true)
    loads.keep(new Set())
    expect(loads.isInQueue("b1.load")).toBe(false)
  })

  it("tells what changed since a load left", () => {
    const loads = new Loads()
    const load = loads.leave(["b1.load"], "{}", {})
    loads.note({})
    expect(loads.arrive(load, "{}")).toBe(false)
    expect(loads.arrive(loads.leave(["b1.load"], "{}", {}), '{"a":1}')).toBe(true)

    const other = loads.leave(["b1.load"], "{}", {})
    loads.note({ heard: ["f1"], refreshed: false })
    loads.note({ heard: ["f1", "f2"] })
    expect(loads.arrive(other, "{}")).toBe(true)
    expect([...other.heard]).toEqual(["f1", "f2"])
    expect(load.heard.size).toBe(0)
  })

  it("forgets a load that failed", () => {
    const loads = new Loads()
    const failed = loads.leave(["b1.load", "b2.load"], "{}", {})
    const other = loads.leave(["b3.load"], "{}", {})
    loads.end(["b1.load", "b2.load"])
    loads.note({ heard: ["f1"] })

    expect(failed.heard.size).toBe(0)
    expect(other.heard.size).toBe(1)
  })
})

describe("the request and the answer of a join", () => {
  // The ids of the fibers of a shape: the last byte of the id is the number.
  const id = (n) => `phem0000000000${n.toString(16).padStart(2, "0")}`
  const entry = (n, depth) => `${btoa(String.fromCharCode(0, 0, 0, 0, 0, n)).replace(/\+/g, "-").replace(/\//g, "_")}AAAAAAAA${depth}`

  it("tells the components of the content that have no element", () => {
    // 1 > 2 (the boundary) > 3, 4 > 5, and 6 after the boundary.
    const state = `{\n"_tree":"${[entry(1, 0), entry(2, 1), entry(3, 2), entry(4, 2), entry(5, 3), entry(6, 1)].join(",")}"\n}`
    const load = { heard: new Set() }
    const answered = { streams: stream(id(2), boundary(id(3), "Shown")), signature: "s2" }

    expect(joinRequest(load, state, answered, [id(2)], new Set())).toEqual({ state, signature: "s2", heard: [], missing: [id(4)] })
  })

  it("takes the content of the boundaries out of the render of a component around them", () => {
    const around = `<turbo-stream action="replace" method="morph" targets="[data-phem-c=c1]"><template><phem-c data-phem-c="c1">Old ${boundary("b1", boundary("i1", "One"))}${boundary("b2", "Two")}</phem-c></template></turbo-stream>`
    const feeds = `<turbo-stream action="append" target="i1-items"><template><p>Item</p></template></turbo-stream><turbo-stream action="append" target="c1-items"><template><p>Old</p></template></turbo-stream>`
    const result = joinAnswers(
      { streams: around + feeds, events: [{ name: "a" }], query: { values: { q: "old", page: "2" }, push: ["page"] }, persist: { nav: 1 }, signature: "s1" },
      { streams: "<!-- join -->", events: [{ name: "b" }], query: { values: { q: "new" }, push: [] }, signature: "s2", joined: ["b1"] },
    )

    expect(result).toMatchObject({ events: [{ name: "a" }, { name: "b" }], query: { values: { q: "new", page: "2" }, push: ["page"] }, persist: { nav: 1 }, signature: "s2" })
    const page = document.createElement("template")
    page.innerHTML = result.streams
    expect([...page.content.querySelectorAll("turbo-stream")].map((el) => el.getAttribute("targets") ?? el.getAttribute("target"))).toEqual([`[data-phem-c="b1"]`, "i1-items"])
    expect(page.content.querySelector("template").innerHTML).toBe(boundary("b1", boundary("i1", "One")))
    expect(result.streams.endsWith("<!-- join -->")).toBe(true)
  })

  it("reads the component of a handler", () => {
    expect(fiberOf("phem01.abc~2")).toBe("phem01")
  })
})

function controller() {
  return application.getControllerForElementAndIdentifier(document.getElementById("phem-root"), "phem")
}
