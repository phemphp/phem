import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import PhemController from "../dist/phem_controller.js"
import PhemToastController from "../dist/phem_toast_controller.js"
import { click, mount, nextDone, respond } from "./support.js"

let application

beforeAll(() => {
  application = Application.start()
  application.register("phem", PhemController)
  application.register("phem-toast", PhemToastController)
})

beforeEach(() => {
  vi.stubGlobal("fetch", vi.fn())
})

afterEach(() => {
  vi.useRealTimers()
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
  document.body.innerHTML = ""
})

// The toast element, a "Save" button that sends an event, and the `attributes` of the controller
// element. The server render has no toasts.
function page(attributes = "") {
  return `<div id="toasts" data-controller="phem-toast" ${attributes}></div>
    <button id="save" data-phem-on-click="c1.save">Save</button>`
}

function toasts() {
  return [...document.querySelectorAll("#toasts > [data-phem-toast]")]
}

function messages() {
  return toasts().map((el) => el.querySelector("[data-phem-toast-description]").textContent)
}

function toast(detail) {
  window.dispatchEvent(new CustomEvent("phem:toast", { detail }))
}

// A focus of the keyboard (Tab). jsdom does not keep `:focus-visible` after a mouse event.
function tabTo(el) {
  const matches = el.matches.bind(el)
  el.matches = (selector) => selector === ":focus-visible" || matches(selector)
  el.focus()
}

// Sends the "Save" event, and waits for its end.
async function save() {
  const done = nextDone()
  click("#save")
  await done
}

