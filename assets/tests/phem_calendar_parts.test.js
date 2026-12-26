import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import PhemController from "../dist/phem_controller.js"
import PhemCalendarController from "../dist/phem_calendar_controller.js"
import { addMonths, weeksOf } from "../dist/phem_calendar_months.js"
import { click, mount, nextDone, respond } from "./support.js"

let calls
let changes

beforeAll(() => {
  const application = Application.start()
  application.register("phem", PhemController)
  application.register("phem-calendar", PhemCalendarController)
})

beforeEach(() => {
  vi.stubGlobal("fetch", vi.fn())
  calls = []
  changes = []
  document.addEventListener("phem:call", call, true)
  document.addEventListener("phem-calendar:change", change)
})

afterEach(() => {
  document.removeEventListener("phem:call", call, true)
  document.removeEventListener("phem-calendar:change", change)
  vi.useRealTimers()
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
  document.body.innerHTML = ""
})

function call(event) {
  calls.push(event.detail)
}

function change(event) {
  changes.push(event.detail.value)
}

function month(name, today) {
  const rows = weeksOf(name).map((week) => {
    const cells = week.map(
      (date) => `<td role="gridcell" ${date.startsWith(name) ? "" : "data-outside"} ${date === today ? "data-today" : ""}>
        <button type="button" data-phem-calendar-target="day" data-phem-calendar-date="${date}" ${date === today ? 'aria-current="date"' : ""}>${Number(date.slice(8))}</button>
      </td>`,
    )

    return `<tr>${cells.join("")}</tr>`
  })

  return `<div data-phem-calendar-target="month" data-month="${name}">
      <span data-phem-calendar-target="title">${name}</span>
      <table role="grid"><tbody data-phem-calendar-target="weeks">${rows.join("")}</tbody></table>
    </div>`
}

// A date picker: its parts, a calendar of December 2026 with the parts out of it, and a "Save" button
// that sends an event.
function picker(parts, { selected = "", attributes = "", months = 1, browser = true, today = "2026-12-18", fields = "" } = {}) {
  const shown = Array.from({ length: months }, (_, index) => month(addMonths("2026-12", index), today)).join("")

  return `${parts}
    <div id="due" data-controller="phem-calendar" ${selected && `data-phem-calendar-selected-value="${selected}"`} ${browser ? 'data-phem-calendar-month-value="2026-12"' : ""} ${attributes}>
      <button type="button" id="next" data-phem-calendar-target="next">Next</button>
      ${shown}
      <input type="hidden" name="due" value="${selected}" data-phem-calendar-target="hiddenInput">${fields}
    </div>
    <button id="save" data-phem-on-click="c1.save">Save</button>`
}

const TEXT = '<span id="text" data-phem-calendar-for="due" placeholder="Pick a date" data-placeholder>Pick a date</span>'
const FIELD = '<input id="field" data-phem-calendar-for="due">'

function preset(days, attributes = "") {
  return `<button type="button" id="preset" data-phem-calendar-for="due" data-phem-calendar-select="${days}" ${attributes}>Preset</button>`
}

function pick(date) {
  dayOf(date).click()
}

function dayOf(date) {
  const days = [...document.querySelectorAll(`#due [data-phem-calendar-date="${date}"]`)]

  return days.find((day) => !day.closest("[data-outside]")) ?? days[0]
}

function text() {
  return document.getElementById("text").textContent
}

function field() {
  return document.getElementById("field")
}

function type(value) {
  field().focus()
  field().value = value
  field().dispatchEvent(new Event("input", { bubbles: true }))
}

// The user leaves the field.
function leave() {
  field().dispatchEvent(new Event("change", { bubbles: true }))
  field().blur()
}

function hidden() {
  return document.querySelector('#due input[name="due"]').value
}

function shown() {
  return [...document.querySelectorAll("#due [data-month]")].map((el) => el.getAttribute("data-month"))
}

async function render(markup) {
  respond(markup)
  const done = nextDone()
  click("#save")
  await done
  await Promise.resolve()
}

