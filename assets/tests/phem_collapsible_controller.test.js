import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import PhemController from "../dist/phem_controller.js"
import PhemCollapsibleController from "../dist/phem_collapsible_controller.js"
import { click, mount, nextDone, respond, settle, stubElementReflection } from "./support.js"

let application

beforeAll(() => {
  application = Application.start()
  application.register("phem", PhemController)
  application.register("phem-collapsible", PhemCollapsibleController)
})

beforeEach(() => {
  vi.stubGlobal("fetch", vi.fn())
})

afterEach(() => {
  localStorage.clear()
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
  document.body.innerHTML = ""
})

// A section with a "Star" button that sends an event, a "Close" button, and the `attributes` of
// the controller element. The server render always gives a closed section.
function section(attributes = "", content = "") {
  return `<div id="section" data-controller="phem-collapsible" ${attributes}>
      <button id="open" data-phem-collapsible-target="trigger">Details</button>
      <div id="panel" data-phem-collapsible-target="panel" hidden>
        <button id="star" data-phem-on-click="c1.star">Star</button>
        <button id="close" data-action="phem-collapsible#close">Close</button>
        ${content}
      </div>
    </div>
    <p id="outside">Outside</p>`
}

// The panel, the trigger and the controller element must agree.
function isOpen() {
  const panel = document.getElementById("panel")
  const trigger = document.getElementById("open")
  const root = document.getElementById("section")
  const open = !panel.hidden
  const agree = [
    trigger.getAttribute("aria-expanded") === String(open),
    trigger.hasAttribute("data-panel-open") === open,
    panel.hasAttribute("data-open") === open,
    panel.hasAttribute("data-closed") === !open,
    root.hasAttribute("data-open") === open,
    root.hasAttribute("data-closed") === !open,
  ]
  if (agree.includes(false)) throw new Error(`The parts do not agree: ${agree}`)

  return open
}

// A list of rows with a section each, keyed by `data-phem-key`.
function rows(keys) {
  const row = (k) => `<li data-phem-key="${k}" data-controller="phem-collapsible">
      <button data-phem-collapsible-target="trigger">⋯</button>
      <span data-phem-collapsible-target="panel" hidden>Row ${k}</span>
    </li>`

  return `<ul>${keys.map(row).join("")}</ul><button id="change" data-phem-on-click="c1.change">Change</button>`
}

