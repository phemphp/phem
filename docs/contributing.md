# Contribute to Phem

Use this guide to work on Phem's runtime, Base UI components, compiler or editor integrations. To build an app, start with the [quickstart](quickstart.md). To publish a version, see the [release guide](releasing.md).

## Run the Tests

Run `make test` from the repository root for the full suite. The tests run in Docker. For a smaller change, choose the target that covers it.

```sh
make test      # the static checks, the JS tests, the e2e tests (with the browser tests of the Base UI examples), the checks of the Base UI components, the Claude Code plugin tests, the grammar tests, cargo test and PHPUnit
make lint      # only the static checks: PHPStan, the code style and Clippy
make eval-agents  # real Claude Code sessions with the plugin, scored with phemc (uses your Claude account)
make assets    # the minified client (assets/dist/) from its sources (assets/src/)
make test-e2e  # only the e2e tests: Chromium and the e2e app (e2e/)
make test-grammar  # only the tests of the Tree-sitter grammar (editors/tree-sitter-phem/)
make test-ui   # only the phemc check of the Base UI components and their examples, and the retrieval eval
make test-starter  # an app created from starter/ with your checkout: its tests, its server and its page
make bench     # the benchmark of the client/server flow (bench/run.php)
make bench-browser  # the browser benchmarks in Chromium (e2e/tests/Bench/)
make fuzz      # broken .phem files for the compiler, the formatter and the language server
make shell     # a shell in the dev image: phemc (built from compiler/), cargo, composer, PHPUnit
make vscode    # the VS Code extension for .phem files (editors/vscode/phem-<version>.vsix)
make phpstorm  # the PhpStorm plugin for .phem files (needs Java 21 and Gradle)
```

The development image in `docker/` includes FrankenPHP (PHP 8.5), Composer and Rust. It rebuilds `phemc` from `compiler/` before each command. To run just PHPUnit, use the following command.

```sh
docker compose -f docker/compose.yaml run --rm dev vendor/bin/phpunit
```

### What CI Runs

The [Tests workflow](../.github/workflows/tests.yaml) runs PHPUnit on PHP 8.5 with Twig 3 and Twig 4, and on PHP 8.6 with Symfony 8.2.

PHPUnit reports Symfony deprecations through `ignoreSuppressionOfDeprecations` in `phpunit.xml.dist`. The Symfony 8.2 job also uses `--fail-on-deprecation`, so a single deprecation fails that run.

To test with Twig 4 locally, run this command inside the development image.

```sh
composer require --no-update "twig/twig:^4.0@beta" && composer update twig/twig -W
```

Don't commit that change to `composer.json`.

The same workflow runs the client's Vitest tests, and checks that `assets/dist/` is [up to date](#change-the-client). It also runs the [end-to-end tests](#test-in-a-real-browser) in Chromium, in the image that `make test-e2e` uses. It splits them over four jobs, and `e2e/bin/shard` picks the test files of each one, so a new test file needs no setup. To run what a job ran, for example `E2E (2/4)`, pass its files to `make test-e2e`:

```sh
make test-e2e ARGS="$(e2e/bin/shard 2/4 | xargs)"
```

When a job fails, download its `e2e-failures-<number>` artifact from the workflow run: it has the screenshot and the HTML of each page of the failed tests.

A pull request runs this workflow when it changes the package, the client, the compiler, the Base UI examples or the tests themselves. A change only in `docs/` or `website/` doesn't run it.

The [Static checks workflow](../.github/workflows/static.yaml) runs the checks of `make lint`: PHPStan (`phpstan.dist.neon`), php-cs-fixer (`.php-cs-fixer.dist.php`) and Clippy, where each warning is an error. Run `composer cs-fix` in the development image to fix the code style. The Clippy rules that the compiler doesn't follow are in `compiler/Cargo.toml`, each with its reason. CI uses a fixed Rust version for Clippy, so `make lint` can show a warning that CI doesn't show yet. To update the version, change `RUST_VERSION` in the workflow.

