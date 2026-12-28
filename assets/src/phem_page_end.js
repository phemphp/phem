// The end of a streamed page (see Phem\Http\PageStream).

import { syncHead } from "./phem_head.js"
import { activateScripts } from "./phem_scripts.js"

// Puts in the page what its stream left at the end: the `<Suspense>` boundaries that the
// scripts of the stream did not put in the page (a CSP that blocks the scripts), and the state of
// the page, in the attributes of the root element. False when the stream failed: the page has no
// state.
export function finishStream(root) {
  for (const template of document.querySelectorAll("template[data-phem-for]")) {
    const target = root.querySelector(`[data-phem-c="${template.getAttribute("data-phem-for")}"]`)
    if (target) {
      activateScripts(template.content)
      target.replaceWith(template.content)
    }

    if (template.nextElementSibling?.localName === "script") template.nextElementSibling.remove()
    template.remove()
  }

  // The <Head> tags of the boundaries (see phem_head.js).
  syncHead()

  const state = document.querySelector("template[data-phem-root-state]")
  const failed = !state || state.hasAttribute("data-phem-stream-error")
  if (state && !failed) {
    for (const { name, value } of state.attributes) if (name !== "data-phem-root-state") root.setAttribute(name, value)
  }

  state?.remove()
  root.removeAttribute("data-phem-streaming")

  return !failed
}
