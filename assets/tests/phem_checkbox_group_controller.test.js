import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import PhemController from "../dist/phem_controller.js"
import PhemCheckboxGroupController from "../dist/phem_checkbox_group_controller.js"
import PhemCountController from "../dist/phem_count_controller.js"
import PhemToggleController from "../dist/phem_toggle_controller.js"
import { click, mount, nextDone, respond, settle } from "./support.js"

let application

beforeAll(() => {
  application = Application.start()
  application.register("phem", PhemController)
  application.register("phem-checkbox-group", PhemCheckboxGroupController)
  application.register("phem-count", PhemCountController)
  application.register("phem-toggle", PhemToggleController)
})

beforeEach(() => {
  vi.stubGlobal("fetch", vi.fn())
})

// The listeners of a test on window.
let listening

beforeEach(() => {
  listening = new AbortController()
})

afterEach(() => {
  listening.abort()
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
  document.body.innerHTML = ""
})

// Three rows with a parent box, the `checked` rows, and a button that sends an event.
function rows(checked = [], { disabled = [] } = {}) {
  const row = (id) => `<input type="checkbox" id="row-${id}" value="${id}" data-phem-checkbox-group-target="item"
      data-phem-count-target="field"${checked.includes(id) ? " checked" : ""}${disabled.includes(id) ? " disabled" : ""}>`

  return `<div data-controller="phem-checkbox-group phem-count">
      <input type="checkbox" id="all" data-phem-checkbox-group-target="parent">
      ${[1, 2, 3].map(row).join("")}
      <span id="count" data-phem-count-target="output" data-phem-count-template="{count} selected"></span>
    </div>
    <button id="save" data-phem-on-click="c1.save">Save</button>`
}

function parent() {
  return document.getElementById("all")
}

function checked() {
  return [1, 2, 3].filter((id) => document.getElementById(`row-${id}`).checked)
}

