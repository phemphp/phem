import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import PhemController from "../dist/phem_controller.js"
import PhemAccordionController from "../dist/phem_accordion_controller.js"
import PhemCheckboxGroupController from "../dist/phem_checkbox_group_controller.js"
import PhemCollapsibleController from "../dist/phem_collapsible_controller.js"
import PhemComboboxController from "../dist/phem_combobox_controller.js"
import PhemDialogController from "../dist/phem_dialog_controller.js"
import PhemFieldController from "../dist/phem_field_controller.js"
import PhemMenuController from "../dist/phem_menu_controller.js"
import PhemNumberFieldController from "../dist/phem_number_field_controller.js"
import PhemOtpFieldController from "../dist/phem_otp_field_controller.js"
import PhemPopoverController from "../dist/phem_popover_controller.js"
import PhemRadioGroupController from "../dist/phem_radio_group_controller.js"
import PhemSelectController from "../dist/phem_select_controller.js"
import PhemSliderController from "../dist/phem_slider_controller.js"
import PhemTabsController from "../dist/phem_tabs_controller.js"
import { createAgent } from "../dist/phem_agent.js"
import { mount, respond, stubElementReflection } from "./support.js"

// The agent actions of the controllers (see phem_agent_members.js): each one takes the path of a
// person, so the change events carry the source `agent`.

let application

beforeAll(() => {
  stubElementReflection()
  application = Application.start()
  application.register("phem", PhemController)
  application.register("phem-accordion", PhemAccordionController)
  application.register("phem-checkbox-group", PhemCheckboxGroupController)
  application.register("phem-collapsible", PhemCollapsibleController)
  application.register("phem-combobox", PhemComboboxController)
  application.register("phem-dialog", PhemDialogController)
  application.register("phem-field", PhemFieldController)
  application.register("phem-menu", PhemMenuController)
  application.register("phem-number-field", PhemNumberFieldController)
  application.register("phem-otp-field", PhemOtpFieldController)
  application.register("phem-popover", PhemPopoverController)
  application.register("phem-radio-group", PhemRadioGroupController)
  application.register("phem-select", PhemSelectController)
  application.register("phem-slider", PhemSliderController)
  application.register("phem-tabs", PhemTabsController)
})

beforeEach(() => {
  vi.stubGlobal("fetch", vi.fn())
})

afterEach(() => {
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
  document.body.innerHTML = ""
})

const el = (id) => document.getElementById(id)

// The details of the `name` events on the element `id`.
function record(id, name) {
  const details = []
  el(id).addEventListener(name, (event) => details.push(event.detail))

  return details
}

// The entry of the component `label` in a new snapshot.
function entry(label) {
  return createAgent()
    .snapshot()
    .find((component) => component.label === label)
}

describe("phem-select", () => {
  const select = () => `<div id="select" data-controller="phem-select">
      <button id="trigger" data-phem-select-target="trigger" aria-label="Apple"><span data-phem-select-target="value"></span></button>
      <input id="input" data-phem-select-target="input" name="apple" type="hidden">
      <div data-phem-select-target="popup" hidden>
        <div data-phem-select-target="list">
          <div data-phem-select-target="item" data-value="gala"><span data-phem-select-target="itemText">Gala</span></div>
          <div data-phem-select-target="item" data-value="fuji"><span data-phem-select-target="itemText">Fuji</span></div>
          <div data-phem-select-target="item" data-value="honeycrisp" aria-disabled="true"><span data-phem-select-target="itemText">Honeycrisp</span></div>
        </div>
      </div>
    </div>`

  it("lists its value, its items and its actions", async () => {
    await mount(select())

    expect(entry("Apple")).toEqual({
      ref: "c1",
      component: "select",
      label: "Apple",
      value: null,
      open: false,
      actions: ["setValue", "clear", "setOpen"],
      items: [
        { value: "gala", label: "Gala" },
        { value: "fuji", label: "Fuji" },
        { value: "honeycrisp", label: "Honeycrisp", disabled: true },
      ],
    })
  })

  it("picks an item by its label, fills the input and keeps the popup closed", async () => {
    await mount(select())
    const changes = record("select", "phem-select:change")
    const inputs = record("input", "change")

    const result = await createAgent().act({ steps: [{ ref: "Apple", action: "setValue", args: ["Fuji"] }] })

    expect(result).toMatchObject({ ok: true, values: { Apple: "fuji" } })
    expect(el("input").value).toBe("fuji")
    expect(inputs).toHaveLength(1)
    expect(changes).toEqual([{ value: "fuji", source: "agent" }])
    expect(entry("Apple").open).toBe(false)
  })

  it("refuses a disabled item, and clears the value", async () => {
    await mount(select())
    const agent = createAgent()

    expect((await agent.act({ steps: [{ ref: "Apple", action: "setValue", args: ["Honeycrisp"] }] })).ok).toBe(false)

    await agent.act({ steps: [{ ref: "Apple", action: "setValue", args: ["gala"] }] })
    await agent.act({ steps: [{ ref: "Apple", action: "clear" }] })
    expect(el("input").value).toBe("")
  })
})

