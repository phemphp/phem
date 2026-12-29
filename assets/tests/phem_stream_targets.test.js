import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import * as Turbo from "@hotwired/turbo"
import PhemController from "../src/phem_controller.js"
import { answer, click, mount, settle } from "./support.js"

// The stream of an #[Async, Streamed] handler: the page takes other events while it runs.

// A redirect is a Turbo visit: jsdom cannot load a page.
vi.mock("@hotwired/turbo", async (original) => ({ ...(await original()), visit: vi.fn() }))

let application

beforeAll(() => {
  application = Application.start()
  application.register("phem", PhemController)
})

// The requests that wait for the server, in their order.
let requests

beforeEach(() => {
  requests = []
  Turbo.visit.mockClear()
  vi.stubGlobal(
    "fetch",
    vi.fn((url, { body, signal }) => {
      const encoder = new TextEncoder()

      return new Promise((resolve, reject) => {
        let stream = null
        const open = () => {
          if (stream) return
          resolve(new Response(new ReadableStream({ start: (controller) => (stream = controller) }), { headers: { "Content-Type": "text/event-stream; charset=UTF-8" } }))
        }
        const send = (event, data) => {
          open()
          stream.enqueue(encoder.encode(`event: ${event}\ndata: ${JSON.stringify(data)}\n\n`))
        }

        signal?.addEventListener("abort", () => (stream ? stream.error(signal.reason) : reject(signal.reason)))
        requests.push({
          body: JSON.parse(body),
          answer: (data, status = 200) => resolve(new Response(JSON.stringify(data), { status, headers: { "Content-Type": "application/json" } })),
          append: (text, target = "answer") => send("chunk", { fiber: "c1", target, text }),
          replace: (html, target = "answer") => send("chunk", { fiber: "c1", target, html, replace: true }),
          end: (data) => {
            send("answer", data)
            stream.close()
          },
          error: (status) => {
            send("error", { status })
            stream.close()
          },
        })
      })
    }),
  )
})

afterEach(async () => {
  document.body.innerHTML = ""
  await settle()
  for (const request of requests) request.answer({}, 500)
  await settle()
  vi.unstubAllGlobals()
})

const ADD = { handler: "c1.add", data: '{"call":"add"}', signature: "s-add" }

// The page of a chat: its messages, and the text of the answer that runs. `stream` is the content
// of the server in the element of the stream.
function chat({ count = 0, messages = [], before = "", stream = "", open = true } = {}) {
  return `
    <button id="count" data-phem-on-click="c1.count">${count}</button>
    <button id="answers" data-phem-on-click="c1.answer" data-phem-async-click="120">Answer</button>
    <button id="stop" type="button" data-phem-cancel="c1.answer">Stop</button>
    <ol>${messages.map((message) => `<li>${message}</li>`).join("")}</ol>
    ${before}
    ${open ? `<p class="n${count}" data-phem-stream="c1.answer">${stream}</p>` : ""}`
}

const target = () => document.querySelector("[data-phem-stream]")
const text = () => target()?.textContent

async function sent(count) {
  await vi.waitFor(() => expect(requests.length).toBe(count))

  return requests.at(-1)
}

const shows = (value) => vi.waitFor(() => expect(text()).toBe(value))

