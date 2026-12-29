import { afterEach, beforeAll, beforeEach, describe, expect, it, onTestFinished, vi } from "vitest"
import { Application, Controller } from "@hotwired/stimulus"
import * as Turbo from "@hotwired/turbo"
import PhemController from "../src/phem_controller.js"
import PhemConfirmController from "../src/phem_confirm_controller.js"
import { ASK_WAIT } from "../src/phem_pending_question.js"
import { createRequire } from "node:module"
import { readFileSync } from "node:fs"
import { answer, click, mount, nextDone, respond } from "./support.js"

// A redirect and a reload are Turbo visits: jsdom cannot load a page.
vi.mock("@hotwired/turbo", async (original) => ({ ...(await original()), visit: vi.fn() }))

let application

beforeAll(() => {
  application = Application.start()
  application.register("phem", PhemController)
})

beforeEach(() => {
  vi.stubGlobal("fetch", vi.fn())
  Turbo.visit.mockClear()
})

afterEach(() => {
  vi.unstubAllGlobals()
  document.body.innerHTML = ""
})

// The state and the signature that the controller of the root keeps in memory.
function pageState() {
  return application.getControllerForElementAndIdentifier(document.getElementById("phem-root"), "phem").state
}

function pageSignature() {
  return application.getControllerForElementAndIdentifier(document.getElementById("phem-root"), "phem").signature
}

describe("a preview of Turbo", () => {
  it("sends no event: the root of the page that renders after it does", async () => {
    document.documentElement.setAttribute("data-turbo-preview", "")
    onTestFinished(() => document.documentElement.removeAttribute("data-turbo-preview"))
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)

    click("button")
    await new Promise((resolve) => setTimeout(resolve, 10))

    expect(fetch).not.toHaveBeenCalled()
  })

  it("sends no event from a preload that the Back button restored as the page, and starts after a morph of the refresh", async () => {
    document.body.setAttribute("data-phem-preloaded", "")
    onTestFinished(() => document.body.removeAttribute("data-phem-preloaded"))
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)

    click("button")
    await new Promise((resolve) => setTimeout(resolve, 10))

    expect(fetch).not.toHaveBeenCalled()

    // The morph of the refresh keeps the root element, and removes the mark of the body.
    document.body.removeAttribute("data-phem-preloaded")
    document.dispatchEvent(new Event("turbo:load"))
    respond(`<button data-phem-on-click="c1.save">Saved</button>`)
    click("button")

    await vi.waitFor(() => expect(fetch.mock.calls.some(([, options]) => options?.headers?.["X-Phem-Event"])).toBe(true))
  })
})

describe("phem:prefetch", () => {
  it("loads the page of a mount link of a root that connects, as in a modal", async () => {
    await mount(`<a href="/prefetch-connect" data-phem-prefetch="mount">Cart</a>`)

    // After the wait of an event of an earlier test, if there is one.
    await vi.waitFor(() => expect(fetch.mock.calls.some(([url]) => new URL(url).pathname === "/prefetch-connect")).toBe(true), { timeout: 2000 })
    const [, options] = fetch.mock.calls.find(([url]) => new URL(url).pathname === "/prefetch-connect")
    expect(options.headers["X-Phem-Preload"]).toBe("1")
  })
})

describe("the state of the page", () => {
  const root = () => document.getElementById("phem-root")

  it("keeps the state in memory and removes it from the DOM", async () => {
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)

    expect(root().hasAttribute("data-phem-state-value")).toBe(false)
    expect(root().hasAttribute("data-phem-signature-value")).toBe(false)
    expect(pageState()).toBe("{}")
    expect(pageSignature()).toBe("s1")
  })

  it("sends the state of memory with an event, and does not write the new state to the DOM", async () => {
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)
    respond(`<button data-phem-on-click="c1.save">Saved</button>`, { phem0a: '{"n":1}' })
    const done = nextDone()
    click("button")
    await done

    expect(JSON.parse(fetch.mock.calls[0][1].body)).toMatchObject({ state: "{}", signature: "s1" })
    expect(pageState()).toBe('{\n"phem0a":{"n":1}\n}')
    expect(pageSignature()).toBe("s2")
    expect(root().hasAttribute("data-phem-state-value")).toBe(false)
    expect(root().hasAttribute("data-phem-signature-value")).toBe(false)
  })

  it("takes a new state of a morph of the root", async () => {
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)

    root().setAttribute("data-phem-state-value", '{"page":2}')
    await vi.waitFor(() => expect(root().hasAttribute("data-phem-state-value")).toBe(false))

    expect(pageState()).toBe('{"page":2}')
  })

  it("puts the state back for the snapshot of the Turbo cache", async () => {
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)

    document.dispatchEvent(new CustomEvent("turbo:before-cache"))
    // Turbo clones the page a task later.
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(root().getAttribute("data-phem-state-value")).toBe("{}")
    expect(root().getAttribute("data-phem-signature-value")).toBe("s1")
  })

  it("takes the new state of a morph that keeps the root after the snapshot", async () => {
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)

    // A visit of the same page with a morph: Turbo caches the page, then morphs the kept root.
    document.dispatchEvent(new CustomEvent("turbo:before-cache"))
    await new Promise((resolve) => setTimeout(resolve, 0))
    root().setAttribute("data-phem-state-value", '{"page":2}')
    root().setAttribute("data-phem-signature-value", "s-two")
    await vi.waitFor(() => expect(root().hasAttribute("data-phem-state-value")).toBe(false))
    expect(root().hasAttribute("data-phem-signature-value")).toBe(false)
    expect(pageState()).toBe('{"page":2}')

    respond(`<button data-phem-on-click="c1.save">Saved</button>`)
    const done = nextDone()
    click("button")
    await done

    expect(JSON.parse(fetch.mock.calls[0][1].body)).toMatchObject({ state: '{"page":2}', signature: "s-two" })
  })

  it("leaves the state in the DOM while the root is inactive", async () => {
    document.documentElement.setAttribute("data-turbo-preview", "")
    onTestFinished(() => document.documentElement.removeAttribute("data-turbo-preview"))
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)

    expect(root().getAttribute("data-phem-state-value")).toBe("{}")
    expect(root().getAttribute("data-phem-signature-value")).toBe("s1")
  })
})

describe("a visit that keeps a persistent layout", () => {
  const root = () => document.getElementById("phem-root")

  it("restarts the root as a new page on phem:layout-kept", async () => {
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)
    const connect = vi.spyOn(PhemController.prototype, "connect")
    onTestFinished(() => connect.mockRestore())

    // The morph of the visit kept the root element, with the state of the new page.
    root().setAttribute("data-phem-state-value", '{"page":2}')
    root().setAttribute("data-phem-signature-value", "s-two")
    document.dispatchEvent(new CustomEvent("phem:layout-kept"))
    expect(connect).toHaveBeenCalledOnce()

    // One listener after the restart: a second visit restarts it one time.
    document.dispatchEvent(new CustomEvent("phem:layout-kept"))
    expect(connect).toHaveBeenCalledTimes(2)

    respond(`<button data-phem-on-click="c1.save">Saved</button>`)
    const done = nextDone()
    click("button")
    await done

    expect(JSON.parse(fetch.mock.calls[0][1].body)).toMatchObject({ signature: "s-two" })
    expect(document.querySelector("button").textContent).toBe("Saved")
  })

  it("sends the events of a root in a modal route with the header of the modal", async () => {
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)
    const dialog = document.createElement("dialog")
    dialog.setAttribute("data-phem-modal-route", "")
    document.body.append(dialog)
    dialog.append(root())
    await new Promise((resolve) => setTimeout(resolve, 0))
    respond(`<button data-phem-on-click="c1.save">Saved</button>`)
    const done = nextDone()

    click("button")
    await done

    expect(fetch.mock.calls[0][1].headers).toMatchObject({ "X-Phem-Event": "1", "X-Phem-Modal": "1" })
  })

  it("sends the events of a root that is not in a modal route with no header of the modal", async () => {
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)
    respond(`<button data-phem-on-click="c1.save">Saved</button>`)
    const done = nextDone()

    click("button")
    await done

    expect(fetch.mock.calls[0][1].headers).not.toHaveProperty("X-Phem-Modal")
  })

  it("does not restart a root in a modal route", async () => {
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)
    const connect = vi.spyOn(PhemController.prototype, "connect")
    onTestFinished(() => connect.mockRestore())
    const wrapper = document.createElement("div")
    wrapper.setAttribute("data-phem-modal-route", "")
    // Stimulus disconnects and connects the moved root: the restart comes after.
    document.body.append(wrapper)
    wrapper.append(root())
    await new Promise((resolve) => setTimeout(resolve, 0))
    connect.mockClear()

    document.dispatchEvent(new CustomEvent("phem:layout-kept"))

    expect(connect).not.toHaveBeenCalled()
  })

  it("does not apply an answer of the page before the restart", async () => {
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)
    let release
    fetch.mockImplementationOnce(() => new Promise((resolve) => (release = () => resolve(new Response(JSON.stringify(answer(`<button data-phem-on-click="c1.save">Old page</button>`, { phem0a: '{"n":1}' })), { status: 200, headers: { "Content-Type": "application/json" } })))))
    click("button")
    await vi.waitFor(() => expect(release).toBeDefined())

    root().setAttribute("data-phem-state-value", '{"page":2}')
    root().setAttribute("data-phem-signature-value", "s-two")
    document.dispatchEvent(new CustomEvent("phem:layout-kept"))
    const done = nextDone()
    release()
    await done

    expect(pageState()).toBe('{"page":2}')
    expect(pageSignature()).toBe("s-two")
    expect(document.querySelector("button").textContent).toBe("Save")

    // The events of the new page still run.
    respond(`<button data-phem-on-click="c1.save">Saved</button>`)
    const next = nextDone()
    click("button")
    await next
    expect(document.querySelector("button").textContent).toBe("Saved")
  })

  it("does not run an event of the page before a restart that stops at a preview", async () => {
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)
    let release
    fetch.mockImplementationOnce(() => new Promise((resolve) => (release = () => resolve(new Response(JSON.stringify(answer(`<button data-phem-on-click="c1.save">Old page</button>`)), { status: 200, headers: { "Content-Type": "application/json" } })))))
    click("button")
    await vi.waitFor(() => expect(release).toBeDefined())
    // The second click waits in the queue for the first one.
    click("button")

    // The restart stops at the preview: the root starts with the page that renders after it.
    document.documentElement.setAttribute("data-turbo-preview", "")
    onTestFinished(() => document.documentElement.removeAttribute("data-turbo-preview"))
    root().setAttribute("data-phem-signature-value", "s-two")
    document.dispatchEvent(new CustomEvent("phem:layout-kept"))
    const done = nextDone()
    release()
    await done
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(fetch).toHaveBeenCalledOnce()
    expect(document.querySelector("button").textContent).toBe("Save")
  })

  it("does not try an event of the page before the restart again, and shows no error", async () => {
    const error = vi.spyOn(console, "error").mockImplementation(() => {})
    // The restart comes with the warning of the next try, before its wait starts.
    vi.spyOn(console, "warn").mockImplementation((message) => {
      if (!String(message).includes("new try")) return

      root().setAttribute("data-phem-signature-value", "s-two")
      document.dispatchEvent(new CustomEvent("phem:layout-kept"))
    })
    onTestFinished(() => vi.restoreAllMocks())
    await mount(`<button data-phem-on-click="c1.save">Save</button>`, 'data-phem-retry-delay-value="0"')
    fetch.mockImplementationOnce(() => Promise.reject(new TypeError("offline")))
    const done = nextDone()
    click("button")
    await done

    expect(fetch).toHaveBeenCalledOnce()
    expect(error).not.toHaveBeenCalled()
    expect(document.querySelector(".phem-error, [data-phem-error]")).toBeNull()
  })

  it("does not run an event of the page before the restart that waited in the queue", async () => {
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)
    let release
    fetch.mockImplementationOnce(() => new Promise((resolve) => (release = () => resolve(new Response(JSON.stringify(answer(`<button data-phem-on-click="c1.save">Old page</button>`)), { status: 200, headers: { "Content-Type": "application/json" } })))))
    click("button")
    await vi.waitFor(() => expect(release).toBeDefined())
    // The second click waits in the queue for the first one.
    click("button")

    root().setAttribute("data-phem-signature-value", "s-two")
    document.dispatchEvent(new CustomEvent("phem:layout-kept"))
    const done = nextDone()
    release()
    await done
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(fetch).toHaveBeenCalledOnce()
  })

  describe("with an event of the page before the restart that still runs", () => {
    // The requests in their order: `ends[0]()` answers the first one with an error.
    let ends

    beforeEach(() => {
      ends = []
      fetch.mockImplementation(() => new Promise((resolve) => ends.push(() => resolve(new Response("Error", { status: 500 })))))
      vi.spyOn(console, "error").mockImplementation(() => {})
      const quiet = (e) => e.preventDefault()
      window.addEventListener("phem:error", quiet)
      onTestFinished(async () => {
        // A root with an event that runs holds the pushed toasts of the other roots.
        document.body.innerHTML = ""
        for (const end of ends) end()
        await wait()
        window.removeEventListener("phem:error", quiet)
        vi.restoreAllMocks()
      })
    })

    const busy = () => [...document.querySelectorAll("[aria-busy], .phem-loading")].map((el) => el.id)
    const wait = () => new Promise((resolve) => setTimeout(resolve, 10))
    const visit = () => document.dispatchEvent(new CustomEvent("phem:layout-kept"))

    it("keeps the loading state of the boundaries until the end of their new load", async () => {
      await mount(`
        <phem-suspense id="sales" data-phem-c="b1" data-phem-load="b1.load"><p>Loading…</p></phem-suspense>
        <phem-suspense id="orders" data-phem-c="b2" data-phem-load="b2.load"><p>Loading…</p></phem-suspense>`)
      await vi.waitFor(() => expect(busy()).toEqual(["sales", "orders"]))
      visit()
      await vi.waitFor(() => expect(ends).toHaveLength(2))
      await vi.waitFor(() => expect(busy()).toEqual(["sales", "orders"]))

      // The end of the load of the page before does not change the boundaries.
      ends[0]()
      await wait()
      expect(busy()).toEqual(["sales", "orders"])

      // The new load fails, and then the load of each boundary alone.
      ends[1]()
      await vi.waitFor(() => expect(ends).toHaveLength(4))
      ends[2]()
      ends[3]()
      await vi.waitFor(() => expect(busy()).toEqual([]))
    })

    it("ends the loading state of the event", async () => {
      await mount(`<button id="save" data-phem-on-click="c1.save">Save</button><p id="wait" data-phem-loading="c1.save" hidden>Saving…</p>`)
      click("#save")
      await vi.waitFor(() => expect(document.getElementById("wait").hidden).toBe(false))
      visit()

      expect(busy()).toEqual([])
      expect(document.getElementById("wait").hidden).toBe(true)
    })

    it("does not show the loading state after the visit", async () => {
      await mount(`<button id="save" data-phem-on-click="c1.save">Save</button>`)
      document.getElementById("phem-root").setAttribute("data-phem-loading-delay-value", "200")
      await wait()
      click("#save")
      await vi.waitFor(() => expect(ends).toHaveLength(1))
      expect(busy()).toEqual([])
      visit()
      await new Promise((resolve) => setTimeout(resolve, 250))

      expect(busy()).toEqual([])
    })

    it("unlocks a phem:lock element and the controls of a form", async () => {
      await mount(`
        <button id="save" data-phem-on-click="c1.save" data-phem-lock>Save</button>
        <form data-phem-on-submit="c1.send"><input id="name" name="name"><select id="size" name="size"></select><button id="send">Send</button></form>`)
      click("#save")
      click("#send")
      const locked = () => [document.getElementById("save").getAttribute("aria-disabled"), document.getElementById("name").readOnly, document.getElementById("size").disabled, document.getElementById("send").getAttribute("aria-disabled")]
      expect(locked()).toEqual(["true", true, true, "true"])
      visit()

      expect(locked()).toEqual([null, false, false, null])
    })
  })

  it("ends the loading states and the locks of a page that the Turbo cache restores", async () => {
    await mount(`
      <button id="save" data-phem-on-click="c1.save" data-phem-lock>Save</button>
      <button id="cancel" data-phem-cancel="c1.save" data-phem-loading="c1.save" hidden>Stop</button>
      <button id="static" aria-disabled="true" aria-busy="true">Closed</button>
      <form data-phem-on-submit="c1.send"><input id="name" name="name"><input id="fixed" name="fixed" readonly><select id="size" name="size"></select><button id="send">Send</button></form>`)
    let end
    fetch.mockImplementation(() => new Promise((resolve) => (end = () => resolve(new Response("{}", { status: 429 })))))
    vi.spyOn(console, "warn").mockImplementation(() => {})
    onTestFinished(() => vi.restoreAllMocks())
    const get = (id) => document.getElementById(id)
    const marks = () => [get("save").getAttribute("aria-disabled"), get("save").hasAttribute("aria-busy"), get("cancel").hidden, get("name").readOnly, get("size").disabled, get("send").getAttribute("aria-disabled")]
    click("#save")
    click("#send")
    await vi.waitFor(() => expect(marks()).toEqual(["true", true, false, true, true, "true"]))
    get("cancel").focus()

    // Turbo clones the page in a timer after this event. The page itself does not change.
    let snapshot
    document.dispatchEvent(new CustomEvent("turbo:before-cache"))
    setTimeout(() => (snapshot = document.body.innerHTML))
    await vi.waitFor(() => expect(snapshot).toBeDefined())
    expect(marks()).toEqual(["true", true, false, true, true, "true"])
    expect(document.activeElement).toBe(get("cancel"))
    await vi.waitFor(() => expect(document.querySelector("[data-phem-cached-lock]")).toBeNull())

    document.body.innerHTML = snapshot
    await new Promise((resolve) => setTimeout(resolve, 0))
    expect(marks()).toEqual([null, false, true, false, false, null])
    expect(document.querySelector("[data-phem-cached-lock]")).toBeNull()

    // The attributes of the server render stay.
    expect(get("static").getAttribute("aria-disabled")).toBe("true")
    expect(get("static").getAttribute("aria-busy")).toBe("true")
    expect(get("fixed").readOnly).toBe(true)
    end()
    await new Promise((resolve) => setTimeout(resolve, 0))
  })

  it("sends the layout values with an event, and puts the values that the answer signed again on their elements", async () => {
    const layout = (value) => `<div data-phem-persist="App\\L" data-phem-persist-state='${value}'><button data-phem-on-click="c1.save">Save</button></div>`
    await mount(layout('{"a":1}|100.old'))
    const before = document.querySelector("[data-phem-persist]").getAttribute("data-phem-persist-state")

    respond(layout('{"a":1}|100.old'), {}, { persist: { "App\\L": '{"a":1}|200.new' } })
    const done = nextDone()
    click("button")
    await done

    expect(fetch.mock.calls[0][1].headers["X-Phem-Persist"]).toBe(`${encodeURIComponent("App\\L")}=${encodeURIComponent(before)}`)
    expect(document.querySelector("[data-phem-persist]").getAttribute("data-phem-persist-state")).toBe('{"a":1}|200.new')

    // A state that the morph changed keeps its value: the renewed one is of the state before.
    respond(layout('{"a":2}|300.morph'), {}, { persist: { "App\\L": '{"a":1}|300.new' } })
    const next = nextDone()
    click("button")
    await next

    expect(document.querySelector("[data-phem-persist]").getAttribute("data-phem-persist-state")).toBe('{"a":2}|300.morph')
  })
})

describe("data-phem-client", () => {
  it("keeps the attributes in the list, and morphs the others", async () => {
    await mount(`<p id="menu" data-phem-client="hidden aria-expanded" hidden aria-expanded="false" title="old">Menu</p><button data-phem-on-click="c1.star">Star</button>`)
    const menu = document.getElementById("menu")
    menu.hidden = false
    menu.setAttribute("aria-expanded", "true")
    respond(`<p id="menu" data-phem-client="hidden aria-expanded" hidden aria-expanded="false" title="new">Menu</p><button data-phem-on-click="c1.star">Unstar</button>`)
    const done = nextDone()
    click("button")
    await done

    expect(document.getElementById("menu")).toBe(menu)
    expect(menu.hidden).toBe(false)
    expect(menu.getAttribute("aria-expanded")).toBe("true")
    expect(menu.title).toBe("new")
    expect(document.querySelector("button").textContent).toBe("Unstar")
  })

  it("does not keep an attribute that is not in the list", async () => {
    await mount(`<p id="menu" data-phem-client="aria-expanded" hidden>Menu</p><button data-phem-on-click="c1.star">Star</button>`)
    document.getElementById("menu").hidden = false
    respond(`<p id="menu" data-phem-client="aria-expanded" hidden>Menu</p><button data-phem-on-click="c1.star">Star</button>`)
    const done = nextDone()
    click("button")
    await done

    expect(document.getElementById("menu").hidden).toBe(true)
  })
})

describe("the state", () => {
  // The same vector as in the tests of Phem\State\StateJson (tests/Runtime/StateJsonTest.php): the
  // server makes the same text from the same state and changes. A value has an escaped line break
  // after a comma and escaped quotes: they are not the end of an entry.
  const vector = JSON.parse(String.raw`{"before":"{\n\"_path\":{\"id\":\"3\"},\n\"_tree\":\"AAAAAAAA0\",\n\"phem0a\":{\"text\":\"a,\\nb \\\"c\\\" é/\"},\n\"phem0b\":{\"n\":1.0}\n}","changes":{"phem0a":null,"phem0b":"{\"n\":2.5}","phem0c":"[]","_tree":"\"BBBBBBBB0,CCCCCCCC1\""},"after":"{\n\"_path\":{\"id\":\"3\"},\n\"_tree\":\"BBBBBBBB0,CCCCCCCC1\",\n\"phem0b\":{\"n\":2.5},\n\"phem0c\":[]\n}"}`)

  // The same vector as in the tests of Phem\State\StateJson: a patch of the `_tree` entry (see
  // Phem\State\TextPatch), with a splice for each run of other parts.
  const patchVector = JSON.parse(String.raw`{"before":"{\n\"_tree\":\"AAAAAAAA0,BBBBBBBBbbbbbbbb1,CCCCCCCCcccccccc2,DDDDDDDDdddddddd1,EEEEEEEEeeeeeeee1\",\n\"phem0a\":{\"n\":1}\n}","changes":{"_tree":[[1,1,"BBBBBBBBxxxxxxxx1"],[4,1,"EEEEEEEEyyyyyyyy1\""]],"phem0a":"{\"n\":2}"},"after":"{\n\"_tree\":\"AAAAAAAA0,BBBBBBBBxxxxxxxx1,CCCCCCCCcccccccc2,DDDDDDDDdddddddd1,EEEEEEEEyyyyyyyy1\",\n\"phem0a\":{\"n\":2}\n}"}`)

  const root = () => document.getElementById("phem-root")

  it("applies the patch of an entry, as the server does", async () => {
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)
    root().setAttribute("data-phem-state-value", patchVector.before)
    respond(`<button data-phem-on-click="c1.save">Save</button>`, patchVector.changes)
    const done = nextDone()
    click("button")
    await done

    expect(pageState()).toBe(patchVector.after)
  })

  it("applies a patch with more new parts than a call can have arguments", async () => {
    // A large #[State] list: one splice puts 300000 new parts in it. The event sends only the
    // signature of the state, as for a large state of a page.
    const count = 300000
    await mount(`<button data-phem-on-click="c1.save">Save</button>`, `data-phem-state-inline-value="4096"`)
    root().setAttribute("data-phem-state-value", `{\n"phem0a":[${Array(count + 2).fill("0").join(",")}]\n}`)
    respond(`<button data-phem-on-click="c1.save">Save</button>`, { phem0a: [[1, count, ...Array(count).fill("1")]] })
    const done = nextDone()
    click("button")
    await done

    expect(pageState()).toBe(`{\n"phem0a":[0,${Array(count).fill("1").join(",")},0]\n}`)
  })

  it("sets the changes of the response in the state, as the server does", async () => {
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)
    root().setAttribute("data-phem-state-value", vector.before)
    respond(`<button data-phem-on-click="c1.save">Save</button>`, vector.changes)
    const done = nextDone()
    click("button")
    await done

    expect(pageState()).toBe(vector.after)
    expect(pageSignature()).toBe("s2")
  })

  it("starts with no entries for a state with another form", async () => {
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)
    root().setAttribute("data-phem-state-value", '{"phem0a":{"n":1}}')
    const all = { _path: '{"id":"3"}', _tree: '"BBBBBBBB0,CCCCCCCC1"', phem0b: '{"n":2.5}', phem0c: "[]" }
    respond(`<button data-phem-on-click="c1.save">Save</button>`, all)
    const done = nextDone()
    click("button")
    await done

    expect(pageState()).toBe(vector.after)
  })

  it("sends the new state when the server does not have it", async () => {
    await mount(`<button data-phem-on-click="c1.save">Save</button>`, `data-phem-state-inline-value="0"`)
    root().setAttribute("data-phem-state-value", vector.before)
    respond(`<button data-phem-on-click="c1.save">Save</button>`, vector.changes)
    let done = nextDone()
    click("button")
    await done

    fetch.mockResolvedValueOnce(new Response(JSON.stringify({ state: "required" }), { status: 409 }))
    respond(`<button data-phem-on-click="c1.save">Save</button>`)
    done = nextDone()
    click("button")
    await done

    expect(fetch).toHaveBeenCalledTimes(3)
    expect(JSON.parse(fetch.mock.calls[1][1].body)).not.toHaveProperty("state")
    const body = JSON.parse(fetch.mock.calls[2][1].body)
    expect(body.state).toBe(vector.after)
    expect(body.signature).toBe("s2")
  })

  it("sends a state shorter than the inline size with the event", async () => {
    await mount(`<button data-phem-on-click="c1.save">Save</button>`, `data-phem-state-inline-value="${vector.before.length + 1}"`)
    root().setAttribute("data-phem-state-value", vector.before)
    respond(`<button data-phem-on-click="c1.save">Save</button>`, vector.changes)
    const done = nextDone()
    click("button")
    await done

    expect(fetch).toHaveBeenCalledTimes(1)
    expect(JSON.parse(fetch.mock.calls[0][1].body)).toMatchObject({ state: vector.before, signature: "s1" })
  })

  it("sends only the signature of a state with the inline size or more", async () => {
    await mount(`<button data-phem-on-click="c1.save">Save</button>`, `data-phem-state-inline-value="${vector.before.length}"`)
    root().setAttribute("data-phem-state-value", vector.before)
    respond(`<button data-phem-on-click="c1.save">Save</button>`, vector.changes)
    const done = nextDone()
    click("button")
    await done

    expect(JSON.parse(fetch.mock.calls[0][1].body)).not.toHaveProperty("state")
  })

  it("always sends the state when the server has no cache", async () => {
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)
    root().setAttribute("data-phem-state-value", vector.before)
    respond(`<button data-phem-on-click="c1.save">Save</button>`, vector.changes)
    const done = nextDone()
    click("button")
    await done

    expect(JSON.parse(fetch.mock.calls[0][1].body).state).toBe(vector.before)
  })
})

