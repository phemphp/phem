# TODO

Work that we plan to do later. Analyze one item at a time: confirm the gap, write a plan, then
implement it with its tests, docs and changelog.

## Editor support

The gaps of the language server (`compiler/crates/phemc-lsp`), the VS Code extension
(`editors/vscode`), the PhpStorm plugin (`editors/phpstorm`) and the Zed extension
(`editors/zed`), from the audit of 2026-12-01. The audit of 2026-11-30 has no open item. The
items are in the order of their value. A change of the language server needs a release of the
plugins.

### 1. Stale feature list of the PhpStorm plugin

- **Gap:** the `<description>` in `editors/phpstorm/src/main/resources/META-INF/plugin.xml` is
  the Marketplace page. Its **Rename** and **Find Usages** items show the features of the audit of
  2026-11-30: rename of "components, functions, classes and methods, in the `.phem` files". The
  server now also renames and finds properties, props, slots, constants and enum cases, also in
  the `.php` files. `editors/phpstorm/README.md` has the correct list.
- **Example:** the proposal for the **Rename** item:

  ```html
  <li><b>Rename:</b> components, functions, classes, methods, properties, props, slots,
      constants and enum cases, in the <code>.phem</code> and the <code>.php</code> files.</li>
  ```

- **To analyze:** compare each item of the description with the README and `docs/editors.md`.
  This changes the plugin, so it needs a new `pluginVersion` and a changelog entry.

### 2. Generic types

- **Gap:** the server does not read `@template`, `@extends X<T>` and the item type of
  `array<int, User>` or `list<User>`. A method of a generic parent class has the wrong return
  type, and a `foreach` variable has no type. The "Known limits" of the VS Code README show this.
- **Example:**

  ```php
  /** @extends ServiceEntityRepository<Scientist> */
  class ScientistRepository extends ServiceEntityRepository {}

  $scientist = $this->repository->find(1);
  $scientist->|                          // proposal: the members of Scientist

  /** @var list<Scientist> $all */
  foreach ($all as $one) { $one->| }     // proposal: the members of Scientist
  ```

- **To analyze:** where `types.rs` resolves a return type and a `@var` tag. The Twig code
  (`{% for s in scientists %}{{ s.| }}`) must get the same item type.

### 3. Unused imports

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

### 4. Rename and move a file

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

### 5. Stimulus controllers of the app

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

### 6. Highlighting and tag editing in Zed, Neovim and Helix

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

### 7. Refactor code actions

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

### 8. Twig translation keys and assets

- **Gap:** `|trans` and `asset('...')` have no completion. A wrong key or path shows only in the
  browser.
- **Example:**

  ```php
  {{ 'cart.empty'|trans }}               // proposal: the keys of translations/messages.en.yaml
  <img src="{{ asset('images/|') }}" />  // proposal: the files of assets/images/
  ```

- **To analyze:** the formats of the translation files (YAML, XLIFF, PHP) and the domains. For
  `asset()`, the paths of AssetMapper (`asset_mapper.paths`). Each part is a separate change.

### 9. Performance of a change

- **Gap:** not measured. The server uses the full text sync (`TextDocumentSyncKind::FULL`), and
  `check.rs` compiles all the `.phem` files of the project after a change. A large project can
  have slow diagnostics as you type.
- **Example:** in a project with 500 `.phem` files, the time from a key press to the diagnostics
  of the file. Proposal: less than 100 ms.
- **To analyze:** measure first, with a fixture project in `bench/`. Then decide between the
  incremental sync, a check of only the changed file and of the files that use it, and a delay
  (debounce) before the check.
