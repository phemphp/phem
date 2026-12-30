// The URL with no fragment: the key of a page. A URL that is not valid stays as it is.
export function withoutHash(href) {
  try {
    const url = new URL(href, window.location.href)
    url.hash = ""

    return url.href
  } catch {
    return href
  }
}