describe("data-phem-ignore", () => {
  it("keeps the element, its attributes and its content", async () => {
    await mount(`<div id="chart" data-phem-ignore>1</div><button data-phem-on-click="c1.add">Add</button>`)
    const chart = document.getElementById("chart")
    chart.innerHTML = "<canvas></canvas>"
    chart.className = "ready"
    respond(`<div id="chart" data-phem-ignore>2</div><button data-phem-on-click="c1.add">Add</button><p id="added">Added</p>`)
    const done = nextDone()
    click("button")
    await done

    expect(document.getElementById("chart")).toBe(chart)
    expect(chart.outerHTML).toBe('<div id="chart" data-phem-ignore="" class="ready"><canvas></canvas></div>')
    expect(document.getElementById("added")).not.toBeNull()
  })

  it("removes the element when the server render does not have it", async () => {
    await mount(`<div id="chart" data-phem-ignore>1</div><button data-phem-on-click="c1.remove">Remove</button>`)
    respond(`<button data-phem-on-click="c1.remove">Remove</button>`)
    const done = nextDone()
    click("button")
    await done

    expect(document.getElementById("chart")).toBeNull()
  })
})

describe("data-phem-feed", () => {
  const item = (id, text) => `<li id="f1-messages-${id}" data-phem-item="t${id}.mac"><span>${text}</span><button data-phem-on-click="c1.remove~${id}">Delete</button></li>`
  const feed = (items, attrs = "") => `<ul id="f1-messages" data-phem-feed ${attrs}>${items}</ul>`

  it("keeps the items in the morph of the same feed, and changes its attributes", async () => {
    await mount(`${feed(item(1, "Hi") + item(2, "Yo"))}<button id="send" data-phem-on-click="c1.send">Send</button>`)
    const first = document.getElementById("f1-messages-1")
    respond(`${feed("", 'class="busy"')}<button id="send" data-phem-on-click="c1.send">Send</button><p id="sent">Sent</p>`)
    const done = nextDone()
    click("#send")
    await done

    expect(document.getElementById("f1-messages-1")).toBe(first)
    expect([...document.querySelectorAll("#f1-messages > li")].map((li) => li.id)).toEqual(["f1-messages-1", "f1-messages-2"])
    expect(document.getElementById("f1-messages").className).toBe("busy")
    expect(document.getElementById("sent")).not.toBeNull()
  })

  it("replaces the items of a feed with another id", async () => {
    await mount(`${feed(item(1, "Hi"))}<button id="switch" data-phem-on-click="c1.switch">Switch</button>`)
    respond(`<ul id="f2-messages" data-phem-feed><li id="f2-messages-7" data-phem-item="t7.mac">New</li></ul><button id="switch" data-phem-on-click="c1.switch">Switch</button>`)
    const done = nextDone()
    click("#switch")
    await done

    expect(document.getElementById("f1-messages-1")).toBeNull()
    expect(document.getElementById("f2-messages-7")).not.toBeNull()
  })

  it("sends the item of the element of the event", async () => {
    await mount(feed(item(1, "Hi") + item(2, "Yo")))
    respond(feed(""), {}, { streams: '<turbo-stream action="remove" target="f1-messages-2"></turbo-stream>' })
    const done = nextDone()
    click("#f1-messages-2 button")
    await done

    const body = JSON.parse(fetch.mock.calls[0][1].body)
    expect(body.item).toEqual({ feed: "f1-messages", token: "t2.mac" })
    expect(body.event).not.toHaveProperty("item")
    expect(document.getElementById("f1-messages-2")).toBeNull()
    expect(document.getElementById("f1-messages-1")).not.toBeNull()
  })

  it("sends no item for an element outside a feed", async () => {
    await mount(`${feed(item(1, "Hi"))}<button id="send" data-phem-on-click="c1.send">Send</button>`)
    respond(feed(""))
    const done = nextDone()
    click("#send")
    await done

    expect(JSON.parse(fetch.mock.calls[0][1].body)).not.toHaveProperty("item")
  })

  it("applies the feed streams after the morph: a prepend of many items keeps their order", async () => {
    await mount(`${feed(item(3, "C"))}<button id="older" data-phem-on-click="c1.older">Older</button>`)
    const streams = answer(`${feed("")}<button id="older" data-phem-on-click="c1.older">Older</button>`).streams
      + `<turbo-stream action="prepend" target="f1-messages"><template>${item(1, "A")}${item(2, "B")}</template></turbo-stream>`
      + `<turbo-stream action="replace" method="morph" target="f1-messages-3"><template>${item(3, "C!")}</template></turbo-stream>`
    respond("", {}, { streams })
    const done = nextDone()
    click("#older")
    await done

    expect([...document.querySelectorAll("#f1-messages > li span")].map((s) => s.textContent)).toEqual(["A", "B", "C!"])
  })
})

describe("the components with the fiber id on their root element", () => {
  const row = (id, text, cls = "") => `<tr data-phem-c="${id}" class="${cls}"><td>${text}</td></tr>`
  const table = (rows) => `<table><tbody>${rows}</tbody></table><button data-phem-on-click="c1.change">Change</button>`

  async function event(streams) {
    fetch.mockResolvedValueOnce(new Response(JSON.stringify({ streams, changes: {}, signature: "s2" }), { status: 200, headers: { "Content-Type": "application/json" } }))
    const done = nextDone()
    click("button")
    await done
  }

  it("keeps the element of a component that the server did not render again, also in a table", async () => {
    await mount(table(row("r1", "One") + row("r2", "Two")))
    const [one, two] = document.querySelectorAll("tr")
    one.hidden = true
    one.querySelector("td").textContent = "Changed by JS"

    // The page renders again, with a placeholder for "r1" and a new "r3" before "r2".
    respond(table('<template data-phem-keep="r1"></template>' + row("r3", "Three") + row("r2", "Two 2")))
    const done = nextDone()
    click("button")
    await done

    const rows = [...document.querySelectorAll("tbody > tr")]
    expect(rows.map((tr) => tr.getAttribute("data-phem-c"))).toEqual(["r1", "r3", "r2"])
    expect(rows[0]).toBe(one)
    expect(one.hidden).toBe(true)
    expect(one.textContent).toBe("Changed by JS")
    expect(rows[2]).toBe(two)
    expect(two.textContent).toBe("Two 2")
    expect(document.querySelector("template")).toBeNull()
    expect(document.querySelector('[id^="phem-key:"]')).toBeNull()
  })

  it("keeps the elements of a run of components from the shape of the state before the event", async () => {
    // The page `p` with the rows 1 to 4: the shape has their ids (phem00000000000N) in base64url.
    const id = (n) => `phem00000000000${n}`
    await mount(table([1, 2, 3, 4].map((n) => row(id(n), `Row ${n}`)).join("")))
    const tree = "AAAAAAAA0,AAAAAAAB1,AAAAAAAC1,AAAAAAAD1,AAAAAAAE2,AAAAAAAF1"
    document.getElementById("phem-root").setAttribute("data-phem-state-value", `{\n"_tree":"${tree}"\n}`)
    const before = [...document.querySelectorAll("tbody > tr")]
    before[1].hidden = true

    // Row 4 renders again, and the rows 1 to 3 are one run. The new state does not have them any
    // more: the run is in the state before the event.
    respond(table(`<template data-phem-keep="${id(1)}..${id(3)}"></template>` + row(id(4), "Row 4 changed")), { _tree: '"AAAAAAAA0"' })
    const done = nextDone()
    click("button")
    await done

    const rows = [...document.querySelectorAll("tbody > tr")]
    expect(rows.map((tr) => tr.getAttribute("data-phem-c"))).toEqual([id(1), id(2), id(3), id(4)])
    expect(rows.slice(0, 3)).toEqual(before.slice(0, 3))
    expect(rows[1].hidden).toBe(true)
    expect(rows[3].textContent).toBe("Row 4 changed")
    expect(document.querySelector("template")).toBeNull()
  })

  it("finds the elements of all the kept components with one search of the page", async () => {
    const ids = Array.from({ length: 50 }, (_, i) => `r${i + 1}`)
    await mount(table(ids.map((id) => row(id, id)).join("")))
    const before = [...document.querySelectorAll("tbody > tr")]

    respond(table(ids.map((id) => `<template data-phem-keep="${id}"></template>`).join("") + row("r51", "New")))
    const root = document.getElementById("phem-root")
    const search = vi.spyOn(root, "querySelector")
    const done = nextDone()
    click("button")
    await done

    const rows = [...document.querySelectorAll("tbody > tr")]
    expect(rows).toHaveLength(51)
    expect(before.every((tr, i) => tr === rows[i])).toBe(true)
    expect(search.mock.calls.filter(([selector]) => /data-phem-c="r\d+"/.test(selector))).toEqual([])
  })

  it("sends the components of the state that have no element in the page", async () => {
    const id = (n) => `phem00000000000${n}`
    // The document `0` has no hash. In it: the menu 1 of the layout, and the page 2 with the row 3, and
    // the panel 4 that is not in the page, with the component 5. The row 6 is a consumer of a
    // context, and the row 7 is missing alone.
    await mount(table(row(id(3), "Row 3") + row(id(6), "Row 6")))
    const layout = document.createElement("nav")
    layout.setAttribute("data-phem-c", id(1))
    document.body.prepend(layout)
    document.querySelector("table").setAttribute("data-phem-c", id(2))
    const code = (n) => `AAAAAAA${"ABCDEFGH"[n]}`
    const tree = [`${code(0)}0`, ...[[1, "1"], [2, "1"], [3, "2"], [4, "2"], [5, "3"], [6, "2c"], [7, "2c"]].map(([n, end]) => `${code(n)}hhhhhhhh${end}`)]
    document.getElementById("phem-root").setAttribute("data-phem-state-value", `{\n"_tree":"${tree.join(",")}"\n}`)

    respond("")
    const done = nextDone()
    click("button")
    await done
    layout.remove()

    expect(JSON.parse(fetch.mock.calls[0][1].body).missing).toEqual([id(4), id(7)])
  })

  it("sends no list of missing components when the page has all of them", async () => {
    await mount(table(row("phem000000000001", "Row 1")))
    document.getElementById("phem-root").setAttribute("data-phem-state-value", '{\n"_tree":"AAAAAAAA0,AAAAAAABhhhhhhhh1"\n}')
    respond("")
    const done = nextDone()
    click("button")
    await done

    expect(JSON.parse(fetch.mock.calls[0][1].body)).not.toHaveProperty("missing")
  })

  it("loads the page again when the state does not have a run of components", async () => {
    const error = vi.spyOn(console, "error").mockImplementation(() => {})
    const reload = vi.spyOn(PhemController.prototype, "reload").mockImplementation(() => {})
    await mount(table(row("phem000000000001", "Row 1") + row("phem000000000002", "Row 2")))
    respond(table('<template data-phem-keep="phem000000000001..phem000000000002"></template>'))
    const done = nextDone()
    click("button")
    await done

    expect(error).toHaveBeenCalledWith(expect.stringContaining("does not have a run of components"))
    expect(reload).toHaveBeenCalledOnce()
    expect(document.querySelectorAll("tbody > tr")).toHaveLength(2)
    reload.mockRestore()
  })

  it("morphs the attributes of the root element of a component", async () => {
    await mount(table(row("r1", "One", "off")))
    const tr = document.querySelector("tr")

    await event('<turbo-stream action="replace" method="morph" targets="[data-phem-c=r1]"><template><tr data-phem-c="r1" class="on"><td>One</td></tr></template></turbo-stream>')

    expect(document.querySelector("tr")).toBe(tr)
    expect(tr.className).toBe("on")
    expect(tr.hasAttribute("id")).toBe(false)
  })

  it("dispatches phem:done on the root element of the component when the morph removed the element", async () => {
    await mount(`<div data-phem-c="p1"><button data-phem-on-click="p1.go">Go</button></div>`)
    respond(`<div data-phem-c="p1"><p>Gone</p></div>`)
    const done = nextDone()
    click("button")
    const event = await done

    expect(event.target.localName).toBe("div")
    expect(event.target.getAttribute("data-phem-c")).toBe("p1")
  })
})

describe("the morph of a list", () => {
  const rows = (keys) => `<ul>${keys.map((k) => `<li data-phem-key="${k}" data-phem-client="hidden">Row ${k}</li>`).join("")}</ul><button data-phem-on-click="c1.change">Change</button>`

  async function morph(from, to) {
    await mount(rows(from))
    const before = Object.fromEntries([...document.querySelectorAll("li")].map((li) => [li.dataset.phemKey, li]))
    before[from.at(-1)].hidden = true
    respond(rows(to))
    const done = nextDone()
    click("button")
    await done

    return before
  }

  it("keeps the element of an item when an item before it goes away", async () => {
    const before = await morph(["1", "2"], ["2"])
    const [row] = document.querySelectorAll("li")

    expect(row).toBe(before["2"])
    expect(row.hidden).toBe(true)
    expect(row.textContent).toBe("Row 2")
  })

  it("keeps the element of an item when an item comes before it", async () => {
    const before = await morph(["1"], ["0", "1"])
    const [added, row] = document.querySelectorAll("li")

    expect(row).toBe(before["1"])
    expect(row.hidden).toBe(true)
    expect(added.hidden).toBe(false)
    expect(added.textContent).toBe("Row 0")
  })

  it("removes the ids of the keys after the morph", async () => {
    await morph(["1", "2"], ["0", "2", "3"])

    expect(document.querySelectorAll("[id^='phem-key:']")).toHaveLength(0)
    expect([...document.querySelectorAll("li")].map((li) => li.hasAttribute("id"))).toEqual([false, false, false])
  })

  it("keeps an id of the server render", async () => {
    await mount(`<ul><li id="row-1" data-phem-key="1">Row 1</li></ul><button data-phem-on-click="c1.change">Change</button>`)
    respond(`<ul><li id="row-1" data-phem-key="1">Row 1</li><li id="row-2" data-phem-key="2">Row 2</li></ul><button data-phem-on-click="c1.change">Change</button>`)
    const done = nextDone()
    click("button")
    await done

    expect([...document.querySelectorAll("li")].map((li) => li.id)).toEqual(["row-1", "row-2"])
  })

  it("morphs two lists with the same keys by position", async () => {
    const lists = (a, b) => `<ul>${a.map((k) => `<li data-phem-key="${k}">A${k}</li>`).join("")}</ul><ul>${b.map((k) => `<li data-phem-key="${k}">B${k}</li>`).join("")}</ul><button data-phem-on-click="c1.change">Change</button>`
    await mount(lists(["1", "2"], ["1", "2"]))
    respond(lists(["2"], ["1", "2", "3"]))
    const done = nextDone()
    click("button")
    await done

    expect([...document.querySelectorAll("ul")].map((ul) => ul.textContent)).toEqual(["A2", "B1B2B3"])
  })
})

describe("a bound hidden input", () => {
  it("compares with the server value of data-phem-value, and gets it back on a reset", async () => {
    const markup = (value) => `<input type="hidden" data-phem-bind="c1.size" value="${value}" data-phem-value="${value}"><button data-phem-on-click="c1.save">Save</button>`
    await mount(markup("s"))
    const input = document.querySelector("input")
    input.value = "l"

    // A change with no event: the field is dirty. The server does not take the value: its render
    // keeps "s", and the field gets it back.
    respond(markup("s"))
    const done = nextDone()
    click("button")
    await done
    expect(JSON.parse(fetch.mock.calls[0][1].body).bound).toEqual({ "c1.size": "l" })
    expect(input.value).toBe("s")

    respond(markup("s"))
    const again = nextDone()
    click("button")
    await again
    expect(JSON.parse(fetch.mock.calls[1][1].body).bound ?? {}).toEqual({})
  })

  it("sends the value that a script gave it, until the morph gives it the value of the server", async () => {
    await mount(`<input type="hidden" data-phem-bind="c1.size" value="s"><button data-phem-on-click="c1.save">Save</button>`)
    const input = document.querySelector("input")
    input.value = "l"
    input.dispatchEvent(new Event("change", { bubbles: true }))

    respond(`<input type="hidden" data-phem-bind="c1.size" value="l"><button data-phem-on-click="c1.save">Save</button>`)
    let done = nextDone()
    click("button")
    await done
    expect(JSON.parse(fetch.mock.calls[0][1].body).bound).toEqual({ "c1.size": "l" })

    respond(`<input type="hidden" data-phem-bind="c1.size" value="l"><button data-phem-on-click="c1.save">Save</button>`)
    done = nextDone()
    click("button")
    await done
    expect(JSON.parse(fetch.mock.calls[1][1].body).bound ?? {}).toEqual({})
  })
})

describe("the morph of the bound fields", () => {
  // Two labels with a FieldError component each. The fiber id of a component comes from its index:
  // when the error of the name goes away, the error of the phone gets the fiber id of the error of
  // the name (phemE0).
  const form = (nameError, phoneError, phone = "") => `<form>
      <label><span>Name</span><input data-phem-bind="c1.name" value="Ada">${nameError ? '<p data-phem-c="phemE0">Name error</p>' : ""}</label>
      <label><span>Phone</span><span class="wrapper"><span>+53</span><input data-phem-bind="c1.phone" value="${phone}"></span>${phoneError ? `<p data-phem-c="${nameError ? "phemE1" : "phemE0"}">Phone error</p>` : "<span>Hint</span>"}</label>
    </form><button data-phem-on-click="c1.check">Check</button>`

  // The answer of the server comes when the test resolves it.
  function respondLater(markup) {
    let resolve
    fetch.mockImplementationOnce(() => new Promise((r) => (resolve = r)))
    return () => resolve(new Response(JSON.stringify({ streams: `<turbo-stream action="replace" method="morph" targets="[data-phem-c=c1]"><template><phem-c data-phem-c="c1">${markup}</phem-c></template></turbo-stream>`, changes: {}, signature: "s2" }), { status: 200, headers: { "Content-Type": "application/json" } }))
  }

  it("keeps the focused field and its value when a component before it goes away", async () => {
    await mount(form(true, true))
    const phone = document.querySelector('[data-phem-bind="c1.phone"]')
    const labels = [...document.querySelectorAll("label")]
    phone.focus()

    const answer = respondLater(form(false, true))
    const done = nextDone()
    click("button")
    await vi.waitFor(() => expect(fetch).toHaveBeenCalled())
    // The user types while the request runs.
    phone.focus()
    phone.value = "555"
    answer()
    await done

    expect(document.querySelector('[data-phem-bind="c1.phone"]')).toBe(phone)
    expect([...document.querySelectorAll("label")]).toEqual(labels)
    expect(document.activeElement).toBe(phone)
    expect(phone.value).toBe("555")
    expect([...document.querySelectorAll("p")].map((p) => p.textContent)).toEqual(["Phone error"])
    expect(document.querySelector('[id^="phem-key:"]')).toBeNull()
  })

  it("keeps the focused field when the user submits the form while a live event runs", async () => {
    const live = (markup) => markup.replace("<form>", '<form data-phem-on-submit="c1.save">').replaceAll("<input ", '<input data-phem-live data-phem-debounce="blur" ')
    await mount(live(form(true, true)))
    const root = document.getElementById("phem-root")
    root.setAttribute("data-action", `${root.getAttribute("data-action")} input->phem#dispatch keydown->phem#dispatch`)
    await new Promise((resolve) => setTimeout(resolve, 0))
    const name = document.querySelector('[data-phem-bind="c1.name"]')
    const phone = document.querySelector('[data-phem-bind="c1.phone"]')

    // The blur of the name sends its live event. The user types a phone and submits the form
    // before its answer comes.
    const answer = respondLater(live(form(false, true)))
    name.focus()
    name.value = "Grace"
    name.dispatchEvent(new Event("input", { bubbles: true }))
    phone.focus()
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(1))
    phone.value = "555"
    respond(live(form(false, true, "555")))
    document.querySelector("form").requestSubmit()
    const done = nextDone()
    answer()
    await done
    await nextDone()

    expect(fetch).toHaveBeenCalledTimes(2)
    expect(fetch.mock.calls[1][1].body).toContain("555")
    expect(document.querySelector('[data-phem-bind="c1.phone"]')).toBe(phone)
    expect(document.activeElement).toBe(phone)
    expect(phone.value).toBe("555")
  })

  // The fields with more than one element: the morph sets them in steps.
  const letters = ["a", "b", "c", "d"]
  const options = (values, chosen) => values.map((value) => `<option value="${value}"${chosen.includes(value) ? " selected" : ""}></option>`).join("")
  const inputs = (type, chosen, attributes) => letters.map((value) => `<input type="${type}" ${attributes} value="${value}"${chosen.includes(value) ? " checked" : ""}>`).join("")
  const bound = 'data-phem-bind="c1.value"'
  const groups = {
    "a bound <select>": [1, (values) => `<select ${bound}>${options(letters, values)}</select>`],
    "a bound <select> with other options": [1, (values) => `<select ${bound}>${options([...values, "x"], values)}</select>`],
    "a bound <select multiple>": [2, (values) => `<select multiple ${bound}>${options(letters, values)}</select>`],
    "a bound <select multiple> with other options": [2, (values) => `<select multiple ${bound}>${options(values, values)}</select>`],
    "a bound group of checkboxes": [2, (values) => inputs("checkbox", values, `${bound} data-phem-bind-list`)],
    "a bound group of radio buttons": [1, (values) => inputs("radio", values, `${bound} name="value"`)],
    "a <select> of a form": [1, (values) => `<form><select name="value">${options(letters, values)}</select></form>`],
    "a <select multiple> of a form with other options": [2, (values) => `<form><select multiple name="value">${options(values, values)}</select></form>`],
    "the radio buttons of a form": [1, (values) => `<form>${inputs("radio", values, 'name="value"')}</form>`],
  }
  const withButton = (markup) => `${markup}<button data-phem-on-click="c1.preset">Preset</button>`
  const choices = () => [...document.querySelectorAll("option, input")]
  const chosen = () => choices().filter((el) => el.selected || el.checked).map((el) => el.value)
  const chosenByDefault = () => choices().filter((el) => el.defaultSelected || el.defaultChecked).map((el) => el.value)

  it.each(Object.entries(groups))("sets the values that the server changes in %s", async (_, [count, group]) => {
    await mount(withButton(group(["b", "c"].slice(0, count))))

    for (const next of [["c", "d"], ["a", "d"], ["b", "c"]]) {
      const values = next.slice(0, count)
      respond(withButton(group(values)))
      const done = nextDone()
      click("button")
      await done

      expect(chosen()).toEqual(values)
      expect(chosenByDefault()).toEqual(values)
    }
  })

  it.each(Object.entries(groups))("keeps the values that the user changes while the request runs in %s", async (_, [count, group]) => {
    await mount(withButton(group(["b", "c"].slice(0, count))))
    const answer = respondLater(withButton(group(["c", "d"].slice(0, count))))
    const done = nextDone()
    click("button")
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(1))

    // The user chooses the last value, or in a list with only its values, removes it.
    const last = choices().at(-1)
    if (last instanceof HTMLOptionElement) last.selected = !last.selected
    else last.checked = !last.checked
    const kept = chosen()
    answer()
    await done

    expect(chosen()).toEqual(kept)
  })

  it("matches each checkbox of a list by its value", async () => {
    const boxes = (values) => `<div>${values.map((v) => `<label>${v === "a" ? '<p data-phem-c="phemE0">!</p>' : ""}<input type="checkbox" data-phem-bind="c1.tags" data-phem-bind-list value="${v}"></label>`).join("")}</div><button data-phem-on-click="c1.check">Check</button>`
    await mount(boxes(["a", "b"]))
    const b = document.querySelector('[value="b"]')
    respond(boxes(["b"]).replace("<label>", '<label><p data-phem-c="phemE0">!</p>'))
    const done = nextDone()
    click("button")
    await done

    expect(document.querySelector('[value="b"]')).toBe(b)
  })
})