describe("phem-calendar: a text out of the calendar", () => {
  it("shows the selected day, with no request", async () => {
    await mount(picker(TEXT))
    pick("2026-12-24")

    expect(text()).toBe("December 24, 2026")
    expect(document.getElementById("text").hasAttribute("data-placeholder")).toBe(false)

    pick("2026-12-24")

    expect(text()).toBe("Pick a date")
    expect(document.getElementById("text").hasAttribute("data-placeholder")).toBe(true)
    expect(fetch).not.toHaveBeenCalled()
  })

  it("shows the first selection, in its style and in the locale of the calendar", async () => {
    await mount(picker('<span id="text" data-phem-calendar-for="due" data-phem-calendar-date-style="medium"></span>', { selected: "2026-12-24", attributes: 'data-phem-calendar-locale-value="fr"' }))

    expect(text()).toBe("24 déc. 2026")
  })

  it("shows a range", async () => {
    await mount(picker(TEXT, { attributes: 'data-phem-calendar-mode-value="range"' }))
    pick("2026-12-08")
    expect(text()).toBe("December 8, 2026")

    pick("2026-12-18")
    expect(text()).toBe("December 8, 2026 - December 18, 2026")
  })

  it("follows only its own calendar", async () => {
    await mount(picker(`${TEXT}<span id="other" data-phem-calendar-for="other">Other</span>`))
    pick("2026-12-24")

    expect(document.getElementById("other").textContent).toBe("Other")
  })

  it("keeps the selection of the browser after an event", async () => {
    await mount(picker(TEXT))
    pick("2026-12-24")
    await render(picker(TEXT))

    expect(text()).toBe("December 24, 2026")
    expect(document.getElementById("text").hasAttribute("data-placeholder")).toBe(false)
  })

  it("shows a new selection of the server", async () => {
    await mount(picker(TEXT))
    await render(picker(TEXT, { selected: "2026-12-25" }))

    expect(text()).toBe("December 25, 2026")
  })

  it("shows the selection in a text that an event adds", async () => {
    await mount(picker(""))
    pick("2026-12-24")
    await render(picker(TEXT))

    expect(text()).toBe("December 24, 2026")
  })

  it("shows the choice at once when the server owns the selection, and undoes it", async () => {
    await mount(picker(TEXT, { selected: "2026-12-24", browser: false, attributes: 'data-phem-calendar-optimistic-value="true"' }))
    pick("2026-12-25")
    expect(text()).toBe("December 25, 2026")

    dayOf("2026-12-25").dispatchEvent(new CustomEvent("phem:done", { bubbles: true, detail: { ok: false } }))
    expect(text()).toBe("December 24, 2026")
  })
})

describe("phem-calendar: a button that selects days", () => {
  it("selects a number of days from today, and shows the month", async () => {
    await mount(picker(TEXT + preset("30"), { attributes: 'data-phem-calendar-today-value="2026-12-18"' }))
    click("#preset")

    expect(text()).toBe("January 17, 2027")
    expect(hidden()).toBe("2027-01-17")
    expect(shown()).toEqual(["2027-01"])
    expect(dayOf("2027-01-17").getAttribute("tabindex")).toBe("0")
    expect(changes).toEqual(["2027-01-17"])
    expect(fetch).not.toHaveBeenCalled()
  })

  it("selects a day or a range", async () => {
    await mount(picker(TEXT + preset("2026-12-24")))
    click("#preset")
    expect(hidden()).toBe("2026-12-24")

    await mount(picker(TEXT + preset("-6/0"), { attributes: 'data-phem-calendar-mode-value="range" data-phem-calendar-today-value="2026-12-18"' }))
    click("#preset")
    expect(hidden()).toBe("2026-12-12/2026-12-18")
  })

  it("shows the month of the selected day again", async () => {
    await mount(picker(preset("2026-12-24"), { selected: "2026-12-24" }))
    click("#next")
    expect(shown()).toEqual(["2027-01"])

    click("#preset")
    expect(shown()).toEqual(["2026-12"])
    expect(changes).toEqual([])
  })

  it("keeps the months that show an end of the range", async () => {
    await mount(picker(preset("2026-11-20/2027-01-05"), { months: 2, attributes: 'data-phem-calendar-mode-value="range"' }))
    click("#preset")

    expect(shown()).toEqual(["2026-12", "2027-01"])
  })

  it("does nothing for a day that the user can't select", async () => {
    const attributes = `data-phem-calendar-min-value="2026-12-02" data-phem-calendar-max-value="2026-12-30" data-phem-calendar-disabled-value='["2026-12-24"]'`

    for (const day of ["2026-12-01", "2026-12-31", "2026-12-24", "2026-02-30", "soon", ""]) {
      await mount(picker(preset(day), { selected: "2026-12-18", attributes: `${attributes} data-phem-calendar-required-value="true"` }))
      click("#preset")
      expect(changes, day).toEqual([])
    }

    await mount(picker(preset("2026-12-20", 'aria-disabled="true"'), { attributes }))
    click("#preset")
    expect(changes).toEqual([])
  })

  it("asks the server for the month that the server shows", async () => {
    await mount(picker(TEXT + preset("2027-03-09"), { browser: false }))
    click("#preset")

    expect(text()).toBe("March 9, 2027")
    expect(calls).toEqual([{ day: "2027-03-09" }])
  })

  it("does not change the selection of the server", async () => {
    await mount(picker(TEXT + preset("2026-12-24"), { browser: false, attributes: 'data-phem-calendar-optimistic-value="true"' }))
    click("#preset")

    expect(text()).toBe("Pick a date")
    expect(changes).toEqual([])
  })

  it("selects before the event of the same click leaves", async () => {
    await mount(picker(preset("2026-12-24", 'data-phem-on-click="c1.save"'), { fields: '<input type="hidden" data-phem-bind="c1.date" data-phem-calendar-target="hiddenInput">' }))
    respond(picker(""))
    const done = nextDone()
    click("#preset")
    await done

    expect(JSON.stringify([...fetch.mock.calls[0][1].body.entries?.() ?? [fetch.mock.calls[0][1].body]])).toContain("2026-12-24")
  })
})

