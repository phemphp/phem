import { changeSource } from "./phem_source.js"

// The changes of the page that the agent bridge reports to agent.subscribe() (see phem_agent.js):
// the components whose state changed after a person's input, the server's render, or a step of the
// agent.
//
// It compares the state of the components before and after each of these moments:
//
// - a key, a press or a change of a field (`input`, `change`, `click`, `keyup`, `pointerup`): the
//   source of the change (see phem_source.js), `keyboard`, `mouse`… for a person;
// - the render of a server answer or push (a Turbo Stream, `phem:done`, `turbo:morph`): the source
//   `server`;
// - a step of the agent, and the answer to an event of a step: the source `agent`. A person's
//   input while the agent waits keeps the person's source: the changes before it are checked
//   first.
//
// A change is `{ ref, component, label, before, changed, source }`: `changed` has the keys of the
// state that changed, with their new values (`null` for a key that went away), and `before` the
// same keys with their old values.

// The DOM events after which a person's change shows.
const INPUT_EVENTS = ["input", "change", "click", "keyup", "pointerup"]

// The sources of a person.
const PERSON = new Set(["keyboard", "mouse", "touch", "pen"])

export class PageChanges {
  listeners = new Set()
  // The state of each component after the last check: key => { ref, el, component, label, state }.
  baseline = new Map()
  // The source of the next check, and its timer.
  source = null
  timer = null
  // A read of the components that joined waits in a microtask.
  learning = false

  // `read()` gives the components now, as a Map by a key that stays the same for a component (its
  // ref). `acting()` tells whether the agent runs a step, and `agentEvent(ids)` whether the phem
  // events of `ids` come from its steps. `joined(listener)` calls `listener` when a component
  // joins the bridge after the start (see onJoin() of phem_agent_members.js), and returns the
  // function that removes it.
  constructor({ read, acting, agentEvent = () => false, joined = () => () => {} }) {
    this.read = read
    this.acting = acting
    this.agentEvent = agentEvent
    this.joined = joined
  }

  // Adds a listener: `listener(changes)`. With `agent`, it also gets the changes of the agent's
  // steps. Returns the function that removes it.
  add(listener, { agent = false } = {}) {
    const entry = { listener, agent }
    this.listeners.add(entry)
    if (this.listeners.size === 1) this.#start()

    return () => {
      this.listeners.delete(entry)
      if (this.listeners.size === 0) this.#stop()
    }
  }

  // Reports the changes now, with the source `source`: the end of a step of the agent. A check
  // that waits for a person's source runs first with that source.
  flush(source) {
    if (this.listeners.size === 0) return

    if (this.timer !== null && PERSON.has(this.source) && this.source !== source) this.#checkNow()

    this.#cancel()
    this.#check(source)
  }

  #start() {
    this.baseline = this.read()
    this.listening = new AbortController()
    const options = { capture: true, signal: this.listening.signal }

    // A component that joins later (a lazy controller) gets its first state as its baseline, so
    // its first change shows.
    const leave = this.joined(() => this.#learn())
    this.listening.signal.addEventListener("abort", leave)

    for (const type of INPUT_EVENTS) {
      document.addEventListener(type, (event) => {
        if (!typed(event)) this.#schedule(changeSource(), event.target)
      }, options)
    }

    window.addEventListener("phem:done", (event) => this.#schedule(this.agentEvent(event.detail?.ids ?? []) ? "agent" : "server"), { signal: this.listening.signal })
    document.addEventListener("turbo:morph", () => this.#schedule("server"), options)

    // A Turbo Stream (the answer of an event, a Mercure push): the check after its render.
    document.addEventListener("turbo:before-stream-render", (event) => {
      const render = event.detail?.render
      if (typeof render !== "function") return

      event.detail.render = async (stream) => {
        try {
          await render(stream)
        } finally {
          this.#schedule("server")
        }
      }
    }, options)
  }

  // Adds the components that joined to the baseline, in a microtask: a controller joins in its
  // `connect()`, and the controllers of one render connect together. The other components keep
  // their baseline, so a waiting check still reports their changes.
  #learn() {
    if (this.learning) return

    this.learning = true
    queueMicrotask(() => {
      this.learning = false
      if (!this.listening || this.listening.signal.aborted) return

      for (const [key, component] of this.read()) {
        if (!this.baseline.has(key)) this.baseline.set(key, component)
      }
    })
  }

  #stop() {
    this.listening?.abort()
    this.#cancel()
    this.baseline = new Map()
  }

