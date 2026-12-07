# Install and Configure Phem

`composer require phem/phem` is usually all you need. The Symfony Flex recipe configures the app, so you don't write a Phem config file. This page explains what the install sets up and covers the cases where you need to step in.

## What the Install Sets Up

Flex and `PhemBundle` configure these parts of your app:

- **Bundle**: `PhemBundle` is enabled in `config/bundles.php`.
- **Client**: the `phem` Stimulus controller and Turbo are added to your assets. The controller sends events to the server and updates the page (see [Client Assets](#client-assets)).
- **Starter files**: `src/Ui/Layout/Document.phem` (the HTML document of every page), `src/Ui/HomePage.phem` (the page at `/`) and `.symfony.local.yaml` (which runs `phemc watch src` with `symfony serve`).
- **Routes**: the `routing.controllers` resource in `config/routes.yaml` loads `#[Page]` routes the same way it loads controller routes, so you don't need a routes file (see [Route loading](pages.md#load-the-routes-of-the-pages)).
- **Preload**: in production, `config/preload.php` also preloads the compiled components, with no change on your side (see [OPcache preload](deployment.md#turn-on-the-opcache-preload)).
- **Compiler**: `vendor/bin/phemc` downloads the matching `phemc` binary on its first run (see [The `phemc` Binary](#the-phemc-binary)).

The bundle's defaults match this layout: `phemc` reads `src/` and writes to `var/phem/`, which is the default `build_dir`. You only need `config/packages/phem.yaml` to change a default (see [Configuration](configuration.md)).

## When Flex Skips the Recipe

The `phem/phem` recipe lives in the Flex contrib repository, so Flex asks before it runs it. If it was skipped, for example with `composer require --no-interaction`, allow contrib recipes and install it again:

```sh
composer config extra.symfony.allow-contrib true
composer recipes:install phem/phem --force
```

You need `--force` because Flex records a skipped recipe as installed. `allow-contrib` applies to every contrib recipe and stops the prompt for good, so set it before `composer require phem/phem` when you install without a prompt, for example in CI.

## Install Without the `--webapp` Skeleton

The `symfony new --webapp` skeleton already includes AssetMapper. Without it, install AssetMapper together with Phem:

```sh
symfony new my-app
cd my-app
composer require symfony/asset-mapper phem/phem
```

Phem requires StimulusBundle, and Flex adds the `phem` controller to `assets/controllers.json`.

## The `phemc` Binary

`phemc` ships as a prebuilt binary with each release. You get it in one of three ways:

- **Composer**: `vendor/bin/phemc` is a PHP script. On its first run, it downloads the binary for your installed `phem/phem` version from the GitHub release, checks its SHA-256 against `phemc-checksums.txt`, and stores it next to itself. `composer update` removes the old binary, so the compiler and the runtime always share a version.
- **Standalone on Linux or macOS**: `install.sh` downloads the latest release to `$BIN_DIR` (the current directory by default).
- **Standalone on Windows**: `install.ps1` downloads the latest release to `$env:PHEMC_INSTALL` (`~\.phem` by default).

Prebuilt binaries cover Linux (`x86_64`, `aarch64`), macOS (`arm64`, `x86_64`) and Windows (`x86_64`). On any other platform, or for a development version of `phem/phem` with no release, build it from source:

```sh
cargo build --release --manifest-path compiler/Cargo.toml -p phemc-cli
```

To download from a mirror, set `PHEMC_DOWNLOAD_URL` to the base URL of the release assets (`https://github.com/phemphp/phem/releases/download` by default).

Phem needs PHP 8.4 or later, and works with Twig 3 (3.31.1 or later) and Twig 4.

## Client Assets

Phem's client is the `phem` Stimulus controller plus a `phem.css` file. The bundle ships them as a Symfony UX package (`assets/package.json`), and AssetMapper exposes them in the `phemjs` namespace. The controller imports `@hotwired/stimulus` and `@hotwired/turbo` from your app's importmap, so the page loads only one copy of each.

`phem/phem` requires StimulusBundle but not AssetMapper. Install AssetMapper yourself to load the assets with an importmap (see [Install Without the `--webapp` Skeleton](#install-without-the---webapp-skeleton)). Flex adds `@hotwired/stimulus` and `@hotwired/turbo` to `importmap.php` and enables the controller in `assets/controllers.json`:

```json
{
    "controllers": {
        "@phem/phem": {
            "phem": { "enabled": true, "fetch": "eager", "autoimport": { "@phem/phem/dist/phem.css": true } }
        }
    },
    "entrypoints": []
}
```

### Enable Optional Controllers

The package also ships optional controllers, off by default: `phem-optimistic`, `phem-collapsible`, `phem-accordion`, `phem-depends`, `phem-dialog`, `phem-popover`, `phem-tooltip`, `phem-menu`, `phem-context-menu`, `phem-combobox`, `phem-tabs`, `phem-toast`, `phem-clipboard`, `phem-count`, `phem-reveal`, `phem-checkbox-group`, `phem-time`, `phem-scrollspy`, `phem-image-input`, `phem-autofocus`, `phem-confirm` and `phem-sortable`.

Enable one by adding its key to the `@phem/phem` entry, for example `"popover": { "enabled": true, "fetch": "lazy" }`. See [Built-in controllers](controllers.md#enable-the-controllers).

### What `phem.css` Styles

The stylesheet has these rules:

- `phem-c{display:contents}`: the `<phem-c>` wrapper around a component that doesn't render a single element doesn't affect layout.
- `phem-suspense{display:block}`: a `<Suspense>` fallback is a box, so a lazy boundary can scroll into view.
- `.phem-error`: the default message for a failed event (see [Failed events and limits](failed-events.md)).
- `[data-phem-loading][hidden]` and `[data-phem-progress][hidden]`: a `phem:loading` or `phem:progress` element stays hidden while no handler runs, even if it sets its own `display`. The rule is `!important`, so you can't override it.
- `[data-phem-toast]`, `[data-type]`, `[data-limited]`, `[data-phem-toast-content]`, `[data-phem-toast-description]`, `[data-phem-toast-close]` and the `phem-toast` container: the default toast look, for parts without a `class` attribute.
- `overscroll-behavior: contain` on a modal `phem-dialog` and its `::backdrop`, so scrolling the dialog doesn't scroll the page.
- `dialog[data-phem-modal-route]`, its `::backdrop` and `[data-phem-modal-close]`: the default look of a `phem:modal` link's modal (see [Open a page in a modal](pages.md#open-a-page-in-a-modal)).
- `touch-action: none` on `phem-sortable` handles, no text selection during a drag (`[data-phem-sorting]`), the drop marker (`[data-drop]::after`), and the hole and the gap of the `gap` marker (`[data-sortable-hole]`, `[data-sortable-gap]`).

To restyle them:

- The toast, modal and drop-marker rules are wrapped in `:where()`, so any rule in your app wins. A toast part that has a `class` attribute gets none of the default toast styles, so Tailwind utilities in a cascade layer style it cleanly.
- For `phem-c`, `phem-suspense` and `.phem-error`, use a more specific selector or load your CSS after `phem.css`.