describe("phem-calendar: a field out of the calendar", () => {
  it("has the text of the selected day", async () => {
    await mount(picker(FIELD, { selected: "2026-12-24" }))
    expect(field().value).toBe("December 24, 2026")

    const events = []
    for (const name of ["input", "change"]) field().addEventListener(name, (event) => events.push(event.type))
    pick("2026-12-25")

    expect(field().value).toBe("December 25, 2026")
    expect(events).toEqual(["input", "change"])
    expect(changes).toEqual(["2026-12-25"])

    pick("2026-12-25")
    expect(field().value).toBe("")
  })

  it("selects the day of the text that the user types", async () => {
    await mount(picker(FIELD + TEXT))

    type("march 9, 202")
    expect(hidden()).toBe("")

    type("march 9, 2027")
    expect(hidden()).toBe("2027-03-09")
    expect(text()).toBe("March 9, 2027")
    expect(shown()).toEqual(["2027-03"])
    // The text stays while the user types.
    expect(field().value).toBe("march 9, 2027")

    leave()
    expect(field().value).toBe("March 9, 2027")
    expect(fetch).not.toHaveBeenCalled()
  })

  it("selects no day for a text that is not a day, and keeps the text", async () => {
    await mount(picker(FIELD, { selected: "2026-12-24", attributes: `data-phem-calendar-disabled-value='["2026-12-25"]'` }))

    for (const value of ["February 31, 2027", "soon", "December 25, 2026"]) {
      type("December 24, 2026")
      type(value)

      expect(hidden(), value).toBe("")
      expect(shown()).toEqual(["2026-12"])
      leave()
      await render(picker(FIELD, { selected: "2026-12-24", attributes: `data-phem-calendar-disabled-value='["2026-12-25"]'` }))
      expect(field().value).toBe(value)
    }
  })

  it("keeps the text that the user types during an event", async () => {
    const markup = picker('<input id="field" data-phem-calendar-for="due" value="December 24, 2026">', { selected: "2026-12-24" })
    await mount(markup)
    type("march 9, 2027")
    await render(markup)

    expect(field().value).toBe("march 9, 2027")
    expect(hidden()).toBe("2027-03-09")
    leave()
    expect(field().value).toBe("March 9, 2027")
  })

  it("gets the text of a new selection of the server", async () => {
    await mount(picker(FIELD, { selected: "2026-12-24" }))
    await render(picker(FIELD, { selected: "2026-12-25" }))

    expect(field().value).toBe("December 25, 2026")
  })

  it("goes back to the day of a required calendar", async () => {
    await mount(picker(FIELD, { selected: "2026-12-24", attributes: 'data-phem-calendar-required-value="true"' }))
    type("soon")
    expect(hidden()).toBe("2026-12-24")
    expect(field().value).toBe("soon")

    leave()
    expect(field().value).toBe("December 24, 2026")
  })

  it("gets the text of a click on a day also with no blur", async () => {
    await mount(picker(FIELD))
    type("soon")
    pick("2026-12-24")

    expect(field().value).toBe("December 24, 2026")
  })

  it("selects a range", async () => {
    await mount(picker(FIELD, { attributes: 'data-phem-calendar-mode-value="range"' }))

    type("December 8, 2026")
    expect(hidden()).toBe("2026-12-08/2026-12-08")
    type("December 8, 2026 - December 18, 2026")
    expect(hidden()).toBe("2026-12-08/2026-12-18")
  })

  it("selects the text that the user typed before the controller connects", async () => {
    document.body.innerHTML = ""
    await mount('<div id="empty"></div>')
    const fragment = document.createElement("div")
    fragment.innerHTML = picker(FIELD, { selected: "2026-12-24" })
    fragment.querySelector("#field").value = "December 28, 2026"
    document.getElementById("empty").append(fragment)
    await Promise.resolve()
    await Promise.resolve()

    expect(hidden()).toBe("2026-12-28")
    expect(field().value).toBe("December 28, 2026")
  })
})

describe("phem-calendar: today", () => {
  const today = () => [...document.querySelectorAll("#due [data-today] [aria-current='date']")].map((day) => day.getAttribute("data-phem-calendar-date"))

  it("is the day of the browser with no `today` value, also after an event", async () => {
    vi.useFakeTimers({ toFake: ["Date"], now: new Date(2026, 11, 20, 23, 30) })
    await mount(picker(preset("0")))
    expect(today()).toEqual(["2026-12-20"])

    await render(picker(preset("0")))
    expect(today()).toEqual(["2026-12-20"])

    click("#preset")
    expect(hidden()).toBe("2026-12-20")
  })

  it("is the `today` value", async () => {
    await mount(picker(preset("0"), { attributes: 'data-phem-calendar-today-value="2026-12-18"' }))

    expect(today()).toEqual(["2026-12-18"])
  })

  it("is the day of the server when the server shows the months", async () => {
    await mount(picker("", { browser: false }))

    expect(today()).toEqual(["2026-12-18"])
  })
})
