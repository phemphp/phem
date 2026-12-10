import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import PhemController from "../dist/phem_controller.js"
import PhemToggleController from "../dist/phem_toggle_controller.js"
import { createAgent, createHistory, stageChanges } from "../dist/phem_agent.js"
import { withSource } from "../dist/phem_source.js"
import { answer, mount, respond, stubElementReflection } from "./support.js"

// agent.subscribe(), createHistory() and stageChanges() (see phem_agent_changes.js and
// phem_agent_history.js).

let application

beforeAll(() => {
  stubElementReflection()
  application = Application.start()
  application.register("phem", PhemController)
  application.register("phem-toggle", PhemToggleController)
})

beforeEach(() => {
  vi.stubGlobal("fetch", vi.fn())
})

afterEach(() => {
  for (const stop of stops.splice(0)) stop()
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
  document.body.innerHTML = ""
})

const el = (id) => document.getElementById(id)

// The listeners of the agents of a test (subscribe(), a history, a stage): removed after it.
const stops = []

function newAgent(options) {
  const agent = createAgent(options)
  const subscribe = agent.subscribe.bind(agent)
  agent.subscribe = (...args) => {
    const stop = subscribe(...args)
    stops.push(stop)

    return stop
  }

  return agent
}

// The next task: to check that the bridge reported nothing more.
const nextTask = () => new Promise((resolve) => setTimeout(resolve, 0))

// A trusted `input` event can't come from a script: the test gives the source itself.
function typeIn(id, value) {
  el(id).value = value
  el(id).dispatchEvent(new Event("input", { bubbles: true }))
}

const form = () => `
  <label for="name">Name</label><input id="name" value="Apollo">
  <select id="size" aria-label="Size"><option value="s">Small</option><option value="m" selected>Medium</option></select>
  <label><span id="news" role="switch" data-controller="phem-toggle"><input type="checkbox" hidden data-phem-toggle-target="input"></span> News</label>
  <input id="pin" aria-label="PIN" type="password">`

