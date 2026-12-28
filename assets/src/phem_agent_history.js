// The history of the changes of a page, and the staged changes of an agent (see phem_agent.js).
// Both put a component back with the actions of the bridge: the old `value` with `setValue` (or
// `clear`, or the `toggle` of each item of a multiple combobox), `checked` with `setChecked`,
// `pressed` with `setPressed`, `open` with `setOpen` and `text` with `setText`. A revert is a call
// of act(), so the `allow` of the bridge approves it. A change that no action can put back (a
// secret value, an error, an indeterminate checkbox, a group that can't have no value again) is
// not recorded.
//
//     const history = createHistory(agent)
//     await agent.act({ steps: [{ ref: "Region", action: "setValue", args: ["Asia"] }] })
//     await history.undoSource("agent")   // Region has its old value again
//
//     const stage = stageChanges(agent)
//     await stage.act({ steps: [{ ref: "Region", action: "setValue", args: ["Asia"] }] })
//     stage.changes()                     // [{ ref: "c1", label: "Region", before: { value: "europe" }, after: { value: "asia" } }]
//     await stage.revert()                // or stage.commit()

// The action that puts back each key of a state.
const RESTORE = { value: "setValue", checked: "setChecked", pressed: "setPressed", open: "setOpen", text: "setText" }

// The keys that hold the state of a component: with one of them, the other keys (the text of a
// combobox, an open popup) follow it.
const MAIN_KEYS = ["value", "checked", "pressed"]

// What the bridge gives for a secret value: it can't be put back.
const REDACTED = "[redacted]"

// Records the changes of the page (see agent.subscribe()): of a person, of the server and of the
// agent. `limit` is the number of changes it keeps.
export function createHistory(agent, { limit = 100 } = {}) {
  return new History(agent, limit)
}

// Runs the steps of an agent as staged changes: the person sees them in the page (each changed
// component gets `data-agent-staged`), then keeps them with commit() or puts the page back with
// revert().
export function stageChanges(agent) {
  return new Stage(agent)
}

class History {
  entries = []

  constructor(agent, limit) {
    this.agent = agent
    this.limit = limit
    this.stopListening = agent.subscribe((changes) => this.#record(changes), { agent: true })
  }

  // The changes, the oldest first: `{ index, ref, component, label, before, changed, source }`.
  list() {
    return this.entries.map((entry, index) => ({ index, ...entry }))
  }

  // Puts back the last change.
  undo() {
    return this.#revert(this.entries.slice(-1))
  }

  // Puts the page back to its state after the change `index` (-1: before all the changes).
  seek(index) {
    if (!Number.isInteger(index) || index < -1) return Promise.reject(new RangeError(`seek() takes the index of a change, or -1: not ${JSON.stringify(index)}.`))

    return this.#revert(this.entries.slice(index + 1))
  }

  // Puts back the changes of one source (`agent`), the newest first. A component that another
  // source changed after it, in the same keys, keeps that change: its entry stays.
  undoSource(source) {
    const entries = this.entries.filter((entry, index) => entry.source === source && !this.entries.slice(index + 1).some((later) => later.source !== source && sameKeys(entry, later)))

    return this.#revert(entries)
  }

  clear() {
    this.entries = []
  }

  stop() {
    this.stopListening()
  }

  #record(changes) {
    for (const change of changes) {
      if (restorable(change, this.agent)) this.entries.push(change)
    }

    this.entries.splice(0, Math.max(0, this.entries.length - this.limit))
  }

  // Puts back `entries`, the newest first. The reverted entries leave the history, and so do the
  // changes of the revert itself (a person's change while it runs stays).
  async #revert(entries) {
    const own = []
    const onChange = (changes) => own.push(...changes.filter((change) => change.source === "agent"))

    const { result, reverted } = await revertChanges(this.agent, [...entries].reverse(), { onChange })
    this.entries = this.entries.filter((entry) => !reverted.includes(entry) && !own.includes(entry))

    return { ...result, reverted: reverted.length }
  }
}

class Stage {
  // ref => { ref, component, label, before, after }
  staged = new Map()
  // The refs of the staged components that the person changed after the agent.
  edited = new Set()
  stopWatching = null

  constructor(agent) {
    this.agent = agent
  }

  // Runs the steps as act() does, and keeps the old state of each component that they change. A
  // step can't press a button: the server would get it at once.
  act({ steps } = {}, options = {}) {
    const press = (Array.isArray(steps) ? steps : []).findIndex((step) => step?.action === "press")
    if (press !== -1) {
      return Promise.resolve({ ok: false, steps: [], error: `Step ${press + 1} failed: A staged step can't press: the server would get it at once. Commit or revert the staged changes, then press it.` })
    }

    const onChange = (changes) => {
      this.#record(changes)
      options.onChange?.(changes)
    }

    return this.agent.act({ steps }, { ...options, onChange }).finally(() => this.#mark())
  }

  // The staged changes: `{ ref, component, label, before, after }`.
  changes() {
    return [...this.staged.values()].map((change) => ({ ...change, before: { ...change.before }, after: { ...change.after } }))
  }

  // Keeps the staged changes.
  commit() {
    const changes = this.changes()
    this.#unstage(changes)

    return changes
  }

  // Puts back the old state of each staged component. A component that the person changed after
  // the agent keeps the person's change and leaves the stage, and a component whose steps failed
  // stays staged.
  async revert() {
    const changes = this.changes().reverse()
    const edited = changes.filter((change) => this.edited.has(change.ref))
    this.#unstage(edited)

    const { result, reverted } = await revertChanges(this.agent, changes.filter((change) => !edited.includes(change)))
    this.#unstage(reverted)

    return result
  }

  #record(changes) {
    for (const change of changes) {
      if (change.source !== "agent" || !restorable(change, this.agent)) continue

      const staged = this.staged.get(change.ref) ?? { ref: change.ref, component: change.component, label: change.label, before: {}, after: {} }
      for (const [key, value] of Object.entries(change.before)) {
        if (!(key in staged.before)) staged.before[key] = value
      }

      Object.assign(staged.after, change.changed)
      this.staged.set(change.ref, staged)
    }

    this.#watch()
  }

