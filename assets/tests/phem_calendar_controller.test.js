import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import PhemController from "../dist/phem_controller.js"
import PhemCalendarController from "../dist/phem_calendar_controller.js"
import { click, mount, nextDone, respond } from "./support.js"

let application
let calls

beforeAll(() => {
  application = Application.start()
  application.register("phem", PhemController)
  application.register("phem-calendar", PhemCalendarController)
})

beforeEach(() => {
  vi.stubGlobal("fetch", vi.fn())
  calls = []
  document.addEventListener("phem:call", record, true)
})

afterEach(() => {
  document.removeEventListener("phem:call", record, true)
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
  document.body.innerHTML = ""
})

function record(event) {
  calls.push(event.detail)
}

function iso(date) {
  return date.toISOString().slice(0, 10)
}

// The grid of a month (`2026-12`), as the server renders it: 6 weeks from Sunday, with the days
// of the other months in `data-outside` cells.
function month(name, { selected = null, today = null, disabled = [], prefix = "d" } = {}) {
  const [year, number] = name.split("-").map(Number)
  const first = new Date(Date.UTC(year, number - 1, 1))
  const start = new Date(first)
  start.setUTCDate(1 - first.getUTCDay())

  let rows = ""
  for (let week = 0; week < 6; week++) {
    let cells = ""
    for (let i = 0; i < 7; i++) {
      const at = new Date(start)
      at.setUTCDate(start.getUTCDate() + week * 7 + i)
      const date = iso(at)
      const outside = !date.startsWith(name)

      cells += `<td role="gridcell" ${outside ? "data-outside" : ""} ${date === selected ? 'aria-selected="true"' : ""}>
          <button id="${outside ? "o" : prefix}-${date}" type="button" data-phem-calendar-target="day" data-phem-calendar-date="${date}"
            ${date === today ? 'aria-current="date"' : ""} ${disabled.includes(date) ? "disabled" : ""}>${at.getUTCDate()}</button>
        </td>`
    }

    rows += `<tr>${cells}</tr>`
  }

  return `<table role="grid"><tbody>${rows}</tbody></table>`
}

// A calendar of one month, and a "Save" button out of it that sends an event.
function calendar(name, options = {}, attributes = "") {
  return `<div id="calendar" data-controller="phem-calendar" ${attributes}>${month(name, options)}</div>
    <button id="save" data-phem-on-click="c1.save">Save</button>`
}

function press(key, init = {}) {
  const event = new KeyboardEvent("keydown", { key, bubbles: true, cancelable: true, ...init })
  document.activeElement.dispatchEvent(event)

  return event
}

function focus(date) {
  document.getElementById(`d-${date}`).focus()
}

// The date of the day with the focus.
function focused() {
  return document.activeElement.getAttribute("data-phem-calendar-date")
}

// The ids of the days in the tab order.
function tabStops() {
  return [...document.querySelectorAll('#calendar [tabindex="0"]')].map((el) => el.id)
}

// The server render of an event of the "Save" button.
async function render(markup) {
  respond(markup)
  const done = nextDone()
  click("#save")
  await done
  await Promise.resolve()
}

describe("phem-calendar: the tab stop", () => {
  it("is the first day of the month", async () => {
    await mount(calendar("2026-12"))

    expect(tabStops()).toEqual(["d-2026-12-01"])
    expect(document.querySelectorAll('#calendar [tabindex="-1"]').length).toBe(41)
  })

  it("is today, and the selected day before today", async () => {
    await mount(calendar("2026-12", { today: "2026-12-18" }))
    expect(tabStops()).toEqual(["d-2026-12-18"])

    await mount(calendar("2026-12", { today: "2026-12-18", selected: "2026-12-24" }))
    expect(tabStops()).toEqual(["d-2026-12-24"])
  })

  it("is not a disabled day", async () => {
    await mount(calendar("2026-12", { today: "2026-12-18", disabled: ["2026-12-18", "2026-12-01"] }))

    expect(tabStops()).toEqual(["d-2026-12-02"])
  })

  it("follows the focus, and stays after the morph of an event", async () => {
    await mount(calendar("2026-12", { selected: "2026-12-24" }))
    focus("2026-12-10")
    expect(tabStops()).toEqual(["d-2026-12-10"])

    await render(calendar("2026-12", { selected: "2026-12-10" }))

    expect(tabStops()).toEqual(["d-2026-12-10"])
  })
})

