import { PageChanges, changedKeys } from "./phem_agent_changes.js"
import { onJoin } from "./phem_agent_members.js"
import { readComponents } from "./phem_agent_page.js"
import { textMatcher } from "./phem_match.js"
import { withSource } from "./phem_source.js"

export { agentTools, registerTools, serveTools } from "./phem_agent_tools.js"
export { createHistory, stageChanges } from "./phem_agent_history.js"

// The agent bridge: an AI agent reads the components of the page and calls their actions, with no
// clicks and no screenshots.
//
//     // importmap.php: "@phem/phem/agent" => ["path" => "phemjs/phem_agent.js"]
//     import { createAgent } from "@phem/phem/agent"
//
//     const agent = createAgent({ allow: (step) => !step.confirm || confirm(step.confirm) })
//
//     agent.snapshot()
//     // [{ ref: "c1", component: "select", label: "Region", value: "europe", actions: ["setOpen", "setValue", "clear"], items: […] }]
//
//     await agent.act({ steps: [{ ref: "Region", action: "setValue", args: ["North America"] }] })
//     // { ok: true, steps: [{ ref: "c1", action: "setValue", ok: true, changed: { value: "north-america" } }], values: { Region: "north-america" } }
//
// The components are the controllers that joined the bridge (see phem_agent_members.js), the
// native fields and the buttons (see phem_agent_page.js). A step runs the action with the source
// `agent` (see phem_source.js): the change events of the controllers carry it, and the server
// gets the change as from a person. `act()` waits for the end of the events that a step sends
// (`phem:done`), so its result has the values after the answer of the server.
//
// `allow(step, { signal })` approves each step: it returns `true`, `false`, or a promise of one.
// A step on an element in a `data-agent-confirm` region carries its sentence in `step.confirm`:
// with no `allow`, the bridge refuses it, so a person does it.

// The most components of a snapshot, and the most items of a query.
const SNAPSHOT_LIMIT = 100
const QUERY_LIMIT = 50

// A snapshot lists the items of a list that has at most this number.
const SNAPSHOT_ITEMS = 10

// The most ids of the agent's events that the bridge keeps.
const EVENT_IDS = 1000

// What the agent reads for a secret value.
const REDACTED = "[redacted]"

// Creates a bridge. `allow` approves each step (see above). `timeout` (in ms, 5 minutes by
// default) ends the wait for `allow` and for the server. `root` is the element of the components
// (the document by default).
export function createAgent({ allow = null, timeout = 300_000, root = document } = {}) {
  return new Agent({ allow, timeout, root })
}

class Agent {
  // The refs of the elements: `c1`, `c2`… A component with an id keeps its ref when a morph
  // replaces its element: the new element has the same id, kind and label, and the old one left
  // the page.
  refs = new WeakMap()
  // id => { ref, el (a WeakRef), kind, label }
  refsById = new Map()
  lastRef = 0

  // The ids of the phem events of the agent's steps: the changes of their answers are the agent's.
  eventIds = new Set()

  // The calls of act() and query() run one after the other.
  running = Promise.resolve()

  // The number of the calls of act() that run now.
  acting = 0

  constructor({ allow, timeout, root }) {
    this.allow = allow
    this.timeout = timeout
    this.root = root
    this.changes = new PageChanges({ read: () => this.#states(), acting: () => this.acting > 0, agentEvent: (ids) => this.#agentEvent(ids), joined: onJoin })
  }

  // The components of the page, with their state and the actions that they take now.
  snapshot() {
    const components = this.#components()
    const entries = components.slice(0, SNAPSHOT_LIMIT).map((component) => this.#entry(component))

    if (components.length > SNAPSHOT_LIMIT) {
      entries.push({ more: components.length - SNAPSHOT_LIMIT, note: `${components.length - SNAPSHOT_LIMIT} more components: use query() to find them.` })
    }

    return entries
  }

  // Runs the steps in order: `{ ref, action, args }`. `ref` is a ref of the snapshot, or a label.
  // A step that fails stops the steps after it: the steps before it stay done. `onChange(changes)`
  // gets the changes of the page while this call runs, as a listener of subscribe() with `agent`.
  act({ steps } = {}, { signal = null, allow = null, onChange = null } = {}) {
    return this.#serial(async () => {
      const stop = typeof onChange === "function" ? this.changes.add(onChange, { agent: true }) : null
      this.acting++

      try {
        return await this.#act(steps, { signal, allow })
      } finally {
        // The changes of the steps go to the listeners of subscribe() with the source `agent`.
        this.changes.flush("agent")
        this.acting--
        stop?.()
      }
    })
  }

  // The items of a list (`within`, a ref or a label), or the components and the items that match
  // `text`. `from` skips the first items, `kind` keeps one kind of component.
  query({ within = null, text = "", from = 0, kind = null } = {}) {
    return this.#serial(() => this.#query({ within, text, from, kind }))
  }

  // Calls `listener(changes)` after each change of the page that the agent did not make: a
  // person's input, or the server's render (see phem_agent_changes.js). With `agent`, the listener
  // also gets the changes of the agent's steps. Returns the function that removes the listener.
  subscribe(listener, { agent = false } = {}) {
    return this.changes.add(listener, { agent })
  }

  // The element of a ref, or null.
  elementOf(ref) {
    return this.#components().find((component) => this.#ref(component) === ref)?.el ?? null
  }

  // The names of the actions that the component of a ref takes now: also a component after the
  // first ones of the snapshot. None for a disabled component or an unknown ref.
  actionsOf(ref) {
    const component = this.#components().find((other) => this.#ref(other) === ref)

    return component && !component.disabled ? Object.keys(component.actions) : []
  }

  #serial(fn) {
    const result = this.running.then(fn)
    this.running = result.catch(() => {})

    return result
  }

