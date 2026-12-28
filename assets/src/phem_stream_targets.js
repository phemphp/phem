import { TEMPORARY_ID } from "./phem_ids.js"

const STREAM_ATTRIBUTE = "data-phem-stream"

// The `phem:stream` elements of a root that get the chunks of its #[Streamed] handlers. The job of
// an event (see enqueue() of the phem controller) holds its text to its end: the morph of its
// answer replaces the text, and an event that failed or stopped gives the nodes of the server back.
//
// The page takes other events while an #[Async] handler streams, and their answers morph the page:
// the text stays, with its nodes (a selection, an animation), until the last call of
// `$reply->then()` of the handler ran. So the result replaces the text in one step.
export class StreamTargets {
  #root

  // key => {el, children, owners, busy, holders}. The last nodes of the element are the text, and
  // `owners` has the job of each one. After a `replace` chunk, the text is all the element, and
  // `children` has the nodes of the server. `holders` are the jobs that keep the text.
  #targets = new Map()

  // The keys of the chunks with no element: one warning for each.
  #unknown = new Set()

  constructor(root) {
    this.#root = root
  }

  // Applies a chunk `{fiber, target, text | html, replace}` of the event of a job. Returns its
  // element, or null when the component has no such element.
  apply(chunk, job) {
    const key = `${chunk.fiber}.${chunk.target}`
    const target = this.#targets.get(key) ?? this.#start(key, chunk.target)
    if (!target) return null

    this.#follow(key, target)
    target.holders.add(job)

    if (chunk.replace) {
      const nodes = [...target.el.childNodes]
      target.children ??= nodes.slice(0, nodes.length - target.owners.length)
      target.owners = []
      target.el.replaceChildren()
    }

    const nodes = chunkNodes(chunk)
    target.el.append(...nodes)
    for (let i = 0; i < nodes.length; i++) target.owners.push(job)

    return target.el
  }

  // Gives the text of a job to the last call of its handler.
  pass(job, call) {
    for (const target of this.#targets.values()) {
      if (!target.holders.delete(job)) continue

      target.holders.add(call)
      target.owners = target.owners.map((owner) => (owner === job ? call : owner))
    }
  }

  // The end of a job: its text goes away. An element with no other job gets the nodes of the
  // server back.
  release(job) {
    for (const [key, target] of this.#targets) if (this.#isLast(target, job)) this.#restore(key, target)
  }

  // The page leaves after a redirect: the text of the job stays in it.
  forget(job) {
    for (const [key, target] of this.#targets) if (target.holders.delete(job) && !target.holders.size) this.#end(key, target)
  }

  releaseAll() {
    for (const [key, target] of this.#targets) this.#restore(key, target)
  }

  // Before `content` (the server render of the answer of `job`) morphs the page: puts the text of
  // each stream that goes on in it, so the morph keeps the nodes. Returns the fiber ids of the
  // components that must render again, because `content` does not have all their nodes.
  beforeMorph(content, job) {
    const stale = []
    for (const [key, target] of this.#targets) {
      this.#follow(key, target)

      const next = find(content, key)
      if (this.#isLast(target, job)) {
        // The morph makes the nodes of the server from the nodes of the text.
        if (next) this.#end(key, target)
        else this.#restore(key, target)

        continue
      }

      if (!next) continue

      // The morph matches the element by its id, also when an element comes before it.
      if (!target.el.id && !next.id) target.el.id = next.id = `${TEMPORARY_ID}stream:${key}`

      const copies = this.#nodes(target).map((node) => node.cloneNode(true))
      if (!target.children) {
        next.append(...copies)
      } else {
        // The server kept a component that the page had when the event started, and the stream
        // took it out after that.
        if (next.querySelector("[data-phem-keep]")) stale.push(key.slice(0, key.indexOf(".")))
        else target.children = [...next.childNodes]

        next.replaceChildren(...copies)
      }

      target.busy = next.getAttribute("aria-busy")
      next.setAttribute("aria-busy", "true")
    }

    return stale
  }

  // After the morph: an element that it added has the text already.
  afterMorph() {
    for (const [key, target] of this.#targets) target.el = find(this.#root, key) ?? target.el
  }

  #start(key, name) {
    const el = find(this.#root, key)
    if (!el) {
      if (!this.#unknown.has(key)) console.warn(`[phem] the chunks for "${name}" have no phem:stream="${name}" element in their component`)
      this.#unknown.add(key)

      return null
    }

    const target = { el, children: null, owners: [], busy: el.getAttribute("aria-busy"), holders: new Set() }
    el.setAttribute("aria-busy", "true")
    this.#targets.set(key, target)

    return target
  }

  // Another element of the page can have the key now (a push that replaces HTML): it gets the text.
  // An element that left the page keeps its text, for the morph that shows it again.
  #follow(key, target) {
    const el = find(this.#root, key)
    if (!el || el === target.el) return

    const nodes = this.#nodes(target)
    if (target.children) {
      target.children = [...el.childNodes]
      el.replaceChildren(...nodes)
    } else {
      el.append(...nodes)
    }

    target.busy = el.getAttribute("aria-busy")
    el.setAttribute("aria-busy", "true")
    target.el = el
  }

  // The nodes of the text, in the order of their owners.
  #nodes({ el, owners }) {
    const nodes = [...el.childNodes]

    return nodes.slice(nodes.length - owners.length)
  }

  // Whether the text ends with this job. When it does not, only the nodes of the job go away.
  #isLast(target, job) {
    if (!target.holders.delete(job)) return false
    if (!target.holders.size) return true

    this.#nodes(target).forEach((node, i) => target.owners[i] === job && node.remove())
    target.owners = target.owners.filter((owner) => owner !== job)

    return false
  }

  #restore(key, target) {
    if (target.children) target.el.replaceChildren(...target.children)
    else for (const node of this.#nodes(target)) node.remove()

    this.#end(key, target)
  }

  #end(key, { el, busy }) {
    if (busy === null) el.removeAttribute("aria-busy")
    else el.setAttribute("aria-busy", busy)

    this.#targets.delete(key)
  }
}

// The `phem:stream="<target>"` element of a component, by its key `<fiber id>.<target>`. The
// attribute has the fiber id, because the element can be in the HTML of another component, that got
// it as children.
function find(root, key) {
  return root.querySelector(`[${STREAM_ATTRIBUTE}="${CSS.escape(key)}"]`)
}

function chunkNodes({ text = "", html }) {
  if (html === undefined) return [document.createTextNode(text)]

  const template = document.createElement("template")
  template.innerHTML = html

  return [...template.content.childNodes]
}
