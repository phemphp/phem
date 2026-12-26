import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import PhemResizableController from "../dist/phem_resizable_controller.js"

// jsdom has no layout: the group has 1000 px, the handles have none, and a panel has the size of
// its inline `flex` and its limits, as in a browser.
const GROUP = 1000

let application
let hidden = false

function layout(group) {
  const panels = [...group.children].filter((el) => el.dataset.phemResizableTarget === "panel")
  const sizes = new Map()
  const px = (text) => (text?.endsWith("%") ? (parseFloat(text) / 100) * GROUP : parseFloat(text))
  const limit = (panel, size) => Math.min(px(panel.style.maxWidth) || Infinity, Math.max(px(panel.style.minWidth) || 0, size))
  let open = panels

  while (open.length > 0) {
    const free = GROUP - panels.reduce((all, panel) => all + (sizes.get(panel) ?? px(panel.style.flexBasis)), 0)
    const grow = open.reduce((all, panel) => all + Number(panel.style.flexGrow), 0)
    const wanted = open.map((panel) => px(panel.style.flexBasis) + (grow > 0 ? (free * Number(panel.style.flexGrow)) / grow : 0))
    const broken = open.filter((panel, i) => Math.abs(limit(panel, wanted[i]) - wanted[i]) > 1e-6)
    const done = broken.length > 0 ? broken : open
    done.forEach((panel) => sizes.set(panel, limit(panel, wanted[open.indexOf(panel)])))
    open = open.filter((panel) => !done.includes(panel))
  }

  return sizes
}

beforeAll(() => {
  vi.spyOn(Element.prototype, "getBoundingClientRect").mockImplementation(function () {
    const group = this.closest("[data-controller]")
    let width = this.dataset.phemResizableTarget === "panel" ? layout(group).get(this) : this === group ? GROUP : 0
    if (hidden) width = 0

    return { width, height: width }
  })
  application = Application.start()
  application.register("phem-resizable", PhemResizableController)
})

beforeEach(() => {
  hidden = false
  document.cookie = "layout=; path=/; max-age=0"
})

afterEach(() => {
  document.body.innerHTML = ""
})

const $ = (id) => document.getElementById(id)
const settle = () => new Promise((resolve) => setTimeout(resolve, 0))
const sizes = () => [...layout($("group")).values()].map((size) => Math.round(size))
const panelOf = (id, attributes = {}) => `<div id="${id}" data-phem-resizable-target="panel" ${Object.entries(attributes).map(([name, value]) => `data-phem-resizable-${name}="${value}"`).join(" ")}></div>`

async function mount(panels, attributes = "") {
  document.body.innerHTML = `
    <div id="group" data-controller="phem-resizable" ${attributes}>
      ${panels.map((attrs, i) => panelOf(`p${i}`, attrs)).join('<div data-phem-resizable-target="handle"></div>')}
    </div>`
  document.querySelectorAll("[data-phem-resizable-target=handle]").forEach((el, i) => (el.id = `h${i}`))
  await settle()
}

function pointer(type, target, clientX, init = {}) {
  target.dispatchEvent(new PointerEvent(type, { bubbles: true, cancelable: true, button: 0, pointerId: 1, isPrimary: true, clientX, clientY: clientX, ...init }))
}

function drag(id, by) {
  pointer("pointerdown", $(id), 100)
  pointer("pointermove", document.body, 100 + by)
  pointer("pointerup", document.body, 100 + by)
}

const key = (id, name, init = {}) => {
  const event = new KeyboardEvent("keydown", { key: name, bubbles: true, cancelable: true, ...init })
  $(id).dispatchEvent(event)

  return event
}

const values = (id) => ["now", "min", "max"].map((name) => Number($(id).getAttribute(`aria-value${name}`)))

