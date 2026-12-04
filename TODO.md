# TODO

Work that we plan to do later. Analyze one item at a time: confirm the gap, write a plan, then
implement it with its tests, docs and changelog.

## Editor support

The gaps of the language server (`compiler/crates/phemc-lsp`), the VS Code extension
(`editors/vscode`), the PhpStorm plugin (`editors/phpstorm`) and the Zed extension
(`editors/zed`), from the audit of 2026-12-01. The audit of 2026-11-30 has no open item. The
items are in the order of their value. A change of the language server needs a release of the
plugins.

### 1. Performance of a change

- **Gap:** since 2026-12-02, the check keeps the lex, the scan and the emit of the unchanged
  files (`CheckCache` in `phemc-codegen`). With the wasm server in Node, a change gets its
  diagnostics in 28 ms in a project of 500 files of 7 kB (115 ms before), and in 71 ms (max
  190 ms) with 2000 files of 0.6 kB (92 ms before). The time that is left is spread over each
  file: with one thread and 2000 files, the hash and the copy of the kept parse take 8 ms, the
  checks across the files 9 ms, the emit keys 6 ms, and the read of the files from the disk 7 ms.
- **Example:** in a project with 2000 `.phem` files, the time from a key press to the
  diagnostics of the file. Proposal: less than 50 ms.
- **To analyze:** only if a real project is slow. Keep the `FileInfo` of the cache in an `Arc`,
  as the lexed files, so that a check does not copy it. Keep the texts of the app files only for
  the clients that send the file events (`watch_registration`): the other clients need the read
  from the disk. The timing test: `PHEM_FILES=2000 PHEM_BLOCKS=0 cargo test --release -p
  phemc-lsp change_time -- --ignored --nocapture` (`RAYON_NUM_THREADS=1` gives the one thread of
  wasm). The incremental sync and a debounce are not necessary: a `didChange` takes 20 µs, and
  the server checks only when no message waits.

## Features from React and Next.js

Features of React 19 and Next.js that Phem does not have yet, from the comparison of
2026-12-02. They fit the Phem approach. The items are in the order of their value. The syntax is
a proposal, not an existing API.

### 1. Partial prerendering of cached pages (Next.js PPR)

- `#[Cache]` and the purge exist (see docs/caching.md).
- **Gap:** a cached page renders its `<Suspense>` boundaries in the page, so the cache miss
  waits for all of them, and the page cannot show data for each user outside a `lazy` boundary.
- **To analyze:** partial prerendering: the cache keeps the shell of the page, and each
  `<Suspense>` in it loads as `lazy`. The page loads at the speed of a static page and still
  shows data for each user, for example the cart.

### 2. Preload the resources of a page (React 19 `preload()`, `preconnect()`)

- **Gap:** a component cannot declare its fonts, images and origins, so the browser finds them
  late.
- **Example:** Phem sends them as `103 Early Hints` (FrankenPHP supports them) and as
  `<link rel="preload">`:

  ```php
  #[Component, Preload('/fonts/inter.woff2', as: 'font'), Preconnect('https://cdn.example.com')]
  function Hero(): Node { /* … */ }
  ```

  ```http
  HTTP/1.1 103 Early Hints
  Link: </fonts/inter.woff2>; rel=preload; as=font; crossorigin
  ```

- **To analyze:** preload only what the components of the rendered page declare, as React 19
  does.

### 3. Stable ids (React `useId`)

- **Gap:** E020 rejects `useId` with all the other hooks, but the need is real. A `<Field>`
  component must connect `<label htmlFor>` to its input and to `aria-describedby`, and two
  instances on one page must not use the same id.
- **Example:** an attribute, not a hook:

  ```php
  #[Component]
  final class Field
  {
      #[Prop] public string $label;
      #[Id] public string $id;   // stable for each instance, from its position or key

      public function render(): Node
      {
          return (
              <>
                  <label htmlFor={{ id }}>{{ label }}</label>
                  <input id={{ id }} aria-describedby="{{ id }}-hint" />
              </>
          );
      }
  }
  ```

  ```html
  <label for="phem-3f2a">Email</label>
  <input id="phem-3f2a" aria-describedby="phem-3f2a-hint">
  ```

- **To analyze:** the id must stay the same between the first render and each event.

## Features from Inertia

Features of Inertia v3 (core v3.11, inertia-laravel v3.8) that Phem does not have yet, from the
comparison of 2026-12-04. Phem already covers most Inertia data features in its own way:
`<Suspense>` for deferred props, the changed-component render for partial reloads, `onVisible`
and `Phem\Feed` for infinite scroll, `onPoll` for polling, `#[Broadcast]` for live props, the
validation while the user types for Precognition, and `phem-optimistic` for optimistic forms.
Do not take the core of Inertia: client rendering, JSON props, `only` / `except` and a Node SSR
server conflict with "the server owns the UI". The items are in the order of their value. The
syntax is a proposal, not an existing API.

### 1. Toasts that survive a redirect (Inertia `flash`)

- **Gap:** "A handler that fails or redirects shows no toast. A toast of a page load doesn't
  show." (docs/controllers.md). The usual pattern "delete, redirect to the list, show Deleted"
  does not work. Inertia v3 sends `flash` in its page object, and inertia-laravel keeps the flash
  data through redirects and version changes.
