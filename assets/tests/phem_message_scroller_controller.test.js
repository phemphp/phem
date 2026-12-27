import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import PhemController from "../dist/phem_controller.js"
import PhemMessageScrollerController from "../dist/phem_message_scroller_controller.js"
import { click, mount, nextDone, respond, settle } from "./support.js"

let application
let changes

beforeAll(() => {
  application = Application.start()
  application.register("phem", PhemController)
  application.register("phem-message-scroller", PhemMessageScrollerController)
})

// jsdom has no layout. The viewport is 200 px high, at the top of the page. An item has the height of
// its `data-h`, and `data-h="0"` is an item with no box. The content is as high as its items, or as its
// `min-height`.
const HEIGHT = 200
const viewport = () => document.querySelector("[data-phem-message-scroller-target='viewport']")
const content = () => document.querySelector("[data-phem-message-scroller-target='content']")
const item = (id) => document.getElementById(`m${id}`)
const heightOf = (el) => Number(el.dataset.h ?? 0)
const contentHeight = () => Math.max([...content().children].reduce((sum, el) => sum + heightOf(el), 0), parseFloat(content().style.minHeight) || 0)

function stubLayout() {
  const tops = new WeakMap()
  const max = () => Math.max(0, contentHeight() - HEIGHT)
  const define = (name, get, set) => vi.spyOn(Element.prototype, name, "get").mockImplementation(get) && set && vi.spyOn(Element.prototype, name, "set").mockImplementation(set)

  define("clientHeight", function () { return this === viewport() ? HEIGHT : 0 })
  define("scrollHeight", function () { return this === viewport() ? Math.max(HEIGHT, contentHeight()) : 0 })
  define("scrollTop", function () { return Math.min(tops.get(this) ?? 0, max()) }, function (value) { tops.set(this, Math.max(0, Math.min(value, max()))) })
  vi.spyOn(HTMLElement.prototype, "offsetHeight", "get").mockImplementation(function () { return heightOf(this) })
  vi.spyOn(Element.prototype, "getBoundingClientRect").mockImplementation(function () {
    const box = (top, height) => ({ top, bottom: top + height, height, left: 0, right: 0, width: 0 })
    const scrolled = viewport()?.scrollTop ?? 0
    if (this === viewport()) return box(0, HEIGHT)
    if (this === content()) return box(-scrolled, contentHeight())
    if (this.parentElement !== content()) return box(0, 0)

    let top = -scrolled
    for (let el = this.previousElementSibling; el; el = el.previousElementSibling) top += heightOf(el)

    return box(top, heightOf(this))
  })
  Element.prototype.scrollTo = vi.fn(function ({ top }) { this.scrollTop = top })
}

// The items: `3` is a message of 100 px, `[3, 40]` has another height, `[3, 40, true]` starts a turn.
const rows = (items) =>
  items
    .map((it) => (Array.isArray(it) ? it : [it]))
    .map(([id, h = 100, anchor = false]) => `<div id="m${id}" data-h="${h}" data-phem-message-scroller-target="item" ${anchor ? 'data-phem-message-scroller-anchor style="scroll-margin-top: 20px"' : ""}></div>`)
    .join("")

const page = (items, attributes = "") => `
  <div id="s" data-controller="phem-message-scroller" ${attributes}>
    <div data-phem-message-scroller-target="viewport" tabindex="0"><div data-phem-message-scroller-target="content">${rows(items)}</div></div>
    <button id="to-start" data-phem-message-scroller-target="start" inert></button>
    <button id="to-end" data-phem-message-scroller-target="end" inert></button>
  </div>
  <button id="send" data-phem-on-click="c1.send"></button>`

// The user scrolls.
function scroll(top) {
  viewport().scrollTop = top
  viewport().dispatchEvent(new Event("scroll"))
}

const place = (id) => item(id).getBoundingClientRect().top

// The render of a push: no event of the user.
async function push(items) {
  content().innerHTML = rows(items)
  await settle()
}

async function send(items, attributes) {
  respond(page(items, attributes))
  const done = nextDone()
  click("#send")
  await done
  await settle()
}

beforeEach(() => {
  vi.stubGlobal("fetch", vi.fn())
  stubLayout()
  changes = []
})

afterEach(async () => {
  document.body.innerHTML = ""
  await settle()
  window.location.hash = ""
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
})

