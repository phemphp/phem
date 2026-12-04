# Contribute to Phem

This guide is for work on Phem itself: the runtime, the Base UI components, the compiler, and the editor support. It shows how to run the tests and the benchmark, build the editor plugins, and find your way around the repository. To publish a version, see [Release a version](releasing.md). To use Phem in an app, start with the [README](../README.md).

## Run the tests

You only need Docker. Run these commands from the root of the repository:

```sh
make test      # the JS tests, the e2e tests, the checks of the Base UI components, the browser tests of their demo, the Claude Code plugin tests, the grammar tests, cargo test and PHPUnit
make eval-agents  # real Claude Code sessions with the plugin, scored with phemc (uses your Claude account)
make test-e2e  # only the e2e tests: Chromium and the e2e app (e2e/)
make test-grammar  # only the tests of the Tree-sitter grammar (editors/tree-sitter-phem/)
make test-ui   # only the phemc check of the Base UI components and their examples, and the retrieval eval
make test-demo # only the browser tests of the demo of the Base UI components (demo/)
make bench     # the benchmark of the client/server flow (bench/run.php)
make shell     # a shell in the dev image: phemc (built from compiler/), cargo, composer, PHPUnit
make vscode    # the VS Code extension for .phem files (editors/vscode/phem-<version>.vsix)
make phpstorm  # the PhpStorm plugin for .phem files (needs Java 21 and Gradle)
```

The dev image lives in `docker/` and contains FrankenPHP (PHP 8.5), Composer, and the Rust toolchain. Its entrypoint builds `phemc` from the mounted `compiler/` before each command. For a faster PHPUnit run while you work, use `docker compose -f docker/compose.yaml run --rm dev vendor/bin/phpunit`.

The `Tests` workflow of GitHub Actions (`.github/workflows/tests.yaml`) runs PHPUnit on PHP 8.5 one time with Twig 3 and one time with Twig 4, and one time on PHP 8.6 with Symfony 8.2. PHPUnit shows the deprecations of Symfony too (`ignoreSuppressionOfDeprecations` in `phpunit.xml.dist`), and the Symfony 8.2 run fails on a deprecation (`--fail-on-deprecation`). To run PHPUnit with Twig 4 on your machine, install it in the dev image first: `composer require --no-update "twig/twig:^4.0@beta" && composer update twig/twig -W`. Do not commit this change to `composer.json`.

## Test in a real browser

