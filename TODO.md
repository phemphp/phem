# TODO

Work that we plan to do later. Analyze one item at a time: confirm the gap, write a plan, then
implement it with its tests, docs and changelog.

## Editor support

The gaps of the language server (`compiler/crates/phemc-lsp`), the VS Code extension
(`editors/vscode`) and the PhpStorm plugin (`editors/phpstorm`), from the audit of 2026-11-30.
The items are in the order of their value. A change of the language server needs a release of
the two plugins.

### 1. Find references for props, properties, constants and enum cases

- **Gap:** `declarations()` in `references.rs` has only functions, classes and methods. Find
  references, the usage counts and the rename use this list, so they do not know the other
  declarations.
- **Example:**

  ```php
  #[Prop] public string $title;    // Shift+F12: no result today
  <Card title="Hello" />           // proposal: a reference
  {{ title }}                      // proposal: a reference
  ```

- **Result:** the rename can use the same search to rename a prop (`title` to `heading`) in the
  class, in the tags and in the Twig code.
- **To analyze:** which names the resolver (`symbol_at`) already resolves to a property, a prop,
  a constant or an enum case. A Twig getter (`user.fullName` for `getFullName()`) has another name
  than its method.

### 2. Find references in `.php` files

- **Gap:** `Usages` reads only the `.phem` files of the project. A `.php` file that calls a
  function or a method of a `.phem` file is not a reference, and the rename does not change it.
- **Example:**

  ```php
  // src/Controller/ExportController.php
  $html = Initials('Ada');         // not in the usages of Initials() today
  ```

- **To analyze:** the cost of a search in all the `.php` files of the source directory, and
  whether the rename can then change a `.php` file or must refuse.

### 3. Signature help

- **Gap:** the server has no `signatureHelpProvider`. The editor shows no parameter hints.
- **Example:**

  ```php
  $this->remove(|)                       // proposal: remove(int $id, bool $force = false)
  <button onClick={{ remove(|) }}>       // proposal: the same hint in a Twig handler call
  {{ path('app_home', |) }}              // proposal: the parameters of a Twig function
  ```

- **To analyze:** the hover already builds the signature of a function and of a method
  (`function_result()` and `member_result()` in `resolve.rs`). Find the call and the index of the
  argument at the cursor.

### 4. Tag editing in VS Code

- **Gap:** the extension has no automatic closing tag and no linked edit of a tag pair. The `>`
  trigger of the completion serves only `->`.
- **Example:**

  ```html
  <div>|            <!-- proposal: the editor adds </div> -->
  <div|></div>      <!-- proposal: a change of the name also changes the closing tag -->
  ```

- **To analyze:** `textDocument/linkedEditingRange` in the server gives the linked edit to
  VS Code and to PhpStorm. The closing tag needs code in the extension, or a completion item
  after `>`. A component tag (`<Card>`) and a slot tag (`<Card.footer>`) must work too.

### 5. Skeleton of a new file

- **Gap:** `package.json` has no `snippets`, and the completion gives nothing in an empty
  `.phem` file.
- **Example:** in an empty `src/Ui/Common/Counter.phem`, the item `component` writes:

  ```php
  <?phem

  namespace App\Ui\Common;

  use Phem\Attribute\Component;
  use Phem\Node;

  #[Component]
  function Counter(): Node
  {
      return (
          <div>|</div>
      );
  }
  ```

- **To analyze:** the server reads the Composer autoload map (`parse_autoload_map()` in
  `project.rs`), so it can write the namespace and the name from the path of the file. Decide
  the list of the skeletons: a function component, a class component, a page.

### 6. Workspace symbols

- **Gap:** the server has no `workspaceSymbolProvider`. `Cmd+T` in VS Code and
  **Go to Symbol** in PhpStorm do not find a component or a page.
- **Example:** the query `team` shows `TeamPage` with its path `/team`, and the query `/team`
  shows the same page.
- **To analyze:** the project index already has the components and the routes
  (`Project::components()`, `Project::routes()`).

### 7. Twig extensions and routes of the application

- **Gap:** the Twig filters, functions and tests are a fixed list in `data.rs` (Twig and the
  Symfony bridge). `path('...')` completes only the routes of the pages (`routes_of()` in
  `project.rs`).
- **Example:**

  ```php
  {{ price|money }}                // `money` of an app Twig extension: no completion, no hover
  {{ path('api_export') }}         // a route of a `.php` controller: no completion
  ```

- **To analyze:** read the `#[AsTwigFilter]`, `#[AsTwigFunction]` and `#[AsTwigTest]` attributes
  and the `#[Route]` attributes of the `.php` files of the source directory. The routes of the
  YAML files and of the bundles are a second step.

### 8. Breakpoints in `.phem` files

- **Gap:** `package.json` has no `breakpoints` contribution, so VS Code does not accept a
  breakpoint in a `.phem` file. Xdebug runs the compiled PHP in `var/phem/php/`, which has the
  same line numbers as the `.phem` file.
- **Example:** a breakpoint on a line of `increment()` in `src/Ui/Counter.phem` stops the event
  that calls the handler.
- **To analyze:** this needs a design. Find how the PHP debug adapter can map
  `var/phem/php/Ui/Counter.php` to `src/Ui/Counter.phem`, in VS Code and in PhpStorm. Not tested
  yet.

### 9. Tailwind CSS and Emmet

- **Gap:** the Tailwind CSS extension and Emmet do not know the `phem` language, so `className`
  has no class completion and an abbreviation does not expand.
- **Example:**

  ```json
  {
      "tailwindCSS.includeLanguages": { "phem": "html" },
      "emmet.includeLanguages": { "phem": "html" }
  }
  ```

- **To analyze:** test these settings in a `.phem` file, also with `className={{ ... }}`. Then
  decide between a README section and `configurationDefaults` in `package.json`. Emmet must not
  expand in the PHP code. Not tested yet.

### 10. Open the compiled output

- **Gap:** no command opens the compiled Twig or PHP of a `.phem` file.
- **Example:** the command **Phem: Open Compiled Template** in `src/Ui/Counter.phem` opens its
  Twig template of `var/phem/`.
- **To analyze:** the manifest of the build maps each template to its `.phem` file. A component
  can have more than one template.

### 11. Other language server features

- **Gap:** the server has no folding ranges, no document highlight, no semantic tokens and no
  formatting.
- **Example:** a click on `count` highlights each `count` of the component, in the PHP code and
  in the Twig code. A fold closes an element, a `{% for %}` block or a method.
- **To analyze:** each feature alone. Document highlight can use the search of item 1. The
  formatting is the largest part: it needs a formatter for the markup and for the Twig code.

### 12. Other editors

- **Gap:** `docs/compiler.md` documents `phemc lsp`, but it has no config example for an editor
  without a plugin.
- **Example:** a section with the config for Neovim (`vim.lsp.config`) and for Zed, with
  `vendor/bin/phemc lsp` as the command and `sourceDir` as the initialization option.
- **To analyze:** test each config in its editor before the docs show it. These editors also
  need the TextMate grammar or a Tree-sitter grammar for the highlighting.
