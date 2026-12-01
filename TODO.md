# TODO

Work that we plan to do later. Analyze one item at a time: confirm the gap, write a plan, then
implement it with its tests, docs and changelog.

## Editor support

The gaps of the language server (`compiler/crates/phemc-lsp`), the VS Code extension
(`editors/vscode`) and the PhpStorm plugin (`editors/phpstorm`), from the audit of 2026-11-30.
The items are in the order of their value. A change of the language server needs a release of
the two plugins.

### 1. Routes of the YAML files and of the bundles

- **Gap:** `path('` completes only the routes of the `.phem` pages and of the `#[Route]`
  controllers of the `.php` files.
- **To analyze:** read `config/routes/*.yaml` and the routes of the bundles (needs the dump of
  `debug:router`, or the cache of the router in `var/cache`).

### 2. Zed

- **Gap:** [Use another editor](docs/compiler.md#use-another-editor) shows Neovim and Helix. Zed
  starts a custom language server only from an extension, so a config is not enough.
- **To analyze:** a Zed extension (`editors/zed`) that declares the `phem` language and starts
  `vendor/bin/phemc lsp`. Zed needs a Tree-sitter grammar for the language: check if the PHP
  grammar is enough, or if Phem needs its own grammar. Test it in Zed before the docs show it.
