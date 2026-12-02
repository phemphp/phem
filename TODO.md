# TODO

Work that we plan to do later. Analyze one item at a time: confirm the gap, write a plan, then
implement it with its tests, docs and changelog.

## Editor support

The gaps of the language server (`compiler/crates/phemc-lsp`), the VS Code extension
(`editors/vscode`), the PhpStorm plugin (`editors/phpstorm`) and the Zed extension
(`editors/zed`), from the audit of 2026-12-01. The audit of 2026-11-30 has no open item. The
items are in the order of their value. A change of the language server needs a release of the
plugins.

### 1. Unused imports

- **Gap:** no diagnostic marks a `use` import that the file does not use, and no code action
  removes it or sorts the imports. A rename or a removed tag often leaves an unused import.
- **Example:**

  ```php
  use App\Ui\Card;                       // proposal: a faded hint, "Card is not used"
  use Phem\Attribute\Component;          // proposal: quick fix "Remove the unused import"
                                         // proposal: "Organize Imports" (source.organizeImports)
  ```

- **To analyze:** a hint with the `Unnecessary` tag (the editor fades it), from the compiler or
  from the server only. A usage can be a tag, an attribute, a type, a PHPDoc tag or a Twig class
  name (`path(TeamPage)`).

### 2. Rename and move a file

- **Gap:** the rename of a component does not rename its file. The move or the rename of a
  `.phem` file in the editor does not change its namespace, its name or the imports of the other
  files. The server has no `workspace/willRenameFiles`.
- **Example:**

  ```php
  // F2 on Card in src/Ui/Card.phem, new name Panel:
  // proposal: the file becomes src/Ui/Panel.phem.

  // Move src/Ui/Card.phem to src/Ui/Common/Card.phem:
  namespace App\Ui\Common;               // proposal: the namespace changes
  use App\Ui\Common\Card;                // proposal: the imports of the other files change
  ```

- **To analyze:** a `RenameFile` operation in the `WorkspaceEdit` of the rename (the client must
  support `resourceOperations`). The namespace comes from the PSR-4 map, as for the skeletons.
  Decide what happens to a file with more than one component.

### 3. Stimulus controllers of the app

- **Gap:** `data-controller` completes only the built-in controllers of Phem (`controllers.rs`).
  The controllers of the app (`assets/controllers/*_controller.js`) and of the packages have no
  completion, no hover and no targets or values.
- **Example:**

  ```html
  <div data-controller="|">              <!-- proposal: clipboard, from clipboard_controller.js -->
  <input data-clipboard-target="|" />    <!-- proposal: source, from static targets = ['source'] -->
  ```

- **To analyze:** read `static targets` and `static values` of each controller file, and the
  `controllers` of `assets/controllers.json`. Go to definition can open the JavaScript file.

### 4. Highlighting and tag editing in Zed, Neovim and Helix

- **Gap:** Phem has no Tree-sitter grammar. The Zed extension uses the PHP grammar, so the markup
  and the Twig code get only the colors of the semantic tokens, and only with
  `"semantic_tokens": "combined"`. Zed does not add the closing tag, because it does not send the
  `phem/closingTag` request. Neovim and Helix have the same gaps.
- **Example:**

  ```php
  return (
      <ul>                               <!-- Zed today: no color for <ul>, no </ul> after the > -->
          {% for item in items %}        <!-- Zed today: no color for the Twig tag -->
  ```

- **To analyze:** this needs a design. A `tree-sitter-phem` grammar is a large piece of work, but
  all the editors without a plugin use it. Find whether the Zed extension API can add the closing
  tag.

### 5. Refactor code actions

- **Gap:** the code actions are only quick fixes of a diagnostic. No refactor works on the markup.
- **Example:**

  ```php
  // Select <div class="card">...</div>, then "Extract Component" with the name Card:
  <Card />                               // proposal: the tag replaces the markup
  // proposal: a new src/Ui/Card.phem with the markup, and a prop for each variable that it uses.

  // Select <span>{{ name }}</span>, then "Wrap with Element":
  <div><span>{{ name }}</span></div>     // proposal: the name of the new tag is a linked edit
  ```

- **To analyze:** the variables of the selected markup become props, with the types of
  `scope.rs`. "Extract Component" creates a file (`CreateFile` in the `WorkspaceEdit`).

### 6. Twig translation keys and assets

- **Gap:** `|trans` and `asset('...')` have no completion. A wrong key or path shows only in the
  browser.
- **Example:**

  ```php
  {{ 'cart.empty'|trans }}               // proposal: the keys of translations/messages.en.yaml
  <img src="{{ asset('images/|') }}" />  // proposal: the files of assets/images/
  ```

- **To analyze:** the formats of the translation files (YAML, XLIFF, PHP) and the domains. For
  `asset()`, the paths of AssetMapper (`asset_mapper.paths`). Each part is a separate change.

### 7. Performance of a change

- **Gap:** not measured. The server uses the full text sync (`TextDocumentSyncKind::FULL`), and
  `check.rs` compiles all the `.phem` files of the project after a change. A large project can
  have slow diagnostics as you type.
- **Example:** in a project with 500 `.phem` files, the time from a key press to the diagnostics
  of the file. Proposal: less than 100 ms.
- **To analyze:** measure first, with a fixture project in `bench/`. Then decide between the
  incremental sync, a check of only the changed file and of the files that use it, and a delay
  (debounce) before the check.

### 8. More PHP extensions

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

### 9. Definition and usages of the global constants and the built-ins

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

### 10. Parse time of the stubs in the editors

- **Gap:** the server parses all the stubs at the first lookup that needs them. The parse takes
  21 ms in a native release build, but it was not measured in the wasm server of VS Code and
  PhpStorm.
- **Example:** the first completion after the start of VS Code, in a project with a large
  `vendor/`. Proposal: the parse adds less than 100 ms.
- **To analyze:** measure with the timing test (`cargo test -p phemc-lsp stubs_parse_time --
  --ignored --nocapture`) and in VS Code. If it is slow, parse one extension at a time, when a
  lookup needs it.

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

Problems of the test suites.

### 1. Flaky RadioGroup e2e test

- **Gap:** `RadioGroupTest::testTheArrowKeysCheckTheNextRadioAndSkipADisabledRadio` failed two
  times in `make test` on 2026-12-01 ("Expected locator to be focused", `e2e/tests/RadioGroupTest.php:58`).
  It passed each time with `make test-e2e ARGS="--filter RadioGroup"`. The change did not touch
  the client.
- **Example:**

  ```
  1) App\Tests\RadioGroupTest::testTheArrowKeysCheckTheNextRadioAndSkipADisabledRadio
  Playwright\Assertions\Failure\AssertionException: Expected locator to be focused.
  ```

- **To analyze:** read the screenshot and the HTML in `e2e/var/failures/` after a failure. Find
  whether the test presses the key before the focus moves, or whether the client moves the focus
  after the morph.