describe("phem-toast", () => {
  it("shows the phem:toast browser event of a handler", async () => {
    await mount(page())
    respond(page(), {}, { events: [{ name: "toast", detail: { message: "Saved", type: "success" } }] })
    await save()

    expect(messages()).toEqual(["Saved"])
    expect(toasts()[0].getAttribute("data-type")).toBe("success")
  })

  it("keeps the toasts and the live region after the morph of an event", async () => {
    await mount(page())
    toast("First")
    respond(page(), {}, { events: [{ name: "toast", detail: "Second" }] })
    await save()

    expect(messages()).toEqual(["Second", "First"])
    expect(document.getElementById("toasts").getAttribute("aria-live")).toBe("polite")
  })

  it("keeps the aria-live attribute of the server render", async () => {
    await mount(page(`aria-live="assertive"`))
    respond(page(`aria-live="off"`))
    await save()

    expect(document.getElementById("toasts").getAttribute("aria-live")).toBe("off")
  })

  it("shows the title of a toast, and removes the title part of a toast with no title", async () => {
    await mount(page())
    toast({ message: "The file is in your downloads.", title: "Export <b>complete</b>" })
    toast("Saved")

    const [second, first] = toasts().map((el) => el.querySelector("[data-phem-toast-title]"))
    expect(first.textContent).toBe("Export <b>complete</b>")
    expect(second).toBeNull()
    expect(messages()).toEqual(["Saved", "The file is in your downloads."])
  })

  it("shows no title for a title that is not a text or a number", async () => {
    await mount(page())
    toast({ message: "One", title: true })
    toast({ message: "Two", title: { a: 1 } })
    toast({ message: "Three", title: "  " })
    toast({ message: "Four", title: 4 })

    expect(toasts().map((el) => el.querySelector("[data-phem-toast-title]")?.textContent ?? null)).toEqual(["4", null, null, null])
  })

  it("does not show a toast with a title again when the template has no title part", async () => {
    await mount(`<div id="toasts" data-controller="phem-toast">
        <template data-phem-toast-target="template"><div class="toast"><p data-phem-toast-description></p></div></template>
      </div>`)
    toast({ message: "Saved", title: "Profile" })
    toast({ message: "Saved", title: "Profile" })

    expect(toasts()).toHaveLength(1)
    expect(toasts()[0].textContent).toBe("Saved")
  })

  it("shows a toast again when its title is not the title of the toast on the screen", async () => {
    await mount(page())
    toast({ message: "Saved", title: "Profile" })
    toast({ message: "Saved", title: "Profile" })
    expect(toasts()).toHaveLength(1)

    toast({ message: "Saved", title: "Settings" })
    toast("Saved")
    expect(toasts()).toHaveLength(3)
  })

  it("marks the content part of the toasts behind the last one, and gives it the state of the stack", async () => {
    await mount(page())
    toast("One")
    toast("Two")
    const contents = () => toasts().map((el) => el.querySelector("[data-phem-toast-content]"))

    expect(contents().map((el) => el.hasAttribute("data-behind"))).toEqual([false, true])
    expect(contents().map((el) => el.hasAttribute("data-expanded"))).toEqual([false, false])

    document.getElementById("toasts").dispatchEvent(new MouseEvent("mouseover", { bubbles: true }))
    expect(contents().map((el) => el.hasAttribute("data-expanded"))).toEqual([true, true])

    toasts()[0].querySelector("[data-phem-toast-close]").click()
    expect(contents()[0].hasAttribute("data-behind")).toBe(false)
  })

  it("shows a string detail as the message, and no type by default", async () => {
    await mount(page())
    toast("Hello")

    expect(messages()).toEqual(["Hello"])
    expect(toasts()[0].hasAttribute("data-type")).toBe(false)
  })

  it("shows the message as text, not HTML", async () => {
    await mount(page())
    toast("<img src=x onerror=alert(1)>")

    expect(toasts()[0].querySelector("img")).toBeNull()
    expect(messages()).toEqual(["<img src=x onerror=alert(1)>"])
  })

  it("shows nothing for a detail with no message", async () => {
    await mount(page())
    toast(null)
    toast({ type: "success" })
    toast("")

    expect(toasts()).toEqual([])
  })

  it("shows the error message in place of the default message of a failed event", async () => {
    await mount(page(`data-phem-toast-error-message-value="Not saved."`))
    fetch.mockResolvedValueOnce(new Response("Error", { status: 500 }))
    await save()

    expect(messages()).toEqual(["Not saved."])
    expect(toasts()[0].getAttribute("data-type")).toBe("error")
    expect(document.querySelector(".phem-error")).toBeNull()
  })

  it("shows nothing for a failed event when a listener before it shows its own message", async () => {
    await mount(page())
    document.getElementById("phem-root").addEventListener("phem:error", (event) => event.preventDefault())
    fetch.mockResolvedValueOnce(new Response("Error", { status: 500 }))
    await save()

    expect(toasts()).toEqual([])
    expect(document.querySelector(".phem-error")).toBeNull()
  })

  it("shows the rate limited message", async () => {
    await mount(page(`data-phem-toast-rate-limited-message-value="Slow down."`))
    vi.spyOn(console, "warn").mockImplementation(() => {})
    fetch.mockResolvedValueOnce(new Response("", { status: 429, headers: { "Retry-After": "10" } }))
    await save()

    expect(messages()).toEqual(["Slow down."])
    expect(toasts()[0].getAttribute("data-type")).toBe("warning")
  })

  it("shows the detail of another event with the show action", async () => {
    await mount(`<div id="toasts" data-controller="phem-toast" data-action="cart:added@window->phem-toast#show"></div>`)
    window.dispatchEvent(new CustomEvent("cart:added", { detail: { message: "Added" } }))

    expect(messages()).toEqual(["Added"])
  })

  it("removes a toast after the duration, or with its close button", async () => {
    await mount(page(`data-phem-toast-duration-value="1000"`))
    vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout"] })
    toast("First")
    toast({ message: "Second", duration: 3000 })
    toast({ message: "Third", duration: 0 })

    vi.advanceTimersByTime(1000)
    expect(messages()).toEqual(["Third", "Second"])

    vi.advanceTimersByTime(2000)
    expect(messages()).toEqual(["Third"])

    vi.advanceTimersByTime(60000)
    expect(messages()).toEqual(["Third"])

    const close = toasts()[0].querySelector("[data-phem-toast-close]")
    expect(close.getAttribute("aria-label")).toBe("Close")
    close.click()
    expect(toasts()).toEqual([])
  })

  it("stops the time while the pointer or the focus is on the toast", async () => {
    await mount(page(`data-phem-toast-duration-value="1000"`))
    vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout", "Date"] })
    toast("Hello")
    const el = toasts()[0]
    const close = el.querySelector("[data-phem-toast-close]")

    el.dispatchEvent(new MouseEvent("mouseover", { bubbles: true }))
    vi.advanceTimersByTime(5000)
    expect(toasts()).toHaveLength(1)

    // The pointer moves to the close button, in the toast: the time stays stopped.
    el.dispatchEvent(new MouseEvent("mouseout", { bubbles: true, relatedTarget: close }))
    vi.advanceTimersByTime(5000)
    expect(toasts()).toHaveLength(1)

    tabTo(close)
    el.dispatchEvent(new MouseEvent("mouseout", { bubbles: true, relatedTarget: document.body }))
    vi.advanceTimersByTime(5000)
    expect(toasts()).toHaveLength(1)

    close.blur()
    vi.advanceTimersByTime(999)
    expect(toasts()).toHaveLength(1)
    vi.advanceTimersByTime(1)
    expect(toasts()).toEqual([])
  })

  it("keeps the toasts and the live region after a move of the element", async () => {
    await mount(page())
    toast("Hello")
    const el = document.getElementById("toasts")
    el.parentElement.append(el)
    await new Promise((resolve) => setTimeout(resolve, 0))
    respond(page())
    await save()

    expect(messages()).toEqual(["Hello"])
    expect(el.getAttribute("aria-live")).toBe("polite")
  })

  it("gives the time and the close button to a toast of a cloned page", async () => {
    await mount(page(`data-phem-toast-duration-value="1000"`))
    toast({ message: "First", duration: 0 })
    toast("Second")
    vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout"] })

    // A page from the Turbo cache: a copy of the elements, with no listeners.
    document.body.innerHTML = document.body.innerHTML
    await vi.advanceTimersByTimeAsync(0)
    expect(messages()).toEqual(["Second", "First"])

    await vi.advanceTimersByTimeAsync(1000)
    expect(messages()).toEqual(["First"])

    toasts()[0].querySelector("[data-phem-toast-close]").click()
    expect(toasts()).toEqual([])
  })

  it("shows an event in one element only", async () => {
    await mount(`<div id="toasts" data-controller="phem-toast" data-action="phem:toast@window->phem-toast#show"></div>
      <div id="other" data-controller="phem-toast"></div>`)
    toast("Hello")

    expect(document.querySelectorAll("[data-phem-toast]")).toHaveLength(1)
  })

  it("shows a toast again only when the same toast is not on the screen", async () => {
    await mount(page(`data-phem-toast-duration-value="1000"`))
    vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout"] })
    toast("Saved")
    vi.advanceTimersByTime(800)
    toast("Saved")
    toast({ message: "Saved", type: "success" })

    expect(messages()).toEqual(["Saved", "Saved"])

    // The second "Saved" started the time of the first toast again.
    vi.advanceTimersByTime(800)
    expect(messages()).toEqual(["Saved", "Saved"])
  })

  it("uses no type and the default duration for a detail that is not valid", async () => {
    await mount(page(`data-phem-toast-duration-value="1000"`))
    vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout"] })
    toast({ message: "Hello", type: "info phem-error", duration: "long" })

    expect(toasts()[0].hasAttribute("data-type")).toBe(false)
    vi.advanceTimersByTime(999)
    expect(toasts()).toHaveLength(1)
    vi.advanceTimersByTime(1)
    expect(toasts()).toEqual([])
  })

  it("adds a new element of the server render to the element with the toasts", async () => {
    await mount(page())
    toast("Hello")
    respond(`<div id="toasts" data-controller="phem-toast"><div id="title">Title</div></div>
      <button id="save" data-phem-on-click="c1.save">Save</button>`)
    await save()

    expect(document.getElementById("title")).not.toBeNull()
    expect(messages()).toEqual(["Hello"])
  })

  it("makes the toasts from the template of the app", async () => {
    await mount(`<div id="toasts" data-controller="phem-toast">
        <template data-phem-toast-target="template">
          <div class="card"><strong>Note</strong><p data-phem-toast-description></p><button data-phem-toast-close>Close</button></div>
        </template>
      </div>`)
    toast({ message: "Saved", type: "success" })

    const el = toasts()[0]
    expect(el.className).toBe("card")
    expect(el.getAttribute("data-type")).toBe("success")
    expect(el.querySelector("strong").textContent).toBe("Note")
    expect(messages()).toEqual(["Saved"])
    el.querySelector("[data-phem-toast-close]").click()
    expect(toasts()).toEqual([])
  })

  it("gives the position in the stack, and marks the toasts over the limit", async () => {
    await mount(page(`data-phem-toast-limit-value="2"`))
    toast("First")
    toast("Second")
    toast("Third")

    const [third, second, first] = toasts()
    expect(third.style.getPropertyValue("--toast-index")).toBe("0")
    expect(second.style.getPropertyValue("--toast-index")).toBe("1")
    expect(first.style.getPropertyValue("--toast-index")).toBe("2")
    expect(first.hasAttribute("data-limited")).toBe(true)
    expect(first.hasAttribute("inert")).toBe(true)
    expect(second.hasAttribute("data-limited")).toBe(false)
    expect(second.hasAttribute("inert")).toBe(false)
    expect(third.querySelector("[data-phem-toast-description]").hasAttribute("data-type")).toBe(false)
    expect(third.querySelector("[data-phem-toast-close]").hasAttribute("data-type")).toBe(false)

    third.querySelector("[data-phem-toast-close]").click()
    expect(first.hasAttribute("data-limited")).toBe(false)
    expect(first.style.getPropertyValue("--toast-index")).toBe("1")
  })

  it("shows a new toast for the same message while the old one goes away", async () => {
    await mount(page())
    toast("Saved")
    const old = toasts()[0]
    old.getAnimations = () => [{ finished: new Promise(() => {}) }]
    old.querySelector("[data-phem-toast-close]").click()
    toast("Saved")

    expect(toasts()).toHaveLength(2)
    expect(toasts()[0]).not.toBe(old)
    expect(toasts()[0].hasAttribute("data-ending-style")).toBe(false)
  })

  it("measures the height of the content of a toast, and removes the height of the last toast with no toast", async () => {
    // The CSS of the app can give a toast the height of the last toast
    // (`height: var(--toast-frontmost-height)`): its own height is its height with `height: auto`.
    const height = vi.spyOn(HTMLElement.prototype, "offsetHeight", "get").mockImplementation(function () {
      return this.hasAttribute("data-phem-toast") ? (this.style.getPropertyValue("height") === "auto" ? 70 : 2) : 0
    })
    await mount(page(`data-phem-toast-duration-value="0"`))
    const root = document.getElementById("toasts")
    toast("First")

    expect(toasts()[0].style.getPropertyValue("--toast-height")).toBe("70px")
    expect(toasts()[0].style.getPropertyValue("height")).toBe("")
    expect(root.style.getPropertyValue("--toast-frontmost-height")).toBe("70px")

    click("#toasts [data-phem-toast-close]")
    expect(toasts()).toEqual([])
    expect(root.style.getPropertyValue("--toast-frontmost-height")).toBe("")

    toast("Second")
    expect(toasts()[0].style.getPropertyValue("--toast-height")).toBe("70px")
    expect(root.style.getPropertyValue("--toast-frontmost-height")).toBe("70px")
    height.mockRestore()
  })

  it("removes a toast after the animation of data-ending-style", async () => {
    await mount(page())
    toast("Hello")
    const el = toasts()[0]
    let finish
    el.getAnimations = () => [{ finished: new Promise((resolve) => (finish = resolve)) }]
    el.querySelector("[data-phem-toast-close]").click()

    expect(el.isConnected).toBe(true)
    expect(el.hasAttribute("data-ending-style")).toBe(true)
    finish()
    await new Promise((resolve) => setTimeout(resolve, 0))
    expect(el.isConnected).toBe(false)
  })

  it("shows the error message of the root element when the element has no error message", async () => {
    await mount(page(), `data-phem-error-message-value="Root text."`)
    fetch.mockResolvedValueOnce(new Response("Error", { status: 500 }))
    await save()

    expect(messages()).toEqual(["Root text."])
  })

  it("expands the stack on hover, and stops the time of all the toasts", async () => {
    await mount(page(`data-phem-toast-duration-value="1000"`))
    vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout"] })
    toast("First")
    toast("Second")
    const root = document.getElementById("toasts")
    const [second, first] = toasts()

    expect(first.style.getPropertyValue("--toast-offset-y")).toBe("0px")
    expect(first.style.getPropertyValue("--toast-height")).toBe("0px")
    expect(root.style.getPropertyValue("--toast-frontmost-height")).toBe("0px")

    second.dispatchEvent(new MouseEvent("mouseover", { bubbles: true }))
    expect(root.hasAttribute("data-expanded")).toBe(true)
    expect(first.hasAttribute("data-expanded")).toBe(true)

    // A new toast of an expanded stack waits too.
    toast("Third")
    expect(toasts()[0].hasAttribute("data-expanded")).toBe(true)
    vi.advanceTimersByTime(5000)
    expect(messages()).toEqual(["Third", "Second", "First"])

    second.dispatchEvent(new MouseEvent("mouseout", { bubbles: true, relatedTarget: document.body }))
    expect(root.hasAttribute("data-expanded")).toBe(false)
    expect(first.hasAttribute("data-expanded")).toBe(false)
    vi.advanceTimersByTime(1000)
    expect(toasts()).toEqual([])
  })

  describe("a swipe", () => {
    function pointer(type, x, y, target = document) {
      target.dispatchEvent(new PointerEvent(type, { bubbles: true, isPrimary: true, button: 0, pointerId: 1, clientX: x, clientY: y }))
    }

    it("closes a toast after 40 px in a direction of the swipe", async () => {
      await mount(page())
      toast("Hello")
      const el = toasts()[0]

      pointer("pointerdown", 100, 100, el)
      pointer("pointermove", 120, 100)
      expect(el.hasAttribute("data-swiping")).toBe(true)
      expect(el.style.getPropertyValue("--toast-swipe-movement-x")).toBe("20px")
      expect(el.style.getPropertyValue("--toast-swipe-movement-y")).toBe("0px")

      pointer("pointermove", 145, 100)
      pointer("pointerup", 145, 100)
      expect(el.hasAttribute("data-swiping")).toBe(false)
      expect(el.getAttribute("data-swipe-direction")).toBe("right")
      expect(el.isConnected).toBe(false)
    })

    it("gives the toast its place again after a short swipe, and starts its time again", async () => {
      await mount(page(`data-phem-toast-duration-value="1000"`))
      vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout"] })
      toast("Hello")
      const el = toasts()[0]

      pointer("pointerdown", 100, 100, el)
      pointer("pointermove", 100, 130)
      vi.advanceTimersByTime(5000)
      expect(el.isConnected).toBe(true)

      pointer("pointerup", 100, 130)
      expect(el.hasAttribute("data-swiping")).toBe(false)
      expect(el.style.getPropertyValue("--toast-swipe-movement-y")).toBe("0px")
      vi.advanceTimersByTime(1000)
      expect(el.isConnected).toBe(false)
    })

    it("resists a swipe in another direction, and does not close the toast", async () => {
      await mount(page())
      toast("Hello")
      const el = toasts()[0]

      pointer("pointerdown", 100, 100, el)
      pointer("pointermove", 100, 0)
      expect(el.style.getPropertyValue("--toast-swipe-movement-y")).toBe("-10px")

      pointer("pointerup", 100, 0)
      expect(el.isConnected).toBe(true)
    })

    it("closes in the directions of the swipe-direction value, and not on a press on the close button", async () => {
      await mount(page(`data-phem-toast-swipe-direction-value="up"`))
      toast("Hello")
      const el = toasts()[0]

      pointer("pointerdown", 100, 100, el.querySelector("[data-phem-toast-close]"))
      pointer("pointermove", 100, 0)
      expect(el.hasAttribute("data-swiping")).toBe(false)
      pointer("pointerup", 100, 0)

      pointer("pointerdown", 100, 100, el)
      pointer("pointermove", 100, 50)
      pointer("pointerup", 100, 50)
      expect(el.getAttribute("data-swipe-direction")).toBe("up")
      expect(el.isConnected).toBe(false)
    })

    it("does not swipe with an empty swipe-direction value", async () => {
      await mount(page(`data-phem-toast-swipe-direction-value=""`))
      toast("Hello")
      const el = toasts()[0]

      pointer("pointerdown", 100, 100, el)
      pointer("pointermove", 200, 100)
      pointer("pointerup", 200, 100)
      expect(el.isConnected).toBe(true)
    })
  })

  it("keeps the state of the stack after the morph of an event", async () => {
    await mount(page())
    toast("Hello")
    const root = document.getElementById("toasts")
    toasts()[0].dispatchEvent(new MouseEvent("mouseover", { bubbles: true }))
    respond(page())
    await save()

    expect(root.hasAttribute("data-expanded")).toBe(true)
    expect(root.style.getPropertyValue("--toast-frontmost-height")).toBe("0px")
  })

  it("closes the stack when the last toast goes with the focus on it", async () => {
    await mount(page(`data-phem-toast-duration-value="1000"`))
    vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout"] })
    toast("First")
    const close = toasts()[0].querySelector("[data-phem-toast-close]")
    tabTo(close)
    expect(document.getElementById("toasts").hasAttribute("data-expanded")).toBe(true)

    // The toast goes with no focusout, as in Firefox.
    close.dispatchEvent(new MouseEvent("click", { bubbles: true }))
    expect(document.getElementById("toasts").hasAttribute("data-expanded")).toBe(false)

    toast("Second")
    vi.advanceTimersByTime(1000)
    expect(toasts()).toEqual([])
  })
})

