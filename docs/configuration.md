# Configuration Reference

The [Flex recipe](installation.md) works with Phem's defaults. To override a setting, add it under `phem` in `config/packages/phem.yaml`. This example lets state stay valid for two hours and raises the upload limit to 16 MiB.

```yaml
# config/packages/phem.yaml
phem:
    state_max_age: 7200
    max_upload_size: 16777216
```

## The Full Tree

Use this list to look up defaults. Your own file only needs the options you want to change.

```yaml
# config/packages/phem.yaml
phem:
    build_dir: '%kernel.project_dir%/var/phem'
    secret: '%kernel.secret%'
    state_max_age: 3600
    state_bind_session: true
    state_cache: true
    state_cache_min_size: 4096
    max_event_size: 1048576
    max_upload_size: 8388608
    upload_chunk_size: 2097152
    upload_dir: '%kernel.project_dir%/var/phem_uploads'
    upload_dir_max_size: 1073741824
    upload_dir_max_files: 1000
    upload_rate_limiter: null
    suspense_stream: true
    private_pages_no_store: true
    early_hints: true
    hot_reload: true
    slow_handler_threshold: 500
    show_exceptions: null
    class_merger:
        tailwind:
            enabled: true
            prefix: null
            cache: null
            css: null
            theme: {}
        service: null
    images:
        url: null
        urls: null
        widths: [640, 750, 828, 1080, 1200, 1920, 2048, 3840]
        quality: 75
    toast:
        flashes: {}
    cache:
        purger: phem.cache.souin_purger
        tags_header: Surrogate-Key
        tags_separator: ', '
        souin:
            url: 'http://localhost:2019/souin-api/souin'
    mercure:
        hub_url: '/.well-known/mercure'
        subscriber_key: null
        issuer: phem
        cookie_name: '__Secure-mercure_access_token'
        publisher_key: null
        publish_url: null
    pwa:
        enabled: false
        name: null
        short_name: null
        description: null
        lang: null
        start_url: '/'
        scope: '/'
        display: standalone
        theme_color: null
        background_color: null
        icons: []
        offline_page: null
        manifest_path: '/manifest.webmanifest'
        service_worker_path: '/sw.js'
        cache:
            pages: false
            max_pages: 50
            assets: true
            assets_prefix: '/assets/'
            precache: []
```

## Build and State