The [Components workflow](../.github/workflows/components.yaml) runs the checks of `make test-ui`. It also runs when you only change `docs/`: the search ranks the docs next to the components, so a new section can push a component out of the top 20.

The [Starter workflow](../.github/workflows/starter.yaml) runs `tests/starter.sh`, as `make test-starter` does, on the oldest and the newest PHP version. It also runs each week, because the starter app has no lock file: a new version of a dependency can break it with no change here.

The [Grammar workflow](../.github/workflows/grammar.yaml) runs `make test-grammar` when you change the Tree-sitter grammar or any `.phem` file. If it says that a valid file doesn't parse, the grammar is missing that syntax: add it to `editors/tree-sitter-phem/grammar.js`, then follow [the grammar's README](../editors/tree-sitter-phem/README.md) to generate the parser again.

## Test in a Real Browser

The end-to-end tests exercise events, DOM updates and Mercure pushes in Chromium. They use [Playwright PHP for Symfony](https://github.com/playwright-php/playwright-symfony), so you write them as PHPUnit tests.

Playwright routes requests directly to the test app's kernel inside PHPUnit. The Mercure hub runs separately for long-lived `EventSource` connections. Some tests open the app on a real server, port 8001: `PwaTest` because the browser fetches service workers outside Playwright's routing, and the tests of streamed answers and parallel requests (such as `AsyncTest` and `LoadsTest`) because the kernel takes one request at a time. See `e2e/Caddyfile`.

```sh
make test-e2e
make test-e2e ARGS="--filter Smoke"
```

`make test-e2e` runs in the `e2e` service of `docker/compose.yaml` (the dev image plus Node.js and Playwright's Chromium). `e2e/bin/test` installs the e2e app's packages, writes the Base UI example pages, builds their Tailwind CSS, clears the last run's data and failures, starts the hub on `localhost:3000`, and runs PHPUnit. The app compiles its `.phem` files with the `phemc` built from `compiler/` (`PHEMC_BIN` in the image).

The e2e app is a Symfony project in `e2e/` with its own `composer.json`. It requires this checkout of `phem/phem` through a Composer path repository:

```text
e2e/src/Kernel.php       the kernel: a Phem\Test\TestKernel, with the services of the pages
e2e/src/Ui/              the .phem pages: /counter, /guestbook/{room}, /transactional/{room}, /chat/{room}, /chat-switch/{prefix}
e2e/src/BaseUi/          the pages of the Base UI examples, /base-ui/{family}: bin/base-ui-pages writes them (not in git)
e2e/config/              phem.yaml (the hub), playwright.yaml (the hosts of the kernel), framework.yaml, tailwind.yaml
e2e/assets/              app.js, base-ui.js and styles/base-ui.css (the pages of the Base UI examples), agent.js (the page of the agent bridge), controllers.json (the importmap of importmap.php)
e2e/tests/               the specs: SmokeTest.php, FeedTest.php, and E2eTestCase.php (the base class)
e2e/tests/BaseUi/        the specs of the Base UI examples, and BaseUiTestCase.php (their base class)
e2e/var/                 the phemc output, the SQLite file of the pages, the hub log, the failures of the last run
```

### Write a Spec

A spec extends `E2eTestCase`. `visit()` opens a page in the first browser, `visitInNewBrowser()` opens one as another user with its own cookies, and `waitForStream()` waits until the page's `EventSource` is open, so it receives the hub's pushes:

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

To add a page, add a `.phem` file in `e2e/src/Ui/` and register its services in `Kernel::configureContainer()`. Keep a page's data in the SQLite file of `App\Database`, like `App\Guestbook` does, and give each test its own room or key: all tests in a run share that file.

When a test fails, `e2e/var/failures/` gets a screenshot and the HTML of each page.

Wait for a state, never for a time. `expect()` retries for 5 seconds until the page matches (`expect($locator)->withTimeout(15_000)` waits longer; PHP silently ignores a `['timeout' => …]` argument on the assertion), and `waitForFunction()` waits for any condition you can write in JavaScript. For the end of an open, a close or a move, call `waitForAnimations()` on the element before you measure it. A fixed wait (`usleep()`, a `setTimeout` promise) passes on your machine and fails on a busy CI runner. Keep it only to check that something *doesn't* happen, and wait first for a later event that proves the browser got that far (see `PrefetchTest`).

Each run gets its own `e2e/var/` inside its container (sessions, database, compiled sources, cache), so two runs can go at the same time. Only `e2e/var/failures/` and the Tailwind CLI in `e2e/var/tailwind/` are on your machine.

Run the suite only in the `e2e` service: it has the Mercure hub, its keys, `PHEMC_BIN` and Chromium. For a shell with these tools (to run `bin/console debug:router` in `e2e/`, for example), use the `e2e` service, not `make shell`:

```sh
docker compose -f docker/compose.yaml run --rm e2e sh
```

## Change the Client

The client's source is in `assets/src/`: the `phem` controller, the optional controllers, the modules they share, and `phem.css`. Browsers get the minified files in `assets/dist/`, so build them after each change and commit both directories together:

```sh
make assets
```

`assets/dist/` is in git because Composer installs a release straight from its tag. CI builds it again and fails if your commit has something else. If a merge conflicts in `assets/dist/`, resolve `assets/src/` and run `make assets` again.

`make test-js` tests the source. `make test-e2e` builds the client first and tests the minified files, so you don't need to run `make assets` before it.

The build (`assets/build.js`) puts everything the `phem` controller needs on every page in two files: `phem_controller.js`, and `phem_shared.js` for the modules that the optional controllers use too. Each optional controller has its own file, and so does any other module that several of them share. The exception is the few small helpers in `HELPERS` (`assets/build.js`): they go in `phem_shared.js`, so they don't cost a request.

The optional controllers also work in an app that turned off `phem`, so a module in `phem_shared.js` can't import Turbo. The build stops if one does.

- **Add a controller:** add it to `assets/package.json`, with a `main` in `dist/`.
- **Load a rarely used part on demand:** add an `import()` and the markup that needs it to `assets/src/phem_on_demand.js`. The build gives the module its own file, as long as nothing else imports it statically. Whatever uses the part has to wait for it, and still work when the file doesn't load.
- **Let apps import a module:** add its name to `PUBLIC_MODULES` in `assets/build.js`, like `phem_agent`. Without that, the build can merge it into another file.

To debug readable code in your browser, copy the sources over the build (`cp assets/src/* assets/dist/`), then run `make assets` when you're done.

## Work on the Base UI Components

The [Base UI components](ui.md) live in `src/Ui/` (namespace `Phem\Ui`), their theme in `assets/ui/theme.css`, and their examples in `examples/ui/` (namespace `Phem\Ui\Examples`). The `extra.phem` key of `composer.json` points phemc at these three paths and at the guide (`docs/ui.md`).

> [!NOTE]
> The components use only Phem's public API: the components, the controllers and their documented attributes. The core (`src/` except `src/Ui/`, `config/`, `templates/`, `assets/dist/`, `compiler/`) never uses a class, file or selector of `src/Ui/`. If a component needs a missing behavior, add it to the core (a controller or a component), not to `src/Ui/`.

- **Docblocks** are the components' API docs, on the Components pages and in `phemc components`. A component's docblock explains how it works; it doesn't list what each prop does. Each prop gets one sentence of its own instead: the docblock of the `#[Prop]` property in a class, or a `@param` tag in a function's docblock (`@param ?Html $children The text of the title.`). Only the first sentence shows, so don't put a period and a space inside it.
- **Render tests** are in `tests/Ui/` (PHPUnit). Their kernel (`tests/Ui/Kernel.php`) compiles `src/Ui/` as the root package's components and `tests/Ui/app/src/` as the app.
- **Examples** each cover one use case from base-ui.com. Give each one a docblock: its title, then the text of its section on base-ui.com. The title's text before the first colon is the example's name (`Close confirmation: a close with a text asks first.`). The hero example's docblock (`DialogHeroDemo`) starts with the component's description from base-ui.com. `make test-ui` checks the examples and runs the search's retrieval eval (`tests/Ui/retrieval.yaml`).
- **Browser tests** in `e2e/tests/BaseUi/` test the examples with their Tailwind CSS and controllers: `make test-e2e ARGS="tests/BaseUi"`. A family's page (`/base-ui/dialog`) has a region per example of `examples/ui/Dialog.phem`. The hero example is the region "Demo"; the others use their name: `$page->getByRole('region', ['name' => 'Close confirmation'])`. `e2e/bin/base-ui-pages` writes these pages from `phemc examples`.

### The Components Pages

The website has a page for each family of examples: `/ui/dialog/` for `examples/ui/Dialog.phem`. The family's description is the first paragraph of its hero example's docblock.

`make sandbox` writes their data to `website/public/sandbox/build/ui.json`: the parts, their props and each prop's description (`phemc components`), and each example's docblock and source (`phemc examples`). It also renders each example to a static page (`ui/<example>.html`, with the layout `website/sandbox/ui/Preview.phem`), with the Tailwind CSS of `website/sandbox/app/assets/styles/ui.css` and all of Phem's controllers. The website shows that page in an iframe, so the example works without PHP. `website/sandbox/app/assets/ui.js` lets dialogs, popups and toasts in the iframe extend over the whole window.

An example that sends events (a handler, a bound field or a poll) needs PHP. Its static preview stays inert until the reader clicks **Run the example**; then the sandbox runs the same page with php-wasm, using the phemc output of all previews (`examples/ui.json`, the sandbox example `ui`). `make docs-test` checks a static preview and an example with events (`website/tests/ui.spec.ts`).

To see the components in a browser while you work, run `make docs`. It builds the sandbox and serves the website on http://localhost:4321, with the Components pages at `/ui/`. The previews are static build files, so after you change a component, an example, the theme or a controller, run `make sandbox` again and reload.

## Measure a Change to the Client/Server Flow

`make bench` runs the pages of `tests/Fixtures/app` (and its bench pages in `src/Ui/Bench/`), and a table of orders made of the Base UI components (`tests/Ui/app/src/Bench.phem`), the way a browser sends their events. It prints the median server time, the bytes of each request and response, the requests per step, and the writes to the state cache.

The time includes no network, so one extra request means one extra round trip in a real browser.

These scenarios cover the pages that get slow first:

| Scenario | What it shows |
|---|---|
| `/bench/rows` | A list of components whose HTML has different lengths. With 10 times more rows, the time should be about 10 times longer. |
| `/many-tags` | A lot of the page's own markup next to one long component. It should take a few milliseconds. |
| `/many-boundary` | An `<ErrorBoundary>` that drops 1,600 components, because the last child throws. It should be faster than a page that shows them. |
| `/bench/orders` | A checkbox, a badge and a menu in each row. A click changes only the title, so the size of its response should be the same for 50 and 200 rows. |

Run the benchmark before and after a change to the client/server flow, and put both tables in the pull request.

`make bench-browser` measures what the user waits for in a real browser: it runs the benchmarks in `e2e/tests/Bench/` in Chromium, with the e2e app and its Mercure hub.

`BoardBench` moves a card on a board of 10, 34 and 68 cards, each with an actions menu, a context menu and an alert dialog. It prints the median of the event requests (the event and any refresh of its own push), the morph events, the long animation frames, and the time from the click until the page is done with the event and its push.

`ListBench` refreshes a page with a list of 200 and 1,000 rows that don't change. It prints the size of the answer, the morph events, the time from the click until the page is done, and how much of that time comes after the answer. That last part is the client's work to keep the rows.

Run them before and after a change to the client, the morph or the pushes. To run just one, pass its name: `make bench-browser ARGS="--filter ListBench"`. The benchmarks aren't part of `make test-e2e`.

## Test the Compiler with Broken Files

People type in a `.phem` file while the language server reads it, so most files it sees are incomplete. A broken file must give diagnostics, never a crash or an endless loop.

`make fuzz` checks this. For one minute, it takes the `.phem` files of the repository, breaks them at random places, and gives them to the compiler, the formatter and the language server. Run it after a change to the parser, the formatter or the language server:

```sh
make fuzz
make fuzz ARGS="--seconds=600"
```

The command fails when it finds one of these problems:

- The compiler or the formatter panics, or takes more than a second for one file.
- The formatted file doesn't parse, or a second run of the formatter changes it again.
- The language server stops, or doesn't answer a request in 20 seconds.

It prints each kind of problem once, with the shortest file that shows it (`var/fuzz/problem-1.phem`). If the run itself stops or hangs, the files that it was testing are in `var/fuzz/running-<number>.phem`.

The first line of the output has the seed of the run. Pass it to get the same broken files in the same order, as long as the repository has the same `.phem` files: `make fuzz ARGS="--seed=1"`. When you fix a problem, add its smallest form as a test, because the next run breaks the files in other places.

## Try a Change in a Browser

Create an app as in [Getting started](quickstart.md), then require your checkout of this repository with a Composer path repository.

## Change the Starter App

`starter/` is the app that `composer create-project phem/starter` creates. Change it here, not in the [phemphp/starter](https://github.com/phemphp/starter) repository: each release [replaces the content of that repository](releasing.md#run-the-release-script). It requires the last released version of `phem/phem`, and the release workflow updates that version.

Run `make test-starter` after a change. If you change the shop, check that the [quickstart](quickstart.md) still describes what the reader sees.

## Add a Live Example to the Docs

The docs website can run an example in the reader's browser, with no server. The reader sees the example's `.phem` files in tabs and clicks **Run the example**. The site then starts PHP 8.5 in the browser with [php-wasm](https://github.com/WordPress/wordpress-playground/tree/trunk/packages/php-wasm) and shows the app in an iframe. Events work as in a real app: a service worker sends the iframe's requests to PHP. The reader can't edit the files.

An example is every code block in one doc with the same `sandbox` name. Each block is a complete `.phem` file, and its `title` is the file's path in `src/`:

````md
```php title="src/Ui/Counter.phem" sandbox="counter"
<?phem
...
```
````

GitHub ignores the `sandbox` name. On the website, the sandbox appears after the example's last block.

The files in `website/sandbox/app/src/` complete each example: `Ui/Layout/Document.phem` (the pages' document) and `Ui/HomePage.phem` (the page at `/`). A block with the same path replaces the file, and a later block replaces an earlier one. The sandbox opens `/`, so give the example a page at `/` or it shows the default home page. A block can sit in a list item, but not in a blockquote.

### Build and Test the Sandbox

`make sandbox` builds the sandbox into `website/public/sandbox/build/`; `make docs`, `make docs-build` and `make docs-test` run it first. It installs the packages of the sandbox app (`website/sandbox/app/`, a single-file Symfony app that uses your checkout of `phem/phem`), compiles its assets, compiles each example with phemc, and renders each example's `/` page. An example that doesn't compile or render stops the build. The website checks each example against the output of `make sandbox`: a missing or outdated example stops `make docs-build`, and `make docs` shows a warning.

`make docs-test` runs the website's browser tests (`website/tests/`, Playwright) on a build of the site. They run the quickstart example and click its counter. Run it after a change in the sandbox. The browser code is in `website/src/sandbox/`, and the service worker is `website/public/sandbox/sw.js`.

## Build and Install the Editor Support

`make vscode` and `make phpstorm` build the editor plugins. `cargo test` checks the language server, so you don't need to install a build to check a change. To try a local build in your own editors, run `make vscode-install` or `make phpstorm-install`, then reload the VS Code window and restart PhpStorm. Users get editor changes only with a new Marketplace release, after the phem release (see [Release a version](releasing.md)).

The language server knows PHP's built-in functions and classes from the stub files in `compiler/crates/phemc-lsp/stubs/`. `make lsp-stubs` regenerates them from the `STUBS_REF` tag of JetBrains/phpstorm-stubs. To add a PHP extension, add it to `EXTENSIONS` in `stubs/generate.php` and to `STUBS` in `src/stubs.rs`, then run `make lsp-stubs`. Don't edit the stub files by hand.

To give Claude Code the compiler diagnostics after each edit, run `make lsp` and start `claude --plugin-dir editors/claude-code`. In an app, the Claude Code plugin runs `vendor/bin/phemc lsp` instead.

For what each editor supports and what the server does, see [Use Phem in your editor](editors.md). To build or change a plugin, see its README:

- [editors/vscode/README.md](../editors/vscode/README.md), and [editors/vscode/DEVELOPMENT.md](../editors/vscode/DEVELOPMENT.md) to build it
- [editors/phpstorm/README.md](../editors/phpstorm/README.md)
- [editors/tree-sitter-phem/README.md](../editors/tree-sitter-phem/README.md), the Tree-sitter grammar
- [editors/claude-code/README.md](../editors/claude-code/README.md)

## Find Your Way Around the Repository

The repository root is the `phem/phem` Composer package. The compiler, editor support, docs and docs website live in the same repository, and `.gitattributes` keeps them out of the Composer dist:

```text
src/ config/ templates/  phem/phem (Composer): PhemBundle, Renderer, Twig extension, controllers,
                     route loader, Doctrine transaction runner, console commands
src/Ui/              the Base UI components (Phem\Ui), with their theme in assets/ui/ and their examples in examples/ui/
assets/              the client (a Symfony UX package for AssetMapper): its sources in src/, and the minified files in dist/
bin/phemc            the phemc launcher: downloads the binary of the release on the first run
tests/               PHPUnit tests of the package (assets/tests/: the Vitest tests of the controller)
e2e/                 the e2e tests in Chromium (Playwright PHP) and their Symfony app: `make test-e2e`
starter/             the app of `composer create-project phem/starter`: `make test-starter`
bench/               the benchmark of the client/server flow: `make bench`
compiler/            Rust workspace: phemc-syntax, phemc-twig-scan, phemc-analyze, phemc-codegen, phemc-fmt, phemc-sources, phemc-knowledge, phemc-lsp, phemc-cli, phemc-fuzz (`make fuzz`)
docker/              the dev image (Dockerfile, compose.yaml, entrypoint.sh): `make test`, `make shell`
editors/server/      the Node launcher of the language server (phem-lsp.wasm: `make lsp`)
editors/vscode/      VS Code extension: .phem syntax highlighting (TextMate grammar) and the language server
editors/phpstorm/    PhpStorm plugin: the same grammar and language server
editors/tree-sitter-phem/  the Tree-sitter grammar of the .phem files (`make test-grammar`)
editors/claude-code/ Claude Code plugin: the language server, the MCP server, the skills and the check hook (`make test-claude-code`)
docs/                the docs, as plain Markdown (GitHub, the website and LLMs read the same files)
website/             the docs website (Astro): `make docs`, `make docs-build`, and its sandbox: `make sandbox`, `make docs-test`
release.sh           releases a version: runs and watches the release workflows, publishes the release
install.sh           downloads the phemc binary of the latest release (install.ps1 on Windows)
```