  // While components are staged, a change of the person (or of the server) in their staged keys
  // marks them edited.
  #watch() {
    if (this.staged.size === 0 || this.stopWatching !== null) return

    this.stopWatching = this.agent.subscribe((changes) => {
      for (const change of changes) {
        const staged = this.staged.get(change.ref)
        if (staged && Object.keys(change.changed).some((key) => key in staged.after)) this.edited.add(change.ref)
      }
    })
  }

  #mark() {
    for (const ref of this.staged.keys()) this.agent.elementOf(ref)?.setAttribute("data-agent-staged", "")
  }

  #unstage(changes) {
    for (const { ref } of changes) {
      this.agent.elementOf(ref)?.removeAttribute("data-agent-staged")
      this.staged.delete(ref)
      this.edited.delete(ref)
    }

    if (this.staged.size === 0 && this.stopWatching !== null) {
      this.stopWatching()
      this.stopWatching = null
    }
  }
}

// Puts back `changes` (`{ ref, component, before, changed }`, or `after` for a staged change) in
// this order, with one call of act(). Returns its result and the changes whose steps all ran.
async function revertChanges(agent, changes, options = {}) {
  const steps = changes.map((change) => restoreSteps(change, agent.actionsOf(change.ref)) ?? [])
  if (steps.flat().length === 0) return { result: { ok: true, steps: [] }, reverted: changes }

  const result = await agent.act({ steps: steps.flat() }, options)

  // The steps that ran: a failed step stops the steps after it.
  let ran = result.steps.filter((step) => step.ok).length
  const reverted = []
  for (const [index, change] of changes.entries()) {
    const count = steps[index].length
    if (ran < count) break

    ran -= count
    reverted.push(change)
  }

  return { result, reverted }
}

// A change that the actions of its component can put back. Its value is not a secret (the bridge
// redacts it).
function restorable(change, agent) {
  const { before, changed } = change
  if ([...Object.values(before), ...Object.values(changed)].includes(REDACTED)) return false

  return (restoreSteps(change, agent.actionsOf(change.ref))?.length ?? 0) > 0
}

// Whether a later change touched a key of `entry` on the same component.
function sameKeys(entry, later) {
  return later.ref === entry.ref && Object.keys(later.changed).some((key) => key in entry.changed)
}

// The steps that put back the old state of a change (or of a staged change, with `after`), or null
// when no action can. `actions` are the actions of the component now: with none (a disabled
// component), the steps use the action of each key, and act() tells why it can't.
function restoreSteps({ ref, component, before, changed, after }, actions) {
  const now = changed ?? after ?? {}
  const main = MAIN_KEYS.filter((key) => key in before)
  const keys = main.length > 0 ? main : Object.keys(before).filter((key) => key in RESTORE)
  const steps = []

  // A combobox lists the items of its text: the old text first, so its old item is there again.
  if (main.includes("value") && "text" in before && actions.includes("setText")) steps.push({ ref, action: "setText", args: [before.text ?? ""] })

  for (const key of keys) {
    const more = restoreStep({ ref, component, key, value: before[key], now: now[key] }, actions)
    if (more === null) return null

    steps.push(...more)
  }

  return steps
}

// The steps that put back one key.
function restoreStep({ ref, component, key, value, now }, actions) {
  const step = (action, args = [value]) => ({ ref, action, args })
  if (actions.length === 0) return [step(RESTORE[key])]

  // A checkbox goes back to true or false: "mixed" follows the items of its group. Checking the
  // old radio unchecks the new one.
  if (key === "checked") {
    if (typeof value !== "boolean") return null
    if (component === "radio" && value === false) return []
  }

  if (key !== "value") return actions.includes(RESTORE[key]) ? [step(RESTORE[key])] : null

  const empty = value === null || value === "" || (Array.isArray(value) && value.length === 0)
  if (empty && actions.includes("clear")) return [step("clear", [])]
  if (actions.includes("setValue")) return value === null ? null : [step("setValue")]

  // A multiple combobox: a toggle of each item that changed.
  if (Array.isArray(value) && actions.includes("toggle")) {
    const current = Array.isArray(now) ? now : []
    const changes = [...current.filter((item) => !value.includes(item)), ...value.filter((item) => !current.includes(item))]

    return changes.map((item) => step("toggle", [item]))
  }

  return null
}
