import { dateFormat, toDate, toDay } from "./phem_calendar_months.js"

// The text of the selection of a `phem-calendar`, and the selection of a text. A selection is a
// string: a day (`2026-12-18`), the two days of a range (`2026-12-08/2026-12-18`), or nothing.
//
//     textOf("2026-12-18", "long")                    // "December 18, 2026"
//     textOf("2026-12-08/2026-12-18", "medium")       // "Dec 8, 2026 - Dec 18, 2026"
//     selectionOf("december 18, 2026", "long")        // "2026-12-18"
//     selectionOf("February 31, 2026", "long")        // null

// The parts of a date in each style. The year always has its four digits, so a text gives its day
// back.
const STYLES = {
  short: { year: "numeric", month: "numeric", day: "numeric" },
  medium: { year: "numeric", month: "short", day: "numeric" },
  long: { year: "numeric", month: "long", day: "numeric" },
  full: { weekday: "long", year: "numeric", month: "long", day: "numeric" },
}

// The first and the last day of a selection, or two nulls for no selection.
export function daysOf(selection) {
  if (!selection) return [null, null]

  const [from, to = from] = selection.split("/")

  return [from, to]
}

// Whether a string is a day of the calendar: `2026-02-30` is not one.
export function isDay(value) {
  return /^\d{4}-\d{2}-\d{2}$/.test(value) && toDay(toDate(value)) === value
}

// The text of a selection. A range of one day has the text of its day.
export function textOf(selection, style, locale) {
  const days = [...new Set(daysOf(selection))]
  if (!days.every(isDay)) return ""

  const format = formatOf(style, locale)

  return days.map((day) => format.format(toDate(day))).join(" - ")
}

// The selection of a text that textOf() can write, with one day or two, or null for another text.
// The case of the letters, the spaces and the commas do not matter.
export function selectionOf(text, style, locale) {
  const format = formatOf(style, locale)
  const pattern = patternOf(format)
  const days = text.split(/\s+[-–]\s+/).map((each) => dayOf(each, pattern))
  if (days.length > 2 || days.includes(null)) return null

  return days.sort().join("/")
}

function formatOf(style, locale) {
  return dateFormat(locale, STYLES[style] ?? STYLES.long)
}

// The expression of the texts of a format, and the names of its months. The locale gives the order
// of the parts and the text between them.
function patternOf(format) {
  const months = Array.from({ length: 12 }, (_, index) => {
    const parts = format.formatToParts(new Date(Date.UTC(2001, index, 1)))

    return clean(parts.find((part) => part.type === "month").value).toLowerCase()
  })

  const parts = format.formatToParts(new Date(Date.UTC(2001, 0, 1))).map(({ type, value }) => {
    switch (type) {
      case "day":
        return "(?<day>\\d{1,2})"
      case "month":
        return `(?<month>${months.map(escape).join("|")})`
      case "year":
        return "(?<year>\\d{4})"
      case "weekday":
        return "\\D+?"
      default:
        return escape(clean(value)).replace(/,/g, ",?").replace(/\s+/g, "\\s+")
    }
  })

  return { months, expression: new RegExp(`^\\s*${parts.join("")}\\s*$`, "iu") }
}

function dayOf(text, { months, expression }) {
  const found = expression.exec(clean(text))?.groups
  if (!found) return null

  const month = months.indexOf(found.month.toLowerCase()) + 1
  const day = `${found.year}-${String(month).padStart(2, "0")}-${found.day.padStart(2, "0")}`

  return isDay(day) ? day : null
}

// The text without the marks of its direction: a right-to-left locale puts them around the numbers.
function clean(text) {
  return text.replace(/[\u061c\u200e\u200f]/g, "")
}

function escape(text) {
  return text.replace(/[/\\^$*+?.()|[\]{}]/g, "\\$&")
}