describe("subscribe()", () => {
  it("reports the changes that the agent did not make, with their old and new state", async () => {
    await mount(form())
    const agent = newAgent()
    const seen = []
    agent.subscribe((changes) => seen.push(...changes))

    typeIn("name", "Zeus")

    await vi.waitFor(() => expect(seen).toEqual([{ ref: "c1", component: "input", label: "Name", before: { value: "Apollo" }, changed: { value: "Zeus" }, source: "programmatic" }]))

    await agent.act({ steps: [{ ref: "Size", action: "setValue", args: ["Small"] }] })
    await nextTask()
    expect(seen).toHaveLength(1)
  })

  it("gives the changes of the agent to a listener that asks for them, and redacts the secrets", async () => {
    await mount(form())
    const agent = newAgent()
    const seen = []
    const stop = agent.subscribe((changes) => seen.push(...changes), { agent: true })

    await agent.act({ steps: [{ ref: "News", action: "setChecked", args: [true] }, { ref: "PIN", action: "setValue", args: ["1234"] }] })

    expect(seen).toEqual([
      { ref: "c3", component: "switch", label: "News", before: { checked: false }, changed: { checked: true }, source: "agent" },
      { ref: "c4", component: "input", label: "PIN", before: { value: "" }, changed: { value: "[redacted]" }, source: "agent" },
    ])

    stop()
    typeIn("name", "Zeus")
    await nextTask()
    expect(seen).toHaveLength(2)
  })

  it("keeps the source of a person's input while the agent waits", async () => {
    await mount(form())
    let open
    const gate = new Promise((resolve) => (open = resolve))
    const agent = newAgent({ allow: (step) => step.label !== "News" || gate })
    const all = []
    const person = []
    agent.subscribe((changes) => all.push(...changes), { agent: true })
    agent.subscribe((changes) => person.push(...changes))

    const acting = agent.act({ steps: [{ ref: "Size", action: "setValue", args: ["Small"] }, { ref: "News", action: "setChecked", args: [true] }] })
    await vi.waitFor(() => expect(el("size").value).toBe("s"))
    withSource("keyboard", () => typeIn("name", "Zeus"))
    await vi.waitFor(() => expect(person).toHaveLength(1))
    open(true)
    await acting

    expect(all.map(({ label, source }) => [label, source])).toEqual([
      ["Size", "agent"],
      ["Name", "keyboard"],
      ["News", "agent"],
    ])
    expect(person.map(({ label }) => label)).toEqual(["Name"])
  })

  it("keeps the source of a person's click when the controller sends the events of its bound input", async () => {
    await mount(form())
    const agent = newAgent()
    const seen = []
    agent.subscribe((changes) => seen.push(...changes))

    // The browser's trusted pointerup, then the click: the controller checks the switch and sends
    // `input` and `change` on its hidden input, events of a script.
    withSource("mouse", () => el("news").dispatchEvent(new Event("pointerup", { bubbles: true })))
    el("news").click()

    await vi.waitFor(() => expect(seen).toEqual([{ ref: "c3", component: "switch", label: "News", before: { checked: false }, changed: { checked: true }, source: "mouse" }]))
  })

  it("reports the first change of a controller that joins after subscribe()", async () => {
    const agent = newAgent()
    const seen = []
    agent.subscribe((changes) => seen.push(...changes))

    // A lazy controller connects after the page subscribed.
    await mount(form())
    withSource("mouse", () => el("news").click())

    await vi.waitFor(() => expect(seen.map(({ label, changed, source }) => [label, changed, source])).toEqual([["News", { checked: true }, "mouse"]]))
  })

  it("reports a key of the state that went away with null", async () => {
    await mount(`<input id="email" aria-label="Email" aria-invalid="true" aria-errormessage="email-error"><p id="email-error">Required</p>`)
    const agent = newAgent()
    const seen = []
    agent.subscribe((changes) => seen.push(...changes))

    el("email").removeAttribute("aria-invalid")
    typeIn("email", "ana@example.com")

    await vi.waitFor(() =>
      expect(seen).toEqual([
        expect.objectContaining({ before: { invalid: true, error: "Required", value: "" }, changed: { invalid: null, error: null, value: "ana@example.com" } }),
      ]),
    )
  })

  it("keeps the ref of a component with an id that a morph replaced", async () => {
    await mount(form())
    const agent = newAgent()
    const seen = []
    agent.subscribe((changes) => seen.push(...changes))

    el("name").outerHTML = `<input id="name" value="Zeus">`
    window.dispatchEvent(new CustomEvent("phem:done", { detail: { ids: [], ok: true } }))

    await vi.waitFor(() => expect(seen).toEqual([{ ref: "c1", component: "input", label: "Name", before: { value: "Apollo" }, changed: { value: "Zeus" }, source: "server" }]))
    expect(agent.elementOf("c1")).toBe(el("name"))
  })

  it("reports the render of a Turbo Stream, such as a push of the server", async () => {
    await mount(form())
    const agent = newAgent()
    const seen = []
    agent.subscribe((changes) => seen.push(...changes))

    // A push of Mercure: a Turbo Stream with no phem event.
    application.getControllerForElementAndIdentifier(el("phem-root"), "phem").applyPush(answer(form().replace('value="Apollo"', 'value="Zeus"')).streams)

    await vi.waitFor(() => expect(seen).toEqual([expect.objectContaining({ label: "Name", changed: { value: "Zeus" }, source: "server" })]))
  })

  it("gives the source server to the answer of an event that the agent did not send, also while it acts", async () => {
    await mount(form())
    let open
    const gate = new Promise((resolve) => (open = resolve))
    const agent = newAgent({ allow: () => gate })
    const all = []
    agent.subscribe((changes) => all.push(...changes), { agent: true })

    const acting = agent.act({ steps: [{ ref: "News", action: "setChecked", args: [true] }] })
    el("name").value = "Zeus"
    window.dispatchEvent(new CustomEvent("phem:done", { detail: { ids: [999], ok: true } }))
    await vi.waitFor(() => expect(all).toHaveLength(1))
    open(true)
    await acting

    expect(all.map(({ label, source }) => [label, source])).toEqual([
      ["Name", "server"],
      ["News", "agent"],
    ])
  })

  it("gives a new ref to another component that reuses an id", async () => {
    await mount(form())
    const agent = newAgent()
    expect(agent.snapshot()[0]).toMatchObject({ ref: "c1", label: "Name" })

    el("name").outerHTML = `<input id="name" aria-label="Owner">`

    expect(agent.snapshot().find((entry) => entry.label === "Owner").ref).toBe("c5")
    expect(agent.elementOf("c1")).toBeNull()
  })

  it("reports the render of the server", async () => {
    await mount(`<span id="count" role="status"></span><button data-phem-on-click="c1.add">Add</button><input aria-label="Total" value="1">`)
    const agent = newAgent()
    const seen = []
    agent.subscribe((changes) => seen.push(...changes))

    respond(`<button data-phem-on-click="c1.add">Add</button><input aria-label="Total" value="2">`, {}, {})
    const done = new Promise((resolve) => window.addEventListener("phem:done", resolve, { once: true }))
    document.querySelector("button").click()
    await done

    await vi.waitFor(() => expect(seen).toEqual([expect.objectContaining({ label: "Total", before: { value: "1" }, changed: { value: "2" } })]))
  })
})

