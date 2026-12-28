// The controllers that the agent bridge can use (see phem_agent.js). A controller joins in its
// `connect()`, leaves in its `disconnect()`, and describes itself in an `agent` getter:
//
//     connect() {
//       this.leaveAgent = joinAgent(this)
//     }
//
//     disconnect() {
//       this.leaveAgent?.()
//     }
//
//     get agent() {
//       return {
//         kind: "select",
//         element: this.triggerTarget,
//         state: { value: this.valueValue },
//         actions: { setValue: (value) => this.#choose(this.#itemFor(value)) },
//         items: () => this.itemTargets.map((item) => ({ value: item.dataset.value, label: item.textContent })),
//         closed: true,
//       }
//     }
//
// The keys of the description:
//
// - `kind`: the kind of component that the agent reads (`select`, `checkbox`, `dialog`…).
// - `state`: the values that the agent reads (`value`, `checked`, `pressed`, `open`…), as JSON.
// - `actions`: the functions that the agent can call, by name. A function throws an `Error` with
//   a message for the agent when it can't do the change. The bridge calls them with the source
//   `agent` (see phem_source.js), so the change events of the controller carry it.
// - `element` (optional): the element that gives the name and the visibility of the component
//   (the trigger of a select). By default, the element of the controller.
// - `name` (optional): the name of the component when `element` has no accessible name (the
//   trigger of a popup with no title).
// - `visible` (optional): whether a person can see the component now. By default, whether
//   `element` is shown.
// - `disabled` (optional): the component takes no change now.
// - `items` (optional): a function that gives the choices of a list, as `{ value, label }`, with
//   `disabled`, `checked` (a checkbox item of a menu) and `confirm` (the sentences of the
//   `data-agent-confirm` marks of the item, see `confirmsOf()`) when they apply. With `closed`,
//   the first argument of the actions of `itemActions` (by default `["setValue"]`) must be one of
//   the items: the agent can give its label or its value. A step on an item with `confirm` needs
//   a person, as a step on a component with a mark.
// - `secret` (optional): the agent reads `"[redacted]"` for the `value` and the `text` of the
//   state.
// - `contains` (optional): the element holds other components (the content of a dialog). By
//   default, the elements in the element of the controller belong to it, so the bridge does not
//   list them alone. With `contains`, only the elements of `parts` belong to it.

// The controllers that joined.
const members = new Set()

// The functions that `onJoin()` added: each gets a controller that joins.
const joinListeners = new Set()

// Adds a controller to the bridge. Returns the function that removes it.
export function joinAgent(controller) {
  members.add(controller)
  for (const listener of [...joinListeners]) listener(controller)

  return () => members.delete(controller)
}

// Calls `listener(controller)` when a controller joins: a lazy controller joins after the page
// loaded. Returns the function that removes it.
export function onJoin(listener) {
  joinListeners.add(listener)

  return () => joinListeners.delete(listener)
}

// The controllers of the bridge, in the order of their join.
export function agentMembers() {
  return [...members]
}

// The sentences of the `data-agent-confirm` marks on `elements` and around them, joined with
// "; ", or null. With `within`, the marks on that element and around it don't count (the marks of
// an item, not the marks of its menu).
export function confirmsOf(elements, { within = null } = {}) {
  const inside = (node) => within === null || !node.contains(within)

  const sentences = []
  for (const el of elements) {
    for (let node = el.closest("[data-agent-confirm]"); node && inside(node); node = node.parentElement?.closest("[data-agent-confirm]")) {
      const sentence = node.getAttribute("data-agent-confirm").trim()
      if (sentence !== "" && !sentences.includes(sentence)) sentences.push(sentence)
    }
  }

  return sentences.length > 0 ? sentences.join("; ") : null
}
