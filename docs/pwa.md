# Make your app a Progressive Web App

This guide shows you how to make your app a Progressive Web App (PWA). The browser can then install the app on the device of the user, and show a page when the network fails. Phem gives the web app manifest, the service worker and the head tags. It needs no other PHP package.

The PWA is off by default. Turn it on with `phem.pwa`.

## Turn on the PWA

Give the name of the app and its icons:

```yaml
# config/packages/phem.yaml
phem:
    pwa:
        name: 'Acme Notes'
        short_name: 'Notes'
        theme_color: '#4f46e5'
        background_color: '#ffffff'
        icons:
            - { src: 'images/icon-192.png', sizes: '192x192' }
            - { src: 'images/icon-512.png', sizes: '512x512' }
            - { src: 'images/icon-maskable.png', sizes: '512x512', purpose: maskable }
        offline_page: '/offline'
```

Phem adds two routes, so you import no routes file:

- `GET /manifest.webmanifest`: the web app manifest, made from the options.
- `GET /sw.js`: the service worker.

The two routes come before the routes of your app, so a catch-all page (`/{slug}`) does not hide them.

Then put `pwa_head()` in the `<head>` of your document:

```php
<html lang="en">
    <head>
        <meta charset="utf-8" />
        <Head><title>My app</title></Head>
        {{ head() }}
        {{ theme_script() }}
        {{ pwa_head() }}
        {{ importmap('app') }}
    </head>
    <body>
        <Root>{{ children }}</Root>
    </body>
</html>
```

`pwa_head()` renders these tags:

```html
<link rel="manifest" href="/manifest.webmanifest" crossorigin="use-credentials">
<meta name="theme-color" content="#4f46e5">
<link rel="apple-touch-icon" href="/assets/images/icon-192-3f2a1c.png">
<script>(()=>{ … })()</script>
```

The script registers the service worker. When your Content Security Policy blocks inline scripts, give the nonce of the response: `{{ pwa_head(nonce: csp_nonce('script')) }}` (NelmioSecurityBundle). With `phem.pwa` off, `pwa_head()` renders nothing, so the document can keep it.

The manifest of the configuration above is:

```json
{"name":"Acme Notes","short_name":"Notes","start_url":"/","scope":"/","display":"standalone",
 "theme_color":"#4f46e5","background_color":"#ffffff",
 "icons":[{"src":"/assets/images/icon-192-3f2a1c.png","sizes":"192x192","type":"image/png"}, …]}
```

### Give the icons

An icon `src` that is not a URL or an absolute path is a logical path of AssetMapper (`images/icon-192.png` in `assets/`). Phem gives it its versioned URL. A path that starts with `/` and a URL stay as they are. Phem gets the `type` from the extension of the file.

To install the app, browsers need an icon of 192x192 and an icon of 512x512. A `maskable` icon fills the round and square shapes of Android. iOS uses the first icon that is not an SVG and has the `any` purpose.

### Know the requirements of the browser

- The page must be on HTTPS. `localhost` is the only exception.
- The manifest needs a `name` and the two icon sizes.
- The service worker must be at the root of its scope. Keep `/sw.js`. A worker at `/app/sw.js` controls only the pages under `/app/`.

### Open the PWA paths to all users

The browser gets the manifest and the service worker with the cookies of the user (`crossorigin="use-credentials"` on the manifest link), so an app behind a login works. But some requests have no cookies: the icons, and the offline page when the user logged out. When your firewall protects all the app, open these paths:

```yaml
# config/packages/security.yaml
security:
    access_control:
        - { path: ^/(manifest\.webmanifest|sw\.js|offline)$, roles: PUBLIC_ACCESS }
        - { path: ^/assets/, roles: PUBLIC_ACCESS }
        - { path: ^/, roles: ROLE_USER }
```

## Show a page when the network fails

Write a normal page for `offline_page`:

```php
#[Page('/offline')]
function OfflinePage(): Node
{
    return (
        <Document>
            <Head><title>Offline</title></Head>
            <h1>You are offline</h1>
            <p>Connect to the network to load this page.</p>
        </Document>
    );
}
```

The service worker gets the offline page when it installs. When the network fails on a page load, the service worker shows the offline page. With no `offline_page`, the browser shows its own error page.

