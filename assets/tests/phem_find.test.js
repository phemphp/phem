import { afterEach, describe, expect, it } from "vitest"
import { elementById, rootOf } from "../dist/phem_find.js"

afterEach(() => {
  document.body.innerHTML = ""
})

// Two roots with the same ids: a page in a modal route and the page under it.
function twoRoots() {
  document.body.innerHTML = `
    <div id="page" data-controller="phem"><ul id="list"><li id="a">Page</li></ul></div>
    <dialog><div id="modal" data-controller="phem"><ul id="list"><li id="a">Modal</li></ul></div></dialog>`
  return [document.getElementById("page"), document.getElementById("modal")]
}

describe("elementById", () => {
  it("finds the element in its own root, also when another root has the same id first", () => {
    const [page, modal] = twoRoots()

    expect(elementById(page, "a").textContent).toBe("Page")
    expect(elementById(modal, "a").textContent).toBe("Modal")
    expect(elementById(document, "a").textContent).toBe("Page")
  })

  it("finds the root itself, and nothing out of the root", () => {
    const [page, modal] = twoRoots()

    expect(elementById(modal, "modal")).toBe(modal)
    expect(elementById(modal, "page")).toBeNull()
    expect(elementById(page, "")).toBeNull()
    expect(elementById(page, null)).toBeNull()
  })

  it("takes any character in the id", () => {
    document.body.innerHTML = `<div id="root" data-controller="phem"></div>`
    const root = document.getElementById("root")
    const el = document.createElement("p")
    el.id = 'note\n"1"\\'
    root.append(el)

    expect(elementById(root, 'note\n"1"\\')).toBe(el)
  })
})

describe("rootOf", () => {
  it("gives the root around an element, or the root itself", () => {
    const [page] = twoRoots()

    expect(rootOf(page.querySelector("li"))).toBe(page)
    expect(rootOf(page)).toBe(page)
    expect(rootOf(document.body)).toBeNull()
    expect(rootOf(null)).toBeNull()
  })
})