describe("createHistory()", () => {
  it("puts back the changes of the agent, and keeps a change of the person after them", async () => {
    await mount(form())
    const agent = newAgent()
    const history = createHistory(agent)

    await agent.act({
      steps: [
        { ref: "Name", action: "setValue", args: ["Hera"] },
        { ref: "Size", action: "setValue", args: ["Small"] },
        { ref: "News", action: "setChecked", args: [true] },
      ],
    })
    typeIn("name", "Zeus")

    await vi.waitFor(() =>
      expect(history.list().map(({ label, source }) => [label, source])).toEqual([
        ["Name", "agent"],
        ["Size", "agent"],
        ["News", "agent"],
        ["Name", "programmatic"],
      ]),
    )

    const result = await history.undoSource("agent")

    expect(result).toMatchObject({ ok: true, reverted: 2 })
    expect(el("size").value).toBe("m")
    expect(el("news").getAttribute("aria-checked")).toBe("false")
    expect(el("name").value).toBe("Zeus")
    expect(history.list().map(({ label }) => label)).toEqual(["Name", "Name"])
  })

  it("undoes the last change, and seeks back to the state after a change", async () => {
    await mount(form())
    const agent = newAgent()
    const history = createHistory(agent)

    await agent.act({ steps: [{ ref: "Name", action: "setValue", args: ["Hera"] }] })
    await agent.act({ steps: [{ ref: "Name", action: "setValue", args: ["Iris"] }] })
    await agent.act({ steps: [{ ref: "Size", action: "setValue", args: ["Small"] }] })

    await history.undo()
    expect(el("size").value).toBe("m")
    expect(el("name").value).toBe("Iris")

    await history.seek(-1)
    expect(el("name").value).toBe("Apollo")
    expect(history.list()).toEqual([])
  })

  it("skips a change that no action can put back", async () => {
    await mount(`<input id="email" aria-label="Email">`)
    const agent = newAgent()
    const history = createHistory(agent)

    el("email").setAttribute("aria-invalid", "true")
    window.dispatchEvent(new CustomEvent("phem:done", { detail: { ids: [], ok: true } }))
    await nextTask()

    expect(history.list()).toEqual([])
    expect(await history.undo()).toEqual({ ok: true, steps: [], reverted: 0 })
  })

  it("puts back a native radio by checking the old one", async () => {
    await mount(`<label><input type="radio" name="plan" id="monthly" checked> Monthly</label><label><input type="radio" name="plan" id="yearly"> Yearly</label>`)
    const agent = newAgent()
    const history = createHistory(agent)

    await agent.act({ steps: [{ ref: "Yearly", action: "setChecked", args: [true] }] })

    expect(history.list().map(({ label, changed }) => [label, changed])).toEqual([["Monthly", { checked: false }]])
    expect(await history.undo()).toMatchObject({ ok: true, reverted: 1 })
    expect([el("monthly").checked, el("yearly").checked]).toEqual([true, false])
  })

  it("keeps a change of the agent that the person only looked at in undoSource()", async () => {
    await mount(form())
    const agent = newAgent()
    const history = createHistory(agent)

    await agent.act({ steps: [{ ref: "Size", action: "setValue", args: ["Small"] }] })
    // A person's change of another key of the same component (the bridge has no such native
    // component: the test records it as the history would).
    const [entry] = history.list()
    history.entries.push({ ...entry, index: undefined, before: { open: false }, changed: { open: true }, source: "mouse" })

    expect(await history.undoSource("agent")).toMatchObject({ ok: true, reverted: 1 })
    expect(el("size").value).toBe("m")
  })

  it("refuses an index of seek() below -1", async () => {
    await mount(form())
    const history = createHistory(newAgent())

    await expect(history.seek(-2)).rejects.toThrow(RangeError)
  })

  it("skips the secret values: they can't be put back", async () => {
    await mount(form())
    const agent = newAgent()
    const history = createHistory(agent)

    await agent.act({ steps: [{ ref: "PIN", action: "setValue", args: ["1234"] }] })

    expect(history.list()).toEqual([])
  })
})

