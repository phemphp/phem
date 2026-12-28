// The answer of an event of a #[Streamed] handler (see Phem\Http\EventStream): a
// `text/event-stream` body with `chunk` frames while the handler runs, then one `answer` frame
// (the JSON answer of any event) or one `error` frame (`{status, retryAfter}`).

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