describe("the focus through the render of an answer", () => {
  const markup = `<button id="first" data-phem-on-click="c1.save">First</button><button id="second">Second</button>`
  const focus = HTMLElement.prototype.focus
  const svgFocus = SVGElement.prototype.focus

  // The user moves the focus after the render of the streams starts, before Turbo restores the
  // focus one animation frame later (a second arrow key in a radio group with phem:live).
  function onRender(callback) {
    document.addEventListener("phem:receive", () => queueMicrotask(callback), { once: true })
  }

  it("keeps the focus that the user moves while the streams render", async () => {
    await mount(markup)
    const first = document.getElementById("first")
    const second = document.getElementById("second")
    first.focus()

    respond(markup)
    onRender(() => second.focus())
    const done = nextDone()
    click("#first")
    await done

    expect(document.activeElement).toBe(second)
    expect(HTMLElement.prototype.focus).toBe(focus)

    // The element of the render start can get the focus again.
    first.focus()
    expect(document.activeElement).toBe(first)
  })

  it("keeps the focus that the user moves when the morph replaces the element of the render start", async () => {
    await mount(markup)
    document.getElementById("first").focus()

    respond(markup.replace('<button id="first" data-phem-on-click="c1.save">First</button>', '<a id="first" href="#">First</a>'))
    onRender(() => document.getElementById("second").focus())
    const done = nextDone()
    click("#first")
    await done

    expect(document.getElementById("first").tagName).toBe("A")
    expect(document.activeElement.id).toBe("second")
  })

  it("lets a script focus the element of the render start before the frame of the restore", async () => {
    await mount(markup)
    const first = document.getElementById("first")
    const second = document.getElementById("second")
    first.focus()

    respond(markup)
    onRender(() => {
      second.focus()
      first.focus()
    })
    const done = nextDone()
    click("#first")
    await done

    expect(document.activeElement).toBe(first)
  })

  it("keeps the focus that the user moves while two answers render", async () => {
    await mount(markup.replace("<button id=\"second\">", '<button id="second" data-phem-on-click="c1.other">'))
    const first = document.getElementById("first")
    const second = document.getElementById("second")
    const third = document.createElement("button")
    third.id = "third"
    document.body.append(third)
    first.focus()

    const html = document.querySelector("phem-c").innerHTML
    respond(html)
    respond(html)
    onRender(() => {
      second.focus()
      onRender(() => third.focus())
    })
    const done = new Promise((resolve) => {
      let count = 0
      window.addEventListener("phem:done", () => ++count === 2 && resolve())
    })
    click("#first")
    click("#second")
    await done
    await new Promise((resolve) => requestAnimationFrame(() => setTimeout(resolve, 0)))

    expect(document.activeElement).toBe(third)
    expect(HTMLElement.prototype.focus).toBe(focus)
  })

  it("keeps the focus that the user moves from an SVG element", async () => {
    await mount(`<svg><a id="chart" href="#" tabindex="0"><text>Chart</text></a></svg>${markup}`)
    const chart = document.getElementById("chart")
    const second = document.getElementById("second")
    chart.focus()
    expect(document.activeElement).toBe(chart)

    respond(`<svg><a id="chart" href="#" tabindex="0"><text>Chart</text></a></svg>${markup}`)
    onRender(() => second.focus())
    const done = nextDone()
    click("#first")
    await done

    expect(document.activeElement).toBe(second)
    expect(SVGElement.prototype.focus).toBe(svgFocus)
  })

  it("gives the focus back when the focus is lost while the streams render", async () => {
    await mount(markup)
    const first = document.getElementById("first")
    first.focus()

    respond(markup)
    onRender(() => first.blur())
    const done = nextDone()
    click("#first")
    await done

    expect(document.activeElement).toBe(first)
  })
})

describe("the file inputs", () => {
  const form = (attributes = "") => `<form data-phem-on-submit="c1.save" ${attributes}>
      <input type="file" name="photo"><input name="title" value="Notes"><button type="submit">Save</button>
    </form>`

  // Selects files in a file input, as the user does: a new FileList each time, as Chrome and
  // Safari do, or the same FileList with other files (`sameList`), as Firefox does. jsdom has no
  // API for it, so the files go into the FileList with the jsdom internals.
  const { implForWrapper } = createRequire(import.meta.url)("jsdom/lib/generated/idl/utils.js")
  function pick(input, names, { sameList = false } = {}) {
    const files = sameList ? input.files : Object.assign(document.createElement("input"), { type: "file" }).files
    const list = implForWrapper(files)
    list.length = 0
    list.push(...names.map((name) => implForWrapper(new File([name], name))))
    input.files = files
    input.dispatchEvent(new Event("change", { bubbles: true }))
  }

  // An event with files goes with XHR (see post()): each request gets the next answer. Resolves a
  // request only when the test calls the function that it gives to `hold`. Returns the bodies of
  // the requests.
  function stubXhr(answers, hold = null) {
    const bodies = []
    vi.stubGlobal(
      "XMLHttpRequest",
      class extends EventTarget {
        upload = new EventTarget()
        open() {}
        setRequestHeader() {}
        getAllResponseHeaders() {
          return "content-type: application/json"
        }
        send(body) {
          bodies.push(body)
          Object.assign(this, { status: 200, statusText: "OK", response: JSON.stringify(answers.shift()) })
          const load = () => this.dispatchEvent(new Event("load"))
          if (hold) hold(load)
          else setTimeout(load, 0)
        }
      },
    )

    return bodies
  }

  // Whether the guard asks before the user leaves the page (`beforeunload`).
  function asksBeforeUnload() {
    const event = new Event("beforeunload", { cancelable: true })
    window.dispatchEvent(event)
    return event.defaultPrevented
  }

  it("empties the file inputs that sent their files when the handler takes them", async () => {
    await mount(form())
    const input = document.querySelector("input[type=file]")
    pick(input, ["a.txt"])
    stubXhr([answer(form(), {}, { clearFiles: true })])
    const done = nextDone()
    document.querySelector("form").requestSubmit()
    await done

    expect(document.querySelector("input[type=file]")).toBe(input)
    expect(input.files.length).toBe(0)
    expect(document.querySelector("form").classList.contains("phem-dirty")).toBe(false)
  })

  it("keeps the files when the handler does not take them", async () => {
    await mount(form())
    const input = document.querySelector("input[type=file]")
    pick(input, ["a.txt"])
    stubXhr([answer(form())])
    const done = nextDone()
    document.querySelector("form").requestSubmit()
    await done

    expect(input.files.length).toBe(1)
    expect(input.classList.contains("phem-dirty")).toBe(true)
    expect(document.querySelector("form").classList.contains("phem-dirty")).toBe(true)
  })

  it("keeps the files that the user selects while the request runs", async () => {
    await mount(form('data-phem-disable="false"'))
    const input = document.querySelector("input[type=file]")
    pick(input, ["a.txt"])
    let load
    stubXhr([answer(form('data-phem-disable="false"'), {}, { clearFiles: true })], (l) => (load = l))
    const done = nextDone()
    document.querySelector("form").requestSubmit()
    await vi.waitFor(() => expect(load).toBeDefined())
    pick(input, ["b.txt"])
    load()
    await done

    expect([...input.files].map((f) => f.name)).toEqual(["b.txt"])
  })

  it("keeps the files that the user selects while the request runs in the same FileList", async () => {
    await mount(form('data-phem-disable="false"'))
    const input = document.querySelector("input[type=file]")
    pick(input, ["a.txt"])
    let load
    stubXhr([answer(form('data-phem-disable="false"'), {}, { clearFiles: true })], (l) => (load = l))
    const done = nextDone()
    document.querySelector("form").requestSubmit()
    await vi.waitFor(() => expect(load).toBeDefined())
    pick(input, ["b.txt"], { sameList: true })
    load()
    await done

    expect([...input.files].map((f) => f.name)).toEqual(["b.txt"])
  })

  it("empties the file inputs when the event sends stale components", async () => {
    await mount(form())
    const input = document.querySelector("input[type=file]")
    application.getControllerForElementAndIdentifier(document.getElementById("phem-root"), "phem").stale.add("c9")
    pick(input, ["a.txt"])
    stubXhr([answer(form(), {}, { clearFiles: true })])
    const done = nextDone()
    document.querySelector("form").requestSubmit()
    await done

    expect(input.files.length).toBe(0)
  })

  it("does not make the page dirty for a file input that a submit does not send", async () => {
    await mount(`<form data-phem-guard><input type="file"></form><input type="file" name="avatar">`, "data-phem-guard")
    const [unnamed, outside] = document.querySelectorAll("input[type=file]")
    pick(unnamed, ["a.txt"])
    pick(outside, ["b.txt"])

    expect(document.querySelector(".phem-dirty")).toBeNull()
    expect(document.getElementById("phem-root").classList.contains("phem-dirty")).toBe(false)
  })

  it("makes its form dirty while it has files, and the guard asks before the user leaves", async () => {
    await mount(form("data-phem-guard"))
    const input = document.querySelector("input[type=file]")
    expect(asksBeforeUnload()).toBe(false)

    pick(input, ["a.txt"])
    expect(input.classList.contains("phem-dirty")).toBe(true)
    expect(document.querySelector("form").classList.contains("phem-dirty")).toBe(true)
    expect(asksBeforeUnload()).toBe(true)

    input.value = ""
    input.dispatchEvent(new Event("change", { bubbles: true }))
    expect(document.querySelector("form").classList.contains("phem-dirty")).toBe(false)
    expect(asksBeforeUnload()).toBe(false)
  })

  it("sends the files as parts, and not the file inputs in the JSON", async () => {
    await mount(form())
    pick(document.querySelector("input[type=file]"), ["a.txt"])
    const bodies = stubXhr([answer(form())])
    const done = nextDone()
    document.querySelector("form").requestSubmit()
    await done

    expect(bodies[0].get("photo").name).toBe("a.txt")
    expect(JSON.parse(bodies[0].get("_phem")).event).not.toHaveProperty("fileInputs")
    expect(JSON.parse(bodies[0].get("_phem")).event).not.toHaveProperty("files")
  })

  it("keeps the form dirty while the submit locks it and its files upload", async () => {
    await mount(form("data-phem-guard"))
    const input = document.querySelector("input[type=file]")
    pick(input, ["a.txt"])
    let load
    stubXhr([answer(form("data-phem-guard"))], (l) => (load = l))
    const done = nextDone()
    document.querySelector("form").requestSubmit()
    await vi.waitFor(() => expect(load).toBeDefined())

    expect(input.disabled).toBe(true)
    expect(asksBeforeUnload()).toBe(true)

    load()
    await done
  })

  it("unlocks the form before phem:done, so a listener can submit it again with its files", async () => {
    await mount(form())
    const input = document.querySelector("input[type=file]")
    pick(input, ["a.txt"])
    const bodies = stubXhr([answer(form()), answer(form())])
    const locked = []
    const again = new Promise((resolve) => {
      window.addEventListener(
        "phem:done",
        () => {
          locked.push(input.disabled, document.querySelector("[name=title]").readOnly, document.querySelector("[type=submit]").hasAttribute("aria-disabled"))
          pick(input, ["b.txt"])
          window.addEventListener("phem:done", resolve, { once: true })
          document.querySelector("form").requestSubmit()
        },
        { once: true },
      )
    })
    document.querySelector("form").requestSubmit()
    await again

    expect(locked).toEqual([false, false, false])
    expect(bodies.map((body) => body.get("photo").name)).toEqual(["a.txt", "b.txt"])
  })

  it("empties only the file inputs that sent their files", async () => {
    const markup = `<form data-phem-on-submit="c1.save">
        <input type="file" name="photo" id="sent"><input type="file" id="unnamed"><input type="file" name="off" id="off" disabled>
      </form><input type="file" name="avatar" id="outside">`
    await mount(markup)
    for (const id of ["sent", "unnamed", "off", "outside"]) pick(document.getElementById(id), [`${id}.txt`])
    stubXhr([answer(markup, {}, { clearFiles: true })])
    const done = nextDone()
    document.querySelector("form").requestSubmit()
    await done

    expect(document.getElementById("sent").files.length).toBe(0)
    for (const id of ["unnamed", "off", "outside"]) expect(document.getElementById(id).files.length, id).toBe(1)
  })

  it("asks before a Turbo visit while a file input has files", async () => {
    await mount(form('data-phem-guard="Drop the photos?"'))
    const confirm = vi.fn(() => false)
    vi.stubGlobal("confirm", confirm)
    const visit = () => {
      const event = new CustomEvent("turbo:before-visit", { cancelable: true, detail: { url: "/other" } })
      document.dispatchEvent(event)
      return event.defaultPrevented
    }

    expect(visit()).toBe(false)
    expect(confirm).not.toHaveBeenCalled()

    pick(document.querySelector("input[type=file]"), ["a.txt"])
    expect(visit()).toBe(true)
    expect(confirm).toHaveBeenCalledWith("Drop the photos?")
  })
})

describe("the lock of a form submit", () => {
  const form = `<form data-phem-on-submit="c1.save">
      <input name="title" value="Notes"><button id="save" type="submit">Save</button>
      <button id="preview" type="button" data-phem-on-click="c1.preview">Preview</button>
    </form>`
  const json = (markup) => new Response(JSON.stringify(answer(markup)), { status: 200, headers: { "Content-Type": "application/json" } })

  // The request of the submit waits until the test calls the function that it returns.
  function hold() {
    let reply
    fetch.mockImplementationOnce(() => new Promise((resolve) => (reply = resolve)))

    return (markup) => reply(json(markup))
  }

  it("locks a button with aria-disabled, so the focus stays on the submit button", async () => {
    await mount(form)
    const save = document.getElementById("save")
    const reply = hold()
    save.focus()
    const done = nextDone()
    document.querySelector("form").requestSubmit(save)
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(1))

    // As in Base UI: a disabled button loses the focus, and the focus goes to <body>.
    expect(save.disabled).toBe(false)
    expect(save.getAttribute("aria-disabled")).toBe("true")
    expect(document.getElementById("preview").getAttribute("aria-disabled")).toBe("true")
    expect(document.querySelector("[name=title]").readOnly).toBe(true)
    expect(document.activeElement).toBe(save)

    reply(form)
    await done

    expect(save.hasAttribute("aria-disabled")).toBe(false)
    expect(document.getElementById("preview").hasAttribute("aria-disabled")).toBe(false)
    expect(document.querySelector("[name=title]").readOnly).toBe(false)
  })

  it("locks the controls of a fieldset, not the fieldset, so a text field keeps the focus", async () => {
    const markup = `<form data-phem-on-submit="c1.save"><fieldset id="group"><input name="title"><input id="done" type="checkbox"></fieldset></form>`
    await mount(markup)
    const reply = hold()
    const done = nextDone()
    document.querySelector("form").requestSubmit()
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(1))

    expect(document.getElementById("group").disabled).toBe(false)
    expect(document.querySelector("[name=title]").readOnly).toBe(true)
    expect(document.getElementById("done").disabled).toBe(true)

    reply(markup)
    await done
    expect(document.getElementById("done").disabled).toBe(false)
  })

  it("does not unlock a button that the page made aria-disabled", async () => {
    const markup = form.replace('id="preview"', 'id="preview" aria-disabled="true"')
    await mount(markup)
    const reply = hold()
    const done = nextDone()
    document.querySelector("form").requestSubmit(document.getElementById("save"))
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(1))
    reply(markup)
    await done

    expect(document.getElementById("save").hasAttribute("aria-disabled")).toBe(false)
    expect(document.getElementById("preview").getAttribute("aria-disabled")).toBe("true")
  })

  it("blocks a click on a button of the form while the submit locks it", async () => {
    await mount(form)
    const reply = hold()
    const done = nextDone()
    document.querySelector("form").requestSubmit(document.getElementById("save"))
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(1))

    const click = new MouseEvent("click", { bubbles: true, cancelable: true })
    document.getElementById("preview").dispatchEvent(click)
    await new Promise((resolve) => setTimeout(resolve, 10))

    expect(click.defaultPrevented).toBe(true)
    expect(fetch).toHaveBeenCalledTimes(1)

    reply(form)
    await done
  })

  it("locks the button again after a morph while the submit runs", async () => {
    await mount(form)
    const save = document.getElementById("save")
    const reply = hold()
    const done = nextDone()
    document.querySelector("form").requestSubmit(save)
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(1))

    // A push or an earlier event morphs the form: the server render has no aria-disabled.
    save.removeAttribute("aria-disabled")
    save.dispatchEvent(new CustomEvent("turbo:morph-element", { bubbles: true }))

    expect(save.getAttribute("aria-disabled")).toBe("true")

    reply(form)
    await done

    expect(save.hasAttribute("aria-disabled")).toBe(false)
  })

  it("locks an input button with aria-disabled, and blocks a reset and a click in a button", async () => {
    const markup = `<form data-phem-on-submit="c1.save">
        <input name="title" value="Notes"><input id="send" type="submit" value="Send">
        <button id="reset" type="reset">Reset</button>
        <button id="preview" type="button" data-phem-on-click="c1.preview"><span id="label">Preview</span></button>
      </form>`
    await mount(markup)
    const reply = hold()
    const done = nextDone()
    document.querySelector("form").requestSubmit(document.getElementById("send"))
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(1))

    expect(document.getElementById("send").getAttribute("aria-disabled")).toBe("true")
    expect(document.getElementById("send").disabled).toBe(false)
    for (const id of ["reset", "label"]) {
      const click = new MouseEvent("click", { bubbles: true, cancelable: true })
      document.getElementById(id).dispatchEvent(click)
      expect(click.defaultPrevented).toBe(true)
    }

    reply(markup)
    await done
  })

  it("blocks a click on a button of the form out of the root element", async () => {
    await mount(form.replace("<form", '<form id="notes"'))
    document.body.insertAdjacentHTML("beforeend", '<button id="outside" form="notes" type="button">Outside</button>')
    const reply = hold()
    const done = nextDone()
    document.querySelector("form").requestSubmit(document.getElementById("save"))
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(1))

    const click = new MouseEvent("click", { bubbles: true, cancelable: true })
    document.getElementById("outside").dispatchEvent(click)
    expect(document.getElementById("outside").getAttribute("aria-disabled")).toBe("true")
    expect(click.defaultPrevented).toBe(true)

    reply(form)
    await done
  })

  it("does not block a click after the unlock", async () => {
    await mount(form)
    const reply = hold()
    const done = nextDone()
    document.querySelector("form").requestSubmit(document.getElementById("save"))
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(1))
    reply(form)
    await done

    fetch.mockResolvedValueOnce(json(form))
    const next = nextDone()
    const click = new MouseEvent("click", { bubbles: true, cancelable: true })
    document.getElementById("preview").dispatchEvent(click)
    await next

    expect(click.defaultPrevented).toBe(false)
    expect(fetch).toHaveBeenCalledTimes(2)
  })
})

describe("the lock of a phem:lock element", () => {
  const markup = `<button id="save" type="button" data-phem-on-click="c1.save" data-phem-lock><span id="label">Save</span></button>
    <div id="card" role="button" tabindex="0" data-phem-on-click="c1.open" data-phem-lock><input id="note"></div>
    <button id="other" type="button" data-phem-on-click="c1.other">Other</button>`
  const json = (markup) => new Response(JSON.stringify(answer(markup)), { status: 200, headers: { "Content-Type": "application/json" } })

  // The request of the event waits until the test calls the function that it returns.
  function hold() {
    let reply
    fetch.mockImplementationOnce(() => new Promise((resolve) => (reply = resolve)))

    return (markup) => reply(json(markup))
  }

  const click = (id) => {
    const event = new MouseEvent("click", { bubbles: true, cancelable: true })
    document.getElementById(id).dispatchEvent(event)

    return event
  }

  it("locks the element at the click, before the request, and unlocks it before the morph", async () => {
    await mount(markup)
    const save = document.getElementById("save")
    const reply = hold()
    save.focus()
    const done = nextDone()
    click("label")

    // In the same task as the click: no wait for the delay of the loading state.
    expect(save.getAttribute("aria-disabled")).toBe("true")
    expect(save.disabled).toBe(false)
    expect(document.activeElement).toBe(save)

    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(1))
    reply(markup)
    await done

    expect(save.hasAttribute("aria-disabled")).toBe(false)
  })

  it("blocks the clicks of the element while its event runs", async () => {
    await mount(markup)
    const reply = hold()
    const done = nextDone()
    click("save")

    expect(click("save").defaultPrevented).toBe(true)
    expect(click("label").defaultPrevented).toBe(true)
    await new Promise((resolve) => setTimeout(resolve, 10))
    expect(fetch).toHaveBeenCalledTimes(1)
    expect(document.getElementById("other").hasAttribute("aria-disabled")).toBe(false)

    reply(markup)
    await done
  })

  it("locks an element that is not a button, and blocks a click on a field in it", async () => {
    await mount(markup)
    const reply = hold()
    const done = nextDone()
    click("card")

    expect(document.getElementById("card").getAttribute("aria-disabled")).toBe("true")
    expect(click("note").defaultPrevented).toBe(true)
    await new Promise((resolve) => setTimeout(resolve, 10))
    expect(fetch).toHaveBeenCalledTimes(1)

    reply(markup)
    await done

    expect(document.getElementById("card").hasAttribute("aria-disabled")).toBe(false)
  })

  it("locks the element again after a morph while its event runs", async () => {
    await mount(markup)
    const save = document.getElementById("save")
    const reply = hold()
    const done = nextDone()
    click("save")

    // A push or an earlier event morphs the element: the server render has no aria-disabled.
    save.removeAttribute("aria-disabled")
    save.dispatchEvent(new CustomEvent("turbo:morph-element", { bubbles: true }))

    expect(save.getAttribute("aria-disabled")).toBe("true")

    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(1))
    reply(markup)
    await done

    expect(save.hasAttribute("aria-disabled")).toBe(false)
  })

  it("does not lock or unlock an element that the page made aria-disabled", async () => {
    const disabled = markup.replace('id="save"', 'id="save" aria-disabled="true"')
    await mount(disabled)
    fetch.mockResolvedValueOnce(json(disabled))
    const done = nextDone()
    click("save")
    await done

    expect(document.getElementById("save").getAttribute("aria-disabled")).toBe("true")
  })

  it("sends the click again after the unlock", async () => {
    await mount(markup)
    const reply = hold()
    const done = nextDone()
    click("save")
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(1))
    reply(markup)
    await done

    fetch.mockResolvedValueOnce(json(markup))
    const next = nextDone()
    expect(click("save").defaultPrevented).toBe(false)
    await next

    expect(fetch).toHaveBeenCalledTimes(2)
  })
})

describe("a link to a hash of the page", () => {
  // The user clicks the link: Turbo dispatches `turbo:click` on it. Returns whether Turbo
  // starts a visit, and whether the browser follows the link.
  function follow(id) {
    const el = document.getElementById(id)
    const click = new MouseEvent("click", { cancelable: true })
    const event = new CustomEvent("turbo:click", { bubbles: true, cancelable: true, detail: { url: el.href, originalEvent: click } })
    el.dispatchEvent(event)

    return { visit: !event.defaultPrevented, browser: !click.defaultPrevented }
  }

  it("does not start a Turbo visit for href=\"#\", so the browser does its jump", async () => {
    await mount(`<a id="top" href="#">Top</a><a id="notes" href="#notes">Notes</a><a id="other" href="/other#notes">Other</a><a id="search" href="?page=2#notes">Page 2</a>`)

    expect(follow("top")).toEqual({ visit: false, browser: true })
    expect(follow("notes")).toEqual({ visit: false, browser: true })
    expect(follow("other")).toEqual({ visit: true, browser: true })
    expect(follow("search")).toEqual({ visit: true, browser: true })
  })

  it("starts a visit for a link to the same page with no hash, or to another origin", async () => {
    const page = window.location.pathname + window.location.search
    await mount(`<a id="reload" href="${page}">Reload</a><a id="away" href="https://other.test${window.location.pathname}#notes">Away</a>`)

    expect(follow("reload")).toEqual({ visit: true, browser: true })
    expect(follow("away")).toEqual({ visit: true, browser: true })
  })

  it("replaces the history entry for a link with data-turbo-action=replace", async () => {
    await mount('<a id="top" href="#top" data-turbo-action="replace">Top</a>')
    const length = history.length

    expect(follow("top")).toEqual({ visit: false, browser: false })
    expect(window.location.hash).toBe("#top")
    expect(history.length).toBe(length)
  })
})