describe("stageChanges()", () => {
  it("marks the staged components, and puts them back on revert", async () => {
    await mount(form())
    const agent = newAgent()
    const stage = stageChanges(agent)

    const result = await stage.act({ steps: [{ ref: "Size", action: "setValue", args: ["Small"] }, { ref: "Name", action: "setValue", args: ["Hera"] }] })

    expect(result.ok).toBe(true)
    // In the order of the steps.
    expect(stage.changes()).toEqual([
      { ref: "c2", component: "select", label: "Size", before: { value: "m" }, after: { value: "s" } },
      { ref: "c1", component: "input", label: "Name", before: { value: "Apollo" }, after: { value: "Hera" } },
    ])
    expect(el("size").hasAttribute("data-agent-staged")).toBe(true)

    expect((await stage.revert()).ok).toBe(true)
    expect([el("name").value, el("size").value]).toEqual(["Apollo", "m"])
    expect(el("size").hasAttribute("data-agent-staged")).toBe(false)
    expect(stage.changes()).toEqual([])
  })

  it("stages only its own steps, also behind another call of act()", async () => {
    await mount(form())
    const agent = newAgent()
    const stage = stageChanges(agent)

    const first = agent.act({ steps: [{ ref: "Name", action: "setValue", args: ["Hera"] }] })
    await stage.act({ steps: [{ ref: "Size", action: "setValue", args: ["Small"] }] })
    await first

    expect(stage.changes().map(({ label }) => label)).toEqual(["Size"])
  })

  it("keeps a component staged when its revert fails", async () => {
    await mount(form())
    let refuse = false
    const agent = newAgent({ allow: (step) => !(refuse && step.label === "Size") })
    const stage = stageChanges(agent)

    await stage.act({ steps: [{ ref: "Size", action: "setValue", args: ["Small"] }, { ref: "Name", action: "setValue", args: ["Hera"] }] })
    refuse = true
    const result = await stage.revert()

    expect(result.ok).toBe(false)
    expect(el("name").value).toBe("Apollo")
    expect(stage.changes().map(({ label }) => label)).toEqual(["Size"])
    expect(el("size").hasAttribute("data-agent-staged")).toBe(true)
    expect(el("name").hasAttribute("data-agent-staged")).toBe(false)
  })

  it("keeps the change of a person on revert", async () => {
    await mount(form())
    const agent = newAgent()
    const stage = stageChanges(agent)

    await stage.act({ steps: [{ ref: "Size", action: "setValue", args: ["Small"] }, { ref: "Name", action: "setValue", args: ["Hera"] }] })
    const seen = []
    agent.subscribe((changes) => seen.push(...changes))
    typeIn("name", "Hera Smith")
    await vi.waitFor(() => expect(seen).toHaveLength(1))
    const result = await stage.revert()

    expect(result.ok).toBe(true)
    expect([el("name").value, el("size").value]).toEqual(["Hera Smith", "m"])
    expect(stage.changes()).toEqual([])
    expect(el("name").hasAttribute("data-agent-staged")).toBe(false)
  })

  it("keeps the changes on commit, and refuses a press", async () => {
    await mount(`${form()}<button data-phem-on-click="c1.save">Save</button>`)
    const agent = newAgent()
    const stage = stageChanges(agent)

    expect((await stage.act({ steps: [{ ref: "Save", action: "press" }] })).error).toBe(
      "Step 1 failed: A staged step can't press: the server would get it at once. Commit or revert the staged changes, then press it.",
    )

    await stage.act({ steps: [{ ref: "Name", action: "setValue", args: ["Hera"] }] })
    expect(stage.commit()).toHaveLength(1)
    expect(el("name").value).toBe("Hera")
    expect(el("name").hasAttribute("data-agent-staged")).toBe(false)
    expect(fetch).not.toHaveBeenCalled()
  })
})
