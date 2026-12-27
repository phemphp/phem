import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import * as Turbo from "@hotwired/turbo"
import PhemController from "../dist/phem_controller.js"
import { IdleTimeout, parseFrame, readFrames } from "../dist/phem_event_stream.js"
import { answer, click, mount, nextDone, respond } from "./support.js"

// The answer of a #[Streamed] handler (see Phem\Http\EventStream): the test sends each frame, so
// it knows what the page shows between two frames.

// A reload is a Turbo visit: jsdom cannot load a page.
vi.mock("@hotwired/turbo", async (original) => ({ ...(await original()), visit: vi.fn() }))

let application

beforeAll(() => {
  application = Application.start()
  application.register("phem", PhemController)
})

beforeEach(() => {
  vi.stubGlobal("fetch", vi.fn())
  Turbo.visit.mockClear()
})

afterEach(() => {
  vi.unstubAllGlobals()
  vi.useRealTimers()
  document.body.innerHTML = ""
})

const encoder = new TextEncoder()

// A body that the test writes. The abort of the request ends it with an error, as in a browser.
function body(signal = null) {
  let controller
  const stream = new ReadableStream({ start: (c) => (controller = c) })
  signal?.addEventListener("abort", () => controller.error(signal.reason))

  return {
    stream,
    write: (text) => controller.enqueue(encoder.encode(text)),
    send: (event, data) => controller.enqueue(encoder.encode(`event: ${event}\ndata: ${JSON.stringify(data)}\n\n`)),
    close: () => controller.close(),
  }
}

// The answer of the next event is a stream: resolves with its body when the request starts.
function respondStream() {
  return new Promise((resolve) => {
    fetch.mockImplementationOnce((_url, { signal }) => {
      const stream = body(signal)
      resolve(stream)

      return Promise.resolve(new Response(stream.stream, { status: 200, headers: { "Content-Type": "text/event-stream; charset=UTF-8" } }))
    })
  })
}

async function frames(text, cut = 7) {
  const bytes = encoder.encode(text)
  const stream = new ReadableStream({
    start(controller) {
      for (let i = 0; i < bytes.length; i += cut) controller.enqueue(bytes.slice(i, i + cut))
      controller.close()
    },
  })
  const out = []
  for await (const frame of readFrames(stream)) out.push(frame)

  return out
}

const CHAT = `
  <form data-phem-on-submit="c1.ask">
    <p id="answer" data-phem-stream="c1.answer"><i>Ask me</i></p>
    <button id="send">Send</button>
    <button id="stop" type="button" data-phem-cancel="c1.ask">Stop</button>
  </form>`

describe("the frames of an event stream", () => {
  it("reads the frames in parts of any size, also in the middle of a character", async () => {
    const text = `event: chunk\ndata: {"text":"Grüße 👋"}\n\n: a comment\n\nevent: answer\ndata: {"a":1}\n\n`

    expect(await frames(text, 1)).toEqual([
      { event: "chunk", data: '{"text":"Grüße 👋"}' },
      { event: "answer", data: '{"a":1}' },
    ])
    expect(await frames(text, 5)).toEqual(await frames(text, 1000))
  })

  it("reads a last frame with no blank line after it, and joins the data lines", async () => {
    expect(await frames("event: error\ndata: {\"status\":\ndata: 500}")).toEqual([{ event: "error", data: '{"status":\n500}' }])
    expect(parseFrame("event: chunk")).toBeNull()
  })
})

describe("the idle timeout of an event", () => {
  it("aborts when no part comes in time, and each part restarts it", () => {
    vi.useFakeTimers()
    const idle = new IdleTimeout(100)

    vi.advanceTimersByTime(90)
    idle.restart()
    vi.advanceTimersByTime(90)
    expect(idle.signal.aborted).toBe(false)

    vi.advanceTimersByTime(10)
    expect(idle.signal.aborted).toBe(true)
    expect(idle.signal.reason.name).toBe("TimeoutError")
  })

  it("aborts with the cancel signal, and stops", () => {
    vi.useFakeTimers()
    const cancel = new AbortController()
    const idle = new IdleTimeout(100, cancel.signal)
    cancel.abort(new DOMException("stop", "AbortError"))

    expect(idle.signal.reason.name).toBe("AbortError")

    const stopped = new IdleTimeout(100)
    stopped.stop()
    vi.advanceTimersByTime(200)
    expect(stopped.signal.aborted).toBe(false)
  })
})

