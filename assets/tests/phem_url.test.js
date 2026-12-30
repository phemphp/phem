import { expect, it } from "vitest"
import { withoutHash } from "../src/phem_url.js"

it("removes the fragment, and makes the URL absolute", () => {
  expect(withoutHash("https://example.com/a?b=1#c")).toBe("https://example.com/a?b=1")
  expect(withoutHash("/a#c")).toBe(new URL("/a", window.location.href).href)
})

it("keeps a URL that is not valid", () => {
  expect(withoutHash("https://")).toBe("https://")
})