The e2e tests check the client and the server together in Chromium: the events, the morph, and the pushes of the Mercure hub. They use [Playwright PHP for Symfony](https://github.com/playwright-php/playwright-symfony), so the specs are PHPUnit tests. Playwright sends the requests of the browser to the kernel of the e2e app, in the process of PHPUnit, so the app needs no web server. Only the Mercure hub runs as a server, because an `EventSource` needs a long response. `PwaTest` also uses a real server: the e2e app on port 8001 (`e2e/public/index.php` in `e2e/Caddyfile`), because the browser fetches the script of a service worker with no route of Playwright.

Run them with Docker, from the root of the repository:

```sh
make test-e2e
make test-e2e ARGS="--filter Smoke"
```

The `e2e` service of `docker/compose.yaml` builds `e2e/Dockerfile`: the dev image with Node.js and the Chromium of Playwright. `e2e/bin/test` installs the Composer packages of `e2e/` and the importmap, writes the pages of the Base UI examples, builds their Tailwind CSS, removes the data and the failures of the last run, starts the hub of `e2e/Caddyfile` on `localhost:3000`, and runs PHPUnit. The app compiles its `.phem` sources with the `phemc` of `compiler/` (`PHEMC_BIN` of the image).

The e2e app is a Symfony project in `e2e/`, with its own `composer.json`. It requires this checkout of `phem/phem` with a Composer path repository:

```text
e2e/src/Kernel.php       the kernel: a Phem\Test\TestKernel, with the services of the pages
e2e/src/Ui/              the .phem pages: /counter, /guestbook/{room}, /transactional/{room}, /chat/{room}, /chat-switch/{prefix}
e2e/src/BaseUi/          the pages of the Base UI examples, /base-ui/{family}: bin/base-ui-pages writes them (not in git)
e2e/config/              phem.yaml (the hub), playwright.yaml (the hosts of the kernel), framework.yaml, tailwind.yaml
e2e/assets/              app.js, base-ui.js and styles/base-ui.css (the pages of the Base UI examples), controllers.json (the importmap of importmap.php)
e2e/tests/               the specs: SmokeTest.php, FeedTest.php, and E2eTestCase.php (the base class)
e2e/tests/BaseUi/        the specs of the Base UI examples, and BaseUiTestCase.php (their base class)
e2e/var/                 the phemc output, the SQLite file of the pages, the hub log, the failures of the last run
```

A spec extends `E2eTestCase`. `visit()` opens a page in the first browser, and `visitInNewBrowser()` opens a page as another user, with its own cookies. `waitForStream()` waits until an `EventSource` of the page is open, so the page gets the pushes of the hub:

```php
namespace App\Tests;

use function Playwright\Testing\expect;

final class GuestbookTest extends E2eTestCase
{
    public function testSignShowsUpInTheOtherBrowser(): void
    {
        $alice = $this->visit('/guestbook/lobby');
        $bob = $this->visitInNewBrowser('/guestbook/lobby');
        $this->waitForStream($bob);

        $alice->getByLabel('Message')->fill('Hello');
        $alice->locator('#sign')->click();

        expect($bob->locator('#entries li'))->toHaveText('Hello');
    }
}
```

To add a page, add a `.phem` file in `e2e/src/Ui/`, and register its services in `Kernel::configureContainer()`. Keep the data of a page in the SQLite file of `App\Database`, as `App\Guestbook` does, and give each test its own room or key: the tests of a run share the file. When a test fails, `e2e/var/failures/` gets a screenshot and the HTML of each page.

Run the suite in the `e2e` service only. It has the Mercure hub, its keys, `PHEMC_BIN` and the Chromium of Playwright, and the e2e app needs all of them. For a shell with these tools, for example to run `bin/console debug:router` in `e2e/`, use the `e2e` service and not `make shell`:

```sh
docker compose -f docker/compose.yaml run --rm e2e sh
```

## Work on the Base UI components

The [Base UI components](ui.md) are in `src/Ui/` (namespace `Phem\Ui`), their theme is `assets/ui/theme.css`, and their examples are in `examples/ui/` (namespace `Phem\Ui\Examples`). The `extra.phem` key of `composer.json` gives the three paths and the guide (`docs/ui.md`) to phemc.

The components use only the public API of phem: the components, the controllers and their documented attributes. The core (`src/` except `src/Ui/`, `config/`, `templates/`, `assets/dist/`, `compiler/`) never uses a class, a file or a selector of `src/Ui/`. A missing behavior goes into the core (a controller, a component), not into a component of `src/Ui/`.

- **Render tests**: `tests/Ui/` (PHPUnit). Their kernel (`tests/Ui/Kernel.php`) compiles `src/Ui/` as the components of the root package, and `tests/Ui/app/src/` as the app.
- **Examples**: each example is one use case of base-ui.com. Give it a docblock: its title, then the text of its section on base-ui.com. The text of the title before the first colon is the name of the example (`Close confirmation: a close with a text asks first.`). The docblock of the hero example (`DialogHeroDemo`) starts with the description of the component on base-ui.com. `make test-ui` checks the examples and runs the retrieval eval of the search (`tests/Ui/retrieval.yaml`).
- **Browser tests**: `e2e/tests/BaseUi/` tests the examples with their Tailwind CSS and their controllers, in Chromium: `make test-e2e ARGS="tests/BaseUi"`. The page of a family (`/base-ui/dialog`) has a region for each example of `examples/ui/Dialog.phem`. The hero example (`DialogHeroDemo`) is the region "Demo", and another example has its name: `$page->getByRole('region', ['name' => 'Close confirmation'])`. `e2e/bin/base-ui-pages` writes these pages from the examples of `phemc examples`.
- **Components pages**: the website has a page for each family of examples, `/ui/dialog/` for `examples/ui/Dialog.phem`. `make sandbox` writes their data with phemc to `website/public/sandbox/build/ui.json`: the parts and their props (`phemc components`), and the docblock and the source of each example (`phemc examples`). The description of a family is the first paragraph of the docblock of its hero example (`DialogHeroDemo`). The build also renders each example to a static page (`ui/<example>.html`, with the layout `website/sandbox/ui/Preview.phem`) with the Tailwind CSS of `website/sandbox/app/assets/styles/ui.css` and all the controllers of phem. The page shows it in an iframe, so the example works with no PHP. An example that sends events (a handler, a bound field or a poll in its HTML) needs PHP: its static preview stays inert until the reader clicks **Run the example**. The sandbox then runs the same page with php-wasm, with the phemc output of all the previews (`examples/ui.json`, the sandbox example `ui`). `make docs-test` checks a static preview and an example with events (`website/tests/ui.spec.ts`).
- **Demo**: the gallery of the examples (`demo/`), a Symfony app that requires phem from the repository (a Composer path repository). `make test-demo` runs its browser tests (`demo/tests/`) in the e2e image. A failed test saves a screenshot and the HTML of the page in `demo/var/failures/`.

```sh
make demo        # the gallery on http://localhost:8100 (FrankenPHP, production image)
make demo-watch  # the same gallery in the dev environment, restarted after each change
```

The demo runs in its own production image (`demo/etc/Dockerfile`, with its `Caddyfile` and PHP settings): FrankenPHP in worker mode, `APP_ENV=prod`. The image builds phemc from `compiler/`. The image copies `demo/.env.local` (not in git) with the `APP_SECRET` of the demo. `make demo` writes it with a random secret when it is missing. Rebuild the image after each change (`make demo` does it).

While you work on a component or a controller, run `make demo-watch`. It serves the same gallery with the `watch` stage of `demo/etc/Dockerfile`: FrankenPHP in worker mode, `APP_ENV=dev`, on a bind mount of the repository. `demo/etc/watch` reloads the demo after each change:

- **`.phem` files** (the demo and the components): `phemc watch` rebuilds them and restarts FrankenPHP
- **PHP classes and config files** (the demo and the components): the `watch` options of the worker restart the workers
- **Controllers and CSS** (`assets/`): AssetMapper serves the new file on the next request, and `tailwind:build --watch` rebuilds the CSS

Stop `make demo` first: both use port 8100.

## Measure a change to the client/server flow

`make bench` runs the pages of `tests/Fixtures/app` (and its bench pages in `src/Ui/Bench/`) the way a browser sends their events. It prints the median server time, the bytes of each request and response, the requests per step, and the writes to the state cache.

The time includes no network, so one extra request means one extra round trip in a real browser. Run the benchmark before and after a change to the client/server flow, and put both tables in the pull request.

## Try a change in a browser

Create an app as in [Getting started](quickstart.md), then require your checkout of this repository with a Composer path repository.

## Add a live example to the docs

The docs website runs an example in the browser of the reader, with no server. The reader sees the `.phem` files of the example in tabs and clicks **Run the example**. The site then starts PHP 8.5 in the browser with [php-wasm](https://github.com/WordPress/wordpress-playground/tree/trunk/packages/php-wasm), and shows the app of the example in an iframe. The events work as in a real app: a service worker sends the requests of the iframe to PHP. The reader cannot edit the files.

An example is the code blocks of one doc with the same `sandbox` name. Each block is a complete `.phem` file, and its `title` is the path of the file in `src/`:

````md
```php title="src/Ui/Counter.phem" sandbox="counter"
<?phem
...
```
````

GitHub ignores the `sandbox` name. On the website, the sandbox comes after the last block of the example. The files of `website/sandbox/app/src/` complete each example: `Ui/Layout/Document.phem` (the document of the pages) and `Ui/HomePage.phem` (the page at `/`). A block with the same path replaces the file, and a later block of the example replaces an earlier one. The sandbox opens `/`, so the example needs a page at `/`, or it uses the default home page. A block can be in a list item, but not in a blockquote.

`make sandbox` builds the sandbox into `website/public/sandbox/build/`, and `make docs`, `make docs-build` and `make docs-test` run it first. It installs the Composer packages of the sandbox app (`website/sandbox/app/`, a single-file Symfony app that uses your checkout of `phem/phem`), compiles its assets, compiles each example with phemc, and renders the page `/` of each example. An example that doesn't compile or render stops the build. The website checks each example against the output of `make sandbox`: a missing or old example stops `make docs-build`, and `make docs` shows a warning.

`make docs-test` runs the browser tests of the website (`website/tests/`, Playwright) on a build of the site: they run the example of the quickstart and click its counter. Run it after a change in the sandbox. The browser code is in `website/src/sandbox/`, and the service worker is `website/public/sandbox/sw.js`.

## Build and install the editor support

`make vscode` and `make phpstorm` build the editor plugins. `cargo test` checks the language server, so you don’t have to install a build to check a change. To try a local build in your own editors, run `make vscode-install` or `make phpstorm-install`, then reload the VS Code window and restart PhpStorm. The users get a change in the editors only with a new release on the marketplaces, after the phem release (see [Release a version](releasing.md)).

The language server knows the PHP built-in functions and classes from the stub files in `compiler/crates/phemc-lsp/stubs/`. `make lsp-stubs` generates them again from the `STUBS_REF` tag of JetBrains/phpstorm-stubs. To add a PHP extension, add it to `EXTENSIONS` in `stubs/generate.php` and to `STUBS` in `src/stubs.rs`, then run `make lsp-stubs`. Do not edit the stub files by hand.

To give Claude Code the compiler diagnostics after each edit, run `make lsp` and start `claude --plugin-dir editors/claude-code`. In an app, the Claude Code plugin runs `vendor/bin/phemc lsp` instead.

The editors use the Phem language server (`phemc lsp`). For what each editor supports, and for the features of the server, see [Use Phem in your editor](editors.md). To build and change a plugin, see these READMEs:

- [editors/vscode/README.md](../editors/vscode/README.md), and [editors/vscode/DEVELOPMENT.md](../editors/vscode/DEVELOPMENT.md) to build it
- [editors/phpstorm/README.md](../editors/phpstorm/README.md)
- [editors/zed/README.md](../editors/zed/README.md)
- [editors/tree-sitter-phem/README.md](../editors/tree-sitter-phem/README.md), the Tree-sitter grammar
- [editors/claude-code/README.md](../editors/claude-code/README.md)

## Find your way around the repository

The repository root is the `phem/phem` Composer package. The compiler, editor support, docs, docs website and demo live in the same repository, and `.gitattributes` keeps them out of the Composer dist:

```text
src/ config/ templates/  phem/phem (Composer): PhemBundle, Renderer, Twig extension, controllers,
                     route loader, Doctrine transaction runner, console commands
src/Ui/              the Base UI components (Phem\Ui), with their theme in assets/ui/ and their examples in examples/ui/
assets/              the phem Stimulus controller (a Symfony UX package for AssetMapper)
bin/phemc            the phemc launcher: downloads the binary of the release on the first run
tests/               PHPUnit tests of the package (assets/tests/: the Vitest tests of the controller)
e2e/                 the e2e tests in Chromium (Playwright PHP) and their Symfony app: `make test-e2e`
demo/                the gallery of the Base UI components and its browser tests: `make demo`, `make test-demo`
bench/               the benchmark of the client/server flow: `make bench`
compiler/            Rust workspace: phemc-syntax, phemc-twig-scan, phemc-analyze, phemc-codegen, phemc-fmt, phemc-lsp, phemc-cli
docker/              the dev image (Dockerfile, compose.yaml, entrypoint.sh): `make test`, `make shell`
editors/server/      the Node launcher of the language server (phem-lsp.wasm: `make lsp`)
editors/vscode/      VS Code extension: .phem syntax highlighting (TextMate grammar) and the language server
editors/phpstorm/    PhpStorm plugin: the same grammar and language server
editors/zed/         Zed extension: the language server
editors/tree-sitter-phem/  the Tree-sitter grammar of the .phem files (`make test-grammar`)
editors/claude-code/ Claude Code plugin: the language server, the MCP server, the skills and the check hook (`make test-claude-code`)
docs/                the docs, as plain Markdown (GitHub, the website and LLMs read the same files)
website/             the docs website (Astro): `make docs`, `make docs-build`, and its sandbox: `make sandbox`, `make docs-test`
release.sh           releases a version: runs and watches the release workflows, publishes the release
install.sh           downloads the phemc binary of the latest release (install.ps1 on Windows)
```