describe("phem-calendar: the keys", () => {
  it("moves one day with ArrowLeft and ArrowRight", async () => {
    await mount(calendar("2026-12"))
    focus("2026-12-10")

    expect(press("ArrowRight").defaultPrevented).toBe(true)
    expect(focused()).toBe("2026-12-11")
    expect(tabStops()).toEqual(["d-2026-12-11"])

    press("ArrowLeft")
    press("ArrowLeft")
    expect(focused()).toBe("2026-12-09")
  })

  it("moves the other way in a right-to-left calendar", async () => {
    await mount(calendar("2026-12", {}, 'dir="rtl" style="direction: rtl"'))
    focus("2026-12-10")

    press("ArrowLeft")
    expect(focused()).toBe("2026-12-11")

    press("ArrowRight")
    expect(focused()).toBe("2026-12-10")
  })

  it("moves one week with ArrowUp and ArrowDown", async () => {
    await mount(calendar("2026-12"))
    focus("2026-12-10")

    press("ArrowDown")
    expect(focused()).toBe("2026-12-17")

    press("ArrowUp")
    press("ArrowUp")
    expect(focused()).toBe("2026-12-03")
  })

  it("moves to the start and to the end of the week with Home and End", async () => {
    await mount(calendar("2026-12"))
    // A Thursday.
    focus("2026-12-10")

    press("Home")
    expect(focused()).toBe("2026-12-06")

    press("End")
    expect(focused()).toBe("2026-12-12")
  })

  it("starts the week on the day of the weekStartsOn value", async () => {
    await mount(calendar("2026-12", {}, 'data-phem-calendar-week-starts-on-value="1"'))
    focus("2026-12-10")

    press("Home")
    expect(focused()).toBe("2026-12-07")

    press("End")
    expect(focused()).toBe("2026-12-13")
  })

  it("moves one month with PageUp and PageDown in the grid", async () => {
    await mount(calendar("2026-12"))
    focus("2026-12-02")

    // 2027-01-02 is a day of the last week of the grid.
    press("PageDown")
    expect(focused()).toBe("2027-01-02")
    expect(calls).toEqual([])
  })

  it("goes over a disabled day in the same direction", async () => {
    await mount(calendar("2026-12", { disabled: ["2026-12-11", "2026-12-12", "2026-12-17", "2026-12-06", "2026-12-07"] }))
    focus("2026-12-10")

    press("ArrowRight")
    expect(focused()).toBe("2026-12-13")

    focus("2026-12-10")
    press("ArrowDown")
    expect(focused()).toBe("2026-12-24")

    // Home: the first enabled day of the week.
    focus("2026-12-10")
    press("Home")
    expect(focused()).toBe("2026-12-08")
  })

  it("stops at the min and max values", async () => {
    await mount(calendar("2026-12", {}, 'data-phem-calendar-min-value="2026-12-09" data-phem-calendar-max-value="2026-12-12"'))
    focus("2026-12-10")

    press("ArrowUp")
    expect(focused()).toBe("2026-12-09")

    press("ArrowLeft")
    expect(focused()).toBe("2026-12-09")

    press("PageDown")
    expect(focused()).toBe("2026-12-12")
    expect(calls).toEqual([])
  })

  it("leaves a key with a modifier, and a key out of a day", async () => {
    await mount(calendar("2026-12"))
    focus("2026-12-10")

    expect(press("ArrowRight", { ctrlKey: true }).defaultPrevented).toBe(false)
    expect(press("ArrowRight", { shiftKey: true }).defaultPrevented).toBe(false)
    expect(press("a").defaultPrevented).toBe(false)
    expect(focused()).toBe("2026-12-10")

    document.getElementById("save").focus()
    expect(press("ArrowRight").defaultPrevented).toBe(false)
  })

  it("focuses the day of its own month when the grid has the day two times", async () => {
    await mount(`<div id="calendar" data-controller="phem-calendar">${month("2026-12")}${month("2027-01", { prefix: "e" })}</div>`)
    focus("2026-12-31")

    press("ArrowRight")

    expect(document.activeElement.id).toBe("e-2027-01-01")
  })
})

describe("phem-calendar: a day out of the grid", () => {
  it("calls the handler with the day, and focuses it after the render", async () => {
    await mount(calendar("2026-12"))
    focus("2026-12-02")

    press("PageUp")

    expect(calls).toEqual([{ day: "2026-11-02" }])
    expect(focused()).toBe("2026-12-02")

    await render(calendar("2026-11"))

    expect(focused()).toBe("2026-11-02")
    expect(tabStops()).toEqual(["d-2026-11-02"])
  })

  it("moves one year with Shift and PageUp or PageDown", async () => {
    await mount(calendar("2028-02"))
    focus("2028-02-29")

    press("PageDown", { shiftKey: true })
    expect(calls).toEqual([{ day: "2029-02-28" }])

    press("PageUp", { shiftKey: true })
    expect(calls.at(-1)).toEqual({ day: "2027-02-28" })
  })

  it("goes on from the day when the render disables it", async () => {
    await mount(calendar("2026-12"))
    focus("2026-12-02")

    press("PageUp")
    await render(calendar("2026-11", { disabled: ["2026-11-02"] }))

    // One month back again: the day is a day of the first week of the grid.
    expect(calls).toEqual([{ day: "2026-11-02" }, { day: "2026-10-02" }])
  })

  it("keeps the tab stop when the render does not show the day", async () => {
    await mount(calendar("2026-12"))
    focus("2026-12-20")

    press("PageUp")
    await render(calendar("2026-12"))

    expect(focused()).toBe("2026-12-20")
    expect(tabStops()).toEqual(["d-2026-12-20"])

    // The move does not wait any more.
    await render(calendar("2026-11"))
    expect(tabStops()).toEqual(["d-2026-11-01"])
  })

  it("does not take the focus that the user moved out of the calendar", async () => {
    await mount(calendar("2026-12"))
    focus("2026-12-02")

    press("PageUp")
    document.getElementById("save").focus()
    await render(calendar("2026-11"))

    expect(document.activeElement.id).toBe("save")
  })
})