describe("phem-radio-group", () => {
  it("checks a radio by its label", async () => {
    await mount(`<div id="group" data-controller="phem-radio-group" aria-label="Apple">
        ${["fuji", "gala"].map((v) => `<label><span data-phem-radio-group-target="radio" data-value="${v}"></span> ${v[0].toUpperCase()}${v.slice(1)}</label>`).join("")}
        <input id="input" type="hidden" name="apple" data-phem-radio-group-target="input">
      </div>`)
    const changes = record("group", "phem-radio-group:change")

    expect(entry("Apple")).toMatchObject({ component: "radio-group", value: null, actions: ["setValue"], items: [{ value: "fuji", label: "Fuji" }, { value: "gala", label: "Gala" }] })

    const result = await createAgent().act({ steps: [{ ref: "Apple", action: "setValue", args: ["Gala"] }] })
    expect(result.ok).toBe(true)
    expect(el("input").value).toBe("gala")
    expect(changes.at(-1)).toMatchObject({ value: "gala", source: "agent" })
  })
})

describe("phem-checkbox-group", () => {
  it("checks the items of the values", async () => {
    await mount(`<div id="group" data-controller="phem-checkbox-group" role="group" aria-label="Rows">
        ${[1, 2, 3].map((id) => `<label><input type="checkbox" id="row-${id}" value="${id}" data-phem-checkbox-group-target="item"> Row ${id}</label>`).join("")}
      </div>`)
    const changes = record("group", "phem-checkbox-group:change")

    expect(entry("Rows")).toMatchObject({ component: "checkbox-group", value: [], actions: ["setValue"] })

    const result = await createAgent().act({ steps: [{ ref: "Rows", action: "setValue", args: [["Row 1", "3"]] }] })
    expect(result.ok).toBe(true)
    expect([1, 2, 3].map((id) => el(`row-${id}`).checked)).toEqual([true, false, true])
    expect(changes.at(-1)).toMatchObject({ value: ["1", "3"], source: "agent" })
  })
})

describe("phem-tabs", () => {
  it("selects a tab, and lists the fields of its panel on their own", async () => {
    await mount(`<div id="tabs" data-controller="phem-tabs">
        <div data-phem-tabs-target="list" aria-label="Settings">
          <button data-phem-tabs-target="tab" data-value="general">General</button>
          <button data-phem-tabs-target="tab" data-value="billing">Billing</button>
        </div>
        <div id="panel-general" data-phem-tabs-target="panel" data-value="general"><input aria-label="Name"></div>
        <div id="panel-billing" data-phem-tabs-target="panel" data-value="billing"><input aria-label="Card holder"></div>
      </div>`)

    const agent = createAgent()
    expect(agent.snapshot().map((component) => [component.component, component.label])).toEqual([
      ["tabs", "Settings"],
      ["input", "Name"],
    ])

    expect((await agent.act({ steps: [{ ref: "Settings", action: "setValue", args: ["Billing"] }] })).ok).toBe(true)
    expect(el("panel-billing").hidden).toBe(false)
    expect(agent.snapshot().map((component) => component.label)).toEqual(["Settings", "Card holder"])
  })
})