describe("phem-checkbox-group", () => {
  it("shows the state of the items on the parent", async () => {
    await mount(rows([2]))

    expect(parent().checked).toBe(false)
    expect(parent().indeterminate).toBe(true)
    expect(parent().hasAttribute("data-indeterminate")).toBe(true)
    expect(parent().getAttribute("aria-controls")).toBe("row-1 row-2 row-3")

    click("#row-1")
    click("#row-3")
    expect(parent().checked).toBe(true)
    expect(parent().indeterminate).toBe(false)
    expect(parent().hasAttribute("data-checked")).toBe(true)
  })

  describe("a group inside a group", () => {
    // The permissions of the Nested parent checkbox demo of Base UI: the "users" group is an item
    // of the outer group.
    const nested = `<div id="main" data-controller="phem-checkbox-group">
        <input type="checkbox" id="main-parent" data-phem-checkbox-group-target="parent">
        <input type="checkbox" id="view" value="view" data-phem-checkbox-group-target="item">
        <input type="checkbox" id="reports" value="reports" data-phem-checkbox-group-target="item">
        <div id="users" data-value="users" data-controller="phem-checkbox-group">
          <input type="checkbox" id="users-parent" data-phem-checkbox-group-target="parent">
          <input type="checkbox" id="create" value="create" data-phem-checkbox-group-target="item">
          <input type="checkbox" id="edit" value="edit" data-phem-checkbox-group-target="item">
        </div>
      </div>`
    const box = (id) => document.getElementById(id)
    const change = (id) => {
      box(id).checked = !box(id).checked
      box(id).dispatchEvent(new Event("change", { bubbles: true }))
    }

    it("checks all the items of the inner group with the outer parent", async () => {
      await mount(nested)

      change("main-parent")
      expect(["view", "reports", "create", "edit"].map((id) => box(id).checked)).toEqual([true, true, true, true])
      expect(box("users-parent").checked).toBe(true)
      expect(box("main-parent").checked).toBe(true)
      expect(JSON.parse(box("main").getAttribute("data-phem-checkbox-group-value-value"))).toEqual(["view", "reports", "users"])

      change("main-parent")
      expect(["view", "reports", "create", "edit"].map((id) => box(id).checked)).toEqual([false, false, false, false])
    })

    it("shows a change in the inner group on the outer parent", async () => {
      await mount(nested)
      const events = []
      box("main").addEventListener("phem-checkbox-group:change", (event) => event.target.id === "main" && events.push(event.detail.value))

      change("create")
      expect(box("users-parent").indeterminate).toBe(true)
      expect(box("main-parent").indeterminate).toBe(true)
      expect(box("main-parent").checked).toBe(false)

      change("edit")
      expect(box("users-parent").checked).toBe(true)
      expect(box("main-parent").indeterminate).toBe(true)

      change("view")
      change("reports")
      expect(box("main-parent").checked).toBe(true)
      expect(events.at(-1)).toEqual(["view", "reports", "users"])
    })

    it("checks all the items of the inner group with its own parent", async () => {
      await mount(nested)

      change("users-parent")
      expect([box("create").checked, box("edit").checked]).toEqual([true, true])
      expect(box("main-parent").indeterminate).toBe(true)
    })
  })

  it("checks all the items, then unchecks all of them", async () => {
    await mount(rows([2]))
    const changes = []
    document.querySelector("[data-controller]").addEventListener("change", (event) => changes.push(event.target.id))

    click("#all")
    expect(checked()).toEqual([1, 2, 3])
    // The changes of the items come in the change of the parent.
    expect(changes).toEqual(["row-1", "row-3", "all"])
    expect(document.getElementById("count").textContent).toBe("3 selected")

    click("#all")
    expect(checked()).toEqual([])
    expect(parent().hasAttribute("data-unchecked")).toBe(true)
    expect(document.getElementById("count").textContent).toBe("0 selected")
  })

  it("keeps the state of a disabled item", async () => {
    await mount(rows([], { disabled: [3] }))

    click("#all")
    expect(checked()).toEqual([1, 2])
    expect(parent().indeterminate).toBe(true)
  })

  it("sends one live event for all the items that the parent changes", async () => {
    const live = (markup) => markup.replaceAll('data-phem-checkbox-group-target="item"', 'data-phem-checkbox-group-target="item" data-phem-bind="c1.selected" data-phem-bind-list data-phem-live')
    await mount(live(rows()))
    const events = []
    window.addEventListener("phem:done", (event) => events.push(event.detail.ids), { signal: listening.signal })

    respond(live(rows([1, 2, 3])))
    click("#all")
    await vi.waitFor(() => expect(events.length).toBeGreaterThan(0))
    await settle()

    // The three changes go in one event, with the three ids.
    expect(events).toEqual([[1, 2, 3]])
    expect(fetch).toHaveBeenCalledTimes(1)
    expect(JSON.parse(fetch.mock.calls[0][1].body).bound).toEqual({ "c1.selected": ["1", "2", "3"] })
  })

  it("shows the state of the items again after the morph of an event", async () => {
    await mount(rows([1, 2, 3]))
    expect(parent().checked).toBe(true)

    // The server render has no checked parent.
    respond(rows([1, 2, 3]))
    const done = nextDone()
    click("#save")
    await done
    await settle()

    expect(parent().checked).toBe(true)
    expect(parent().hasAttribute("data-checked")).toBe(true)
  })

  it("gives back the mixed state on the third click of the parent", async () => {
    await mount(rows([2]))

    click("#all")
    expect(checked()).toEqual([1, 2, 3])
    click("#all")
    expect(checked()).toEqual([])
    click("#all")
    expect(checked()).toEqual([2])
    expect(parent().indeterminate).toBe(true)

    // A change of an item by the user is the new mixed state.
    click("#row-3")
    click("#all")
    click("#all")
    click("#all")
    expect(checked()).toEqual([2, 3])
  })

  it("writes the values of the checked items", async () => {
    await mount(rows([2]))
    const values = []
    const group = document.querySelector("[data-controller~=phem-checkbox-group]")
    group.addEventListener("phem-checkbox-group:change", (event) => values.push(event.detail.value))

    expect(group.getAttribute("data-phem-checkbox-group-value-value")).toBe('["2"]')

    click("#row-1")
    click("#all")
    expect(values).toEqual([["1", "2"], ["1", "2", "3"]])
    expect(group.getAttribute("data-phem-checkbox-group-value-value")).toBe('["1","2","3"]')
  })
})

// A group of `phem-toggle` checkboxes with a `phem-toggle` parent, and the `attributes` of the
// group. The `checked` items have a checked value.
function toggles(attributes = "", checked = []) {
  const box = (value) => `<label>
      <span id="box-${value}" role="checkbox" data-controller="phem-toggle" data-value="${value}" data-phem-checkbox-group-target="item"
            ${checked.includes(value) ? 'data-phem-toggle-checked-value="true"' : ""}>
        <input id="input-${value}" type="checkbox" name="fruits[]" value="${value}" hidden data-phem-toggle-target="input">
      </span>
      ${value}
    </label>`

  return `<div id="group" data-controller="phem-checkbox-group" ${attributes}>
      <span id="parent" role="checkbox" data-controller="phem-toggle" data-phem-checkbox-group-target="parent">
        <span id="parent-indicator" data-phem-toggle-target="indicator"></span>
      </span>
      ${["apple", "pear", "plum"].map(box).join("")}
    </div>
    <button id="save" data-phem-on-click="c1.save">Save</button>`
}

function boxes() {
  return ["apple", "pear", "plum"].filter((value) => document.getElementById(`box-${value}`).getAttribute("aria-checked") === "true")
}

