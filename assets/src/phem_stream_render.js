// Renders Turbo Streams as Turbo.renderStreamMessage() does, and keeps the focus that the user moves
// while they render.

import * as Turbo from "@hotwired/turbo"

// Resolves after Turbo renders the streams of renderStreamMessage(): a <turbo-stream> waits for
// the next repaint (an animation frame, or a task when the page is hidden), then it renders.
// A callback of the same kind that starts later runs after it.
export function afterStreams() {
  return new Promise((resolve) => (document.visibilityState === "hidden" ? setTimeout(resolve, 0) : requestAnimationFrame(() => setTimeout(resolve, 0))))
}

// Renders Turbo Streams, and keeps the focus that the user moves while they render.
//
// Turbo (withPreservedFocus()) reads the element with the focus when the render starts. After
// the next animation frame, it gives the focus to the element with its id again. This is for a
// `replace` that removes the element with the focus. The morph keeps the element, so the restore
// takes the focus from the element that the user went to before this frame: a second arrow key
// in a radio group with `phem:live`, before the morph of the answer of the first one.
//
// In that frame only, phem blocks the restore one time when the focus is on another element.
// The element with the id gets the focus again when the focus is lost (on `<body>`), also when
// the morph replaced it with a new element with the same id.
export function renderStreamMessage(streams) {
  const before = document.activeElement
  const id = before instanceof Element && before !== document.body ? before.id : ""
  if (id === "") {
    Turbo.renderStreamMessage(streams)
    return
  }

  // Before the callbacks of Turbo in the frame: Turbo adds them while the render starts.
  const restore = { id, blocked: false }
  const frame = requestAnimationFrame(() => blockRestore(restore))

  try {
    Turbo.renderStreamMessage(streams)
  } catch (e) {
    cancelAnimationFrame(frame)
    throw e
  }

  // After the restore of Turbo: a microtask after its callback in the same frame.
  requestAnimationFrame(() => setTimeout(() => unblockRestore(restore), 0))
}

// The restores of Turbo that the frame blocks (see renderStreamMessage()), and the focus()
// methods that phem replaced to block them.
const blockedRestores = new Set()

const focusMethods = new Map()

// The prototypes that give focus() to the elements.
function focusPrototypes() {
  return [globalThis.HTMLElement, globalThis.SVGElement, globalThis.MathMLElement]
    .filter((type) => type !== undefined && Object.hasOwn(type.prototype, "focus"))
    .map((type) => type.prototype)
}

// Until unblockRestore(), the first focus() of an element with the id of the restore does nothing
// while another element has the focus. It dispatches no `focusout` or `focusin`.
function blockRestore(restore) {
  blockedRestores.add(restore)
  if (focusMethods.size > 0) return

  for (const prototype of focusPrototypes()) {
    const focus = prototype.focus
    const blocking = function (...args) {
      if (isBlockedRestore(this)) return

      return focus.apply(this, args)
    }

    focusMethods.set(prototype, { focus, blocking })
    prototype.focus = blocking
  }
}

function unblockRestore(restore) {
  blockedRestores.delete(restore)
  if (blockedRestores.size > 0) return

  // A focus() that a script set after phem stays.
  for (const [prototype, { focus, blocking }] of focusMethods) {
    if (prototype.focus === blocking) prototype.focus = focus
  }

  focusMethods.clear()
}

function isBlockedRestore(el) {
  const active = document.activeElement
  if (active === null || active === document.body || active === el) return false

  for (const restore of blockedRestores) {
    if (restore.blocked || restore.id !== el.id) continue

    restore.blocked = true
    return true
  }

  return false
}
