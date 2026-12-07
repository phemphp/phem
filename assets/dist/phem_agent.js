import { readComponents } from "./phem_agent_page.js"
import { textMatcher } from "./phem_match.js"
import { withSource } from "./phem_source.js"

export { agentTools, registerTools } from "./phem_agent_tools.js"

// The agent bridge: an AI agent reads the components of the page and calls their actions, with no
// clicks and no screenshots.
//
//     import { createAgent } from "phemjs/phem_agent.js"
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

// What the agent reads for a secret value.
const REDACTED = "[redacted]"

// Creates a bridge. `allow` approves each step (see above). `timeout` (in ms, 5 minutes by
// default) ends the wait for `allow` and for the server. `root` is the element of the components
// (the document by default).
export function createAgent({ allow = null, timeout = 300_000, root = document } = {}) {
  return new Agent({ allow, timeout, root })
}

class Agent {
  // The refs of the elements: `c1`, `c2`…
  refs = new WeakMap()
  lastRef = 0

  // The calls of act() and query() run one after the other.
  running = Promise.resolve()

  constructor({ allow, timeout, root }) {
    this.allow = allow
    this.timeout = timeout
    this.root = root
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
  // A step that fails stops the steps after it: the steps before it stay done.
  act({ steps } = {}, { signal = null, allow = null } = {}) {
    return this.#serial(() => this.#act(steps, { signal, allow }))
  }

  // The items of a list (`within`, a ref or a label), or the components and the items that match
  // `text`. `from` skips the first items, `kind` keeps one kind of component.
  query({ within = null, text = "", from = 0, kind = null } = {}) {
    return this.#serial(() => this.#query({ within, text, from, kind }))
  }

  // The element of a ref, or null.
  elementOf(ref) {
    return this.#components().find((component) => this.#ref(component.el) === ref)?.el ?? null
  }

  #serial(fn) {
    const result = this.running.then(fn)
    this.running = result.catch(() => {})

    return result
  }

  #components() {
    return readComponents(this.root)
  }

  #ref(el) {
    let ref = this.refs.get(el)
    if (ref === undefined) {
      ref = `c${++this.lastRef}`
      this.refs.set(el, ref)
    }

    return ref
  }

  #entry(component) {
    const entry = {
      ref: this.#ref(component.el),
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

  // The state of a component, with its secret value redacted.
  #state(component) {
    const state = { ...component.state }
    if (component.secret && "value" in state) state.value = redact(state.value)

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
    const name = `${component.label || component.kind} (${this.#ref(component.el)})`
    const done = { ref: this.#ref(component.el), action }
    if (component.disabled) return { ...done, ok: false, error: `${name} is disabled now.` }

    const run = component.actions[action]
    if (typeof run !== "function") {
      const names = Object.keys(component.actions)

      return { ...done, ok: false, error: `${component.kind} ${done.ref} takes no ${action} now. It takes: ${names.length > 0 ? names.join(", ") : "nothing"}.` }
    }

    const resolved = this.#itemArgs(component, action, args, name)
    if (resolved.error) return { ...done, ok: false, error: resolved.error }

    const request = { ref: done.ref, component: component.kind, label: component.label, action, args: resolved.args, confirm: component.confirm }
    const refusal = await this.#permit(request, [this.allow, allow], { signal })
    if (refusal) return { ...done, ok: false, error: refusal }

    const before = this.#state(component)

    try {
      await this.#run(() => run(...resolved.args), { signal })
    } catch (error) {
      return { ...done, ok: false, error: error?.message ?? String(error) }
    }

    const after = this.#components().find((other) => other.el === component.el)

    return { ...done, ok: true, changed: after ? changes(before, this.#state(after)) : {} }
  }

  // The component of a ref or of a label.
  #find(ref) {
    const components = this.#components()
    const byRef = components.find((component) => this.#ref(component.el) === ref)
    if (byRef) return { component: byRef }

    const matches = matchLabel(components, ref)
    if (matches.length === 1) return { component: matches[0] }

    if (matches.length > 1) {
      return { error: `"${ref}" names more than one component: ${matches.map((component) => `${component.label} (${this.#ref(component.el)})`).join(", ")}. Use a ref.` }
    }

    const labels = [...new Set(components.map((component) => component.label).filter(Boolean))]

    return { error: `No component "${ref}" on the page. Its labels: ${labels.length > 0 ? labels.join(", ") : "none"}.` }
  }

  // The arguments of a step, with the labels of the items of a closed list replaced by their
  // values.
  #itemArgs(component, action, args, name) {
    if (!component.closed || !component.items || !component.itemActions.includes(action) || args.length === 0) return { args }

    const items = component.items()
    const resolve = (wanted) => {
      const found = items.find((item) => String(item.value) === String(wanted)) ?? items.find((item) => sameText(item.label, String(wanted)))

      return found ? found.value : undefined
    }

    const [first, ...rest] = args
    const wanted = Array.isArray(first) ? first : [first]
    const values = wanted.map(resolve)
    const missing = wanted.filter((_, index) => values[index] === undefined)
    if (missing.length > 0) {
      return { error: `No item "${missing.join('", "')}" in ${name}. Its items: ${items.map((item) => item.label).join(", ") || "none"}.` }
    }

    return { args: [Array.isArray(first) ? values : values[0], ...rest] }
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
  // sends.
  async #run(action, { signal }) {
    const ids = new Set()
    const queued = (event) => ids.add(event.detail?.id)
    document.addEventListener("phem:queue", queued, { capture: true })

    let result
    try {
      result = withSource("agent", action)
    } finally {
      document.removeEventListener("phem:queue", queued, { capture: true })
    }

    await this.#wait(() => result, { signal })
    if (ids.size > 0) await this.#wait((wait) => doneOf(ids, wait), { signal })

    // The morph of the answer and the renders of the controllers end in this task.
    await new Promise((resolve) => setTimeout(resolve, 0))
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
      const result = { ref: this.#ref(component.el), component: component.kind, label: component.label, items: page.map(item) }
      if (items.length > from + QUERY_LIMIT) result.more = items.length - from - QUERY_LIMIT
      if (!component.items) result.note = "It has no items."

      return [result]
    }

    const results = []
    for (const component of components) {
      const items = component.items ? matching(component.items()) : []
      const named = text !== "" && matches(component.label, text)
      if (text !== "" && !named && items.length === 0) continue

      const result = { ref: this.#ref(component.el), component: component.kind, label: component.label }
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
      if (key) values[component.label || this.#ref(component.el)] = state[key]
    }

    return values
  }
}

// Resolves when the `phem:done` events give an end to each id, or rejects when one fails.
function doneOf(ids, signal) {
  return new Promise((resolve, reject) => {
    const left = new Set(ids)
    const done = (event) => {
      for (const id of event.detail?.ids ?? []) left.delete(id)

      if (event.detail?.ok === false) {
        stop()
        reject(new Error("The server did not take the change: its event failed."))
      } else if (left.size === 0) {
        stop()
        resolve()
      }
    }
    const stop = () => window.removeEventListener("phem:done", done)

    window.addEventListener("phem:done", done)
    signal.addEventListener("abort", stop, { once: true })
  })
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

function item({ value, label, disabled }) {
  return disabled ? { value, label, disabled: true } : { value, label }
}

function redact(value) {
  return value === "" || value === null || (Array.isArray(value) && value.length === 0) ? value : REDACTED
}

// The keys of `after` that changed.
function changes(before, after) {
  const changed = {}
  for (const [key, value] of Object.entries(after)) {
    if (JSON.stringify(value) !== JSON.stringify(before[key])) changed[key] = value
  }

  return changed
}