| Option | Default | What it does |
|---|---|---|
| `build_dir` | `%kernel.project_dir%/var/phem` | Where Phem reads compiled files. Match this path to [`phemc build --out`](compiler.md#build-directory-configuration). |
| `secret` | `%kernel.secret%` | The key that signs state, Mercure topics, broadcast keys and feed items. See [Build for production](deployment.md#build-for-production) |
| `state_max_age` | `3600` | How long a signature stays valid, in seconds. Use `0` for no expiry. [Expired state triggers a reload](failed-events.md#the-page-reloads-after-an-event). |
| `state_bind_session` | `true` | Binds signed state to an existing session. See [when session binding applies](security.md#keep-security-decisions-out-of-the-state). |
| `state_cache` | `true` | Caches large states in `cache.phem.state` so the browser can send [only the signature](failed-events.md#an-event-makes-two-requests). |
| `state_cache_min_size` | `4096` | Minimum size in bytes for caching state. Set `0` to cache every state when caching is enabled. |

## Events and Rendering

| Option | Default | What it does |
|---|---|---|
| `max_event_size` | `1048576` | The maximum event body size in bytes, page state included. `0` means no limit. A larger event gets a `413`. See [An event fails with a 413](failed-events.md#an-event-fails-with-a-413) |
| `max_upload_size` | `8388608` | The maximum total size in bytes of one event's files. `0` means no limit. Files sent with `data-phem-upload` count too. See [Accept file uploads](forms.md#accept-file-uploads) |
| `upload_chunk_size` | `2097152` | The chunk size in bytes for files with `data-phem-upload="chunked"`. Keep it below PHP's `post_max_size`. See [Upload a large file in chunks](forms.md#upload-a-large-file-in-chunks) |
| `upload_dir` | `'%kernel.project_dir%/var/phem_uploads'` | Where chunked uploads wait for their event. Every server of the app must share it |
| `upload_dir_max_size` | `1073741824` | The maximum total size in bytes of the chunked uploads in `upload_dir`. Uploads in progress count the bytes they've written so far, and each one counts as at least one chunk. `0` means no limit. A new upload or a chunk that would go over the limit gets a `507` |
| `upload_dir_max_files` | `1000` | The maximum number of chunked uploads in `upload_dir`. `0` means no limit. A new upload over the limit gets a `507`. An upload that receives no chunk is removed after 15 minutes |
| `upload_rate_limiter` | `null` | The name of a `framework.rate_limiter` limiter that counts the chunked uploads each client IP starts. A start over the limit gets a `429`. See [Upload a large file in chunks](forms.md#upload-a-large-file-in-chunks) |
| `suspense_stream` | `true` | Streams non-lazy `<Suspense>` boundaries in the page response. With `false`, the browser loads them with an event after the page. See [Load slow content after the page](resilience.md#load-slow-content-after-the-page) |
| `private_pages_no_store` | `true` | Adds `no-store` to the `Cache-Control` of a page that used the session, so the Back button doesn't show the browser's copy after a logout. See [Clear the History at Logout](security.md#clear-the-history-at-logout) |
| `early_hints` | `true` | Sends the `preload`, `modulepreload` and `preconnect` links of a page's `<Head>` tags in a `Link` header, and in a `103 Early Hints` before the next renders of its route (FrankenPHP, over HTTP/2 and HTTP/3, with `framework.trusted_hosts`). See [Preload resources](pages.md#preload-resources) |
| `hot_reload` | `true` | In debug mode, updates the open pages with their state after each build of `phemc watch`. Always off without the kernel's debug mode. See [Hot Reload](hot-reload.md) |
| `slow_handler_threshold` | `500` | In debug mode, the milliseconds a handler without `#[Async]` can take before Phem warns that it holds the page's other events. `0` turns the warning off. See [Find Slow Handlers](debugging.md#find-slow-handlers) |
| `show_exceptions` | `null` | Shows Symfony's exception page for HTTP errors instead of your app's `#[ErrorPage]`. `null` follows the kernel's debug mode. See [Preview an error page in debug mode](error-pages.md#preview-an-error-page-in-debug-mode) |

## Class Merger

```yaml
phem:
    class_merger:
        tailwind:
            prefix: tw
```

The `class_merger` options control how `classes()` merges a caller's classes. The default is the Tailwind CSS v4 merger. See [Merge Tailwind classes](styling.md#merge-tailwind-classes).

| Option | Default | What it does |
|---|---|---|
| `class_merger.tailwind` | `true` | The Tailwind CSS v4 merger. `false` switches to a merger that only removes duplicates |
| `class_merger.tailwind.prefix` | `null` | The Tailwind class prefix, without the colon (`tw`) |
| `class_merger.tailwind.cache` | `null` | The id of a PSR-16 cache service for merged classes |
| `class_merger.tailwind.css` | `null` | Your Tailwind entry CSS. Phem reads the custom names in its `@theme` blocks when the container builds, so the file must exist. `null` reads the Base UI components' theme (phem's `assets/ui/theme.css`) |
| `class_merger.tailwind.theme` | `{}` | Custom theme names by theme key (`text: [caption, price-lg]`). They replace the names Phem reads from the `css` file |
| `class_merger.service` | `null` | The id of your own `Phem\Dom\ClassMerger` service, replacing the Tailwind merger. Don't combine it with `tailwind` options |

The valid `theme` keys are `animate`, `aspect`, `blur`, `breakpoint`, `color`, `container`, `drop-shadow`, `ease`, `font`, `font-weight`, `inset-shadow`, `leading`, `perspective`, `radius`, `shadow`, `spacing`, `text`, `text-shadow` and `tracking`. Any other key fails the container build.

## Images

```yaml
phem:
    images:
        url: '/cdn-cgi/image/width={width},quality={quality},format=auto{src}'
```

The `srcset` of an [`<Image>`](images.md) needs something that resizes images: a URL template of a CDN or an image server, or your own `Phem\Image\ImageUrls` service. Without one, an `<Image>` gets its file's URL and no `srcset`.

| Option | Default | What it does |
|---|---|---|
| `images.url` | `null` | A URL template with `{src}` (the public URL of the asset), `{width}` and `{quality}`. It resizes only the images whose `src` starts with a single `/` |
| `images.urls` | `null` | The id of your own `Phem\Image\ImageUrls` service. Don't combine it with `url` |
| `images.widths` | `[640, 750, 828, 1080, 1200, 1920, 2048, 3840]` | The screen widths, in pixels: the `srcset` of a `full-width` image, and of a `constrained` image on a smaller screen |
| `images.quality` | `75` | The quality of the copies, from 1 to 100, when an `<Image>` gives none |

## Toasts

```yaml
phem:
    toast:
        flashes:
            notice: info
            danger: error
```

A Phem page shows the flashes of the `info`, `success`, `warning` and `error` types as toasts, whoever added them (see [Show a Toast After a Redirect](controllers.md#show-a-toast-after-a-redirect)). Use `toast.flashes` when your app uses other names for them.

| Option | Default | What it does |
|---|---|---|
| `toast.flashes` | `{}` | More flash types to show as toasts: the flash type, and the type of its toasts (`info`, `success`, `warning` or `error`). Phem leaves flashes of any other type for Twig |

## Cache

```yaml
phem:
    cache:
        tags_header: Cache-Tag
        purger: null
```

The `cache` options configure the shared HTTP cache for pages with `#[Cache]`. See [Cache pages in an HTTP cache](caching.md).

| Option | Default | What it does |
|---|---|---|
| `cache.purger` | `phem.cache.souin_purger` | The id of the `Phem\Cache\CachePurger` service that purges cache tags after a Doctrine flush. The default purges FrankenPHP's Souin cache and needs `symfony/http-client`. `null` turns purging off |
| `cache.tags_header` | `Surrogate-Key` | The response header that carries a page's cache tags. Souin and Fastly read `Surrogate-Key`, Cloudflare reads `Cache-Tag`. The Souin purger needs `Surrogate-Key` |
| `cache.tags_separator` | `', '` | The separator between tags in the header: `', '` or `','` for Souin and Cloudflare, `' '` for Fastly and Varnish's `xkey` module (not with the Souin purger) |
| `cache.souin.url` | `http://localhost:2019/souin-api/souin` | The URL of the Souin API's `souin` endpoint. Caddy serves it on its admin endpoint, not on your site. See [Set up Souin in FrankenPHP](caching.md#set-up-souin-in-frankenphp) |

## Mercure

```yaml
phem:
    mercure:
        subscriber_key: '%env(MERCURE_SUBSCRIBER_JWT_KEY)%'
```

The `mercure` options configure the hub that delivers updates for pages with `#[Broadcast]`. See [Push updates to other browsers](real-time.md#set-up-the-mercure-hub-in-frankenphp).

| Option | Default | What it does |
|---|---|---|
| `mercure.hub_url` | `/.well-known/mercure` | The hub's URL as the browser connects to it, and the access token's audience. Use an absolute URL for a hub on another host |
| `mercure.subscriber_key` | `null` | The hub's subscriber key. With a key, updates are private. With `null`, they're public, and the hub needs the `anonymous` directive |
| `mercure.issuer` | `phem` | The name of the hub's `issuer` block in the Caddyfile (`issuer phem { … }`). The two names must match |
| `mercure.cookie_name` | `__Secure-mercure_access_token` | The access token cookie. It must match the hub's `cookie_name` |
| `mercure.publisher_key` | `null` | The hub's publisher key. With a key, a process outside a FrankenPHP request (PHP-FPM, `symfony serve`, a command, a Messenger worker) publishes through the hub's HTTP API. It needs `publish_url` and `symfony/http-client` |
| `mercure.publish_url` | `null` | The hub's URL as the server reaches it, like `http://mercure/.well-known/mercure`. See [Use a standalone Mercure hub](real-time.md#use-a-standalone-mercure-hub) |

## PWA

```yaml
phem:
    pwa:
        enabled: true
        name: 'Acme Tasks'
```

The `pwa` options turn your app into a Progressive Web App: a web app manifest, a service worker and the tags printed by `pwa_head()`. They're off by default. See [Make your app a Progressive Web App](pwa.md).

| Option | Default | What it does |
|---|---|---|
| `pwa.enabled` | `false` | Turns the PWA on. Phem adds routes for the manifest and the service worker |
| `pwa.name` | `null` | The app's name. Required when the PWA is on |
| `pwa.short_name` | `null` | The name under the installed app's icon |
| `pwa.description` | `null` | What the app does |
| `pwa.lang` | `null` | The language of the name and description |
| `pwa.start_url` | `/` | The URL the installed app opens first |
| `pwa.scope` | `/` | The URLs that belong to the app, and the service worker's scope |
| `pwa.display` | `standalone` | `fullscreen`, `standalone`, `minimal-ui` or `browser` |
| `pwa.theme_color` | `null` | The title bar color, and the `<meta name="theme-color">` printed by `pwa_head()` |
| `pwa.background_color` | `null` | The splash screen color |
| `pwa.icons` | `[]` | The icons: `src` (an asset, an absolute path or a URL), `sizes` (`any`), `type` (from the extension) and `purpose`. See [Give the icons](pwa.md#give-the-icons) |
| `pwa.offline_page` | `null` | The path of the page the service worker shows when the network fails. See [Show a page when the network fails](pwa.md#show-a-page-when-the-network-fails) |
| `pwa.manifest_path` | `/manifest.webmanifest` | The web app manifest's path |
| `pwa.service_worker_path` | `/sw.js` | The service worker's path. Keep it at the root of the scope |
| `pwa.cache.pages` | `false` | Keeps a copy of each page (network first). See [Keep a copy of each page](pwa.md#keep-a-copy-of-each-page) |
| `pwa.cache.max_pages` | `50` | The maximum number of cached pages. The oldest goes first |
| `pwa.cache.assets` | `true` | Caches the files under `assets_prefix` (cache first). See [Keep the assets in the cache](pwa.md#keep-the-assets-in-the-cache) |
| `pwa.cache.assets_prefix` | `/assets/` | The path of the versioned assets (`framework.asset_mapper.public_prefix`) |
| `pwa.cache.precache` | `[]` | Extra paths the service worker caches when it installs |

Every path must start with `/`, or the container build fails.
