// The URL of a page: its hash, and the query of its #[Url] properties.

// A URL with no fragment: the key of the events of a page in the offline queue.
export function withoutHash(href) {
  const url = new URL(href, window.location.href)
  url.hash = ""
  return url.href
}

// Whether a link URL changes only the hash of the page.
function isHashOfPage(href) {
  const link = String(href ?? "")
  if (!link.includes("#")) return false

  const url = new URL(link, window.location.href)
  const page = window.location

  return url.origin === page.origin && url.pathname === page.pathname && url.search === page.search
}

// Follows a Turbo link (`turbo:click`) that changes only the hash (`href="#"`, `href="#notes"`): it
// starts no visit. Turbo 8 loads the page again for it, and the focus goes to <body>. The browser
// does its native jump. With `data-turbo-action="replace"`, the jump replaces the history entry.
export function followHash(event) {
  const url = event.detail?.url
  if (!isHashOfPage(url)) return

  event.preventDefault()
  if (event.target.closest?.("[data-turbo-action]")?.getAttribute("data-turbo-action") !== "replace") return

  event.detail.originalEvent?.preventDefault()
  window.location.replace(url)
}

// Writes the query of the #[Url] properties (`values`, name => value) into `url`. A key keeps its
// place, a new key goes at the end, and the other keys do not change. Returns the names of the
// values that changed, or null when the query is the same.
export function writeQuery(url, values) {
  const keys = Object.keys(values)
  if (!keys.length) return null

  const out = []
  const before = {}

  for (const pair of url.search.slice(1).split("&")) {
    if (!pair) continue

    const name = queryName(pair)
    if (name === null || !keys.includes(name)) {
      out.push(pair)
      continue
    }

    if (!(name in before)) out.push(...queryPairs(name, values[name]))
    ;(before[name] ??= []).push(pair)
  }

  for (const name of keys) if (!(name in before)) out.push(...queryPairs(name, values[name]))

  const search = out.length ? `?${out.join("&")}` : ""
  if (search === url.search) return null

  url.search = search

  return keys.filter((name) => (before[name] ?? []).join("&") !== queryPairs(name, values[name]).join("&"))
}

// The name of a query pair ("tags%5B%5D=a" is "tags"), or null when it is not valid.
function queryName(pair) {
  try {
    const name = decodeURIComponent(pair.split("=")[0].replace(/\+/g, " "))
    const bracket = name.indexOf("[")
    return bracket > 0 ? name.slice(0, bracket) : name
  } catch {
    return null
  }
}

// The query pairs of a value: none for null, `key[]=v` for each item of a list, and `key[k]=v`
// for each key of an object (an array with keys on the server).
function queryPairs(name, value) {
  return nestedPairs(encodeURIComponent(name), value)
}

function nestedPairs(key, value) {
  if (value === null || value === undefined) return []
  if (Array.isArray(value)) return value.map((v) => `${key}[]=${encodeURIComponent(v)}`)
  if (typeof value === "object") return Object.entries(value).flatMap(([k, v]) => nestedPairs(`${key}[${encodeURIComponent(k)}]`, v))
  return [`${key}=${encodeURIComponent(value)}`]
}
