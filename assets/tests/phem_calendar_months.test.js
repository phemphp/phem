import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import PhemController from "../dist/phem_controller.js"
import PhemCalendarController from "../dist/phem_calendar_controller.js"
import { addMonths, labelsOf, weekNumber, weeksOf } from "../dist/phem_calendar_months.js"
import { click, mount, nextDone, respond } from "./support.js"

let calls

beforeAll(() => {
  const application = Application.start()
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

// A month, as the server renders it for the months of the browser.
function month(name, { weekNumbers = false, dropdowns = false, today = "2026-12-18", selected = null } = {}) {
  const rows = weeksOf(name)
    .map((week) => {
      const cells = week
        .map((date) => {
          const outside = !date.startsWith(name)

          return `<td role="gridcell" class="cell" data-day="${date}" ${outside ? "data-outside" : ""} ${date === today ? "data-today" : ""} ${date === selected ? 'data-selected aria-selected="true"' : ""}>
            <button type="button" class="day" data-phem-calendar-target="day" data-phem-calendar-date="${date}" aria-label="server ${date}"
              ${date === today ? 'aria-current="date"' : ""} ${date === selected ? "data-selected" : ""}>${Number(date.slice(8))}</button>
          </td>`
        })
        .join("")
      const number = weekNumbers ? `<td role="rowheader"><div data-phem-calendar-target="weekNumber">${String(weekNumber(week[0])).padStart(2, "0")}</div></td>` : ""

      return `<tr class="week">${number}${cells}</tr>`
    })
    .join("")
  const months = Array.from({ length: 12 }, (_, i) => `<option value="${i + 1}">M${i + 1}</option>`).join("")
  const selects = dropdowns
    ? `<select data-phem-calendar-target="monthSelect">${months}</select><span data-phem-calendar-target="monthName"></span>
       <select data-phem-calendar-target="yearSelect"><option value="2025">2025</option><option value="2026">2026</option><option value="2027">2027</option></select>
       <span data-phem-calendar-target="yearName"></span>`
    : ""

  return `<div data-phem-calendar-target="month" data-month="${name}">
      <span data-phem-calendar-target="title">server ${name}</span>${selects}
      <table role="grid" data-phem-calendar-target="grid" aria-label="server ${name}"><tbody data-phem-calendar-target="weeks">${rows}</tbody></table>
    </div>`
}

// A calendar whose months the browser shows, and a "Save" button out of it that sends an event.
function calendar(first, { months = 1, attributes = "", ...options } = {}) {
  const selected = options.selected ? `data-phem-calendar-selected-value="${options.selected}"` : ""
  const shown = Array.from({ length: months }, (_, index) => month(addMonths(first, index), options)).join("")

  return `<div id="calendar" data-controller="phem-calendar" data-phem-calendar-month-value="${first}" data-phem-calendar-today-value="2026-12-18" ${selected} ${attributes}>
      <button id="previous" type="button" data-phem-calendar-target="previous">Previous</button>
      <button id="next" type="button" data-phem-calendar-target="next">Next</button>
      ${shown}
    </div>
    <button id="save" data-phem-on-click="c1.save">Save</button>`
}

async function render(markup) {
  respond(markup)
  const done = nextDone()
  click("#save")
  await done
  await Promise.resolve()
}

function shown() {
  return [...document.querySelectorAll('#calendar [data-phem-calendar-target="month"]')].map((el) => el.getAttribute("data-month"))
}

function dayOf(date, outside = false) {
  return document.querySelector(`#calendar td${outside ? "[data-outside]" : ":not([data-outside])"} > button[data-phem-calendar-date="${date}"]`)
}

function press(key, init = {}) {
  document.activeElement.dispatchEvent(new KeyboardEvent("keydown", { key, bubbles: true, cancelable: true, ...init }))
}

describe("phem_calendar_months", () => {
  it("gives the weeks of a month", () => {
    // December 2026 starts on a Tuesday.
    expect(weeksOf("2026-12").length).toBe(5)
    expect(weeksOf("2026-12")[0]).toEqual(["2026-11-29", "2026-11-30", "2026-12-01", "2026-12-02", "2026-12-03", "2026-12-04", "2026-12-05"])
    expect(weeksOf("2026-12").at(-1).at(-1)).toBe("2027-01-02")
    // February 2026 starts on a Sunday: 4 weeks, 5 from Monday, and 6 fixed weeks.
    expect(weeksOf("2026-02").length).toBe(4)
    expect(weeksOf("2026-02", 1).length).toBe(5)
    expect(weeksOf("2026-02", 1)[0][0]).toBe("2026-01-26")
    expect(weeksOf("2026-02", 0, true).length).toBe(6)
  })

  it("gives the number of a week", () => {
    expect(weekNumber("2026-01-01")).toBe(1)
    expect(weekNumber("2026-01-25")).toBe(5)
    // The week of January 1 is week 1, with its days of December.
    expect(weekNumber("2026-12-27")).toBe(1)
    expect(weekNumber("2026-12-26")).toBe(52)
  })

  it("adds months over a year", () => {
    expect(addMonths("2026-12", 1)).toBe("2027-01")
    expect(addMonths("2026-01", -1)).toBe("2025-12")
    expect(addMonths("2026-12", -14)).toBe("2025-10")
  })

  it("gives the texts of a locale, in the Gregorian calendar", () => {
    expect(labelsOf("").title("2026-12")).toBe("December 2026")
    expect(labelsOf("").day("2026-12-18")).toBe("Friday, December 18, 2026")
    expect(labelsOf("es").title("2027-01")).toBe("enero 2027")
    expect(labelsOf("ar_SA").day("2026-12-18")).toContain("2026")
    expect(labelsOf("not a locale").title("2026-12")).toBe("December 2026")
  })
})

describe("phem-calendar: the months of the browser", () => {
  it("keeps the render of the server at the start", async () => {
    await mount(calendar("2026-12"))

    expect(shown()).toEqual(["2026-12"])
    expect(document.querySelector('[data-phem-calendar-target="title"]').textContent).toBe("server 2026-12")
    expect(dayOf("2026-12-18").getAttribute("aria-label")).toBe("server 2026-12-18")
  })

  it("shows the next and the previous months with no request", async () => {
    await mount(calendar("2026-12"))

    click("#next")

    expect(shown()).toEqual(["2027-01"])
    expect(document.getElementById("calendar").getAttribute("data-phem-calendar-month-value")).toBe("2027-01")
    expect(document.querySelector('[data-phem-calendar-target="title"]').textContent).toBe("January 2027")
    expect(document.querySelector('[data-phem-calendar-target="grid"]').getAttribute("aria-label")).toBe("January 2027")
    // January 2027 starts on a Friday: 6 weeks, from December 27 to February 6.
    expect(document.querySelectorAll("#calendar tr.week").length).toBe(6)
    expect(document.querySelectorAll("#calendar td.cell").length).toBe(42)
    expect(document.querySelector("#calendar td").getAttribute("data-day")).toBe("2026-12-27")
    expect(document.querySelectorAll("#calendar td[data-outside]").length).toBe(11)
    expect(dayOf("2027-01-15").getAttribute("aria-label")).toBe("Friday, January 15, 2027")
    expect(dayOf("2027-01-15").textContent).toBe("15")
    expect(dayOf("2027-01-15").className).toBe("day")
    expect(document.querySelectorAll("#calendar [data-today], #calendar [aria-current]").length).toBe(0)

    click("#previous")
    click("#previous")

    expect(shown()).toEqual(["2026-11"])
    expect(fetch).not.toHaveBeenCalled()
    expect(calls).toEqual([])
  })

  it("marks today and keeps the selection in a new month", async () => {
    await mount(calendar("2026-11", { selected: "2026-12-10" }))

    click("#next")

    expect(dayOf("2026-12-18").getAttribute("aria-current")).toBe("date")
    expect(dayOf("2026-12-18").parentElement.hasAttribute("data-today")).toBe(true)
    expect(document.querySelectorAll("#calendar [data-today]").length).toBe(1)
    expect(dayOf("2026-12-10").hasAttribute("data-selected")).toBe(true)
    expect(dayOf("2026-12-10").parentElement.getAttribute("aria-selected")).toBe("true")
    expect(document.querySelectorAll("#calendar td[data-selected]").length).toBe(1)
    expect(document.querySelectorAll('#calendar [tabindex="0"]').length).toBe(1)

    // A click selects a day of the new month.
    dayOf("2026-12-24").click()
    expect(document.getElementById("calendar").getAttribute("data-phem-calendar-selected-value")).toBe("2026-12-24")
    expect(dayOf("2026-12-24").hasAttribute("data-selected")).toBe(true)
  })

  it("shows the months side by side", async () => {
    await mount(calendar("2026-12", { months: 2 }))

    click("#next")

    expect(shown()).toEqual(["2027-01", "2027-02"])
    expect([...document.querySelectorAll('[data-phem-calendar-target="title"]')].map((el) => el.textContent)).toEqual(["January 2027", "February 2027"])
    expect(dayOf("2027-02-01")).not.toBe(null)
  })

  it("stops at the min and max values", async () => {
    await mount(calendar("2026-12", { attributes: 'data-phem-calendar-min-value="2026-11-10" data-phem-calendar-max-value="2027-01-20"' }))

    click("#next")
    expect(shown()).toEqual(["2027-01"])
    expect(document.getElementById("next").getAttribute("aria-disabled")).toBe("true")
    expect(document.getElementById("next").hasAttribute("data-disabled")).toBe(true)
    expect(dayOf("2027-01-21").disabled).toBe(true)
    expect(dayOf("2027-01-21").parentElement.hasAttribute("data-disabled")).toBe(true)
    expect(dayOf("2027-01-20").disabled).toBe(false)

    click("#next")
    expect(shown()).toEqual(["2027-01"])

    click("#previous")
    click("#previous")
    expect(shown()).toEqual(["2026-11"])
    expect(document.getElementById("next").hasAttribute("aria-disabled")).toBe(false)
    expect(document.getElementById("previous").getAttribute("aria-disabled")).toBe("true")
    expect(dayOf("2026-11-09").disabled).toBe(true)
  })

  it("marks the disabled days and the modifiers", async () => {
    const attributes = `data-phem-calendar-disabled-value='["2027-01-05"]' data-phem-calendar-modifiers-value='{"booked":["2027-01-05","2027-01-06"]}'`
    await mount(calendar("2026-12", { attributes }))

    click("#next")

    expect(dayOf("2027-01-05").disabled).toBe(true)
    expect(dayOf("2027-01-05").hasAttribute("data-disabled")).toBe(true)
    expect([...document.querySelectorAll("#calendar td[data-booked]")].map((el) => el.getAttribute("data-day"))).toEqual(["2027-01-05", "2027-01-06"])

    // A click on a disabled day selects nothing.
    dayOf("2027-01-05").dispatchEvent(new MouseEvent("click", { bubbles: true }))
    expect(document.querySelectorAll("#calendar [data-selected]").length).toBe(0)

    click("#previous")
    expect(document.querySelectorAll("#calendar td[data-booked], #calendar [data-disabled]").length).toBe(0)
  })

  it("hides the days of the other months, and gives 6 weeks", async () => {
    await mount(calendar("2026-12", { attributes: 'data-phem-calendar-outside-days-value="false" data-phem-calendar-fixed-weeks-value="true"' }))

    click("#previous")

    // November 2026 starts on a Sunday: 30 days and 12 hidden cells in 6 weeks.
    expect(document.querySelectorAll("#calendar tr.week").length).toBe(6)
    expect(document.querySelectorAll("#calendar td[data-outside][data-hidden]:empty").length).toBe(12)
    expect(document.querySelectorAll("#calendar td > button").length).toBe(30)
  })

  it("gives the numbers of the weeks", async () => {
    await mount(calendar("2026-12", { weekNumbers: true }))

    click("#next")

    const numbers = [...document.querySelectorAll('[data-phem-calendar-target="weekNumber"]')].map((el) => el.textContent)
    expect(numbers).toEqual(["01", "02", "03", "04", "05", "06"])
    expect(document.querySelectorAll('#calendar tr.week > td[role="rowheader"]:first-child').length).toBe(6)
  })

  it("starts the weeks on the day of the weekStartsOn value, with the texts of the locale", async () => {
    await mount(calendar("2026-12", { attributes: 'data-phem-calendar-week-starts-on-value="1" data-phem-calendar-locale-value="es"' }))

    click("#next")

    expect(document.querySelector("#calendar td").getAttribute("data-day")).toBe("2026-12-28")
    expect(document.querySelector('[data-phem-calendar-target="title"]').textContent).toBe("enero 2027")
    expect(dayOf("2027-01-15").getAttribute("aria-label")).toContain("enero")
  })

  it("shows the month and the year of the selects", async () => {
    await mount(calendar("2026-12", { months: 2, dropdowns: true, attributes: 'data-phem-calendar-max-value="2027-06-20"' }))
    const selects = (name) => [...document.querySelectorAll(`[data-phem-calendar-target="${name}"]`)]
    const change = (select, value) => {
      select.value = value
      select.dispatchEvent(new Event("change", { bubbles: true }))
    }

    // The select of the second month keeps the first month before it.
    change(selects("monthSelect")[1], "3")
    expect(shown()).toEqual(["2027-02", "2027-03"])
    expect(selects("monthSelect").map((select) => select.value)).toEqual(["2", "3"])
    expect(selects("monthName").map((el) => el.textContent)).toEqual(["M2", "M3"])
    expect(selects("yearSelect").map((select) => select.value)).toEqual(["2027", "2027"])
    expect(selects("yearName").map((el) => el.textContent)).toEqual(["2027", "2027"])
    // The months after `max` are disabled.
    expect([...selects("monthSelect")[0].options].filter((option) => option.disabled).map((option) => option.value)).toEqual(["7", "8", "9", "10", "11", "12"])

    change(selects("yearSelect")[0], "2025")
    expect(shown()).toEqual(["2025-02", "2025-03"])

    // A month after `max` shows the last months, and the select takes their value.
    change(selects("yearSelect")[0], "2027")
    change(selects("monthSelect")[0], "12")
    expect(shown()).toEqual(["2027-05", "2027-06"])
    expect(selects("monthSelect").map((select) => select.value)).toEqual(["5", "6"])
  })

  it("adds the option of a year that the select does not have", async () => {
    await mount(calendar("2027-12", { dropdowns: true }))

    click("#next")

    const select = document.querySelector('[data-phem-calendar-target="yearSelect"]')
    expect([...select.options].map((option) => option.value)).toEqual(["2025", "2026", "2027", "2028"])
    expect(select.value).toBe("2028")
  })

  it.each([
    [["2020", "2025", "2030"], ["2020", "2025", "2026", "2030"]],
    [["", "2024", "2025"], ["", "2024", "2025", "2026"]],
    [["", "2027", "2028"], ["", "2026", "2027", "2028"]],
    [[], ["2026"]],
  ])("adds a year in its place in your own select with the options %j", async (own, expected) => {
    const options = (values) => values.map((value) => `<option value="${value}">${value}</option>`).join("")
    await mount(calendar("2025-12", { dropdowns: true }).replace(options(["2025", "2026", "2027"]), options(own)))

    click("#next")

    const select = document.querySelector('[data-phem-calendar-target="yearSelect"]')
    expect([...select.options].map((option) => option.value)).toEqual(expected)
    expect(select.value).toBe("2026")
  })

  it("adds the years up to a year that the select does not have", async () => {
    await mount(calendar("2027-12", { dropdowns: true }))
    const years = () => [...document.querySelectorAll('[data-phem-calendar-target="yearSelect"] option')].map((option) => option.value)

    // The morph gives the select the years of the server render again: the browser adds two years.
    dayOf("2027-12-15").focus()
    press("PageDown", { shiftKey: true })
    press("PageDown", { shiftKey: true })
    await render(calendar("2027-12", { dropdowns: true }))
    expect(shown()).toEqual(["2029-12"])
    expect(years()).toEqual(["2025", "2026", "2027", "2028", "2029"])

    for (let i = 0; i < 6; i++) press("PageUp", { shiftKey: true })
    await render(calendar("2027-12", { dropdowns: true }))
    expect(shown()).toEqual(["2023-12"])
    expect(years()).toEqual(["2023", "2024", "2025", "2026", "2027"])
  })

  it("shows the month of a day that a key moves to", async () => {
    await mount(calendar("2026-12"))

    dayOf("2026-12-30").focus()
    press("ArrowDown")

    expect(shown()).toEqual(["2027-01"])
    expect(document.activeElement).toBe(dayOf("2027-01-06"))
    expect(document.querySelectorAll('#calendar [tabindex="0"]').length).toBe(1)

    press("PageUp", { shiftKey: true })
    expect(shown()).toEqual(["2026-01"])
    expect(document.activeElement).toBe(dayOf("2026-01-06"))
    expect(calls).toEqual([])
    expect(fetch).not.toHaveBeenCalled()
  })

  it("keeps its month after the morph of an event", async () => {
    await mount(calendar("2026-12"))
    click("#next")
    dayOf("2027-01-15").click()

    // The server does not know the month of the browser: it renders its first month.
    await render(calendar("2026-12"))

    expect(shown()).toEqual(["2027-01"])
    expect(document.querySelector('[data-phem-calendar-target="title"]').textContent).toBe("January 2027")
    expect(dayOf("2027-01-15").hasAttribute("data-selected")).toBe(true)
    expect(document.querySelectorAll("#calendar td.cell").length).toBe(42)
  })

  it("keeps the focus on the day of its month after the morph of an event", async () => {
    await mount(calendar("2026-12"))
    click("#next")
    dayOf("2027-01-15").focus()

    await render(calendar("2026-12"))

    expect(shown()).toEqual(["2027-01"])
    expect(document.activeElement).toBe(dayOf("2027-01-15"))
  })

  it("does not take the focus after the morph of an event", async () => {
    await mount(calendar("2026-12"))
    click("#next")
    dayOf("2027-01-15").focus()
    document.getElementById("save").focus()

    await render(calendar("2026-12"))

    expect(document.activeElement).toBe(document.getElementById("save"))
  })

  it("takes a new month of the server render", async () => {
    await mount(calendar("2026-12"))
    click("#next")

    await render(calendar("2026-06"))

    expect(shown()).toEqual(["2026-06"])
    expect(document.querySelector('[data-phem-calendar-target="title"]').textContent).toBe("server 2026-06")
  })
})