describe("a streamed event", () => {
  it("shows each chunk in its phem:stream element before the answer, then morphs", async () => {
    await mount(CHAT)
    const chunks = []
    window.addEventListener("phem:chunk", (e) => chunks.push([e.target.id, e.detail]))
    const next = respondStream()
    const done = nextDone()
    click("#send")
    const stream = await next

    stream.send("chunk", { fiber: "c1", target: "answer", text: "Marie Curie " })
    await vi.waitFor(() => expect(document.getElementById("answer").textContent).toBe("Ask meMarie Curie "))
    expect(document.getElementById("answer").getAttribute("aria-busy")).toBe("true")
    // The form stays locked until the answer, and the Stop button stays usable.
    expect(document.getElementById("send").getAttribute("aria-disabled")).toBe("true")
    expect(document.getElementById("stop").hasAttribute("aria-disabled")).toBe(false)

    stream.send("chunk", { fiber: "c1", target: "answer", html: "<b>was</b> a physicist", replace: true })
    await vi.waitFor(() => expect(document.getElementById("answer").innerHTML).toBe("<b>was</b> a physicist"))

    stream.send("answer", answer(`<p id="answer" data-phem-stream="c1.answer"></p><ol><li>Marie Curie was a physicist</li></ol>`))
    stream.close()

    expect((await done).detail).toEqual({ handler: "c1.ask", ids: [1], ok: true, status: 200 })
    expect(document.getElementById("answer").textContent).toBe("")
    expect(document.getElementById("answer").hasAttribute("aria-busy")).toBe(false)
    expect(document.querySelector("li").textContent).toBe("Marie Curie was a physicist")
    expect(chunks).toEqual([
      ["answer", { handler: "c1.ask", target: "answer" }],
      ["answer", { handler: "c1.ask", target: "answer" }],
    ])
  })

  // The markup of c1 in the children of c2, that has a target with the same name.
  it("shows a chunk in an element that is in another component", async () => {
    await mount(`
      <div data-phem-c="c1">
        <div data-phem-c="c2"><p id="other" data-phem-stream="c2.answer"></p><p id="answer" data-phem-stream="c1.answer"></p></div>
        <button id="ask" data-phem-on-click="c1.ask">Ask</button>
      </div>`)
    const next = respondStream()
    click("#ask")
    const stream = await next

    stream.send("chunk", { fiber: "c1", target: "answer", text: "Marie" })
    await vi.waitFor(() => expect(document.getElementById("answer").textContent).toBe("Marie"))
    expect(document.getElementById("other").textContent).toBe("")

    stream.send("chunk", { fiber: "c2", target: "answer", text: "Pierre" })
    await vi.waitFor(() => expect(document.getElementById("other").textContent).toBe("Pierre"))
    expect(document.getElementById("answer").textContent).toBe("Marie")

    stream.send("answer", { reload: true })
    stream.close()
  })

  it("puts the old content back and shows the error of an error frame", async () => {
    await mount(CHAT)
    vi.spyOn(console, "error").mockImplementation(() => {})
    const errors = []
    window.addEventListener("phem:error", (e) => errors.push(e.detail) && e.preventDefault(), { once: true })
    const next = respondStream()
    const done = nextDone()
    click("#send")
    const stream = await next

    stream.send("chunk", { fiber: "c1", target: "answer", text: "Marie" })
    stream.send("error", { status: 500 })
    stream.close()

    expect((await done).detail).toEqual({ handler: "c1.ask", ids: [1], ok: false, status: 500 })
    expect(document.getElementById("answer").innerHTML).toBe("<i>Ask me</i>")
    expect(document.getElementById("answer").hasAttribute("aria-busy")).toBe(false)
    expect(errors).toEqual([{ handler: "c1.ask", status: 500, ids: [1] }])
  })

  it("tells the page about a rate limit of an error frame", async () => {
    await mount(CHAT)
    vi.spyOn(console, "warn").mockImplementation(() => {})
    const limited = new Promise((resolve) => window.addEventListener("phem:rate-limited", (e) => resolve(e.detail), { once: true }))
    const next = respondStream()
    click("#send")
    const stream = await next

    stream.send("error", { status: 429, retryAfter: 60 })
    stream.close()

    expect(await limited).toEqual({ handler: "c1.ask", retryAfter: 60 })
  })

  it("fails as a network error when the stream ends with no answer", async () => {
    await mount(CHAT)
    vi.spyOn(console, "error").mockImplementation(() => {})
    window.addEventListener("phem:error", (e) => e.preventDefault(), { once: true })
    const next = respondStream()
    const done = nextDone()
    click("#send")
    const stream = await next

    stream.send("chunk", { fiber: "c1", target: "answer", text: "Marie" })
    stream.close()

    expect((await done).detail).toEqual({ handler: "c1.ask", ids: [1], ok: false, status: null })
    expect(document.getElementById("answer").innerHTML).toBe("<i>Ask me</i>")
  })

  it("loads the page again for a reload answer", async () => {
    await mount(CHAT)
    const next = respondStream()
    const done = nextDone()
    click("#send")
    const stream = await next

    stream.send("chunk", { fiber: "c1", target: "answer", text: "Marie" })
    stream.send("answer", { reload: true })
    stream.close()

    expect((await done).detail).toEqual({ handler: "c1.ask", ids: [1], ok: false, status: 409 })
    expect(document.getElementById("answer").innerHTML).toBe("<i>Ask me</i>")
    expect(Turbo.visit).toHaveBeenCalledOnce()
  })
})

