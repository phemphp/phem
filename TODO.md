# TODO

Work that we plan to do later. Analyze one item at a time: confirm the gap, write a plan, then
implement it with its tests, docs and changelog.

## Editor support

The gaps of the language server (`compiler/crates/phemc-lsp`), the VS Code extension
(`editors/vscode`) and the PhpStorm plugin (`editors/phpstorm`), from the audit of 2026-11-30.
The items are in the order of their value. A change of the language server needs a release of
the two plugins.

### 1. Other language server features

- **Gap:** the server has no folding ranges, no document highlight, no semantic tokens and no
  formatting.
- **Example:** a click on `count` highlights each `count` of the component, in the PHP code and
  in the Twig code. A fold closes an element, a `{% for %}` block or a method.
- **To analyze:** each feature alone. Document highlight can use the search of find references (`Usages` in `references.rs`). The
  formatting is the largest part: it needs a formatter for the markup and for the Twig code.

### 2. Other editors

- **Gap:** `docs/compiler.md` documents `phemc lsp`, but it has no config example for an editor
  without a plugin.
- **Example:** a section with the config for Neovim (`vim.lsp.config`) and for Zed, with
  `vendor/bin/phemc lsp` as the command and `sourceDir` as the initialization option.
- **To analyze:** test each config in its editor before the docs show it. These editors also
  need the TextMate grammar or a Tree-sitter grammar for the highlighting.

### 3. Routes of the YAML files and of the bundles

- **Gap:** `path('` completes only the routes of the `.phem` pages and of the `#[Route]`
  controllers of the `.php` files.
- **To analyze:** read `config/routes/*.yaml` and the routes of the bundles (needs the dump of
  `debug:router`, or the cache of the router in `var/cache`).
