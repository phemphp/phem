# Phem

## Project status

This project has no release yet. We are still designing it, so the public API can change at any time.

- Do not keep backward compatibility when you refactor. Rename, move, or remove classes, methods,
  options, and syntax when this makes the design better.
- Do not add deprecation layers, aliases, or shims for old names.
- Update all callers, tests, examples, and docs in the same change.

## Repository layout

The repository root is the `phem/phem` Composer package (`src/`, `config/`, `templates/`,
`assets/`, `examples/`, `bin/phemc`). The compiler (`compiler/`), the editor support (`editors/`),
the docs (`docs/`), the docs website (`website/`, with the Components pages of the Base UI
components), the starter app (`starter/`) and the Docker dev image (`docker/`) live in the same repository, so one change can
update all of them. `.gitattributes` keeps them out of the Composer dist (except `docs/ui.md`, the
guide of the components).

### Base UI components

The Base UI components (styled with Tailwind CSS v4) are in `src/Ui/` (namespace `Phem\Ui`). Their
theme is `assets/ui/theme.css`, their examples are in `examples/ui/` (namespace
`Phem\Ui\Examples`), their doc and guide is `docs/ui.md`, their render tests are in `tests/Ui/`,
their browser tests are in `e2e/tests/BaseUi/`, and their gallery is the Components pages of the
website (`website/src/pages/ui/`). The old `phem/ui-base` package and repository are replaced.

- The components use only the public API of phem: the components, the controllers and their
  documented attributes. The core (`src/` except `src/Ui/`, `config/`, `templates/`,
  `assets/dist/`, `compiler/`, `editors/`) never uses a class, a file or a selector of `src/Ui/`.
  The tests of `compiler/` use their own fixture packages. `tests/ArchitectureTest.php` checks the
  PHP code.
- A missing behavior goes into the core (a controller, a component), not into a component of
  `src/Ui/`.
- A change of a controller or of a core component that changes a component of `src/Ui/` changes
  the component, its examples, its tests and `docs/ui.md` in the same change.
- Run `make test-ui` after a change in `src/Ui/` or `examples/ui/`, and
  `make test-e2e ARGS="tests/BaseUi"` (the browser tests of the examples, `e2e/tests/BaseUi/`)
  after a change that a real browser must check.

### Starter app

`starter/` is the app of `composer create-project phem/starter`. `release.sh` publishes it to the
phemphp/starter repository after each release, so change it only here.

- The app requires the last released version of `phem/phem`: its code must work with that version
  until the next release.
- A change of the public API, of the Flex recipe or of the components that it uses changes the
  starter in the same change. Run `make test-starter` after it.
- `docs/quickstart.md` describes what the app shows. Change them together.

### Client

The sources of the client are in `assets/src/`. A page loads the minified files of `assets/dist/`,
which `make assets` builds (`assets/build.js`).

- Never edit a file of `assets/dist/`. Run `make assets` after a change in `assets/src/`, and commit
  `assets/dist/` in the same change: a release has the files of its tag. CI fails when they are not
  up to date. For a merge conflict in `assets/dist/`, merge `assets/src/` and run `make assets`.
- `make test-js` tests the sources. `make test-e2e` builds the client and tests the minified files.
- A new controller goes in `assets/package.json`. A module that an app imports goes in
  `PUBLIC_MODULES` of `assets/build.js`: the other modules are not files of `assets/dist/`, or their
  name can change.

## Docs

Update the docs in `docs/` in the same change when you add a feature or change a behavior. This
includes a new option, attribute, event, syntax or command, a changed default, and a bug fix that
changes what a user sees or can rely on. Find the doc that describes the behavior and change it,
or add a new doc when no doc covers it. Do not report the work as done while the docs show the old
behavior.

The docs in `docs/` are plain Markdown: GitHub, the website and LLMs read the same files. Do not
add frontmatter or MDX to them. A new doc must also go in `website/src/navigation.ts`, or the
website build fails. Run `make docs-build` after a change in `docs/` or `website/`. Run
`make docs-test` after a change in the sandbox of the docs (`website/sandbox/`,
`website/src/sandbox/`, `website/public/sandbox/`).