- **Example:**

  ```php
  #[Transactional]
  public function delete(Toasts $toasts): RedirectTo
  {
      $this->scientists->remove($this->scientist);
      $toasts->success('The scientist is deleted.');   // today: lost

      return new RedirectTo(ScientistsPage::class);
  }
  ```

  The next page renders the toasts in the `<Root>`, and `phem-toast` shows them:

  ```html
  <div id="phem-root" data-controller="phem" …>
    <template data-phem-toasts>[{"message":"The scientist is deleted.","type":"success"}]</template>
    …
  </div>
  ```

- **To analyze:** keep the pending toasts in the flash bag of the session when a handler
  redirects (`RedirectTo` and a Symfony `RedirectResponse`), and show them on the first render of
  the next page. A page that reads the session becomes private: check `#[Cache]` and the PWA
  copies. Decide whether the browser events of a handler (`$reply`) survive a redirect too.

### 2. Clear the history at logout (Inertia `clearHistory`, `encryptHistory`)

- **Gap:** Turbo keeps the snapshots of the recent pages in memory, and the state of Phem is in
  their DOM. After a logout with a Turbo visit, the Back button can show a private page.
- **Example:** on the Symfony `LogoutEvent`, or with `$reply->clearHistory()` in a handler, the
  browser calls `Turbo.cache.clear()` and replaces the history entry.
- **To analyze:** confirm the gap in an e2e test (log in, open a private page, log out, go back).
  Check the back-forward cache of the browser for a full page load, and the PWA copies.

### 3. Prefetch modes (Inertia `<Link prefetch>`)

- **Gap:** Phem has no prefetch setting, so the Turbo 8 default applies (a prefetch on hover).
  Inertia has the `hover`, `click` and `mount` modes, a `cacheFor` time, and cache tags that a
  form submit invalidates.
- **Example:**

  ```php
  <a href={{ path(CheckoutPage) }} phem:prefetch="mount">Checkout</a>
  ```

- **To analyze:** confirm the current Turbo behavior and document it. Add a `mount` mode for the
  likely next page. Drop the prefetched pages after an event changes data.

### 4. Persistent layouts (Inertia persistent layouts)

- **Gap:** a Turbo visit renders the full document on the server and swaps the `<body>`. The
  layout renders again, and its client state (the scroll of a sidebar, an open menu, an audio
  player, the `#[State]` of the layout) is lost, except with `data-turbo-permanent`. In Inertia,
  the layout stays mounted between visits.
- **Example:** two pages that use the same `AppLayout`. A visit from one to the other renders
  only the page part, and the morph keeps the sidebar with its state.
- **To analyze:** a large change. The layout and the page share one signed state in the
  `<Root>`, so a visit that renders only the page must merge the state. Compare with a Turbo
  Frame that advances the URL. Write a design before the code.

## Tests

Problems of the test suites. No open item.

## Base UI components

Work on the Base UI components (`src/Ui/`), after the merge of phem/ui-base into phem/phem
(PR #7).

### 1. Show the components on the website, and remove the demo

- **Gap:** the components have two galleries: the demo app (`demo/`, its Dockerfile, `make demo`,
  `make demo-watch`, `make test-demo`, and the `Gallery` and `Highlighter` classes) and the docs
  website. The website can run `.phem` code in the browser (the sandbox: php-wasm and a service
  worker for the events). One place is simpler.
- **Example:** a new top menu item, **Components**, with one page for each family (Dialog,
  Menu…). The build generates each page from the files that exist: the description, the imports,
  the props and the parts from the docblocks of `src/Ui/Dialog.phem` (as `phemc components
  Dialog` shows), and one section for each example of `examples/ui/Dialog.phem`, with its docblock
  text, a live preview and a Code tab with its source. `docs/ui.md` stays the guide (setup,
  theme) and links to the Components pages.
- **To analyze:**
  - The CSS: the sandbox app has no Tailwind build. Compile the theme and the classes of the
    examples once, in the sandbox build (as `tailwind:build` in the demo).
  - The load time: php-wasm starts on a click, which is slow for 186 examples. Show each example
    as HTML that the build renders, with the phem controllers (dialogs, menus, selects and tabs
    need no PHP). Start php-wasm only for the examples that send events (async search, forms).
  - The browser tests: the 119 Playwright tests of the demo are the only real-browser tests of
    the components with their controllers. Move them to the e2e app (`e2e/`), with a small page
    for each family, before the demo goes.
  - Then remove `demo/`, its Makefile targets, its lines in `.gitignore` and `.gitattributes`,
    and its sections in `docs/contributing.md` and `CLAUDE.md`.

### 2. Keep the Tailwind class map between the requests

- **Gap:** with no `class_merger.tailwind.css`, phem gives TailwindMerge the theme names of the
  components (`assets/ui/theme.css`). A theme turns off the precompiled class map of
  `tales-from-a-dev/tailwind-merge-php`, so the merger builds the class map at runtime. Under
  PHP-FPM, each request builds it again on its first merge, also in an app that does not use the
  components. The `cache` option (a PSR-16 service) keeps the merged class lists between the
  requests, but it is off by default.
- **Example:** with no config, the second request that renders `<Button className="w-full">`
  gets its merged classes from the cache, and builds no class map.
- **To analyze:**
  - Give the merger a PSR-16 cache by default: a pool of `cache.app` (Symfony `Psr16Cache`), as
    the pool of StateCache. `class_merger.tailwind.cache` still replaces it. Measure the gain with
    `make bench`: a class list that is not in the cache still builds the class map.
  - Or an upstream change: a `TailwindMerge` that takes a class map compiled before. Phem then
    compiles the class map of the theme when the container builds, and the container keeps it as
    a constant array (opcache).
