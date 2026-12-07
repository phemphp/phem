// The controllers that the agent bridge can use (see phem_agent.js). A controller joins in its
// `connect()`, leaves in its `disconnect()`, and describes itself in an `agent` getter:
//
//     connect() {
//       this.leaveAgent = joinAgent(this)
//     }
//
//     disconnect() {
//       this.leaveAgent()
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
//   `disabled` and `checked` (a checkbox item of a menu) when they apply. With
//   `closed`, the first argument of the actions of `itemActions` (by default `["setValue"]`) must
//   be one of the items: the agent can give its label or its value.
// - `secret` (optional): the agent reads `"[redacted]"` for the `value` of the state.
// - `contains` (optional): the element holds other components (the content of a dialog). By
//   default, the elements in the element of the controller belong to it, so the bridge does not
//   list them alone. With `contains`, only the elements of `parts` belong to it.

// The controllers that joined.
const members = new Set()

// Adds a controller to the bridge. Returns the function that removes it.
export function joinAgent(controller) {
  members.add(controller)

  return () => members.delete(controller)
}

// The controllers of the bridge, in the order of their join.
export function agentMembers() {
  return [...members]
}