  #components() {
    return readComponents(this.root)
  }

  #ref({ el, kind, label }) {
    let ref = this.refs.get(el)
    if (ref !== undefined) return ref

    // The first element with an id: a second element with the same id gets its own ref.
    const id = el.id && el.ownerDocument.getElementById(el.id) === el ? el.id : null
    const known = id !== null ? this.refsById.get(id) : undefined
    const replaced = known !== undefined && !known.el.deref()?.isConnected && known.kind === kind && known.label === label
    ref = replaced ? known.ref : `c${++this.lastRef}`
    this.refs.set(el, ref)
    if (id !== null) this.refsById.set(id, { ref, el: new WeakRef(el), kind, label })

    return ref
  }

  // Whether `ids` are events of the agent's steps. Each id counts one time.
  #agentEvent(ids) {
    let found = false
    for (const id of ids) found = this.eventIds.delete(id) || found

    return found
  }

  #entry(component) {
    const entry = {
      ref: this.#ref(component),
      component: component.kind,
      label: component.label,
      ...this.#state(component),
      actions: component.disabled ? [] : Object.keys(component.actions),
    }
    if (component.disabled) entry.disabled = true
    if (component.confirm) entry.confirm = component.confirm

    const items = component.items?.() ?? null
    if (items !== null) {
      if (items.length <= SNAPSHOT_ITEMS) entry.items = items.map(item)
      else entry.more = items.length
    }

    return entry
  }

  // The state of each component now, by ref, for subscribe().
  #states() {
    const states = new Map()
    for (const component of this.#components()) {
      const ref = this.#ref(component)
      states.set(ref, { ref, el: component.el, component: component.kind, label: component.label, state: this.#state(component) })
    }

    return states
  }

  // The state of a component, with its secret value and text redacted.
  #state(component) {
    const state = { ...component.state }
    if (component.secret) {
      for (const key of ["value", "text"]) if (key in state) state[key] = redact(state[key])
    }

    return state
  }

  async #act(steps, { signal, allow }) {
    if (!Array.isArray(steps) || steps.length === 0) return { ok: false, steps: [], error: "act() takes { steps: [{ ref, action, args }] }." }

    const results = []
    for (const [index, step] of steps.entries()) {
      const result = await this.#step(step, { signal, allow })
      results.push(result)

      if (!result.ok) return { ok: false, steps: results, error: `Step ${index + 1} failed: ${result.error}`, values: this.#values() }
    }

    return { ok: true, steps: results, values: this.#values() }
  }

  async #step(step, { signal, allow }) {
    const { ref = null, action = null, args = [] } = step ?? {}
    const failed = (error) => ({ ref, action, ok: false, error })
    if (typeof ref !== "string" || typeof action !== "string" || !Array.isArray(args)) return failed("A step is { ref, action, args }: ref and action are texts, args is a list.")

    const found = this.#find(ref)
    if (found.error) return failed(found.error)

    const component = found.component
    const name = `${component.label || component.kind} (${this.#ref(component)})`
    const done = { ref: this.#ref(component), action }
    if (component.disabled) return { ...done, ok: false, error: `${name} is disabled now.` }

    const run = component.actions[action]
    if (typeof run !== "function") {
      const names = Object.keys(component.actions)

      return { ...done, ok: false, error: `${component.kind} ${done.ref} takes no ${action} now. It takes: ${names.length > 0 ? names.join(", ") : "nothing"}.` }
    }

    const resolved = this.#itemArgs(component, action, args, name)
    if (resolved.error) return { ...done, ok: false, error: resolved.error }

    const confirm = [...new Set([component.confirm, ...resolved.confirms].filter(Boolean))].join("; ") || null
    const request = { ref: done.ref, component: component.kind, label: component.label, action, args: resolved.args, confirm }
    const refusal = await this.#permit(request, [this.allow, allow], { signal })
    if (refusal) return { ...done, ok: false, error: refusal }

    const before = this.#state(component)

    try {
      await this.#run(() => run(...resolved.args), { signal })
    } catch (error) {
      return { ...done, ok: false, error: error?.message ?? String(error) }
    }

    const after = this.#components().find((other) => this.#ref(other) === done.ref)

    return { ...done, ok: true, changed: after ? changedKeys(before, this.#state(after)) : {} }
  }

  // The component of a ref or of a label.
  #find(ref) {
    const components = this.#components()
    const byRef = components.find((component) => this.#ref(component) === ref)
    if (byRef) return { component: byRef }

    const matches = matchLabel(components, ref)
    if (matches.length === 1) return { component: matches[0] }

    if (matches.length > 1) {
      return { error: `"${ref}" names more than one component: ${matches.map((component) => `${component.label} (${this.#ref(component)})`).join(", ")}. Use a ref.` }
    }

    const labels = [...new Set(components.map((component) => component.label).filter(Boolean))]

    return { error: `No component "${ref}" on the page. Its labels: ${labels.length > 0 ? labels.join(", ") : "none"}.` }
  }

  // The arguments of a step, with the labels of the items of a closed list replaced by their
  // values, and the `confirm` sentences of the chosen items.
  #itemArgs(component, action, args, name) {
    if (!component.closed || !component.items || !component.itemActions.includes(action) || args.length === 0) return { args, confirms: [] }

    const items = component.items()
    const confirms = []
    const resolve = (wanted) => {
      const found = items.find((item) => String(item.value) === String(wanted)) ?? items.find((item) => sameText(item.label, String(wanted)))
      if (found?.confirm) confirms.push(found.confirm)

      return found ? found.value : undefined
    }

    const [first, ...rest] = args
    const wanted = Array.isArray(first) ? first : [first]
    const values = wanted.map(resolve)
    const missing = wanted.filter((_, index) => values[index] === undefined)
    if (missing.length > 0) {
      return { error: `No item "${missing.join('", "')}" in ${name}. Its items: ${items.map((item) => item.label).join(", ") || "none"}.` }
    }

    return { args: [Array.isArray(first) ? values : values[0], ...rest], confirms }
  }

  // The refusal of a step, or null when every `allow` approves it. With no `allow`, a step with a
  // `data-agent-confirm` sentence needs a person.
  async #permit(request, allows, { signal }) {
    const checks = allows.filter(Boolean)
    if (checks.length === 0) {
      return request.confirm ? `Needs a person: "${request.confirm}". Ask them to ${request.action === "press" ? "press" : "change"} "${request.label}" themselves.` : null
    }

    for (const allow of checks) {
      let answer
      try {
        answer = await this.#wait((wait) => allow(request, { signal: wait }), { signal })
      } catch (error) {
        return error?.message ?? String(error)
      }

      if (answer !== true) return request.confirm ? `The person said no to "${request.confirm}".` : `Not allowed: ${request.action} on "${request.label}".`
    }

    return null
  }

  // Runs an action with the source `agent`, and waits for the end of the phem events that it
  // sends: in its task, and in the next task (a controller that sends an event after phem takes
  // a click). A field that sends its events on blur (`phem:debounce="blur"`) gets a `focusout`, as
  // when a person leaves it.
  async #run(action, { signal }) {
    const events = new PhemEvents((id) => this.#addEventId(id))

    try {
      const result = withSource("agent", action)
      await this.#wait(() => result, { signal })
      await nextTask()
      events.stopQueue()

      for (const el of events.onBlur) {
        if (el.isConnected) el.dispatchEvent(new FocusEvent("focusout", { bubbles: true }))
      }

      if (events.ids.size > 0) await this.#wait((wait) => events.ended(wait), { signal })
    } finally {
      events.stop()
    }

    // The morph of the answer and the renders of the controllers end in this task.
    await nextTask()
  }

  // Keeps the id of an event of a step, for the changes of its answer. The oldest go first: an
  // event that never ends doesn't keep its id forever.
  #addEventId(id) {
    this.eventIds.add(id)
    if (this.eventIds.size > EVENT_IDS) this.eventIds.delete(this.eventIds.values().next().value)
  }

  // The result of `fn(signal)`, or an error when `timeout` passes or `signal` aborts.
  #wait(fn, { signal }) {
    const wait = new AbortController()
    const stop = (message) => {
      wait.abort()

      return new Error(message)
    }

    return new Promise((resolve, reject) => {
      const timer = setTimeout(() => reject(stop(`No answer in ${Math.round(this.timeout / 1000)} s.`)), this.timeout)
      const abort = () => reject(stop("Canceled."))
      if (signal?.aborted) abort()
      signal?.addEventListener("abort", abort, { once: true })

      Promise.resolve()
        .then(() => fn(wait.signal))
        .then(resolve, reject)
        .finally(() => {
          clearTimeout(timer)
          signal?.removeEventListener("abort", abort)
        })
    })
  }

  async #query({ within, text, from, kind }) {
    const components = this.#components().filter((component) => kind === null || component.kind === kind)
    const matches = textMatcher()
    const matching = (items) => (text === "" ? items : items.filter((item) => matches(item.label, text) || matches(String(item.value), text)))

    if (within !== null) {
      const found = this.#find(within)
      if (found.error) return { error: found.error }

      const component = found.component
      const items = matching(component.items?.() ?? [])
      const page = items.slice(from, from + QUERY_LIMIT)
      const result = { ref: this.#ref(component), component: component.kind, label: component.label, items: page.map(item) }
      if (items.length > from + QUERY_LIMIT) result.more = items.length - from - QUERY_LIMIT
      if (!component.items) result.note = "It has no items."

      return [result]
    }

    const results = []
    for (const component of components) {
      const items = component.items ? matching(component.items()) : []
      const named = text !== "" && matches(component.label, text)
      if (text !== "" && !named && items.length === 0) continue

      const result = { ref: this.#ref(component), component: component.kind, label: component.label }
      if (component.items) {
        result.items = items.slice(from, from + QUERY_LIMIT).map(item)
        if (items.length > from + QUERY_LIMIT) result.more = items.length - from - QUERY_LIMIT
      }
      results.push(result)
    }

    return results
  }

  // The values of the fields of the page, by label (or ref).
  #values() {
    const values = {}
    for (const component of this.#components()) {
      const state = this.#state(component)
      const key = ["value", "checked", "pressed", "open"].find((name) => name in state)
      if (key) values[component.label || this.#ref(component)] = state[key]
    }

    return values
  }
}

// The phem events of an action: the ids of their `phem:queue`, and the results of their
// `phem:done`. It listens from the start of the action, so it also gets a `phem:done` that phem
// dispatches in the same task (a bound field that has its server value again).
class PhemEvents {
  ids = new Set()
  // The fields whose events wait for a blur.
  onBlur = new Set()
  results = new Map()
  checks = new Set()

  // `onQueue(id)` gets the id of each event.
  constructor(onQueue) {
    this.onQueue = onQueue
    document.addEventListener("phem:queue", this.queued, { capture: true })
    window.addEventListener("phem:done", this.done)
  }

  queued = (event) => {
    const id = event.detail?.id
    if (id === undefined) return

    this.ids.add(id)
    this.onQueue(id)
    if (event.target?.dataset?.phemDebounce === "blur") this.onBlur.add(event.target)
  }

  done = (event) => {
    for (const id of event.detail?.ids ?? []) this.results.set(id, event.detail?.ok !== false)
    for (const check of [...this.checks]) check()
  }

  // Resolves when each event ended, or rejects when one failed.
  ended(signal) {
    return new Promise((resolve, reject) => {
      const check = () => {
        const results = [...this.ids].map((id) => this.results.get(id))
        if (results.includes(false)) {
          this.checks.delete(check)
          reject(new Error("The server did not take the change: its event failed."))
        } else if (!results.includes(undefined)) {
          this.checks.delete(check)
          resolve()
        }
      }

      this.checks.add(check)
      signal.addEventListener("abort", () => this.checks.delete(check), { once: true })
      check()
    })
  }

  stopQueue() {
    document.removeEventListener("phem:queue", this.queued, { capture: true })
  }

  stop() {
    this.stopQueue()
    window.removeEventListener("phem:done", this.done)
    this.checks.clear()
  }
}

function nextTask() {
  return new Promise((resolve) => setTimeout(resolve, 0))
}

// The components that a label names: the same text, or the words of the label.
function matchLabel(components, text) {
  const wanted = normalize(text)
  if (wanted === "") return []

  const same = components.filter((component) => normalize(component.label) === wanted)
  if (same.length > 0) return same

  return components.filter((component) => ` ${normalize(component.label)} `.includes(` ${wanted} `))
}

function sameText(a, b) {
  return normalize(a) === normalize(b)
}

// A text with no case, no accents and no punctuation, and one space between its words.
function normalize(text) {
  return String(text ?? "")
    .normalize("NFD")
    .replace(/\p{M}/gu, "")
    .toLowerCase()
    .replace(/[^\p{L}\p{N}]+/gu, " ")
    .trim()
}

function item({ value, label, disabled, checked, confirm }) {
  const entry = { value, label }
  if (disabled) entry.disabled = true
  if (typeof checked === "boolean") entry.checked = checked
  if (confirm) entry.confirm = confirm

  return entry
}

function redact(value) {
  return value === "" || value === null || (Array.isArray(value) && value.length === 0) ? value : REDACTED
}
