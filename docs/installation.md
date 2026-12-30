# Install and Configure Phem

Phem requires PHP 8.4 or later, Symfony 7.4 or 8.x, and Twig 3.31.1+ or 4.x. For a new app, start with the [quickstart](quickstart.md): one command creates an app where all of this is set up.

In an existing Symfony app, run this command from the project root.

```sh
composer require phem/phem
```

If Symfony Flex asks to run the Phem recipe, answer `y`.

## What the Install Sets Up

The Flex recipe and `PhemBundle` set up the app for you.

| Where to look | What you'll find |
|---|---|
| `config/bundles.php` | Flex enables `PhemBundle`. |
| `src/Ui/` | `HomePage.phem` serves `/`. `Layout/Document.phem` wraps each page. |
| `.symfony.local.yaml` | `symfony serve` [starts `phemc watch src`](#start-the-watcher-with-the-server). |
| `assets/controllers.json` | The [Phem controller](#client-assets) sends events to Symfony and updates the page. |
| `config/routes.yaml` | `routing.controllers` also loads [page routes](pages.md#load-the-routes-of-the-pages). |
| `config/preload.php` | [OPcache can preload compiled components](deployment.md#turn-on-the-opcache-preload) in production. |

On first use, `vendor/bin/phemc` downloads [the compiler](#the-phemc-binary). By default it reads `src/` and writes to `var/phem/`. Create [`config/packages/phem.yaml`](configuration.md) only if you need to change a default.

## Start the Watcher With the Server

Flex adds a `phemc` worker to `.symfony.local.yaml`, and creates the file if your app doesn't have one. With this worker, `symfony serve` also compiles your `.phem` files when you save them:

```yaml title=".symfony.local.yaml"
workers:
    phemc:
        cmd: ['vendor/bin/phemc', 'watch', 'src']
```

Add the worker yourself if your file has no `workers:` key, or if you installed Phem before its recipe could change an existing file. `composer recipes:update` doesn't add it.

Without the Symfony CLI, run `vendor/bin/phemc watch src` next to your server.

## When Flex Skips the Recipe

If the starter files are missing, Flex may have skipped the recipe. This can happen when Composer runs with `--no-interaction`. To allow community recipes and run Phem's recipe again, use the following commands.

```sh
composer config extra.symfony.allow-contrib true
composer recipes:install phem/phem --force
```

Flex records skipped recipes as installed, so you need `--force` to run this one again. The `allow-contrib` setting applies to **all** community recipes in this project. In CI, set it before installing Phem if you want Flex to run those recipes without prompting.

## Install Without the `--webapp` Skeleton

A bare Symfony project needs AssetMapper to load the client with an import map. The `--webapp` skeleton already includes it.

```sh
symfony new my-app
cd my-app
composer require symfony/asset-mapper phem/phem
```

Phem installs StimulusBundle as a dependency.

## The `phemc` Binary

Composer users can run `vendor/bin/phemc` directly. The first run downloads the binary for the installed version of `phem/phem`, checks its SHA-256 against `phemc-checksums.txt` and saves it alongside the script. Composer removes the old binary when it updates the package.

For a standalone installation, use the script for your platform.

| Platform | Script | Default destination | Override |
|---|---|---|---|
| Linux or macOS | `install.sh` | Current directory | `$BIN_DIR` |
| Windows | `install.ps1` | Your home directory's `.phem` folder | `$env:PHEMC_INSTALL` |

Prebuilt binaries cover Linux (`x86_64`, `aarch64`), macOS (`arm64`, `x86_64`) and Windows (`x86_64`). On any other platform, or for a development version of `phem/phem` with no release, build it from source:

```sh
cargo build --release --manifest-path compiler/Cargo.toml -p phemc-cli
```

To download from a mirror, set `PHEMC_DOWNLOAD_URL` to the base URL of the release assets (`https://github.com/phemphp/phem/releases/download` by default).

## Client Assets

Phem ships a Stimulus controller and `phem.css` as a Symfony UX package. AssetMapper exposes them under `phemjs`. The controller uses your app's copies of Stimulus and Turbo.

The files are already minified, so you don't need a build step or a minifier for them. The `phem` controller loads two files, about 33 KB with gzip. Your server compresses it, as [the Caddyfile](deployment.md#run-the-app-in-worker-mode) does with `encode`.

Features that few pages need are separate files, and a page loads them only when it uses them:

| File | Loads when the page has | gzip |
|---|---|---|
| `phem_modal_route.js`, `phem_modal.js` | A [`phem:modal`](pages.md#open-a-page-in-a-modal) link | 3.5 KB |
| `phem_upload.js` | A file input, or an element with [`data-phem-upload`](forms.md#upload-a-large-file-in-chunks) | 1.8 KB |
| `phem_stream_targets.js` | A `phem:stream` element, for [`#[Streamed]`](events.md#stream-a-handlers-output) handlers | 1.2 KB |
| `phem_offline_queue.js` | [`data-phem-offline-queue-value`](failed-events.md#keep-the-events-of-an-offline-page-after-a-reload) on its root | 1.1 KB |

You don't need to configure anything. A page starts loading a file as soon as the markup shows up, including after an event. If the user is faster than the network, the click or the event waits for the file.

With [AssetMapper installed](#install-without-the---webapp-skeleton), check `importmap.php` for `@hotwired/stimulus` and `@hotwired/turbo`. Flex also enables the controller in `assets/controllers.json`.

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

In `assets/controllers.json`, add the controllers you need to the existing `@phem/phem` entry. For example, add `"popover": { "enabled": true, "fetch": "lazy" }` for popovers. See the [controller reference](controllers.md#controller-reference) for all available keys.

### What `phem.css` Styles

Most apps can keep the default stylesheet. If you're customizing it, these rules affect how your components look and behave.

| Element | Default behavior |
|---|---|
| `phem-c` | `display: contents` keeps the wrapper out of the layout. |
| `phem-suspense` | `display: block` lets a lazy fallback scroll into view. |
| `.phem-error` | Styles the [message for a failed event](failed-events.md). |
| `[data-phem-loading][hidden]` and `[data-phem-progress][hidden]` | `display: none !important` hides inactive indicators even if they set their own display style. |
| Toasts | Phem styles each part unless you give it a `class` attribute. |
| Dialogs | `overscroll-behavior: contain` keeps the page still while you scroll a modal. Phem also styles the [route modal](pages.md#open-a-page-in-a-modal), backdrop and close button. |
| Sortable lists | Handles use `touch-action: none`. Dragging disables text selection and shows where the item will land. |

The toast, modal and drop marker styles use `:where()`, so your selectors can override them. For `phem-c`, `phem-suspense` and `.phem-error`, use a more specific selector or load your CSS after `phem.css`.