describe("the first position", () => {
  it("is the end", async () => {
    await mount(page([1, 2, 3, 4]))
    expect(viewport().scrollTop).toBe(200)
    expect(viewport().style.flexDirection).toBe("column")
  })

  it("is the start", async () => {
    await mount(page([1, 2, 3, 4], 'data-phem-message-scroller-default-scroll-position-value="start"'))
    expect(viewport().scrollTop).toBe(0)
  })

  it("is the last turn", async () => {
    await mount(page([1, [2, 50, true], 3, [4, 300]], 'data-phem-message-scroller-default-scroll-position-value="last-anchor"'))
    expect(place(2)).toBe(20)
  })

  it("is the end for a last turn that fits, or with no turn", async () => {
    await mount(page([1, 2, [3, 50, true], 4], 'data-phem-message-scroller-default-scroll-position-value="last-anchor"'))
    expect(viewport().scrollTop).toBe(150)
    await mount(page([1, 2, 3, 4], 'data-phem-message-scroller-default-scroll-position-value="last-anchor"'))
    expect(viewport().scrollTop).toBe(200)
  })

  it("is the message of the hash", async () => {
    window.location.hash = "#m2"
    await mount(page([1, 2, 3, 4]))
    expect(place(2)).toBe(0)
  })

  it("comes with the first message, and with another conversation", async () => {
    await mount(page([]))
    await push([1, 2, 3])
    expect(viewport().scrollTop).toBe(100)

    scroll(0)
    await push([7, 8, 9, 10])
    expect(viewport().scrollTop).toBe(200)
  })
})

describe("at the end", () => {
  it("follows a new message, and a render that replaces the elements", async () => {
    await mount(page([1, 2, 3]))
    await push([1, 2, 3, 4])
    expect(viewport().scrollTop).toBe(200)
    await send([1, 2, 3, 4, 5])
    expect(viewport().scrollTop).toBe(300)
  })

  it("does not follow with no auto-scroll", async () => {
    await mount(page([1, 2, 3], 'data-phem-message-scroller-auto-scroll-value="false"'))
    await push([1, 2, 3, 4])
    expect(viewport().scrollTop).toBe(100)
  })

  it("shows a new message taller than the viewport from its start", async () => {
    await mount(page([1, 2, 3]))
    await push([1, 2, 3, [4, 500]])
    expect(place(4)).toBe(0)
  })

  it("stays at the end when a tall message takes the place of its parts", async () => {
    await mount(page([1, 2, [90, 500]]))
    await push([1, 2, [3, 500]])
    expect(viewport().scrollTop).toBe(500)
  })

  it("stops with a selection of text", async () => {
    await mount(page([1, 2, 3]))
    const text = document.createTextNode("text")
    item(3).append(text)
    document.getSelection().selectAllChildren(item(3))
    content().insertAdjacentHTML("beforeend", rows([4]))
    await settle()
    expect(viewport().scrollTop).toBe(100)
    document.getSelection().removeAllRanges()
  })

  it("stops with the first move up, and starts again at the end", async () => {
    await mount(page([1, 2, 3, 4]))
    scroll(199)
    await push([1, 2, 3, 4, 5])
    expect(viewport().scrollTop).toBe(199)

    scroll(300)
    await push([1, 2, 3, 4, 5, 6])
    expect(viewport().scrollTop).toBe(400)
  })
})

describe("on an old message", () => {
  it("keeps the message in view when older ones come", async () => {
    await mount(page([5, 6, 7, 8]))
    scroll(50)
    await push([3, 4, 5, 6, 7, 8])
    expect(place(5)).toBe(-50)
  })

  it("keeps the first message, not the button that loads the older ones", async () => {
    await mount(page([["older", 30], 5, 6, 7]))
    scroll(0)
    await push([["older", 30], 3, 4, 5, 6, 7])
    expect(place(5)).toBe(30)

    // The button goes away with the oldest messages.
    scroll(0)
    await push([1, 2, 3, 4, 5, 6, 7])
    expect(place(3)).toBe(30)
  })

  it("keeps the next message when the one in view goes away", async () => {
    await mount(page([1, 2, 3, 4, 5]))
    scroll(150)
    await push([1, 3, 4, 5])
    expect(place(3)).toBe(50)
  })
})

