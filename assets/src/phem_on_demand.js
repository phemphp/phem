// The parts of the `phem` controller that few pages use. Each one is a file of its own, so a page
// that does not use it does not load it.
//
// A page loads a part when its markup shows that it needs it (see loadParts()), before the user
// needs it. What uses a part also waits for it here: the user can be faster than the network, and
// not all the uses show in the markup (the files of a drop).
//
// `import()` keeps a module that loaded, so each function loads its file one time.

// The page of a `phem:modal` link in a modal (see phem_modal_links.js).
export const loadModalRoute = () => import("./phem_modal_route.js")

// The files that go up before their event, and the progress of the files of an event.
export const loadUpload = () => import("./phem_upload.js")

// The text of the #[Streamed] handlers in the page.
export const loadStreamTargets = () => import("./phem_stream_targets.js")

// The events that wait for the connection, in the storage of the browser. The value of the root
// loads it, not the markup.
export const loadOfflineQueue = () => import("./phem_offline_queue.js")

// The markup that needs each part. A part leaves the list when it starts to load.
const parts = new Map([
  ["a[data-phem-modal]", loadModalRoute],
  ['input[type="file"], [data-phem-upload]', loadUpload],
  ["[data-phem-stream]", loadStreamTargets],
])

// Loads the parts that the markup of the page needs.
export function loadParts() {
  for (const [selector, load] of parts) {
    if (!document.querySelector(selector)) continue

    parts.delete(selector)
    // What uses the part loads it again, and handles its error.
    load().catch(() => {})
  }
}