describe("the drop, paste, context menu and scroll events", () => {
  const zone = `<div id="zone" data-phem-on-drop="c1.add"><p id="inside">Drop here</p></div>
    <textarea data-phem-on-paste="c1.add"></textarea>
    <ul id="menu" data-phem-on-contextmenu="c1.menu"><li>Row</li></ul>
    <div id="list" data-phem-on-scroll="c1.more"><pre id="inner">Item</pre></div>
    <textarea id="field" data-phem-on-drop="c1.add"></textarea>
    <p id="outside">Outside</p>`

  // The page root listens to the events as DomEvents::stimulusActions() renders them.
  async function mountZone() {
    await mount(zone)
    const root = document.getElementById("phem-root")
    root.setAttribute("data-action", `${root.getAttribute("data-action")} dragover->phem#dispatch drop->phem#dispatch paste->phem#dispatch contextmenu->phem#dispatch scroll->phem#dispatch:capture`)
    await new Promise((resolve) => setTimeout(resolve, 0))
  }

  // jsdom has no DragEvent and no ClipboardEvent: a plain event with their data.
  function fire(el, type, data = {}) {
    const event = Object.assign(new Event(type, { bubbles: type !== "scroll", cancelable: true }), data)
    el.dispatchEvent(event)
    return event
  }

  // An event with files goes with XHR (see post()). Returns the bodies of the requests.
  function stubXhr() {
    const bodies = []
    vi.stubGlobal(
      "XMLHttpRequest",
      class extends EventTarget {
        upload = new EventTarget()
        open() {}
        setRequestHeader() {}
        getAllResponseHeaders() {
          return "content-type: application/json"
        }
        send(body) {
          bodies.push(body)
          Object.assign(this, { status: 200, statusText: "OK", response: JSON.stringify(answer(zone)) })
          setTimeout(() => this.dispatchEvent(new Event("load")), 0)
        }
      },
    )

    return bodies
  }

  it("sends the files of a drop as parts, and cancels the default action of the browser", async () => {
    await mountZone()
    const bodies = stubXhr()
    const done = nextDone()
    const event = fire(document.getElementById("inside"), "drop", { dataTransfer: { files: [new File(["a"], "a.png"), new File(["b"], "b.png")] } })
    await done

    expect(event.defaultPrevented).toBe(true)
    expect(bodies[0].getAll("_phem_files[]").map((f) => f.name)).toEqual(["a.png", "b.png"])
    expect(JSON.parse(bodies[0].get("_phem"))).toMatchObject({ handler: "c1.add", event: { type: "drop" } })
    expect(JSON.parse(bodies[0].get("_phem")).event).not.toHaveProperty("files")
  })

  it("sends the files of a paste, and keeps the default action of the browser", async () => {
    await mountZone()
    const bodies = stubXhr()
    const done = nextDone()
    const event = fire(document.querySelector("textarea"), "paste", { clipboardData: { files: [new File(["s"], "screenshot.png")], getData: () => "" } })
    await done

    expect(event.defaultPrevented).toBe(false)
    expect(bodies[0].getAll("_phem_files[]").map((f) => f.name)).toEqual(["screenshot.png"])
  })

  it("sends a drop or a paste with no files as JSON, with its text", async () => {
    await mountZone()
    respond(zone)
    const done = nextDone()
    fire(document.querySelector("textarea"), "paste", { clipboardData: { files: [], getData: (type) => (type === "text/plain" ? "https://example.com" : "") } })
    await done

    expect(JSON.parse(fetch.mock.calls[0][1].body)).toMatchObject({ handler: "c1.add", event: { type: "paste", text: "https://example.com" } })
  })

  it("keeps the default action of a drop of text in a text field", async () => {
    await mountZone()
    respond(zone)
    respond(zone)
    const text = fire(document.getElementById("field"), "drop", { dataTransfer: { files: [], getData: () => "Hi" } })
    await nextDone()

    expect(text.defaultPrevented).toBe(false)
    expect(fire(document.getElementById("inside"), "drop", { dataTransfer: { files: [], getData: () => "Hi" } }).defaultPrevented).toBe(true)
  })

  it("cancels the dragover in a drop zone only, so the browser drops there", async () => {
    await mountZone()

    expect(fire(document.getElementById("inside"), "dragover").defaultPrevented).toBe(true)
    expect(fire(document.getElementById("outside"), "dragover").defaultPrevented).toBe(false)
    expect(fetch).not.toHaveBeenCalled()
  })

  it("does not cancel the dragover in a phem:stop element of a drop zone: the drop has no handler there", async () => {
    await mountZone()
    const aside = document.createElement("aside")
    aside.setAttribute("data-phem-stop", "")
    document.getElementById("zone").append(aside)

    expect(fire(aside, "dragover").defaultPrevented).toBe(false)
    expect(fetch).not.toHaveBeenCalled()
  })

  it("sends a context menu, and the browser does not show its menu", async () => {
    await mountZone()
    respond(zone)
    const done = nextDone()
    const event = fire(document.querySelector("#menu li"), "contextmenu")
    await done

    expect(event.defaultPrevented).toBe(true)
    expect(JSON.parse(fetch.mock.calls[0][1].body)).toMatchObject({ handler: "c1.menu", event: { type: "contextmenu" } })
    expect(fire(document.getElementById("outside"), "contextmenu").defaultPrevented).toBe(false)
  })

  it("sends the scroll of an element, which does not bubble", async () => {
    await mountZone()
    respond(zone)
    const done = nextDone()
    fire(document.getElementById("inner"), "scroll")
    fire(document.getElementById("list"), "scroll")
    await done

    expect(fetch).toHaveBeenCalledTimes(1)
    expect(JSON.parse(fetch.mock.calls[0][1].body)).toMatchObject({ handler: "c1.more", event: { type: "scroll" } })
  })

  it("sends the last of the scroll events that wait in the queue", async () => {
    await mountZone()
    let release
    fetch.mockImplementationOnce(() => new Promise((resolve) => (release = () => resolve(new Response(JSON.stringify(answer(zone)), { status: 200, headers: { "Content-Type": "application/json" } })))))
    respond(zone)
    fire(document.querySelector("#menu li"), "contextmenu")
    for (let i = 0; i < 5; i++) fire(document.getElementById("list"), "scroll")
    await new Promise((resolve) => setTimeout(resolve, 0))
    const done = new Promise((resolve) => {
      let count = 0
      window.addEventListener("phem:done", () => ++count === 2 && resolve())
    })
    release()
    await done

    expect(fetch).toHaveBeenCalledTimes(2)
    expect(JSON.parse(fetch.mock.calls[1][1].body)).toMatchObject({ handler: "c1.more", event: { type: "scroll" } })
  })
})

describe("the phem:call event of the JavaScript", () => {
  const board = `<ul id="cards" data-phem-on-call="c1.move"><li id="card">Card</li><li id="editor" data-phem-stop><p id="text">Text</p></li></ul>
    <p id="outside">Outside</p>`

  // The page root listens to the event as DomEvents::stimulusActions() renders it.
  async function mountBoard() {
    await mount(board)
    const root = document.getElementById("phem-root")
    root.setAttribute("data-action", `${root.getAttribute("data-action")} phem:call->phem#dispatch:capture`)
    await new Promise((resolve) => setTimeout(resolve, 0))
  }

  it("calls the onCall handler with the detail, also with no bubbles", async () => {
    await mountBoard()
    respond(board)
    const done = nextDone()
    document.getElementById("cards").dispatchEvent(new CustomEvent("phem:call", { detail: { card: 12, column: 3, index: 0 } }))
    await done

    expect(JSON.parse(fetch.mock.calls[0][1].body)).toMatchObject({ handler: "c1.move", event: { type: "call", detail: { card: 12, column: 3, index: 0 } } })
  })

  it("calls the handler of an ancestor, and gives the type call to phem:before-queue", async () => {
    await mountBoard()
    respond(board)
    const types = []
    document.addEventListener("phem:before-queue", (e) => types.push(e.detail.type), { once: true })
    const done = nextDone()
    document.getElementById("card").dispatchEvent(new CustomEvent("phem:call", { bubbles: true }))
    await done

    expect(types).toEqual(["call"])
    expect(JSON.parse(fetch.mock.calls[0][1].body)).toMatchObject({ handler: "c1.move", event: { type: "call", detail: null } })
  })

  it("warns about a phem:call with no onCall handler", async () => {
    await mountBoard()
    const warn = vi.spyOn(console, "warn").mockImplementation(() => {})
    document.getElementById("outside").dispatchEvent(new CustomEvent("phem:call", { detail: 1 }))
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(fetch).not.toHaveBeenCalled()
    expect(warn).toHaveBeenCalledWith(expect.stringContaining("no onCall handler"), document.getElementById("outside"))
    warn.mockRestore()
  })

  it("names the phem:stop element that keeps a phem:call from the handler", async () => {
    await mountBoard()
    const warn = vi.spyOn(console, "warn").mockImplementation(() => {})
    document.getElementById("text").dispatchEvent(new CustomEvent("phem:call"))

    expect(fetch).not.toHaveBeenCalled()
    expect(warn).toHaveBeenCalledWith(expect.stringContaining("phem:stop"), document.getElementById("text"))
    warn.mockRestore()
  })

  it("sends the detail as it is at the time of the call", async () => {
    await mountBoard()
    respond(board)
    const done = nextDone()
    const detail = { card: 12, index: 0 }
    document.getElementById("cards").dispatchEvent(new CustomEvent("phem:call", { detail }))
    detail.index = 5
    await done

    expect(JSON.parse(fetch.mock.calls[0][1].body).event.detail).toEqual({ card: 12, index: 0 })
  })

  it("does not send a detail that JSON cannot encode", async () => {
    await mountBoard()
    const error = vi.spyOn(console, "error").mockImplementation(() => {})
    const detail = {}
    detail.self = detail
    document.getElementById("cards").dispatchEvent(new CustomEvent("phem:call", { detail }))
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(fetch).not.toHaveBeenCalled()
    expect(error).toHaveBeenCalledWith(expect.stringContaining("cannot be JSON"), expect.any(TypeError), document.getElementById("cards"))
    error.mockRestore()
  })
})

describe("the onVisible event", () => {
  const sent = (call = 0) => JSON.parse(fetch.mock.calls[call][1].body)
  // A fake IntersectionObserver: `view(el, true)` puts the element in view. It gives the view of
  // an element again when the controller observes it again, as a browser does.
  let observer
  let observers
  const inView = new Map()
  const view = (el, on) => {
    inView.set(el, on)
    observer.callback([{ isIntersecting: on, target: el }])
  }

  // jsdom has no layout: an element is lower when more elements come before it in its parent.
  const rect = Element.prototype.getBoundingClientRect
  afterEach(() => {
    Element.prototype.getBoundingClientRect = rect
  })

  beforeEach(() => {
    Element.prototype.getBoundingClientRect = function () {
      const top = this.parentElement ? [...this.parentElement.children].indexOf(this) * 10 : 0
      return { top, left: 0, bottom: top + 10, right: 100, width: 100, height: 10 }
    }
    observer = null
    observers = 0
    inView.clear()
    vi.stubGlobal(
      "IntersectionObserver",
      class {
        constructor(callback) {
          this.callback = callback
          this.observed = new Set()
          observer = this
          observers++
        }
        observe(el) {
          this.observed.add(el)
          if (inView.has(el)) queueMicrotask(() => this.callback([{ isIntersecting: inView.get(el), target: el }]))
        }
        unobserve(el) {
          this.observed.delete(el)
        }
        disconnect() {
          this.observed.clear()
        }
      },
    )
  })

  const list = (items, more = true) => `<ul id="list">${items.map((i) => `<li>${i}</li>`).join("")}${more ? `<li id="more" data-phem-on-visible="c1.more">Loading…</li>` : ""}</ul>`

  it("sends the event when the element comes into view, one time while it stays in view", async () => {
    await mount(list(["a"]))
    const more = document.getElementById("more")
    expect(observer.observed.has(more)).toBe(true)

    respond(list(["a", "b"]))
    const done = nextDone()
    view(more, true)
    view(more, true)
    await done

    expect(fetch).toHaveBeenCalledTimes(1)
    expect(sent(0)).toMatchObject({ handler: "c1.more", event: { type: "visible", key: null, form: null } })
    expect(document.querySelectorAll("#list li")).toHaveLength(3)
  })

  it("sends the event again when the element leaves the view and comes back", async () => {
    await mount(list(["a"]))
    const more = document.getElementById("more")
    inView.set(more, false)

    respond(list(["a", "b"]))
    let done = nextDone()
    view(more, true)
    await done
    view(more, false)

    respond(list(["a", "b", "c"]))
    done = nextDone()
    view(more, true)
    await done

    expect(fetch).toHaveBeenCalledTimes(2)
    expect(document.querySelectorAll("#list li")).toHaveLength(4)
  })

  it("loads until the update does not move the element while it stays in view", async () => {
    await mount(list(["a"]))
    const more = document.getElementById("more")

    respond(list(["a", "b"]))
    respond(list(["a", "b", "c"]))
    respond(list(["a", "b", "c"]))
    const third = new Promise((resolve) => {
      let n = 0
      window.addEventListener("phem:done", function count(e) {
        if (++n < 3) return
        window.removeEventListener("phem:done", count)
        resolve(e)
      })
    })
    view(more, true)
    await third
    await new Promise((resolve) => setTimeout(resolve, 20))

    // The third update changed nothing: no fourth event.
    expect(fetch).toHaveBeenCalledTimes(3)
    expect(document.getElementById("more")).toBe(more)
    expect(document.querySelectorAll("#list li")).toHaveLength(4)
  })

  it("does not send the event again after a failed update", async () => {
    vi.spyOn(console, "error").mockImplementation(() => {})
    window.addEventListener("phem:error", (e) => e.preventDefault(), { once: true })
    await mount(list(["a"]))
    fetch.mockResolvedValueOnce(new Response("Error", { status: 500 }))
    const done = nextDone()
    view(document.getElementById("more"), true)
    expect((await done).detail.ok).toBe(false)
    await new Promise((resolve) => setTimeout(resolve, 20))

    expect(fetch).toHaveBeenCalledTimes(1)
  })

  it("watches an element that a morph shows, and stops for an element that it removes", async () => {
    // The observer of the `<Suspense>` boundaries only.
    await mount(`<button data-phem-on-click="c1.open">Open</button>`)
    expect(observers).toBe(1)

    respond(`<button data-phem-on-click="c1.open">Open</button>${list(["a"])}`)
    let done = nextDone()
    click("button")
    await done
    const more = document.getElementById("more")
    expect(observer.observed.has(more)).toBe(true)

    respond(`<button data-phem-on-click="c1.open">Open</button>${list(["a"], false)}`)
    done = nextDone()
    click("button")
    await done

    expect(observer.observed.size).toBe(0)
  })

  it("does not load again when the update adds items after the element", async () => {
    // A trigger above the items: the older items go after it, so it does not move.
    const chat = (items) => `<div id="chat"><p id="older" data-phem-on-visible="c1.older">Loading…</p><ul>${items.map((i) => `<li>${i}</li>`).join("")}</ul></div>`
    await mount(chat(["c"]))
    respond(chat(["b", "c"]))
    const done = nextDone()
    view(document.getElementById("older"), true)
    await done
    await new Promise((resolve) => setTimeout(resolve, 20))

    expect(fetch).toHaveBeenCalledTimes(1)
  })

  it("lets a listener of phem:before-queue drop the event: resume() does not send it", async () => {
    await mount(list(["a"]))
    const types = []
    let resume
    const cancel = (e) => {
      types.push(e.detail.type)
      resume = e.detail.resume
      e.preventDefault()
    }
    document.addEventListener("phem:before-queue", cancel)
    view(document.getElementById("more"), true)
    await new Promise((resolve) => setTimeout(resolve, 0))
    document.removeEventListener("phem:before-queue", cancel)
    resume()
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(types).toEqual(["visible"])
    expect(fetch).not.toHaveBeenCalled()
  })

  it("drops the event under a phem-confirm that did not connect, and logs when it does not connect", async () => {
    await mount(`<div data-controller="phem-confirm">${list(["a"])}</div>`)
    const confirm = vi.fn(() => true)
    vi.stubGlobal("confirm", confirm)
    const error = vi.spyOn(console, "error").mockImplementation(() => {})
    const dropped = vi.fn()
    window.addEventListener("phem:drop", dropped)
    onTestFinished(() => {
      window.removeEventListener("phem:drop", dropped)
      vi.useRealTimers()
      application.unload("phem-confirm")
    })
    vi.useFakeTimers()

    view(document.getElementById("more"), true)
    await vi.advanceTimersByTimeAsync(ASK_WAIT - 1)
    expect(error).not.toHaveBeenCalled()

    await vi.advanceTimersByTimeAsync(1)
    expect(error).toHaveBeenCalledTimes(1)
    expect(error).toHaveBeenCalledWith(expect.stringMatching(/phem-confirm did not connect in 5 s: is "confirm" enabled in assets\/controllers\.json\? its onVisible and onPoll events drop/), document.querySelector('[data-controller="phem-confirm"]'))

    // The file of the controller loads: no question for an event that cannot go.
    application.register("phem-confirm", PhemConfirmController)
    await vi.advanceTimersByTimeAsync(0)

    expect(confirm).not.toHaveBeenCalled()
    expect(dropped).not.toHaveBeenCalled()
    expect(fetch).not.toHaveBeenCalled()
  })

  it("logs nothing for a dropped event when the phem-confirm controller connects in time", async () => {
    await mount(`<div data-controller="phem-confirm">${list(["a"])}</div>`)
    const error = vi.spyOn(console, "error").mockImplementation(() => {})
    onTestFinished(() => {
      vi.useRealTimers()
      application.unload("phem-confirm")
    })
    vi.useFakeTimers()

    view(document.getElementById("more"), true)
    await vi.advanceTimersByTimeAsync(0)
    application.register("phem-confirm", PhemConfirmController)
    await vi.advanceTimersByTimeAsync(ASK_WAIT)

    expect(error).not.toHaveBeenCalled()
    expect(fetch).not.toHaveBeenCalled()
  })

  it("does not watch the elements again after the controller disconnects", async () => {
    await mount(`<button data-phem-on-click="c1.open">Open</button>`)
    let reply
    fetch.mockImplementationOnce(() => new Promise((resolve) => (reply = resolve)))
    click("button")
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(1))
    const root = document.getElementById("phem-root")
    root.removeAttribute("data-controller")
    await new Promise((resolve) => setTimeout(resolve, 0))

    reply(new Response(JSON.stringify(answer(list(["a"]))), { status: 200, headers: { "Content-Type": "application/json" } }))
    await new Promise((resolve) => setTimeout(resolve, 20))

    // The response renders nothing: the controller is gone, and no observer starts.
    expect(observers).toBe(1)
  })
})

describe("the onPoll event", () => {
  const sent = (call = 0) => JSON.parse(fetch.mock.calls[call][1].body)
  const status = (text, interval = 20) => `<span id="status" data-phem-on-poll="c1.refresh"${interval ? ` data-phem-poll="${interval}"` : ""}>${text}</span>`
  const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms))
  const hide = (hidden) => {
    Object.defineProperty(document, "hidden", { configurable: true, get: () => hidden })
    document.dispatchEvent(new Event("visibilitychange"))
  }

  // The tests of the period run on a fake clock: a slow machine does not change the times.
  const fakeClock = () => vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout", "performance"] })
  const mountOnClock = async (markup) => {
    const mounted = mount(markup)
    await vi.advanceTimersByTimeAsync(0)
    await mounted
  }
  // Counts the events that ended (`phem:done`), until the end of the test.
  const doneCount = () => {
    const count = { ended: 0 }
    const listening = new AbortController()
    window.addEventListener("phem:done", () => count.ended++, { signal: listening.signal })
    onTestFinished(() => listening.abort())

    return count
  }
  // Runs the timers that are due now until `ended` events ended: the clock does not move. A real
  // turn of the event loop (setImmediate is not fake) reads the body of the answer.
  const settle = async (count, ended) => {
    while (count.ended < ended) {
      await new Promise((resolve) => setImmediate(resolve))
      await vi.advanceTimersByTimeAsync(0)
    }
  }

  afterEach(() => {
    delete document.hidden
    vi.useRealTimers()
  })

  it("sends the event at the interval of phem:poll", async () => {
    fakeClock()
    // The last answer stops the poll: a next poll would have no answer.
    respond(status("Running"))
    respond(status("Done", 0))
    await mountOnClock(status("Waiting"))
    await vi.advanceTimersByTimeAsync(19)
    expect(fetch).not.toHaveBeenCalled()

    await vi.advanceTimersByTimeAsync(1)
    expect(fetch).toHaveBeenCalledTimes(1)
    await vi.waitFor(() => expect(document.getElementById("status")?.textContent).toBe("Done"))

    expect(fetch).toHaveBeenCalledTimes(2)
    expect(sent(0)).toMatchObject({ handler: "c1.refresh", event: { type: "poll" } })
    expect(sent(1).event.type).toBe("poll")
  })

  it("stops while the tab is hidden, and polls at once when it is visible again", async () => {
    await mount(status("Waiting", 50))
    hide(true)
    await wait(80)
    expect(fetch).not.toHaveBeenCalled()

    respond(status("Done", 50))
    const done = nextDone()
    hide(false)
    await done

    expect(fetch).toHaveBeenCalledTimes(1)
    expect(document.getElementById("status").textContent).toBe("Done")
  })

  it("keeps the period of phem:poll when the server is slow", async () => {
    // The first poll takes 60 ms. The next poll starts 100 ms after the start of the first poll,
    // not 100 ms after its end.
    fakeClock()
    const starts = []
    const json = (markup) => new Response(JSON.stringify(answer(markup)), { status: 200, headers: { "Content-Type": "application/json" } })
    fetch.mockImplementationOnce(() => {
      starts.push(performance.now())
      return new Promise((resolve) => setTimeout(() => resolve(json(status("Running", 100))), 60))
    })
    fetch.mockImplementationOnce(() => {
      starts.push(performance.now())
      return Promise.resolve(json(status("Done", 0)))
    })
    const done = doneCount()
    await mountOnClock(status("Waiting", 100))
    await vi.advanceTimersByTimeAsync(160)
    await settle(done, 1)
    await vi.advanceTimersByTimeAsync(40)
    await settle(done, 2)

    expect(starts[1] - starts[0]).toBe(100)
    expect(document.getElementById("status").textContent).toBe("Done")
  })

  it("sends the next poll at the end of a poll that takes longer than its interval", async () => {
    // The first poll takes 240 ms, more than the interval (100 ms). The times are of the real clock,
    // so the test measures from the end of the first poll, with a margin of one interval.
    const starts = []
    let end = 0
    const json = (markup) => new Response(JSON.stringify(answer(markup)), { status: 200, headers: { "Content-Type": "application/json" } })
    fetch.mockImplementationOnce(() => {
      starts.push(performance.now())
      return new Promise((resolve) =>
        setTimeout(() => {
          end = performance.now()
          resolve(json(status("Running", 100)))
        }, 240),
      )
    })
    fetch.mockImplementationOnce(() => {
      starts.push(performance.now())
      return Promise.resolve(json(status("Done", 0)))
    })
    await mount(status("Waiting", 100))
    await vi.waitFor(() => expect(document.getElementById("status").textContent).toBe("Done"), { timeout: 5000 })

    // At the end of the first poll, not one more interval after it.
    expect(starts[1]).toBeGreaterThanOrEqual(end)
    expect(starts[1] - end).toBeLessThan(100)
  })

  it("does not send a poll while the last poll runs", async () => {
    let reply
    fetch.mockImplementationOnce(() => new Promise((resolve) => (reply = resolve)))
    await mount(status("Waiting", 10))
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(1))
    // The server is slow: no other poll waits in the queue.
    await wait(50)
    expect(fetch).toHaveBeenCalledTimes(1)

    respond(status("Done", 0))
    reply(new Response(JSON.stringify(answer(status("Running", 10))), { status: 200, headers: { "Content-Type": "application/json" } }))
    await vi.waitFor(() => expect(document.getElementById("status").textContent).toBe("Done"))

    expect(fetch).toHaveBeenCalledTimes(2)
  })

  it("polls again after a failed poll", async () => {
    vi.spyOn(console, "error").mockImplementation(() => {})
    const quiet = (e) => e.preventDefault()
    window.addEventListener("phem:error", quiet)
    fetch.mockResolvedValueOnce(new Response("Error", { status: 500 }))
    respond(status("Done", 0))
    await mount(status("Waiting", 10))
    await vi.waitFor(() => expect(document.getElementById("status").textContent).toBe("Done"))
    window.removeEventListener("phem:error", quiet)

    expect(fetch).toHaveBeenCalledTimes(2)
  })

  it("stops when the morph removes the interval", async () => {
    respond(status("Done", 0))
    await mount(status("Running"))
    await vi.waitFor(() => expect(document.getElementById("status").textContent).toBe("Done"))
    await wait(60)

    expect(fetch).toHaveBeenCalledTimes(1)
  })

  it("does not poll an element with no interval", async () => {
    await mount(status("Waiting", 0))
    await wait(40)

    expect(fetch).not.toHaveBeenCalled()
  })
})

describe("the key filters and the event modifiers", () => {
  const markup = `<textarea id="draft" data-phem-on-keydown="c1.send" data-phem-key-filter="ctrl+Enter Escape ?"></textarea>
    <div id="row" data-phem-on-click="c1.open">
      <span id="subject">Hello</span>
      <button id="star" type="button" data-phem-on-click="c1.star" data-phem-stop><i id="icon">★</i></button>
      <span id="tags" data-phem-stop>Tags</span>
    </div>
    <a id="link" href="#link" data-phem-on-click="c1.open" data-phem-prevent><span id="label">Open</span></a>`

  async function mountKeys() {
    await mount(markup)
    const root = document.getElementById("phem-root")
    root.setAttribute("data-action", `${root.getAttribute("data-action")} keydown->phem#dispatch`)
    await new Promise((resolve) => setTimeout(resolve, 0))
  }

  function press(key, init = {}) {
    const event = new KeyboardEvent("keydown", { key, bubbles: true, cancelable: true, ...init })
    document.getElementById("draft").dispatchEvent(event)
    return event
  }

  const handlers = () => fetch.mock.calls.map(([, init]) => JSON.parse(init.body)).map((b) => `${b.handler} ${b.event.key ?? ""}`.trim())

  it("sends only the keys of phem:key, with their modifiers", async () => {
    await mountKeys()
    respond(markup)
    respond(markup)
    respond(markup)

    const enter = press("Enter")
    press("Enter", { shiftKey: true, ctrlKey: true })
    press("a", { ctrlKey: true })
    let done = nextDone()
    press("Enter", { ctrlKey: true })
    await done
    done = nextDone()
    press("Escape")
    await done
    // Shift is free for a character that is not a letter.
    done = nextDone()
    press("?", { shiftKey: true })
    await done

    expect(enter.defaultPrevented).toBe(false)
    expect(handlers()).toEqual(["c1.send Enter", "c1.send Escape", "c1.send ?"])
  })

  it("sends no key of an input method that composes a word", async () => {
    await mountKeys()
    respond(markup)

    // The Enter that chooses a word: Safari sends no isComposing, only the key code 229.
    press("Enter", { ctrlKey: true, isComposing: true })
    press("Enter", { ctrlKey: true, keyCode: 229 })
    const done = nextDone()
    press("Escape")
    await done

    expect(handlers()).toEqual(["c1.send Escape"])
  })

  it("keeps the click of a phem:stop element from the handlers around it", async () => {
    await mountKeys()
    respond(markup)
    respond(markup)

    let done = nextDone()
    click("#icon")
    await done
    // No handler in the stopped element: no event.
    click("#tags")
    done = nextDone()
    click("#subject")
    await done

    expect(handlers()).toEqual(["c1.star", "c1.open"])
  })

  it("cancels the default action of the event of a phem:prevent element", async () => {
    await mountKeys()
    respond(markup)

    const done = nextDone()
    const event = new MouseEvent("click", { bubbles: true, cancelable: true })
    document.getElementById("label").dispatchEvent(event)
    await done

    expect(event.defaultPrevented).toBe(true)
    expect(handlers()).toEqual(["c1.open"])
  })
})