  // A check in the next task: the controllers and the morph end their renders first. The first
  // source of the task wins, but the agent wins over the server and a script: the render of the
  // answer to a step comes before its `phem:done`. A script's event takes the source of a waiting
  // person's check, or the agent's while it runs a step (see #sourceOf()), and a person's input first
  // checks the changes before it. The listeners run in the capture phase, before the controllers
  // take the input, but a field has its new value before its `input` event: that check skips the
  // component of `target`.
  #schedule(source, target = null) {
    const next = this.#sourceOf(source)
    if (this.timer !== null && this.source !== next && (PERSON.has(next) || PERSON.has(this.source))) this.#checkNow(target)
    else if (this.timer === null && this.acting() && PERSON.has(next)) this.#check("agent", target)

    if (next === "agent" && this.source !== null && !PERSON.has(this.source)) this.source = "agent"
    else this.source ??= next
    if (this.timer !== null) return

    this.timer = setTimeout(() => this.#checkNow())
  }

  // The source of a script's event (`programmatic`). While a person's check waits, it comes from
  // that person's input: a controller sends the `input` and `change` events of its bound input in
  // the handler of the person's click or key. While the agent runs a step, it is the agent's.
  #sourceOf(source) {
    if (source !== "programmatic") return source

    if (this.timer !== null && PERSON.has(this.source)) return this.source

    return this.acting() ? "agent" : source
  }

  // Runs the waiting check now, with its source. The component of `skip` waits for the next check.
  #checkNow(skip = null) {
    const source = this.source
    this.#cancel()
    this.#check(source ?? (this.acting() ? "agent" : "programmatic"), skip)
  }

  #cancel() {
    clearTimeout(this.timer)
    this.timer = null
    this.source = null
  }

  #check(source, skip = null) {
    const now = this.read()
    const changes = []
    for (const [key, after] of now) {
      const before = this.baseline.get(key)
      if (!before) continue

      // Its old state stays the baseline.
      if (skip instanceof Node && after.el?.contains(skip)) {
        now.set(key, before)
        continue
      }

      const changed = changedKeys(before.state, after.state)
      const keys = Object.keys(changed)
      if (keys.length === 0) continue

      const old = Object.fromEntries(keys.map((name) => [name, before.state[name] ?? null]))
      changes.push({ ref: after.ref, component: after.component, label: after.label, before: old, changed, source })
    }

    this.baseline = now
    if (changes.length === 0) return

    for (const { listener, agent } of [...this.listeners]) {
      const seen = agent ? changes : changes.filter((change) => change.source !== "agent")
      if (seen.length === 0) continue

      try {
        listener(seen)
      } catch (error) {
        console.error("[phem] A listener of agent.subscribe() failed:", error)
      }
    }
  }
}

// The keys of the state that changed, with their new values: `null` for a key of `before` that
// `after` has no more (the error of a field that is valid again).
export function changedKeys(before, after) {
  const changed = {}
  for (const key of new Set([...Object.keys(before), ...Object.keys(after)])) {
    const value = after[key] ?? null
    if (JSON.stringify(before[key] ?? null) !== JSON.stringify(value)) changed[key] = value
  }

  return changed
}

// A printable key in a text field: its `input` event checks the change.
function typed(event) {
  if (event.type !== "keyup" || event.key?.length !== 1) return false

  const target = event.target

  return target instanceof Element && (target.matches("input, textarea") || target.isContentEditable)
}