describe("phem-checkbox-group with phem-toggle checkboxes", () => {
  it("focuses the parent with no focus ring after a pointer click on its label", async () => {
    await mount(toggles().replace(/(<span id="parent"[\s\S]*?<\/span>\s*<\/span>)/, '<label id="parent-label">$1 All</label>'))
    const parentBox = document.getElementById("parent")
    const focus = vi.spyOn(parentBox, "focus")
    const labelClick = (detail) => document.getElementById("parent-label").dispatchEvent(new MouseEvent("click", { bubbles: true, cancelable: true, detail }))

    labelClick(1)
    expect(boxes()).toEqual(["apple", "pear", "plum"])
    expect(focus).toHaveBeenCalled()
    expect(focus.mock.calls.every((args) => args[0]?.focusVisible === false)).toBe(true)
    expect(document.activeElement).toBe(parentBox)

    // A click with no pointer keeps the ring.
    parentBox.blur()
    focus.mockClear()
    labelClick(0)
    expect(boxes()).toEqual([])
    expect(focus).toHaveBeenCalled()
    expect(focus.mock.calls.every((args) => args.length === 0)).toBe(true)
    expect(document.activeElement).toBe(parentBox)
  })

  it("checks the items and shows the mixed state on the parent", async () => {
    await mount(toggles("", ["pear"]))
    const box = document.getElementById("parent")

    expect(box.getAttribute("aria-checked")).toBe("mixed")
    expect(box.hasAttribute("data-indeterminate")).toBe(true)
    expect(document.getElementById("parent-indicator").hidden).toBe(false)

    const changes = []
    document.getElementById("group").addEventListener("change", (event) => changes.push(event.target.id))

    click("#parent")
    expect(boxes()).toEqual(["apple", "pear", "plum"])
    expect(document.getElementById("input-plum").checked).toBe(true)
    expect(changes).toEqual(["input-apple", "input-plum"])
    expect(box.getAttribute("aria-checked")).toBe("true")
    expect(box.hasAttribute("data-checked")).toBe(true)

    click("#parent")
    expect(boxes()).toEqual([])
    expect(box.getAttribute("aria-checked")).toBe("false")

    click("#parent")
    expect(boxes()).toEqual(["pear"])
    expect(box.getAttribute("aria-checked")).toBe("mixed")

    click("#box-apple")
    expect(boxes()).toEqual(["apple", "pear"])
    expect(box.getAttribute("aria-checked")).toBe("mixed")
  })

  it("controls the items of the allValues value only", async () => {
    await mount(toggles(`data-phem-checkbox-group-all-values-value='["apple","pear"]'`, ["plum"]))
    const box = document.getElementById("parent")

    expect(box.getAttribute("aria-checked")).toBe("false")

    click("#parent")
    expect(boxes()).toEqual(["apple", "pear", "plum"])
    expect(box.getAttribute("aria-checked")).toBe("true")

    click("#parent")
    expect(boxes()).toEqual(["plum"])
  })

  it("keeps a disabled or read-only item", async () => {
    await mount(toggles().replace('data-value="pear"', 'data-value="pear" data-phem-toggle-read-only-value="true"'))

    click("#parent")
    expect(boxes()).toEqual(["apple", "plum"])
    expect(document.getElementById("parent").getAttribute("aria-checked")).toBe("mixed")
  })

  it("sets the items from the value of the server render", async () => {
    await mount(toggles(`data-phem-checkbox-group-value-value='["apple"]'`))

    expect(boxes()).toEqual(["apple"])
    expect(document.getElementById("input-apple").checked).toBe(true)

    // The state stays after the morph of an event.
    click("#box-plum")
    respond(toggles(`data-phem-checkbox-group-value-value='["apple"]'`))
    let done = nextDone()
    click("#save")
    await done
    await settle()
    expect(boxes()).toEqual(["apple", "plum"])
    expect(document.getElementById("parent").getAttribute("aria-checked")).toBe("mixed")

    // A new value in the server render sets the items.
    respond(toggles(`data-phem-checkbox-group-value-value='["pear"]'`))
    done = nextDone()
    click("#save")
    await done
    await settle()
    expect(boxes()).toEqual(["pear"])
    expect(document.getElementById("input-plum").checked).toBe(false)
  })
})

// A bound group: a hidden `<select multiple>` with the bound values, as the CheckboxGroup of
// Phem\Ui renders it. `old` is the value of a row of another page: no item has it.
function bound(values) {
  const options = values.map((value) => `<option value="${value}" selected></option>`).join("")

  return toggles(`data-phem-checkbox-group-value-value='${JSON.stringify(values)}'`).replace(
    '<span id="parent"',
    `<select id="selected" multiple hidden data-phem-bind="c1.selected" data-phem-bind-list data-phem-checkbox-group-target="input">${options}</select>
      <span id="parent"`,
  )
}

