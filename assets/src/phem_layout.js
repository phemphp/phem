// Small helpers of the controllers that measure, place and size elements. The build puts them in
// phem_shared.js, which each page loads already (see HELPERS in build.js).

// The value between `min` and `max`. When `max` is less than `min`, it is `min`: a popup that is
// larger than the viewport starts at its start edge.
export function clamp(value, min, max) {
  return Math.max(min, Math.min(value, max))
}

// These write only a change: a write of the same value starts a new style computation, and each
// MutationObserver sees it.
export function setAttribute(el, name, value) {
  if (el.getAttribute(name) !== String(value)) el.setAttribute(name, value)
}

export function setStyle(el, name, value) {
  if (el.style.getPropertyValue(name) !== value) el.style.setProperty(name, value)
}