describe("phem-collapsible", () => {
  it("opens and closes the panel with a click on the trigger", async () => {
    await mount(section())

    expect(isOpen()).toBe(false)
    click("#open")
    expect(isOpen()).toBe(true)
    click("#open")
    expect(isOpen()).toBe(false)
  })

  it("links the trigger to the panel", async () => {
    await mount(section())

    const panel = document.getElementById("panel")
    expect(document.getElementById("open").getAttribute("aria-controls")).toBe("panel")
    expect(panel.getAttribute("data-closed")).toBe("")
  })

  it("gives no id to a panel with no id, and links it with an element reference, also after the morph", async () => {
    const restore = stubElementReflection()
    try {
      const markup = section().replace('id="panel" ', "")
      await mount(markup)
      respond(markup)

      const trigger = document.getElementById("open")
      const panel = document.querySelector("[data-phem-collapsible-target=panel]")
      expect(panel.id).toBe("")
      expect(trigger.ariaControlsElements).toEqual([panel])

      click("#open")
      const done = nextDone()
      click("#star")
      await done

      const morphed = document.querySelector("[data-phem-collapsible-target=panel]")
      expect(morphed.id).toBe("")
      expect(trigger.ariaControlsElements).toEqual([morphed])
    } finally {
      restore()
    }
  })

  it("stays open after the morph of an event", async () => {
    await mount(section())
    respond(section("", `<span id="new">New</span>`))
    click("#open")
    const done = nextDone()
    click("#star")
    await done

    expect(isOpen()).toBe(true)
    expect(document.getElementById("section").getAttribute("data-phem-collapsible-open-value")).toBe("true")
    expect(document.getElementById("new")).not.toBeNull()
  })

  it("stays open after an event that does not render its component again", async () => {
    const star = '<button id="save" data-phem-on-click="c1.star">Star</button>'
    const markup = section('data-phem-c="k1"') + star
    await mount(markup)
    click("#open")

    respond(`<template data-phem-keep="k1"></template><p id="outside">Outside</p>${star}`)
    let done = nextDone()
    click("#save")
    await done
    expect(isOpen()).toBe(true)

    // The same server render as the first one.
    respond(markup)
    done = nextDone()
    click("#save")
    await done
    expect(isOpen()).toBe(true)
  })

  it("gives the state to a panel that the morph adds", async () => {
    await mount(section())
    click("#open")
    const extra = section().replace('</div>\n    </div>', '</div>\n      <div id="more" data-phem-collapsible-target="panel" hidden>More</div>\n    </div>')
    respond(extra)
    const done = nextDone()
    click("#star")
    await done

    expect(document.getElementById("more").hidden).toBe(false)
    expect(document.getElementById("more").hasAttribute("data-open")).toBe(true)
  })

  it("keeps the other attributes of the server render", async () => {
    await mount(section())
    respond(section().replace('id="panel"', 'id="panel" class="wide"'))
    click("#open")
    const done = nextDone()
    click("#star")
    await done

    expect(document.getElementById("panel").className).toBe("wide")
    expect(isOpen()).toBe(true)
  })

  it("opens with the open value of the server render", async () => {
    await mount(section('data-phem-collapsible-open-value="true"'))

    expect(isOpen()).toBe(true)
  })

  it("closes with the close action", async () => {
    await mount(section())
    click("#open")
    click("#close")

    expect(isOpen()).toBe(false)
  })

  it("stays open on a click outside and on Escape", async () => {
    await mount(section())
    click("#open")
    click("#outside")
    document.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape", bubbles: true }))

    expect(isOpen()).toBe(true)
  })

  it("opens and closes with the open value of a new server render", async () => {
    await mount(section())
    respond(section('data-phem-collapsible-open-value="false"'))
    click("#open")
    const done = nextDone()
    click("#star")
    await done

    expect(isOpen()).toBe(false)
  })

  it("does not toggle on a disabled trigger", async () => {
    await mount(section().replace('id="open"', 'id="open" disabled'))
    document.getElementById("open").dispatchEvent(new MouseEvent("click", { bubbles: true }))

    expect(isOpen()).toBe(false)
  })

  it("sets the size of the content in CSS variables", async () => {
    await mount(section())
    const panel = document.getElementById("panel")
    Object.defineProperty(panel, "scrollHeight", { value: 120 })
    Object.defineProperty(panel, "scrollWidth", { value: 300 })
    click("#open")

    expect(panel.style.getPropertyValue("--collapsible-panel-height")).toBe("120px")
    expect(panel.style.getPropertyValue("--collapsible-panel-width")).toBe("300px")
  })

  it("measures the content with no alignment, and keeps the styles of the panel", async () => {
    // The content of a panel with `justify-content: flex-end` overflows to the top while the
    // height is 0, and the scroll size does not count it.
    await mount(section())
    const panel = document.getElementById("panel")
    panel.style.setProperty("align-items", "center")
    Object.defineProperty(panel, "scrollHeight", { get: () => (panel.style.getPropertyValue("justify-content") === "initial" ? 92 : 0) })
    Object.defineProperty(panel, "scrollWidth", { get: () => (panel.style.getPropertyValue("align-items") === "initial" ? 192 : 0) })
    click("#open")

    expect(panel.style.getPropertyValue("--collapsible-panel-height")).toBe("92px")
    expect(panel.style.getPropertyValue("--collapsible-panel-width")).toBe("192px")
    expect(panel.style.getPropertyValue("justify-content")).toBe("")
    expect(panel.style.getPropertyValue("align-items")).toBe("center")
    expect(panel.style.getPropertyPriority("align-items")).toBe("")
  })

  it("keeps data-ending-style until the end of the animation", async () => {
    await mount(section('data-phem-collapsible-open-value="true"'))
    const panel = document.getElementById("panel")
    let finish
    panel.getAnimations = () => [{ finished: new Promise((resolve) => (finish = resolve)) }]
    click("#open")

    expect(panel.hidden).toBe(false)
    expect(panel.hasAttribute("data-ending-style")).toBe(true)
    expect(panel.hasAttribute("data-closed")).toBe(true)

    finish()
    await new Promise((resolve) => setTimeout(resolve, 0))
    expect(panel.hidden).toBe(true)
    expect(panel.hasAttribute("data-ending-style")).toBe(false)
  })

  it("opens the panel that the search of the browser found with no animation", async () => {
    // The browser scrolls to the text: a height animation would move it away (Base UI sets
    // `transition-duration: 0s`).
    await mount(section('data-phem-collapsible-hidden-until-found-value="true"'))
    const panel = document.getElementById("panel")
    panel.dispatchEvent(new Event("beforematch", { bubbles: true }))

    expect(isOpen()).toBe(true)
    expect(panel.hasAttribute("data-starting-style")).toBe(false)
    expect(panel.getAttribute("data-instant")).toBe("")
    expect(panel.style.getPropertyValue("--collapsible-panel-height")).toBe("auto")
    expect(panel.style.getPropertyValue("--collapsible-panel-width")).toBe("auto")
  })

  it("gives the closed panel the size 0 at the end of the close", async () => {
    // A panel with hidden="until-found" stays in the layout: with the size in px, it gets its
    // open height again as an empty block.
    await mount(section('data-phem-collapsible-open-value="true" data-phem-collapsible-hidden-until-found-value="true"'))
    const panel = document.getElementById("panel")
    Object.defineProperty(panel, "scrollHeight", { value: 120 })
    Object.defineProperty(panel, "scrollWidth", { value: 300 })
    let finish
    panel.getAnimations = () => [{ finished: new Promise((resolve) => (finish = resolve)) }]
    click("#open")
    expect(panel.style.getPropertyValue("--collapsible-panel-height")).toBe("120px")

    finish()
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(panel.getAttribute("hidden")).toBe("until-found")
    expect(panel.style.getPropertyValue("--collapsible-panel-height")).toBe("0px")
    expect(panel.style.getPropertyValue("--collapsible-panel-width")).toBe("0px")
  })

  it("gives data-starting-style for the first frame of the open", async () => {
    await mount(section())
    const panel = document.getElementById("panel")
    click("#open")

    expect(panel.hasAttribute("data-starting-style")).toBe(true)
    await new Promise((resolve) => requestAnimationFrame(resolve))
    expect(panel.hasAttribute("data-starting-style")).toBe(false)
  })

  it("uses hidden=until-found with the hiddenUntilFound value, and opens on beforematch", async () => {
    await mount(section('data-phem-collapsible-hidden-until-found-value="true"'))
    const panel = document.getElementById("panel")

    expect(panel.getAttribute("hidden")).toBe("until-found")
    panel.dispatchEvent(new Event("beforematch", { bubbles: true }))
    expect(panel.hidden).toBe(false)
    expect(isOpen()).toBe(true)
  })

  it("uses hidden=until-found with the attribute of the panel", async () => {
    await mount(section().replace('id="panel"', 'id="panel" data-phem-collapsible-hidden-until-found'))
    const panel = document.getElementById("panel")

    expect(panel.getAttribute("hidden")).toBe("until-found")
    click("#open")
    click("#open")
    await settle()
    expect(panel.getAttribute("hidden")).toBe("until-found")
  })

  it("keeps the state of a nested collapsible apart", async () => {
    const nested = `<div id="outer" data-controller="phem-collapsible">
        <button id="outer-open" data-phem-collapsible-target="trigger">Outer</button>
        <div id="outer-panel" data-phem-collapsible-target="panel" hidden>
          <div data-controller="phem-collapsible">
            <button id="inner-open" data-phem-collapsible-target="trigger">Inner</button>
            <div id="inner-panel" data-phem-collapsible-target="panel" hidden>Inner</div>
          </div>
          <button id="save" data-phem-on-click="c1.save">Save</button>
        </div>
      </div>`
    await mount(nested)
    respond(nested)
    click("#outer-open")
    const done = nextDone()
    click("#save")
    await done

    expect(document.getElementById("outer-panel").hidden).toBe(false)
    expect(document.getElementById("inner-panel").hidden).toBe(true)
    click("#inner-open")
    expect(document.getElementById("inner-panel").hidden).toBe(false)
    expect(document.getElementById("outer-panel").hidden).toBe(false)
  })

  it("keeps the state on the keyed row when a row before it goes away", async () => {
    await mount(rows([1, 2]))
    respond(rows([2]))
    document.querySelector('[data-phem-key="2"] button').click()
    const done = nextDone()
    click("#change")
    await done

    expect(document.querySelector('[data-phem-key="2"] span').hidden).toBe(false)
  })

  it("keeps the state in localStorage with the persist value", async () => {
    const banner = section('data-phem-collapsible-open-value="true" data-phem-collapsible-persist-value="promo-2026"')
    await mount(banner)
    click("#close")

    expect(isOpen()).toBe(false)
    expect(localStorage.getItem("phem-collapsible:promo-2026")).toBe("false")

    // A reload: the stored state wins over the open value of the server render.
    document.body.innerHTML = ""
    await mount(banner)
    expect(isOpen()).toBe(false)

    click("#open")
    expect(localStorage.getItem("phem-collapsible:promo-2026")).toBe("true")
  })

  it("keeps no state in localStorage with no persist value", async () => {
    await mount(section())
    click("#open")

    expect(localStorage.length).toBe(0)
  })

  it("works when localStorage throws", async () => {
    vi.spyOn(Storage.prototype, "getItem").mockImplementation(() => { throw new Error("denied") })
    vi.spyOn(Storage.prototype, "setItem").mockImplementation(() => { throw new Error("denied") })
    await mount(section('data-phem-collapsible-persist-value="promo"'))
    click("#open")

    expect(isOpen()).toBe(true)
  })

  it("keeps a dismissed state after the morph of an event with the same open value", async () => {
    localStorage.setItem("phem-collapsible:promo", "false")
    const banner = section('data-phem-collapsible-open-value="true" data-phem-collapsible-persist-value="promo"')
    await mount(banner)
    respond(banner)
    const done = nextDone()
    click("#star")
    await done

    expect(isOpen()).toBe(false)
  })

  it("does not store an open by a new open value of the server render", async () => {
    await mount(section('data-phem-collapsible-persist-value="promo"'))
    respond(section('data-phem-collapsible-open-value="true" data-phem-collapsible-persist-value="promo"'))
    const done = nextDone()
    click("#star")
    await done

    expect(isOpen()).toBe(true)
    expect(localStorage.getItem("phem-collapsible:promo")).toBeNull()
  })

  it("does not store an open by the search of the browser", async () => {
    localStorage.setItem("phem-collapsible:promo", "false")
    await mount(section('data-phem-collapsible-persist-value="promo" data-phem-collapsible-hidden-until-found-value="true"'))
    document.getElementById("panel").dispatchEvent(new Event("beforematch", { bubbles: true }))

    expect(isOpen()).toBe(true)
    expect(localStorage.getItem("phem-collapsible:promo")).toBe("false")
  })

  it("gives the stored state to the other collapsibles with the same key", async () => {
    await mount(`${section('data-phem-collapsible-open-value="true" data-phem-collapsible-persist-value="promo"')}
      <div data-controller="phem-collapsible" data-phem-collapsible-open-value="true" data-phem-collapsible-persist-value="promo">
        <div id="footer-panel" data-phem-collapsible-target="panel">Footer</div>
      </div>`)
    click("#close")

    expect(document.getElementById("footer-panel").hidden).toBe(true)
  })

  it("gives the state that another tab stored", async () => {
    await mount(section('data-phem-collapsible-open-value="true" data-phem-collapsible-persist-value="promo"'))
    window.dispatchEvent(new StorageEvent("storage", { key: "phem-collapsible:promo", newValue: "false" }))

    expect(isOpen()).toBe(false)
  })

  it("takes the state of a new key, or the open value of the server render", async () => {
    localStorage.setItem("phem-collapsible:promo-2026", "false")
    await mount(section('data-phem-collapsible-open-value="true" data-phem-collapsible-persist-value="promo-2026"'))
    expect(isOpen()).toBe(false)

    respond(section('data-phem-collapsible-open-value="true" data-phem-collapsible-persist-value="promo-2027"'))
    click("#star")
    await nextDone()
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(isOpen()).toBe(true)
    expect(localStorage.getItem("phem-collapsible:promo-2027")).toBeNull()
  })
})

