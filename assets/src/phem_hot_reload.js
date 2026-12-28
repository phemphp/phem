// The hot reload of `phemc watch` in the `phem` controller, in debug mode only. The module that
// connects to the watcher loads only when the page has the value (see phem_hot.js).

import { REFRESH_EVENT } from "./phem_event_types.js"

export class HotReload {
  #page
  #link = null
  // The hash of the document of the page in the browser (see applyDocument()).
  #document = null
  // Whether a hot refresh waits in the queue
  #waits = false

  // `page` is the `phem` controller of the root.
  constructor(page) {
    this.#page = page
  }

  start(signal) {
    const { url, document = null } = this.#page.hotValue
    this.#document = document
    if (typeof url !== "string") return

    import("./phem_hot.js")
      .then((hot) => {
        if (!signal.aborted) this.#link = hot.connectHot(this.#page)
      })
      .catch((e) => console.error("[phem] hot reload", e))
  }

  stop() {
    this.#link?.close()
    this.#link = null
  }

  // After a build of `phemc watch`: the page renders again with its state and the new code. The
  // items of the feeds render again too. A hot refresh that waits in the queue takes the next
  // messages: no second one.
  refresh() {
    const { element, inactive, queue, refreshes, run, sender } = this.#page
    if (inactive || !element.isConnected || this.#waits) return

    refreshes.markAll()
    this.#waits = true
    queue.add(async () => {
      this.#waits = false
      if (run.aborted) return

      try {
        await sender.send({ el: element, handler: null, event: { ...REFRESH_EVENT, hot: true, document: this.#document } })
      } catch (e) {
        console.error("[phem]", e)
      }
    })
  }

  // The document around the root element in the answer of a hot refresh: only the root of the URL
  // of the browser changes it (not the root of a modal route).
  async applyDocument(data) {
    if (!data.documentHash || this.#page.hasUrlValue || !this.#link) return

    if (await this.#link.applyDocument(data.document, data.previousDocument ?? null)) this.#document = data.documentHash
  }
}
