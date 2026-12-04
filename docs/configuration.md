# Configuration reference

Phem works with no config file: the defaults match the layout of the Flex recipe (see [Install and configure Phem](installation.md)). This page lists all the options of the `phem` key, with their defaults. Put the options that you change in `config/packages/phem.yaml`.

## The full tree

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
    suspense_stream: true
    show_exceptions: null
    class_merger:
        tailwind:
            enabled: false
            prefix: null
            cache: null
            css: null
            theme: {}
        service: null
    cache:
        purger: phem.cache.souin_purger
        tags_header: Surrogate-Key
        tags_separator: ', '
        souin:
            url: 'http://localhost/souin-api/souin'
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

## Build and state

| Option | Default | What it does |
|---|---|---|
| `build_dir` | `%kernel.project_dir%/var/phem` | The output directory of `phemc`. It must be the `--out` of `phemc build`. See [Build directory configuration](compiler.md#build-directory-configuration) |
| `secret` | `%kernel.secret%` | The key that signs the state, the Mercure topics, the broadcast keys and the feed items. See [Build for production](deployment.md#build-for-production) |
| `state_max_age` | `3600` | The seconds that a signed state is valid. `0` is no limit. An older state reloads the page. See [The page reloads after an event](failed-events.md#the-page-reloads-after-an-event) |
| `state_bind_session` | `true` | Signs the session id with the state, so the state of a session isn’t valid in another session. A login or a logout reloads the open pages on their next event. See [Keep security decisions out of the state](security.md#keep-security-decisions-out-of-the-state) |
| `state_cache` | `true` | Keeps each signed state in the `cache.phem.state` pool, so an event can send only its signature. See [An event makes two requests](failed-events.md#an-event-makes-two-requests) |
| `state_cache_min_size` | `4096` | The bytes of the smallest state that the pool keeps. `0` keeps all the states |

## Events and rendering

| Option | Default | What it does |
|---|---|---|
| `max_event_size` | `1048576` | The maximum size of an event body in bytes, with the state of the page. `0` is no limit. A larger event gets a `413`. See [An event fails with a 413](failed-events.md#an-event-fails-with-a-413) |
| `max_upload_size` | `8388608` | The maximum size of the files of one event in bytes, together. `0` is no limit. The files of `data-phem-upload` count too. See [Accept file uploads](forms.md#accept-file-uploads) |
| `upload_chunk_size` | `2097152` | The size in bytes of a chunk of a file with `data-phem-upload="chunked"`. Keep it under the `post_max_size` option of PHP. See [Upload a large file in chunks](forms.md#upload-a-large-file-in-chunks) |
| `upload_dir` | `'%kernel.project_dir%/var/phem_uploads'` | The directory of the chunked uploads until their event. All the servers of the app must share it |
| `upload_dir_max_size` | `1073741824` | The maximum size in bytes of the chunked uploads in `upload_dir` together. Each upload counts at least one chunk. `0` is no limit. A new upload over the limit gets a `507` |
| `upload_dir_max_files` | `1000` | The maximum number of chunked uploads in `upload_dir`. `0` is no limit. A new upload over the limit gets a `507`. An upload with no chunk goes after 15 minutes |
| `suspense_stream` | `true` | Streams the `<Suspense>` boundaries that aren’t lazy in the response of the page. With `false`, the browser loads them with an event after the page. See [Load slow content after the page](resilience.md#load-slow-content-after-the-page) |
| `show_exceptions` | `null` | Shows the Symfony exception page for an HTTP error, not the `#[ErrorPage]` of the app. `null` is the debug mode of the kernel. See [Preview an error page in debug mode](error-pages.md#preview-an-error-page-in-debug-mode) |

## Class merger

The `class_merger` options set how `classes()` merges the classes of the caller. By default, it is the Tailwind CSS v4 merger. See [Merge Tailwind classes](styling.md#merge-tailwind-classes).

| Option | Default | What it does |
|---|---|---|
| `class_merger.tailwind` | on | The Tailwind CSS v4 merger. `false` gives a merger that only removes the duplicates |
| `class_merger.tailwind.prefix` | `null` | The prefix of the Tailwind classes, with no colon (`tw`) |
| `class_merger.tailwind.cache` | `null` | The id of a PSR-16 cache service for the merged classes |
| `class_merger.tailwind.css` | `null` | The Tailwind entry CSS. Phem reads the custom names of its `@theme` blocks when the container builds. The file must exist. `null` reads the theme of the Base UI components (`assets/ui/theme.css` of phem) |
| `class_merger.tailwind.theme` | `{}` | Custom theme names by theme key (`text: [caption, price-lg]`). They replace the names that Phem reads from the `css` file |
| `class_merger.service` | `null` | The id of a `Phem\Dom\ClassMerger` service of the app. It replaces the Tailwind merger. Do not set it with an option of `tailwind` |

The valid keys of `theme` are `animate`, `aspect`, `blur`, `breakpoint`, `color`, `container`, `drop-shadow`, `ease`, `font`, `font-weight`, `inset-shadow`, `leading`, `perspective`, `radius`, `shadow`, `spacing`, `text`, `text-shadow` and `tracking`. Another key fails the container build.

## Cache

The `cache` options set the shared HTTP cache of the pages with `#[Cache]`. See [Cache pages in an HTTP cache](caching.md).

| Option | Default | What it does |
|---|---|---|
| `cache.purger` | `phem.cache.souin_purger` | The id of the `Phem\Cache\CachePurger` service that purges the cache tags after a Doctrine flush. The default purges the Souin cache of FrankenPHP and needs `symfony/http-client`. `null` turns off the purge |
| `cache.tags_header` | `Surrogate-Key` | The header of the cache tags of a page response. Souin and Fastly read `Surrogate-Key`, Cloudflare reads `Cache-Tag`. The Souin purger needs `Surrogate-Key` |
| `cache.tags_separator` | `', '` | The separator of the cache tags in the header: `', '` or `','` for Souin and Cloudflare, `' '` for Fastly and the `xkey` module of Varnish (not with the Souin purger) |
| `cache.souin.url` | `http://localhost/souin-api/souin` | The URL of the `souin` endpoint of the Souin API, for the server. See [Set up Souin in FrankenPHP](caching.md#set-up-souin-in-frankenphp) |

## Mercure

The `mercure` options set the hub that delivers the updates of the pages with `#[Broadcast]`. See [Push updates to other browsers](real-time.md#set-up-the-mercure-hub-in-frankenphp).

| Option | Default | What it does |
|---|---|---|
| `mercure.hub_url` | `/.well-known/mercure` | The URL of the hub, as the browser connects to it. It is also the audience of the access token. Give an absolute URL for a hub on another host |
| `mercure.subscriber_key` | `null` | The subscriber key of the hub. With a key, the updates are private. With `null`, they are public, and the hub needs the `anonymous` directive |
| `mercure.issuer` | `phem` | The name of the `issuer` block of the hub in the Caddyfile (`issuer phem { … }`). The two names must be the same |
| `mercure.cookie_name` | `__Secure-mercure_access_token` | The cookie of the access token. It must be the `cookie_name` of the hub |
| `mercure.publisher_key` | `null` | The publisher key of the hub. With a key, a process with no FrankenPHP request (PHP-FPM, `symfony serve`, a command, a Messenger worker) publishes with the HTTP API of the hub. It needs `publish_url` and `symfony/http-client` |
| `mercure.publish_url` | `null` | The URL of the hub for the server, for example `http://mercure/.well-known/mercure`. See [Use a standalone Mercure hub](real-time.md#use-a-standalone-mercure-hub) |

## PWA

The `pwa` options make the app a Progressive Web App: a web app manifest, a service worker and the tags of `pwa_head()`. They are off by default. See [Make your app a Progressive Web App](pwa.md).

| Option | Default | What it does |
|---|---|---|
| `pwa.enabled` | `false` | Turns on the PWA. Phem adds the routes of the manifest and of the service worker |
| `pwa.name` | `null` | The name of the app. It is required when the PWA is on |
| `pwa.short_name` | `null` | The name under the icon of the installed app |
| `pwa.description` | `null` | What the app does |
| `pwa.lang` | `null` | The language of the name and of the description |
| `pwa.start_url` | `/` | The URL that the installed app opens first |
| `pwa.scope` | `/` | The URLs of the app, and the scope of the service worker |
| `pwa.display` | `standalone` | `fullscreen`, `standalone`, `minimal-ui` or `browser` |
| `pwa.theme_color` | `null` | The color of the title bar, and the `<meta name="theme-color">` of `pwa_head()` |
| `pwa.background_color` | `null` | The color of the splash screen |
| `pwa.icons` | `[]` | The icons: `src` (an asset, an absolute path or a URL), `sizes` (`any`), `type` (from the extension) and `purpose`. See [Give the icons](pwa.md#give-the-icons) |
| `pwa.offline_page` | `null` | The path of the page that the service worker shows when the network fails. See [Show a page when the network fails](pwa.md#show-a-page-when-the-network-fails) |
| `pwa.manifest_path` | `/manifest.webmanifest` | The path of the web app manifest |
| `pwa.service_worker_path` | `/sw.js` | The path of the service worker. Keep it at the root of the scope |
| `pwa.cache.pages` | `false` | Keeps a copy of each page (network first). See [Keep a copy of each page](pwa.md#keep-a-copy-of-each-page) |
| `pwa.cache.max_pages` | `50` | The maximum number of pages in the cache. The oldest page goes first |
| `pwa.cache.assets` | `true` | Keeps the files under `assets_prefix` (cache first). See [Keep the assets in the cache](pwa.md#keep-the-assets-in-the-cache) |
| `pwa.cache.assets_prefix` | `/assets/` | The path of the versioned assets (`framework.asset_mapper.public_prefix`) |
| `pwa.cache.precache` | `[]` | More paths that the service worker keeps when it installs |

All the paths must start with `/`, or the container build fails.
