// The components of a root in the page. A handler id is `<fiber>.<fingerprint>`, with `~<n>` for the
// same handler two times: its fiber is the component of the handler.

// The attribute of the fiber id of a component: on its root element, or on its `<phem-c>` when
// the component renders a text, more than one element or another component.
export const FIBER = "data-phem-c"

// The element of the component around an element: its root element with the fiber id, or its
// `<phem-c>`.
export function componentOf(el) {
  return el?.closest?.(`[${FIBER}]`) ?? null
}

// The element of the component of a handler: the element with the fiber id at the start of the
// handler id. The root element when the component is the page, or when the morph removed it.
export function componentRoot(root, handler) {
  if (handler === null) return root
  const el = root.querySelector(`[${FIBER}="${handler.slice(0, handler.indexOf("."))}"]`)
  return el ?? root
}

// True when the event of `handler`, sent by `source`, has the scope of the element `el` (the
// value of `phem:loading`, `phem:progress` or `phem:cancel`).
export function inScope(root, el, scope, handler, source) {
  const fiber = scope.slice(0, scope.indexOf("."))
  const fingerprint = scope.slice(fiber.length + 1)
  if (handler === null || handler.slice(handler.indexOf(".") + 1).split("~")[0] !== fingerprint) return false

  return handler.startsWith(`${fiber}.`) || componentRoot(root, scope).contains(source) || componentRoot(root, handler).contains(el)
}

// Dispatches `phem:<name>` (`queue`, `send`, `receive`, `done` or `drop`) for an event, with the
// `handler` id and `detail`. It starts on the element that sent the event, or on the root of its
// component when the morph removed that element, and it bubbles.
export function notify(root, el, handler, name, detail = {}) {
  // A refresh has no element that sent it.
  if (handler === null) return

  const target = el.isConnected && root.contains(el) ? el : componentRoot(root, handler)
  target.dispatchEvent(new CustomEvent(`phem:${name}`, { detail: { handler, ...detail }, bubbles: true }))
}
