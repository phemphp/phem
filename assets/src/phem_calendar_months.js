// The months of the `phem-calendar` controller: the weeks of a month, the numbers of the weeks,
// and the texts of a month and of a day. A day is a string (`2026-12-18`), and a month too
// (`2026-12`). The calendar is the Gregorian one, and the texts have the digits 0 to 9 in each
// locale, as the server render.

export function toDate(date) {
  const [year, month, day = 1] = date.split("-").map(Number)

  return new Date(Date.UTC(year, month - 1, day))
}

export function toDay(date) {
  return date.toISOString().slice(0, 10)
}

export function monthOf(day) {
  return day.slice(0, 7)
}

export function addDays(day, count) {
  const at = toDate(day)
  at.setUTCDate(at.getUTCDate() + count)

  return toDay(at)
}

export function addMonths(month, count) {
  const at = toDate(month)
  at.setUTCMonth(at.getUTCMonth() + count)

  return toDay(at).slice(0, 7)
}

// The days between the first day of the week and a day.
function offset(day, weekStartsOn) {
  return (toDate(day).getUTCDay() - (weekStartsOn % 7) + 7) % 7
}

// The weeks of a month: lists of 7 days, with the days of the months around it. `fixed` gives
// 6 weeks always.
export function weeksOf(month, weekStartsOn = 0, fixed = false) {
  const first = `${month}-01`
  const before = offset(first, weekStartsOn)
  const start = addDays(first, -before)
  const days = new Date(Date.UTC(Number(month.slice(0, 4)), Number(month.slice(5, 7)), 0)).getUTCDate()
  const count = fixed ? 6 : Math.ceil((before + days) / 7)

  return Array.from({ length: count }, (_, week) => Array.from({ length: 7 }, (_, day) => addDays(start, week * 7 + day)))
}

// The number of the week of a day. Week 1 is the week of January 1, so a week with days of two
// years has the number of the new year.
export function weekNumber(day, weekStartsOn = 0) {
  const start = addDays(day, -offset(day, weekStartsOn))
  const newYear = `${addDays(start, 6).slice(0, 4)}-01-01`
  const firstWeek = addDays(newYear, -offset(newYear, weekStartsOn))

  return Math.round((toDate(start) - toDate(firstWeek)) / (7 * 86400000)) + 1
}

// The day of the browser.
export function browserDay() {
  const now = new Date()

  return toDay(new Date(Date.UTC(now.getFullYear(), now.getMonth(), now.getDate())))
}

// The texts of a locale (`en-US` with no locale): `title(month)` is `December 2026`, and
// `day(day)` is the name of a day for a screen reader, `Friday, December 18, 2026`.
export function labelsOf(locale) {
  const month = dateFormat(locale, { month: "long" })
  const day = dateFormat(locale, { weekday: "long", year: "numeric", month: "long", day: "numeric" })

  return {
    title: (name) => `${month.format(toDate(name))} ${Number(name.slice(0, 4))}`,
    day: (date) => day.format(toDate(date)),
  }
}

// The Intl format of a locale: `en-US` with no locale, or with a locale that Intl refuses.
export function dateFormat(locale, options) {
  const all = { calendar: "gregory", numberingSystem: "latn", timeZone: "UTC", ...options }

  try {
    return new Intl.DateTimeFormat((locale || "en-US").replace(/@.*$/, "").replaceAll("_", "-"), all)
  } catch {
    return new Intl.DateTimeFormat("en-US", all)
  }
}
