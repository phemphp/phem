import { Controller } from "@hotwired/stimulus"
import { ClientState } from "./phem_client_state.js"

// The `phem-install` controller: a button that installs the application (`phem.pwa`). The
// element stays hidden until the browser can install the application:
//
//     <button data-controller="phem-install" data-action="phem-install#prompt" hidden>Install</button>
//
// `pwa_head()` keeps the `beforeinstallprompt` event of the browser in `window.phemInstallPrompt`,
// and dispatches `phem:installable` on `document`, so the event is not lost before this
// controller connects. The `prompt` action shows the install dialog of the browser. The element
// is hidden again after the dialog, and when the application is installed (`phem:installed`).
// The element dispatches `phem-install:choice` with the `outcome` of the dialog (`accepted` or
// `dismissed`).
export default class PhemInstallController extends Controller {
  connect() {
    this.state = new ClientState(this, {
      owns: (el, name) => el === this.element && name === "hidden",
      morphed: () => this.#render(),
    })
    this.state.connect()

    this.render = () => this.#render()
    document.addEventListener("phem:installable", this.render)
    document.addEventListener("phem:installed", this.render)
    this.#render()
  }

  disconnect() {
    document.removeEventListener("phem:installable", this.render)
    document.removeEventListener("phem:installed", this.render)
    this.state.disconnect()
  }

  async prompt() {
    const event = window.phemInstallPrompt
    if (!event) return

    // The browser gives one dialog for each event.
    window.phemInstallPrompt = null
    this.#render()

    try {
      await event.prompt()
    } catch (error) {
      // The browser shows no dialog (the event is too old, or the click is not a user gesture).
      console.error(error)

      return
    }

    const { outcome } = await event.userChoice
    this.dispatch("choice", { detail: { outcome } })
  }

  #render() {
    this.element.hidden = !window.phemInstallPrompt
  }
}