describe("the fields of a form with no phem:bind", () => {
  // The markup of a Symfony form. A PasswordType renders no value. `touched` lists the fields
  // that the server marks.
  const form = ({ email = "", city = "", error = "", touched = [], extra = "" } = {}) => {
    const mark = (name) => (touched.includes(name) ? " data-phem-touched" : "")
    return `<form data-phem-on-change="c1.validate" data-phem-on-submit="c1.save">
      <input type="email" name="a[email]" value="${email}"${mark("email")}>${error ? `<p>${error}</p>` : ""}
      <input type="password" name="a[password]"${mark("password")}>
      <input type="text" name="a[city]" value="${city}"${mark("city")}>
      <input type="checkbox" name="a[tags][]" value="x"${mark("tags")}>
      <button type="button" data-phem-on-click="c1.addPhone">Add a phone</button>
      ${extra}
    </form>`
  }

  async function mountForm(markup) {
    await mount(markup, 'data-phem-debounce-value="0"')
    const root = document.getElementById("phem-root")
    root.setAttribute("data-action", `${root.getAttribute("data-action")} input->phem#dispatch keydown->phem#dispatch`)
    await new Promise((resolve) => setTimeout(resolve, 0))
  }

  function respondLater(markup) {
    let resolve
    fetch.mockImplementationOnce(() => new Promise((r) => (resolve = r)))
    return () => resolve(new Response(JSON.stringify({ streams: `<turbo-stream action="replace" method="morph" targets="[data-phem-c=c1]"><template><phem-c data-phem-c="c1">${markup}</phem-c></template></turbo-stream>`, changes: {}, signature: "s2" }), { status: 200, headers: { "Content-Type": "application/json" } }))
  }

  const field = (name) => document.querySelector(`[name="a[${name}]"]`)
  const body = (call = 0) => JSON.parse(fetch.mock.calls[call][1].body)
  const sent = (call = 0) => JSON.parse(fetch.mock.calls[call][1].body).event

  function type(input, value) {
    input.focus()
    input.value = value
    input.dispatchEvent(new Event("input", { bubbles: true }))
  }

  it("sends each key of a text field to the onChange of the form, with the fields and the touched fields", async () => {
    await mountForm(form({ touched: ["city"] }))
    respond(form({ email: "ada", error: "Not valid.", touched: ["email", "city"] }))
    const done = nextDone()
    type(field("email"), "ada")
    await done

    expect(fetch).toHaveBeenCalledTimes(1)
    expect(sent()).toMatchObject({ type: "input", form: [["a[email]", "ada"], ["a[password]", ""], ["a[city]", ""]], touched: ["a[email]", "a[city]"] })
    expect(sent().files).toBeUndefined()
    // The change event of the text field when it loses the focus sends nothing.
    field("email").dispatchEvent(new Event("change", { bubbles: true }))
    await new Promise((resolve) => setTimeout(resolve, 20))
    expect(fetch).toHaveBeenCalledTimes(1)
  })

  it("sends the event of a form with phem:debounce blur when the user leaves a field", async () => {
    await mountForm(form().replace("<form ", '<form data-phem-debounce="blur" '))
    respond(form({ email: "ada", touched: ["email"] }))
    const done = nextDone()
    type(field("email"), "ad")
    type(field("email"), "ada")
    await new Promise((resolve) => setTimeout(resolve, 20))
    expect(fetch).not.toHaveBeenCalled()

    field("city").focus()
    await done

    expect(fetch).toHaveBeenCalledTimes(1)
    expect(sent()).toMatchObject({ type: "input", touched: ["a[email]"] })
  })

  it("sends one event for a checkbox", async () => {
    await mountForm(form())
    respond(form({ touched: ["tags"] }))
    const done = nextDone()
    document.querySelector('[name="a[tags][]"]').click()
    await done
    await new Promise((resolve) => setTimeout(resolve, 20))

    expect(fetch).toHaveBeenCalledTimes(1)
    expect(sent()).toMatchObject({ type: "change", touched: ["a[tags][]"] })
  })

  it("sends the fields of the form with the click of a button in it", async () => {
    await mountForm(form())
    field("email").value = "ada@example.com"
    respond(form({ email: "ada@example.com" }))
    const done = nextDone()
    document.querySelector("button").click()
    await done

    expect(sent()).toMatchObject({ type: "click", form: [["a[email]", "ada@example.com"], ["a[password]", ""], ["a[city]", ""]], touched: [] })
  })

  it("sends no touched fields with a submit", async () => {
    await mountForm(form({ touched: ["email"] }))
    respond(form())
    const done = nextDone()
    document.querySelector("form").requestSubmit()
    await done

    expect(sent().type).toBe("submit")
    expect(sent().touched).toBeUndefined()
  })

  it("keeps the values that the user changes while the request runs, and their marks", async () => {
    await mountForm(form())
    const answer = respondLater(form({ email: "ada", error: "Not valid.", touched: ["email"] }))
    const done = nextDone()
    type(field("email"), "ada")
    await vi.waitFor(() => expect(fetch).toHaveBeenCalled())
    // The user goes on in the next field. Its event waits for the first one.
    field("city").value = "Paris"
    field("city").setAttribute("data-phem-touched", "")
    field("email").value = "ada@example.com"
    respond(form({ email: "ada@example.com", city: "Paris", touched: ["email", "city"] }))
    answer()
    await done

    expect(field("email").value).toBe("ada@example.com")
    expect(field("city").value).toBe("Paris")
    expect(field("city").hasAttribute("data-phem-touched")).toBe(true)
    expect(document.querySelector("p").textContent).toBe("Not valid.")
  })

  it("keeps the value of the focused text field that the server changes, but not after a submit", async () => {
    await mountForm(form())
    respond(form({ city: "New", touched: ["city"] }))
    let done = nextDone()
    type(field("city"), "New ")
    await done

    // The form trims the value: the user is still typing.
    expect(field("city").value).toBe("New ")

    respond(form())
    done = nextDone()
    document.querySelector("form").requestSubmit()
    await done

    // A new form.
    expect(field("city").value).toBe("")
  })

  it("sets the value that the server changes in a field that the user did not change", async () => {
    await mountForm(form())
    respond(form({ email: "ada", city: "Paris", touched: ["email"] }))
    const done = nextDone()
    type(field("email"), "ada")
    await done

    expect(field("city").value).toBe("Paris")
  })

  it("keeps the value of a touched password that the server renders with no value", async () => {
    await mountForm(form())
    respond(form({ city: "Paris", touched: ["city", "password"] }))
    let done = nextDone()
    field("password").value = "secret123"
    field("password").setAttribute("data-phem-touched", "")
    type(field("city"), "Paris")
    await done

    expect(field("password").value).toBe("secret123")

    // A new form has no mark: the password goes.
    respond(form())
    done = nextDone()
    document.querySelector("form").requestSubmit()
    await done

    expect(field("password").value).toBe("")
  })

  it("keeps the value of a touched password that the client shows as a text field", async () => {
    await mountForm(form())
    respond(form({ city: "Paris", touched: ["city", "password"] }))
    const done = nextDone()
    // `phem-reveal` shows the password: the field is a text field until the morph.
    field("password").type = "text"
    field("password").value = "secret123"
    field("password").setAttribute("data-phem-touched", "")
    type(field("city"), "Paris")
    await done

    expect(field("password").value).toBe("secret123")
  })

  it("sets the value of the server render in a focused controlled input", async () => {
    // A field with no mark of the server: not a field of a Symfony form with live validation.
    await mountForm(form())
    respond(form({ city: "NEW" }))
    const done = nextDone()
    type(field("city"), "new")
    await done

    expect(field("city").value).toBe("NEW")
  })

  it("sends the newest fields when the event leaves after a wait", async () => {
    await mountForm(form())
    const answer = respondLater(form({ email: "ada", touched: ["email"] }))
    let done = nextDone()
    type(field("email"), "ada")
    await vi.waitFor(() => expect(fetch).toHaveBeenCalled())
    // The click waits for the first event, and the user types in the city.
    document.querySelector("button").click()
    field("city").value = "Paris"
    respond(form({ email: "ada", city: "Paris", touched: ["email"] }))
    answer()
    await done
    done = nextDone()
    await done

    expect(fetch).toHaveBeenCalledTimes(2)
    expect(sent(1)).toMatchObject({ type: "click", form: [["a[email]", "ada"], ["a[password]", ""], ["a[city]", "Paris"]] })
    expect(field("city").value).toBe("Paris")
  })

  it("lets a phem:live field send its own events in a form with onChange", async () => {
    await mountForm(form({ extra: '<input name="a[nick]" data-phem-bind="c1.nick" data-phem-live value="">' }))
    respond(form())
    const done = nextDone()
    type(field("nick"), "ada")
    await done

    expect(body().handler).toBeNull()
    expect(body().bound).toEqual({ "c1.nick": "ada" })
  })

  it("does not touch a field when the change is cancelled", async () => {
    await mountForm(form())
    const box = document.querySelector('[name="a[tags][]"]')
    const cancel = (e) => e.preventDefault()
    window.addEventListener("phem:before-queue", cancel)
    box.click()
    window.removeEventListener("phem:before-queue", cancel)

    expect(box.checked).toBe(false)
    expect(box.hasAttribute("data-phem-touched")).toBe(false)
    expect(fetch).not.toHaveBeenCalled()
  })

  it("sends no fields with a key of a field in the form", async () => {
    await mountForm(form({ extra: '<input name="a[q]" data-phem-on-keydown="c1.press">' }))
    respond(form())
    const done = nextDone()
    field("q").dispatchEvent(new KeyboardEvent("keydown", { key: "a", bubbles: true }))
    await done

    expect(sent()).toMatchObject({ type: "keydown", form: null })
    expect(sent().touched).toBeUndefined()
  })
})

describe("phem:queue, phem:send, phem:receive and phem:done", () => {
  it("dispatches them on the element that sent the event, phem:receive before the morph and phem:done after it", async () => {
    await mount(`<button id="star" data-phem-on-click="c1.star">Star</button>`)
    const events = []
    const button = document.getElementById("star")
    button.addEventListener("phem:queue", (e) => events.push(["queue", e.detail, fetch.mock.calls.length]))
    button.addEventListener("phem:send", (e) => events.push(["send", e.detail, fetch.mock.calls.length]))
    button.addEventListener("phem:receive", (e) => events.push(["receive", e.detail, e.target.textContent]))
    button.addEventListener("phem:done", (e) => events.push(["done", e.detail, e.target.textContent]))
    respond(`<button id="star" data-phem-on-click="c1.star">Unstar</button>`)
    const done = nextDone()
    click("#star")
    await done

    expect(events).toEqual([
      ["queue", { handler: "c1.star", id: 1, type: "click" }, 0],
      ["send", { handler: "c1.star", ids: [1] }, 0],
      ["receive", { handler: "c1.star", ids: [1] }, "Star"],
      ["done", { handler: "c1.star", ids: [1], ok: true, status: 200 }, "Unstar"],
    ])
  })

  it("dispatches phem:queue in the dispatch of the DOM event, also when the event waits for another event", async () => {
    await mount(`<button id="star" data-phem-on-click="c1.star">Star</button>`)
    const queued = []
    document.getElementById("star").addEventListener("phem:queue", () => queued.push(fetch.mock.calls.length))
    respond(`<button id="star" data-phem-on-click="c1.star">Star</button>`)
    respond(`<button id="star" data-phem-on-click="c1.star">Star</button>`)
    const first = nextDone()
    click("#star")
    click("#star")

    expect(queued).toEqual([0, 0])
    await first
    await nextDone()
  })

  it("gives the ids of the DOM events that a debounced event carries", async () => {
    await mount(`<button id="star" data-phem-on-click="c1.star" data-phem-debounce="20">Star</button>`)
    const queued = []
    document.getElementById("star").addEventListener("phem:queue", (e) => queued.push(e.detail.id))
    respond(`<button id="star" data-phem-on-click="c1.star" data-phem-debounce="20">Star</button>`)
    const done = nextDone()
    click("#star")
    click("#star")

    expect(queued).toEqual([1, 2])
    expect((await done).detail.ids).toEqual([1, 2])
    expect(fetch).toHaveBeenCalledTimes(1)
  })

  it("drops a debounced event when its element leaves the page while it waits", async () => {
    await mount(`<div id="item"><button id="star" data-phem-on-click="c1.star" data-phem-debounce="20">Star</button></div>`)
    const dropped = new Promise((resolve) => document.addEventListener("phem:drop", resolve, { once: true }))
    click("#star")
    // A push removes the item (another user deleted it): the handler id can belong to another
    // component now.
    document.getElementById("item").remove()

    expect((await dropped).detail).toEqual({ handler: "c1.star", ids: [1] })
    expect(fetch).not.toHaveBeenCalled()
  })

  it("drops a held event that the listener of phem:before-queue drops", async () => {
    await mount(`<button id="star" data-phem-on-click="c1.star">Star</button>`)
    const button = document.getElementById("star")
    let signal = null
    button.addEventListener("phem:before-queue", (e) => {
      e.preventDefault()
      signal = e.detail.signal
      e.detail.drop()
      e.detail.resume()
    }, { once: true })
    const dropped = new Promise((resolve) => button.addEventListener("phem:drop", resolve, { once: true }))
    click("#star")

    expect((await dropped).detail).toEqual({ handler: "c1.star" })
    expect(signal.aborted).toBe(true)
    await new Promise((resolve) => setTimeout(resolve, 10))
    expect(fetch).not.toHaveBeenCalled()
  })

  it("dispatches phem:done with no status for a live field with nothing to send", async () => {
    await mount(`<input id="on" type="checkbox" data-phem-bind="c1.on" data-phem-live>`)
    const done = nextDone()
    document.getElementById("on").dispatchEvent(new Event("change", { bubbles: true }))

    expect((await done).detail).toEqual({ handler: "c1.on", ids: [1], ok: true, status: null })
    expect(fetch).not.toHaveBeenCalled()
  })

  it("dispatches phem:done with ok false when the render of the answer fails", async () => {
    await mount(`<button id="star" data-phem-on-click="c1.star">Star</button>`, "data-phem-transition")
    vi.stubGlobal("matchMedia", () => ({ matches: false }))
    document.startViewTransition = ({ update }) => ({ updateCallbackDone: Promise.resolve().then(update), ready: Promise.resolve() })
    vi.spyOn(console, "error").mockImplementation(() => {})
    const fail = (e) => (e.detail.render = () => Promise.reject(new Error("render")))
    document.addEventListener("turbo:before-stream-render", fail, { once: true })
    respond(`<button id="star" data-phem-on-click="c1.star">Unstar</button>`)
    const done = nextDone()
    click("#star")

    try {
      expect((await done).detail).toEqual({ handler: "c1.star", ids: [1], ok: false, status: 200 })
    } finally {
      delete document.startViewTransition
    }
  })

  it("morphs the page when the browser skips the view transition", async () => {
    await mount(`<button id="star" data-phem-on-click="c1.star">Star</button>`, "data-phem-transition")
    vi.stubGlobal("matchMedia", () => ({ matches: false }))
    // Vitest fails the test on an unhandled rejection of `ready`.
    document.startViewTransition = ({ update }) => ({ updateCallbackDone: Promise.resolve().then(update), ready: Promise.reject(new DOMException("Skipped", "AbortError")) })
    respond(`<button id="star" data-phem-on-click="c1.star">Unstar</button>`)
    const done = nextDone()
    click("#star")

    try {
      expect((await done).detail).toEqual({ handler: "c1.star", ids: [1], ok: true, status: 200 })
      expect(document.getElementById("star").textContent).toBe("Unstar")
    } finally {
      delete document.startViewTransition
    }
  })

  it("dispatches phem:done on the root of the component when the morph removed the element", async () => {
    await mount(`<ul><li id="row-1"><button data-phem-on-click="c1.remove">Delete</button></li></ul>`)
    respond(`<ul></ul>`)
    const done = nextDone()
    click("#row-1 button")
    const event = await done

    expect(event.target.getAttribute("data-phem-c")).toBe("c1")
    expect(event.detail).toEqual({ handler: "c1.remove", ids: [1], ok: true, status: 200 })
  })

  it("lets a Stimulus action change the page before the event, and undo it on a failure", async () => {
    await mount(`<ul><li id="row-1" data-phem-client="hidden"><button data-phem-on-click="c1.remove">Delete</button></li></ul>`)
    const row = document.getElementById("row-1")
    const button = row.querySelector("button")
    // As `data-action="optimistic#hide phem:done->optimistic#show"`: the listener of the button
    // runs before the listener of the root element.
    button.addEventListener("click", () => (row.hidden = true))
    button.addEventListener("phem:done", () => (row.hidden = false))
    let hiddenOnSend = null
    button.addEventListener("phem:send", () => (hiddenOnSend = row.hidden))
    let received = false
    button.addEventListener("phem:receive", () => (received = true))
    vi.spyOn(console, "error").mockImplementation(() => {})
    window.addEventListener("phem:error", (e) => e.preventDefault(), { once: true })
    fetch.mockResolvedValueOnce(new Response("Error", { status: 500 }))
    const done = nextDone()
    button.click()
    const event = await done

    expect(hiddenOnSend).toBe(true)
    expect(received).toBe(false)
    expect(event.detail).toEqual({ handler: "c1.remove", ids: [1], ok: false, status: 500 })
    expect(row.hidden).toBe(false)
  })

  it("dispatches phem:done with a 429 for a rate limit", async () => {
    await mount(`<button data-phem-on-click="c1.star">Star</button>`)
    vi.spyOn(console, "warn").mockImplementation(() => {})
    fetch.mockResolvedValueOnce(new Response("", { status: 429 }))
    const done = nextDone()
    click("button")

    expect((await done).detail).toEqual({ handler: "c1.star", ids: [1], ok: false, status: 429 })
  })

  it("dispatches phem:done with no status for a network error", async () => {
    await mount(`<button data-phem-on-click="c1.star">Star</button>`, 'data-phem-retries-value="0"')
    vi.spyOn(console, "error").mockImplementation(() => {})
    window.addEventListener("phem:error", (e) => e.preventDefault(), { once: true })
    fetch.mockRejectedValueOnce(new TypeError("Failed to fetch"))
    const done = nextDone()
    click("button")

    expect((await done).detail).toEqual({ handler: "c1.star", ids: [1], ok: false, status: null })
  })

  it("stops the wait for an answer that does not come, tries no more, and the queue goes on", async () => {
    await mount(`<button data-phem-on-click="c1.star">Star</button>`, 'data-phem-timeout-value="20" data-phem-retry-delay-value="0"')
    vi.spyOn(console, "error").mockImplementation(() => {})
    window.addEventListener("phem:error", (e) => e.preventDefault(), { once: true })
    // A server that never answers: only the signal of the timeout ends the request.
    fetch.mockImplementationOnce((url, { signal }) => new Promise((resolve, reject) => signal.addEventListener("abort", () => reject(signal.reason))))
    const done = nextDone()
    click("button")

    expect((await done).detail).toEqual({ handler: "c1.star", ids: [1], ok: false, status: null })
    expect(fetch).toHaveBeenCalledOnce()
    respond(`<button data-phem-on-click="c1.star">Starred</button>`)
    const next = nextDone()
    click("button")
    expect((await next).detail.ok).toBe(true)
  })

  it("fails at once for a Retry-After that is too long, with no new try", async () => {
    await mount(`<button data-phem-on-click="c1.star">Star</button>`)
    vi.spyOn(console, "error").mockImplementation(() => {})
    window.addEventListener("phem:error", (e) => e.preventDefault(), { once: true })
    fetch.mockResolvedValueOnce(new Response("Maintenance", { status: 503, headers: { "Retry-After": "3600" } }))
    const done = nextDone()
    click("button")

    expect((await done).detail).toEqual({ handler: "c1.star", ids: [1], ok: false, status: 503 })
    expect(fetch).toHaveBeenCalledOnce()
  })

  it("dispatches phem:done with the URL for a redirect, before the visit", async () => {
    await mount(`<button data-phem-on-click="c1.add">Add</button>`)
    const events = []
    for (const name of ["send", "receive", "done"]) window.addEventListener(`phem:${name}`, (e) => events.push([name, e.detail, Turbo.visit.mock.calls.length]))
    fetch.mockResolvedValueOnce(new Response(JSON.stringify({ redirect: "/bag" }), { status: 200 }))
    const done = nextDone()
    click("button")
    await done

    expect(events).toEqual([
      ["send", { handler: "c1.add", ids: [1] }, 0],
      ["done", { handler: "c1.add", ids: [1], ok: true, status: 200, redirect: "http://localhost:3000/bag" }, 0],
    ])
    expect(Turbo.visit).toHaveBeenCalledExactlyOnceWith("http://localhost:3000/bag")
  })

  it("sends no event while the page leaves for the URL of a redirect", async () => {
    await mount(`<button data-phem-on-click="c1.add">Add</button>`)
    fetch.mockResolvedValueOnce(new Response(JSON.stringify({ redirect: "/bag" }), { status: 200 }))
    const done = nextDone()
    click("button")
    await done

    // The next page loads: a second click would add a second item. An event that goes joins the
    // queue in the dispatch of the click.
    const queued = vi.fn()
    window.addEventListener("phem:queue", queued)
    onTestFinished(() => window.removeEventListener("phem:queue", queued))
    click("button")

    expect(queued).not.toHaveBeenCalled()
    expect(fetch).toHaveBeenCalledTimes(1)
  })

  it("drops the click that waited in the queue for an event that redirected", async () => {
    await mount(`<button data-phem-on-click="c1.pay">Pay</button>`)
    let answer
    fetch.mockImplementationOnce(() => new Promise((resolve) => (answer = resolve)))
    click("button")
    await vi.waitFor(() => expect(answer).toBeDefined())
    // The double click: the second click waits for the first one.
    click("button")

    const dropped = new Promise((resolve) => window.addEventListener("phem:drop", resolve, { once: true }))
    answer(new Response(JSON.stringify({ redirect: "/thanks" }), { status: 200 }))

    expect((await dropped).detail).toEqual({ handler: "c1.pay", ids: [2] })
    expect(fetch).toHaveBeenCalledOnce()
  })

  it("drops a held event that resumes while the page leaves", async () => {
    await mount(`<button id="save" data-phem-on-click="c1.save">Save</button><button id="pay" data-phem-on-click="c1.pay">Pay</button>`)
    let held
    document.getElementById("save").addEventListener("phem:before-queue", (event) => {
      event.preventDefault()
      held = event.detail
    }, { once: true })
    click("#save")
    fetch.mockResolvedValueOnce(new Response(JSON.stringify({ redirect: "/thanks" }), { status: 200 }))
    const done = nextDone()
    click("#pay")
    await done

    const dropped = vi.fn()
    document.getElementById("save").addEventListener("phem:drop", dropped)
    held.resume()

    expect(dropped).toHaveBeenCalledOnce()
    expect(held.signal.aborted).toBe(true)
    expect(fetch).toHaveBeenCalledOnce()
  })

  it("works again when the visit of the redirect keeps the root (a morph refresh of Turbo)", async () => {
    await mount(`<button data-phem-on-click="c1.again">Again</button>`)
    fetch.mockResolvedValueOnce(new Response(JSON.stringify({ redirect: "/" }), { status: 200 }))
    const done = nextDone()
    click("button")
    await done

    // Turbo morphs the page of the same URL: the root stays, and the visit ends.
    document.dispatchEvent(new CustomEvent("turbo:load"))
    respond(`<button data-phem-on-click="c1.again">Again</button>`)
    const next = nextDone()
    click("button")

    expect((await next).detail.ok).toBe(true)
    expect(fetch).toHaveBeenCalledTimes(2)
  })

  it("sends no event while a page of another site loads after a redirect", async () => {
    await mount(`<button data-phem-on-click="c1.pay">Pay</button>`)
    fetch.mockResolvedValueOnce(new Response(JSON.stringify({ redirect: "https://pay.example.com/checkout" }), { status: 200 }))
    const done = nextDone()
    click("button")
    await done

    // The browser unloads the page for the other site, and the page shows until it loads.
    window.dispatchEvent(new Event("beforeunload", { cancelable: true }))
    await new Promise((resolve) => setTimeout(resolve, 0))
    const queued = vi.fn()
    window.addEventListener("phem:queue", queued)
    onTestFinished(() => window.removeEventListener("phem:queue", queued))
    click("button")

    expect(queued).not.toHaveBeenCalled()
  })

  it("works again when a listener of turbo:before-visit cancels the visit of the redirect", async () => {
    await mount(`<button data-phem-on-click="c1.add">Add</button>`)
    Turbo.visit.mockImplementationOnce((url) => document.dispatchEvent(new CustomEvent("turbo:before-visit", { cancelable: true, detail: { url } })))
    const cancel = (event) => event.preventDefault()
    document.addEventListener("turbo:before-visit", cancel)
    onTestFinished(() => document.removeEventListener("turbo:before-visit", cancel))
    fetch.mockResolvedValueOnce(new Response(JSON.stringify({ redirect: "/bag" }), { status: 200 }))
    const done = nextDone()
    click("button")
    await done

    respond(`<button data-phem-on-click="c1.add">Added</button>`)
    const next = nextDone()
    click("button")
    expect((await next).detail.ok).toBe(true)
    expect(fetch).toHaveBeenCalledTimes(2)
  })

  it("works again when the redirect is a download and the page stays", async () => {
    await mount(`<input data-phem-bind="c1.note" data-phem-guard value="a"><button data-phem-on-click="c1.export">Export</button>`)
    fetch.mockResolvedValueOnce(new Response(JSON.stringify({ redirect: "/export.csv" }), { status: 200 }))
    const done = nextDone()
    click("button")
    await done

    // The browser loads the file in place of the page: the page gets `beforeunload`, and stays.
    window.dispatchEvent(new Event("beforeunload", { cancelable: true }))
    await new Promise((resolve) => setTimeout(resolve, 0))
    const input = document.querySelector("input")
    input.value = "b"
    input.dispatchEvent(new Event("input", { bubbles: true }))
    const unload = new Event("beforeunload", { cancelable: true })
    window.dispatchEvent(unload)
    respond(`<input data-phem-bind="c1.note" data-phem-guard value="b"><button data-phem-on-click="c1.export">Export</button>`)
    const next = nextDone()
    click("button")
    await next

    expect(unload.defaultPrevented).toBe(true)
    expect(fetch).toHaveBeenCalledTimes(2)
  })

  it("dispatches phem:done with ok false for a redirect that is not http(s)", async () => {
    await mount(`<button data-phem-on-click="c1.add">Add</button>`)
    vi.spyOn(console, "error").mockImplementation(() => {})
    fetch.mockResolvedValueOnce(new Response(JSON.stringify({ redirect: "javascript:alert(1)" }), { status: 200 }))
    const done = nextDone()
    click("button")

    expect((await done).detail).toEqual({ handler: "c1.add", ids: [1], ok: false, status: 200 })
    expect(Turbo.visit).not.toHaveBeenCalled()
  })

  it("dispatches phem:done with a 409 before it loads the page again", async () => {
    await mount(`<button data-phem-on-click="c1.star">Star</button>`)
    fetch.mockResolvedValueOnce(new Response("", { status: 409 }))
    const done = nextDone()
    click("button")

    expect((await done).detail).toEqual({ handler: "c1.star", ids: [1], ok: false, status: 409 })
    expect(Turbo.visit).toHaveBeenCalledExactlyOnceWith(window.location.href, { action: "replace" })
  })
})