describe("phem-accordion", () => {
  it("opens and closes its items", async () => {
    await mount(`<div id="accordion" data-controller="phem-accordion" aria-label="FAQ">
        ${["shipping", "returns"].map((v) => `<div data-value="${v}" data-phem-accordion-target="item">
            <button data-phem-accordion-target="trigger">${v}</button>
            <div id="${v}-panel" data-phem-accordion-target="panel" hidden><input aria-label="${v} note"></div>
          </div>`).join("")}
      </div>`)

    const agent = createAgent()
    expect(entry("FAQ")).toMatchObject({ component: "accordion", value: [], actions: ["open", "close", "toggle", "setValue"] })

    await agent.act({ steps: [{ ref: "FAQ", action: "open", args: ["returns"] }] })
    expect(el("returns-panel").hidden).toBe(false)
    expect(agent.snapshot().map((component) => component.label)).toEqual(["FAQ", "returns note"])

    await agent.act({ steps: [{ ref: "FAQ", action: "setValue", args: [["shipping"]] }] })
    expect([el("shipping-panel").hidden, el("returns-panel").hidden]).toEqual([false, true])
  })
})

describe("phem-collapsible", () => {
  it("opens its panel", async () => {
    await mount(`<div id="section" data-controller="phem-collapsible">
        <button data-phem-collapsible-target="trigger">Details</button>
        <div id="panel" data-phem-collapsible-target="panel" hidden><button data-phem-on-click="c1.star">Star</button></div>
      </div>`)

    const agent = createAgent()
    expect(agent.snapshot()).toEqual([{ ref: "c1", component: "collapsible", label: "Details", open: false, actions: ["setOpen"] }])

    await agent.act({ steps: [{ ref: "Details", action: "setOpen", args: [true] }] })
    expect(el("panel").hidden).toBe(false)
    expect(agent.snapshot().map((component) => component.label)).toEqual(["Details", "Star"])
  })
})

describe("phem-number-field", () => {
  it("sets, increments and clears the number", async () => {
    await mount(`<div id="field" data-controller="phem-number-field" data-phem-number-field-value-value="5" data-phem-number-field-locale-value="en-US">
        <label for="amount">Amount</label>
        <div data-phem-number-field-target="group">
          <button data-phem-number-field-target="decrement">−</button>
          <input id="amount" data-phem-number-field-target="input">
          <button data-phem-number-field-target="increment">+</button>
        </div>
        <input id="raw" type="hidden" name="amount" data-phem-number-field-target="hiddenInput">
      </div>`)
    const changes = record("field", "phem-number-field:change")
    const agent = createAgent()

    expect(agent.snapshot()).toEqual([{ ref: "c1", component: "number", label: "Amount", value: 5, actions: ["setValue", "increment", "decrement", "clear"] }])

    await agent.act({ steps: [{ ref: "Amount", action: "setValue", args: [1234] }, { ref: "Amount", action: "increment" }] })
    expect(el("raw").value).toBe("1235")
    expect(el("amount").value).toBe("1,235")
    expect(changes.at(-1)).toMatchObject({ value: 1235, source: "agent" })

    await agent.act({ steps: [{ ref: "Amount", action: "clear" }] })
    expect(el("raw").value).toBe("")
  })
})

describe("phem-slider", () => {
  it("moves a thumb, and refuses a wrong count of values", async () => {
    await mount(`<div id="slider" data-controller="phem-slider" data-phem-slider-value-value="25">
        <div id="label" data-phem-slider-target="label">Volume</div>
        <div data-phem-slider-target="control"><div data-phem-slider-target="track">
          <div data-phem-slider-target="thumb"><input id="input-0" type="range" name="volume"></div>
        </div></div>
      </div>`)
    const changes = record("slider", "phem-slider:change")
    const agent = createAgent()

    expect(entry("Volume")).toMatchObject({ component: "slider", value: 25, actions: ["setValue"] })

    expect((await agent.act({ steps: [{ ref: "Volume", action: "setValue", args: [60] }] })).ok).toBe(true)
    expect(el("input-0").value).toBe("60")
    expect(changes.at(-1)).toMatchObject({ value: 60, source: "agent" })

    expect((await agent.act({ steps: [{ ref: "Volume", action: "setValue", args: [[10, 20]] }] })).ok).toBe(false)
  })
})

