import { afterAll } from "vitest"

// The timers of the client that still wait at the end of a test file: for example the wait of
// PRELOAD_DELAY (phem_prefetch.js) after an event that changes data. Vitest runs the next file in
// the same worker, and removes the globals of jsdom between two files: a timer that runs in that
// gap fails with "document is not defined". The timers of the file stop before its environment
// goes away.
const pending = new Set()
const { setTimeout: set, clearTimeout: clear } = globalThis

globalThis.setTimeout = function (callback, delay, ...args) {
  const id = set(
    (...values) => {
      pending.delete(id)
      callback(...values)
    },
    delay,
    ...args,
  )
  pending.add(id)

  return id
}

globalThis.clearTimeout = function (id) {
  pending.delete(id)
  clear(id)
}

afterAll(() => {
  for (const id of pending) clear(id)
  pending.clear()
})