describe("phem:before-queue", () => {
  it("dispatches it on the element of the handler, and a cancel stops the event", async () => {
    await mount(`<input id="star" type="checkbox" data-phem-on-click="c1.star">`)
    const before = []
    const queued = vi.fn()
    const box = document.getElementById("star")
    box.addEventListener("phem:before-queue", (e) => {
      before.push(e.detail)
      e.preventDefault()
    })
    box.addEventListener("phem:queue", queued)

    click("#star")
    await new Promise((resolve) => setTimeout(resolve, 0))

    // The default action of the click does not run: the box stays unchecked.
    expect(before).toEqual([{ handler: "c1.star", type: "click", resume: expect.any(Function), drop: expect.any(Function), signal: expect.any(AbortSignal) }])
    expect(box.checked).toBe(false)
    expect(queued).not.toHaveBeenCalled()
    expect(fetch).not.toHaveBeenCalled()
  })

  it("checks the radio button of the server render again on a cancel", async () => {
    await mount(`<form>
        <input id="small" type="radio" name="size" value="s" data-phem-bind="size" data-phem-on-change="c1.size" checked>
        <input id="large" type="radio" name="size" value="l" data-phem-bind="size" data-phem-on-change="c1.size">
      </form>`)
    document.getElementById("phem-root").addEventListener("phem:before-queue", (e) => e.preventDefault())
    click("#large")

    expect(document.getElementById("small").checked).toBe(true)
    expect(document.getElementById("large").checked).toBe(false)
    expect(document.getElementById("large").classList.contains("phem-dirty")).toBe(false)
    expect(fetch).not.toHaveBeenCalled()
  })

  it("sends the cancelled event later with resume(), with the values of the DOM event", async () => {
    await mount(`<input id="star" type="checkbox" data-phem-on-click="c1.star">`)
    let resume
    const before = vi.fn((e) => {
      e.preventDefault()
      resume = e.detail.resume
    })
    document.getElementById("star").addEventListener("phem:before-queue", before)
    click("#star")
    await new Promise((resolve) => setTimeout(resolve, 0))
    expect(fetch).not.toHaveBeenCalled()

    respond(`<input id="star" type="checkbox" data-phem-on-click="c1.star" checked>`)
    const done = nextDone()
    resume()
    resume()
    await done

    expect(before).toHaveBeenCalledTimes(1)
    expect(fetch).toHaveBeenCalledTimes(1)
    expect(JSON.parse(fetch.mock.calls[0][1].body)).toMatchObject({ handler: "c1.star", event: { type: "click", checked: true } })
  })

  it("sends nothing with resume() when the event was not cancelled", async () => {
    await mount(`<button id="star" data-phem-on-click="c1.star">Star</button>`)
    let resume
    document.getElementById("star").addEventListener("phem:before-queue", (e) => (resume = e.detail.resume))
    respond(`<button id="star" data-phem-on-click="c1.star">Star</button>`)
    const done = nextDone()
    click("#star")
    await done

    resume()
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(fetch).toHaveBeenCalledTimes(1)
  })

  it("undoes the cancel with resume() in the dispatch", async () => {
    await mount(`<input id="star" type="checkbox" data-phem-on-click="c1.star">`)
    document.getElementById("star").addEventListener("phem:before-queue", (e) => {
      e.preventDefault()
      e.detail.resume()
    })
    respond(`<input id="star" type="checkbox" data-phem-on-click="c1.star" checked>`)
    const done = nextDone()
    click("#star")

    // The default action of the click runs: the box stays checked.
    expect(document.getElementById("star").checked).toBe(true)
    await done
    expect(fetch).toHaveBeenCalledTimes(1)
    expect(JSON.parse(fetch.mock.calls[0][1].body)).toMatchObject({ event: { checked: true } })
  })

  it("sends the fields that a listener of phem:before-queue changed", async () => {
    const form = `<form data-phem-on-submit="c1.save"><input type="hidden" name="at" value=""><button id="save">Save</button></form>`
    await mount(form)
    document.getElementById("phem-root").addEventListener("phem:before-queue", () => (document.querySelector('[name="at"]').value = "now"))
    respond(form)
    const done = nextDone()
    click("#save")
    await done

    expect(JSON.parse(fetch.mock.calls[0][1].body).event.form).toEqual([["at", "now"]])
  })

  it("drops a held event when a morph changes its element, and aborts its signal", async () => {
    const markup = `<button id="star" data-phem-on-click="c1.star">Star</button><button id="other" data-phem-on-click="c1.other">Other</button>`
    await mount(markup)
    let detail
    document.getElementById("star").addEventListener("phem:before-queue", (e) => {
      e.preventDefault()
      detail = e.detail
    })
    click("#star")
    expect(detail.signal.aborted).toBe(false)

    // Another event renders the component again: its fiber id can belong to another component now.
    respond(markup)
    const done = nextDone()
    click("#other")
    await done
    detail.resume()
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(detail.signal.aborted).toBe(true)
    expect(fetch).toHaveBeenCalledTimes(1)
  })

  it("drops a held event when a stream removes its element", async () => {
    await mount(`<button id="star" data-phem-on-click="c1.star">Star</button><button id="other" data-phem-on-click="c1.other">Other</button>`)
    let detail
    document.getElementById("star").addEventListener("phem:before-queue", (e) => {
      e.preventDefault()
      detail = e.detail
    })
    click("#star")

    respond("", {}, { streams: `<turbo-stream action="remove" target="star"></turbo-stream>` })
    const done = nextDone()
    click("#other")
    await done
    await new Promise((resolve) => requestAnimationFrame(resolve))

    expect(document.getElementById("star")).toBeNull()
    expect(detail.signal.aborted).toBe(true)
  })

  it("drops the held events when Turbo caches the page, and aborts their signal", async () => {
    await mount(`<button id="star" data-phem-on-click="c1.star">Star</button>`)
    let detail
    document.getElementById("star").addEventListener("phem:before-queue", (e) => {
      e.preventDefault()
      detail = e.detail
    })
    click("#star")

    document.dispatchEvent(new Event("turbo:before-cache"))
    expect(detail.signal.aborted).toBe(true)

    detail.resume()
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(fetch).not.toHaveBeenCalled()
  })

  it("sends nothing with resume() when the element left the page", async () => {
    await mount(`<button id="star" data-phem-on-click="c1.star">Star</button>`)
    let resume
    document.getElementById("star").addEventListener("phem:before-queue", (e) => {
      e.preventDefault()
      resume = e.detail.resume
    })
    click("#star")
    document.getElementById("star").remove()

    resume()
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(fetch).not.toHaveBeenCalled()
  })
})

describe("<Suspense>", () => {
  // The JSON body of a call of fetch().
  const sent = (call) => JSON.parse(fetch.mock.calls[call][1].body)

  it("has no events when the stream of the page failed", async () => {
    const error = vi.spyOn(console, "error").mockImplementation(() => {})
    document.body.innerHTML = `
      <div id="phem-root" data-controller="phem" data-action="click->phem#dispatch" data-phem-streaming data-phem-loading-delay-value="0">
        <phem-c data-phem-c="c1">
          <phem-suspense data-phem-c="b1" data-phem-load="b1.load"><p>Loading…</p></phem-suspense>
          <button data-phem-on-click="c1.star">Star</button>
        </phem-c>
      </div>
      <template data-phem-root-state data-phem-stream-error></template>`
    await new Promise((resolve) => setTimeout(resolve, 0))
    click("button")
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(fetch).not.toHaveBeenCalled()
    expect(error).toHaveBeenCalledWith("[phem] the stream of the page failed: the page has no events")
    expect(document.querySelector("template[data-phem-root-state]")).toBeNull()
    expect(document.getElementById("phem-root").hasAttribute("data-phem-streaming")).toBe(false)
    error.mockRestore()
  })

  // The inline script of the page kept these events while the page streamed (see
  // Phem\Http\EarlyEvents): the e2e tests run the real one.
  function keepEarlyEvents(...events) {
    const kept = events.map(([selector, event]) => {
      const target = document.querySelector(selector)
      target.addEventListener(event.type, (e) => (e.preventDefault(), e.stopImmediatePropagation()), { capture: true, once: true })
      target.dispatchEvent(event)
      const el = target.closest(`[data-phem-on-${event.type}]`) ?? target
      if (event.type === "click") el.setAttribute("aria-busy", "true")
      if (event.type === "click") el.classList.add("phem-loading")

      return { event, target, el }
    })
    vi.stubGlobal("phemEarlyEvents", vi.fn(() => kept))
  }

  const streamedPage = (end) => `
      <div id="phem-root" data-controller="phem" data-action="click->phem#dispatch submit->phem#dispatch change->phem#dispatch" data-phem-streaming data-phem-loading-delay-value="0">
        <phem-c data-phem-c="c1">
          <phem-suspense data-phem-c="b1" data-phem-load="b1.load"><button id="cancel" data-phem-on-click="c1.cancel">Cancel</button></phem-suspense>
          <button id="star" data-phem-on-click="c1.star"><i>Star</i></button>
          <input id="all" type="checkbox" data-phem-on-click="c1.all">
          <form data-phem-on-submit="c1.save"><input name="name" value="Ada"><button name="then" value="list">Save</button></form>
        </phem-c>
      </div>
      <template data-phem-for="b1"><p data-phem-c="b1">Rows 3</p></template>
      ${end}`
  // The end of the stream reached the controller, and it took the early events: an event that it
  // sends for them is on its way after the next task.
  const streamEnded = async () => {
    await vi.waitFor(() => expect(document.querySelector("template[data-phem-root-state]")).toBeNull())
    if (window.phemEarlyEvents?.mock) await vi.waitFor(() => expect(window.phemEarlyEvents).toHaveBeenCalled())
    await new Promise((resolve) => setTimeout(resolve, 0))
  }
  const STREAM_END = `<template data-phem-root-state data-phem-state-value="{}" data-phem-signature-value="s9"></template>`

  it("sends the events of the user that came while the page streamed, in their order", async () => {
    fetch.mockImplementation(async () => new Response(JSON.stringify({ streams: "", changes: {}, signature: "s10" }), { status: 200, headers: { "Content-Type": "application/json" } }))
    document.body.innerHTML = streamedPage(STREAM_END)
    const init = { bubbles: true, cancelable: true }
    keepEarlyEvents(
      ["#star i", new MouseEvent("click", init)],
      ["#star i", new MouseEvent("click", init)],
      ["form", new SubmitEvent("submit", { ...init, submitter: document.querySelector("form button") })],
      ["#all", new MouseEvent("click", init)],
    )
    expect(document.getElementById("all").checked).toBe(false)
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(4))

    expect([0, 1, 2, 3].map((i) => sent(i).handler)).toEqual(["c1.star", "c1.star", "c1.save", "c1.all"])
    expect(sent(0)).toMatchObject({ signature: "s9", state: "{}", event: { type: "click" } })
    expect(sent(2).event.form).toEqual([["name", "Ada"], ["then", "list"]])
    // The copy of the click checks the checkbox before the event reads it.
    expect(sent(3).event.checked).toBe(true)
    expect(document.getElementById("all").checked).toBe(true)
    expect(window.phemEarlyEvents).toHaveBeenCalledTimes(1)
    await vi.waitFor(() => expect(document.querySelector("[aria-busy], .phem-loading")).toBeNull())
  })

  it("drops an early event whose element left with the fallback of its boundary", async () => {
    document.body.innerHTML = streamedPage(STREAM_END)
    keepEarlyEvents(["#cancel", new MouseEvent("click", { bubbles: true, cancelable: true })])
    await streamEnded()

    expect(document.querySelector("[data-phem-c=b1]").textContent).toBe("Rows 3")
    expect(window.phemEarlyEvents).toHaveBeenCalledTimes(1)
    expect(fetch).not.toHaveBeenCalled()
  })

  it("drops an early submit whose button left with the fallback of its boundary", async () => {
    document.body.innerHTML = streamedPage(STREAM_END)
    const form = document.querySelector("form")
    form.append(document.querySelector("phem-suspense"))
    const submitter = Object.assign(document.getElementById("cancel"), { name: "then", value: "delete" })
    keepEarlyEvents(["form", new SubmitEvent("submit", { bubbles: true, cancelable: true, submitter })])
    await streamEnded()

    expect(submitter.isConnected).toBe(false)
    expect(form.isConnected).toBe(true)
    expect(window.phemEarlyEvents).toHaveBeenCalledTimes(1)
    expect(fetch).not.toHaveBeenCalled()
  })

  it("drops the early events when the stream of the page failed", async () => {
    const error = vi.spyOn(console, "error").mockImplementation(() => {})
    onTestFinished(() => error.mockRestore())
    document.body.innerHTML = streamedPage(`<template data-phem-root-state data-phem-stream-error></template>`)
    keepEarlyEvents(["#star", new MouseEvent("click", { bubbles: true, cancelable: true })])
    await streamEnded()

    expect(window.phemEarlyEvents).toHaveBeenCalledTimes(1)
    expect(document.querySelector("[aria-busy], .phem-loading")).toBeNull()
    expect(document.querySelector(".phem-error").textContent).toBe("Something went wrong. Please try again.")
    expect(fetch).not.toHaveBeenCalled()
  })

  // Is the submit prevented? The browser (or Turbo) sends the form when it is not.
  function submit(form, submitter = null) {
    let prevented
    const end = (event) => {
      prevented = event.defaultPrevented
      event.preventDefault()
      event.stopPropagation()
    }
    document.addEventListener("submit", end, { once: true })
    form.dispatchEvent(new SubmitEvent("submit", { bubbles: true, cancelable: true, submitter }))

    return prevented
  }

  it("does not send a form when the stream of the page failed", async () => {
    const error = vi.spyOn(console, "error").mockImplementation(() => {})
    onTestFinished(() => error.mockRestore())
    document.body.innerHTML = streamedPage(`<template data-phem-root-state data-phem-stream-error></template>`)
    await streamEnded()
    const form = document.querySelector("form")
    const button = form.querySelector("button")
    expect(document.querySelector(".phem-error")).toBeNull()

    expect(submit(form, button)).toBe(true)
    expect(document.querySelector(".phem-error")).not.toBeNull()
    expect(fetch).not.toHaveBeenCalled()

    // The form or the button has its own way to submit.
    button.setAttribute("formaction", "/save")
    expect(submit(form, button)).toBe(false)
    button.removeAttribute("formaction")
    form.setAttribute("method", "post")
    expect(submit(form, button)).toBe(true)
    form.setAttribute("method", "GET")
    expect(submit(form, button)).toBe(false)
    button.setAttribute("formmethod", "post")
    expect(submit(form, button)).toBe(true)
    button.removeAttribute("formmethod")

    // The handler of an element around the form.
    form.parentElement.setAttribute("data-phem-on-submit", form.getAttribute("data-phem-on-submit"))
    form.removeAttribute("data-phem-on-submit")
    expect(submit(form, button)).toBe(false)
    form.removeAttribute("method")
    expect(submit(form, button)).toBe(true)
  })

  it("does not send a form on a preview of Turbo", async () => {
    document.documentElement.setAttribute("data-turbo-preview", "")
    onTestFinished(() => document.documentElement.removeAttribute("data-turbo-preview"))
    document.body.innerHTML = streamedPage(STREAM_END)

    // The controller connects after the mutation observer of Stimulus.
    await vi.waitFor(() => expect(submit(document.querySelector("form"))).toBe(true))
    expect(document.querySelector(".phem-error")).toBeNull()
    expect(fetch).not.toHaveBeenCalled()
  })

  it("does not take an element with the name of the script for the early events", async () => {
    const failed = vi.fn((e) => e.preventDefault())
    window.addEventListener("error", failed)
    onTestFinished(() => window.removeEventListener("error", failed))
    vi.stubGlobal("phemEarlyEvents", document.createElement("a"))
    document.body.innerHTML = streamedPage(STREAM_END)
    await streamEnded()

    expect(failed).not.toHaveBeenCalled()
  })

  it("runs the scripts of a boundary that the controller puts in the page", async () => {
    document.body.innerHTML = `
      <div id="phem-root" data-controller="phem" data-action="click->phem#dispatch" data-phem-streaming data-phem-loading-delay-value="0">
        <phem-c data-phem-c="c1"><phem-suspense data-phem-c="b1" data-phem-load="b1.load"><p>Loading…</p></phem-suspense></phem-c>
      </div>
      <template data-phem-for="b1"><div data-phem-c="b1"><p id="chart">Chart</p><script>window.boundaryScript++</script></div></template>
      <template data-phem-root-state data-phem-state-value="{}" data-phem-signature-value="s9"></template>`
    // A script of a template does not run when it goes in the page: the page gets a copy, which runs.
    const parsed = document.querySelector("template[data-phem-for]").content.querySelector("script")
    await new Promise((resolve) => setTimeout(resolve, 0))

    const script = document.querySelector("#phem-root script")
    expect(document.getElementById("chart")).not.toBeNull()
    expect(script).not.toBe(parsed)
    expect(script.textContent).toBe("window.boundaryScript++")
    expect(fetch).not.toHaveBeenCalled()
  })

  it("finishes a streamed page: the chunks that no script swapped, and the state at its end", async () => {
    respond(`<p id="report" data-phem-c="b1">Rows 3</p><p id="chart">Chart</p>`)
    const done = nextDone()
    // innerHTML does not run scripts, as a CSP that blocks them.
    document.body.innerHTML = `
      <div id="phem-root" data-controller="phem" data-action="click->phem#dispatch" data-phem-streaming data-phem-loading-delay-value="0">
        <phem-c data-phem-c="c1">
          <phem-suspense data-phem-c="b1" data-phem-load="b1.load"><p>Loading the report…</p></phem-suspense>
          <phem-suspense data-phem-c="b2" data-phem-load="b2.load"><p>Loading the chart…</p></phem-suspense>
        </phem-c>
      </div>
      <template data-phem-for="b1"><p id="report" data-phem-c="b1">Rows 3</p></template><script>swap()</script>
      <template data-phem-root-state data-phem-state-value='{"b1":{"status":"loaded"}}' data-phem-signature-value="s9"></template>`
    await new Promise((resolve) => setTimeout(resolve, 0))

    const root = document.getElementById("phem-root")
    expect(document.getElementById("report").textContent).toBe("Rows 3")
    expect(document.querySelector("[data-phem-load='b1.load']")).toBeNull()
    expect(document.querySelector("template[data-phem-for], template[data-phem-root-state], script")).toBeNull()
    expect(root.hasAttribute("data-phem-streaming")).toBe(false)
    expect(root.hasAttribute("data-phem-state-value")).toBe(false)

    // The boundary whose stream failed keeps its fallback: it loads with an event, with the state of the end of the page.
    await done
    expect(fetch).toHaveBeenCalledTimes(1)
    expect(sent(0)).toMatchObject({ handler: "b2.load", signature: "s9", state: '{"b1":{"status":"loaded"}}' })
  })

  it("applies the <Head> tags of the boundaries at the end of the stream", async () => {
    document.head.innerHTML = `<title data-phem-head>Loading the report</title>`
    document.body.innerHTML = `
      <div id="phem-root" data-controller="phem" data-action="click->phem#dispatch" data-phem-streaming data-phem-loading-delay-value="0">
        <phem-c data-phem-c="c1"><template data-phem-head="3"><title>Loading the report</title></template><phem-suspense data-phem-c="b1" data-phem-load="b1.load"><p>Loading…</p></phem-suspense></phem-c>
      </div>
      <template data-phem-for="b1"><div id="report" data-phem-c="b1"><template data-phem-head="4"><title>Report ready</title></template>Report</div></template><script>swap()</script>
      <template data-phem-root-state data-phem-state-value="{}" data-phem-signature-value="s9"></template>`
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(document.title).toBe("Report ready")
    expect(document.head.querySelectorAll("title")).toHaveLength(1)
    document.head.innerHTML = ""
  })

  it("sends the load event when the page starts, and morphs the children in", async () => {
    respond(`<p id="report">Rows 3</p>`)
    const done = nextDone()
    await mount(`<phem-suspense data-phem-load="c1.load"><p>Loading…</p></phem-suspense>`)
    const event = await done

    expect(fetch).toHaveBeenCalledTimes(1)
    expect(sent(0)).toMatchObject({ handler: "c1.load", event: { type: "load" } })
    expect(event.detail).toEqual({ handler: "c1.load", ids: [], ok: true, status: 200 })
    expect(document.getElementById("report").textContent).toBe("Rows 3")
    expect(document.querySelector("phem-suspense")).toBeNull()
  })

  it("loads the boundaries of the page start in one event", async () => {
    respond(`<p id="sales">Sales</p><p id="orders">Orders</p><p id="users">Users</p>`)
    const done = nextDone()
    await mount(`
      <phem-suspense data-phem-load="c1.sales"><p>Loading…</p></phem-suspense>
      <phem-suspense data-phem-load="c1.orders"><p>Loading…</p></phem-suspense>
      <phem-suspense data-phem-load="c1.users"><p>Loading…</p></phem-suspense>`)
    const event = await done

    expect(fetch).toHaveBeenCalledTimes(1)
    expect(sent(0)).toMatchObject({ handler: ["c1.sales", "c1.orders", "c1.users"], event: { type: "load" } })
    expect(sent(0).event).not.toHaveProperty("loads")
    expect(event.detail).toEqual({ handler: "c1.sales", ids: [], ok: true, status: 200 })
    expect(document.querySelectorAll("phem-suspense")).toHaveLength(0)

    // The loading state ends after phem:done, for each boundary.
    await new Promise((resolve) => setTimeout(resolve, 0))
    expect(document.querySelectorAll("[aria-busy]")).toHaveLength(0)
  })

  it("loads at most 100 boundaries in one event", async () => {
    respond(`<p>Loaded</p>`)
    respond(`<p>Loaded</p>`)
    const loaded = new Promise((resolve) => window.addEventListener("phem:done", (e) => e.detail.handler === "c1.b100" && resolve(e)))
    await mount(Array.from({ length: 101 }, (_, i) => `<phem-suspense data-phem-load="c1.b${i}"><p>Loading…</p></phem-suspense>`).join(""))
    await loaded

    expect(fetch).toHaveBeenCalledTimes(2)
    expect(sent(0).handler).toHaveLength(100)
    expect(sent(0).handler[99]).toBe("c1.b99")
    expect(sent(1).handler).toBe("c1.b100")
  })

  it("loads each boundary alone after a failed load of all of them", async () => {
    vi.spyOn(console, "error").mockImplementation(() => {})
    const quiet = (e) => e.preventDefault()
    window.addEventListener("phem:error", quiet)
    fetch.mockResolvedValueOnce(new Response("Error", { status: 500 }))
    fetch.mockResolvedValueOnce(new Response("Error", { status: 500 }))
    respond(`<phem-suspense data-phem-load="c1.sales"><p>Loading…</p></phem-suspense><p id="orders">Orders</p>`)
    const loaded = new Promise((resolve) => window.addEventListener("phem:done", (e) => e.detail.handler === "c1.orders" && resolve(e)))
    await mount(`
      <phem-suspense data-phem-load="c1.sales"><p>Loading…</p></phem-suspense>
      <phem-suspense data-phem-load="c1.orders"><p>Loading…</p></phem-suspense>`)
    await loaded

    expect(fetch).toHaveBeenCalledTimes(3)
    expect(sent(0).handler).toEqual(["c1.sales", "c1.orders"])
    expect(sent(1).handler).toBe("c1.sales")
    expect(sent(2).handler).toBe("c1.orders")
    expect(document.getElementById("orders")).not.toBeNull()
    window.removeEventListener("phem:error", quiet)
  })

  it("loads a lazy boundary only when it comes into view", async () => {
    const observed = []
    let callback
    vi.stubGlobal(
      "IntersectionObserver",
      class {
        constructor(cb) {
          callback = cb
        }
        observe(el) {
          observed.push(el)
        }
        unobserve() {}
        disconnect() {}
      },
    )
    await mount(`<phem-suspense data-phem-load="c1.load" data-phem-lazy><p>Loading…</p></phem-suspense>`)

    expect(fetch).not.toHaveBeenCalled()
    expect(observed).toEqual([document.querySelector("phem-suspense")])

    respond(`<p id="chart">Chart</p>`)
    const done = nextDone()
    callback([{ isIntersecting: true, target: observed[0] }])
    await done

    expect(sent(0).handler).toBe("c1.load")
    expect(document.getElementById("chart")).not.toBeNull()
  })

  it("does not load a boundary again after a failed load", async () => {
    vi.spyOn(console, "error").mockImplementation(() => {})
    window.addEventListener("phem:error", (e) => e.preventDefault(), { once: true })
    fetch.mockResolvedValueOnce(new Response("Error", { status: 500 }))
    const failed = nextDone()
    await mount(`<phem-suspense data-phem-load="c1.load"><p>Loading…</p></phem-suspense><button data-phem-on-click="c1.star">Star</button>`)
    expect((await failed).detail).toEqual({ handler: "c1.load", ids: [], ok: false, status: 500 })

    respond(`<phem-suspense data-phem-load="c1.load"><p>Loading…</p></phem-suspense><button data-phem-on-click="c1.star">Unstar</button>`)
    const done = nextDone()
    click("button")
    await done

    expect(fetch).toHaveBeenCalledTimes(2)
    expect(sent(1).handler).toBe("c1.star")
    expect(document.querySelector("phem-suspense p").textContent).toBe("Loading…")
  })

  it("loads a boundary that a morph shows", async () => {
    await mount(`<button data-phem-on-click="c1.open">Open</button>`)
    respond(`<phem-suspense data-phem-load="c1.load"><p>Loading…</p></phem-suspense>`)
    respond(`<p id="report">Rows 3</p>`)
    const loaded = new Promise((resolve) => window.addEventListener("phem:done", (e) => e.detail.handler === "c1.load" && resolve(e)))
    click("button")
    await loaded

    expect(sent(1).handler).toBe("c1.load")
    expect(document.getElementById("report")).not.toBeNull()
  })
})