describe("phem-otp-field", () => {
  it("fills the code, and redacts it in the snapshot", async () => {
    await mount(`<div id="otp" data-controller="phem-otp-field" aria-label="Code">
        ${[0, 1, 2, 3].map((i) => `<input id="slot-${i}" data-phem-otp-field-target="input" aria-label="Code">`).join("")}
        <input id="code" type="hidden" name="code" data-phem-otp-field-target="hiddenInput">
      </div>`)
    const changes = record("otp", "phem-otp-field:change")
    const agent = createAgent()

    // An empty secret tells nothing: it stays empty.
    expect(agent.snapshot()).toEqual([{ ref: "c1", component: "otp", label: "Code", value: "", actions: ["setValue", "clear"] }])

    expect((await agent.act({ steps: [{ ref: "Code", action: "setValue", args: ["1234"] }] })).ok).toBe(true)
    expect(el("code").value).toBe("1234")
    expect(changes.at(-1)).toMatchObject({ value: "1234", source: "agent" })
    expect(agent.snapshot()[0].value).toBe("[redacted]")

    expect((await agent.act({ steps: [{ ref: "Code", action: "setValue", args: ["12a4"] }] })).ok).toBe(false)
  })
})

describe("phem-combobox", () => {
  const field = (cities = [], value = "") => `<div id="combobox" data-controller="phem-combobox">
      <input id="input" data-phem-combobox-target="input" data-phem-on-input="c1.search" aria-label="City" value="${value}">
      <div data-phem-combobox-target="popup" hidden>
        <ul data-phem-combobox-target="list">${cities.map((c) => `<li id="city-${c}" data-phem-combobox-target="item" data-phem-on-click="c1.choose">${c}</li>`).join("")}</ul>
      </div>
    </div>`

  it("types a text, waits for the items of the server, and clicks one of them", async () => {
    await mount(field())
    const root = el("phem-root")
    root.setAttribute("data-action", `${root.getAttribute("data-action")} input->phem#dispatch`)
    await new Promise((resolve) => setTimeout(resolve, 0))
    const agent = createAgent()

    expect(entry("City")).toMatchObject({ component: "combobox", text: "", actions: ["setText", "setValue", "clear"], items: [] })

    respond(field(["Paris", "Parma"], "Par"))
    expect((await agent.act({ steps: [{ ref: "City", action: "setText", args: ["Par"] }] })).ok).toBe(true)
    expect(fetch).toHaveBeenCalledTimes(1)
    expect(entry("City").items).toEqual([
      { value: "Paris", label: "Paris" },
      { value: "Parma", label: "Parma" },
    ])

    // The click runs the handler of the item, and the input sends the label in the next task:
    // act() waits for both answers.
    respond(field(["Parma"], "Par"))
    respond(field(["Parma"], "Parma"))
    const result = await agent.act({ steps: [{ ref: "City", action: "setValue", args: ["Parma"] }] })
    expect(result.ok).toBe(true)
    expect(fetch).toHaveBeenCalledTimes(3)
    expect(fetch.mock.calls[1][1].body).toContain("choose")
    expect(fetch.mock.calls[2][1].body).toContain("search")
    expect(el("input").value).toBe("Parma")
  })

  it("gives the label as the value of an item with no data-value", async () => {
    await mount(`<div data-controller="phem-combobox" data-phem-combobox-selection-mode-value="single" data-phem-combobox-filter-value="contains">
        <input data-phem-combobox-target="input" aria-label="City">
        <div data-phem-combobox-target="popup" hidden>
          <ul data-phem-combobox-target="list">${["Paris", "Parma"].map((c) => `<li data-phem-combobox-target="item">${c}</li>`).join("")}</ul>
        </div>
      </div>`)

    const result = await createAgent().act({ steps: [{ ref: "City", action: "setValue", args: ["Parma"] }] })

    expect(result.steps[0]).toMatchObject({ ok: true, changed: { value: "Parma" } })
    expect(entry("City").value).toBe("Parma")
  })

  it("redacts its text and its value in a data-agent-secret region", async () => {
    await mount(`<div data-agent-secret data-controller="phem-combobox" data-phem-combobox-selection-mode-value="single">
        <input data-phem-combobox-target="input" aria-label="Account" value="4111 1111">
        <div data-phem-combobox-target="popup" hidden>
          <ul data-phem-combobox-target="list"><li data-phem-combobox-target="item">4111 1111</li></ul>
        </div>
      </div>`)
    const agent = createAgent()

    expect(entry("Account")).toMatchObject({ component: "combobox", text: "[redacted]" })

    const result = await agent.act({ steps: [{ ref: "Account", action: "setText", args: ["4242 4242"] }] })
    expect(result.ok).toBe(true)
    expect(JSON.stringify(result)).not.toContain("4242")
    expect(JSON.stringify(agent.snapshot())).not.toContain("4242")
  })

  it("takes no change when its input is disabled or read-only", async () => {
    await mount(`<div data-controller="phem-combobox">
        <input id="locked" data-phem-combobox-target="input" aria-label="City" value="Paris" readonly>
        <div data-phem-combobox-target="popup" hidden><ul data-phem-combobox-target="list"></ul></div>
      </div>`)
    const agent = createAgent()

    expect(entry("City")).toMatchObject({ component: "combobox", disabled: true, actions: [] })
    const result = await agent.act({ steps: [{ ref: "City", action: "setText", args: ["Rome"] }] })
    expect(result.ok).toBe(false)
    expect(result.error).toContain("is disabled now")
    expect(el("locked").value).toBe("Paris")

    el("locked").readOnly = false
    el("locked").disabled = true
    expect(entry("City")).toMatchObject({ disabled: true, actions: [] })

    el("locked").disabled = false
    expect(entry("City").actions).toEqual(["setText", "setValue", "clear"])
  })

  it("is named by its trigger when its input is in the popup, also while the popup is closed", async () => {
    await mount(`<div data-controller="phem-combobox" data-phem-combobox-selection-mode-value="single" data-phem-combobox-filter-value="contains">
        <button data-phem-combobox-target="trigger" aria-label="Country">Choose</button>
        <div data-phem-combobox-target="popup" hidden>
          <input data-phem-combobox-target="input" aria-label="Search">
          <ul data-phem-combobox-target="list">${["Spain", "Sweden"].map((c) => `<li data-phem-combobox-target="item" data-value="${c.toLowerCase()}">${c}</li>`).join("")}</ul>
        </div>
      </div>`)

    expect(createAgent().snapshot()).toEqual([
      {
        ref: "c1",
        component: "combobox",
        label: "Country",
        text: "",
        open: false,
        value: null,
        actions: ["setText", "setValue", "clear"],
        items: [
          { value: "spain", label: "Spain" },
          { value: "sweden", label: "Sweden" },
        ],
      },
    ])

    expect((await createAgent().act({ steps: [{ ref: "Country", action: "setValue", args: ["Sweden"] }] })).ok).toBe(true)
    expect(entry("Country").value).toBe("sweden")
  })
})

