import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import PhemController from "../dist/phem_controller.js"
import PhemToggleController from "../dist/phem_toggle_controller.js"
import { agentTools, createAgent, registerTools, serveTools } from "../dist/phem_agent.js"
import toolsFile from "../dist/phem_agent_tools.json"
import { accessibleName } from "../dist/phem_accname.js"
import { changeSource, withSource } from "../dist/phem_source.js"
import { mount, nextDone, respond, stubElementReflection } from "./support.js"

let application

beforeAll(() => {
  // jsdom has no `ariaLabelledByElements`: phem-toggle names a switch with it.
  stubElementReflection()
  application = Application.start()
  application.register("phem", PhemController)
  application.register("phem-toggle", PhemToggleController)
})

beforeEach(() => {
  vi.stubGlobal("fetch", vi.fn())
})

afterEach(() => {
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
  document.body.innerHTML = ""
})

function el(id) {
  return document.getElementById(id)
}

describe("snapshot()", () => {
  it("lists the native fields and the buttons with their names", async () => {
    await mount(`
      <label for="name">Project name</label><input id="name" value="Apollo">
      <textarea aria-label="Notes">Hi</textarea>
      <select aria-label="Size"><option value="s">Small</option><option value="m" selected>Medium</option></select>
      <label><input type="checkbox" id="news" checked> Send news</label>
      <button id="save" data-phem-on-click="c1.save">Save</button>
      <input type="hidden" name="token" value="secret">`)

    expect(createAgent().snapshot()).toEqual([
      { ref: "c1", component: "input", label: "Project name", value: "Apollo", actions: ["setValue", "clear"] },
      { ref: "c2", component: "textarea", label: "Notes", value: "Hi", actions: ["setValue", "clear"] },
      {
        ref: "c3",
        component: "select",
        label: "Size",
        value: "m",
        actions: ["setValue"],
        items: [
          { value: "s", label: "Small" },
          { value: "m", label: "Medium" },
        ],
      },
      { ref: "c4", component: "checkbox", label: "Send news", checked: true, actions: ["setChecked"] },
      { ref: "c5", component: "button", label: "Save", actions: ["press"] },
    ])
  })

  it("lists the controllers that joined the bridge, and not the elements they hold", async () => {
    await mount(`
      <label><span id="switch" role="switch" data-controller="phem-toggle" data-phem-toggle-checked-value="true">
        <input type="checkbox" hidden data-phem-toggle-target="input"></span> Notifications</label>
      <button id="bold" data-controller="phem-toggle" aria-label="Bold">B</button>`)

    expect(createAgent().snapshot()).toEqual([
      { ref: "c1", component: "switch", label: "Notifications", checked: true, actions: ["setChecked"] },
      { ref: "c2", component: "toggle", label: "Bold", pressed: false, actions: ["setPressed"] },
    ])
  })

  it("skips what a person can't see, and the data-agent-hidden regions", async () => {
    await mount(`
      <input aria-label="Shown">
      <div hidden><input aria-label="In a hidden div"></div>
      <details><summary>More</summary><input aria-label="In closed details"></details>
      <dialog><input aria-label="In a closed dialog"></dialog>
      <div style="display: none"><input aria-label="Not displayed"></div>
      <section data-agent-hidden><input aria-label="Recovery code"></section>`)

    expect(createAgent().snapshot().map((entry) => entry.label)).toEqual(["Shown"])
  })

  it("gives a disabled component no actions, and a component in an inert region too", async () => {
    await mount(`
      <input aria-label="Name" disabled>
      <div inert><button>Save</button></div>`)

    expect(createAgent().snapshot()).toEqual([
      { ref: "c1", component: "input", label: "Name", value: "", actions: [], disabled: true },
      { ref: "c2", component: "button", label: "Save", actions: [], disabled: true },
    ])
  })

  it("redacts the secret values", async () => {
    await mount(`
      <input type="password" aria-label="Password" value="hunter2">
      <input aria-label="Code" autocomplete="one-time-code" value="">
      <div data-agent-secret><input aria-label="Tax ID" value="123"></div>`)

    expect(createAgent().snapshot().map((entry) => entry.value)).toEqual(["[redacted]", "", "[redacted]"])
  })

  it("gives the sentence of a data-agent-confirm region", async () => {
    await mount(`<form data-agent-confirm="Deletes the project"><button>Delete</button></form>`)

    expect(createAgent().snapshot()).toEqual([{ ref: "c1", component: "button", label: "Delete", actions: ["press"], confirm: "Deletes the project" }])
  })

  it("keeps the ref of an element", async () => {
    await mount(`<input id="a" aria-label="A"><input id="b" aria-label="B">`)
    const agent = createAgent()
    expect(agent.snapshot().map((entry) => entry.ref)).toEqual(["c1", "c2"])

    el("a").remove()
    expect(agent.snapshot()).toEqual([{ ref: "c2", component: "input", label: "B", value: "", actions: ["setValue", "clear"] }])
    expect(agent.elementOf("c2")).toBe(el("b"))
  })

  it("gives the count of the items of a long list", async () => {
    const options = Array.from({ length: 12 }, (_, i) => `<option>Item ${i}</option>`).join("")
    await mount(`<select aria-label="Long">${options}</select>`)

    expect(createAgent().snapshot()[0]).toMatchObject({ component: "select", more: 12 })
    expect(createAgent().snapshot()[0].items).toBeUndefined()
  })
})

