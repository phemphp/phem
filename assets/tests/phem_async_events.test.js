import { afterEach, beforeAll, beforeEach, describe, expect, it, onTestFinished, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import * as Turbo from "@hotwired/turbo"
import PhemController from "../src/phem_controller.js"
import { asyncTimeout, AsyncSlots, endSender, holdToast, startSender } from "../src/phem_async_events.js"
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
      (url, { body, signal }) =>
        new Promise((resolve, reject) => {
          signal?.addEventListener("abort", () => reject(signal.reason))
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
  // The events that still run: a root with one holds the pushed toasts of the other roots.
  await settle()
  for (const request of requests) request.answer({}, 500)
  await settle()
  vi.unstubAllGlobals()
})

const ADD = `<button id="add" data-phem-on-click="c1.add">0</button>`
const REPORT = `<button id="report" data-phem-on-click="c1.report" data-phem-async-click="120">Report</button>`
const PAGE = `${ADD}${REPORT}<p id="summary"></p>`
const SHOW = { handler: "c1.show", data: '{"call":"show"}', signature: "s-show" }

// The request number `count` of the page, when it left.
async function sent(count) {
  await vi.waitFor(() => expect(requests.length).toBe(count))

  return requests.at(-1)
}

// The phem events that reach the window: `<name> <handler>`.
function record(...names) {
  const events = []
  for (const name of names) {
    const listener = ({ detail }) => events.push(detail.ok === undefined ? `${name} ${detail.handler}` : `${name} ${detail.handler} ${detail.ok}`)
    window.addEventListener(`phem:${name}`, listener)
    onTestFinished(() => window.removeEventListener(`phem:${name}`, listener))
  }

  return events
}

function quiet() {
  vi.spyOn(console, "error").mockImplementation(() => {})
  vi.spyOn(console, "warn").mockImplementation(() => {})
  window.addEventListener("phem:error", (e) => e.preventDefault(), { once: true })
}

describe("an event of an #[Async] handler", () => {
  it("does not hold the other events of the page, and its calls run on the state of then", async () => {
    await mount(PAGE)
    const events = record("send", "receive", "done")

    click("#report")
    const report = await sent(1)
    expect(report.body).toMatchObject({ handler: "c1.report", signature: "s1", event: { type: "click" } })
    expect(report.body.async).toMatch(/^[0-9a-f]{24}$/)
    expect(report.body.event).not.toHaveProperty("async")

    // The user clicks while the handler runs.
    click("#add")
    const add = await sent(2)
    expect(add.body).not.toHaveProperty("async")
    add.answer(answer(PAGE.replace(">0<", ">1<")))
    await vi.waitFor(() => expect(document.getElementById("add").textContent).toBe("1"))

    report.answer({ calls: [SHOW], events: [] })
    const show = await sent(3)
    expect(show.body).toMatchObject({ handler: "c1.show", signature: "s2", event: { type: "then" }, call: { data: SHOW.data, signature: "s-show" } })
    show.answer(answer(PAGE.replace(">0<", ">1<").replace("></p>", ">Sales</p>"), {}, { signature: "s3" }))

    await vi.waitFor(() => expect(events.at(-1)).toBe("done c1.report true"))
    expect(document.getElementById("summary").textContent).toBe("Sales")
    expect(events).toEqual([
      "send c1.report", "send c1.add", "receive c1.add", "done c1.add true",
      "receive c1.report", "send c1.show", "receive c1.show", "done c1.show true", "done c1.report true",
    ])
  })

  it("starts after the events before it, with their state", async () => {
    await mount(PAGE)
    click("#add")
    click("#report")
    const add = await sent(1)
    await settle()
    expect(requests).toHaveLength(1)

    add.answer(answer(PAGE))
    expect((await sent(2)).body).toMatchObject({ handler: "c1.report", signature: "s2" })
  })

  it("sends the state that it started with when the server asks for it", async () => {
    await mount(PAGE, `data-phem-state-inline-value="0"`)
    click("#report")
    const report = await sent(1)
    expect(report.body).not.toHaveProperty("state")

    // Another event changes the state before the answer.
    click("#add")
    const add = await sent(2)
    add.answer(answer(PAGE.replace(">0<", ">1<"), { phem0a: '{"n":1}' }))
    await vi.waitFor(() => expect(document.getElementById("add").textContent).toBe("1"))

    report.answer({ state: "required" }, 409)
    expect((await sent(3)).body).toMatchObject({ handler: "c1.report", state: "{}", signature: "s1", async: report.body.async })
  })

  it("runs a handler one time at the same time, and four events at most", async () => {
    const buttons = [1, 2, 3, 4, 5].map((n) => `<button id="b${n}" data-phem-on-click="c1.report~${n}" data-phem-async-click="120">${n}</button>`).join("")
    await mount(buttons)
    click("#b1")
    click("#b1")
    click("#b2")
    click("#b3")
    await sent(3)
    await settle()
    expect(requests.map(({ body }) => body.handler)).toEqual(["c1.report~1", "c1.report~2", "c1.report~3"])

    click("#b4")
    click("#b5")
    await sent(4)
    await settle()
    expect(requests).toHaveLength(4)

    // A place for another handler first: the first one of the button still runs.
    requests[1].answer({ calls: [], events: [] })
    expect((await sent(5)).body.handler).toBe("c1.report~5")
    requests[0].answer({ calls: [], events: [] })
    expect((await sent(6)).body.handler).toBe("c1.report~1")
  })

  it("runs the async method of a call beside the queue too", async () => {
    await mount(PAGE)
    const events = record("done")
    click("#add")
    ;(await sent(1)).answer(answer(PAGE, {}, { calls: [{ handler: "c1.build", data: "{}", signature: "s-build", async: 5 }] }))
    const build = await sent(2)
    expect(build.body).toMatchObject({ handler: "c1.build", call: { data: "{}", signature: "s-build" }, async: expect.stringMatching(/^[0-9a-f]{24}$/) })
    expect(events).toEqual(["done c1.add true"])

    click("#add")
    ;(await sent(3)).answer(answer(PAGE))
    build.answer({ calls: [SHOW], events: [] })
    ;(await sent(4)).answer(answer(PAGE))
    await vi.waitFor(() => expect(events).toEqual(["done c1.add true", "done c1.add true", "done c1.show true", "done c1.build true"]))
  })

  it("shows the loading state on its element and its phem:loading elements, not on the component", async () => {
    await mount(`${REPORT}<span id="wait" data-phem-loading="c1.report" hidden>…</span>`)
    click("#report")
    const report = await sent(1)
    await vi.waitFor(() => expect(document.getElementById("wait").hidden).toBe(false))
    expect(document.getElementById("report").getAttribute("aria-busy")).toBe("true")
    expect(document.querySelector("phem-c").hasAttribute("aria-busy")).toBe(false)

    report.answer({ calls: [SHOW], events: [] })
    const show = await sent(2)
    expect(document.getElementById("wait").hidden).toBe(false)
    show.answer({ dropped: true })
    await vi.waitFor(() => expect(document.getElementById("wait").hidden).toBe(true))
    expect(document.getElementById("report").hasAttribute("aria-busy")).toBe(false)
  })

  it("locks its element to the end of its calls", async () => {
    const page = `<button id="report" data-phem-on-click="c1.report" data-phem-async-click="120" data-phem-lock>Report</button>`
    await mount(page)
    click("#report")
    const report = await sent(1)
    report.answer({ calls: [SHOW], events: [] })
    const show = await sent(2)
    click("#report")
    show.answer(answer(page))
    await vi.waitFor(() => expect(document.getElementById("report").hasAttribute("aria-disabled")).toBe(false))
    await settle()
    expect(requests).toHaveLength(2)
  })

  it("keeps its lock and its loading state through the morph of another event", async () => {
    const page = `${ADD}<button id="report" data-phem-on-click="c1.report" data-phem-async-click="120" data-phem-lock>Report</button>`
    await mount(page)
    click("#report")
    const report = await sent(1)
    await vi.waitFor(() => expect(document.getElementById("report").getAttribute("aria-busy")).toBe("true"))

    click("#add")
    ;(await sent(2)).answer(answer(page.replace(">0<", ">1<")))
    await vi.waitFor(() => expect(document.getElementById("add").textContent).toBe("1"))
    await settle()
    const button = document.getElementById("report")
    expect([button.getAttribute("aria-disabled"), button.getAttribute("aria-busy"), button.classList.contains("phem-loading")]).toEqual(["true", "true", true])

    report.answer({ calls: [], events: [] })
    await vi.waitFor(() => expect(button.hasAttribute("aria-busy")).toBe(false))
    expect([button.hasAttribute("aria-disabled"), button.classList.contains("phem-loading")]).toEqual([false, false])
  })

  it("dispatches the browser events of its answer, and does not refresh a stale component", async () => {
    await mount(PAGE)
    const toasts = []
    const listener = ({ detail, target }) => toasts.push([detail.message, target.tagName])
    window.addEventListener("phem:toast", listener)
    onTestFinished(() => window.removeEventListener("phem:toast", listener))
    const controller = application.getControllerForElementAndIdentifier(document.getElementById("phem-root"), "phem")
    controller.stale.add("c9")

    click("#report")
    const report = await sent(1)
    expect(report.body).not.toHaveProperty("stale")
    report.answer({ calls: [], events: [{ name: "toast", detail: { message: "Built" } }] })

    await vi.waitFor(() => expect(toasts).toEqual([["Built", "PHEM-C"]]))
    expect([...controller.stale]).toEqual(["c9"])
  })

  it("takes a redirect", async () => {
    await mount(PAGE)
    click("#report")
    ;(await sent(1)).answer({ redirect: "/reports/2027", events: [] })
    await vi.waitFor(() => expect(Turbo.visit).toHaveBeenCalledOnce())
    expect(new URL(Turbo.visit.mock.calls[0][0]).pathname).toBe("/reports/2027")
  })

  it("fails on its own: the page keeps its events", async () => {
    await mount(PAGE)
    quiet()
    const events = record("done", "error")
    click("#report")
    ;(await sent(1)).answer({}, 500)
    await vi.waitFor(() => expect(events).toEqual(["error c1.report", "done c1.report false"]))

    click("#add")
    ;(await sent(2)).answer(answer(PAGE))
    await vi.waitFor(() => expect(events.at(-1)).toBe("done c1.add true"))
  })

  it("is not ok when one of its calls failed", async () => {
    await mount(PAGE)
    quiet()
    const events = record("done")
    click("#report")
    ;(await sent(1)).answer({ calls: [SHOW, { ...SHOW, handler: "c1.other" }], events: [] })
    ;(await sent(2)).answer({}, 500)
    ;(await sent(3)).answer(answer(PAGE))
    await vi.waitFor(() => expect(events).toEqual(["done c1.show false", "done c1.other true", "done c1.report false"]))
  })

  it("drops the call of a component that left the page", async () => {
    await mount(PAGE)
    const events = record("drop", "done")
    click("#report")
    ;(await sent(1)).answer({ calls: [SHOW], events: [] })
    ;(await sent(2)).answer({ dropped: true })
    await vi.waitFor(() => expect(events).toEqual(["drop c1.show", "done c1.show false", "done c1.report true"]))
    expect(pageSignature()).toBe("s1")
  })

  it("has its own timeout, and no timeout with 0", async () => {
    await mount(REPORT.replace("120", "0.02") + `<button id="free" data-phem-on-click="c1.free" data-phem-async-click="0">Free</button>`, 'data-phem-timeout-value="10"')
    quiet()
    const events = record("done")
    click("#free")
    click("#report")
    await vi.waitFor(() => expect(events).toEqual(["done c1.report false"]))
    expect(requests).toHaveLength(2)

    requests[0].answer({ calls: [], events: [] })
    await vi.waitFor(() => expect(events.at(-1)).toBe("done c1.free true"))
  })

  it("tries again after a fast failure only: a slow handler does not run two times", async () => {
    await mount(PAGE, 'data-phem-retry-delay-value="0"')
    quiet()
    const events = record("done")
    click("#report")
    ;(await sent(1)).answer({}, 502)
    const second = await sent(2)
    expect(second.body.async).toBe(requests[0].body.async)

    // A proxy that stops to wait after some seconds.
    const now = performance.now()
    vi.spyOn(performance, "now").mockReturnValue(now + 6000)
    onTestFinished(() => vi.restoreAllMocks())
    second.answer({}, 502)
    await vi.waitFor(() => expect(events).toEqual(["done c1.report false"]))
    expect(requests).toHaveLength(2)
  })

  it("stops with a phem:cancel click, with its calls", async () => {
    const page = `${PAGE}<button id="stop" data-phem-cancel="c1.report">Stop</button>`
    await mount(page)
    const events = record("drop", "done", "error")

    // While the handler runs.
    click("#report")
    await sent(1)
    click("#stop")
    await vi.waitFor(() => expect(events).toEqual(["done c1.report false"]))

    // While one call runs and another one waits.
    click("#report")
    ;(await sent(2)).answer({ calls: [SHOW, { ...SHOW, handler: "c1.other" }], events: [] })
    await sent(3)
    click("#stop")
    await vi.waitFor(() => expect(events.slice(1)).toEqual(["done c1.show false", "drop c1.other", "done c1.report false"]))

    click("#add")
    expect((await sent(4)).body.handler).toBe("c1.add")
  })

  it("does not change the page after the root left it", async () => {
    await mount(PAGE)
    click("#report")
    const report = await sent(1)
    document.body.innerHTML = ""
    await settle()
    report.answer({ calls: [SHOW], events: [] })
    await settle()
    expect(requests).toHaveLength(1)
  })

  it("empties the file inputs of its submit when the method of its call takes the files", async () => {
    await mount(`<form id="form" data-phem-on-submit="c1.import" data-phem-async-submit="120"><input type="file" name="csv"></form>`)
    const input = document.querySelector("input")
    const file = new File(["a"], "a.csv")
    let files = [file]
    Object.defineProperty(input, "files", { get: () => files })
    Object.defineProperty(input, "value", { get: () => "", set: () => (files = []) })
    const controller = application.getControllerForElementAndIdentifier(document.getElementById("phem-root"), "phem")
    const parent = { payload: { type: "submit", fileInputs: [[input, [file]]] } }

    controller.runCalls(parent, [SHOW])
    const show = await sent(1)
    expect(show.body.event).toEqual({ type: "then" })
    show.answer({ ...answer(""), streams: "", clearFiles: true })
    await vi.waitFor(() => expect(files).toEqual([]))
  })

  it("keeps the type of an event of the browser for its calls: they are not actions of the user", async () => {
    await mount(PAGE)
    const controller = application.getControllerForElementAndIdentifier(document.getElementById("phem-root"), "phem")
    controller.runCalls({ payload: { type: "poll" } }, [SHOW, { ...SHOW, handler: "c1.other" }])
    const show = await sent(1)
    expect(show.body.event).toEqual({ type: "poll" })
    show.answer(answer(PAGE))
    expect((await sent(2)).body.handler).toBe("c1.other")
  })
})

describe("the offline queue", () => {
  it("keeps the calls of an event, and not the event that made them", async () => {
    await mount(PAGE)
    const controller = application.getControllerForElementAndIdentifier(document.getElementById("phem-root"), "phem")
    click("#report")
    const report = await sent(1)
    expect([...controller.jobs].map((job) => job.handler)).toEqual(["c1.report"])
    report.answer({ calls: [SHOW], events: [] })
    const show = await sent(2)
    expect([...controller.jobs].map((job) => job.handler)).toEqual(["c1.show"])
    show.answer(answer(PAGE))
    await vi.waitFor(() => expect(controller.jobs.size).toBe(0))
  })

  it("replays an event in the queue, and its calls after it", async () => {
    await mount(PAGE)
    const controller = application.getControllerForElementAndIdentifier(document.getElementById("phem-root"), "phem")
    const event = (handler, more = {}) => ({ handler, event: { type: "click", value: null, checked: null, key: null, form: null, ...more }, bound: {} })
    controller.queue = controller.replayOfflineQueue([{ state: "{}", signature: "s0", events: [event("c1.report", { async: 120 }), event("c1.add")] }])

    const report = await sent(1)
    expect(report.body).toMatchObject({ handler: "c1.report", signature: "s0", async: expect.any(String) })
    await settle()
    expect(requests).toHaveLength(1)

    report.answer({ calls: [SHOW], events: [] })
    const add = await sent(2)
    expect(add.body).toMatchObject({ handler: "c1.add", signature: "s0" })
    add.answer(answer(PAGE))
    expect((await sent(3)).body).toMatchObject({ handler: "c1.show", signature: "s2" })
  })
})

describe("a toast that the handler pushes to all the tabs", () => {
  const toast = (token) => `<turbo-stream action="phem-toast" data-phem-sender="${token}" data-phem-toast="{&quot;message&quot;:&quot;Built&quot;}"></turbo-stream>`

  // The toasts of the page while and after an event that ends with `end(request)`.
  async function toastsOf(end) {
    await mount(PAGE)
    const toasts = []
    const listener = ({ detail }) => toasts.push(detail.message)
    window.addEventListener("phem:toast", listener)
    onTestFinished(() => window.removeEventListener("phem:toast", listener))
    const controller = application.getControllerForElementAndIdentifier(document.getElementById("phem-root"), "phem")

    click("#report")
    const report = await sent(1)
    controller.receive(toast(report.body.async))
    controller.receive(toast("another"))
    await settle()
    const before = [...toasts]
    end(report)
    await settle()
    await settle()
    controller.receive(toast(report.body.async))

    return { before, after: toasts.slice(before.length) }
  }

  it("shows one time, with the answer", async () => {
    expect(await toastsOf((report) => report.answer({ calls: [], events: [{ name: "toast", detail: { message: "Answer" } }] }))).toEqual({ before: ["Built"], after: ["Answer"] })
  })

  it("shows after the event failed", async () => {
    quiet()
    const { before, after } = await toastsOf((report) => report.answer({}, 500))
    expect(before).toEqual(["Built"])
    expect(after).toEqual(["Built", "Built"])
  })
})

describe("a pushed toast of the handler, after a visit to another page", () => {
  const toast = (token) => `<turbo-stream action="phem-toast" data-phem-sender="${token}" data-phem-toast="{&quot;message&quot;:&quot;Built&quot;}"></turbo-stream>`
  const receive = (data) => application.getControllerForElementAndIdentifier(document.getElementById("phem-root"), "phem").receive(data)

  // The next page gets the push, and the answer comes with `end(request)`: before the push, or
  // after it.
  async function toastsOf(end, { answerFirst = false } = {}) {
    await mount(PAGE)
    const toasts = []
    const listener = ({ detail }) => toasts.push(detail.message)
    window.addEventListener("phem:toast", listener)
    onTestFinished(() => window.removeEventListener("phem:toast", listener))
    click("#report")
    const report = await sent(1)
    await mount(`<p>Next page</p>`)

    if (!answerFirst) receive(toast(report.body.async))
    await settle()
    expect(toasts).toEqual([])
    end(report)
    await settle()
    await settle()
    if (answerFirst) receive(toast(report.body.async))

    return toasts
  }

  const REPLY = { calls: [], events: [{ name: "toast", detail: { message: "Answer" } }] }

  it("shows when the push comes before the answer", async () => {
    expect(await toastsOf((report) => report.answer(REPLY))).toEqual(["Built"])
  })

  it("shows when the push comes after the answer", async () => {
    expect(await toastsOf((report) => report.answer(REPLY), { answerFirst: true })).toEqual(["Built"])
  })

  it("does not show after a redirect that the page followed", async () => {
    await mount(PAGE)
    const toasts = []
    const listener = ({ detail }) => toasts.push(detail.message)
    window.addEventListener("phem:toast", listener)
    onTestFinished(() => window.removeEventListener("phem:toast", listener))
    click("#report")
    const report = await sent(1)
    receive(toast(report.body.async))
    report.answer({ redirect: "/reports" })
    await vi.waitFor(() => expect(Turbo.visit).toHaveBeenCalledOnce())
    await settle()

    expect(toasts).toEqual([])
  })
})

describe("asyncTimeout", () => {
  it("reads the attribute of the handler of the event", () => {
    document.body.innerHTML = REPORT + ADD + `<form data-phem-on-submit="c1.save" data-phem-async-submit="0"></form>`
    expect(asyncTimeout(document.getElementById("report"), "data-phem-on-click")).toBe(120)
    expect(asyncTimeout(document.getElementById("report"), "data-phem-on-submit")).toBeNull()
    expect(asyncTimeout(document.getElementById("add"), "data-phem-on-click")).toBeNull()
    expect(asyncTimeout(document.querySelector("form"), "data-phem-on-submit")).toBe(0)
    expect(asyncTimeout(document.getElementById("report"), "data-phem-live")).toBeNull()
  })
})

describe("AsyncSlots", () => {
  it("gives the place back after an error, or before the end with release()", async () => {
    const turns = []
    const slots = new AsyncSlots((start) => turns.push(start))
    await expect(slots.run("a", () => { throw new Error("Failed") })).rejects.toThrow("Failed")

    let release, end
    const first = slots.run("a", (free) => new Promise((resolve) => ([release, end] = [free, resolve])))
    const second = slots.run("a", () => "second")
    expect(turns).toHaveLength(0)
    release()
    release()
    expect(turns).toHaveLength(1)
    turns[0]()
    expect(await second).toBe("second")
    end("first")
    expect(await first).toBe("first")
  })
})

describe("the senders", () => {
  it("holds the toasts of an event that runs", () => {
    const token = startSender()
    const show = vi.fn()
    expect(holdToast("0".repeat(24), show)).toBe(false)
    expect(holdToast(token, show)).toBe(true)
    endSender(token, false)
    expect(show).toHaveBeenCalledOnce()
    expect(holdToast(token, show)).toBe(false)
    endSender(token, false)
    expect(show).toHaveBeenCalledOnce()
  })
})

function pageSignature() {
  return application.getControllerForElementAndIdentifier(document.getElementById("phem-root"), "phem").signature
}
