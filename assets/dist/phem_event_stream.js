// The answer of an event of a #[Streamed] handler (see Phem\Http\EventStream): a
// `text/event-stream` body with `chunk` frames while the handler runs, then one `answer` frame
// (the JSON answer of any event) or one `error` frame (`{status, retryAfter}`).

const STREAM_ATTRIBUTE = "data-phem-stream"
const FIBER = "data-phem-c"

// True when the response of an event is a stream.
export function isEventStream(response) {
  return (response.headers.get("Content-Type") ?? "").startsWith("text/event-stream")
}

// The frames of an event stream, as `{event, data}`, in their order. `onRead` runs at each part
// of the body that comes (see IdleTimeout). The server writes "\n" line ends. A stop of the loop
// cancels the body.
export async function* readFrames(body, onRead = () => {}) {
  const reader = body.getReader()
  const decoder = new TextDecoder()
  let buffer = ""

  try {
    for (;;) {
      const { value, done } = await reader.read()
      if (done) break

      onRead()
      buffer += decoder.decode(value, { stream: true })

      let end
      while ((end = buffer.indexOf("\n\n")) !== -1) {
        const frame = parseFrame(buffer.slice(0, end))
        buffer = buffer.slice(end + 2)
        if (frame) yield frame
      }
    }

    // The last frame, with no blank line after it.
    const frame = parseFrame((buffer + decoder.decode()).trim())
    if (frame) yield frame
  } finally {
    reader.cancel().catch(() => {})
  }
}

// One frame: its `event:` line and its `data:` lines. A line that starts with ":" is a comment.
// Null for a frame with no data.
export function parseFrame(text) {
  let event = "message"
  const data = []
  for (const line of text.split("\n")) {
    if (line.startsWith(":")) continue

    const colon = line.indexOf(":")
    const field = colon === -1 ? line : line.slice(0, colon)
    const value = colon === -1 ? "" : line.slice(colon + 1).replace(/^ /, "")
    if (field === "event") event = value
    else if (field === "data") data.push(value)
  }

  return data.length ? { event, data: data.join("\n") } : null
}

// The timeout of an event: the request aborts when no part of the answer comes in this time. The
// answer of a stream restarts it at each part, so a long stream that sends parts does not end.
// A `cancel` signal aborts the request too (see `phem:cancel`).
export class IdleTimeout {
  constructor(ms, cancel = null) {
    this.ms = ms
    this.controller = new AbortController()
    this.signal = this.controller.signal
    this.timer = null

    if (cancel?.aborted) this.controller.abort(cancel.reason)
    else cancel?.addEventListener("abort", () => this.controller.abort(cancel.reason), { once: true })

    this.restart()
  }

  restart() {
    clearTimeout(this.timer)
    this.timer = setTimeout(() => this.controller.abort(new DOMException("The event got no answer in time.", "TimeoutError")), this.ms)
  }

  stop() {
    clearTimeout(this.timer)
  }
}

// The `phem:stream` elements that the chunks of one event change. Each element keeps the
// children that it had before its first chunk: a failed or stopped event puts them back.
export class StreamTargets {
  constructor(root) {
    this.root = root
    // element => {children, busy}
    this.saved = new Map()
  }

  // Applies a chunk `{fiber, target, text | html, replace}` to its element. Returns the element,
  // or null when the component has no such element.
  apply({ fiber, target, text, html, replace = false }) {
    const el = this.find(fiber, target)
    if (!el) {
      console.warn(`[phem] a chunk for "${target}" has no phem:stream="${target}" element in its component`)
      return null
    }

    if (!this.saved.has(el)) {
      this.saved.set(el, { children: [...el.childNodes], busy: el.getAttribute("aria-busy") })
      el.setAttribute("aria-busy", "true")
    }

    if (replace) el.replaceChildren()

    if (html !== undefined) {
      const template = document.createElement("template")
      template.innerHTML = html
      el.append(template.content)
    } else {
      el.append(text ?? "")
    }

    return el
  }

  // The `phem:stream="<target>"` element of the component with this fiber id, not of a
  // component in it.
  find(fiber, target) {
    const selector = `[${FIBER}="${CSS.escape(fiber)}"]`
    const component = this.root.matches(selector) ? this.root : this.root.querySelector(selector)
    if (!component) return null

    for (const el of component.querySelectorAll(`[${STREAM_ATTRIBUTE}="${CSS.escape(target)}"]`)) {
      if (el.closest(`[${FIBER}]`) === component) return el
    }

    return null
  }

  // The event failed or stopped: each element gets its children back.
  restore() {
    for (const [el, { children, busy }] of this.saved) {
      el.replaceChildren(...children)
      setBusy(el, busy)
    }

    this.saved.clear()
  }

  // The answer came: the morph renders the elements. They are not busy any more.
  end() {
    for (const [el, { busy }] of this.saved) setBusy(el, busy)

    this.saved.clear()
  }
}

function setBusy(el, value) {
  if (value === null) el.removeAttribute("aria-busy")
  else el.setAttribute("aria-busy", value)
}