describe("phem-toast: the landmark and the keyboard", () => {
  const root = () => document.getElementById("toasts")

  function key(target, key, init = {}) {
    const event = new KeyboardEvent("keydown", { key, bubbles: true, cancelable: true, ...init })
    target.dispatchEvent(event)

    return event
  }

  it("makes the element a labelled region, and keeps its attributes after the morph", async () => {
    await mount(page())

    expect(root().getAttribute("role")).toBe("region")
    expect(root().getAttribute("aria-label")).toBe("Notifications")
    expect(root().getAttribute("tabindex")).toBe("-1")
    expect(root().getAttribute("aria-live")).toBe("polite")
    expect(root().getAttribute("aria-atomic")).toBe("false")
    expect(root().getAttribute("aria-relevant")).toBe("additions text")

    respond(page())
    await save()

    expect(root().getAttribute("role")).toBe("region")
    expect(root().getAttribute("aria-label")).toBe("Notifications")
    expect(root().getAttribute("tabindex")).toBe("-1")
  })

  it("uses the label value, and keeps the attributes of the server render", async () => {
    await mount(page(`data-phem-toast-label-value="Messages" role="log"`))

    expect(root().getAttribute("aria-label")).toBe("Messages")
    expect(root().getAttribute("role")).toBe("log")
  })

  it("makes each toast a dialog that can have the focus", async () => {
    await mount(page())
    toast({ message: "Saved", title: "Done" })
    const el = toasts()[0]

    expect(el.getAttribute("role")).toBe("dialog")
    expect(el.getAttribute("tabindex")).toBe("0")
    expect(el.getAttribute("aria-modal")).toBe("false")
    expect(document.getElementById(el.getAttribute("aria-labelledby")).textContent).toBe("Done")
    expect(document.getElementById(el.getAttribute("aria-describedby")).textContent).toBe("Saved")

    toast("No title")
    expect(toasts()[0].hasAttribute("aria-labelledby")).toBe(false)
  })

  it("gives each toast the swipe variables with 0px", async () => {
    await mount(page())
    toast("Hello")

    expect(toasts()[0].style.getPropertyValue("--toast-swipe-movement-x")).toBe("0px")
    expect(toasts()[0].style.getPropertyValue("--toast-swipe-movement-y")).toBe("0px")
  })

  it("moves the focus to the element on F6 while it has a toast, and back on Shift+Tab", async () => {
    await mount(page())
    document.getElementById("save").focus()

    // No toast: the browser keeps its F6.
    expect(key(document.getElementById("save"), "F6").defaultPrevented).toBe(false)
    expect(document.activeElement.id).toBe("save")

    toast("Hello")
    expect(key(document.getElementById("save"), "F6").defaultPrevented).toBe(true)
    expect(document.activeElement).toBe(root())
    expect(root().hasAttribute("data-expanded")).toBe(true)

    expect(key(root(), "Tab", { shiftKey: true }).defaultPrevented).toBe(true)
    expect(document.activeElement.id).toBe("save")
  })

  it("keeps the element that gets the focus back when F6 comes with the focus on a toast", async () => {
    await mount(page())
    document.getElementById("save").focus()
    toast("Hello")
    key(document.getElementById("save"), "F6")

    const el = toasts()[0]
    el.focus()
    expect(key(el, "F6").defaultPrevented).toBe(true)
    expect(document.activeElement).toBe(root())

    el.focus()
    key(el, "Escape")
    expect(document.activeElement.id).toBe("save")
  })

  it("gives the focus back on Tab after the last element of the toasts", async () => {
    await mount(page())
    document.getElementById("save").focus()
    toast("Hello")
    key(document.getElementById("save"), "F6")

    const close = toasts()[0].querySelector("[data-phem-toast-close]")
    close.focus()
    expect(key(close, "Tab").defaultPrevented).toBe(true)
    expect(document.activeElement.id).toBe("save")
  })

  it("closes the toast with the focus on Escape, and moves the focus", async () => {
    await mount(page())
    document.getElementById("save").focus()
    toast("First")
    toast("Second")
    key(document.getElementById("save"), "F6")
    const [second, first] = toasts()

    // The newest toast: the focus goes to the next, older toast.
    tabTo(second)
    expect(key(second, "Escape").defaultPrevented).toBe(true)
    expect(messages()).toEqual(["First"])
    expect(document.activeElement).toBe(first)

    // The last toast: the focus goes back to the element that had it before F6.
    key(first, "Escape")
    expect(toasts()).toEqual([])
    expect(document.activeElement.id).toBe("save")
  })
})