The worker gets the offline page again one time after each start, so a deploy that changes the page gets to the cache. Make sure that the offline page loads with no login. If it does not load, the worker does not install. When a path redirects (`/` to `/en/`), the worker keeps the page at the end of the redirect.

## Keep a copy of each page

Turn on `cache.pages` to keep a copy of each page that loads. When the network fails, the user gets the last copy of the page, and the offline page for a page with no copy:

```yaml
phem:
    pwa:
        name: 'Acme Notes'
        offline_page: '/offline'
        cache:
            pages: true
            max_pages: 50
            precache: ['/']
```

The service worker gets each page from the network first. It keeps the copies of the full page loads and of the Turbo visits. It keeps at most `max_pages` copies, and the oldest copy goes first. The paths in `precache` go in the cache when the worker installs.

The worker does not keep these responses:

- a response that is not a `200`, or a redirect;
- a response that is not HTML;
- a response with `Cache-Control: no-store`;
- a page that used the session, for example the page of a logged-in user (Phem sends `X-Phem-Pwa-Cache: no`), unless the page has `#[Page(offline: true)]` (see [Keep private data out of the cache](#keep-private-data-out-of-the-cache)).

A page with a streamed `<Suspense>` sends `Cache-Control: no-store, private` (see [Know the limits of streaming](resilience.md#know-the-limits-of-streaming)), so the worker keeps no copy of the full page load. It keeps the copy of a Turbo visit, which does not stream. With no network, a page with no copy gets the offline page.

### Keep private data out of the cache

The copies stay in the browser. On a shared computer, the next user can see them with no network. Phem decides for each request. When the request used the session (a logged-in user, a flash message, a CSRF token), Phem sends `X-Phem-Pwa-Cache: no`, and the worker keeps no copy. When a page already has a copy, the worker removes the copy, so the offline page shows and not the copy of an earlier visit. A response with `Cache-Control: no-store` keeps the older copy: a streamed page sends `no-store` on a full load, and keeps the copy of its Turbo visit.

The rule is the same rule that makes Symfony send `Cache-Control: private`. A session cookie alone does not make a page private. The firewall loads the user from the session on each request, but Symfony counts it only when the page reads the user: `app.user`, `is_granted()`, `#[IsGranted]`, `#[CurrentUser]` or an `access_control` rule that is not `PUBLIC_ACCESS`. A page that reads no session data keeps its copy, also for a logged-in user. A layout that shows the name of the user makes all its pages private: give `offline: true` to a page that must work offline anyway.

```http
GET /account

HTTP/1.1 200 OK
Content-Type: text/html; charset=UTF-8
Cache-Control: max-age=0, must-revalidate, private
X-Phem-Pwa-Cache: no
```

Set `offline` on `#[Page]` to change this decision for a page:

```php
// Keep a copy, also when the request used the session.
#[Page('/notes', offline: true)]
#[IsGranted('ROLE_USER')]
function NotesPage(): Node
{
    return <Document><Head><title>Notes</title></Head><h1>Notes</h1></Document>;
}

// Never keep a copy, also with no session (for example, a token in the URL).
#[Page('/inbox/{token}', offline: false)]
function InboxPage(string $token): Node
{
    return <Document><Head><title>Inbox</title></Head><h1>Inbox</h1></Document>;
}
```

With `offline: true`, the copy of the page stays in the browser until the logout clears it (see below). A `#[Route]` controller or a route file sets the same value in its defaults: `defaults: { _phem_offline: true }`. A string such as `"true"` or `"0"` (from an XML route file) is read as a boolean. Another value is an error when the routes load, with the name of the route. A page with no path gets its routes from the route files, so it cannot set `offline`: set `_phem_offline` in its route file.

Protect the private pages:

- Send `Cache-Control: no-store` with a private page. The worker never keeps it, also with `offline: true`.
- Send `Clear-Site-Data: "cache", "storage"` with the response of the logout. `"storage"` removes the caches of the service worker, and `"cache"` removes the HTTP cache of the browser. This is necessary for the pages with `offline: true` and for the precache.
- The `offline_page` and the `precache` paths go in the cache when the worker installs and after each start, with the cookies of the user. A `precache` page with `X-Phem-Pwa-Cache: no` stays out of the cache, and its older copy goes. The offline page is always kept, so it must show no private data.

```php
#[Route('/logout-done')]
public function loggedOut(): Response
{
    return new RedirectResponse('/', headers: ['Clear-Site-Data' => '"cache", "storage"']);
}
```

`"storage"` also removes the service worker, the `localStorage` and the `sessionStorage` of the app. The next page installs the worker again.

### Know what works offline

A copy of a page shows its content, but its events cannot go to the server. The events of the [offline queue](failed-events.md#keep-the-events-of-an-offline-page-after-a-reload) wait for the network, as with no worker. The service worker sends these requests to the network with no change:

- the events of Phem (`X-Phem-Event`) and the uploads (`X-Phem-Upload`);
- all the requests that are not `GET`;
- the Mercure stream (`text/event-stream`);
- the requests to another origin, and the requests outside the scope.

So the retries and the offline queue of the phem controller work as with no service worker.

## Keep the assets in the cache

With `cache.assets` (on by default), the service worker keeps the files under `cache.assets_prefix` (`/assets/`). It gets them from the cache first. The URLs of AssetMapper change with the content of the file, so a file in the cache never gets old. The worker keeps at most 500 files. When it has more, it removes the files that no page loaded for the longest time. Set `assets_prefix` to the `framework.asset_mapper.public_prefix` of your app. Turn off `cache.assets` when your assets come from a CDN, or have URLs with no version.

## Add an install button

Enable the `install` controller in `assets/controllers.json`:

```json
"@phem/phem": {
    "install": { "enabled": true, "fetch": "lazy" }
}
```

Add a button with `phem-install`:

```html
<button data-controller="phem-install" data-action="phem-install#prompt" hidden>Install the app</button>
```

The button stays hidden until the browser can install the app. A click shows the install dialog of the browser. The button is hidden again after the dialog, and when the app is installed. The button dispatches `phem-install:choice` with the `outcome` of the dialog: `accepted` or `dismissed`.

Only Chromium browsers (Chrome, Edge, Samsung Internet) give the install dialog to a page. In Safari, the user installs the app with **Share > Add to Home Screen**, and the button stays hidden.

## Track the PWA from JavaScript

The script of `pwa_head()` dispatches these events on `document`:

| Event | When | `detail` |
| --- | --- | --- |
| `phem:installable` | The browser can install the app | `prompt`: the `beforeinstallprompt` event |
| `phem:installed` | The user installed the app | |
| `phem:pwa-updated` | A new version of the service worker controls the page | |

The script also keeps the last `beforeinstallprompt` event in `window.phemInstallPrompt`.

A new version of the service worker takes control at once. It has a new version when you change the options of `phem.pwa` or update Phem. Ask the user to load the page again:

```js
document.addEventListener('phem:pwa-updated', () => {
    if (confirm('A new version is available. Reload?')) location.reload()
})
```

## The options

| Option | Default | What it does |
| --- | --- | --- |
| `pwa.enabled` | `false` | Turns on the PWA |
| `pwa.name` | `null` | The name of the app. It is required |
| `pwa.short_name` | `null` | The name under the icon, when `name` is too long |
| `pwa.description` | `null` | What the app does |
| `pwa.lang` | `null` | The language of the name and of the description |
| `pwa.start_url` | `/` | The URL that the installed app opens first |
| `pwa.scope` | `/` | The URLs of the app, and the scope of the service worker |
| `pwa.display` | `standalone` | `fullscreen`, `standalone`, `minimal-ui` or `browser` |
| `pwa.theme_color` | `null` | The color of the title bar. `pwa_head()` renders it as `<meta name="theme-color">` |
| `pwa.background_color` | `null` | The color of the splash screen |
| `pwa.icons` | `[]` | The icons: `src`, `sizes` (`any`), `type` (from the extension) and `purpose` |
| `pwa.offline_page` | `null` | The path of the page to show when the network fails |
| `pwa.manifest_path` | `/manifest.webmanifest` | The path of the web app manifest |
| `pwa.service_worker_path` | `/sw.js` | The path of the service worker |
| `pwa.cache.pages` | `false` | Keeps a copy of each page (network first), except the pages that used the session |
| `pwa.cache.max_pages` | `50` | The maximum number of pages in the cache |
| `pwa.cache.assets` | `true` | Keeps the files under `assets_prefix` (cache first) |
| `pwa.cache.assets_prefix` | `/assets/` | The path of the versioned assets |
| `pwa.cache.precache` | `[]` | More paths to keep when the worker installs |

All the paths must start with `/`.
