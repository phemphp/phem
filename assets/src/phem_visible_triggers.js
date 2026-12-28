// The elements with an `onVisible` handler (`data-phem-on-visible`): each one sends its event
// when it comes into view, and again each time it comes into view after it left the view. An
// element that is still in view after the update of its event sends it again, but only when the
// update moved it (new items before it): an infinite scroll loads until the items fill the view,
// and stops when the server has no more items. `send(el, end)` sends the event, and returns false
// when it did not go. `end(ok)` runs after the update of the event.
export class VisibleTriggers {
  #root
  #send
  #observer = null
  #stopped = false
  // The elements that the observer watches.
  #watched = new Set()
  // The elements in view.
  #inView = new WeakSet()
  // The elements whose view the observer gives again after the update of their event (see #end()).
  #recheck = new WeakSet()
  // The elements whose event runs.
  #running = new WeakSet()

  constructor(root, send) {
    this.#root = root
    this.#send = send
  }

  // Watches the new `onVisible` elements (in `elements`, the trigger elements of the page), and
  // stops for the elements that left the page or lost their handler. After the first render, a
  // morph or a push. The observer starts with the first element.
  scan(elements) {
    if (this.#stopped) return

    const found = elements.filter((el) => el.hasAttribute("data-phem-on-visible"))
    if (!this.#observer) {
      if (typeof IntersectionObserver !== "function" || !found.length) return

      this.#observer = new IntersectionObserver((entries) => entries.forEach((entry) => this.#change(entry)))
    }

    for (const el of this.#watched) {
      if (el.isConnected && this.#root.contains(el) && el.hasAttribute("data-phem-on-visible")) continue

      this.#observer.unobserve(el)
      this.#watched.delete(el)
      this.#inView.delete(el)
    }

    for (const el of found) {
      if (this.#watched.has(el)) continue

      this.#watched.add(el)
      this.#observer.observe(el)
    }
  }

  disconnect() {
    this.#stopped = true
    this.#observer?.disconnect()
    this.#watched.clear()
  }

  #change(entry) {
    const el = entry.target
    const recheck = this.#recheck.delete(el)
    if (!entry.isIntersecting) {
      this.#inView.delete(el)
      return
    }

    if (this.#inView.has(el) && !recheck) return

    this.#inView.add(el)
    if (!this.#stopped && el.isConnected && !this.#running.has(el)) this.#fire(el)
  }

  // Sends the event of the element. Its place before the event shows if the update moved it.
  #fire(el) {
    const before = el.getBoundingClientRect()
    this.#running.add(el)
    const sent = this.#send(el, (ok) => {
      this.#running.delete(el)
      const after = el.getBoundingClientRect()
      if (ok && (after.top !== before.top || after.left !== before.left)) this.#end(el)
    })
    if (!sent) this.#running.delete(el)
  }

  // The update of the event moved the element: the observer gives its view again, and the element
  // sends its event again when it is still in view.
  #end(el) {
    if (this.#stopped || !el.isConnected || !this.#watched.has(el)) return

    this.#recheck.add(el)
    this.#observer.unobserve(el)
    this.#observer.observe(el)
  }
}
