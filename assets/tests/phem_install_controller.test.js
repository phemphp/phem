import { afterEach, beforeAll, describe, expect, it, vi } from "vitest"
import { Application } from "@hotwired/stimulus"
import PhemInstallController from "../dist/phem_install_controller.js"

let application

beforeAll(() => {
  application = Application.start()
  application.register("phem-install", PhemInstallController)
})

afterEach(() => {
  document.body.innerHTML = ""
  window.phemInstallPrompt = null
})

// The `beforeinstallprompt` event that pwa_head() keeps.
function installable(outcome = "accepted") {
  const event = { prompt: vi.fn(async () => {}), userChoice: Promise.resolve({ outcome, platform: "web" }) }
  window.phemInstallPrompt = event
  document.dispatchEvent(new CustomEvent("phem:installable", { detail: { prompt: event } }))

  return event
}

async function button() {
  document.body.innerHTML = `<button id="install" data-controller="phem-install" data-action="phem-install#prompt" hidden>Install</button>`
  await Promise.resolve()

  return document.getElementById("install")
}

describe("phem-install", () => {
  it("stays hidden until the browser can install the application", async () => {
    const element = await button()
    expect(element.hidden).toBe(true)

    installable()

    expect(element.hidden).toBe(false)
  })

  it("shows when the event was before the controller connected", async () => {
    installable()

    expect((await button()).hidden).toBe(false)
  })

  it("shows the install dialog of the browser one time", async () => {
    const element = await button()
    const event = installable("dismissed")
    const choice = vi.fn()
    element.addEventListener("phem-install:choice", (e) => choice(e.detail))

    element.click()
    await vi.waitFor(() => expect(choice).toHaveBeenCalledWith({ outcome: "dismissed" }))

    expect(event.prompt).toHaveBeenCalledTimes(1)
    expect(element.hidden).toBe(true)
    expect(window.phemInstallPrompt).toBeNull()
  })

  it("reports the error when the browser shows no dialog", async () => {
    const element = await button()
    const event = installable()
    event.prompt.mockRejectedValue(new DOMException("Not allowed", "NotAllowedError"))
    const error = vi.spyOn(console, "error").mockImplementation(() => {})
    const choice = vi.fn()
    element.addEventListener("phem-install:choice", choice)

    element.click()
    await vi.waitFor(() => expect(error).toHaveBeenCalledWith(expect.objectContaining({ name: "NotAllowedError" })))

    expect(choice).not.toHaveBeenCalled()
    error.mockRestore()
  })

  it("hides when the application is installed", async () => {
    const element = await button()
    installable()

    window.phemInstallPrompt = null
    document.dispatchEvent(new CustomEvent("phem:installed"))

    expect(element.hidden).toBe(true)
  })
})