describe("act()", () => {
  it("sets a field by its label, with the events of a person", async () => {
    await mount(`<label for="name">Project name</label><input id="name" value="Apollo">`)
    const events = []
    el("name").addEventListener("input", () => events.push(`input ${changeSource()}`))
    el("name").addEventListener("change", () => events.push(`change ${changeSource()}`))

    const result = await createAgent().act({ steps: [{ ref: "project name", action: "setValue", args: ["Atlas"] }] })

    expect(result).toEqual({
      ok: true,
      steps: [{ ref: "c1", action: "setValue", ok: true, changed: { value: "Atlas" } }],
      values: { "Project name": "Atlas" },
    })
    expect(el("name").value).toBe("Atlas")
    expect(events).toEqual(["input agent", "change agent"])
  })

  it("picks an item of a closed list by its label or its value", async () => {
    await mount(`<select id="size" aria-label="Size"><option value="s">Small</option><option value="m">Medium</option></select>`)
    const agent = createAgent()

    expect((await agent.act({ steps: [{ ref: "Size", action: "setValue", args: ["Medium"] }] })).ok).toBe(true)
    expect(el("size").value).toBe("m")

    expect((await agent.act({ steps: [{ ref: "Size", action: "setValue", args: ["s"] }] })).ok).toBe(true)
    expect(el("size").value).toBe("s")

    const refused = await agent.act({ steps: [{ ref: "Size", action: "setValue", args: ["XL"] }] })
    expect(refused).toMatchObject({ ok: false, error: 'Step 1 failed: No item "XL" in Size (c1). Its items: Small, Medium.' })
  })

  it("sets a toggle with the source of an agent in its change event", async () => {
    await mount(`<label><span id="switch" role="switch" data-controller="phem-toggle">
        <input id="input" type="checkbox" hidden data-phem-toggle-target="input"></span> Notifications</label>`)
    const changes = []
    el("switch").addEventListener("phem-toggle:change", (event) => changes.push(event.detail))

    const result = await createAgent().act({ steps: [{ ref: "Notifications", action: "setChecked", args: [true] }] })

    expect(result.steps).toEqual([{ ref: "c1", action: "setChecked", ok: true, changed: { checked: true } }])
    expect(el("switch").getAttribute("aria-checked")).toBe("true")
    expect(el("input").checked).toBe(true)
    expect(changes).toMatchObject([{ checked: true, source: "agent" }])
  })

  it("waits for the events that a step sends to the server", async () => {
    await mount(`<button id="save" data-phem-on-click="c1.save">Save</button><span id="saved">0</span>`)
    respond(`<button id="save" data-phem-on-click="c1.save">Save</button><span id="saved">1</span>`)

    const result = await createAgent().act({ steps: [{ ref: "Save", action: "press" }] })

    expect(result.ok).toBe(true)
    expect(fetch).toHaveBeenCalledTimes(1)
    expect(el("saved").textContent).toBe("1")
  })

  it("ends the edit of a field that sends its event on blur, and waits for its answer", async () => {
    await mount(`<input aria-label="Name" data-phem-on-change="c1.rename" data-phem-debounce="blur"><span id="saved">no</span>`)
    // A text field sends its onChange on each key: the root also sends the input events.
    const root = el("phem-root")
    root.setAttribute("data-action", `${root.getAttribute("data-action")} input->phem#dispatch`)
    await new Promise((resolve) => setTimeout(resolve, 0))
    respond(`<input aria-label="Name" data-phem-on-change="c1.rename" data-phem-debounce="blur"><span id="saved">yes</span>`)

    const result = await createAgent({ timeout: 2000 }).act({ steps: [{ ref: "Name", action: "setValue", args: ["Ana"] }] })

    expect(result.ok).toBe(true)
    expect(fetch).toHaveBeenCalledTimes(1)
    expect(el("saved").textContent).toBe("yes")
  })

  it("fails a step when the event of the server fails", async () => {
    await mount(`<button id="save" data-phem-on-click="c1.save">Save</button>`)
    fetch.mockResolvedValueOnce(new Response("Error", { status: 500 }))

    const result = await createAgent().act({ steps: [{ ref: "Save", action: "press" }] })

    expect(result).toMatchObject({ ok: false, error: "Step 1 failed: The server did not take the change: its event failed." })
  })

  it("stops at the first step that fails, and keeps the steps before it", async () => {
    await mount(`<input aria-label="First"><input aria-label="Second" disabled>`)

    const result = await createAgent().act({
      steps: [
        { ref: "First", action: "setValue", args: ["One"] },
        { ref: "Second", action: "setValue", args: ["Two"] },
        { ref: "First", action: "setValue", args: ["Three"] },
      ],
    })

    expect(result).toEqual({
      ok: false,
      steps: [
        { ref: "c1", action: "setValue", ok: true, changed: { value: "One" } },
        { ref: "c2", action: "setValue", ok: false, error: "Second (c2) is disabled now." },
      ],
      error: "Step 2 failed: Second (c2) is disabled now.",
      values: { First: "One", Second: "" },
    })
  })

  it("names the components when a label is unknown or matches more than one", async () => {
    await mount(`<input aria-label="Home city"><input aria-label="Work city">`)
    const agent = createAgent()

    expect((await agent.act({ steps: [{ ref: "Country", action: "setValue", args: ["x"] }] })).error).toBe(
      'Step 1 failed: No component "Country" on the page. Its labels: Home city, Work city.',
    )
    expect((await agent.act({ steps: [{ ref: "City", action: "setValue", args: ["x"] }] })).error).toBe(
      'Step 1 failed: "City" names more than one component: Home city (c1), Work city (c2). Use a ref.',
    )
  })

  it("refuses an action that the component does not take", async () => {
    await mount(`<button>Save</button>`)

    expect((await createAgent().act({ steps: [{ ref: "Save", action: "setValue", args: ["x"] }] })).error).toBe(
      "Step 1 failed: button c1 takes no setValue now. It takes: press.",
    )
  })

  it("gives the error of an action", async () => {
    await mount(`<input type="checkbox" aria-label="Terms">`)

    expect((await createAgent().act({ steps: [{ ref: "Terms", action: "setChecked", args: ["yes"] }] })).error).toBe(
      'Step 1 failed: setChecked takes true or false, not "yes".',
    )
  })
})

