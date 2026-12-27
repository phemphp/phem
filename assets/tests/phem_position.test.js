import { afterEach, beforeEach, describe, expect, it } from "vitest"
import { place, position, unposition } from "../dist/phem_position.js"

// jsdom has no layout: the boxes come from the tests. The viewport is 1000 x 800.
function box(el, { left, top, width, height }) {
  el.getBoundingClientRect = () => ({ left, top, width, height, right: left + width, bottom: top + height, x: left, y: top })
  Object.defineProperty(el, "offsetWidth", { value: width, configurable: true })
  Object.defineProperty(el, "offsetHeight", { value: height, configurable: true })
}

let anchor
let popup
let arrow

beforeEach(() => {
  Object.defineProperty(document.documentElement, "clientWidth", { value: 1000, configurable: true })
  Object.defineProperty(document.documentElement, "clientHeight", { value: 800, configurable: true })
  document.body.innerHTML = `<button id="anchor">Open</button><div id="popup"><div id="arrow"></div></div>`
  anchor = document.getElementById("anchor")
  popup = document.getElementById("popup")
  arrow = document.getElementById("arrow")
  box(anchor, { left: 400, top: 300, width: 100, height: 40 })
  box(popup, { left: 0, top: 0, width: 200, height: 100 })
  box(arrow, { left: 0, top: 0, width: 10, height: 10 })
})

afterEach(() => {
  document.body.innerHTML = ""
  document.documentElement.removeAttribute("dir")
})

// jsdom does not expand the `transition` shorthand.
function transition(el, properties, durations) {
  el.style.transitionProperty = properties
  el.style.transitionDuration = durations
}

// Each change of `top`, with the transition properties at this time.
function record(el) {
  const moves = []
  const set = el.style.setProperty.bind(el.style)
  el.style.setProperty = (name, value, priority) => {
    if (name === "top") moves.push([value, el.style.transitionProperty])
    set(name, value, priority)
  }

  return moves
}

function at() {
  return { left: popup.style.left, top: popup.style.top }
}