describe("phem-toast: the time, the swipe, the order and the attributes, as in Base UI", () => {
  const root = () => document.getElementById("toasts")

  function pointer(type, x, y, target = document) {
    target.dispatchEvent(new PointerEvent(type, { bubbles: true, isPrimary: true, button: 0, pointerId: 1, clientX: x, clientY: y }))
  }

  function hover() {
    root().dispatchEvent(new MouseEvent("mouseover", { bubbles: true }))
  }

  function leave() {
    root().dispatchEvent(new MouseEvent("mouseout", { bubbles: true }))
  }

  it("keeps the time that remains after a hover, and does not start the full time again", async () => {
    await mount(page(`data-phem-toast-duration-value="1000"`))
    vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout", "Date", "performance"] })
    toast("Hello")

    vi.advanceTimersByTime(600)
    hover()
    vi.advanceTimersByTime(5000)
    expect(toasts()).toHaveLength(1)

    leave()
    vi.advanceTimersByTime(399)
    expect(toasts()[0].hasAttribute("data-ending-style") || !toasts()[0].isConnected).toBe(false)

    vi.advanceTimersByTime(1)
    expect(toasts().every((el) => el.hasAttribute("data-ending-style"))).toBe(true)
  })

  it("stops the time when the window loses the focus, and starts it again when it gets the focus", async () => {
    await mount(page(`data-phem-toast-duration-value="1000"`))
    vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout", "Date", "performance"] })
    toast("Hello")

    vi.advanceTimersByTime(400)
    window.dispatchEvent(new Event("blur"))
    vi.advanceTimersByTime(5000)
    expect(toasts()).toHaveLength(1)
    expect(toasts()[0].hasAttribute("data-ending-style")).toBe(false)

    window.dispatchEvent(new Event("focus"))
    vi.advanceTimersByTime(599)
    expect(toasts()[0].hasAttribute("data-ending-style")).toBe(false)

    vi.advanceTimersByTime(1)
    expect(toasts().every((el) => el.hasAttribute("data-ending-style"))).toBe(true)
  })

  it("follows the pointer with no transition during a swipe", async () => {
    await mount(page())
    toast("Hello")
    const el = toasts()[0]

    pointer("pointerdown", 100, 100, el)
    pointer("pointermove", 120, 100)
    expect(el.style.getPropertyValue("transition")).toBe("none")

    pointer("pointerup", 120, 100)
    expect(el.style.getPropertyValue("transition")).toBe("")
  })

  it("moves a diagonal swipe on one axis only", async () => {
    await mount(page())
    toast("Hello")
    const el = toasts()[0]

    pointer("pointerdown", 100, 100, el)
    pointer("pointermove", 120, 108)
    pointer("pointermove", 125, 130)
    expect(el.style.getPropertyValue("--toast-swipe-movement-x")).toBe("25px")
    expect(el.style.getPropertyValue("--toast-swipe-movement-y")).toBe("0px")

    pointer("pointerup", 125, 130)
  })

  it("gives the swipe direction at the first move in a direction of the swipe", async () => {
    await mount(page())
    toast("Hello")
    const el = toasts()[0]

    pointer("pointerdown", 100, 100, el)
    pointer("pointermove", 120, 100)
    expect(el.getAttribute("data-swipe-direction")).toBe("right")

    pointer("pointerup", 120, 100)
  })

  it("removes the swipe direction after a short swipe", async () => {
    await mount(page())
    toast("Hello")
    const el = toasts()[0]

    pointer("pointerdown", 100, 100, el)
    pointer("pointermove", 120, 100)
    pointer("pointerup", 120, 100)

    expect(el.hasAttribute("data-swipe-direction")).toBe(false)
    expect(el.style.getPropertyValue("transition")).toBe("")
  })

  it("puts a new toast first in the DOM, so Tab goes to the newest toast first", async () => {
    await mount(page())
    toast("First")
    toast("Second")

    expect(messages()).toEqual(["Second", "First"])
    expect(toasts().map((el) => el.style.getPropertyValue("--toast-index"))).toEqual(["0", "1"])
  })

  it("does not move the focus after a mouse click on the close button", async () => {
    await mount(page())
    toast("First")
    toast("Second")
    const [a, b] = toasts()
    const close = a.querySelector("[data-phem-toast-close]")
    const matches = close.matches.bind(close)
    close.matches = (selector) => selector !== ":focus-visible" && matches(selector)
    close.focus()

    close.click()

    expect(document.activeElement).not.toBe(b)
    expect(document.activeElement).not.toBe(a)
  })

  it("hides the close button from a screen reader while the stack is not expanded", async () => {
    await mount(page())
    toast("Hello")
    const close = toasts()[0].querySelector("[data-phem-toast-close]")

    expect(close.getAttribute("aria-hidden")).toBe("true")

    hover()
    expect(close.hasAttribute("aria-hidden")).toBe(false)
  })

  it("gives no data-type to a toast with no type, and does not show it again", async () => {
    await mount(page())
    toast("Saved")
    toast("Saved")

    expect(toasts()).toHaveLength(1)
    expect(toasts()[0].hasAttribute("data-type")).toBe(false)
    expect(toasts()[0].querySelector("[data-phem-toast-description]").hasAttribute("data-type")).toBe(false)

    toast({ message: "Saved", type: "success" })
    expect(toasts()).toHaveLength(2)
  })

  // The toast goes: it is removed, or its animation of data-ending-style runs.
  const gone = (el) => !el.isConnected || el.hasAttribute("data-ending-style")

  function fakeTime() {
    vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout", "Date", "performance"] })
  }

  it("keeps the time that remains after a short swipe", async () => {
    await mount(page(`data-phem-toast-duration-value="1000"`))
    fakeTime()
    toast("Hello")
    const el = toasts()[0]

    vi.advanceTimersByTime(600)
    pointer("pointerdown", 100, 100, el)
    pointer("pointermove", 120, 100)
    vi.advanceTimersByTime(5000)
    pointer("pointerup", 120, 100)

    vi.advanceTimersByTime(399)
    expect(gone(el)).toBe(false)

    vi.advanceTimersByTime(1)
    expect(gone(el)).toBe(true)
  })

  it("gives the toast its place, its transition and the time that remains when the browser cancels the swipe", async () => {
    await mount(page(`data-phem-toast-duration-value="1000"`))
    fakeTime()
    toast("Hello")
    const el = toasts()[0]

    vi.advanceTimersByTime(600)
    pointer("pointerdown", 100, 100, el)
    pointer("pointermove", 120, 100)
    pointer("pointercancel", 120, 100)

    expect(el.hasAttribute("data-swiping")).toBe(false)
    expect(el.hasAttribute("data-swipe-direction")).toBe(false)
    expect(el.style.getPropertyValue("--toast-swipe-movement-x")).toBe("0px")
    expect(el.style.getPropertyValue("transition")).toBe("")

    vi.advanceTimersByTime(399)
    expect(gone(el)).toBe(false)

    vi.advanceTimersByTime(1)
    expect(gone(el)).toBe(true)
  })

  it("gives the toast its own inline transition again after a swipe", async () => {
    await mount(`<div id="toasts" data-controller="phem-toast">
        <template data-phem-toast-target="template"><div style="transition: transform 200ms"><span data-phem-toast-description></span></div></template>
      </div>`)
    toast("Hello")
    const el = toasts()[0]

    pointer("pointerdown", 100, 100, el)
    pointer("pointermove", 120, 100)
    expect(el.style.getPropertyValue("transition")).toBe("none")

    pointer("pointerup", 120, 100)
    expect(el.style.getPropertyValue("transition")).toBe("transform 200ms")
  })

  it("gives no swipe direction to a move in a direction that is not in the swipe-direction value", async () => {
    await mount(page())
    toast("Hello")
    const el = toasts()[0]

    pointer("pointerdown", 100, 100, el)
    pointer("pointermove", 20, 100)
    expect(el.hasAttribute("data-swiping")).toBe(true)
    expect(el.hasAttribute("data-swipe-direction")).toBe(false)

    pointer("pointerup", 20, 100)
    expect(el.isConnected).toBe(true)
  })

  it("hides the close button again when the stack closes or the button loses the focus", async () => {
    await mount(page())
    toast("First")
    const close = () => toasts().map((el) => el.querySelector("[data-phem-toast-close]"))

    hover()
    // A new toast in an expanded stack: its close button is not hidden.
    toast("Second")
    expect(close().map((el) => el.hasAttribute("aria-hidden"))).toEqual([false, false])

    leave()
    expect(close().map((el) => el.getAttribute("aria-hidden"))).toEqual(["true", "true"])

    // A mouse click gives the focus with no visible focus: the stack does not expand.
    const [button] = close()
    button.focus()
    expect(root().hasAttribute("data-expanded")).toBe(false)
    expect(button.hasAttribute("aria-hidden")).toBe(false)

    button.blur()
    expect(button.getAttribute("aria-hidden")).toBe("true")
  })

  it("keeps the time stopped when the window gets the focus while the stack is expanded", async () => {
    await mount(page(`data-phem-toast-duration-value="1000"`))
    fakeTime()
    toast("Hello")
    const el = toasts()[0]

    vi.advanceTimersByTime(600)
    hover()
    window.dispatchEvent(new Event("blur"))
    window.dispatchEvent(new Event("focus"))
    vi.advanceTimersByTime(5000)
    expect(gone(el)).toBe(false)

    leave()
    vi.advanceTimersByTime(399)
    expect(gone(el)).toBe(false)

    vi.advanceTimersByTime(1)
    expect(gone(el)).toBe(true)
  })

  it("does not start the time of a new toast while the window has no focus", async () => {
    await mount(page(`data-phem-toast-duration-value="1000"`))
    fakeTime()
    window.dispatchEvent(new Event("blur"))
    toast("Hello")
    const el = toasts()[0]

    vi.advanceTimersByTime(5000)
    expect(gone(el)).toBe(false)

    window.dispatchEvent(new Event("focus"))
    vi.advanceTimersByTime(1000)
    expect(gone(el)).toBe(true)
  })

  it("does not stop the time for the blur of an element of the page", async () => {
    await mount(page(`data-phem-toast-duration-value="1000"`))
    fakeTime()
    toast("Hello")
    const el = toasts()[0]

    document.dispatchEvent(new Event("blur", { bubbles: true }))
    vi.advanceTimersByTime(1000)
    expect(gone(el)).toBe(true)
  })

  it("keeps the time that remains after a focus of the keyboard", async () => {
    await mount(page(`data-phem-toast-duration-value="1000"`))
    fakeTime()
    toast("Hello")
    const el = toasts()[0]

    vi.advanceTimersByTime(600)
    tabTo(el)
    vi.advanceTimersByTime(5000)
    expect(gone(el)).toBe(false)

    el.blur()
    vi.advanceTimersByTime(399)
    expect(gone(el)).toBe(false)

    vi.advanceTimersByTime(1)
    expect(gone(el)).toBe(true)
  })

  it("starts the full time again for the same toast while the time is stopped", async () => {
    await mount(page(`data-phem-toast-duration-value="1000"`))
    fakeTime()
    toast("Saved")
    const el = toasts()[0]

    vi.advanceTimersByTime(600)
    hover()
    toast("Saved")
    expect(toasts()).toHaveLength(1)

    leave()
    vi.advanceTimersByTime(999)
    expect(gone(el)).toBe(false)

    vi.advanceTimersByTime(1)
    expect(gone(el)).toBe(true)
  })

  it("shows a toast with no type and a toast with the info type as two toasts", async () => {
    await mount(page())
    toast("Saved")
    toast({ message: "Saved", type: "info" })

    expect(toasts()).toHaveLength(2)
    expect(toasts().map((el) => el.getAttribute("data-type"))).toEqual(["info", null])
  })

  it("moves the focus on Escape also after a mouse click on the toast", async () => {
    await mount(page())
    toast("First")
    toast("Second")
    const [second, first] = toasts()

    // A mouse click gives the focus with no visible focus.
    second.focus()
    second.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape", bubbles: true, cancelable: true }))

    expect(messages()).toEqual(["First"])
    expect(document.activeElement).toBe(first)
  })
})