describe("permissions", () => {
  it("refuses a step on a data-agent-confirm region without allow", async () => {
    await mount(`<button id="delete" data-agent-confirm="Deletes the project">Delete</button>`)
    const pressed = vi.fn()
    el("delete").addEventListener("click", pressed)

    const result = await createAgent().act({ steps: [{ ref: "Delete", action: "press" }] })

    expect(result.error).toBe('Step 1 failed: Needs a person: "Deletes the project". Ask them to press "Delete" themselves.')
    expect(pressed).not.toHaveBeenCalled()
  })

  it("asks allow for each step, with the sentence of the confirm mark", async () => {
    await mount(`<button id="delete" data-agent-confirm="Deletes the project">Delete</button><input aria-label="Name">`)
    const allow = vi.fn(async (step) => !step.confirm)
    const agent = createAgent({ allow })

    expect((await agent.act({ steps: [{ ref: "Name", action: "setValue", args: ["Atlas"] }] })).ok).toBe(true)
    expect((await agent.act({ steps: [{ ref: "Delete", action: "press" }] })).error).toBe('Step 1 failed: The person said no to "Deletes the project".')
    expect(allow.mock.calls.map(([step]) => step)).toEqual([
      { ref: "c2", component: "input", label: "Name", action: "setValue", args: ["Atlas"], confirm: null },
      { ref: "c1", component: "button", label: "Delete", action: "press", args: [], confirm: "Deletes the project" },
    ])
  })

  it("gives allow the value of an item, not its label", async () => {
    await mount(`<select aria-label="Region"><option value="eu">Europe</option><option value="na">North America</option></select>`)
    const allow = vi.fn(() => true)

    await createAgent({ allow }).act({ steps: [{ ref: "Region", action: "setValue", args: ["North America"] }] })

    expect(allow.mock.calls[0][0].args).toEqual(["na"])
  })

  it("ends the wait for allow when the signal aborts", async () => {
    await mount(`<input aria-label="Name">`)
    const turn = new AbortController()
    let aborted = null
    const allow = (_step, { signal }) =>
      new Promise(() => {
        aborted = signal
      })

    const result = createAgent({ allow }).act({ steps: [{ ref: "Name", action: "setValue", args: ["x"] }] }, { signal: turn.signal })
    await vi.waitFor(() => expect(aborted).not.toBeNull())
    turn.abort()

    expect((await result).error).toBe("Step 1 failed: Canceled.")
    expect(aborted.aborted).toBe(true)
  })
})