describe("place()", () => {
  it("places the popup below the anchor, at the center", () => {
    place(anchor, popup, { side: "bottom", align: "center" })

    expect(at()).toEqual({ left: "350px", top: "340px" })
    expect(popup.style.position).toBe("fixed")
    expect(popup.getAttribute("data-side")).toBe("bottom")
    expect(popup.getAttribute("data-align")).toBe("center")
  })

  it("aligns on the start and on the end of the anchor, with the offsets", () => {
    place(anchor, popup, { side: "bottom", align: "start", sideOffset: 8, alignOffset: 4 })
    expect(at()).toEqual({ left: "404px", top: "348px" })

    place(anchor, popup, { side: "bottom", align: "end", alignOffset: 4 })
    expect(at()).toEqual({ left: "296px", top: "340px" })
  })

  it("mirrors the align and its offset in a right-to-left page", () => {
    document.documentElement.setAttribute("dir", "rtl")

    place(anchor, popup, { side: "bottom", align: "start", alignOffset: 4 })
    expect(at().left).toBe("296px")

    place(anchor, popup, { side: "bottom", align: "end", alignOffset: 4 })
    expect(at().left).toBe("404px")

    place(anchor, popup, { side: "bottom", align: "center", alignOffset: 4 })
    expect(at().left).toBe("346px")
  })

  it("places the popup on each side", () => {
    place(anchor, popup, { side: "top" })
    expect(at()).toEqual({ left: "350px", top: "200px" })

    place(anchor, popup, { side: "left" })
    expect(at()).toEqual({ left: "200px", top: "270px" })

    place(anchor, popup, { side: "right" })
    expect(at()).toEqual({ left: "500px", top: "270px" })
  })

  it("uses the direction of the page for the logical sides and the align", () => {
    place(anchor, popup, { side: "inline-end" })
    expect(at().left).toBe("500px")
    expect(popup.getAttribute("data-side")).toBe("inline-end")

    document.documentElement.setAttribute("dir", "rtl")
    place(anchor, popup, { side: "inline-end" })
    expect(at().left).toBe("200px")

    place(anchor, popup, { side: "bottom", align: "start" })
    expect(at().left).toBe("300px")
  })

  it("flips to the other side when there is no space", () => {
    box(anchor, { left: 400, top: 720, width: 100, height: 40 })
    place(anchor, popup, { side: "bottom" })

    expect(at().top).toBe("620px")
    expect(popup.getAttribute("data-side")).toBe("top")
  })

  it("gives the side and the align to the mirror elements, and removes them", () => {
    const inner = document.createElement("div")
    popup.append(inner)
    box(anchor, { left: 400, top: 720, width: 100, height: 40 })
    place(anchor, popup, { side: "bottom", align: "start", mirror: [inner] })

    expect(inner.getAttribute("data-side")).toBe("top")
    expect(inner.getAttribute("data-align")).toBe("start")

    unposition(popup, arrow, [inner])
    expect(inner.hasAttribute("data-side")).toBe(false)
    expect(inner.hasAttribute("data-align")).toBe(false)
  })

  it("does not flip with flip false", () => {
    box(anchor, { left: 400, top: 750, width: 100, height: 40 })
    place(anchor, popup, { side: "bottom", flip: false })

    expect(popup.getAttribute("data-side")).toBe("bottom")
  })

  it("uses the inline collision padding for the left and the right edges", () => {
    box(anchor, { left: 0, top: 300, width: 100, height: 40 })
    place(anchor, popup, { side: "bottom", align: "start", collisionPadding: 5, collisionPaddingInline: 20 })

    expect(at().left).toBe("20px")
  })

  it("stays on its side when the other side has less space", () => {
    box(anchor, { left: 400, top: 20, width: 100, height: 720 })
    place(anchor, popup, { side: "bottom" })

    expect(popup.getAttribute("data-side")).toBe("bottom")
  })

  it("shifts the popup into the viewport, with the collision padding", () => {
    box(anchor, { left: 950, top: 300, width: 40, height: 40 })
    place(anchor, popup, { side: "bottom", collisionPadding: 10 })

    expect(at().left).toBe("790px")
  })

  it("sets the CSS variables", () => {
    place(anchor, popup, { side: "bottom", collisionPadding: 5 })

    expect(popup.style.getPropertyValue("--anchor-width")).toBe("100px")
    expect(popup.style.getPropertyValue("--anchor-height")).toBe("40px")
    expect(popup.style.getPropertyValue("--available-height")).toBe("455px")
    expect(popup.style.getPropertyValue("--available-width")).toBe("990px")
    expect(popup.style.getPropertyValue("--transform-origin")).toBe("100px 0px")
  })

  it("points the arrow at the center of the anchor", () => {
    place(anchor, popup, { side: "bottom", align: "start", arrow })

    expect(arrow.style.left).toBe("45px")
    expect(arrow.getAttribute("data-side")).toBe("bottom")
    expect(arrow.hasAttribute("data-uncentered")).toBe(false)
  })

  it("places the arrow from the padding box of a popup with a border", () => {
    Object.defineProperty(popup, "clientLeft", { configurable: true, value: 1 })
    place(anchor, popup, { side: "bottom", align: "start", arrow })

    expect(arrow.style.left).toBe("44px")
    expect(arrow.hasAttribute("data-uncentered")).toBe(false)
  })

  it("marks an arrow that cannot point at the center", () => {
    box(anchor, { left: 0, top: 300, width: 4, height: 40 })
    place(anchor, popup, { side: "bottom", align: "start", collisionPadding: 20, arrow })

    expect(arrow.style.left).toBe("5px")
    expect(arrow.hasAttribute("data-uncentered")).toBe(true)
  })

  it("grows an aligned popup from the center of the anchor, with an arrow or not, as in Base UI", () => {
    const origin = () => popup.style.getPropertyValue("--transform-origin")

    place(anchor, popup, { side: "bottom", align: "start" })
    expect(origin()).toBe("50px 0px")

    place(anchor, popup, { side: "bottom", align: "start", arrow })
    expect(origin()).toBe("50px 0px")

    place(anchor, popup, { side: "bottom", align: "end" })
    expect(origin()).toBe("150px 0px")

    place(anchor, popup, { side: "top", align: "start" })
    expect(origin()).toBe("50px 100px")

    place(anchor, popup, { side: "right", align: "start" })
    expect(origin()).toBe("0px 20px")

    place(anchor, popup, { side: "bottom", align: "center" })
    expect(origin()).toBe("100px 0px")

    document.documentElement.setAttribute("dir", "rtl")
    place(anchor, popup, { side: "bottom", align: "start" })
    expect(origin()).toBe("150px 0px")
  })

  it("keeps the origin of a shifted popup on the anchor", () => {
    box(anchor, { left: 950, top: 300, width: 40, height: 40 })
    place(anchor, popup, { side: "bottom", align: "start" })

    expect(popup.style.getPropertyValue("--transform-origin")).toBe("175px 0px")
  })

  it("keeps the origin the arrow padding from the corners of the popup", () => {
    box(anchor, { left: 0, top: 300, width: 4, height: 40 })
    place(anchor, popup, { side: "bottom", align: "start", collisionPadding: 20 })

    expect(popup.style.getPropertyValue("--transform-origin")).toBe("5px 0px")

    place(anchor, popup, { side: "bottom", align: "start", collisionPadding: 20, arrowPadding: 12 })
    expect(popup.style.getPropertyValue("--transform-origin")).toBe("12px 0px")
  })

  it("keeps the side and shifts on both axes with the context collision", () => {
    box(anchor, { left: 400, top: 790, width: 0, height: 0 })
    place(anchor, popup, { side: "bottom", align: "start", collision: "context" })

    expect(at()).toEqual({ left: "400px", top: "695px" })
    expect(popup.getAttribute("data-side")).toBe("bottom")

    place(anchor, popup, { side: "bottom", align: "start" })
    expect(at().top).toBe("690px")
    expect(popup.getAttribute("data-side")).toBe("top")
  })

  it("flips the align with the context collision", () => {
    box(anchor, { left: 950, top: 300, width: 0, height: 0 })
    place(anchor, popup, { side: "bottom", align: "start", collision: "context" })

    expect(at().left).toBe("750px")
    expect(popup.getAttribute("data-align")).toBe("end")
    expect(popup.style.getPropertyValue("--transform-origin")).toBe("195px 0px")

    place(anchor, popup, { side: "bottom", align: "center", collision: "context" })
    expect(popup.getAttribute("data-align")).toBe("center")
  })

  it("puts the origin at the center of the anchor on a left or a right side", () => {
    const origin = () => popup.style.getPropertyValue("--transform-origin")

    place(anchor, popup, { side: "right", align: "end" })
    expect(origin()).toBe("0px 80px")

    place(anchor, popup, { side: "left", align: "end" })
    expect(origin()).toBe("200px 80px")
  })

  it("puts the origin on the anchor after a shift on the side axis of a context popup", () => {
    box(anchor, { left: 400, top: 790, width: 0, height: 0 })
    place(anchor, popup, { side: "bottom", align: "start", collision: "context" })

    expect(at().top).toBe("695px")
    expect(popup.style.getPropertyValue("--transform-origin")).toBe("5px 95px")
  })

  it("flips the align on the y axis for a context popup on the right side", () => {
    box(anchor, { left: 400, top: 750, width: 0, height: 0 })
    place(anchor, popup, { side: "right", align: "start", collision: "context" })

    expect(at().top).toBe("650px")
    expect(popup.getAttribute("data-side")).toBe("right")
    expect(popup.getAttribute("data-align")).toBe("end")
  })

  it("flips an end align to start for a context popup", () => {
    box(anchor, { left: 50, top: 300, width: 0, height: 0 })
    place(anchor, popup, { side: "bottom", align: "end", collision: "context" })

    expect(at().left).toBe("50px")
    expect(popup.getAttribute("data-align")).toBe("start")
  })

  it("keeps the align of a context popup when the other align overflows more", () => {
    // The popup is wider than the viewport: the two aligns overflow, start less.
    box(popup, { left: 0, top: 0, width: 990, height: 100 })
    box(anchor, { left: 10, top: 300, width: 0, height: 0 })
    place(anchor, popup, { side: "bottom", align: "start", collision: "context" })

    expect(popup.getAttribute("data-align")).toBe("start")
  })

  it("marks an anchor out of the viewport", () => {
    box(anchor, { left: 400, top: -100, width: 100, height: 40 })
    place(anchor, popup, { side: "bottom" })

    expect(popup.hasAttribute("data-anchor-hidden")).toBe(true)
  })
})