function selected() {
  return [...document.getElementById("selected").selectedOptions].map((option) => option.value)
}

describe("phem-checkbox-group with a bound select", () => {
  it("dispatches no event when the select has the value of the server render", async () => {
    const events = []
    document.addEventListener("change", (event) => events.push(event.target.id), { signal: listening.signal })

    await mount(bound(["old", "pear"]))

    expect(boxes()).toEqual(["pear"])
    expect(selected()).toEqual(["old", "pear"])
    expect(events).toEqual([])
  })

  it("dispatches no event when the server list has another order", async () => {
    const events = []
    document.addEventListener("change", (event) => events.push(event.target.id), { signal: listening.signal })

    // The items are apple, pear, plum: the server sorted the list in another order.
    await mount(bound(["plum", "old", "apple"]))

    expect(boxes()).toEqual(["apple", "plum"])
    expect(selected()).toEqual(["plum", "old", "apple"])
    expect(events).toEqual([])
  })

  it("writes the checked values, and keeps a value that no item has", async () => {
    await mount(bound(["old", "pear"]))
    const events = []
    const select = document.getElementById("selected")
    for (const type of ["input", "change"]) select.addEventListener(type, () => events.push(type))

    click("#box-apple")
    expect(selected()).toEqual(["old", "apple", "pear"])
    expect(events).toEqual(["input", "change"])

    click("#parent")
    expect(selected()).toEqual(["old", "apple", "pear", "plum"])

    click("#parent")
    expect(selected()).toEqual(["old"])
  })

  it("sends the bound list with the next event", async () => {
    await mount(bound(["old"]))

    click("#box-plum")
    respond(bound(["old", "plum"]))
    const done = nextDone()
    click("#save")
    await done
    await settle()

    expect(JSON.parse(fetch.mock.calls[0][1].body).bound).toEqual({ "c1.selected": ["old", "plum"] })
    expect(boxes()).toEqual(["plum"])
    expect(selected()).toEqual(["old", "plum"])
  })

  it("unchecks the items when the handler clears the list of the same server value", async () => {
    await mount(bound([]))

    // The user checks two items: the server render had no value, and it has none again.
    click("#box-apple")
    click("#box-pear")
    respond(bound([]))
    const done = nextDone()
    click("#save")
    await done
    await settle()

    expect(JSON.parse(fetch.mock.calls[0][1].body).bound).toEqual({ "c1.selected": ["apple", "pear"] })
    expect(boxes()).toEqual([])
    expect(selected()).toEqual([])
  })

  it("unchecks the items when the server clears the list", async () => {
    await mount(bound(["apple", "pear"]))

    respond(bound([]))
    const done = nextDone()
    click("#save")
    await done
    await settle()

    expect(boxes()).toEqual([])
    expect(selected()).toEqual([])
    expect(document.getElementById("parent").getAttribute("aria-checked")).toBe("false")
  })
})

describe("phem-checkbox-group and phem-toggle items that connect in any order", () => {
  // The server render: Fuji is checked in the group value and in `aria-checked`, and its input is
  // not checked.
  const item = (v, checked) => `<span id="${v}" role="checkbox" data-controller="phem-toggle" data-phem-checkbox-group-target="item" data-value="${v}" data-phem-toggle-value-value="${v}" aria-checked="${checked}"><input type="checkbox" data-phem-toggle-target="input" hidden></span>`

  for (const order of [["group", "toggle"], ["toggle", "group"]]) {
    it(`gives the value of the group to the items when the ${order[0]} connects first`, async () => {
      // An application of its own registers the controllers in this order.
      application.stop()
      document.body.innerHTML = `<div id="apples" data-controller="phem-checkbox-group" data-phem-checkbox-group-value-value='["fuji"]'>${item("fuji", true)}${item("gala", false)}</div>`
      const app = Application.start()
      for (const name of order) {
        if (name === "group") app.register("phem-checkbox-group", PhemCheckboxGroupController)
        else app.register("phem-toggle", PhemToggleController)
      }
      await new Promise((resolve) => setTimeout(resolve, 0))

      expect(document.getElementById("fuji").getAttribute("aria-checked")).toBe("true")
      expect(document.getElementById("fuji").getAttribute("data-phem-toggle-checked-value")).toBe("true")

      document.getElementById("gala").click()
      await new Promise((resolve) => setTimeout(resolve, 0))
      expect(JSON.parse(document.getElementById("apples").getAttribute("data-phem-checkbox-group-value-value"))).toEqual(["fuji", "gala"])
      app.stop()
      document.body.innerHTML = ""
      application.start()
    })
  }
})
