// The elements with an `onPoll` handler and a `phem:poll` interval (`data-phem-poll`, in
// milliseconds): each one sends its event at its interval. The period starts at the start of the
// last poll. A poll never starts while the last poll runs: after a slow poll, the next poll goes
// at its end. The polls stop while the tab is hidden and while the browser is offline. When the
// tab is visible again, an element whose interval passed sends its event at once. `send(el, end)`
// sends the event, and returns false when it did not go. `end()` runs at the end of the event.
export class Polls {
  #root
  #send
  #stopped = false
  // element => {interval, last, timer, running}
  #polls = new Map()
  #onVisibility = () => (document.hidden ? this.#pause() : this.#start())

  constructor(root, send) {
    this.#root = root
    this.#send = send
    document.addEventListener("visibilitychange", this.#onVisibility)
  }

  // Starts the polls of the new elements (in `elements`, the trigger elements of the page), and
  // stops the polls of the elements that left the page, or whose interval changed. After the
  // first render, a morph or a push.
  scan(elements) {
    if (this.#stopped) return

    for (const [el, poll] of this.#polls) {
      if (el.isConnected && this.#root.contains(el) && el.hasAttribute("data-phem-on-poll") && this.#interval(el) === poll.interval) continue

      clearTimeout(poll.timer)
      this.#polls.delete(el)
    }

    for (const el of elements) {
      const interval = el.hasAttribute("data-phem-on-poll") ? this.#interval(el) : 0
      if (this.#polls.has(el) || !interval) continue

      const poll = { interval, last: performance.now(), timer: null, running: false }
      this.#polls.set(el, poll)
      if (!document.hidden) this.#wait(el, poll, interval)
    }
  }

  disconnect() {
    this.#stopped = true
    document.removeEventListener("visibilitychange", this.#onVisibility)
    this.#pause()
    this.#polls.clear()
  }

  #interval(el) {
    const ms = Number(el.getAttribute("data-phem-poll"))
    return Number.isInteger(ms) && ms > 0 ? ms : 0
  }

  #wait(el, poll, ms) {
    clearTimeout(poll.timer)
    poll.timer = setTimeout(() => this.#tick(el, poll), ms)
  }

  #tick(el, poll) {
    poll.timer = null
    if (!el.isConnected || this.#polls.get(el) !== poll) {
      if (this.#polls.get(el) === poll) this.#polls.delete(el)
      return
    }

    poll.last = performance.now()
    // The next poll goes one interval after the start of this poll, and never before its end.
    poll.running = navigator.onLine !== false && this.#send(el, () => {
      poll.running = false
      if (!this.#stopped && this.#polls.get(el) === poll && !document.hidden) this.#wait(el, poll, Math.max(0, poll.last + poll.interval - performance.now()))
    })
    if (!poll.running) this.#wait(el, poll, poll.interval)
  }

  #pause() {
    for (const poll of this.#polls.values()) {
      clearTimeout(poll.timer)
      poll.timer = null
    }
  }

  // The tab is visible again: a poll whose interval passed goes at once.
  #start() {
    for (const [el, poll] of this.#polls) {
      if (poll.timer !== null || poll.running) continue

      const left = poll.last + poll.interval - performance.now()
      if (left <= 0) this.#tick(el, poll)
      else this.#wait(el, poll, left)
    }
  }
}
