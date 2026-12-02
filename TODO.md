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

### 2. More PHP extensions

- **Gap:** the stubs have 12 extensions (`EXTENSIONS` in
  `compiler/crates/phemc-lsp/stubs/generate.php`). A function or a class of another extension has
  no completion, no hover and no signature help.
- **Example:**

  ```php
  $doc = new \DOMDocument();            // dom: no completion of the members today
  $pdo = new \PDO($dsn);                // pdo: no signature help today
  $hash = sodium_crypto_generichash($s); // sodium: no completion today
  ```

- **To analyze:** the extensions that a Symfony app uses most (`dom`, `pdo`, `curl`, `xml`,
  `sodium`, `iconv`, `zip`, `fileinfo`). Measure the size that each one adds to
  `phem-lsp.wasm`: the 12 extensions add 0.37 MB, and `intl` alone is 122 kB of stubs. One option
  is a setting or the `ext-*` requirements of `composer.json`, so that a project gets only its
  extensions.

### 3. Definition and usages of the global constants and the built-ins

- **Gap:** a global constant of the project has a hover, but no go to definition: the parser
  keeps no offset for a constant (`Constant` in `decl.rs` has only `fqn`). Find references on a
  built-in function or class gives nothing, because a built-in symbol has no declaration in the
  project.
- **Example:**

  ```php
  const LIMIT = 10;
  $n = LIM|IT;                           // F12: no result today. Proposal: the `const` line.
  $n = mb_str|len($s);                   // Shift+F12: no result today. Proposal: the calls of
                                         // mb_strlen() in the project.
  ```

- **To analyze:** add the offset to `Constant` (also for `define('NAME', ...)`). For the usages of
  a built-in, `Usages` needs a declaration that is not in a file: the stub path must never go to
  the editor as a URI. Find references of a constant is a separate step.

### 4. Parse time of the stubs in the editors

- **Gap:** the server parses all the stubs at the first lookup that needs them. The parse takes
  21 ms in a native release build, but it was not measured in the wasm server of VS Code and
  PhpStorm.
- **Example:** the first completion after the start of VS Code, in a project with a large
  `vendor/`. Proposal: the parse adds less than 100 ms.
- **To analyze:** measure with the timing test (`cargo test -p phemc-lsp stubs_parse_time --
  --ignored --nocapture`) and in VS Code. If it is slow, parse one extension at a time, when a
  lookup needs it.

### 5. Twig code in a quoted attribute value

- **Gap:** the scanner of the language server reads a quoted attribute value as text, but Phem
  compiles the Twig code in it (`attr="text {{ expr }}"`). There, the route names, the
  translation keys and the asset paths have no completion, no hover and no go to definition.
  Only the `unknown-asset` warning works there (since 2026-12-02).
- **Example:**

  ```php
  <a href="/en{{ path('|') }}">Home</a>              // no completion today
  <img src="{{ asset('images/lo|go.svg') }}" />       // F12: no result today
  ```

- **To analyze:** a `Context::Twig` inside `Context::AttrValue` in `scanner.rs`, so that all the
  Twig features work in a quoted value.

## Features from React and Next.js

Features of React 19 and Next.js that Phem does not have yet, from the comparison of
2026-12-02. They fit the Phem approach. The items are in the order of their value. The syntax is
a proposal, not an existing API.

### 1. Page metadata (React 19 `<title>` hoisting, Next.js `generateMetadata`)

- **Gap:** a page sets its title with the `title` prop of its document, and it has no clean way
  to add `<meta>` tags. An event updates only the `<Root>`, so the title cannot change after an
  event.
- **Example:** a built-in `<Head>` collects its tags during the render, and the document prints
  them with `{{ head() }}`. The deepest `<title>` wins.

  ```php
  #[Page('/posts/{slug:post}')]
  final class PostPage
  {
      #[Path] public Post $post;

      public function render(): Node
      {
          return (
              <>
                  <Head>
                      <title>{{ post.title }}</title>
                      <meta name="description" content={{ post.summary }} />
                  </Head>
                  <Article post={{ post }} />
              </>
          );
      }
  }
  ```

  ```html
  <head>
    <title>Hello Phem</title>
    <meta name="description" content="…">
    <script type="importmap">…</script>
  </head>
  ```

- **To analyze:** `<Head>` replaces W005 and the `title` prop. The stream of an event can also
  update `document.title` (for example "(3) Inbox").

### 2. Modal routes (Next.js intercepting and parallel routes)

- **Gap:** a click on a photo in a gallery cannot open `/photos/42` in a modal, where the URL
  changes, the Back button closes the modal, and a reload shows the full page. Phem has the
  dialog controller and Turbo, but nothing connects them.
- **Example:**

  ```php
  <a href={{ path(PhotoPage, {id: photo.id}) }} phem:modal>
      <img src={{ photo.thumb }} alt={{ photo.name }} />
  </a>
  ```

  ```html
  <a href="/photos/42" data-phem-modal>…</a>
  <!-- after the click: the content of PhotoPage, without its layouts -->
  <dialog open data-controller="phem-dialog">
    <div data-phem-page="/photos/42">…PhotoView…</div>
  </dialog>
  ```

- **To analyze:** today the browser sends the events of a page to the page URL. The modal needs
  a second root that sends its events to `/photos/42`.

### 3. Cached pages with partial prerendering (Next.js ISR, `revalidateTag`, PPR)

- **Gap:** a page has no cache that Phem purges when its data changes. A streamed page has no
  HTTP cache.
- **Example:** `#[Broadcast(on:)]` already knows which URLs show an entity. The same data can
  purge a cached page:

  ```php
  #[Page('/posts/{slug:post}'), Cache(maxAge: 3600, on: [Post::class, Comment::class])]
  final class PostPage { /* … */ }
  ```

  ```http
  Cache-Control: public, s-maxage=3600
  Cache-Tags: phem-post-42
  ```

  After a flush that changes Post 42, Phem purges the tag in the Symfony HttpCache, or in a CDN
  through an adapter interface.
- **To analyze:** partial prerendering: the cache keeps the shell of the page, and each
  `<Suspense>` in it loads as `lazy`. The page loads at the speed of a static page and still
  shows data for each user, for example the cart.

### 4. Preload the resources of a page (React 19 `preload()`, `preconnect()`)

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

### 5. Stable ids (React `useId`)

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

## Tests

Problems of the test suites. No open item.