describe("phem:cancel", () => {
  it("stops the stream of the event with no error, and the content comes back", async () => {
    await mount(CHAT)
    const errors = vi.fn()
    window.addEventListener("phem:error", errors, { once: true })
    const next = respondStream()
    const done = nextDone()
    click("#send")
    const stream = await next

    stream.send("chunk", { fiber: "c1", target: "answer", text: "Marie" })
    await vi.waitFor(() => expect(document.getElementById("answer").textContent).toContain("Marie"))
    click("#stop")

    expect((await done).detail).toEqual({ handler: "c1.ask", ids: [1], ok: false, status: null, cancelled: true })
    expect(document.getElementById("answer").innerHTML).toBe("<i>Ask me</i>")
    expect(document.getElementById("send").hasAttribute("aria-disabled")).toBe(false)
    expect(errors).not.toHaveBeenCalled()
    expect(fetch).toHaveBeenCalledOnce()
  })

  it("stops the request before the first frame", async () => {
    await mount(CHAT)
    fetch.mockImplementationOnce((_url, { signal }) => new Promise((_resolve, reject) => signal.addEventListener("abort", () => reject(signal.reason))))
    const done = nextDone()
    click("#send")
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledOnce())
    click("#stop")

    expect((await done).detail).toEqual({ handler: "c1.ask", ids: [1], ok: false, status: null, cancelled: true })
    // No new try.
    expect(fetch).toHaveBeenCalledOnce()
  })

  it("drops an event of the handler that waits in the queue, and not the events of other handlers", async () => {
    const more = `<button id="again" data-phem-on-click="c1.ask">Ask again</button><button id="other" data-phem-on-click="c1.star">Star</button>`
    await mount(`${CHAT}${more}`)
    const next = respondStream()
    const dropped = new Promise((resolve) => window.addEventListener("phem:drop", (e) => resolve(e.detail), { once: true }))
    click("#send")
    await next
    // Two events wait for the stream.
    click("#again")
    click("#other")
    respond(`${CHAT}${more.replace(">Star<", ">Starred<")}`)
    click("#stop")

    expect((await dropped).handler).toBe("c1.ask")
    await vi.waitFor(() => expect(document.getElementById("other").textContent).toBe("Starred"))
    expect(fetch).toHaveBeenCalledTimes(2)
  })

  it("sends a new event of the handler after a stop, also when the stopped one waited", async () => {
    const PICK = `<select id="pick" data-phem-on-change="c1.ask"><option>a</option></select><p data-phem-stream="c1.answer"></p><button id="stop" type="button" data-phem-cancel="c1.ask">Stop</button>`
    const change = () => document.getElementById("pick").dispatchEvent(new Event("change", { bubbles: true }))
    await mount(PICK)
    const next = respondStream()
    change()
    await next
    // It waits for the stream, and the Stop click drops it.
    change()
    click("#stop")
    respond(PICK)
    const done = new Promise((resolve) => window.addEventListener("phem:done", (e) => e.detail.ok && resolve(e.detail)))
    change()

    expect((await done).handler).toBe("c1.ask")
    expect(fetch).toHaveBeenCalledTimes(2)
  })

  it("closes the stream of a page that left, so the handler stops", async () => {
    await mount(CHAT)
    const cancelled = vi.fn()
    let resolve
    fetch.mockImplementationOnce(() => new Promise((r) => (resolve = r)))
    click("#send")
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledOnce())

    document.getElementById("phem-root").remove()
    resolve(new Response(new ReadableStream({ cancel: cancelled }), { status: 200, headers: { "Content-Type": "text/event-stream" } }))

    await vi.waitFor(() => expect(cancelled).toHaveBeenCalledOnce())
  })
})