describe("phem-collapsible: the animation state of the element", () => {
  const root = () => document.getElementById("section")

  it("gives the element data-starting-style for the first frame of an open", async () => {
    await mount(section())
    click("#open")

    expect(root().hasAttribute("data-open")).toBe(true)
    expect(root().hasAttribute("data-starting-style")).toBe(true)

    await new Promise((resolve) => requestAnimationFrame(() => resolve()))
    expect(root().hasAttribute("data-starting-style")).toBe(false)
    expect(root().hidden).toBe(false)
  })

  it("keeps data-ending-style on the element until the end of the animations of the panel", async () => {
    await mount(section('data-phem-collapsible-open-value="true"'))
    let finish
    const finished = new Promise((resolve) => (finish = resolve))
    document.getElementById("panel").getAnimations = () => [{ finished }]
    // Another animation in the element (an icon of the trigger) does not count.
    root().getAnimations = () => [{ finished: new Promise(() => {}) }]
    click("#open")

    expect(root().hasAttribute("data-closed")).toBe(true)
    expect(root().hasAttribute("data-ending-style")).toBe(true)

    finish()
    await new Promise((resolve) => setTimeout(resolve, 0))
    expect(root().hasAttribute("data-ending-style")).toBe(false)
    expect(root().hidden).toBe(false)
  })
})