// The user clicks on the counter while the handler streams, and the page morphs to `html`.
async function count(html) {
  const before = requests.length
  click("#count")
  const request = await sent(before + 1)
  request.answer(answer(html))
  await vi.waitFor(() => expect(document.getElementById("count").textContent).toBe(html.match(/c1\.count">(\d+)/)[1]))
}

async function stream(options, ...parts) {
  await mount(chat(options))
  click("#answers")
  const request = await sent(1)
  for (const part of parts) request.append(part)
  await vi.waitFor(() => expect(text()).toContain(parts.join("")))

  return request
}

describe("the stream of an #[Async] handler", () => {
  it("keeps its text through the morph of another event, with its nodes", async () => {
    const request = await stream({}, "Marie ", "Curie ")
    const el = target()
    const nodes = [...el.childNodes]

    await count(chat({ count: 1 }))

    expect(target()).toBe(el)
    expect([...el.childNodes]).toEqual(nodes)
    expect([...el.childNodes].every((node, i) => node === nodes[i])).toBe(true)
    expect(el.className).toBe("n1")
    expect(el.getAttribute("aria-busy")).toBe("true")
    expect(el.hasAttribute("id")).toBe(false)

    request.append("was a physicist")
    await shows("Marie Curie was a physicist")
  })

  it("gives its place to the result of its call in one render", async () => {
    const request = await stream({}, "Marie Curie")
    const seen = []
    const observer = new MutationObserver(() => seen.push([text(), document.querySelectorAll("li").length]))
    observer.observe(document.getElementById("phem-root"), { childList: true, subtree: true, characterData: true })

    request.end({ calls: [ADD], events: [] })
    const add = await sent(2)
    expect(text()).toBe("Marie Curie")

    add.answer(answer(chat({ messages: ["Marie Curie"] })))
    await vi.waitFor(() => expect(document.querySelectorAll("li").length).toBe(1))
    observer.disconnect()

    expect(text()).toBe("")
    expect(target().hasAttribute("aria-busy")).toBe(false)
    expect(seen).toEqual([["", 1]])
  })

  it("keeps its element for the result, when the row of the result has the key of its row", async () => {
    const rows = (answers) => `
      <button id="answers" data-phem-on-click="c1.answer" data-phem-async-click="120">Answer</button>
      <ol>
        ${answers.map((answer, i) => `<li data-phem-key="${i}"><p>${answer}</p></li>`).join("")}
        <li data-phem-key="${answers.length}"><p data-phem-stream="c1.answer"></p></li>
      </ol>`
    await mount(rows([]))
    click("#answers")
    const request = await sent(1)
    request.append("Marie")
    await shows("Marie")
    const el = target()

    request.end({ calls: [ADD], events: [] })
    ;(await sent(2)).answer(answer(rows(["Marie Curie"])))
    await vi.waitFor(() => expect(document.querySelectorAll("li").length).toBe(2))

    expect(document.querySelector("li p")).toBe(el)
    expect(el.outerHTML).toBe("<p>Marie Curie</p>")
    expect(target().outerHTML).toBe('<p data-phem-stream="c1.answer"></p>')
  })

  it("keeps the text to the answer of the last call", async () => {
    const request = await stream({}, "Marie")

    request.end({ calls: [{ ...ADD, handler: "c1.count" }, ADD], events: [] })
    ;(await sent(2)).answer(answer(chat({ count: 1 })))
    const last = await sent(3)
    expect(text()).toBe("Marie")

    last.answer(answer(chat({ count: 1, messages: ["Marie"] })))
    await shows("")
  })

  it("keeps the text to the end of a call that is async too", async () => {
    const request = await stream({}, "Thinking. ")

    request.end({ calls: [{ handler: "c1.write", async: 120, data: "{}", signature: "s-write" }], events: [] })
    const write = await sent(2)
    write.append("Marie")
    await shows("Thinking. Marie")

    write.end({ calls: [ADD], events: [] })
    ;(await sent(3)).answer(answer(chat({ messages: ["Marie"] })))
    await shows("")
  })

  it("gives the content of the server back when the last call does not render the element", async () => {
    const request = await stream({ stream: "<i>Ask me</i>" }, "Marie")

    request.end({ calls: [ADD], events: [] })
    ;(await sent(2)).answer({ changes: {}, signature: "s2" })

    await shows("Ask me")
    expect(target().innerHTML).toBe("<i>Ask me</i>")
  })

  it("gives the content of the server back when the handler has no call", async () => {
    const request = await stream({ stream: "<i>Ask me</i>" }, "Marie")
    await count(chat({ count: 1, stream: "<i>Ask me again</i>" }))
    expect(target().innerHTML).toBe("<i>Ask me again</i>Marie")

    request.end({ calls: [], events: [] })
    await shows("Ask me again")
    expect(target().hasAttribute("aria-busy")).toBe(false)
  })

  it("keeps a replaced content, and gives the newest content of the server back", async () => {
    await mount(chat({ stream: "0 rows" }))
    click("#answers")
    const request = await sent(1)
    request.replace("<b>1 row</b>")
    await shows("1 row")
    const row = target().firstChild

    await count(chat({ count: 1, stream: "No rows" }))
    expect(target().innerHTML).toBe("<b>1 row</b>")
    expect(target().firstChild).toBe(row)

    request.replace("<b>2 rows</b>")
    await shows("2 rows")
    request.end({ calls: [], events: [] })
    await shows("No rows")
  })

  it("renders its component again when the server kept a component that the stream took out", async () => {
    await mount(chat({ stream: '<i data-phem-c="c9">Loading</i>' }))
    click("#answers")
    const request = await sent(1)
    click("#count")
    const add = await sent(2)
    request.replace("Marie")
    await shows("Marie")

    add.answer(answer(chat({ count: 1, stream: '<template data-phem-keep="c9"></template>' })))
    const refresh = await sent(3)
    expect(refresh.body).toMatchObject({ stale: ["c1"], event: { refresh: true } })
    expect(text()).toBe("Marie")

    refresh.answer(answer(chat({ count: 1, stream: '<i data-phem-c="c9">Loading…</i>' })))
    await settle()
    request.end({ calls: [], events: [] })
    await shows("Loading…")
  })

  it("matches its element when the page gets an element before it", async () => {
    const request = await stream({}, "Marie")
    const el = target()

    await count(chat({ count: 1, before: '<p class="notice">Saved</p>' }))

    expect(target()).toBe(el)
    expect(text()).toBe("Marie")
    expect(document.querySelector(".notice").textContent).toBe("Saved")
    request.append(" Curie")
    await shows("Marie Curie")
  })

  it("goes on while its element is not in the page, and shows all its text when it comes back", async () => {
    const request = await stream({ stream: "<i>Ask me</i>" }, "Marie ")

    await count(chat({ count: 1, open: false }))
    expect(target()).toBeNull()
    request.append("Curie ")
    await settle()

    await count(chat({ count: 2, stream: "<i>Ask me</i>" }))
    expect(target().innerHTML).toBe("<i>Ask me</i>Marie Curie ")
    request.append("was")
    await shows("Ask meMarie Curie was")

    request.end({ calls: [], events: [] })
    await shows("Ask me")
  })

  it("moves its text to an element that a push put in the page", async () => {
    const request = await stream({}, "Marie ")

    target().outerHTML = '<p data-phem-stream="c1.answer"><i>New</i></p>'
    request.append("Curie")
    await shows("NewMarie Curie")

    request.error(500)
    vi.spyOn(console, "error").mockImplementation(() => {})
    window.addEventListener("phem:error", (e) => e.preventDefault(), { once: true })
    await shows("New")
  })

  it("stops with a phem:cancel click, and gives the content of the server back", async () => {
    const request = await stream({ stream: "<i>Ask me</i>" }, "Marie")
    const done = []
    window.addEventListener("phem:done", (e) => done.push(e.detail), { once: true })

    click("#stop")
    await shows("Ask me")
    await vi.waitFor(() => expect(done).toMatchObject([{ handler: "c1.answer", ok: false, cancelled: true }]))
    expect(request.body.async).toMatch(/^[0-9a-f]{24}$/)
  })

  it("keeps two streams at the same time, each one to its end", async () => {
    const page = (n, log) => `${chat({ count: n })}<button id="imports" data-phem-on-click="c1.import" data-phem-async-click="120"></button><ul data-phem-stream="c1.log">${log}</ul>`
    await mount(page(0, ""))
    click("#answers")
    const answers = await sent(1)
    click("#imports")
    const imports = await sent(2)
    answers.append("Marie")
    imports.append("SKU-1", "log")
    const log = () => document.querySelector("ul").textContent
    await vi.waitFor(() => expect([text(), log()]).toEqual(["Marie", "SKU-1"]))

    await count(page(1, ""))
    expect([text(), log()]).toEqual(["Marie", "SKU-1"])

    answers.end({ calls: [], events: [] })
    await shows("")
    expect(log()).toBe("SKU-1")
    imports.end({ calls: [], events: [] })
    await vi.waitFor(() => expect(log()).toBe(""))
  })

  it("removes only its own text from an element that another stream writes too", async () => {
    await mount(`${chat()}<button id="imports" data-phem-on-click="c1.import" data-phem-async-click="120"></button>`)
    click("#answers")
    const answers = await sent(1)
    click("#imports")
    const imports = await sent(2)
    answers.append("Marie")
    await shows("Marie")
    imports.append("SKU-1")
    await shows("MarieSKU-1")
    answers.append("Curie")
    await shows("MarieSKU-1Curie")

    answers.end({ calls: [ADD], events: [] })
    ;(await sent(3)).answer(answer(chat({ messages: ["Marie Curie"] })))
    await shows("SKU-1")
    expect(target().getAttribute("aria-busy")).toBe("true")

    imports.end({ calls: [], events: [] })
    await shows("")
  })

  it("keeps its text while the page leaves after a redirect", async () => {
    const request = await stream({}, "Bye")

    request.end({ redirect: "/orders" })

    await vi.waitFor(() => expect(Turbo.visit).toHaveBeenCalled())
    await settle()
    expect(text()).toBe("Bye")
  })

  it("is not in the snapshot of the page that Turbo caches", async () => {
    await stream({ stream: "<i>Ask me</i>" }, "Marie")

    document.dispatchEvent(new CustomEvent("turbo:before-cache"))

    expect(text()).toBe("Ask me")
    expect(target().hasAttribute("aria-busy")).toBe(false)
  })

  it("leaves no busy element after a visit that keeps the layout", async () => {
    await mount(`<div data-phem-persist="Layout"><button id="ask" data-phem-on-click="c1.ask" data-phem-async-click="120" data-phem-stream="c1.answer">Ask</button></div>`)
    const newBody = document.body.cloneNode(true)
    const button = document.getElementById("ask")
    click("#ask")
    await vi.waitFor(() => expect(requests).toHaveLength(1))
    // The stream starts while the loading state shows.
    await vi.waitFor(() => expect(button.getAttribute("aria-busy")).toBe("true"))
    requests[0].append("Ada")
    await vi.waitFor(() => expect(button.textContent).toBe("AskAda"))

    // The render of a visit, with no `turbo:before-cache`: a morph of the body.
    const render = new CustomEvent("turbo:before-render", { detail: { newBody, render: () => {} } })
    document.dispatchEvent(render)
    await render.detail.render(document.body, newBody)

    expect(document.getElementById("ask")).toBe(button)
    expect(button.textContent).toBe("Ask")
    expect(button.hasAttribute("aria-busy")).toBe(false)
    requests[0].end({ calls: [], events: [] })
    await settle()
    await settle()
    expect(button.hasAttribute("aria-busy")).toBe(false)
  })

  it("warns one time about a target that its component does not have", async () => {
    const warn = vi.spyOn(console, "warn").mockImplementation(() => {})
    const request = await stream({}, "Marie")

    request.append("a", "missing")
    request.append("b", "missing")
    request.append(" Curie")
    await shows("Marie Curie")

    expect(warn.mock.calls).toEqual([['[phem] the chunks for "missing" have no phem:stream="missing" element in their component']])
  })
})
