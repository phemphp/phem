import { Controller } from "@hotwired/stimulus"
import { linkWhile } from "./phem_aria.js"
import { ClientState } from "./phem_client_state.js"
import { Triggers } from "./phem_triggers.js"

// The CSS variable of a panel that is a drawer now (see below).
const DRAWER = "--phem-sidebar-drawer"

// The open state of the dialog of a drawer.
const DIALOG_OPEN = "data-phem-dialog-open-value"

// The time (s) that the browser keeps the cookie: one year.
const MAX_AGE = 31_536_000

// The `role` of the server render of a dialog that is open as a drawer.
const roles = new WeakMap()

// The `phem-sidebar` controller: collapses the side navigation of a layout, and opens it as a
// drawer on a small screen.
//
//     <div data-controller="phem-sidebar" data-phem-sidebar-open-value="true">
//         <div data-phem-sidebar-target="panel" data-phem-sidebar-collapse="icon">…</div>
//         <main><button data-phem-sidebar-target="trigger">Toggle the sidebar</button>…</main>
//     </div>
//
// A click on a trigger collapses the panels, or expands them. The `toggle`, `open` and `close`
// actions do the same from another element. A detached trigger, anywhere in the page, has
// `data-phem-sidebar-for` with the `id` of the controller element (phem_triggers.js).
//
// The `open` value is the state: the server render gives its first value, and a server render with
// a new `open` value sets it. A panel gets `data-state` (`expanded` or `collapsed`), and
// `data-collapsible`: the text of its `data-phem-sidebar-collapse` while it is collapsed, else "".
// The CSS does the rest. A trigger gets `aria-expanded` and `aria-controls`.
//
// With the `cookie` value (a name), the state goes in a cookie, so the server can render the next
// page with it. The cookie wins over the `open` value on load: a page from a cache has an old
// state. Only a click or an action stores the state.
//
// A panel can hold a `phem-dialog` whose `<dialog>` is a `dialog` target. While the CSS gives the
// panel `--phem-sidebar-drawer: 1` (in a media query), the panel is a drawer: a trigger opens and
// closes the dialog, and the panel is never collapsed. The rest of the time, the CSS shows the
// closed `<dialog>` in the page (`display: flex`), so the sidebar has one markup for the two:
//
//     .panel { --phem-sidebar-drawer: 1 }
//     @media (width >= 48rem) { .panel { --phem-sidebar-drawer: 0 } .panel dialog { display: flex } }
//
// Give the `<dialog>` a `role` for its place in the page (`group`): the controller removes it
// while the drawer is open. The drawer closes when the screen gets larger, and when a visit keeps
// the layout (phem_persist.js) or puts the page in the cache of Turbo.
export default class PhemSidebarController extends Controller {
  static targets = ["trigger", "panel", "dialog"]
  static values = { open: Boolean, cookie: String }

  initialize() {
    this.triggers = new Triggers(this)
  }

  connect() {
    this.state = new ClientState(this, {
      value: "open",
      owns: (el, name) => this.#owns(el, name),
      triggers: this.triggers,
      morphed: () => this.#render(),
    })
    this.state.connect()

    const stored = this.#stored()
    if (stored !== null) this.openValue = stored

    this.listening = new AbortController()
    const options = { signal: this.listening.signal }
    this.element.addEventListener("phem-dialog:open", this.onDialog, options)
    this.element.addEventListener("phem-dialog:close", this.onDialog, options)
    // The triggers in the element, and the detached ones.
    document.addEventListener("click", this.onClick, options)
    document.addEventListener("turbo:before-cache", this.onBeforeCache, options)
    document.addEventListener("phem:layout-kept", this.onLayoutKept, options)
    window.addEventListener("resize", this.onResize, options)

    this.#render()
  }

  disconnect() {
    this.listening.abort()
    this.state.disconnect()
    this.rendered = undefined
  }

  toggle() {
    const drawer = this.#drawer
    if (drawer) setDrawer(drawer, !isOpen(drawer))
    else this.#set(!this.openValue)
  }

  open() {
    const drawer = this.#drawer
    if (drawer) setDrawer(drawer, true)
    else this.#set(true)
  }

  close() {
    const drawer = this.#drawer
    if (drawer) setDrawer(drawer, false)
    else this.#set(false)
  }

  // A server render with a new `open` value, or a change of the value by a script.
  openValueChanged() {
    if (this.rendered !== undefined && this.rendered !== this.openValue) this.#render()
  }

  // A part that the morph adds gets the state.
  panelTargetConnected() {
    if (this.rendered !== undefined) this.#render()
  }

  triggerTargetConnected() {
    if (this.rendered !== undefined) this.#render()
  }

  onClick = (event) => {
    if (event.defaultPrevented) return

    const trigger = this.triggers.of(event.target)
    if (trigger && !trigger.disabled && trigger.getAttribute("aria-disabled") !== "true") this.toggle()
  }