describe("pushes", () => {
  // The EventSource of the page: the test sends the messages of the hub.
  class FakeEventSource {
    static CLOSED = 2
    static last = null
    static count = 0
    constructor(url, options) {
      this.url = url
      this.options = options
      this.listeners = {}
      this.closed = false
      this.readyState = 0
      FakeEventSource.last = this
      FakeEventSource.count++
    }
    addEventListener(type, listener) {
      ;(this.listeners[type] ??= []).push(listener)
    }
    emit(type, event = {}) {
      for (const listener of this.listeners[type] ?? []) listener(event)
    }
    push(data) {
      this.emit("message", { data })
    }
    close() {
      this.closed = true
    }
  }

  const stream = (action, target, content = null) =>
    content === null ? `<turbo-stream action="${action}" target="${target}"></turbo-stream>` : `<turbo-stream action="${action}" target="${target}"><template>${content}</template></turbo-stream>`

  // The body of the next event that the controller posts.
  function nextBody() {
    return vi.waitFor(() => {
      expect(fetch).toHaveBeenCalled()
      return JSON.parse(fetch.mock.calls.at(-1)[1].body)
    })
  }

  const rendered = () => new Promise((resolve) => setTimeout(resolve, 30))

  beforeEach(() => {
    FakeEventSource.last = null
    FakeEventSource.count = 0
    vi.stubGlobal("EventSource", FakeEventSource)
  })

  async function subscribe(markup) {
    await mount(markup, 'data-phem-stream-value="/.well-known/mercure?match=phem%3AApp%5CGuestbook"')
    return FakeEventSource.last
  }

  it("opens one connection to the hub, and closes it when the page goes", async () => {
    const source = await subscribe("<ul id=\"entries\"></ul>")

    expect(source.url).toBe("/.well-known/mercure?match=phem%3AApp%5CGuestbook")
    expect(source.options).toEqual({ withCredentials: true })

    document.body.innerHTML = ""
    await new Promise((resolve) => setTimeout(resolve, 0))
    expect(source.closed).toBe(true)
  })

  it("opens no connection for a page with no subscription", async () => {
    await mount("<p>Hi</p>")

    expect(FakeEventSource.last).toBeNull()
  })

  it("keeps the focus that the user moves while a push renders", async () => {
    const source = await subscribe('<button id="first">First</button><button id="second">Second</button><p id="news">Old</p>')
    const native = HTMLElement.prototype.focus
    document.getElementById("first").focus()

    source.push(stream("update", "news", "New"))
    document.getElementById("second").focus()
    await rendered()

    expect(document.getElementById("news").textContent).toBe("New")
    expect(document.activeElement.id).toBe("second")
    expect(HTMLElement.prototype.focus).toBe(native)
  })

  describe("of a feed", () => {
    const room = (items) => `<div data-phem-c="phem00000000000a" data-phem-broadcast="k1"><ul id="phem00000000000a-messages" data-phem-feed>${items}</ul></div>`
    const item = (id) => `<li id="phem00000000000a-messages-${id}" data-phem-item="t${id}.mac">${id}</li>`
    const feedStream = (op, key, sender = "") =>
      `<turbo-stream action="phem-feed" targets="[data-phem-broadcast~=&quot;k1&quot;]" data-phem-feed="messages" data-phem-feed-op="${op}" data-phem-feed-key="${key}"${op !== "delete" ? ` data-phem-item="t${key}.mac"` : ""}${sender ? ` data-phem-sender="${sender}"` : ""}></turbo-stream>`

    it("sends the new items with the refresh of the components that show the feed", async () => {
      const source = await subscribe(room(item(1)))
      respond(room(""))
      source.push(feedStream("append", 2) + feedStream("prepend", 0))

      const body = await nextBody()
      expect(body.handler).toBeNull()
      expect(body.stale).toEqual(["phem00000000000a"])
      expect(body.feeds).toEqual([
        { feed: "phem00000000000a-messages", token: "t2.mac", op: "append" },
        { feed: "phem00000000000a-messages", token: "t0.mac", op: "prepend" },
      ])
    })

    it("removes a deleted item at once, with no request", async () => {
      const source = await subscribe(room(item(1) + item(2)))
      source.push(feedStream("delete", 2))
      await rendered()

      expect(document.getElementById("phem00000000000a-messages-2")).toBeNull()
      expect(document.getElementById("phem00000000000a-messages-1")).not.toBeNull()
      expect(fetch).not.toHaveBeenCalled()
    })

    it("skips a component that the event of the push rendered", async () => {
      const source = await subscribe(`${room(item(1))}<button id="send" data-phem-on-click="c1.send">Send</button>`)
      respond(room(""), {}, { sender: "tok", rendered: ["c1", "phem00000000000a"] })
      const done = nextDone()
      click("#send")
      await done

      source.push(feedStream("append", 2, "tok"))
      await new Promise((resolve) => setTimeout(resolve, 100))

      expect(fetch).toHaveBeenCalledTimes(1)
    })

    it("ignores a feed that the page does not show", async () => {
      const source = await subscribe('<div data-phem-c="phem00000000000a" data-phem-broadcast="k1"><p>No feed</p></div>')
      source.push(feedStream("append", 2))
      await new Promise((resolve) => setTimeout(resolve, 100))

      expect(fetch).not.toHaveBeenCalled()
    })
  })

  it("renders a stream outside the root element as plain Turbo", async () => {
    const source = await subscribe("<button data-phem-on-click=\"c1.save\">Save</button>")
    document.body.insertAdjacentHTML("beforeend", '<p id="count">1</p>')
    source.push(stream("update", "count", "2"))
    await rendered()

    respond("<button data-phem-on-click=\"c1.save\">Save</button>")
    const done = nextDone()
    click("button")
    await done

    expect(document.getElementById("count").textContent).toBe("2")
    expect(JSON.parse(fetch.mock.calls[0][1].body).stale).toBeUndefined()
  })

  it("marks the component of the target as stale, and the next event sends it", async () => {
    const source = await subscribe('<ul id="entries"></ul><button data-phem-on-click="c1.save">Save</button>')
    source.push(stream("append", "entries", '<li id="entry-1">Hi</li>'))
    await rendered()

    expect(document.getElementById("entry-1").textContent).toBe("Hi")

    respond('<ul id="entries"><li id="entry-1">Hi</li></ul><button data-phem-on-click="c1.save">Save</button>')
    let done = nextDone()
    click("button")
    await done

    expect(JSON.parse(fetch.mock.calls[0][1].body).stale).toEqual(["c1"])

    // The server rendered it again: the next event does not send it.
    respond('<ul id="entries"><li id="entry-1">Hi</li></ul><button data-phem-on-click="c1.save">Save</button>')
    done = nextDone()
    click("button")
    await done

    expect(JSON.parse(fetch.mock.calls[1][1].body).stale).toBeUndefined()
  })

  it("removes an element with the same id in the target before an append", async () => {
    const source = await subscribe('<ul id="entries"><li id="entry-1" data-phem-c="c2">Old</li></ul>')
    source.push(stream("prepend", "entries", '<li id="entry-1">New</li>'))
    await rendered()

    expect([...document.querySelectorAll("#entry-1")].map((li) => li.textContent)).toEqual(["New"])
  })

  it("keeps a bound field that the user changed in a pushed morph", async () => {
    const source = await subscribe('<div id="form"><input data-phem-bind="c1.name" value="Ada"><p>Old</p></div>')
    document.querySelector("input").value = "Grace"
    source.push(`<turbo-stream action="update" method="morph" target="form"><template><input data-phem-bind="c1.name" value="Ada"><p>New</p></template></turbo-stream>`)
    await rendered()

    expect(document.querySelector("p").textContent).toBe("New")
    expect(document.querySelector("input").value).toBe("Grace")
  })

  it("keeps a bound field that the user changed when a component before it goes away", async () => {
    const fields = (error) => `<label><input data-phem-bind="c1.name" value="Ada">${error ? '<p data-phem-c="phemE0">Name error</p>' : ""}</label><label><input data-phem-bind="c1.phone" value=""><p data-phem-c="${error ? "phemE1" : "phemE0"}">Phone error</p></label>`
    const source = await subscribe(`<div id="form">${fields(true)}</div>`)
    const phone = document.querySelector('[data-phem-bind="c1.phone"]')
    phone.value = "555"
    source.push(`<turbo-stream action="update" method="morph" target="form"><template>${fields(false)}</template></turbo-stream>`)
    await rendered()

    expect(document.querySelector('[data-phem-bind="c1.phone"]')).toBe(phone)
    expect(phone.value).toBe("555")
    expect([...document.querySelectorAll("p")].map((p) => p.textContent)).toEqual(["Phone error"])
  })

  it("sends one refresh with no handler for the refreshes that come together", async () => {
    const source = await subscribe('<p id="stats">1 entry</p><p id="other">Other</p>')
    respond('<p id="stats">2 entries</p><p id="other">Other</p>')
    source.push(stream("phem-refresh", "stats") + stream("phem-refresh", "other"))
    source.push(stream("phem-refresh", "stats"))
    const body = await nextBody()

    expect(body.handler).toBeNull()
    expect(body.stale).toEqual(["c1"])
    await vi.waitFor(() => expect(document.getElementById("stats").textContent).toBe("2 entries"))
    expect(fetch).toHaveBeenCalledTimes(1)
  })

  it("sends no refresh for a target that the page does not show", async () => {
    const source = await subscribe("<p>Hi</p>")
    source.push(stream("phem-refresh", "missing"))
    await new Promise((resolve) => setTimeout(resolve, 100))

    expect(fetch).not.toHaveBeenCalled()
  })

  it("refreshes the components of a targets selector", async () => {
    const source = await subscribe('<p data-phem-c="b1" data-phem-broadcast="all post1">1</p><p data-phem-c="b2" data-phem-broadcast="all post2">2</p><phem-c data-phem-c="b3" data-phem-broadcast="all post1"><p>1</p></phem-c>')
    respond("<p>x</p>")
    source.push('<turbo-stream action="phem-refresh" targets="[data-phem-broadcast~=&quot;post1&quot;]"></turbo-stream>')
    const body = await nextBody()

    expect(body.stale).toEqual(["b1", "b3"])
    // The morph of the refresh, before the next test: else it can morph the markup of the next test.
    await vi.waitFor(() => expect(document.querySelector('[data-phem-c="c1"]').innerHTML).toBe("<p>x</p>"))
  })

  it("skips the components that its own event rendered in a refresh of the event", async () => {
    const markup = '<button data-phem-on-click="b1.like" data-phem-c="b1" data-phem-broadcast="all">Like</button><p id="b2" data-phem-c="b2" data-phem-broadcast="all">2</p>'
    const source = await subscribe(markup)
    respond(markup, {}, { sender: "t1", rendered: ["b1"] })
    const done = nextDone()
    click("button")
    await done

    respond(markup)
    source.push('<turbo-stream action="phem-refresh" targets="[data-phem-broadcast~=&quot;all&quot;]" data-phem-sender="t1"></turbo-stream>')
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(2))
    expect(JSON.parse(fetch.mock.calls[1][1].body).stale).toEqual(["b2"])

    // The token of an event of another page: no skip.
    respond(markup.replace(">2</p>", ">3</p>"))
    source.push('<turbo-stream action="phem-refresh" targets="[data-phem-broadcast~=&quot;all&quot;]" data-phem-sender="t2"></turbo-stream>')
    // The morph of the last refresh, before the next test.
    await vi.waitFor(() => expect(document.getElementById("b2").textContent).toBe("3"))
    expect(JSON.parse(fetch.mock.calls[2][1].body).stale).toEqual(["b1", "b2"])
  })

  it("skips the target and the content that its own event rendered, with all the components in them", async () => {
    const markup = '<p id="stats" data-phem-c="s1">1 entry</p><div id="list" data-phem-c="l1"><span data-phem-c="i1">One</span></div><button data-phem-on-click="c1.post">Post</button>'
    const source = await subscribe(markup)
    const root = document.getElementById("phem-root")
    // The event rendered the content, the stats and the list, but not the item of the list (it kept it).
    respond(markup, {}, { sender: "t1", rendered: ["c1", "s1", "l1"] })
    const done = nextDone()
    click("button")
    await done

    // The stats: the event rendered them, so no refresh.
    source.push('<turbo-stream action="phem-refresh" target="stats" data-phem-sender="t1"></turbo-stream>')
    await vi.waitFor(() => expect(root.hasAttribute("data-phem-push-pending")).toBe(false))
    await rendered()
    expect(fetch).toHaveBeenCalledTimes(1)

    // The list: the event did not render its item, so it renders again.
    respond(markup)
    source.push('<turbo-stream action="phem-refresh" target="list" data-phem-sender="t1"></turbo-stream>')
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(2))
    expect(JSON.parse(fetch.mock.calls[1][1].body).stale).toEqual(["l1"])
    await vi.waitFor(() => expect(root.hasAttribute("data-phem-push-pending")).toBe(false))

    // The content: the item in it did not render either.
    respond(markup)
    source.push('<turbo-stream action="phem-refresh" data-phem-sender="t1"></turbo-stream>')
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(3))
    expect(JSON.parse(fetch.mock.calls[2][1].body).stale).toEqual(["c1"])
    await vi.waitFor(() => expect(root.hasAttribute("data-phem-push-pending")).toBe(false))
  })

  it("skips the content of a refresh when its own event rendered all of it", async () => {
    const markup = '<p id="stats" data-phem-c="s1">1 entry</p><button data-phem-on-click="c1.post">Post</button>'
    const source = await subscribe(markup)
    respond(markup, {}, { sender: "t1", rendered: ["c1", "s1"] })
    const done = nextDone()
    click("button")
    await done

    source.push('<turbo-stream action="phem-refresh" data-phem-sender="t1"></turbo-stream>')
    await rendered()

    expect(fetch).toHaveBeenCalledTimes(1)
    expect(document.getElementById("phem-root").hasAttribute("data-phem-push-pending")).toBe(false)
  })

  describe("of a toast", () => {
    const toast = (detail, attrs = "") => `<turbo-stream action="phem-toast" data-phem-toast="${JSON.stringify(detail).replaceAll('"', "&quot;")}"${attrs}></turbo-stream>`
    let toasts

    // The `phem:toast` events that reach the window, as the `phem-toast` controller gets them.
    const listen = (event) => toasts.push({ detail: event.detail, page: document.getElementById("stats")?.textContent ?? null, target: event.target.id })

    beforeEach(() => {
      toasts = []
      window.addEventListener("phem:toast", listen)
    })

    afterEach(() => window.removeEventListener("phem:toast", listen))

    it("dispatches the toast on the root element", async () => {
      const source = await subscribe('<p id="stats">1 entry</p>')

      source.push(toast({ message: "Ana moved PHEM-12", type: "info", title: "Board" }))

      await vi.waitFor(() => expect(toasts).toEqual([{ detail: { message: "Ana moved PHEM-12", type: "info", title: "Board" }, page: "1 entry", target: "phem-root" }]))
      expect(fetch).not.toHaveBeenCalled()
    })

    it("shows the toast after the refresh of the same push", async () => {
      const source = await subscribe('<p id="stats" data-phem-c="s1">1 entry</p>')
      const root = document.getElementById("phem-root")
      respond('<p id="stats" data-phem-c="s1">2 entries</p>')

      source.push(`<turbo-stream action="phem-refresh" target="stats"></turbo-stream>${toast({ message: "Ana added an entry", anchor: "stats" })}`)
      await vi.waitFor(() => expect(root.hasAttribute("data-phem-push-pending")).toBe(false))

      // The toast shows the new page: its anchor can be a new element.
      expect(fetch).toHaveBeenCalledTimes(1)
      expect(toasts).toEqual([{ detail: { message: "Ana added an entry", anchor: "stats" }, page: "2 entries", target: "phem-root" }])
    })

    it("shows the toast after the streams of the same push render", async () => {
      const source = await subscribe('<p id="stats">1 entry</p>')

      source.push(stream("update", "stats", "2 entries") + toast({ message: "Ana added an entry" }))

      await vi.waitFor(() => expect(toasts).toEqual([{ detail: { message: "Ana added an entry" }, page: "2 entries", target: "phem-root" }]))
    })

    it("does not show the toast of its own event", async () => {
      const markup = '<button data-phem-on-click="c1.move">Move</button>'
      const source = await subscribe(markup)
      const root = document.getElementById("phem-root")
      respond(markup, {}, { sender: "t1" })
      const done = nextDone()
      click("button")
      await done

      source.push(toast({ message: "Ana moved PHEM-12" }, ' data-phem-sender="t1"'))
      // The token of an event of another page: the toast shows, after the toast of the event.
      source.push(toast({ message: "Bob moved PHEM-13" }, ' data-phem-sender="t2"'))

      await vi.waitFor(() => expect(toasts.map(({ detail }) => detail.message)).toEqual(["Bob moved PHEM-13"]))
      expect(root.hasAttribute("data-phem-push-pending")).toBe(false)
    })

    it("does not show the toast of an event of another root of the document", async () => {
      const markup = '<button data-phem-on-click="c1.move">Move</button>'
      await subscribe(markup)
      respond(markup, {}, { sender: "t3" })
      const done = nextDone()
      click("button")
      await done

      // Another root (as the page under a modal, or the next page) gets the push.
      const source = await subscribe('<p id="stats">1 entry</p>')
      source.push(toast({ message: "Ana moved PHEM-12" }, ' data-phem-sender="t3"'))
      source.push(toast({ message: "Bob moved PHEM-13" }, ' data-phem-sender="t4"'))

      await vi.waitFor(() => expect(toasts.map(({ detail }) => detail.message)).toEqual(["Bob moved PHEM-13"]))
    })

    it("does not show the toast of an event of the root in a modal that pushes to the page under it", async () => {
      // The page under the modal subscribes; the root of the page in the modal sends the event.
      document.body.innerHTML = `
        <div id="phem-root" data-controller="phem" data-phem-state-value="{}" data-phem-signature-value="s1"
             data-phem-stream-value="/.well-known/mercure?match=board"><p id="stats">1 entry</p></div>
        <dialog data-phem-modal-route open>
          <div id="modal-root" data-controller="phem" data-action="click->phem#dispatch" data-phem-state-value="{}"
               data-phem-signature-value="s1" data-phem-loading-delay-value="0" data-phem-url-value="http://localhost:3000/tasks/12">
            <phem-c data-phem-c="c1"><button data-phem-on-click="c1.save">Save</button></phem-c>
          </div>
        </dialog>`
      await new Promise((resolve) => setTimeout(resolve, 0))
      const source = FakeEventSource.last
      let release
      fetch.mockImplementationOnce(() => new Promise((resolve) => (release = () => resolve(new Response(JSON.stringify(answer('<button data-phem-on-click="c1.save">Save</button>', {}, { sender: "t6" })), { status: 200, headers: { "Content-Type": "application/json" } })))))
      const done = nextDone()
      click("button")
      await vi.waitFor(() => expect(release).toBeDefined())

      // The hub sends the push of the event before the answer of the event.
      source.push(toast({ message: "Mo edited PHEM-12" }, ' data-phem-sender="t6"'))
      // A toast with no sender (a command) shows in its order: after the toast that waits.
      source.push(toast({ message: "The report is ready" }))
      expect(toasts).toEqual([])
      expect(document.getElementById("phem-root").hasAttribute("data-phem-push-pending")).toBe(true)
      release()
      await done
      source.push(toast({ message: "Ana moved PHEM-13" }, ' data-phem-sender="t7"'))

      await vi.waitFor(() => expect(toasts.map(({ detail }) => detail.message)).toEqual(["The report is ready", "Ana moved PHEM-13"]))
    })

    it("does not show the toast of an event that redirected", async () => {
      const source = await subscribe('<button data-phem-on-click="c1.archive">Archive</button>')
      fetch.mockResolvedValueOnce(new Response(JSON.stringify({ redirect: "/board", sender: "t5" }), { status: 200, headers: { "Content-Type": "application/json" } }))
      const done = nextDone()
      click("button")
      await done
      expect(Turbo.visit).toHaveBeenCalled()

      source.push(toast({ message: "Ana archived PHEM-12" }, ' data-phem-sender="t5"'))
      source.push(toast({ message: "Bob archived PHEM-13" }))

      await vi.waitFor(() => expect(toasts.map(({ detail }) => detail.message)).toEqual(["Bob archived PHEM-13"]))
    })

    it("shows the toast after the refresh of an earlier push", async () => {
      const source = await subscribe('<p id="stats" data-phem-c="s1">1 entry</p>')
      const root = document.getElementById("phem-root")
      respond('<p id="stats" data-phem-c="s1">2 entries</p>')

      // The refresh of an entity change on one topic, and the toast on another topic.
      source.push('<turbo-stream action="phem-refresh" target="stats"></turbo-stream>')
      source.push(toast({ message: "Ana added an entry" }))
      await vi.waitFor(() => expect(root.hasAttribute("data-phem-push-pending")).toBe(false))

      expect(toasts).toEqual([{ detail: { message: "Ana added an entry" }, page: "2 entries", target: "phem-root" }])
    })

    it("does not wait for a refresh that starts after the toast", async () => {
      const source = await subscribe('<p id="stats" data-phem-c="s1">1 entry</p>')
      const root = document.getElementById("phem-root")
      let release
      fetch.mockImplementationOnce(() => new Promise((resolve) => (release = resolve)))

      source.push(`<turbo-stream action="phem-refresh" target="stats"></turbo-stream>${toast({ message: "Ana added an entry" })}`)
      await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(1))

      // Another push while the refresh of the toast runs: the toast does not wait for its refresh.
      respond('<p id="stats" data-phem-c="s1">3 entries</p>')
      source.push('<turbo-stream action="phem-refresh" target="stats"></turbo-stream>')
      release(new Response(JSON.stringify(answer('<p id="stats" data-phem-c="s1">2 entries</p>')), { status: 200, headers: { "Content-Type": "application/json" } }))

      await vi.waitFor(() => expect(toasts.map(({ page }) => page)).toEqual(["2 entries"]))
      expect(root.hasAttribute("data-phem-push-pending")).toBe(true)
      // The second refresh, before the next test.
      await vi.waitFor(() => expect(root.hasAttribute("data-phem-push-pending")).toBe(false))
    })

    it("shows the toast of a component when the refresh adds an instance of its key", async () => {
      const source = await subscribe('<ul id="cards" data-phem-c="l1"></ul>')
      const root = document.getElementById("phem-root")
      respond('<ul id="cards" data-phem-c="l1"><li data-phem-c="b1" data-phem-broadcast="all task13">PHEM-13</li></ul>')

      source.push(`<turbo-stream action="phem-refresh" target="cards"></turbo-stream>${toast({ message: "Ana added PHEM-13" }, ' targets="[data-phem-broadcast~=&quot;task13&quot;]"')}`)
      await vi.waitFor(() => expect(root.hasAttribute("data-phem-push-pending")).toBe(false))

      expect(toasts.map(({ detail }) => detail.message)).toEqual(["Ana added PHEM-13"])
    })

    it("shows the toast of a component only in a page with an instance of its key", async () => {
      const source = await subscribe('<p data-phem-c="b1" data-phem-broadcast="all post1">1</p>')

      source.push(toast({ message: "A like on post 2" }, ' targets="[data-phem-broadcast~=&quot;post2&quot;]"'))
      source.push(toast({ message: "A like on post 1" }, ' targets="[data-phem-broadcast~=&quot;post1&quot;]"'))

      await vi.waitFor(() => expect(toasts.map(({ detail }) => detail.message)).toEqual(["A like on post 1"]))
    })
  })

  it("morphs the keys of a component with #[Broadcast] after an event", async () => {
    await subscribe('<button id="next" data-phem-on-click="b1.next" data-phem-c="b1" data-phem-broadcast="all post1">Next</button>')
    const streams = '<turbo-stream action="replace" method="morph" targets="[data-phem-c=b1]"><template><button id="next" data-phem-on-click="b1.next" data-phem-c="b1" data-phem-broadcast="all post2">Next</button></template></turbo-stream>'
    fetch.mockResolvedValueOnce(new Response(JSON.stringify({ streams, changes: {}, signature: "s2" }), { status: 200, headers: { "Content-Type": "application/json" } }))
    const button = document.getElementById("next")
    const done = nextDone()
    click("button")
    await done

    expect(document.getElementById("next")).toBe(button)
    expect(button.getAttribute("data-phem-broadcast")).toBe("all post2")
  })

  it("refreshes the content of the root element for a refresh with no target", async () => {
    const source = await subscribe("<p>Hi</p>")
    respond("<p>Hi again</p>")
    source.push('<turbo-stream action="phem-refresh"></turbo-stream>')
    const body = await nextBody()

    expect(body.stale).toEqual(["c1"])
  })

  // Listens to `phem:error` during a test, and removes the listener after it, also when it fails.
  async function withErrors(listener, test) {
    window.addEventListener("phem:error", listener)
    try {
      await test()
    } finally {
      window.removeEventListener("phem:error", listener)
    }
  }

  it("loads the page again when a refresh gets a 409, with no error banner", async () => {
    const source = await subscribe("<p>Product</p>")
    const errors = vi.fn()
    await withErrors(errors, async () => {
      fetch.mockResolvedValueOnce(new Response(JSON.stringify({ reload: true }), { status: 409 }))
      source.push('<turbo-stream action="phem-refresh"></turbo-stream>')

      // A refresh has no element that sent it: no phem:done.
      await vi.waitFor(() => expect(Turbo.visit).toHaveBeenCalledExactlyOnceWith(window.location.href, { action: "replace" }))
      expect(JSON.parse(fetch.mock.calls[0][1].body).handler).toBeNull()
      expect(errors).not.toHaveBeenCalled()
    })
  })

  it("keeps the changes of a guard when a refresh gets a 409: it shows the error", async () => {
    const source = await subscribe('<form data-phem-guard><input data-phem-bind="c1.text" value=""></form>')
    document.querySelector("input").value = "A long text"
    const errors = vi.fn((e) => e.preventDefault())
    await withErrors(errors, async () => {
      fetch.mockResolvedValueOnce(new Response(JSON.stringify({ reload: true }), { status: 409 }))
      source.push('<turbo-stream action="phem-refresh"></turbo-stream>')

      await vi.waitFor(() => expect(errors).toHaveBeenCalledOnce())
      expect(errors.mock.calls[0][0].detail).toEqual({ handler: null, status: 409, ids: [] })
      expect(Turbo.visit).not.toHaveBeenCalled()
      expect(document.querySelector("input").value).toBe("A long text")
    })
  })

  it("keeps the changes of an unsaved guard when a refresh gets a 409: it shows the error", async () => {
    const source = await subscribe('<form data-phem-guard data-phem-guard-unsaved="true"><input data-phem-bind="c1.text" value=""></form>')
    const errors = vi.fn((e) => e.preventDefault())
    await withErrors(errors, async () => {
      fetch.mockResolvedValueOnce(new Response(JSON.stringify({ reload: true }), { status: 409 }))
      source.push('<turbo-stream action="phem-refresh"></turbo-stream>')

      await vi.waitFor(() => expect(errors).toHaveBeenCalledOnce())
      expect(Turbo.visit).not.toHaveBeenCalled()
    })
  })

  it("shows the error banner when a refresh gets a 404: only the server says when the page goes", async () => {
    vi.spyOn(console, "error").mockImplementation(() => {})
    const source = await subscribe("<p>Product</p>")
    const errors = vi.fn((e) => e.preventDefault())
    await withErrors(errors, async () => {
      fetch.mockResolvedValueOnce(new Response("Not found", { status: 404 }))
      source.push('<turbo-stream action="phem-refresh"></turbo-stream>')

      await vi.waitFor(() => expect(errors).toHaveBeenCalledOnce())
      expect(Turbo.visit).not.toHaveBeenCalled()
    })
  })

  it("shows the error banner when a handler gets a 404: the user made the event", async () => {
    vi.spyOn(console, "error").mockImplementation(() => {})
    await mount(`<button data-phem-on-click="c1.save">Save</button>`)
    const errors = vi.fn((e) => e.preventDefault())
    await withErrors(errors, async () => {
      fetch.mockResolvedValueOnce(new Response("Not found", { status: 404 }))
      const done = nextDone()
      click("button")

      expect((await done).detail).toMatchObject({ handler: "c1.save", ok: false, status: 404 })
      expect(Turbo.visit).not.toHaveBeenCalled()
      expect(errors).toHaveBeenCalledOnce()
    })
  })

  it("marks the root element while a refresh of a push waits and runs", async () => {
    const source = await subscribe('<p id="stats">1 entry</p>')
    const root = document.getElementById("phem-root")
    let answer
    fetch.mockReturnValueOnce(new Promise((resolve) => (answer = resolve)))
    source.push(stream("phem-refresh", "stats"))

    // At once: the refresh waits REFRESH_WAIT, and a test with a real browser cannot see that.
    expect(root.hasAttribute("data-phem-push-pending")).toBe(true)
    await vi.waitFor(() => expect(fetch).toHaveBeenCalled())
    expect(root.hasAttribute("data-phem-push-pending")).toBe(true)

    answer(new Response(JSON.stringify({ streams: "", changes: {}, signature: "s2" }), { status: 200, headers: { "Content-Type": "application/json" } }))
    await vi.waitFor(() => expect(root.hasAttribute("data-phem-push-pending")).toBe(false))
  })

  it("marks the root element while a push waits for an event and Turbo renders it", async () => {
    const source = await subscribe('<ul id="entries"></ul><button data-phem-on-click="c1.save">Save</button>')
    const root = document.getElementById("phem-root")
    let answer
    fetch.mockReturnValueOnce(new Promise((resolve) => (answer = resolve)))
    const done = nextDone()
    click("button")
    await vi.waitFor(() => expect(fetch).toHaveBeenCalled())

    source.push(stream("append", "entries", '<li id="entry-1">One</li>'))
    expect(root.hasAttribute("data-phem-push-pending")).toBe(true)

    answer(new Response(JSON.stringify({ streams: "", changes: {}, signature: "s2" }), { status: 200, headers: { "Content-Type": "application/json" } }))
    await done
    await vi.waitFor(() => expect(root.hasAttribute("data-phem-push-pending")).toBe(false))
    expect(document.getElementById("entry-1")).not.toBeNull()
  })

  it("keeps the mark until the last refresh when a push comes while a refresh runs", async () => {
    const source = await subscribe('<p id="stats">1 entry</p>')
    const root = document.getElementById("phem-root")
    let first
    let second
    fetch.mockReturnValueOnce(new Promise((resolve) => (first = resolve)))
    fetch.mockReturnValueOnce(new Promise((resolve) => (second = resolve)))
    source.push(stream("phem-refresh", "stats"))
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(1))

    // A second push while the first refresh runs: its refresh comes after it.
    source.push(stream("phem-refresh", "stats"))
    first(new Response(JSON.stringify({ streams: "", changes: {}, signature: "s2" }), { status: 200, headers: { "Content-Type": "application/json" } }))
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(2))
    expect(root.hasAttribute("data-phem-push-pending")).toBe(true)

    second(new Response(JSON.stringify(answer('<p id="stats">3 entries</p>')), { status: 200, headers: { "Content-Type": "application/json" } }))
    await vi.waitFor(() => expect(root.hasAttribute("data-phem-push-pending")).toBe(false))
    await vi.waitFor(() => expect(document.getElementById("stats").textContent).toBe("3 entries"))
  })

  it("renders a push that comes while an event runs after the morph of the event", async () => {
    const source = await subscribe('<ul id="entries"><li id="entry-1">One</li></ul><button data-phem-on-click="c1.save">Save</button>')
    let answer
    fetch.mockReturnValueOnce(new Promise((resolve) => (answer = resolve)))
    const done = nextDone()
    click("button")
    await vi.waitFor(() => expect(fetch).toHaveBeenCalled())

    // The event of this user added entry 2; the push of the same change comes first.
    source.push(stream("append", "entries", '<li id="entry-2">Two</li>'))
    await rendered()
    expect(document.getElementById("entry-2")).toBeNull()

    const markup = '<ul id="entries"><li id="entry-1">One</li><li id="entry-2">Two</li></ul><button data-phem-on-click="c1.save">Save</button>'
    answer(new Response(JSON.stringify({ streams: `<turbo-stream action="replace" method="morph" targets="[data-phem-c=c1]"><template><phem-c data-phem-c="c1">${markup}</phem-c></template></turbo-stream>`, changes: {}, signature: "s2" }), { status: 200 }))
    await done
    await rendered()

    expect([...document.querySelectorAll("li")].map((li) => li.textContent)).toEqual(["One", "Two"])
  })

  it("refreshes the content of the root element after a lost connection", async () => {
    const source = await subscribe("<p>Hi</p>")
    respond("<p>Hi again</p>")
    source.emit("open")
    source.emit("error")
    source.emit("open")
    const body = await nextBody()

    expect(body.stale).toEqual(["c1"])
    expect(body.handler).toBeNull()
  })

  it("marks the root element while the refresh after a lost connection waits and runs", async () => {
    const source = await subscribe("<p>Hi</p>")
    const root = document.getElementById("phem-root")
    respond("<p>Hi again</p>")
    source.emit("open")
    source.emit("error")
    source.emit("open")

    expect(root.hasAttribute("data-phem-push-pending")).toBe(true)
    await vi.waitFor(() => expect(root.hasAttribute("data-phem-push-pending")).toBe(false))
    expect(fetch).toHaveBeenCalledTimes(1)
  })

  it("removes the mark when the page goes, so the Turbo cache does not keep it", async () => {
    const source = await subscribe('<p id="stats">1 entry</p>')
    const root = document.getElementById("phem-root")
    source.push(stream("phem-refresh", "stats"))
    expect(root.hasAttribute("data-phem-push-pending")).toBe(true)

    // The page goes before its refresh: the refresh never runs.
    root.removeAttribute("data-controller")
    await vi.waitFor(() => expect(root.hasAttribute("data-phem-push-pending")).toBe(false))

    // A page from the cache with the mark: the controller removes it.
    root.setAttribute("data-phem-push-pending", "")
    root.setAttribute("data-controller", "phem")
    await vi.waitFor(() => expect(root.hasAttribute("data-phem-push-pending")).toBe(false))
    expect(fetch).not.toHaveBeenCalled()
  })

  it("removes the mark when the render of a push throws", async () => {
    const source = await subscribe('<ul id="entries"></ul>')
    const root = document.getElementById("phem-root")
    vi.spyOn(Turbo, "renderStreamMessage").mockImplementationOnce(() => {
      throw new Error("A broken stream")
    })

    expect(() => source.push(stream("append", "entries", "<li>One</li>"))).toThrow("A broken stream")
    expect(root.hasAttribute("data-phem-push-pending")).toBe(false)
  })

  it("sends the content of the root element when more than 100 components are stale", async () => {
    const rows = Array.from({ length: 101 }, (_, i) => `<p id="cell${i}" data-phem-c="row${i}">${i}</p>`).join("")
    const source = await subscribe(`<p id="top">Rows</p>${rows}`)
    source.push(Array.from({ length: 101 }, (_, i) => stream("update", `cell${i}`, "x")).join(""))
    source.push(stream("phem-refresh", "top"))
    respond(rows)
    const body = await nextBody()

    expect(body.stale).toEqual(["c1"])
  })

  it("renews the token with a refresh and connects again after the hub refused the connection", async () => {
    const source = await subscribe("<p>Hi</p>")
    respond("<p>Hi</p>")
    vi.useFakeTimers({ toFake: ["setTimeout"] })
    try {
      source.readyState = FakeEventSource.CLOSED
      source.emit("error")
      vi.advanceTimersByTime(5000)
    } finally {
      vi.useRealTimers()
    }

    const body = await nextBody()

    expect(body.handler).toBeNull()
    expect(body.stale).toEqual(["c1"])
    await vi.waitFor(() => expect(FakeEventSource.count).toBe(2))
  })

  // The hub refuses the connection, and a refresh does not change that.
  async function refuse(source) {
    vi.useFakeTimers({ toFake: ["setTimeout"] })
    try {
      source.readyState = FakeEventSource.CLOSED
      source.emit("error")
      vi.advanceTimersByTime(5000)
    } finally {
      vi.useRealTimers()
    }
  }

  it("stops with a warning when the hub refuses three connections in a row", async () => {
    const warn = vi.spyOn(console, "warn").mockImplementation(() => {})
    try {
      await subscribe("<p>Hi</p>")
      for (let i = 1; i <= 3; i++) {
        respond("<p>Hi</p>")
        await refuse(FakeEventSource.last)
        if (i < 3) await vi.waitFor(() => expect(FakeEventSource.count).toBe(i + 1))
      }

      await rendered()

      expect(FakeEventSource.count).toBe(3)
      expect(fetch).toHaveBeenCalledTimes(2)
      expect(warn).toHaveBeenCalledWith(expect.stringContaining("the Mercure hub at /.well-known/mercure refused 3 connections"))
    } finally {
      warn.mockRestore()
    }
  })

  it("counts again the refused connections after an open one", async () => {
    await subscribe("<p>Hi</p>")
    for (let i = 1; i <= 3; i++) {
      respond("<p>Hi</p>")
      FakeEventSource.last.emit("open")
      await refuse(FakeEventSource.last)
      await vi.waitFor(() => expect(FakeEventSource.count).toBe(i + 1))
    }
  })

  it("keeps a dirty bound field only in a pushed morph", async () => {
    await mount('<input data-phem-bind="c1.name" value="Ada">')
    const input = document.querySelector("input")
    input.value = "Grace"
    const event = new CustomEvent("turbo:before-morph-attribute", { cancelable: true, bubbles: true, detail: { attributeName: "value" } })
    input.dispatchEvent(event)

    expect(event.defaultPrevented).toBe(false)
  })
})