Write and review the docs with the `write-docs` skill (`.claude/skills/write-docs/SKILL.md`). The
prose of `docs/` is exempt from the ASD-STE100 rule: write natural, conversational English there.

## Changelog

Always add an entry to `CHANGELOG.md` in the same change, for the same changes as in "Docs". Put
it at the top of the `## Unreleased` section. Do not report the work as done without it.

## Feature discussions

Always show usage examples when we discuss a feature: a TODO item, a design, a proposal, or a
change that you made.

- Show the `.phem` code that an app or a package writes.
- Show the result: the rendered HTML, and the compiled Twig when the compiler changes.
- Show the config (`config/packages/phem.yaml`) when the feature adds an option.
- Use the real output of the tests or the snapshots when it exists.

## Design

Use the SOLID principles in all new and changed code. Follow the patterns that the code already has:

- **Single responsibility:** give each class one job. For example, `UrlQuery` keeps the query
  string, `BoundValues` sets the bound inputs, and `ComponentMetadata` reads the attributes. Put
  new behavior in a new class when it does not fit the job of an existing class.
- **Open/closed:** add behavior with a new implementation of an interface (for example a
  `HandlerMiddleware`, a `PathValueConverter`, or a `ComponentRenderer`). Do not add a new
  `if`/`match` case to a class for each new kind of thing.
- **Liskov substitution:** an implementation must keep the contract of its interface: the same
  input types, return types, exceptions, and side effects.
- **Interface segregation:** keep interfaces small. Make a new interface for a new role. Do not
  add methods to an existing interface that only some implementations need.
- **Dependency inversion:** get dependencies in the constructor. Use an interface when there is
  more than one implementation, or when a test must replace it. A default value
  (`= new ComponentMetadata()`) is correct for a stateless helper.

Do not add an abstraction that has no second use or no test need. Simple code is better than an
unused interface.

## Code style

Use blank lines to show the steps of a method. Keep the statements of one step together, and put
one blank line between two steps:

- Put a blank line after the guard clauses (an early `return`, `continue` or `throw`).
- Put a blank line between the setup of the values and the loop or the call that uses them.
- Always put a blank line after a block (`if`, `foreach`, `for`, `while`, `switch`, `try`). Do
  not add it when the closing `}` is followed by `else`, `catch`, `finally`, or the end of the
  enclosing block.
- Put a blank line before a block when it is a different step from the statements before it. An
  empty value that the loop fills (`$items = [];`) stays directly above the loop.
- Put a blank line before the last `return`.
- Put the comment of a step directly above the first line of the step, after the blank line.

Do not add a blank line in a short method where all the statements do one step. Do not add a
blank line at the start or at the end of a block.

```php
public function detached(Node $markup): string
{
    $tree = new Tree(detached: true);
    $tree->begin();

    // Its own pass, inside the pass of the page.
    $pass = $this->pass;
    $this->pass = ++$this->passes;

    try {
        $html = $this->within($tree, fn (): string => $this->markup->html($markup));
    } finally {
        $this->pass = $pass;
    }

    if (1 === preg_match('/<phem-c[\s>]/', $html)) {
        $this->notDetached('a component of this page', true);
    }

    return $html;
}
```

## Tests

Run the tests after each change in the core library (`src/`, `config/`, `templates/`, `assets/`),
before you report the work as done:

- Run `make test` from the root of the repository. It runs the static checks (`make lint`),
  the JS tests (Vitest), the e2e tests (Playwright PHP in Chromium), the tests of the Tree-sitter
  grammar, cargo test and PHPUnit.
- After a change of the markup syntax in `compiler/crates/phemc-syntax`, change the Tree-sitter
  grammar (`editors/tree-sitter-phem/grammar.js`) too, and run `make test-grammar`. It parses all
  the valid `.phem` files of the repository.
- Run `make lint` after a change of PHP or Rust code (`make test` runs it too): PHPStan, the code
  style and Clippy. Fix the code, and do not add an ignore or a baseline to make it pass. An
  exception needs a comment with its reason.