  // The drawer opens or closes: Escape, a swipe, a tap on the backdrop. A dialog in the content of
  // the sidebar sends the same events.
  onDialog = (event) => {
    if (this.dialogTargets.some((dialog) => rootOf(dialog) === event.target)) this.#render()
  }

  // The screen can go from one layout to the other: a drawer has no place in the large one.
  onResize = () => {
    for (const panel of this.panelTargets) {
      const drawer = this.#drawerOf(panel)
      if (drawer && isOpen(drawer) && !isDrawer(panel)) setDrawer(drawer, false)
    }

    this.#render()
  }

  // The snapshot of the page has a closed drawer: the Back button shows the page, not the menu.
  onBeforeCache = () => {
    for (const dialog of this.dialogTargets) {
      if (!isOpen(rootOf(dialog))) continue

      setDrawer(rootOf(dialog), false)
      dialog.close()
      restoreRole(dialog)
    }
  }

  // A link of the drawer opened a page with the same persistent layout: the drawer is still there.
  onLayoutKept = () => {
    for (const dialog of this.dialogTargets) if (isOpen(rootOf(dialog))) setDrawer(rootOf(dialog), false)
  }

  #set(open) {
    if (!open) this.#moveFocus()

    this.openValue = open
    this.#render()
    this.#store(open)
  }

  // A panel that goes off the screen (`offcanvas`) can have the focus: the focus goes to a trigger
  // that stays. A trigger in the panel keeps it.
  #moveFocus() {
    const focused = document.activeElement
    const panel = this.panelTargets.find((el) => el.getAttribute("data-phem-sidebar-collapse") === "offcanvas" && el.contains(focused))
    if (!panel || this.triggers.of(focused)) return

    this.triggers.all.find((trigger) => !panel.contains(trigger) && isVisible(trigger))?.focus({ preventScroll: true })
  }

  #render() {
    this.rendered = this.openValue

    for (const panel of this.panelTargets) {
      const collapsed = !this.openValue && !isDrawer(panel)
      set(panel, "data-state", collapsed ? "collapsed" : "expanded")
      set(panel, "data-collapsible", collapsed ? (panel.getAttribute("data-phem-sidebar-collapse") ?? "") : "")
    }

    for (const dialog of this.dialogTargets) {
      if (isOpen(rootOf(dialog))) removeRole(dialog)
      else restoreRole(dialog)
    }

    const drawer = this.#drawer
    const expanded = drawer ? isOpen(drawer) : this.openValue
    const panel = this.dialogTargets[0] ?? this.panelTargets[0]

    for (const trigger of this.triggers.all) {
      set(trigger, "aria-expanded", String(expanded))
      linkWhile(trigger, "aria-controls", "ariaControlsElements", panel, true)
    }
  }

  // The `phem-dialog` element of the first panel that is a drawer now, or null.
  get #drawer() {
    for (const panel of this.panelTargets) {
      const drawer = isDrawer(panel) ? this.#drawerOf(panel) : null
      if (drawer) return drawer
    }

    return null
  }

  #drawerOf(panel) {
    const dialog = this.dialogTargets.find((el) => panel.contains(el))

    return dialog ? rootOf(dialog) : null
  }

  // The stored state, or null with no `cookie` value or no cookie.
  #stored() {
    if (!this.cookieValue) return null

    const prefix = `${this.cookieValue}=`
    const value = document.cookie.split("; ").find((pair) => pair.startsWith(prefix))?.slice(prefix.length)

    return value === "true" ? true : value === "false" ? false : null
  }

  #store(open) {
    if (this.cookieValue) document.cookie = `${this.cookieValue}=${open}; path=/; max-age=${MAX_AGE}; samesite=lax`
  }

  #owns(el, name) {
    if (name === "data-state" || name === "data-collapsible") return this.panelTargets.includes(el)
    if (name === "aria-expanded") return this.triggers.all.includes(el)

    return name === "role" && this.dialogTargets.includes(el)
  }
}

function set(el, name, value) {
  if (el.getAttribute(name) !== value) el.setAttribute(name, value)
}

function isDrawer(panel) {
  return getComputedStyle(panel).getPropertyValue(DRAWER).trim() === "1"
}

function rootOf(dialog) {
  return dialog.closest('[data-controller~="phem-dialog"]')
}

function isOpen(drawer) {
  return drawer?.getAttribute(DIALOG_OPEN) === "true"
}

// The value, not the controller: a lazy `phem-dialog` that is not there yet takes it when it
// connects.
function setDrawer(drawer, open) {
  drawer.setAttribute(DIALOG_OPEN, String(open))
}

function removeRole(dialog) {
  if (!dialog.hasAttribute("role")) return

  roles.set(dialog, dialog.getAttribute("role"))
  dialog.removeAttribute("role")
}

function restoreRole(dialog) {
  if (!roles.has(dialog)) return

  dialog.setAttribute("role", roles.get(dialog))
  roles.delete(dialog)
}

function isVisible(el) {
  return typeof el.checkVisibility !== "function" || el.checkVisibility({ visibilityProperty: true })
}
