import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import PhemChartController from "../dist/phem_chart_controller.js"

// jsdom has no layout: the chart has 400 by 200 px, its plot is in it from x 100 to 400 and from y 0 to
// 100, and the popup has 60 by 40 px.
const BOXES = {
  chart: { left: 0, top: 0, right: 400, bottom: 200, width: 400, height: 200 },
  plot: { left: 100, top: 0, right: 400, bottom: 100, width: 300, height: 100 },
}

let application
let changes

beforeAll(() => {
  vi.spyOn(Element.prototype, "getBoundingClientRect").mockImplementation(function () {
    if (this.dataset.phemChartTarget === "cursor") {
      const x = BOXES.plot.left + (parseFloat(this.style.getPropertyValue("--chart-x")) / 100) * BOXES.plot.width

      return { left: x - 30, right: x + 30, top: 0, bottom: 100, width: 60, height: 100 }
    }

    return BOXES[this.id] ?? BOXES.plot
  })
  vi.spyOn(HTMLElement.prototype, "offsetWidth", "get").mockReturnValue(60)
  vi.spyOn(HTMLElement.prototype, "offsetHeight", "get").mockReturnValue(40)
  application = Application.start()
  application.register("phem-chart", PhemChartController)
})

beforeEach(() => {
  changes = []
})

afterEach(() => {
  document.body.innerHTML = ""
})

const $ = (id) => document.getElementById(id)
const settle = () => new Promise((resolve) => setTimeout(resolve, 0))

const row = (name, x, y, cells, attributes = "") => `
  <tr data-phem-chart-target="row" data-phem-chart-x="${x}" data-phem-chart-y="${y}" ${attributes}>
    <th>${name}</th>${cells.map(([text, at]) => `<td ${at === null ? "" : `data-phem-chart-y="${at}"`}>${text}</td>`).join("")}
  </tr>`

const ROWS = row("Jan", 10, 20, [["186", 20], ["80", 70]]) + row("Feb", 50, 5, [["305", 5], ["", null]]) + row("Mar", 90, 40, [["237", 40], ["120", 60]])

async function chart({ attributes = "", rows = ROWS, plot = "", popup = true, cursor = "" } = {}) {
  document.body.innerHTML = `
    <div id="chart" data-controller="phem-chart" ${attributes}>
      <table><tbody id="rows">${rows}</tbody></table>
      <div id="plot" data-phem-chart-target="plot"><i id="inner"></i>${plot}</div>
      ${cursor}
      <i id="dot0" data-phem-chart-target="dot" data-phem-chart-series="0" hidden></i>
      <i id="dot1" data-phem-chart-target="dot" data-phem-chart-series="1" hidden></i>
      ${popup ? `
        <div id="popup" data-phem-chart-target="popup" hidden>
          <b id="label" data-phem-chart-target="label"></b>
          <p id="item0" data-phem-chart-target="item" data-phem-chart-series="0">Desktop <b data-phem-chart-target="value"></b></p>
          <p id="item1" data-phem-chart-target="item" data-phem-chart-series="1">Mobile <b data-phem-chart-target="value"></b></p>
        </div>` : ""}
      <span id="status" data-phem-chart-target="status"></span>
    </div>
    <button id="outside">Outside</button>`
  document.addEventListener("phem-chart:change", (event) => changes.push(event.detail), { once: false, signal: AbortSignal.timeout(1000) })
  await settle()
}

function pointer(type, target, x = 0, y = 0, { pointerType = "mouse", relatedTarget = null } = {}) {
  const event = new MouseEvent(type, { bubbles: true, clientX: x, clientY: y, relatedTarget })
  Object.defineProperty(event, "pointerType", { value: pointerType })
  target.dispatchEvent(event)
}

function key(name, options = {}) {
  const event = new KeyboardEvent("keydown", { key: name, bubbles: true, cancelable: true, ...options })
  $("plot").dispatchEvent(event)

  return event
}

const index = () => Number($("chart").getAttribute("data-phem-chart-index-value") ?? -1)