describe("a new turn", () => {
  it("goes to the top, with free space below it", async () => {
    await mount(page([1, 2, 3]))
    await push([1, 2, 3, [4, 40, true]])
    expect(place(4)).toBe(20)
    expect(content().style.minHeight).toBe("480px")

    // The answer grows in the space, and then the end stays in view.
    await push([1, 2, 3, [4, 40, true], [5, 100]])
    expect(place(4)).toBe(20)
    await push([1, 2, 3, [4, 40, true], [5, 100], [6, 190]])
    expect(viewport().scrollTop).toBe(430)
  })

  it("comes before a row that stays the last one", async () => {
    await mount(page([1, 2, 3, ["typing", 20]]))
    await push([1, 2, 3, [4, 40, true], ["typing", 20]])
    expect(place(4)).toBe(20)
  })

  it("does not move a user who reads, but for an event of their own", async () => {
    await mount(page([1, 2, 3, 4]))
    scroll(50)
    await push([1, 2, 3, 4, [5, 40, true]])
    expect(viewport().scrollTop).toBe(50)

    await send([1, 2, 3, 4, [5, 40, true], [6, 40, true]])
    expect(place(6)).toBe(20)
  })

  it("is not a turn of an older message", async () => {
    await mount(page([5, 6, 7]))
    await push([[3, 40, true], 4, 5, 6, 7])
    expect(viewport().scrollTop).toBe(240)
    expect(content().style.minHeight).toBe("")
  })

  it("can go away", async () => {
    await mount(page([1, 2, 3]))
    await push([1, 2, 3, [4, 40, true]])
    await push([1, 2, 3])
    await push([1, 2, 3, 5])
    expect(viewport().scrollTop).toBe(200)
  })
})

describe("the buttons", () => {
  beforeEach(() => document.addEventListener("phem-message-scroller:change", (event) => changes.push(event.detail), { once: false }))

  it("show while there are messages on their side", async () => {
    await mount(page([1, 2, 3, 4]))
    const [start, end] = [document.getElementById("to-start"), document.getElementById("to-end")]
    expect([start.inert ?? start.hasAttribute("inert"), end.hasAttribute("inert")]).toEqual([false, true])
    expect(document.getElementById("s").hasAttribute("data-overflow-y-end")).toBe(false)
    expect(changes.at(-1)).toEqual({ atStart: false, atEnd: true })

    scroll(0)
    expect([start.hasAttribute("data-visible"), end.hasAttribute("data-visible")]).toEqual([false, true])
    expect(viewport().hasAttribute("data-overflow-y-end")).toBe(true)
    expect(changes.at(-1)).toEqual({ atStart: true, atEnd: false })
  })

  it("scroll to their end, give the focus to the messages, and keep their state in a morph", async () => {
    await mount(page([1, 2, 3, 4]))
    scroll(0)
    await send([1, 2, 3, 4])
    expect(document.getElementById("to-end").hasAttribute("inert")).toBe(false)

    document.getElementById("to-end").focus()
    click("#to-end")
    viewport().dispatchEvent(new Event("scroll"))
    expect(viewport().scrollTop).toBe(200)
    expect(document.activeElement).toBe(viewport())

    click("#to-start")
    expect(viewport().scrollTop).toBe(0)
  })

  it("scroll to an end that moves", async () => {
    await mount(page([1, 2, 3, 4]))
    scroll(0)
    // A smooth scroll: the browser is not there yet.
    Element.prototype.scrollTo.mockImplementation(() => {})
    click("#to-end")
    scroll(80)
    await push([1, 2, 3, 4, 5])
    expect(viewport().scrollTop).toBe(80)

    vi.useFakeTimers()
    viewport().dispatchEvent(new Event("scroll"))
    viewport().dispatchEvent(new Event("scrollend"))
    vi.advanceTimersByTime(100)
    vi.useRealTimers()
    expect(viewport().scrollTop).toBe(300)
  })

  it("stop their scroll when the user takes it", async () => {
    await mount(page([1, 2, 3, 4]))
    scroll(0)
    Element.prototype.scrollTo.mockImplementation(() => {})
    click("#to-end")
    scroll(80)
    viewport().dispatchEvent(new Event("wheel", { bubbles: true }))
    await push([1, 2, 3, 4, 5])
    expect(viewport().scrollTop).toBe(80)
  })
})