describe("query()", () => {
  it("lists the items of a list that match a text", async () => {
    const options = ["Austria", "Belgium", "Bulgaria", "Croatia", "Cyprus"].map((name) => `<option>${name}</option>`).join("")
    await mount(`<select aria-label="Country">${options}</select><input aria-label="City">`)
    const agent = createAgent()

    expect(await agent.query({ within: "Country", text: "bu" })).toEqual([{ ref: "c1", component: "select", label: "Country", items: [{ value: "Bulgaria", label: "Bulgaria" }] }])
    expect(await agent.query({ text: "cyp" })).toEqual([{ ref: "c1", component: "select", label: "Country", items: [{ value: "Cyprus", label: "Cyprus" }] }])
    expect(await agent.query({ text: "city" })).toEqual([{ ref: "c2", component: "input", label: "City" }])
    expect(await agent.query({ within: "Region" })).toEqual({ error: 'No component "Region" on the page. Its labels: Country, City.' })
  })
})

describe("the tools", () => {
  it("describes snapshot, act and query", () => {
    expect(agentTools.map((tool) => tool.name)).toEqual(["snapshot", "act", "query"])
    expect(agentTools[1].inputSchema.required).toEqual(["steps"])
  })

  it("registers the tools with WebMCP, and the allow of the browser agent", async () => {
    await mount(`<input aria-label="Name"><button data-agent-confirm="Sends the form">Send</button>`)
    const tools = new Map()
    vi.stubGlobal("navigator", { modelContext: { registerTool: (tool) => tools.set(tool.name, tool), unregisterTool: (name) => tools.delete(name) } })

    const unregister = registerTools(createAgent(), { allow: (step) => !step.confirm })

    expect([...tools.keys()]).toEqual(["snapshot", "act", "query"])
    expect(tools.get("snapshot").annotations).toEqual({ readOnlyHint: true, untrustedContentHint: true })

    const snapshot = await tools.get("snapshot").execute({})
    expect(JSON.parse(snapshot.content[0].text)).toHaveLength(2)

    const act = await tools.get("act").execute({ steps: [{ ref: "Send", action: "press" }] })
    expect(JSON.parse(act.content[0].text).error).toBe('Step 1 failed: The person said no to "Sends the form".')

    unregister()
    expect(tools.size).toBe(0)
  })

  it("does nothing in a browser with no WebMCP", () => {
    expect(registerTools(createAgent())()).toBeUndefined()
  })

  it("keeps the same tools as the JSON file of Phem\\Agent\\PageTools", () => {
    expect(toolsFile).toEqual(agentTools)
  })

  it("sends the results to the onCall handler of the component that sent the calls, also after a morph replaced its root", async () => {
    await mount(`
      <div id="outer" data-phem-on-call="c1.outer">
        <phem-c data-phem-c="c2"><phem-c data-phem-c="c3"><div id="child" data-phem-on-call="c3.results"></div></phem-c><div id="old" data-phem-on-call="c2.results"></div></phem-c>
      </div>`)
    const stop = serveTools(createAgent())
    const results = new Promise((resolve) => document.addEventListener("phem:call", resolve, { capture: true, once: true }))

    const component = document.querySelector("[data-phem-c=c2]")
    component.dispatchEvent(new CustomEvent("phem:agent-tools", { bubbles: true, detail: { calls: [{ id: "t1", name: "snapshot", input: {} }] } }))
    // The morph of the answer puts a new root of the same component in its place.
    component.outerHTML = `<phem-c data-phem-c="c2"><div id="new" data-phem-on-call="c2.results"></div></phem-c>`
    const event = await results
    stop()

    expect(event.target.id).toBe("new")
    expect(event.detail.results.map(({ id }) => id)).toEqual(["t1"])
  })

  it("runs the calls of a model on the server, and sends the results to the onCall handler", async () => {
    await mount(`<div id="assistant" data-phem-on-call="c1.results"><input aria-label="Name"></div>`)
    // The root of the app sends the phem:call events (as the phem controller of a page does).
    const root = el("phem-root")
    root.setAttribute("data-action", `${root.getAttribute("data-action")} phem:call->phem#dispatch:capture`)
    await new Promise((resolve) => setTimeout(resolve, 0))
    const stop = serveTools(createAgent())
    const calls = []
    el("assistant").addEventListener("phem:call", (event) => calls.push(event.detail))
    respond(`<div id="assistant" data-phem-on-call="c1.results"><input aria-label="Name"></div>`)
    const done = nextDone()

    document.querySelector("[data-phem-c=c1]").dispatchEvent(
      new CustomEvent("phem:agent-tools", {
        bubbles: true,
        detail: {
          calls: [
            { id: "t1", name: "act", input: { steps: [{ ref: "Name", action: "setValue", args: ["Ana"] }] } },
            { id: "t2", name: "snapshot", input: {} },
            { id: "t3", name: "delete", input: {} },
          ],
        },
      }),
    )
    await done
    stop()

    const [{ results }] = calls
    expect(results.map(({ id, isError }) => [id, isError])).toEqual([
      ["t1", false],
      ["t2", false],
      ["t3", true],
    ])
    expect(JSON.parse(results[0].content)).toMatchObject({ ok: true, values: { Name: "Ana" } })
    expect(JSON.parse(results[1].content)[0]).toMatchObject({ label: "Name", value: "Ana" })
    expect(JSON.parse(results[2].content).error).toBe('No tool "delete". The tools are: snapshot, act, query.')
    expect(fetch).toHaveBeenCalledTimes(1)
    expect(JSON.parse(fetch.mock.calls[0][1].body)).toMatchObject({ handler: "c1.results" })
  })
})

