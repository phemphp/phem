import { describe, expect, it } from "vitest"
import { isDay, selectionOf, textOf } from "../dist/phem_calendar_text.js"

describe("phem-calendar: the text of a selection", () => {
  it("has a style", () => {
    expect(textOf("2026-12-18")).toBe("December 18, 2026")
    expect(textOf("2026-12-18", "short")).toBe("12/18/2026")
    expect(textOf("2026-12-18", "medium")).toBe("Dec 18, 2026")
    expect(textOf("2026-12-18", "long")).toBe("December 18, 2026")
    expect(textOf("2026-12-18", "full")).toBe("Friday, December 18, 2026")
    expect(textOf("2026-12-18", "tiny")).toBe("December 18, 2026")
  })

  it("has the two days of a range, or one day", () => {
    expect(textOf("2026-12-08/2026-12-18", "medium")).toBe("Dec 8, 2026 - Dec 18, 2026")
    expect(textOf("2026-12-08/2026-12-08", "medium")).toBe("Dec 8, 2026")
  })

  it("is empty with no day", () => {
    expect(textOf("")).toBe("")
    expect(textOf("soon")).toBe("")
    expect(textOf("2026-02-30")).toBe("")
  })

  it("has the language of the locale, and the digits 0 to 9", () => {
    expect(textOf("2026-12-18", "long", "fr")).toBe("18 décembre 2026")
    expect(textOf("2026-12-18", "long", "pt_BR")).toBe("18 de dezembro de 2026")
    expect(textOf("2026-12-18", "long", "ar-SA")).toContain("2026")
    expect(textOf("2026-12-18", "long", "not a locale")).toBe("December 18, 2026")
  })
})

describe("phem-calendar: the selection of a text", () => {
  it("is the day of the text", () => {
    expect(selectionOf("December 18, 2026")).toBe("2026-12-18")
    expect(selectionOf("  december  08 2026 ")).toBe("2026-12-08")
    expect(selectionOf("12/8/2026", "short")).toBe("2026-12-08")
    expect(selectionOf("Friday, December 18, 2026", "full")).toBe("2026-12-18")
    expect(selectionOf("18 DÉCEMBRE 2026", "long", "fr")).toBe("2026-12-18")
  })

  it("is the range of the text, from its first day", () => {
    expect(selectionOf("Dec 8, 2026 - Dec 18, 2026", "medium")).toBe("2026-12-08/2026-12-18")
    expect(selectionOf("Dec 18, 2026 – Dec 8, 2026", "medium")).toBe("2026-12-08/2026-12-18")
  })

  it("is null for a text that is not a day", () => {
    for (const text of ["", "soon", "December", "December 18", "December 18, 2", "December 182026", "February 31, 2026", "Dec 18, 2026", "December 18, 2026 -", "May 1, 2026 - May 2, 2026 - May 3, 2026"]) {
      expect(selectionOf(text), text).toBeNull()
    }
  })

  it("reads each text that it writes, in each locale and in each style", () => {
    for (const locale of ["en-US", "en-GB", "fr", "de", "es", "pt-BR", "ru", "pl", "tr", "ar-SA", "he", "fa", "hi", "th", "ja", "ko", "zh-CN"]) {
      for (const style of ["short", "medium", "long", "full"]) {
        for (let month = 1; month <= 12; month++) {
          const day = `2026-${String(month).padStart(2, "0")}-09`
          const text = textOf(day, style, locale)

          expect(selectionOf(text, style, locale), `${locale} ${style} ${text}`).toBe(day)
        }
      }
    }
  })
})

describe("phem-calendar: a day", () => {
  it("is a day of the calendar", () => {
    expect(isDay("2028-02-29")).toBe(true)
    for (const text of ["2026-02-29", "2026-13-01", "2026-12-00", "2026-12", "26-12-18", ""]) expect(isDay(text), text).toBe(false)
  })
})