describe("phem_test_hub.js", () => {
  const script = readFileSync(createRequire(import.meta.url).resolve("../../src/Test/Resources/phem_test_hub.js"), "utf8")
  const now = () => Date.now() / 1000
  let original

  beforeEach(() => {
    original = window.EventSource
    window.eval(script)
  })

  afterEach(() => {
    window.EventSource = original
    delete window.phemTestHub
  })

  it("gives each connection the updates of its topics, one time each", async () => {
    const lobby = new EventSource("/.well-known/mercure?match=phem%3Alobby&match=phem%3Aall", { withCredentials: true })
    const hall = new EventSource("/.well-known/mercure?match=phem%3Ahall")
    const opened = vi.fn()
    lobby.addEventListener("open", opened)
    const got = { lobby: [], hall: [] }
    lobby.addEventListener("message", (e) => got.lobby.push(e.data))
    hall.onmessage = (e) => got.hall.push(e.data)
    await Promise.resolve()

    const updates = [
      { index: 4, time: now(), topics: ["phem:lobby"], data: "one" },
      { index: 5, time: now(), topics: ["phem:all", "phem:hall"], data: "two" },
    ]
    window.phemTestHub.deliver(updates)
    // The same script again, for another page: this page has the updates already.
    window.phemTestHub.deliver([...updates, { index: 6, time: now(), topics: ["phem:hall"], data: "three" }])

    expect(opened).toHaveBeenCalledOnce()
    expect(lobby.readyState).toBe(EventSource.OPEN)
    expect(lobby.withCredentials).toBe(true)
    expect(got).toEqual({ lobby: ["one", "two"], hall: ["two", "three"] })

    hall.close()
    window.phemTestHub.deliver([{ index: 7, time: now(), topics: ["phem:hall"], data: "four" }])
    expect(got.hall).toEqual(["two", "three"])
  })

  it("gives a connection only the updates published after it opened, as the hub keeps no history", () => {
    const before = now() - 10
    const source = new EventSource("/.well-known/mercure?match=phem%3Alobby")
    const got = []
    source.onmessage = (e) => got.push(e.data)

    window.phemTestHub.deliver([
      { index: 0, time: before, topics: ["phem:lobby"], data: "old" },
      { index: 1, time: now(), topics: ["phem:lobby"], data: "new" },
    ])

    expect(got).toEqual(["new"])
  })

  it("renders a push in the page, and the page loses its mark when it is done", async () => {
    vi.stubGlobal("fetch", vi.fn())
    await mount('<ul id="entries"></ul>', 'data-phem-stream-value="/.well-known/mercure?match=phem%3AApp%5CGuestbook"')
    await Promise.resolve()
    const root = document.getElementById("phem-root")

    window.phemTestHub.deliver([{ index: 0, time: now(), topics: ["phem:App\\Guestbook"], data: '<turbo-stream action="append" target="entries"><template><li id="entry-1">One</li></template></turbo-stream>' }])

    expect(root.hasAttribute("data-phem-push-pending")).toBe(true)
    await vi.waitFor(() => expect(root.hasAttribute("data-phem-push-pending")).toBe(false))
    expect(document.getElementById("entry-1").textContent).toBe("One")
  })
})

describe("<Head>", () => {
  afterEach(() => {
    document.head.innerHTML = ""
  })

  it("updates the title and the meta tags after the morph of an event", async () => {
    document.head.innerHTML = `<title data-phem-head>(3) Inbox</title><meta name="description" content="3 unread" data-phem-head>`
    const head = (n) => `<template data-phem-head="3"><title>(${n}) Inbox</title><meta name="description" content="${n} unread"></template>`
    await mount(`${head(3)}<button id="read" data-phem-on-click="c1.read">Read one</button>`)
    respond(`${head(2)}<button id="read" data-phem-on-click="c1.read">Read two</button>`)
    const done = nextDone()

    click("#read")
    await done

    expect(document.title).toBe("(2) Inbox")
    expect(document.head.querySelectorAll("title")).toHaveLength(1)
    expect(document.head.querySelector("meta[name=description]").getAttribute("content")).toBe("2 unread")
    expect(document.getElementById("read").textContent).toBe("Read two")
  })

  it("gives back the title of the page when a deeper component goes away", async () => {
    document.head.innerHTML = `<title data-phem-head>Hello</title>`
    const page = `<template data-phem-head="3"><title>Inbox</title></template>`
    await mount(`${page}<button id="close" data-phem-on-click="c1.close">Close</button><article><template data-phem-head="4"><title>Hello</title></template></article>`)
    respond(`${page}<button id="close" data-phem-on-click="c1.close">Close</button>`)
    const done = nextDone()

    click("#close")
    await done

    expect(document.title).toBe("Inbox")
    expect(document.head.querySelectorAll("title")).toHaveLength(1)
  })
})

describe("the browser events of a redirect", () => {
  beforeEach(() => {
    sessionStorage.clear()
  })

  it("keeps the events of the answer before the visit", async () => {
    await mount(`<button data-phem-on-click="c1.delete">Delete</button>`)
    const events = [{ name: "toast", detail: { message: "Deleted" } }]
    let kept = null
    Turbo.visit.mockImplementationOnce(() => {
      kept = JSON.parse(sessionStorage.getItem("phem:flash"))
    })
    fetch.mockResolvedValueOnce(new Response(JSON.stringify({ redirect: "/items", events }), { status: 200 }))
    const toasts = []
    const listener = (e) => toasts.push(e.detail)
    window.addEventListener("phem:toast", listener)
    onTestFinished(() => window.removeEventListener("phem:toast", listener))
    const done = nextDone()
    click("button")
    await done

    expect(Turbo.visit).toHaveBeenCalledExactlyOnceWith("http://localhost:3000/items")
    expect(kept.events).toEqual(events)
    // The page that leaves does not show them.
    expect(toasts).toEqual([])
  })

  it("drops the events of a redirect to another site", async () => {
    await mount(`<button data-phem-on-click="c1.delete">Delete</button>`)
    fetch.mockResolvedValueOnce(new Response(JSON.stringify({ redirect: "https://other.example/x", events: [{ name: "toast", detail: { message: "Bye" } }] }), { status: 200 }))
    const done = nextDone()
    click("button")
    await done

    expect(Turbo.visit).toHaveBeenCalledExactlyOnceWith("https://other.example/x")
    expect(sessionStorage.getItem("phem:flash")).toBeNull()
  })

  it("dispatches the events of data-phem-flash one time, on the root element, after the children connect", async () => {
    class ChildController extends Controller {
      connect() {
        this.element.closest("#phem-root").addEventListener("phem:toast", (e) => calls.push(["child", e.detail]))
      }
    }
    const calls = []
    application.register("flash-child", ChildController)
    const flash = JSON.stringify([{ name: "toast", detail: { message: "Bye" } }, { name: "item-deleted", detail: { id: 7 } }]).replaceAll('"', "&quot;")
    const listener = (e) => calls.push([e.type, e.target.id, e.detail])
    window.addEventListener("phem:toast", listener)
    window.addEventListener("phem:item-deleted", listener)
    onTestFinished(() => {
      window.removeEventListener("phem:toast", listener)
      window.removeEventListener("phem:item-deleted", listener)
    })

    await mount(`<div data-controller="flash-child"></div>`, `data-phem-flash="${flash}"`)
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(calls).toEqual([
      ["child", { message: "Bye" }],
      ["phem:toast", "phem-root", { message: "Bye" }],
      ["phem:item-deleted", "phem-root", { id: 7 }],
    ])
    expect(document.getElementById("phem-root").hasAttribute("data-phem-flash")).toBe(false)
  })

  it("waits for a lazy phem-toast controller", async () => {
    sessionStorage.setItem("phem:flash", JSON.stringify({ at: Date.now(), events: [{ name: "toast", detail: { message: "Deleted" } }] }))
    const calls = []
    const listener = (e) => calls.push(["toast", e.detail])
    window.addEventListener("phem:toast", listener)
    onTestFinished(() => window.removeEventListener("phem:toast", listener))

    await mount(`<div id="toasts" data-controller="phem-toast"></div>`)
    await new Promise((resolve) => setTimeout(resolve, 50))

    expect(calls).toEqual([])

    // The module of the lazy controller loads.
    application.register("phem-toast", class extends Controller {
      connect() {
        calls.push(["connect"])
      }
    })
    await new Promise((resolve) => setTimeout(resolve, 50))

    expect(calls).toEqual([["connect"], ["toast", { message: "Deleted" }]])
  })

  it("dispatches the events after FLASH_WAIT when a phem-toast controller never loads", async () => {
    sessionStorage.setItem("phem:flash", JSON.stringify({ at: Date.now(), events: [{ name: "toast", detail: { message: "Deleted" } }] }))
    const toasts = []
    const listener = (e) => toasts.push(e.detail)
    window.addEventListener("phem:toast", listener)
    onTestFinished(() => window.removeEventListener("phem:toast", listener))
    // The module of the controller never loads.
    const lookup = vi.spyOn(Application.prototype, "getControllerForElementAndIdentifier").mockReturnValue(null)
    onTestFinished(() => lookup.mockRestore())

    await mount(`<div data-controller="phem-toast"></div>`)
    await new Promise((resolve) => setTimeout(resolve, 50))

    expect(toasts).toEqual([])

    // FLASH_WAIT passes.
    const now = Date.now()
    const clock = vi.spyOn(Date, "now").mockReturnValue(now + 3001)
    onTestFinished(() => clock.mockRestore())
    await new Promise((resolve) => setTimeout(resolve, 50))

    expect(toasts).toEqual([{ message: "Deleted" }])
  })

  it("drops the events when the stream of the page failed", async () => {
    const error = vi.spyOn(console, "error").mockImplementation(() => {})
    onTestFinished(() => error.mockRestore())
    sessionStorage.setItem("phem:flash", JSON.stringify({ at: Date.now(), events: [{ name: "toast", detail: { message: "Deleted" } }] }))
    const toasts = []
    const listener = (e) => toasts.push(e.detail)
    window.addEventListener("phem:toast", listener)
    onTestFinished(() => window.removeEventListener("phem:toast", listener))

    document.body.innerHTML = `
      <div id="phem-root" data-controller="phem" data-phem-streaming data-phem-flash="[]"><p>Items</p></div>
      <template data-phem-root-state data-phem-stream-error></template>`
    await new Promise((resolve) => setTimeout(resolve, 50))

    expect(toasts).toEqual([])
    expect(sessionStorage.getItem("phem:flash")).toBeNull()
    expect(document.getElementById("phem-root").hasAttribute("data-phem-flash")).toBe(false)
  })

  it("dispatches the kept events of the visit", async () => {
    sessionStorage.setItem("phem:flash", JSON.stringify({ at: Date.now(), events: [{ name: "toast", detail: { message: "Deleted" } }] }))
    const toasts = []
    const listener = (e) => toasts.push(e.detail)
    window.addEventListener("phem:toast", listener)
    onTestFinished(() => window.removeEventListener("phem:toast", listener))

    await mount(`<p>Items</p>`)
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(toasts).toEqual([{ message: "Deleted" }])
    expect(sessionStorage.getItem("phem:flash")).toBeNull()
  })
})