- For a fast check while you work, run PHPUnit in the dev image:
  `docker compose -f docker/compose.yaml run --rm dev vendor/bin/phpunit`. Run `make test` at the end.
- Run `make test-e2e` alone after a change that a real browser must check: the client
  (`assets/`), the morph, the events or the Mercure pushes. Add `ARGS="--filter Smoke"` for one
  test. The specs are in `e2e/tests/`, and their app is in `e2e/src/` (see `docs/contributing.md`).
- Report the result. If a test fails, show the output. A failed e2e test saves a screenshot and the
  HTML of each page in `e2e/var/failures/`.
- Do not write tests that depend on time. Wait for a state: `expect()`, `waitForFunction()`, or
  `waitForAnimations()` before you measure an element. Use a fixed wait (`usleep()`, a
  `setTimeout` promise) only to check that something does not happen, after a later event that
  proves the browser got that far. A test that fails only sometimes has a race: find it and fix
  it, do not run the test again until it passes.

## Editor plugins

The VS Code and PhpStorm plugins do not use the compiler source. They run a bundled build of the
language server (`editors/server/phem-lsp.wasm`). The user uses only the Marketplace versions of
the plugins.

- Never install a local build of a plugin in the editors of the user. Do not run
  `make vscode-install` or `make phpstorm-install`, do not run `code --install-extension` with a
  local `.vsix`, and do not copy a build into the PhpStorm plugins directory.
- `cargo test` (in `make test`) checks the language server. A local build of a plugin is not
  necessary to check a change.

### Plugin version

The Marketplace refuses a version that it already has. Increase the version of the VS Code
extension when you change it, so that the next publish works.

- A change in `editors/vscode/`, `editors/server/` or the language server in `compiler/` changes
  the extension.
- Get the published version:
  `npx --yes @vscode/vsce@4.0.0 show yceruto.phem --json | node -e 'let s="";process.stdin.on("data",d=>s+=d).on("end",()=>console.log(JSON.parse(s).versions[0].version))'`
- If `version` in `editors/vscode/package.json` is the published version, increase it. Increase
  the minor version (`0.5.0` → `0.6.0`) for a new feature or a changed behavior. Increase the
  patch version (`0.5.0` → `0.5.1`) for a bug fix only. If the version is already higher than
  the published version, do not change it: one release collects all the changes.
- Add a `## <version>` heading for a new version at the top of `editors/vscode/CHANGELOG.md`, and
  put each change under the heading of the version in `package.json`.
- Do not publish (see "Release").

The PhpStorm plugin has the same rule. A change in `editors/phpstorm/`, `editors/server/` or the
language server in `compiler/` changes the plugin.

- Get the published version (the plugin ID is `phem`):
  `curl -s 'https://plugins.jetbrains.com/plugins/list?pluginId=phem' | grep -o '<version>[^<]*' | head -n 1 | cut -c10-`
  The list starts with the newest version. It shows only the versions that JetBrains approved.
  0.1.0 is uploaded (https://plugins.jetbrains.com/plugin/36117-phem) and waits for the approval
  of the first version, so an empty result means 0.1.0: count it as published.
- If `pluginVersion` in `editors/phpstorm/gradle.properties` is the published version, increase
  it with the same minor and patch rules. If it is already higher, do not change it.
- Put each change under the `## <version>` heading of `pluginVersion` in
  `editors/phpstorm/CHANGELOG.md`. The build uses this section as the change notes, and it fails
  when the section is missing or empty.
- Do not publish (see "Release").

### Release

The users get a change in the editors only with a new release. The Marketplace version bundles
the old language server, so it shows the old diagnostics and completion until the next release.

- A change that changes the extension or the plugin (see the paths in "Plugin version") needs a
  release. One release collects all the changes since the last published version.
- When the editors change, only prepare the release: the versions and the changelogs of
  "Plugin version". Do not build, install or publish a plugin.
- At the end of the work, tell the user which plugin has a prepared release (compare the local
  version with the published version), and ask whether to publish it.
- The plugins are always published after the phem release (`release.sh`, see
  `docs/releasing.md`), so that the new language server goes with the new phem. The user runs
  `/release-editors` to publish. It needs a clean `main` that is pushed.