describe("phem-collapsible: the size of an open panel", () => {
  const panel = () => document.getElementById("panel")
  const size = () => [panel().style.getPropertyValue("--collapsible-panel-height"), panel().style.getPropertyValue("--collapsible-panel-width")]
  const frame = () => new Promise((resolve) => requestAnimationFrame(() => setTimeout(resolve, 0)))

  it("gives the panel the auto size at the end of the open, so content that grows is not cut", async () => {
    await mount(section())
    Object.defineProperty(panel(), "scrollHeight", { value: 120 })
    Object.defineProperty(panel(), "scrollWidth", { value: 300 })
    click("#open")

    // The open animation goes from 0 to the size of the content.
    expect(size()).toEqual(["120px", "300px"])

    await frame()
    expect(size()).toEqual(["auto", "auto"])
  })

  it("gives the auto size at the end of the animations of the open", async () => {
    await mount(section())
    Object.defineProperty(panel(), "scrollHeight", { value: 120 })
    let finish
    const finished = new Promise((resolve) => (finish = resolve))
    panel().getAnimations = () => [{ finished }]
    click("#open")

    await frame()
    expect(size()[0]).toBe("120px")

    finish()
    await frame()
    expect(size()[0]).toBe("auto")
  })

  it("gives an open panel of the server render the auto size at once", async () => {
    await mount(section('data-phem-collapsible-open-value="true"'))

    expect(size()).toEqual(["auto", "auto"])
  })

  it("keeps the auto size after the morph of an event", async () => {
    await mount(section('data-phem-collapsible-open-value="true"'))

    respond(section('data-phem-collapsible-open-value="true"'))
    const done = nextDone()
    click("#star")
    await done

    expect(isOpen()).toBe(true)
    expect(size()).toEqual(["auto", "auto"])
  })

  it("starts the close from the size of the content in px", async () => {
    await mount(section('data-phem-collapsible-open-value="true"'))
    expect(size()[0]).toBe("auto")
    Object.defineProperty(panel(), "scrollHeight", { value: 120 })
    panel().getAnimations = () => [{ finished: new Promise(() => {}) }]
    click("#open")

    expect(panel().hasAttribute("data-ending-style")).toBe(true)
    expect(size()[0]).toBe("120px")
  })

  it("does not give the auto size to a panel that closes before the end of the open", async () => {
    await mount(section())
    Object.defineProperty(panel(), "scrollHeight", { value: 120 })
    let finish
    const finished = new Promise((resolve) => (finish = resolve))
    panel().getAnimations = () => [{ finished }]
    click("#open")
    click("#open")

    finish()
    await frame()
    expect(isOpen()).toBe(false)
    expect(size()[0]).toBe("0px")
  })

  it("keeps the size in px after a morph during the open animation", async () => {
    await mount(section())
    Object.defineProperty(panel(), "scrollHeight", { value: 120 })
    panel().getAnimations = () => [{ finished: new Promise(() => {}) }]
    click("#open")
    await frame()

    respond(section())
    const done = nextDone()
    click("#star")
    await done

    expect(isOpen()).toBe(true)
    expect(size()[0]).toBe("120px")
  })

  it("gives the auto size to an open panel that the morph adds", async () => {
    await mount(section('data-phem-collapsible-open-value="true"'))

    const extra = `<div id="extra" data-phem-collapsible-target="panel" hidden>More</div>`
    respond(section('data-phem-collapsible-open-value="true"', extra))
    const done = nextDone()
    click("#star")
    await done
    await frame()

    const added = document.getElementById("extra")
    expect(added.hidden).toBe(false)
    expect(added.style.getPropertyValue("--collapsible-panel-height")).toBe("auto")
  })

  it("gives the auto size after an open of the search of the browser", async () => {
    await mount(section('data-phem-collapsible-hidden-until-found-value="true"'))

    panel().dispatchEvent(new Event("beforematch", { bubbles: true }))
    await frame()

    expect(isOpen()).toBe(true)
    expect(size()).toEqual(["auto", "auto"])
  })
})
