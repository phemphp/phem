import { afterEach, beforeAll, beforeEach, describe, expect, it, onTestFinished, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import PhemController from "../dist/phem_controller.js"
import PhemCarouselController from "../dist/phem_carousel_controller.js"
import { click, mount, nextDone, respond, settle } from "./support.js"

let application

beforeAll(() => {
  application = Application.start()
  application.register("phem", PhemController)
  application.register("phem-carousel", PhemCarouselController)
})

beforeEach(() => {
  vi.stubGlobal("fetch", vi.fn())
})

afterEach(() => {
  vi.useRealTimers()
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
  document.body.innerHTML = ""
})

// A carousel with slides, its two buttons, its status and a "Save" button that sends an event.
function carousel(attributes = "", { slides = 5, current = "1", extra = "" } = {}) {
  const items = Array.from({ length: slides }, (_, i) => `<div id="slide-${i + 1}" data-phem-carousel-target="item" role="group" aria-roledescription="slide">${i + 1}</div>`).join("")

  return `<div id="carousel" data-controller="phem-carousel" role="region" aria-roledescription="carousel" ${attributes}>
      <div id="viewport" data-phem-carousel-target="viewport"><div id="track">${items}</div></div>
      <button id="previous" type="button" data-phem-carousel-target="previous">Previous</button>
      <button id="next" type="button" data-phem-carousel-target="next">Next</button>
      <p>Slide <span id="current" data-phem-carousel-target="current">${current}</span> of <span id="count" data-phem-carousel-target="count">${slides}</span></p>
      <button id="save" data-phem-on-click="c1.save">Save</button>
      ${extra}
    </div>`
}

const el = (id) => document.getElementById(id)

// The sizes of the layout: jsdom has none.
let sizes

// jsdom has no layout: the viewport is `view` px on the axis, and each slide is `size` px. The
// boxes follow the scroll position. scrollTo() moves at once, and the test sends the scroll
// events (scrolled()).
function layout({ view = 100, size = 100 } = {}) {
  sizes = { view, size }
  const viewport = el("viewport")
  const vertical = el("carousel").getAttribute("data-phem-carousel-orientation-value") === "vertical"
  const rtl = el("carousel").style.direction === "rtl"
  const count = () => viewport.querySelectorAll("[data-phem-carousel-target='item']").length
  const position = () => (vertical ? viewport.scrollTop : Math.abs(viewport.scrollLeft))

  const define = (name, get) => Object.defineProperty(viewport, name, { configurable: true, get })
  define("clientWidth", () => (vertical ? 100 : sizes.view))
  define("clientHeight", () => (vertical ? sizes.view : 100))
  define("scrollWidth", () => (vertical ? 100 : count() * sizes.size))
  define("scrollHeight", () => (vertical ? count() * sizes.size : 100))

  viewport.getBoundingClientRect = () => ({ top: 0, left: 0, right: vertical ? 100 : sizes.view, bottom: vertical ? sizes.view : 100, width: vertical ? 100 : sizes.view, height: vertical ? sizes.view : 100 })
  viewport.scrollTo = vi.fn(({ left, top }) => {
    if (left !== undefined) viewport.scrollLeft = left
    if (top !== undefined) viewport.scrollTop = top
  })

  for (const item of viewport.querySelectorAll("[data-phem-carousel-target='item']")) box(item, viewport, { vertical, rtl, position })
}

// The box of a slide, from its place in the list.
function box(item, viewport, { vertical, rtl, position }) {
  item.getBoundingClientRect = () => {
    const index = [...viewport.querySelectorAll("[data-phem-carousel-target='item']")].indexOf(item)
    const start = index * sizes.size - position()
    const { size, view } = sizes

    if (vertical) return { top: start, bottom: start + size, left: 0, right: 100, width: 100, height: size }
    if (rtl) return { top: 0, bottom: 100, left: view - start - size, right: view - start, width: size, height: 100 }

    return { top: 0, bottom: 100, left: start, right: start + size, width: size, height: 100 }
  }
}

function controller() {
  return application.getControllerForElementAndIdentifier(el("carousel"), "phem-carousel")
}

async function mountCarousel(attributes = "", options = {}, layoutSizes = {}) {
  await mount(carousel(attributes, options))
  layout(layoutSizes)
  controller().update()
  // The change callbacks of the values.
  await settle()
}

// The render of a scroll waits for the next frame.
const frame = () => new Promise((resolve) => requestAnimationFrame(resolve))

// The scroll events of the browser after a scroll to a snap.
async function scrolled() {
  el("viewport").dispatchEvent(new Event("scroll"))
  el("viewport").dispatchEvent(new Event("scrollend"))
  await frame()
}

// A scroll of the user: a touch, a trackpad.
async function userScroll(position) {
  const vertical = el("carousel").getAttribute("data-phem-carousel-orientation-value") === "vertical"
  if (vertical) el("viewport").scrollTop = position
  else el("viewport").scrollLeft = position
  el("viewport").dispatchEvent(new Event("scroll"))
  await frame()
}

// The scroll position on the axis.
function position() {
  return Math.abs(el("viewport").scrollLeft) + el("viewport").scrollTop
}

function key(name, target = el("next"), init = {}) {
  const event = new KeyboardEvent("keydown", { key: name, bubbles: true, cancelable: true, ...init })
  target.dispatchEvent(event)

  return event
}

// `time` is the time stamp (ms) of the event: the speed of a release comes from it.
function pointer(type, target, x, y = 50, pointerType = "mouse", time = null) {
  const event = new PointerEvent(type, { bubbles: true, cancelable: true, isPrimary: true, button: 0, pointerId: 1, pointerType, clientX: x, clientY: y })
  if (time !== null) Object.defineProperty(event, "timeStamp", { value: time })
  target.dispatchEvent(event)

  return event
}

// The details of the `phem-carousel:select` events.
function selections() {
  const details = []
  document.addEventListener("phem-carousel:select", (event) => details.push(event.detail))

  return details
}

const disabled = (id) => el(id).getAttribute("aria-disabled") === "true" && el(id).hasAttribute("data-disabled")
const enabled = (id) => !el(id).hasAttribute("aria-disabled") && !el(id).hasAttribute("data-disabled")
const index = () => el("carousel").getAttribute("data-phem-carousel-index-value")

// A browser with no `scrollend` event: jsdom has one.
function withoutScrollEnd() {
  let owner = window
  while (owner && !Object.hasOwn(owner, "onscrollend")) owner = Object.getPrototypeOf(owner)
  const descriptor = Object.getOwnPropertyDescriptor(owner, "onscrollend")
  delete owner.onscrollend
  onTestFinished(() => Object.defineProperty(owner, "onscrollend", descriptor))
}

describe("phem-carousel: the buttons", () => {
  it("scrolls to the next and to the previous snap, and sets the index", async () => {
    await mountCarousel()

    click("#next")
    expect(el("viewport").scrollTo).toHaveBeenLastCalledWith({ left: 100 })
    expect(index()).toBe("1")
    await scrolled()

    click("#next")
    expect(el("viewport").scrollTo).toHaveBeenLastCalledWith({ left: 200 })
    expect(index()).toBe("2")
    await scrolled()

    click("#previous")
    expect(el("viewport").scrollTo).toHaveBeenLastCalledWith({ left: 100 })
    expect(index()).toBe("1")
  })

  it("keeps the target of a scroll that runs: two fast clicks go two snaps", async () => {
    await mountCarousel()

    click("#next")
    // The animation is on its way.
    el("viewport").scrollLeft = 30
    el("viewport").dispatchEvent(new Event("scroll"))
    await frame()
    expect(index()).toBe("1")

    click("#next")
    expect(el("viewport").scrollTo).toHaveBeenLastCalledWith({ left: 200 })
    expect(index()).toBe("2")
  })

  it("disables the button of an edge, and a click on it does nothing", async () => {
    await mountCarousel()

    expect(disabled("previous")).toBe(true)
    expect(enabled("next")).toBe(true)

    click("#previous")
    expect(el("viewport").scrollTo).not.toHaveBeenCalled()
    expect(index()).toBe(null)

    controller().scrollTo(4)
    await scrolled()

    expect(enabled("previous")).toBe(true)
    expect(disabled("next")).toBe(true)

    click("#next")
    expect(el("viewport").scrollTo).toHaveBeenCalledTimes(1)
    expect(index()).toBe("4")
  })

  it("wraps with loop, and disables no button", async () => {
    await mountCarousel('data-phem-carousel-loop-value="true"')

    expect(enabled("previous")).toBe(true)
    expect(enabled("next")).toBe(true)

    click("#previous")
    expect(el("viewport").scrollTo).toHaveBeenLastCalledWith({ left: 400 })
    expect(index()).toBe("4")
    await scrolled()
    expect(enabled("next")).toBe(true)

    click("#next")
    expect(el("viewport").scrollTo).toHaveBeenLastCalledWith({ left: 0 })
    expect(index()).toBe("0")
  })

  it("disables the two buttons of a carousel with one snap, also with loop", async () => {
    await mountCarousel('data-phem-carousel-loop-value="true"', { slides: 1 })

    expect(disabled("previous")).toBe(true)
    expect(disabled("next")).toBe(true)
  })

  it("makes one snap of the slides that show together", async () => {
    // 5 slides of a third of the viewport, with the start alignment: 3 snaps.
    await mountCarousel('data-phem-carousel-align-value="start"', {}, { view: 300 })

    expect(el("count").textContent).toBe("3")

    controller().scrollTo(4)
    expect(el("viewport").scrollTo).toHaveBeenLastCalledWith({ left: 200 })
    expect(index()).toBe("2")
    expect(disabled("next")).toBe(true)
  })
})

describe("phem-carousel: the keyboard", () => {
  it("goes to the next and to the previous snap with the horizontal arrows", async () => {
    await mountCarousel()

    expect(key("ArrowRight").defaultPrevented).toBe(true)
    expect(index()).toBe("1")
    await scrolled()

    expect(key("ArrowLeft").defaultPrevented).toBe(true)
    expect(index()).toBe("0")
    await scrolled()

    // The keys of the other axis are free.
    expect(key("ArrowDown").defaultPrevented).toBe(false)
    expect(index()).toBe("0")
  })

  it("swaps the arrows in a right-to-left carousel", async () => {
    await mountCarousel('style="direction: rtl"')

    key("ArrowRight")
    expect(el("viewport").scrollTo).not.toHaveBeenCalled()

    key("ArrowLeft")
    // The scroll position of a right-to-left container is negative.
    expect(el("viewport").scrollTo).toHaveBeenLastCalledWith({ left: -100 })
    expect(index()).toBe("1")
    await scrolled()

    key("ArrowRight")
    expect(el("viewport").scrollTo).toHaveBeenLastCalledWith({ left: -0 })
    expect(index()).toBe("0")
  })

  it("uses the vertical arrows in a vertical carousel", async () => {
    await mountCarousel('data-phem-carousel-orientation-value="vertical"')

    expect(key("ArrowRight").defaultPrevented).toBe(false)
    expect(el("viewport").scrollTo).not.toHaveBeenCalled()

    key("ArrowDown")
    expect(el("viewport").scrollTo).toHaveBeenLastCalledWith({ top: 100 })
    expect(index()).toBe("1")
    await scrolled()

    key("ArrowUp")
    expect(el("viewport").scrollTo).toHaveBeenLastCalledWith({ top: 0 })
  })

  it("leaves a key in a field, and a key with a modifier", async () => {
    await mountCarousel("", { extra: '<input id="field">' })

    expect(key("ArrowRight", el("field")).defaultPrevented).toBe(false)
    expect(key("ArrowRight", el("next"), { altKey: true }).defaultPrevented).toBe(false)
    expect(key("ArrowRight", el("next"), { shiftKey: true }).defaultPrevented).toBe(false)
    expect(el("viewport").scrollTo).not.toHaveBeenCalled()
  })
})

describe("phem-carousel: the selection", () => {
  it("selects the nearest snap after a scroll of the user", async () => {
    await mountCarousel()
    const details = selections()

    await userScroll(180)

    expect(index()).toBe("2")
    expect(el("current").textContent).toBe("3")
    expect(enabled("previous")).toBe(true)
    expect(details).toEqual([{ index: 2, count: 5, source: "programmatic" }])
  })

  it("sends no event on connect, and one event for each change", async () => {
    const details = selections()
    await mountCarousel('data-phem-carousel-index-value="2"')

    expect(position()).toBe(200)
    expect(el("viewport").scrollTo).toHaveBeenLastCalledWith({ left: 200, behavior: "instant" })
    expect(el("current").textContent).toBe("3")
    expect(details).toEqual([])

    click("#next")
    await scrolled()

    expect(details).toEqual([{ index: 3, count: 5, source: "programmatic" }])
  })

  it("shows the selected snap and the number of snaps", async () => {
    await mountCarousel("", { slides: 3 })

    expect(el("current").textContent).toBe("1")
    expect(el("count").textContent).toBe("3")

    click("#next")
    expect(el("current").textContent).toBe("2")
  })

  it("ends a scroll to a snap after the last scroll event with no scrollend event", async () => {
    withoutScrollEnd()
    await mountCarousel()
    vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout"] })

    click("#next")
    el("viewport").scrollLeft = 40
    el("viewport").dispatchEvent(new Event("scroll"))
    await frame()

    // The animation is on its way: the target stays.
    expect(index()).toBe("1")

    // The user stops the animation: the nearest snap is the selected one.
    vi.advanceTimersByTime(500)
    await frame()

    expect(index()).toBe("0")
  })

  it("keeps the selected snap when the sizes change", async () => {
    await mountCarousel()
    await userScroll(200)
    const details = selections()

    // The viewport and the slides are 200px now: the snap 2 is at 400px.
    sizes.view = 200
    sizes.size = 200
    controller().update()

    expect(el("viewport").scrollTo).toHaveBeenLastCalledWith({ left: 400, behavior: "instant" })
    expect(index()).toBe("2")
    expect(details).toEqual([])
  })

  it("waits for the first layout of a carousel with no size", async () => {
    await mount(carousel('data-phem-carousel-index-value="3"', { current: "4" }))
    await settle()

    // No size: the state of the server render stays.
    expect(index()).toBe("3")
    expect(el("current").textContent).toBe("4")

    layout()
    controller().update()

    expect(position()).toBe(300)
    expect(index()).toBe("3")
  })

  it("keeps the index of a scroll with no size, and goes to it at the next layout", async () => {
    await mountCarousel()
    const viewport = el("viewport")

    // The carousel is in a closed popup now.
    sizes.view = 0
    viewport.scrollTo.mockClear()
    controller().scrollTo(3)
    await settle()

    expect(viewport.scrollTo).not.toHaveBeenCalled()
    expect(index()).toBe("3")
    expect(el("current").textContent).toBe("1")

    // A scroll of the user is the selection again: no target stays.
    sizes.view = 100
    controller().update()

    expect(viewport.scrollTo).toHaveBeenLastCalledWith({ left: 300, behavior: "instant" })
    expect(el("current").textContent).toBe("4")

    await userScroll(100)

    expect(index()).toBe("1")
  })

  it("keeps the source of a scroll of the user when the sizes change in its frame", async () => {
    await mountCarousel()
    const details = selections()
    const viewport = el("viewport")

    viewport.scrollLeft = 200
    viewport.dispatchEvent(new Event("scroll"))
    viewport.scrollTo.mockClear()
    sizes.view = 99
    controller().update()

    // The new sizes do not move the viewport back to the old snap.
    expect(viewport.scrollTo).not.toHaveBeenCalled()

    await frame()

    expect(index()).toBe("2")
    expect(details).toHaveLength(1)
  })

  it("does nothing after its disconnect", async () => {
    await mountCarousel()
    const carouselController = controller()
    const viewport = el("viewport")
    el("carousel").removeAttribute("data-controller")
    await settle()

    viewport.scrollTo.mockClear()
    sizes.view = 200
    sizes.size = 200
    carouselController.update()

    expect(viewport.scrollTo).not.toHaveBeenCalled()
  })
})

describe("phem-carousel: the morph", () => {
  it("keeps the snap of the client, and renders the status again", async () => {
    await mountCarousel()
    click("#next")
    await scrolled()

    respond(carousel())
    const done = nextDone()
    click("#save")
    await done
    await settle()

    expect(index()).toBe("1")
    expect(position()).toBe(100)
    expect(el("current").textContent).toBe("2")
    expect(el("count").textContent).toBe("5")
    expect(enabled("previous")).toBe(true)
  })

  it("scrolls to the snap of a new server value", async () => {
    await mountCarousel()
    click("#next")
    await scrolled()

    respond(carousel('data-phem-carousel-index-value="3"', { current: "4" }))
    const done = nextDone()
    click("#save")
    await done
    await settle()

    expect(el("viewport").scrollTo).toHaveBeenLastCalledWith({ left: 300 })
    expect(index()).toBe("3")
    expect(el("current").textContent).toBe("4")

    // The same server value again: the snap of the client stays.
    await scrolled()
    click("#previous")
    await scrolled()

    respond(carousel('data-phem-carousel-index-value="3"', { current: "4" }))
    const again = nextDone()
    click("#save")
    await again
    await settle()

    expect(index()).toBe("2")
    expect(el("current").textContent).toBe("3")
  })

  it("counts a slide that the morph adds", async () => {
    await mountCarousel("", { slides: 3 })
    controller().scrollTo(2)
    await scrolled()
    expect(disabled("next")).toBe(true)

    respond(carousel("", { slides: 4 }))
    const done = nextDone()
    click("#save")
    await done
    layout()
    controller().update()
    await settle()

    expect(el("count").textContent).toBe("4")
    expect(index()).toBe("2")
    expect(enabled("next")).toBe(true)
  })
})

describe("phem-carousel: the drag of the mouse", () => {
  it("follows the pointer, and ends on a snap", async () => {
    await mountCarousel()
    const viewport = el("viewport")

    pointer("pointerdown", el("slide-1"), 90)
    expect(viewport.hasAttribute("data-dragging")).toBe(false)

    // The pointer moves 60px to the left: the content scrolls 60px.
    pointer("pointermove", document, 30)
    expect(viewport.hasAttribute("data-dragging")).toBe(true)
    expect(viewport.scrollLeft).toBe(60)

    pointer("pointerup", document, 30)

    // The scroll behavior of jsdom is not smooth: the release scrolls at once.
    expect(viewport.scrollTo).toHaveBeenLastCalledWith({ left: 100, behavior: "instant" })
    expect(viewport.hasAttribute("data-dragging")).toBe(false)
    expect(index()).toBe("1")
  })

  it("starts no drag for a move on the other axis, and keeps its click", async () => {
    await mountCarousel()
    const viewport = el("viewport")
    const clicks = []
    el("slide-1").addEventListener("click", () => clicks.push("click"))

    // The pointer moves 25px down.
    pointer("pointerdown", el("slide-1"), 90, 50)
    pointer("pointermove", document, 90, 75)
    expect(viewport.hasAttribute("data-dragging")).toBe(false)

    pointer("pointerup", document, 90, 75)
    el("slide-1").click()

    expect(viewport.scrollLeft).toBe(0)
    expect(clicks).toEqual(["click"])
  })

  it("keeps the mark of the drag until the end of a smooth release", async () => {
    await mountCarousel()
    const viewport = el("viewport")
    viewport.style.scrollBehavior = "smooth"
    vi.spyOn(window, "getComputedStyle").mockImplementation((element) => (element === viewport ? { scrollBehavior: "smooth" } : { direction: "ltr" }))

    pointer("pointerdown", el("slide-1"), 90)
    pointer("pointermove", document, 30)
    pointer("pointerup", document, 30)

    expect(viewport.scrollTo).toHaveBeenLastCalledWith({ left: 100, behavior: "smooth" })
    expect(viewport.hasAttribute("data-dragging")).toBe(true)
    expect(index()).toBe("1")

    await scrolled()

    expect(viewport.hasAttribute("data-dragging")).toBe(false)
  })

  it("goes back to the snap after a short and slow drag", async () => {
    await mountCarousel()

    pointer("pointerdown", el("slide-1"), 90, 50, "mouse", 0)
    pointer("pointermove", document, 70, 50, "mouse", 300)
    pointer("pointerup", document, 70, 50, "mouse", 600)

    expect(el("viewport").scrollTo).toHaveBeenLastCalledWith({ left: 0, behavior: "instant" })
    expect(index()).toBe(null)
  })

  it("goes to the next snap after a short and fast drag", async () => {
    await mountCarousel()
    controller().scrollTo(2)
    await scrolled()

    // 20px in 20 ms to the right: the content goes back to the snap before.
    pointer("pointerdown", el("slide-3"), 50, 50, "mouse", 0)
    pointer("pointermove", document, 60, 50, "mouse", 10)
    pointer("pointermove", document, 70, 50, "mouse", 20)
    pointer("pointerup", document, 70, 50, "mouse", 20)

    expect(el("viewport").scrollLeft).toBe(100)
    expect(index()).toBe("1")
  })

  it("starts no drag for a touch, and for a press on a control", async () => {
    await mountCarousel()
    const viewport = el("viewport")
    el("slide-1").innerHTML = '<a id="link" href="#">Open</a>'

    pointer("pointerdown", el("slide-2"), 90, 50, "touch")
    pointer("pointermove", document, 30, 50, "touch")
    expect(viewport.hasAttribute("data-dragging")).toBe(false)
    expect(viewport.scrollLeft).toBe(0)
    pointer("pointerup", document, 30, 50, "touch")

    pointer("pointerdown", el("link"), 90)
    pointer("pointermove", document, 30)
    expect(viewport.hasAttribute("data-dragging")).toBe(false)
    expect(viewport.scrollLeft).toBe(0)
  })
})

describe("phem-carousel: the autoplay", () => {
  const fakeTimers = () => vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout", "Date"] })

  async function mountAutoplay(attributes = "", options = {}) {
    await mount(carousel(`data-phem-carousel-autoplay-value="2000" ${attributes}`, options))
    layout()
    fakeTimers()
    controller().update()
    // The timer starts again with the fake timers.
    controller().autoplayValueChanged()
  }

  it("goes to the next snap after the delay, and from the last snap to the first", async () => {
    await mountAutoplay("", { slides: 3 })
    const details = selections()

    vi.advanceTimersByTime(1999)
    expect(el("viewport").scrollTo).not.toHaveBeenCalled()

    vi.advanceTimersByTime(1)
    expect(el("viewport").scrollTo).toHaveBeenLastCalledWith({ left: 100 })
    await scrolled()

    vi.advanceTimersByTime(2000)
    expect(el("viewport").scrollTo).toHaveBeenLastCalledWith({ left: 200 })
    await scrolled()

    // The last snap goes to the first, with no `loop`.
    vi.advanceTimersByTime(2000)
    expect(el("viewport").scrollTo).toHaveBeenLastCalledWith({ left: 0 })
    await scrolled()

    expect(details.map((detail) => detail.index)).toEqual([1, 2, 0])
  })

  it("waits while the pointer is over the carousel, and while the focus is in it", async () => {
    await mountAutoplay()

    vi.advanceTimersByTime(1500)
    el("carousel").dispatchEvent(new PointerEvent("pointerenter", { pointerType: "mouse" }))
    vi.advanceTimersByTime(5000)
    expect(el("viewport").scrollTo).not.toHaveBeenCalled()

    // The time that remains runs after the pointer leaves.
    el("carousel").dispatchEvent(new PointerEvent("pointerleave", { pointerType: "mouse" }))
    vi.advanceTimersByTime(499)
    expect(el("viewport").scrollTo).not.toHaveBeenCalled()
    vi.advanceTimersByTime(1)
    expect(el("viewport").scrollTo).toHaveBeenCalledTimes(1)
    await scrolled()

    el("next").dispatchEvent(new FocusEvent("focusin", { bubbles: true }))
    vi.advanceTimersByTime(5000)
    expect(el("viewport").scrollTo).toHaveBeenCalledTimes(1)

    el("next").dispatchEvent(new FocusEvent("focusout", { bubbles: true, relatedTarget: document.body }))
    vi.advanceTimersByTime(2000)
    expect(el("viewport").scrollTo).toHaveBeenCalledTimes(2)
  })

  it("stops after a click on a button", async () => {
    await mountAutoplay()

    click("#next")
    await scrolled()
    expect(el("viewport").scrollTo).toHaveBeenCalledTimes(1)

    vi.advanceTimersByTime(10000)
    expect(el("viewport").scrollTo).toHaveBeenCalledTimes(1)
  })

  it("stops after an arrow key, and after a scroll of the user to another slide", async () => {
    await mountAutoplay()
    key("ArrowRight")
    await scrolled()
    vi.advanceTimersByTime(10000)
    expect(el("viewport").scrollTo).toHaveBeenCalledTimes(1)

    document.body.innerHTML = ""
    vi.useRealTimers()
    await mountAutoplay()
    await userScroll(100)
    vi.advanceTimersByTime(10000)
    expect(el("viewport").scrollTo).not.toHaveBeenCalled()
  })

  it("does not start with reduced motion", async () => {
    vi.stubGlobal("matchMedia", (query) => ({ matches: query === "(prefers-reduced-motion: reduce)" }))
    await mountAutoplay()

    vi.advanceTimersByTime(10000)
    expect(el("viewport").scrollTo).not.toHaveBeenCalled()
  })
})