describe("phem-chart", () => {
  it("shows the numbers of the row nearest to the pointer", async () => {
    await chart()
    expect($("popup").hidden).toBe(true)

    pointer("pointermove", $("inner"), 130, 50)
    expect($("popup").hidden).toBe(false)
    expect($("label").textContent).toBe("Jan")
    expect($("item0").textContent).toBe("Desktop 186")
    expect($("item1").textContent).toBe("Mobile 80")
    // After the point (130), at the height of the pointer. The origin is the plot.
    expect($("popup").style.translate).toBe("38px 30px")

    pointer("pointermove", $("inner"), 390, 50)
    expect($("label").textContent).toBe("Mar")
    // No space after the point: before it.
    expect($("popup").style.translate).toBe("202px 30px")

    pointer("pointerout", $("inner"), 0, 0, { relatedTarget: $("outside") })
    expect($("popup").hidden).toBe(true)
    expect(changes.map(({ index, label }) => [index, label])).toEqual([[0, "Jan"], [2, "Mar"], [-1, null]])
  })

  it("does not show an item with an empty cell", async () => {
    await chart()
    pointer("pointermove", $("plot"), 250, 50)
    expect($("item1").hidden).toBe(true)
    expect($("dot1").hidden).toBe(true)
    expect($("dot0").hidden).toBe(false)
    expect($("dot0").style.getPropertyValue("--chart-x")).toBe("50%")
    expect($("dot0").style.getPropertyValue("--chart-y")).toBe("5%")

    pointer("pointermove", $("plot"), 130, 50)
    expect($("item1").hidden).toBe(false)
  })

  it("puts the popup next to the cursor, not over it", async () => {
    await chart({ cursor: '<div id="cursor" data-phem-chart-target="cursor" hidden></div>' })
    pointer("pointermove", $("plot"), 130, 50)
    expect($("cursor").hidden).toBe(false)
    expect($("popup").style.translate).toBe("68px 30px")
    pointer("pointermove", $("plot"), 390, 50)
    expect($("popup").style.translate).toBe("172px 30px")
  })

  it("writes the texts of the rows as texts", async () => {
    await chart({ rows: row("&lt;img src=x&gt;", 50, 50, [["1", 50]]) })
    pointer("pointermove", $("plot"), 250, 50)
    expect($("label").innerHTML).toBe("&lt;img src=x&gt;")
  })

  it("moves with the keys and tells the screen reader", async () => {
    await chart()
    expect($("plot").getAttribute("tabindex")).toBe("0")

    expect(key("ArrowRight").defaultPrevented).toBe(true)
    expect(index()).toBe(0)
    expect($("status").textContent).toBe("Jan, Desktop 186, Mobile 80")
    key("ArrowDown")
    expect($("status").textContent).toBe("Feb, Desktop 305")
    key("End")
    key("ArrowRight")
    expect(index()).toBe(2)
    key("ArrowLeft")
    key("Home")
    key("ArrowUp")
    expect(index()).toBe(0)
    // At the row, not at the pointer.
    expect($("popup").style.translate).toBe("38px 0px")

    expect(key("Escape").defaultPrevented).toBe(true)
    expect($("popup").hidden).toBe(true)
    expect(key("Escape").defaultPrevented).toBe(false)
    expect(key("a").defaultPrevented).toBe(false)
    expect(key("ArrowRight", { ctrlKey: true }).defaultPrevented).toBe(false)
    key("ArrowLeft")
    expect(index()).toBe(2)

    $("plot").dispatchEvent(new FocusEvent("focusout", { bubbles: true }))
    expect(index()).toBe(-1)
  })

  it("takes no focus with no popup", async () => {
    await chart({ popup: false })
    expect($("plot").hasAttribute("tabindex")).toBe(false)
    expect(key("ArrowRight").defaultPrevented).toBe(false)
  })

  it("goes in the direction of a right-to-left page", async () => {
    await chart({ attributes: 'style="direction: rtl"' })
    pointer("pointermove", $("plot"), 390, 50)
    expect($("label").textContent).toBe("Jan")
    // Before the point (370), in the direction of the text.
    expect($("popup").style.translate).toBe("202px 30px")
    key("ArrowLeft")
    expect(index()).toBe(1)
  })

  it("finds the rows of horizontal bars on the vertical axis", async () => {
    await chart({ attributes: 'data-phem-chart-axis-value="y"', rows: row("One", 40, 25, [["4", null]]) + row("Two", 80, 75, [["8", null]]) })
    pointer("pointermove", $("plot"), 110, 90)
    expect($("label").textContent).toBe("Two")
    // At the pointer on the axis of the numbers, and at the row on the other one.
    expect($("popup").style.translate).toBe("18px 55px")
    expect($("dot0").hidden).toBe(true)
  })

  it("finds the slice at the pointer", async () => {
    await chart({
      attributes: 'data-phem-chart-axis-value="none"',
      rows: row("Chrome", 70, 30, [["275", null]], 'data-phem-chart-color="red"') + row("Safari", 20, 60, [["200", null]], 'data-phem-chart-color="blue"'),
      plot: '<b id="s0" data-phem-chart-target="mark" data-phem-chart-index="0"></b><b id="s1" data-phem-chart-target="mark" data-phem-chart-index="1"></b>',
    })
    pointer("pointermove", $("s1"), 200, 50)
    expect($("label").textContent).toBe("Safari")
    expect($("s1").hasAttribute("data-active")).toBe(true)
    expect($("item0").style.getPropertyValue("--chart-color")).toBe("blue")

    pointer("pointermove", $("plot"), 101, 1)
    expect($("popup").hidden).toBe(true)
    expect($("s1").hasAttribute("data-active")).toBe(false)

    key("ArrowRight")
    expect($("s0").hasAttribute("data-active")).toBe(true)
  })

  it("finds a ring from the parts in its mark", async () => {
    await chart({
      attributes: 'data-phem-chart-axis-value="none"',
      plot: '<b id="ring" data-phem-chart-target="mark" data-phem-chart-index="1"><i id="bar"></i></b>',
    })
    pointer("pointermove", $("bar"), 200, 50)
    expect($("label").textContent).toBe("Feb")
    expect($("ring").hasAttribute("data-active")).toBe(true)
  })

  it("finds the corner of a radar in the direction of the pointer", async () => {
    // Up, right, down and left of the center.
    const rows = row("N", 50, 10, [["1", 10]]) + row("E", 51, 50, [["2", 50]]) + row("S", 50, 90, [["3", 90]]) + row("W", 20, 50, [["4", 50]])
    await chart({ attributes: 'data-phem-chart-axis-value="angle" style="direction: rtl"', rows: rows.replace('data-phem-chart-y="50">4', 'data-phem-chart-x="35" data-phem-chart-y="45">4') })

    for (const [x, y, name] of [[250, 5, "N"], [395, 50, "E"], [280, 95, "S"], [105, 45, "W"], [105, 55, "W"]]) {
      pointer("pointermove", $("plot"), x, y)
      expect($("label").textContent).toBe(name)
    }

    // The dot has the place of its cell. A radar is not mirrored: the popup is at the left corner (160).
    expect([$("dot0").style.getPropertyValue("--chart-x"), $("dot0").style.getPropertyValue("--chart-y")]).toEqual(["35%", "45%"])
    key("End")
    expect($("popup").style.translate).toBe("-8px 30px")
  })

  it("keeps the popup of a touch until the next touch outside", async () => {
    await chart()
    pointer("pointerdown", $("plot"), 130, 50, { pointerType: "touch" })
    pointer("pointerout", $("plot"), 130, 50, { pointerType: "touch" })
    expect($("popup").hidden).toBe(false)
    pointer("pointerdown", $("outside"), 0, 0, { pointerType: "touch" })
    expect($("popup").hidden).toBe(true)
  })

  it("shows the new numbers after a morph", async () => {
    await chart()
    pointer("pointermove", $("plot"), 390, 50)
    $("rows").innerHTML = row("Apr", 50, 50, [["7", 50], ["8", 50]])
    $("chart").dispatchEvent(new CustomEvent("turbo:morph-element", { bubbles: true }))
    await settle()
    // The row 2 is not there now.
    expect($("popup").hidden).toBe(true)

    pointer("pointermove", $("plot"), 390, 50)
    expect($("item0").textContent).toBe("Desktop 7")
  })

  it("takes the row of the `index` value", async () => {
    await chart({ attributes: 'data-phem-chart-index-value="1"' })
    expect($("label").textContent).toBe("Feb")
    $("chart").setAttribute("data-phem-chart-index-value", "0")
    await settle()
    expect($("label").textContent).toBe("Jan")
    expect(changes).toEqual([])
  })
})