describe("phem-dialog and phem-popover", () => {
  it("opens a dialog, and lists its fields while it is open", async () => {
    await mount(`<div data-controller="phem-dialog">
        <button data-phem-dialog-target="trigger">Edit</button>
        <dialog id="dialog" data-phem-dialog-target="popup">
          <h2 data-phem-dialog-target="title">Edit profile</h2>
          <input aria-label="Name">
        </dialog>
      </div>`)
    el("dialog").showModal ??= function () {
      this.open = true
    }
    el("dialog").close ??= function () {
      this.open = false
    }
    const agent = createAgent()

    expect(agent.snapshot()).toEqual([{ ref: "c1", component: "dialog", label: "Edit", open: false, actions: ["setOpen"] }])

    await agent.act({ steps: [{ ref: "Edit", action: "setOpen", args: [true] }] })
    expect(el("dialog").open).toBe(true)
    expect(agent.snapshot().map((component) => [component.component, component.label, component.open])).toEqual([
      ["dialog", "Edit profile", true],
      ["input", "Name", undefined],
    ])
  })

  it("opens a popover", async () => {
    await mount(`<div data-controller="phem-popover">
        <button data-phem-popover-target="trigger">Share</button>
        <div id="popup" data-phem-popover-target="popup" hidden><button data-phem-on-click="c1.copy">Copy</button></div>
      </div>`)
    const agent = createAgent()

    expect(agent.snapshot()).toEqual([{ ref: "c1", component: "popover", label: "Share", open: false, actions: ["setOpen"] }])

    await agent.act({ steps: [{ ref: "Share", action: "setOpen", args: [true] }] })
    expect(el("popup").hidden).toBe(false)
    expect(agent.snapshot().map((component) => component.label)).toEqual(["Share", "Copy"])
  })
})