describe("phem-toast: the options of a toast", () => {
  // A template with the parts of the options.
  const template = `<template data-phem-toast-target="template">
      <div><div data-phem-toast-content><strong data-phem-toast-title></strong><span data-phem-toast-description></span><em data-phem-toast-data="userId"></em></div>
      <button data-phem-toast-action></button><button data-phem-toast-close>×</button><span data-phem-toast-arrow></span></div>
    </template>`

  async function viewport(attributes = "") {
    await mount(`<div id="toasts" data-controller="phem-toast" ${attributes}>${template}</div><div id="named" data-controller="phem-toast" data-phem-toast-name-value="top"></div><button id="copy">Copy</button>`)
  }

  const of = (id) => [...document.querySelectorAll(`#${id} > [data-phem-toast]`)]

  it("updates the toast with the same id, and replays its update", async () => {
    await viewport()

    toast({ message: "Loading data…", type: "loading", id: "job", duration: 0 })
    expect(toasts()).toHaveLength(1)
    expect(toasts()[0].getAttribute("data-type")).toBe("loading")
    expect(toasts()[0].hasAttribute("data-update-key")).toBe(false)

    toast({ message: "Success: operation completed", type: "success", id: "job", title: "Done" })
    expect(toasts()).toHaveLength(1)
    expect(messages()).toEqual(["Success: operation completed"])
    expect(toasts()[0].getAttribute("data-type")).toBe("success")
    expect(toasts()[0].getAttribute("data-update-key")).toBe("1")
    expect(toasts()[0].hasAttribute("data-updated")).toBe(true)

    // A toast with no id and the same text is another toast.
    toast({ message: "Success: operation completed", type: "success", title: "Done" })
    expect(toasts()).toHaveLength(2)
  })

  it("adds the parts of the update that the first toast did not have", async () => {
    await viewport()

    toast({ message: "Saving…", type: "loading", id: "job", duration: 0 })
    expect(toasts()[0].querySelector("[data-phem-toast-title]")).toBeNull()
    expect(toasts()[0].querySelector("[data-phem-toast-action]")).toBeNull()

    toast({ message: "Saved", id: "job", title: "Done", action: "Undo" })
    expect(toasts()).toHaveLength(1)
    expect(toasts()[0].querySelector("[data-phem-toast-title]").textContent).toBe("Done")
    expect(toasts()[0].querySelector("[data-phem-toast-action]").textContent).toBe("Undo")
    expect(messages()).toEqual(["Saved"])

    // An update with fewer options removes the old parts.
    toast({ message: "Saved again", id: "job" })
    expect(toasts()[0].querySelector("[data-phem-toast-title]")).toBeNull()
    expect(toasts()[0].querySelector("[data-phem-toast-action]")).toBeNull()
  })

  it("shows the action, and a click on it calls the onCall handler with the detail and closes the toast", async () => {
    await viewport()
    const calls = []
    // The phem root listens to `phem:call` in the capture phase: the event does not bubble.
    document.getElementById("toasts").addEventListener("phem:call", (event) => calls.push(event.detail), { capture: true })

    toast({ message: "You can undo this action.", id: "a1", action: "Undo", data: { item: 7 } })
    toast({ message: "No action" })
    expect(toasts()[0].querySelector("[data-phem-toast-action]")).toBeNull()

    const button = toasts()[1].querySelector("[data-phem-toast-action]")
    expect(button.textContent).toBe("Undo")
    button.click()
    expect(calls).toEqual([{ action: "Undo", id: "a1", data: { item: 7 } }])
    expect(messages()).toEqual(["No action"])
  })

  it("fills the data parts, and removes a data part with no value", async () => {
    await viewport()

    toast({ message: "Custom", data: { userId: "123" } })
    toast({ message: "Plain" })
    expect(toasts()[1].querySelector('[data-phem-toast-data="userId"]').textContent).toBe("123")
    expect(toasts()[0].querySelector("[data-phem-toast-data]")).toBeNull()
  })

  it("shows a toast with a viewport only in the element with that name", async () => {
    await viewport()

    toast({ message: "Top", viewport: "top" })
    toast({ message: "Bottom" })
    expect(of("named").map((el) => el.querySelector("[data-phem-toast-description]").textContent)).toEqual(["Top"])
    expect(messages()).toEqual(["Bottom"])

    window.dispatchEvent(new CustomEvent("phem:rate-limited"))
    expect(of("named")).toHaveLength(1)
  })

  it("places a toast with an anchor next to the element", async () => {
    await viewport('data-phem-toast-side-offset-value="10"')

    toast({ message: "Copied", anchor: "copy" })
    const el = toasts()[0]
    expect(el.hasAttribute("data-anchored")).toBe(true)
    expect(el.getAttribute("data-side")).toBe("top")
    expect(el.style.position).toBe("fixed")
  })

  it("measures a toast with an anchor while it is shown, so that its size is not zero", async () => {
    await viewport()
    const shown = []
    vi.spyOn(HTMLElement.prototype, "offsetWidth", "get").mockImplementation(function () {
      if (this.hasAttribute("data-phem-toast")) shown.push(!this.hidden && this.isConnected)

      return 0
    })

    toast({ message: "Copied", anchor: "copy" })
    expect(shown.length).toBeGreaterThan(0)
    expect(shown.every(Boolean)).toBe(true)
  })

  it("shows the toast of a data-phem-toast-show element at the click", async () => {
    await viewport()
    document.body.insertAdjacentHTML("beforeend", `<button id="run" data-phem-toast-show='{"message":"Loading data…","type":"loading","id":"job"}'>Run</button>`)

    document.getElementById("run").click()
    expect(messages()).toEqual(["Loading data…"])
    expect(toasts()[0].getAttribute("data-type")).toBe("loading")
  })

  describe("with a modal dialog", () => {
    // jsdom has no showModal() and no `:modal`: `modal` marks a dialog in the top layer.
    function openModal(markup = '<dialog id="modal"></dialog>') {
      document.body.insertAdjacentHTML("beforeend", markup)
      const dialog = document.getElementById("modal")
      dialog.setAttribute("open", "")
      dialog.matches = (selector) => selector === ":modal" ? dialog.hasAttribute("open") : Element.prototype.matches.call(dialog, selector)
      dialog.dispatchEvent(new Event("toggle"))

      return dialog
    }

    // jsdom has no popovers: the stubs keep the open state in `data-open`.
    function stubPopovers() {
      const names = ["showPopover", "hidePopover"]
      const saved = names.map((name) => Object.getOwnPropertyDescriptor(HTMLElement.prototype, name))
      HTMLElement.prototype.showPopover = function () { this.dataset.open = "" }
      HTMLElement.prototype.hidePopover = function () { delete this.dataset.open }

      return {
        restore() {
          names.forEach((name, index) => {
            if (saved[index]) Object.defineProperty(HTMLElement.prototype, name, saved[index])
            else delete HTMLElement.prototype[name]
          })
        },
      }
    }

    function closeModal(dialog) {
      dialog.removeAttribute("open")
      dialog.dispatchEvent(new Event("close"))
    }

    it("shows a toast at once under a modal dialog, and starts its time after the close", async () => {
      await mount(page(`data-phem-toast-duration-value="1000"`))
      vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout", "Date"] })
      const dialog = openModal()
      toast("Failed")

      expect(messages()).toEqual(["Failed"])
      vi.advanceTimersByTime(5000)
      expect(toasts()[0].hasAttribute("data-ending-style")).toBe(false)

      closeModal(dialog)
      vi.advanceTimersByTime(999)
      expect(toasts()[0].hasAttribute("data-ending-style")).toBe(false)
      vi.advanceTimersByTime(1)
      expect(toasts().every((el) => el.hasAttribute("data-ending-style") || !el.isConnected)).toBe(true)
    })

    it("runs the time of the toasts of a viewport on top of a modal dialog", async () => {
      // jsdom has no popovers: a viewport with a fixed position goes in the top layer.
      const methods = stubPopovers()
      try {
        await mount(page(`style="position: fixed" data-phem-toast-duration-value="1000"`))
        const viewport = document.getElementById("toasts")
        viewport.matches = (selector) => selector === ":popover-open" ? "open" in viewport.dataset : Element.prototype.matches.call(viewport, selector)
        vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout", "Date"] })
        openModal()
        toast("Saved")

        expect(viewport.getAttribute("popover")).toBe("manual")
        vi.advanceTimersByTime(1000)
        expect(toasts().every((el) => el.hasAttribute("data-ending-style") || !el.isConnected)).toBe(true)
      } finally {
        methods.restore()
      }
    })

    it("keeps a viewport that a popover moves out of the top layer, with a warning", async () => {
      const methods = stubPopovers()
      const warn = vi.spyOn(console, "warn").mockImplementation(() => {})
      // The default styles of a popover center a viewport that has only a bottom and a right.
      vi.spyOn(HTMLElement.prototype, "getBoundingClientRect").mockImplementation(function () {
        const top = this.hasAttribute("popover") ? 300 : 580
        return { left: 600, top, right: 900, bottom: top, width: 300, height: 0 }
      })
      try {
        await mount(page(`style="position: fixed" data-phem-toast-duration-value="1000"`))
        const viewport = document.getElementById("toasts")
        vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout", "Date"] })
        openModal()
        toast("Saved")

        expect(viewport.hasAttribute("popover")).toBe(false)
        expect(warn).toHaveBeenCalledWith(expect.stringContaining("moves in the top layer"), viewport)
        // Under the dialog, the time of the toast waits for the close.
        vi.advanceTimersByTime(5000)
        expect(toasts()[0].hasAttribute("data-ending-style")).toBe(false)
      } finally {
        methods.restore()
      }
    })

    it("leaves the toasts of a redirect to the page under a closed modal", async () => {
      await mount(page())
      const dialog = openModal(`<dialog id="modal"><div id="inner" data-controller="phem-toast"></div></dialog>`)
      await vi.waitFor(() => expect(document.getElementById("inner").getAttribute("role")).toBe("region"))
      // The page viewport connects again: the inner viewport gets the window events first.
      const outer = document.getElementById("toasts")
      outer.remove()
      document.body.prepend(outer)
      await new Promise((resolve) => setTimeout(resolve, 0))
      closeModal(dialog)
      toast("Saved and closed")

      expect(messages()).toEqual(["Saved and closed"])
      expect(dialog.querySelectorAll("[data-phem-toast]")).toHaveLength(0)
    })

    it("leaves a toast to a viewport in the open modal dialog", async () => {
      await mount(page())
      const dialog = openModal(`<dialog id="modal"><div id="inner" data-controller="phem-toast"></div></dialog>`)
      await vi.waitFor(() => expect(document.getElementById("inner").getAttribute("role")).toBe("region"))
      toast("Saved")

      expect(messages()).toEqual([])
      expect([...dialog.querySelectorAll("[data-phem-toast-description]")].map((el) => el.textContent)).toEqual(["Saved"])

      closeModal(dialog)
      toast("Moved")
      expect(messages()).toEqual(["Moved"])
    })

    it("shows a toast at once in a modal dialog around the element", async () => {
      await mount(`<dialog id="modal">${page()}</dialog>`)
      const dialog = document.getElementById("modal")
      dialog.setAttribute("open", "")
      dialog.matches = (selector) => selector === ":modal" || Element.prototype.matches.call(dialog, selector)
      toast("Saved")

      expect(messages()).toEqual(["Saved"])
    })

    it("stops the time of the toasts while a modal dialog is open", async () => {
      await mount(page(`data-phem-toast-duration-value="1000"`))
      vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout", "Date"] })
      toast("Saved")
      vi.advanceTimersByTime(600)
      const dialog = openModal()
      vi.advanceTimersByTime(5000)

      expect(messages()).toEqual(["Saved"])

      closeModal(dialog)
      vi.advanceTimersByTime(399)
      expect(toasts()[0].hasAttribute("data-ending-style")).toBe(false)
      vi.advanceTimersByTime(1)
      expect(toasts().every((el) => el.hasAttribute("data-ending-style") || !el.isConnected)).toBe(true)
    })
  })
})
