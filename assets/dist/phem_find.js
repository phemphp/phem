// Finds the elements of a root of Phem. A page can have two roots with the same ids: a page in a
// modal route and the page under it (see phem_modal_route.js), so a lookup by id stays in its root.
//
//     elementById(root, "c1-comments")
//     rootOf(el)

// A root element: the element of a `phem` controller.
export const ROOT = '[data-controller~="phem"]'

// The root around an element (or the element itself), or null.
export function rootOf(el) {
  return el?.closest?.(ROOT) ?? null
}

// The element with this id in `root` (the root itself or an element in it), or null. The id is
// compared as it is: no CSS selector, so any character works.
export function elementById(root, id) {
  if (!id) return null

  const el = document.getElementById(id)
  if (el && (root === document || root.contains(el))) return el
  if (root === document) return null

  // Another element of the page has the same id first: the other root.
  for (const candidate of root.querySelectorAll("[id]")) if (candidate.id === id) return candidate

  return null
}
