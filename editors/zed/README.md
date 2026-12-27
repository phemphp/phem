# Phem for Zed

A [Zed](https://zed.dev) extension for Phem apps. It adds the `Phem` language for the `.phem`
files, with the Phem Tree-sitter grammar, and it starts the `phemc` language server of the project
(`vendor/bin/phemc lsp`). For the
features of the server, see `docs/editors.md`.

## Requirements

`phem/phem` in the project (`composer require phem/phem`), and PHP on the host. The extension
starts `vendor/bin/phemc` in the root of the Zed project, so open the directory of
`composer.json` in Zed. The extension runs the `vendor/bin/phemc` of each project, so use it only
in projects that you trust.

Zed opens a new project in Restricted Mode, and it starts the server only after you click
**Trust and Continue**.

## Settings

Add the settings to `.zed/settings.json` in the project, or to `~/.config/zed/settings.json`.
Zed doesn't request the semantic tokens of a server by default. `combined` adds the colors of the
semantic tokens of `phemc lsp` (the component tags that the server resolves, the props, the Twig
names) to the colors of the grammar. The server has defaults for its two initialization options (see
`docs/editors.md`):

```json
{
  "languages": {
    "Phem": { "semantic_tokens": "combined" }
  },
  "lsp": {
    "phem": {
      "initialization_options": { "sourceDir": "src", "buildDir": "var/phem" }
    }
  }
}
```

To use another `phemc`, set its path in `lsp.phem.binary`:

```json
{
  "lsp": {
    "phem": {
      "binary": { "path": "/usr/local/bin/phemc", "arguments": ["lsp"] }
    }
  }
}
```

## Highlighting

The extension uses the Phem grammar (`editors/tree-sitter-phem/`, see its README).
`extension.toml` pins a commit of this repository. After a change of the grammar, change the
`commit` to a commit on `main` that has the change.

The queries in `languages/phem/` are copies of the queries of the [Zed PHP
extension](https://github.com/zed-extensions/php) (Apache-2.0), without the PHPDoc injection, and
the queries of the markup and the Twig code after them. Each file names this source, and
`LICENSE-APACHE` is the license of these parts. The rest of the extension is MIT (`LICENSE`). Zed
uses the last pattern that matches a node, so a general pattern comes before a specific pattern. The
`[jsx_tag_auto_close]` section of `config.toml` gives the node types of the markup to the closing
tag feature of Zed.

To check the queries against the grammar without Zed, run them on a file with the tree-sitter CLI
of the grammar:

```sh
cd editors/tree-sitter-phem
npx tree-sitter query ../zed/languages/phem/highlights.scm path/to/file.phem
```

## Development

Zed compiles a dev extension with the Rust toolchain of the host (rustup), so install rustup
first. In Zed, run **zed: install dev extension** and select `editors/zed`. Zed builds the
grammar and `extension.wasm`. **zed: open log** shows the errors of the build and of the server.

To check that the Rust code compiles without Zed:

```sh
docker run --rm -v "$PWD/editors/zed:/ext" -w /ext rust:1-bookworm \
  sh -c 'rustup target add wasm32-wasip2 && cargo build --release --target wasm32-wasip2'
```

## Release

The [Zed extension registry](https://github.com/zed-industries/extensions) publishes the extensions.
The extension has the `path` `editors/zed` in this repository. A release is a PR to the registry
that changes the submodule commit and the `version` of `phem` in `extensions.toml`. Increase
`version` in `extension.toml` and in `Cargo.toml` first, and add the changes to `CHANGELOG.md`. When
the registry has the first version, change the install steps in `docs/editors.md`. The extension
runs the `vendor/bin/phemc` of the project, so a change of the language server doesn't need a new
version: only a change in `editors/zed/` does. Publish the first version after the phem release that
documents it (see `docs/releasing.md`).
