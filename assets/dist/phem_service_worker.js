// The service worker of `phem.pwa`. It is a classic script (no `import`): Phem serves it at
// `phem.pwa.service_worker_path` (see Phem\Pwa\ServiceWorkerScript), after a line with the
// options of the configuration:
//
//     const PHEM_PWA = {"version":"…","scope":"/","offlinePage":"/offline","precache":["/offline"],
//       "cachePages":false,"maxPages":50,"cacheAssets":true,"assetsPrefix":"/assets/","exclude":["/manifest.webmanifest","/sw.js"]}
//
// It handles only the GET requests of the origin:
//
// - a page (a navigation, or a Turbo visit that accepts `text/html`): network first. With
//   `cachePages`, it keeps a copy of each page, at most `maxPages`. When the network fails, it
//   gives the copy of the page, then the offline page. With neither, the request fails as with no
//   service worker;
// - a file under `assetsPrefix` (the versioned URLs of AssetMapper): cache first.
//
// The events of phem (`X-Phem-Event`, `X-Phem-Upload`, all POST), the Mercure stream and the
// other requests go to the network as with no service worker, so phem_controller.js still sees
// the network errors: its retries and its offline queue do not change.
"use strict"

const PRECACHE = `phem-pwa-precache-${PHEM_PWA.version}`
const PAGES = "phem-pwa-pages"
const ASSETS = "phem-pwa-assets"
const PREFIX = "phem-pwa-"
// The cache of the assets keeps the files of several deploys: the pages in the cache use them.
// A file that a page loads again becomes the newest entry, so the trim removes the files that no
// page used for the longest time.
const MAX_ASSETS = 500

// The worker gets the precache again one time after each start, so a deploy that changes the
// offline page with no change of the configuration gets to the cache.
let refreshed = false

self.addEventListener("install", (event) => {
  refreshed = true
  event.waitUntil(precache().then(() => self.skipWaiting()))
})

self.addEventListener("activate", (event) => {
  event.waitUntil(cleanUp().then(() => self.clients.claim()))
})

self.addEventListener("fetch", (event) => {
  const kind = kindOf(event.request)

  if (kind === "page") event.respondWith(networkFirst(event))
  else if (kind === "asset") event.respondWith(cacheFirst(event))
})

function kindOf(request) {
  if (request.method !== "GET") return null

  const url = new URL(request.url)
  const headers = request.headers
  if (url.origin !== self.location.origin || PHEM_PWA.exclude.includes(url.pathname)) return null
  if (headers.has("X-Phem-Event") || headers.has("X-Phem-Upload") || headers.has("Range")) return null

  const accept = headers.get("Accept") ?? ""
  if (accept.includes("text/event-stream")) return null

  if (request.mode === "navigate" || accept.includes("text/html")) {
    return url.pathname.startsWith(PHEM_PWA.scope) ? "page" : null
  }

  return PHEM_PWA.cacheAssets && url.pathname.startsWith(PHEM_PWA.assetsPrefix) ? "asset" : null
}

// Gets all the pages of the precache, then keeps them: one page that fails keeps none (as
// cache.addAll()). A redirected response cannot answer a navigation, so the worker keeps a copy
// with no redirect (`/` that redirects to `/en/`).
async function precache() {
  if (PHEM_PWA.precache.length === 0) return

  const responses = await Promise.all(
    PHEM_PWA.precache.map(async (path) => {
      const response = await fetch(path, { cache: "no-cache" })
      if (!response.ok) throw new TypeError(`The service worker cannot get "${path}": ${response.status}.`)

      return [path, response.redirected ? await unredirected(response) : response]
    }),
  )

  // A private page of the precache (the user is logged in when the worker starts) stays out of
  // the cache, and its older copy goes. The offline page is always kept: it must show no private
  // data.
  const cache = await caches.open(PRECACHE)
  await Promise.all(
    responses.map(([path, response]) =>
      isPrivate(response) && path !== PHEM_PWA.offlinePage ? cache.delete(path) : cache.put(path, response),
    ),
  )
}

async function unredirected(response) {
  const { status, statusText, headers } = response

  return new Response(await response.blob(), { status, statusText, headers })
}

// Removes the precache of the other versions, and the caches that the configuration turned off.
async function cleanUp() {
  const off = new Set()
  if (!PHEM_PWA.cachePages) off.add(PAGES)
  if (!PHEM_PWA.cacheAssets) off.add(ASSETS)

  const names = await caches.keys()
  const old = names.filter((name) => name.startsWith(`${PREFIX}precache-`) && name !== PRECACHE)

  await Promise.all([...old, ...names.filter((name) => off.has(name))].map((name) => caches.delete(name)))
}

async function networkFirst(event) {
  const request = event.request

  try {
    const response = await fetch(request)

    if (PHEM_PWA.cachePages) {
      if (keeps(response)) event.waitUntil(keep(request.url, response.clone()))
      else if (isPrivate(response)) event.waitUntil(forget(PAGES, request.url))
    }

    if (!refreshed) {
      refreshed = true
      event.waitUntil(precache().catch(() => {}))
    }

    return response
  } catch (error) {
    const copy = (PHEM_PWA.cachePages ? await match(PAGES, request.url) : null) ?? (await match(PRECACHE, request.url))
    const offline = copy ?? (PHEM_PWA.offlinePage ? await match(PRECACHE, PHEM_PWA.offlinePage) : null)
    if (offline) return offline

    throw error
  }
}

async function cacheFirst(event) {
  const request = event.request
  const cache = await caches.open(ASSETS)

  const cached = await cache.match(request)
  if (cached) {
    event.waitUntil(newest(cache, request.url, cached.clone()))

    return cached
  }

  const response = await fetch(request)
  if (response.ok && response.type === "basic") {
    event.waitUntil(cache.put(request, response.clone()).then(() => trim(cache, MAX_ASSETS)))
  }

  return response
}

// A page to keep: a full HTML page that the server lets the browser store. A redirected
// response cannot answer a navigation.
function keeps(response) {
  if (!response.ok || response.redirected || response.type !== "basic" || isPrivate(response)) return false

  const type = response.headers.get("Content-Type") ?? ""
  const control = response.headers.get("Cache-Control") ?? ""

  return type.includes("text/html") && !/no-store/i.test(control)
}

// Phem sends X-Phem-Pwa-Cache: no for a page that used the session (a logged-in user), unless
// the page has #[Page(offline: true)]. The older copy of such a page goes too, so the offline
// page shows and not the copy of an anonymous visit. A page with no-store keeps its older copy:
// a streamed <Suspense> page sends no-store on a full load, and its Turbo visit keeps a copy.
function isPrivate(response) {
  return /^\s*no\s*$/i.test(response.headers.get("X-Phem-Pwa-Cache") ?? "")
}

async function forget(name, url) {
  const cache = await caches.open(name)
  await cache.delete(url)
}

// Keeps the copy of a page as the newest entry, and removes the oldest ones over maxPages.
async function keep(url, response) {
  const cache = await caches.open(PAGES)
  await newest(cache, url, response)
  await trim(cache, PHEM_PWA.maxPages)
}

// The keys of a cache are in the order of their put: the last put is the newest entry.
async function newest(cache, url, response) {
  await cache.delete(url)
  await cache.put(url, response)
}

async function trim(cache, max) {
  const keys = await cache.keys()

  await Promise.all(keys.slice(0, Math.max(0, keys.length - max)).map((key) => cache.delete(key)))
}

async function match(name, url) {
  const cache = await caches.open(name)

  return (await cache.match(url, { ignoreVary: true, ignoreSearch: false })) ?? null
}