describe("position() and unposition()", () => {
  it("places the popup again on a resize, until the signal aborts", async () => {
    const placing = new AbortController()
    position(anchor, popup, () => ({ side: "bottom" }), placing.signal)
    expect(at().top).toBe("340px")

    box(anchor, { left: 400, top: 100, width: 100, height: 40 })
    window.dispatchEvent(new Event("resize"))
    await new Promise((resolve) => requestAnimationFrame(resolve))
    expect(at().top).toBe("140px")

    placing.abort()
    box(anchor, { left: 400, top: 200, width: 100, height: 40 })
    window.dispatchEvent(new Event("resize"))
    await new Promise((resolve) => requestAnimationFrame(resolve))
    expect(at().top).toBe("140px")
  })

  it("places a popup of the top layer in the page", () => {
    popup.matches = (selector) => selector === ":popover-open"
    Object.defineProperty(window, "scrollY", { value: 100, configurable: true })

    place(anchor, popup, { side: "bottom" })

    expect(popup.style.position).toBe("absolute")
    expect(at()).toEqual({ left: "350px", top: "440px" })
    Object.defineProperty(window, "scrollY", { value: 0, configurable: true })
  })

  it("places a popup of the top layer in the viewport when its anchor is in a fixed box", () => {
    popup.matches = (selector) => selector === ":popover-open"
    document.body.style.position = "fixed"

    place(anchor, popup, { side: "bottom" })

    expect(popup.style.position).toBe("fixed")
    expect(at()).toEqual({ left: "350px", top: "340px" })
    document.body.style.position = ""
  })

  it("places the popup at once, and keeps its other transitions", () => {
    transition(popup, "top, opacity, left", "0.35s, 0.1s")
    const moves = record(popup)

    place(anchor, popup, { side: "bottom" })

    expect(at()).toEqual({ left: "350px", top: "340px" })
    expect(moves).toEqual([
      ["0px", "opacity"],
      ["340px", "opacity"],
    ])
    expect(popup.style.transitionProperty).toBe("top, opacity, left")
    expect(popup.style.transitionDuration).toBe("0.35s, 0.1s")
  })

  it("animates the move from the last place with animate", () => {
    transition(popup, "top, left", "0.35s")
    place(anchor, popup, { side: "bottom" })
    box(anchor, { left: 400, top: 100, width: 100, height: 40 })
    const moves = record(popup)

    place(anchor, popup, { side: "bottom", animate: true })

    expect(at().top).toBe("140px")
    // The measure at the corner and the way back to the last place do not move the popup, and
    // the transition moves it from the last place to the new one.
    expect(moves).toEqual([
      ["0px", "none"],
      ["340px", "none"],
      ["140px", "top, left"],
    ])
  })

  it("places the popup again with animate when a transition moves it", () => {
    const moving = { transitionProperty: "top" }
    popup.getAnimations = () => [moving]
    const placing = new AbortController()
    const moves = record(popup)

    position(anchor, popup, () => ({ side: "bottom" }), placing.signal)
    placing.abort()

    // The popup keeps its place for the measure, and goes to the new place with the transition.
    expect(moves).toEqual([["340px", ""]])
  })

  it("removes the styles and the attributes of the position", () => {
    place(anchor, popup, { side: "bottom", arrow })
    unposition(popup, arrow)

    expect(popup.hasAttribute("style")).toBe(false)
    expect(popup.hasAttribute("data-side")).toBe(false)
    expect(arrow.hasAttribute("style")).toBe(false)
    expect(arrow.hasAttribute("data-side")).toBe(false)
  })
})