describe("accessibleName()", () => {
  it("follows aria-labelledby, aria-label, the labels and the content", () => {
    document.body.innerHTML = `
      <span id="first">First</span><span id="last" hidden>Last</span>
      <input id="a" aria-labelledby="first last" aria-label="Ignored">
      <button id="b" aria-label="Close">×</button>
      <label for="c">Email <span aria-hidden="true">*</span></label><input id="c">
      <label><input id="d" type="checkbox"> Remember me</label>
      <button id="e"><svg aria-hidden="true"></svg> Save <img alt="draft"></button>
      <div id="f" role="group">Not a name</div>
      <input id="g" placeholder="Search">
      <fieldset id="h"><legend>Shipping</legend></fieldset>`

    expect(["a", "b", "c", "d", "e", "f", "g", "h"].map((id) => accessibleName(el(id)))).toEqual([
      "First Last",
      "Close",
      "Email",
      "Remember me",
      "Save draft",
      "",
      "Search",
      "Shipping",
    ])
  })
})

describe("changeSource()", () => {
  it("is programmatic for a script, and the source of withSource()", () => {
    expect(changeSource()).toBe("programmatic")
    expect(withSource("agent", () => changeSource())).toBe("agent")
    expect(changeSource()).toBe("programmatic")
  })
})
