// The EventSource of a page with #[Broadcast]: the Mercure hub sends the pushes (see
// phem_pushes.js).

// The wait before a new connection to the hub after it refused one (an expired token).
const STREAM_RETRY = 5000

// The connections in a row that the hub refuses before it opens one: then the page stops, because
// it has no hub at its URL, or the hub never accepts its token.
const STREAM_ATTEMPTS = 3

export class HubStream {
  #page
  #source = null
  #timer = null
  // The connections in a row that the hub refused before it opened one
  #failures = 0

  // `page` is the `phem` controller of the root.
  constructor(page) {
    this.#page = page
  }

  start() {
    this.#failures = 0
    this.#open()
  }

  stop() {
    this.#source?.close()
    this.#source = null
    clearTimeout(this.#timer)
  }

  get isOpen() {
    return this.#source !== null && this.#source.readyState === EventSource.OPEN
  }

  #open() {
    const url = this.#page.streamValue
    if (!url || typeof EventSource !== "function") return

    const source = new EventSource(url, { withCredentials: true })
    let lost = false

    source.addEventListener("message", (event) => this.#page.pushes.receive(event.data))

    source.addEventListener("error", () => {
      lost = true
      if (source.readyState === EventSource.CLOSED && this.#source === source) this.#refused(url)
    })

    source.addEventListener("open", () => {
      this.#failures = 0
      if (!lost) return

      lost = false
      // The `local` transport of the hub has no history: the updates of the lost time are lost.
      this.#page.refreshes.scheduleContent()
    })

    this.#source = source
  }

  // The hub refused the connection (an expired token): EventSource does not connect again. A
  // refresh renews the token (an event sets the cookie), then the page connects again.
  #refused(url) {
    this.#source = null
    clearTimeout(this.#timer)

    // The hub refused all the connections since the last open one: the URL has no hub (no
    // FrankenPHP, or no `mercure` directive), or the hub does not accept the token. A refresh
    // does not change that: stop.
    if (++this.#failures >= STREAM_ATTEMPTS) {
      console.warn(`[phem] the Mercure hub at ${url.split("?")[0]} refused ${STREAM_ATTEMPTS} connections: the page gets no pushes. Run the application with FrankenPHP and the \`mercure\` directive in its Caddyfile, or set phem.mercure.hub_url to the URL of your hub. Check the subscriber key and the cookie of the hub.`)
      return
    }

    const { element, run } = this.#page
    this.#timer = setTimeout(async () => {
      await this.#page.refreshes.now()
      if (!run.aborted && element.isConnected && !this.#source) this.#open()
    }, STREAM_RETRY)
  }
}
