import { afterEach, beforeAll, beforeEach, describe, expect, it } from "vitest"
import { Application } from "@hotwired/stimulus"
import PhemDialogController from "../dist/phem_dialog_controller.js"
import PhemSidebarController from "../dist/phem_sidebar_controller.js"
import { stubDialogs } from "./support.js"

let application

beforeAll(() => {
  stubDialogs()
  application = Application.start()
  application.register("phem-dialog", PhemDialogController)
  application.register("phem-sidebar", PhemSidebarController)
})

beforeEach(() => {
  document.cookie = "sidebar=; path=/; max-age=0"
})

afterEach(() => {
  document.body.innerHTML = ""
})

const $ = (id) => document.getElementById(id)
const settle = () => new Promise((resolve) => setTimeout(resolve, 0))

// A sidebar with its drawer. `small` is the CSS of a small screen: the panel is a drawer.
async function mount({ open = true, small = false, mode = "offcanvas", attributes = "" } = {}) {
  document.body.innerHTML = `
    <button id="detached" data-phem-sidebar-for="layout">Menu</button>
    <div id="layout" data-controller="phem-sidebar" data-phem-sidebar-open-value="${open}" ${attributes}>
      <div id="panel" data-controller="phem-dialog" data-phem-dialog-swipe-direction-value="left"
           data-phem-sidebar-target="panel" data-phem-sidebar-collapse="${mode}" style="--phem-sidebar-drawer: ${small ? 1 : 0}">
        <dialog id="dialog" role="group" aria-label="Sidebar" style="display: flex" data-phem-dialog-target="popup" data-phem-sidebar-target="dialog">
          <a id="link" href="#home">Home</a>
          <button id="rail" data-phem-sidebar-target="trigger" tabindex="-1"></button>
          <div id="inner" data-controller="phem-dialog"><dialog data-phem-dialog-target="popup"></dialog></div>
        </dialog>
      </div>
      <button id="trigger" data-phem-sidebar-target="trigger">Toggle</button>
    </div>`
  await settle()
}

const state = () => [$("panel").getAttribute("data-state"), $("panel").getAttribute("data-collapsible"), $("trigger").getAttribute("aria-expanded")]

// The CSS of the other screen.
async function resize(small) {
  $("panel").style.setProperty("--phem-sidebar-drawer", small ? "1" : "0")
  window.dispatchEvent(new Event("resize"))
  await settle()
}

describe("phem-sidebar", () => {
  it("collapses and expands the panel with each trigger", async () => {
    await mount({ mode: "icon" })
    expect(state()).toEqual(["expanded", "", "true"])
    expect($("trigger").getAttribute("aria-controls")).toBe("dialog")

    for (const id of ["trigger", "rail", "detached"]) {
      $(id).click()
      expect(state()).toEqual(["collapsed", "icon", "false"])
      expect($("detached").getAttribute("aria-expanded")).toBe("false")
      $(id).click()
      expect(state()).toEqual(["expanded", "", "true"])
    }

    expect($("dialog").open).toBe(false)
  })

  it("does nothing for a disabled trigger and a cancelled click", async () => {
    await mount()

    $("trigger").setAttribute("aria-disabled", "true")
    $("trigger").click()
    expect(state()[0]).toBe("expanded")

    $("detached").addEventListener("click", (event) => event.preventDefault())
    $("detached").click()
    expect(state()[0]).toBe("expanded")
  })

  it("takes a new state of the server", async () => {
    await mount()

    $("layout").setAttribute("data-phem-sidebar-open-value", "false")
    await settle()
    expect(state()).toEqual(["collapsed", "offcanvas", "false"])
  })

  it("keeps the state in the cookie, which wins on load", async () => {
    const attributes = 'data-phem-sidebar-cookie-value="sidebar"'
    await mount({ attributes })
    expect(document.cookie).toBe("")

    $("trigger").click()
    expect(document.cookie).toBe("sidebar=false")

    await mount({ attributes })
    expect(state()).toEqual(["collapsed", "offcanvas", "false"])

    document.cookie = "sidebar=other; path=/"
    await mount({ attributes })
    expect(state()[0]).toBe("expanded")
  })

  it("stores nothing with no cookie", async () => {
    await mount()

    $("trigger").click()
    expect(document.cookie).toBe("")
  })

  it("moves the focus out of a panel that goes off the screen", async () => {
    await mount()
    $("link").focus()
    application.getControllerForElementAndIdentifier($("layout"), "phem-sidebar").toggle()
    expect(document.activeElement).toBe($("detached"))

    await mount({ mode: "icon" })
    $("link").focus()
    application.getControllerForElementAndIdentifier($("layout"), "phem-sidebar").toggle()
    expect(document.activeElement).toBe($("link"))
  })

  it("opens the drawer on a small screen, and keeps the state of the large one", async () => {
    await mount({ open: false, small: true, mode: "icon", attributes: 'data-phem-sidebar-cookie-value="sidebar"' })
    expect(state()).toEqual(["expanded", "", "false"])

    $("trigger").click()
    await settle()
    expect($("dialog").open).toBe(true)
    expect($("dialog").hasAttribute("role")).toBe(false)
    expect(state()).toEqual(["expanded", "", "true"])
    expect(document.cookie).toBe("")

    $("dialog").dispatchEvent(new Event("cancel", { cancelable: true }))
    await settle()
    expect($("dialog").open).toBe(false)
    expect($("dialog").getAttribute("role")).toBe("group")
    expect(state()).toEqual(["expanded", "", "false"])

    await resize(false)
    expect(state()).toEqual(["collapsed", "icon", "false"])
  })

  it("closes the drawer when the screen gets larger", async () => {
    await mount({ small: true })
    $("trigger").click()
    await settle()
    await resize(false)
    await settle()

    expect($("dialog").open).toBe(false)
    expect($("dialog").getAttribute("role")).toBe("group")
    expect(state()).toEqual(["expanded", "", "true"])
  })

  it("closes the drawer for the cache of Turbo and for a kept layout", async () => {
    await mount({ small: true })
    $("trigger").click()
    await settle()
    document.dispatchEvent(new Event("turbo:before-cache"))
    expect($("dialog").open).toBe(false)
    expect($("dialog").getAttribute("role")).toBe("group")
    await settle()
    await settle()
    expect(state()).toEqual(["expanded", "", "false"])

    $("trigger").click()
    await settle()
    document.dispatchEvent(new Event("phem:layout-kept"))
    await settle()
    expect($("dialog").open).toBe(false)
  })

  it("ignores a dialog in the sidebar, and gives it no parent", async () => {
    await mount()

    $("inner").setAttribute("data-phem-dialog-open-value", "true")
    await settle()
    expect($("inner").firstElementChild.open).toBe(true)
    expect($("inner").firstElementChild.hasAttribute("data-nested")).toBe(false)
    expect($("dialog").hasAttribute("data-nested-dialog-open")).toBe(false)
    expect($("dialog").getAttribute("role")).toBe("group")
    expect(state()).toEqual(["expanded", "", "true"])
  })
})
