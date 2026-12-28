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
function month(name, { selected = null, today = null, disabled = [], prefix = "d", handler = false } = {}) {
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

      cells += `<td role="gridcell" ${outside ? "data-outside" : ""} ${date === selected ? 'aria-selected="true" data-selected' : ""}>
          <button id="${outside ? "o" : prefix}-${date}" type="button" data-phem-calendar-target="day" data-phem-calendar-date="${date}"
            ${date === selected ? "data-selected" : ""} ${handler ? `data-phem-on-click="c1.pick" data-phem-args='["${date}"]'` : ""}
            ${date === today ? 'aria-current="date"' : ""} ${disabled.includes(date) ? "disabled" : ""}>${at.getUTCDate()}</button>
        </td>`
    }

    rows += `<tr>${cells}</tr>`
  }

  return `<table role="grid"><tbody>${rows}</tbody></table>`
}

// A calendar of one month, and a "Save" button out of it that sends an event.
function calendar(name, options = {}, attributes = "", fields = "") {
  const selected = options.selected ? `data-phem-calendar-selected-value="${options.selected}"` : ""

  return `<div id="calendar" data-controller="phem-calendar" ${selected} ${attributes}>${month(name, options)}${fields}</div>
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

  it("keeps the tab stop when the event ends and no render shows the day", async () => {
    const handler = 'data-phem-on-call="c1.reach"'
    await mount(calendar("2026-12", {}, handler))
    // The root of the app sends the phem:call events (as the phem controller of a page does).
    const root = document.getElementById("phem-root")
    root.setAttribute("data-action", `${root.getAttribute("data-action")} phem:call->phem#dispatch:capture`)
    await new Promise((resolve) => setTimeout(resolve, 0))
    focus("2026-12-20")

    respond(calendar("2026-12", {}, handler))
    const done = nextDone()
    press("PageUp")
    await done
    await Promise.resolve()

    expect(focused()).toBe("2026-12-20")
    expect(tabStops()).toEqual(["d-2026-12-20"])

    // The move does not wait any more.
    await render(calendar("2026-11", {}, handler))
    expect(tabStops()).toEqual(["d-2026-11-01"])
  })

  it("waits for a later render of the month, until the event ends", async () => {
    await mount(calendar("2026-12"))
    focus("2026-12-20")

    // The answer of an event can render in steps: the first one does not show the month.
    press("PageUp")
    await render(calendar("2026-12"))
    expect(focused()).toBe("2026-12-20")

    await render(calendar("2026-11"))
    expect(focused()).toBe("2026-11-20")
    expect(tabStops()).toEqual(["d-2026-11-20"])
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

// The dates of the days and of the cells with an attribute.
function marked(attribute) {
  const dates = (selector) => [...document.querySelectorAll(selector)].map((el) => el.getAttribute("data-phem-calendar-date") ?? el.firstElementChild.getAttribute("data-phem-calendar-date"))

  return { days: dates(`#calendar button[${attribute}]`), cells: dates(`#calendar td[${attribute}]`) }
}

function pick(date) {
  document.getElementById(`d-${date}`).click()
}

function selection() {
  return document.getElementById("calendar").getAttribute("data-phem-calendar-selected-value")
}

const RANGE = 'data-phem-calendar-mode-value="range"'

describe("phem-calendar: the selection of a day", () => {
  it("selects a day with a click, with no request", async () => {
    await mount(calendar("2026-12", {}, "", '<input id="field" type="hidden" name="date" value="" data-phem-calendar-target="hiddenInput">'))
    const changes = []
    document.getElementById("calendar").addEventListener("phem-calendar:change", (event) => changes.push(event.detail))
    const sent = []
    document.getElementById("field").addEventListener("change", (event) => sent.push(event.target.value))

    pick("2026-12-10")

    expect(selection()).toBe("2026-12-10")
    expect(marked("data-selected")).toEqual({ days: ["2026-12-10"], cells: ["2026-12-10"] })
    expect(document.getElementById("d-2026-12-10").parentElement.getAttribute("aria-selected")).toBe("true")
    expect(marked("data-range-start").days).toEqual([])
    expect(document.getElementById("field").value).toBe("2026-12-10")
    expect(sent).toEqual(["2026-12-10"])
    expect(changes).toEqual([{ value: "2026-12-10", from: "2026-12-10", to: "2026-12-10", source: "programmatic" }])
    expect(fetch).not.toHaveBeenCalled()

    pick("2026-12-11")
    expect(marked("data-selected").cells).toEqual(["2026-12-11"])
    expect(document.querySelectorAll('#calendar [aria-selected="true"]').length).toBe(1)
  })

  it("clears the selected day with a click, unless it is required", async () => {
    await mount(calendar("2026-12", { selected: "2026-12-10" }))
    pick("2026-12-10")
    expect(selection()).toBe("")
    expect(marked("data-selected")).toEqual({ days: [], cells: [] })
    expect(document.querySelectorAll("#calendar [aria-selected]").length).toBe(0)

    await mount(calendar("2026-12", { selected: "2026-12-10" }, 'data-phem-calendar-required-value="true"'))
    pick("2026-12-10")
    expect(selection()).toBe("2026-12-10")
    expect(marked("data-selected").days).toEqual(["2026-12-10"])
  })

  it("does not select a disabled day", async () => {
    await mount(calendar("2026-12", { disabled: ["2026-12-10"] }))

    document.getElementById("d-2026-12-10").dispatchEvent(new MouseEvent("click", { bubbles: true }))

    expect(selection()).toBe(null)
    expect(marked("data-selected").days).toEqual([])
  })

  it("makes the day of a click the tab stop", async () => {
    await mount(calendar("2026-12", { today: "2026-12-18" }))
    pick("2026-12-10")

    await render(calendar("2026-12", { today: "2026-12-18" }))

    expect(tabStops()).toEqual(["d-2026-12-10"])
  })
})

describe("phem-calendar: the selection of a range", () => {
  const fields = `<select id="list" multiple hidden data-phem-calendar-target="hiddenInput"></select>
    <input id="from" type="hidden" name="stay[from]" value="" data-phem-calendar-target="from">
    <input id="to" type="hidden" name="stay[to]" value="" data-phem-calendar-target="to">`

  it("starts a range, then moves its start or its end", async () => {
    await mount(calendar("2026-12", {}, RANGE, fields))

    pick("2026-12-10")
    expect(selection()).toBe("2026-12-10/2026-12-10")
    expect(marked("data-range-start").cells).toEqual(["2026-12-10"])
    expect(marked("data-range-end").cells).toEqual(["2026-12-10"])

    // A day after the start moves the end.
    pick("2026-12-14")
    expect(selection()).toBe("2026-12-10/2026-12-14")
    expect(marked("data-selected").days).toEqual(["2026-12-10", "2026-12-11", "2026-12-12", "2026-12-13", "2026-12-14"])
    expect(marked("data-range-start")).toEqual({ days: ["2026-12-10"], cells: ["2026-12-10"] })
    expect(marked("data-range-middle").days).toEqual(["2026-12-11", "2026-12-12", "2026-12-13"])
    expect(marked("data-range-end")).toEqual({ days: ["2026-12-14"], cells: ["2026-12-14"] })
    expect(document.getElementById("from").value).toBe("2026-12-10")
    expect(document.getElementById("to").value).toBe("2026-12-14")
    expect([...document.getElementById("list").selectedOptions].map((option) => option.value)).toEqual(["2026-12-10", "2026-12-14"])

    // A day before the start moves the start, and a day in the range moves the end.
    pick("2026-12-08")
    expect(selection()).toBe("2026-12-08/2026-12-14")
    pick("2026-12-12")
    expect(selection()).toBe("2026-12-08/2026-12-12")

    // An end keeps only its day, and the day of a range of one day clears the range.
    pick("2026-12-12")
    expect(selection()).toBe("2026-12-12/2026-12-12")
    pick("2026-12-12")
    expect(selection()).toBe("")
    expect(marked("data-selected").days).toEqual([])
    expect(document.getElementById("from").value).toBe("")
    expect([...document.getElementById("list").selectedOptions]).toEqual([])
  })

  it("keeps a required range of one day", async () => {
    await mount(calendar("2026-12", {}, `${RANGE} data-phem-calendar-selected-value="2026-12-12/2026-12-12" data-phem-calendar-required-value="true"`))

    pick("2026-12-12")

    expect(selection()).toBe("2026-12-12/2026-12-12")
    expect(marked("data-selected").days).toEqual(["2026-12-12"])
  })

  it("marks the days of the range of the server render", async () => {
    await mount(calendar("2026-12", {}, `${RANGE} data-phem-calendar-selected-value="2026-11-28/2026-12-02"`))

    expect(marked("data-selected").days).toEqual(["2026-11-29", "2026-11-30", "2026-12-01", "2026-12-02"])
    expect(marked("data-range-middle").days).toEqual(["2026-11-29", "2026-11-30", "2026-12-01"])
    expect(marked("data-range-end").cells).toEqual(["2026-12-02"])
  })
})

describe("phem-calendar: the selection and the server", () => {
  it("keeps the selection of the browser after the morph of an event", async () => {
    const field = (value) => `<input id="field" type="hidden" name="date" value="${value}" data-phem-calendar-target="hiddenInput">`
    await mount(calendar("2026-12", { selected: "2026-12-10" }, "", field("2026-12-10")))
    pick("2026-12-15")

    // The server shows another month: it does not know the day of the browser.
    await render(calendar("2026-11", { selected: "2026-12-10" }, "", field("2026-12-10")))
    expect(selection()).toBe("2026-12-15")
    expect(marked("data-selected").days).toEqual([])
    expect(document.getElementById("field").value).toBe("2026-12-15")

    await render(calendar("2026-12", { selected: "2026-12-10" }, "", field("2026-12-10")))
    expect(marked("data-selected")).toEqual({ days: ["2026-12-15"], cells: ["2026-12-15"] })
    expect(document.querySelectorAll('#calendar [aria-selected="true"]').length).toBe(1)
  })

  it("takes a new selection of the server render", async () => {
    await mount(calendar("2026-12", { selected: "2026-12-10" }))
    pick("2026-12-15")

    await render(calendar("2026-12", { selected: "2026-12-20" }))

    expect(selection()).toBe("2026-12-20")
    expect(marked("data-selected")).toEqual({ days: ["2026-12-20"], cells: ["2026-12-20"] })
  })

  it("takes the value of a bound field that the server did not accept", async () => {
    await mount(calendar("2026-12", { selected: "2026-12-10" }, "", '<input id="field" type="hidden" value="2026-12-10" data-phem-calendar-target="hiddenInput">'))
    pick("2026-12-15")

    const field = document.getElementById("field")
    field.value = "2026-12-10"
    field.dispatchEvent(new Event("phem:reset", { bubbles: true }))

    expect(selection()).toBe("2026-12-10")
    expect(marked("data-selected").days).toEqual(["2026-12-10"])
  })

  // The day after the range moves its end, a day before it moves its start, and an end keeps only
  // its day.
  it.each([
    ["2026-12-15", ["2026-12-10", "2026-12-15"]],
    ["2026-12-05", ["2026-12-05", "2026-12-12"]],
    ["2026-12-12", ["2026-12-12", "2026-12-12"]],
  ])("gives the other fields the value of a bound field that the server did not accept, after a click on %s", async (day, chosen) => {
    const fields = (from, to) => `<select id="field" multiple hidden data-phem-bind="c1.stay" data-phem-calendar-target="hiddenInput"><option value="${from}" selected></option><option value="${to}" selected></option></select>
      <input id="from" type="hidden" name="stay[from]" value="${from}" data-phem-calendar-target="from"><input id="to" type="hidden" name="stay[to]" value="${to}" data-phem-calendar-target="to">`
    const markup = calendar("2026-12", { selected: "2026-12-10/2026-12-12" }, 'data-phem-calendar-mode-value="range"', fields("2026-12-10", "2026-12-12"))
    await mount(markup)
    pick(day)
    expect([document.getElementById("from").value, document.getElementById("to").value]).toEqual(chosen)

    // The handler sets the same range as before: the server render is not new for the browser.
    await render(markup)

    expect(JSON.parse(fetch.mock.calls[0][1].body).bound).toEqual({ "c1.stay": chosen })
    expect(selection()).toBe("2026-12-10/2026-12-12")
    expect(marked("data-selected").days).toEqual(["2026-12-10", "2026-12-11", "2026-12-12"])
    expect([...document.getElementById("field").selectedOptions].map((option) => option.value)).toEqual(["2026-12-10", "2026-12-12"])
    expect(document.getElementById("from").value).toBe("2026-12-10")
    expect(document.getElementById("to").value).toBe("2026-12-12")
  })
})

describe("phem-calendar: the optimistic value", () => {
  const OPTIMISTIC = 'data-phem-calendar-optimistic-value="true"'

  it("shows the choice before the answer, and the server render wins", async () => {
    await mount(calendar("2026-12", { selected: "2026-12-10", handler: true }, OPTIMISTIC))

    // The server takes the day.
    respond(calendar("2026-12", { selected: "2026-12-15", handler: true }, OPTIMISTIC))
    let done = nextDone()
    pick("2026-12-15")
    expect(marked("data-selected").days).toEqual(["2026-12-15"])
    await done
    await Promise.resolve()
    expect(fetch).toHaveBeenCalledTimes(1)
    expect(selection()).toBe("2026-12-15")
    expect(marked("data-selected").days).toEqual(["2026-12-15"])

    // The server keeps its day: the choice is undone.
    respond(calendar("2026-12", { selected: "2026-12-15", handler: true }, OPTIMISTIC))
    done = nextDone()
    pick("2026-12-20")
    expect(marked("data-selected").days).toEqual(["2026-12-20"])
    await done
    await new Promise((resolve) => setTimeout(resolve, 0))
    expect(selection()).toBe("2026-12-15")
    expect(marked("data-selected")).toEqual({ days: ["2026-12-15"], cells: ["2026-12-15"] })
  })

  it("undoes the choice when the answer has no render of the calendar", async () => {
    const page = (text, content) => `<p id="error">${text}</p>${content}`
    const markup = calendar("2026-12", { selected: "2026-12-10", handler: true }, `data-phem-c="k1" ${OPTIMISTIC}`)
    await mount(page("", markup))

    // The page shows an error, and the calendar has the same HTML. Then nothing has a new HTML.
    for (const answers of [() => respond(page("Fully booked", '<template data-phem-keep="k1"></template>')), () => respond("", {}, { streams: "" })]) {
      answers()
      const done = nextDone()
      pick("2026-12-15")
      expect(marked("data-selected").days).toEqual(["2026-12-15"])
      await done
      expect(document.getElementById("error").textContent).toBe("Fully booked")
      expect(selection()).toBe("2026-12-10")
      expect(marked("data-selected")).toEqual({ days: ["2026-12-10"], cells: ["2026-12-10"] })
    }
  })

  it("undoes the choice of an event that fails", async () => {
    await mount(calendar("2026-12", { selected: "2026-12-10", handler: true }, OPTIMISTIC))
    vi.spyOn(console, "error").mockImplementation(() => {})

    fetch.mockResolvedValueOnce(new Response("", { status: 500 }))
    const done = nextDone()
    pick("2026-12-15")
    expect(marked("data-selected").days).toEqual(["2026-12-15"])
    await done

    expect(selection()).toBe("2026-12-10")
    expect(marked("data-selected").days).toEqual(["2026-12-10"])
  })
})