describe("phem-menu", () => {
  it("presses an item by its name, and gives the source to the change of a checkbox item", async () => {
    await mount(`<div id="menu" data-controller="phem-menu">
        <button data-phem-menu-target="trigger">View</button>
        <div data-phem-menu-target="popup" hidden>
          <button id="wrap" data-phem-menu-target="item" role="menuitemcheckbox" aria-checked="false">Wrap</button>
          <button data-phem-menu-target="item" aria-disabled="true">Print</button>
          <button data-phem-menu-target="item" data-phem-on-click="c1.save">Save</button>
        </div>
      </div>`)
    const changes = record("menu", "phem-menu:change")
    const agent = createAgent()

    expect(agent.snapshot()).toEqual([
      {
        ref: "c1",
        component: "menu",
        label: "View",
        open: false,
        actions: ["setOpen", "press"],
        items: [
          { value: "Wrap", label: "Wrap", checked: false },
          { value: "Print", label: "Print", disabled: true },
          { value: "Save", label: "Save" },
        ],
      },
    ])

    expect((await agent.act({ steps: [{ ref: "View", action: "press", args: ["Wrap"] }] })).ok).toBe(true)
    expect(el("wrap").getAttribute("aria-checked")).toBe("true")
    expect(changes).toEqual([{ checked: true, value: null, source: "agent" }])

    expect((await agent.act({ steps: [{ ref: "View", action: "press", args: ["Print"] }] })).ok).toBe(false)

    respond("")
    expect((await agent.act({ steps: [{ ref: "View", action: "press", args: ["Save"] }] })).ok).toBe(true)
    expect(fetch).toHaveBeenCalledTimes(1)
  })

  it("needs a person for an item with a data-agent-confirm mark", async () => {
    await mount(`<div data-controller="phem-menu">
        <button data-phem-menu-target="trigger">Project</button>
        <div data-phem-menu-target="popup" hidden>
          <button data-phem-menu-target="item" data-phem-on-click="c1.rename">Rename</button>
          <div role="group" data-agent-confirm="Deletes the project">
            <button id="delete" data-phem-menu-target="item" data-phem-on-click="c1.delete">Delete</button>
          </div>
        </div>
      </div>`)
    const clicks = []
    el("delete").addEventListener("click", () => clicks.push("delete"))

    // The mark of the item is in its entry, not in the entry of the menu.
    expect(entry("Project")).not.toHaveProperty("confirm")
    expect(entry("Project").items).toEqual([
      { value: "Rename", label: "Rename" },
      { value: "Delete", label: "Delete", confirm: "Deletes the project" },
    ])

    const refused = await createAgent().act({ steps: [{ ref: "Project", action: "press", args: ["Delete"] }] })
    expect(refused.ok).toBe(false)
    expect(refused.error).toContain('Needs a person: "Deletes the project"')
    expect(clicks).toEqual([])

    const asked = []
    const allow = (step) => {
      asked.push(step.confirm)

      return true
    }
    respond("")
    expect((await createAgent({ allow }).act({ steps: [{ ref: "Project", action: "press", args: ["Delete"] }] })).ok).toBe(true)
    expect(asked).toEqual(["Deletes the project"])
    expect(clicks).toEqual(["delete"])
  })
})

describe("phem-field", () => {
  it("gives the error of an invalid control", async () => {
    await mount(`<div data-controller="phem-field" data-phem-field-validation-mode-value="onChange">
        <label data-phem-field-target="label">Email</label>
        <input type="email" data-phem-field-target="control">
        <p data-phem-field-target="error" hidden></p>
      </div>`)

    await createAgent().act({ steps: [{ ref: "Email", action: "setValue", args: ["nope"] }] })
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(entry("Email")).toMatchObject({ component: "input", value: "nope", invalid: true, error: expect.any(String) })
  })
})