describe("phem-resizable", () => {
  it("gives the panels their first sizes", async () => {
    await mount([{ size: "25%" }, { size: "75%" }])
    expect(sizes()).toEqual([250, 750])

    await mount([{ size: "200px" }, {}, {}])
    expect(sizes()).toEqual([200, 400, 400])

    // A size with no unit is a percent, and the sizes always fill the group.
    await mount([{ size: "20" }, { size: "20" }])
    expect(sizes()).toEqual([500, 500])

    await mount([{ size: "10%", min: "15%" }, { size: "50%", max: "300px" }, {}])
    expect(sizes()).toEqual([150, 300, 550])
    expect($("group").getAttribute("data-phem-resizable-sizes-value")).toBeNull()
  })

  it("makes a separator of a handle", async () => {
    await mount([{ size: "25%", min: "10%", max: "60%" }, { size: "75%" }])

    expect($("h0").getAttribute("role")).toBe("separator")
    expect($("h0").getAttribute("tabindex")).toBe("0")
    expect($("h0").getAttribute("aria-orientation")).toBe("vertical")
    expect($("h0").getAttribute("aria-controls")).toBe("p0")
    expect(values("h0")).toEqual([25, 10, 60])
  })

  it("resizes the panels with a drag", async () => {
    await mount([{ size: "25%" }, { size: "75%" }])
    const events = []
    for (const name of ["change", "commit"]) $("group").addEventListener(`phem-resizable:${name}`, (event) => events.push([name, event.detail.sizes, event.detail.reason]))

    pointer("pointerdown", $("h0"), 100)
    expect($("h0").hasAttribute("data-dragging")).toBe(true)
    expect($("group").hasAttribute("data-dragging")).toBe(true)
    expect(document.activeElement).toBe($("h0"))

    // Another pointer does nothing.
    pointer("pointermove", document.body, 500, { pointerId: 2 })
    expect(sizes()).toEqual([250, 750])

    pointer("pointermove", document.body, 200)
    expect(sizes()).toEqual([350, 650])
    pointer("pointermove", document.body, 150)
    pointer("pointerup", document.body, 150)
    expect(sizes()).toEqual([300, 700])
    expect(values("h0")).toEqual([30, 0, 100])
    expect($("group").hasAttribute("data-dragging")).toBe(false)
    expect(events).toEqual([["change", [35, 65], "drag"], ["change", [30, 70], "drag"], ["commit", [30, 70], "drag"]])

    pointer("pointermove", document.body, 400)
    expect(sizes()).toEqual([300, 700])
  })

  it("sends no event for a press with no move", async () => {
    await mount([{}, {}])
    const listener = vi.fn()
    $("group").addEventListener("phem-resizable:change", listener)
    $("group").addEventListener("phem-resizable:commit", listener)

    drag("h0", 0)
    expect(listener).not.toHaveBeenCalled()
  })

  it("moves the handle with the keys", async () => {
    await mount([{ size: "30%", min: "10%", max: "50%" }, { size: "70%" }])

    expect(key("h0", "ArrowRight").defaultPrevented).toBe(true)
    expect(sizes()).toEqual([350, 650])
    key("h0", "ArrowLeft")
    key("h0", "ArrowLeft")
    expect(sizes()).toEqual([250, 750])
    key("h0", "End")
    expect(sizes()).toEqual([500, 500])
    key("h0", "Home")
    expect(sizes()).toEqual([100, 900])

    // The keys of the other direction, and Enter with no panel that collapses, are for the page.
    for (const name of ["ArrowUp", "ArrowDown", "Enter", "a"]) expect(key("h0", name).defaultPrevented).toBe(false)
    expect(key("h0", "ArrowRight", { ctrlKey: true }).defaultPrevented).toBe(false)
    expect(sizes()).toEqual([100, 900])
  })

  it("goes past the next panel with End, and collapses with Home", async () => {
    await mount([{ size: "20%", min: "15%", "collapsed-size": "5%" }, { size: "30%" }, { size: "50%", min: "10%" }])

    key("h0", "End")
    expect(sizes()).toEqual([900, 0, 100])
    key("h0", "End")
    expect(sizes()).toEqual([900, 0, 100])
    key("h0", "Home")
    expect(sizes()).toEqual([50, 850, 100])
  })

  it("follows the direction of the text and the step", async () => {
    await mount([{ size: "50%" }, { size: "50%" }], 'style="direction: rtl" data-phem-resizable-step-value="10"')

    key("h0", "ArrowLeft")
    expect(sizes()).toEqual([600, 400])
    drag("h0", 100)
    expect(sizes()).toEqual([500, 500])
  })

  it("collapses a panel with Enter, and gives it its size back", async () => {
    await mount([{ size: "30%", min: "20%", "collapsed-size": "5%" }, {}])

    key("h0", "ArrowRight")
    key("h0", "Enter")
    expect(sizes()).toEqual([50, 950])
    expect($("p0").hasAttribute("data-collapsed")).toBe(true)
    expect(values("h0")).toEqual([5, 5, 100])

    key("h0", "Enter")
    expect(sizes()).toEqual([350, 650])
    expect($("p0").hasAttribute("data-collapsed")).toBe(false)
  })

  it("collapses the panel after the handle when only that one can", async () => {
    await mount([{}, { size: "200px", min: "100px", "collapsed-size": "0" }])

    key("h0", "Enter")
    expect(sizes()).toEqual([1000, 0])
    key("h0", "Enter")
    expect(sizes()).toEqual([800, 200])
    drag("h0", 140)
    expect(sizes()).toEqual([900, 100])
    drag("h0", 60)
    expect(sizes()).toEqual([1000, 0])
  })

  it("starts collapsed, and expands to the lowest size", async () => {
    await mount([{ size: "0", min: "200px", "collapsed-size": "0" }, {}])
    expect($("p0").hasAttribute("data-collapsed")).toBe(true)

    key("h0", "ArrowRight")
    expect(sizes()).toEqual([200, 800])
  })

  it("keeps the length of a panel with a length", async () => {
    await mount([{ size: "200px" }, {}])
    drag("h0", 50)

    expect(JSON.parse($("group").getAttribute("data-phem-resizable-sizes-value"))).toEqual(["250px", 75])
    expect($("p0").style.flex).toBe("0 1 250px")
  })

  it("gives the first size back with a double click", async () => {
    await mount([{ size: "30%" }, { size: "70%" }])
    drag("h0", 200)
    $("h0").dispatchEvent(new MouseEvent("dblclick", { bubbles: true }))

    expect(sizes()).toEqual([300, 700])
  })

  it("does nothing for a disabled handle", async () => {
    await mount([{ size: "30%" }, { size: "70%" }])
    $("h0").setAttribute("aria-disabled", "true")

    drag("h0", 200)
    expect(key("h0", "ArrowRight").defaultPrevented).toBe(false)
    expect(sizes()).toEqual([300, 700])
  })

  it("keeps the sizes through the morph, and takes the new ones of the server", async () => {
    await mount([{ size: "30%" }, { size: "70%" }])
    drag("h0", 100)

    // The server render: its styles, and no state.
    $("p0").setAttribute("style", "flex: 0 1 30%")
    $("p0").dispatchEvent(new CustomEvent("turbo:morph-element", { bubbles: true }))
    await settle()
    expect(sizes()).toEqual([400, 600])

    $("p0").setAttribute("data-phem-resizable-size", "10%")
    $("p1").setAttribute("data-phem-resizable-size", "90%")
    $("p0").dispatchEvent(new CustomEvent("turbo:morph-element", { bubbles: true }))
    await settle()
    expect(sizes()).toEqual([100, 900])

    $("group").setAttribute("data-phem-resizable-sizes-value", "[60, 40]")
    await settle()
    expect(sizes()).toEqual([600, 400])

    // A value for other panels does not count.
    $("group").setAttribute("data-phem-resizable-sizes-value", "[60, 20, 20]")
    await settle()
    expect(sizes()).toEqual([100, 900])
  })

  it("keeps the sizes when the group moves in the page", async () => {
    await mount([{}, {}])
    drag("h0", 250)
    const group = $("group")
    group.remove()
    await settle()
    document.body.append(group)
    await settle()

    expect(sizes()).toEqual([750, 250])
    key("h0", "ArrowLeft")
    expect(sizes()).toEqual([700, 300])
  })

  it("keeps the proportions when a panel comes and goes", async () => {
    await mount([{}, {}])
    drag("h0", 250)
    expect(sizes()).toEqual([750, 250])

    $("group").insertAdjacentHTML("beforeend", `<div id="h1" data-phem-resizable-target="handle"></div>${panelOf("p2", { size: "25%" })}`)
    await settle()
    expect(sizes()).toEqual([600, 200, 200])
    expect(values("h1")).toEqual([20, 0, 40])

    $("h1").remove()
    $("p2").remove()
    await settle()
    expect(sizes()).toEqual([750, 250])
  })

  it("stops the drag of a handle that goes away", async () => {
    await mount([{}, {}, {}])
    pointer("pointerdown", $("h1"), 100)
    $("h1").remove()
    $("p2").remove()
    pointer("pointermove", document.body, 200)
    await settle()

    pointer("pointermove", document.body, 300)
    expect(sizes()).toEqual([500, 500])
    expect($("group").hasAttribute("data-dragging")).toBe(false)
  })

  it("keeps the sizes in the cookie, which wins on load", async () => {
    const cookie = 'data-phem-resizable-cookie-value="layout"'
    const stored = () => JSON.parse(decodeURIComponent(document.cookie.replace("layout=", "")))
    await mount([{ size: "30%", min: "10%", "collapsed-size": "0" }, { size: "70%" }], cookie)
    expect(document.cookie).toBe("")

    pointer("pointerdown", $("h0"), 100)
    pointer("pointermove", document.body, 200)
    expect(document.cookie).toBe("")
    pointer("pointerup", document.body, 200)
    expect(stored()).toEqual({ p0: 40, p1: 60 })

    await mount([{ size: "30%" }, { size: "70%" }], cookie)
    expect(sizes()).toEqual([400, 600])

    // A panel that is not in this page keeps its size.
    document.cookie = `layout=${encodeURIComponent('{"p0":"collapsed","p1":"x","other":20}')}; path=/`
    await mount([{ size: "30%", min: "10%", "collapsed-size": "0" }, { size: "70%" }], cookie)
    expect(sizes()).toEqual([0, 1000])
    key("h0", "Enter")
    expect(sizes()).toEqual([300, 700])
    expect(stored()).toEqual({ p0: 30, p1: 70, other: 20 })
  })

  it("leaves the handles of a group in a panel to that group", async () => {
    await mount([{}, {}])
    $("p1").innerHTML = `<div id="inner" data-controller="phem-resizable" data-phem-resizable-orientation-value="vertical">
      ${panelOf("a")}<div id="line" data-phem-resizable-target="handle"></div>${panelOf("b")}
    </div>`
    await settle()

    key("line", "ArrowDown")
    expect(sizes()).toEqual([500, 500])
    expect($("line").getAttribute("aria-orientation")).toBe("horizontal")
    expect(JSON.parse($("inner").getAttribute("data-phem-resizable-sizes-value"))).toEqual([55, 45])
  })
})
