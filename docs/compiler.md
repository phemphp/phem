# Compiler Reference

Use `phemc` to compile `.phem` files to PHP and Twig, rebuild on save or check and format files in CI. See [installation](installation.md#the-phemc-binary) for the binary and [deployment](deployment.md#build-for-production) for production builds.

## Build Pipeline

Run `vendor/bin/phemc build src` from your project root. By default, one command handles both steps.

1. The compiler checks the `.phem` files and writes PHP and Twig to `var/phem/`.
2. It runs `bin/console phem:warmup` to compile the generated templates into the Twig cache and prepare the router cache.

The app can then serve requests from the compiled files.

## `phemc` Commands

Run these commands from the directory that contains `bin/console`. Paths are relative to that directory. If you installed Phem with Composer, use `vendor/bin/phemc`.

| Command | Purpose |
|---|---|
| `phemc build <src>` | Compiles the sources, writes the output directory and warms up the Twig cache |
| `phemc watch <src>` | Rebuilds on save and updates open pages while preserving state. Can also restart a command. |
| `phemc check <src>` | Reports errors and warnings without writing files. Use `phemc check <file>` for one file or `phemc check -` for standard input. |
| `phemc fmt [<paths>]` | Formats the markup in `.phem` files. `--check` fails when a file isn't formatted |
| `phemc lsp` | Runs the language server on stdin/stdout |
| `phemc mcp` | Runs the Model Context Protocol (MCP) server on stdin/stdout, for coding agents |
| `phemc docs [<key>]` | Shows the docs for this version of Phem, or a package's guide |
| `phemc components [<name>]` | Lists the components of your app and its packages, or shows one |
| `phemc examples [<name>]` | Lists the packages' examples, or shows one example's code |
| `phemc search <query>` | Searches the docs, components and examples |

`phemc --help` lists the commands, `phemc <command> --help` lists a command's options, and `phemc --version` prints the version.

### `phemc build`

Compile your app and its packages, then warm up the Twig cache:

```sh
phemc build src
```

`src` is your app's source root. The command prints a summary on stderr:

```text
phemc: compiled 15 file(s), 24 template(s), 10 page(s); 43 file(s) changed, 0 warning(s) in 51 ms
phem: compiled 24 template(s) into the Twig cache in 250 ms
phem: dumped the router cache in 12 ms
```

| Option | Default | Effect |
|---|---|---|
| `--out <dir>` | `var/phem` | The output directory. Set `phem.build_dir` to the same path |
| `--php <bin>` | `php` | The PHP binary that runs the Twig warmup |
| `--no-warmup` | off | Skips `bin/console phem:warmup` after the build |
| `--no-xdebug` | off | Leaves `.xdebug/phem.map` as it is, whatever `PHEM_XDEBUG` says. Use it for a second build, like a test build, so it doesn't touch your app's map (see [Set breakpoints with Xdebug](debugging.md#set-breakpoints-with-xdebug)) |
| `--examples-of <package>` | none | Also compiles a package's examples (see [Help coding agents use the components](package-authoring.md#help-coding-agents-use-the-components)). Repeat it for more packages |

What to expect from a build:

- **Incremental**: it writes a file only when its content changed, so the Twig cache and OPcache stay valid. It deletes the output of removed source files and removed packages.
- **All or nothing**: if any file has an error, it prints the diagnostics and `phemc: build failed: 1 error(s), 0 warning(s)`, writes nothing, and exits with code 1.
- **Packages included**: it also compiles every installed package that sets `extra.phem.source` in its `composer.json` (see [Build the Composer packages](#build-the-composer-packages)). The summary counts them: `compiled 42 file(s) (2 package(s)), …`.
- **Warmup**: the warmup runs in the `APP_ENV` environment and also writes that environment's router cache (`var/cache/<env>/url_generating_routes.php`); the language server reads the `dev` one (see [`phemc lsp`](#phemc-lsp)). Without `bin/console` or `vendor/autoload.php`, the build skips the warmup and says so. A failed warmup exits with code 1. If the `router` service can't dump its cache (it doesn't implement `WarmableInterface`), the warmup says so and still succeeds.

In debug mode (`APP_ENV=dev`), Symfony rebuilds the container and routes when the manifest or a compiled page changes, so a new component, page or route doesn't need `cache:clear`.

#### Build Output Directory

The build writes your compiled app to `var/phem/` (or the `--out` directory):

```text
var/phem/
├── php/Ui/HomePage.php            the PHP code of HomePage.phem
├── php/vendor/acme/ui/…           the PHP code of a Composer package
├── templates/Ui/HomePage.0.twig   one Twig template for each markup literal
├── templates/vendor/acme/ui/…     the templates of a Composer package
├── manifest.php, manifest.json    components, pages and template line map
└── autoload.php                   requires all the compiled PHP files
var/cache/<env>/twig/              the Twig cache, filled by the warmup
var/cache/<env>/url_generating_routes.php   the router cache, written by the warmup
.xdebug/phem.map                   the .phem file of each compiled PHP file, for Xdebug (with PHEM_XDEBUG=1)
```

Each markup literal becomes `new \Phem\Element('Ui/HomePage.0.twig', [...])` in the PHP code, and its template's Twig name is `@phemc/Ui/HomePage.0.twig`. The manifest lists every component (kind, source, props, slots and `replaces` target), every page, and the `.phem` file and line of each template.

`var/phem/` isn't a cache. It holds your app's compiled code, it's the same in every environment, and only `phemc build` writes it. `cache:clear` and `rm -rf var/cache` leave it alone. Don't commit it.

Errors point back to your source. The compiled PHP keeps the `.phem` file's line numbers, and its first line names the source (`<?php /* compiled by phemc from src/Ui/Report/Tally.phem; do not edit */`). The manifest maps templates back to `.phem` lines, so the Symfony error page and the console show `src/<file>.phem` (or `vendor/<package>/…`) for an error in markup. With `PHEM_XDEBUG=1`, the build also writes `.xdebug/phem.map`, which lets a breakpoint in a `.phem` file stop in its compiled PHP (see [Set breakpoints with Xdebug](debugging.md#set-breakpoints-with-xdebug)).

#### Build the Composer Packages

`phemc build`, `check` and `watch` find packages through `installed.json` in Composer's directory inside your vendor dir (`vendor/composer/`, or the one set by `config.vendor-dir` in `composer.json` or `COMPOSER_VENDOR_DIR`). Every package with `extra.phem.source` compiles together with your app, in one build:

- **One manifest**: it holds the components of your app and of every package, so one package can use another's components (a theme can extend a base package).
- **Output paths**: a package compiles to `var/phem/php/vendor/<package>/` and `var/phem/templates/vendor/<package>/`. An app file with the same output path (under `src/vendor/<package>/`) is an error; rename or move one of them.
- **Skipped directories**: a root never reads another root's directory (like a test app at a package's root `.`), a Composer vendor dir, `node_modules` or `.git`.
- **Matching versions**: `phemc` compiles packages from source. A package requires `phem/phem`, which ships `phemc`, so Composer installs a compatible version.
- **Errors and warnings**: an error in a package stops the build and shows its path in `vendor/`, and so does an error in a package's template. A package's warnings are hidden, since your app can't fix them. Your own diagnostics about package components (an unknown prop, a missing slot) show as usual.
- **Duplicate components**: two packages declaring the same component is E014, and the message points to the other file.
- **Watch mode**: `phemc watch` also watches `vendor/composer/installed.json` and each package directory (for a package in development through a Composer path repository). See [`phemc watch`](#phemc-watch).

### `phemc watch`

Rebuild every time a `.phem` file changes, and update the open pages in your browser with their state (see [Hot Reload](hot-reload.md)). With `--exec`, it also starts your server after each successful build and restarts it after the next one:

```sh
phemc watch src --exec "frankenphp run --config Caddyfile"
```

It takes the `phemc build` options (`--out`, `--php`, `--no-warmup`, `--no-xdebug`, `--examples-of`) plus these:

| Option | Default | Effect |
|---|---|---|
| `--exec <cmd>` | none | A command to start after a successful build and restart after each later one, and after a change of a `.php` or `.twig` file. It runs with `sh -c` |
| `--hot <addr>` | `127.0.0.1:0` | The address of the hot reload stream. Port `0` takes the port of the last run when it's free |
| `--hot-url <url>` | from `--hot` | The origin the browser connects to, for Docker |
| `--no-hot` | | No hot reload stream. It can't go with `--hot`, `--hot-url`, `--assets` or `--code` |
| `--assets <dir>` | `assets` and `var/tailwind`, when they exist | A dir whose changes reload the stylesheets of the open pages (repeatable) |
| `--code <dir>` | `templates`, when it exists | A dir whose `.php` and `.twig` changes render the open pages again (repeatable) |

- **Watched files**: the `.phem` files in the source root, in each package root and in the `--examples-of` examples, plus `vendor/composer/installed.json`. After `composer require` or `composer update`, it reloads the package roots and rebuilds. A `.php` or `.twig` file in the source root or a `--code` dir doesn't rebuild: it restarts `--exec` (once a build has passed) and renders the open pages again. A file in an `--assets` dir only reloads their stylesheets.
- **Debounce**: after a change, it waits until nothing changes for 150 ms, then builds once.
- **Failed build**: it prints the diagnostics and `phemc: the previous build keeps running`, and doesn't restart the command, so your server keeps serving the last good build. If the first build fails, the command doesn't start until a build passes.
- **Missing roots**: a missing source root exits with an error. A wrong package root (a bad `extra.phem.source`) prints an error, and the watcher keeps watching your app and `installed.json` until you fix it.

With PHP-FPM or the Symfony local web server, you don't need `--exec`: the next request picks up the new build. FrankenPHP's worker mode keeps the old components in memory, so pass the server command to `--exec`: the watcher restarts it when a PHP class or a Twig template changes too.

The `phem/phem` Flex recipe creates a `.symfony.local.yaml` with `phemc watch`, so `symfony serve` runs it as a worker. If your app already has this file, [add the worker yourself](installation.md#start-the-watcher-with-the-server). Run `symfony server:log` to see its diagnostics:

```yaml
workers:
    phemc:
        cmd: ['vendor/bin/phemc', 'watch', 'src']
```

### `phemc check`

Report every diagnostic of your app and its packages without writing anything. It exits with code 1 when there's at least one error, which makes it a good CI step:

```sh
phemc check src
```

| Option | Default | Effect |
|---|---|---|
| `--format <format>` | `text` | `text` prints the diagnostics on stderr; `json` prints them on stdout, for editors and other tools |
| `--src <dir>` | from `composer.json` | Your app's source root, when the argument is a file or `-` (see [Find the Source Root](#find-the-source-root)) |
| `--stdin-path <file>` | none | With `-`: the text on stdin replaces this file. Without it, the text is treated as a new file |
| `--examples-of <package>` | none | Also checks a package's examples |

Pass a `.phem` file instead of the source root to check just that file. The command still compiles the whole project, so imports and components from other files resolve, but it only shows that file's diagnostics. Pass `-` to check text from stdin, like a file an agent wants to check before saving it:

```sh
phemc check src/Ui/HomePage.phem
cat draft.phem | phemc check - --stdin-path src/Ui/HomePage.phem
```

The summary then names the file: `phemc: checked src/Ui/HomePage.phem: 0 error(s), 0 warning(s)`. A file outside every source root counts as a new file of your app.

In the `text` format, each diagnostic shows its code, the `.phem` line and column, a label and a hint. The command ends with `phemc: checked 15 file(s): 1 error(s), 0 warning(s)`:

```text
E011

  × `<Profile>` has no prop `persn`
    ╭─[src/Ui/Scientist/ScientistPage.phem:16:22]
 15 │         <div>
 16 │             <Profile persn={{ user }} />
    ·                      ─────
 17 │         </div>
    ╰────
  help: its props are: person
```

The `json` format uses the same exit code:

```sh
phemc check src --format json
```

```json
{"files": [{"file": "src/Ui/Scientist/ScientistCard.phem", "diagnostics": [{"severity": "error",
  "code": "E010", "message": "unknown component `<Avatr>` (resolved to `App\\Ui\\Scientist\\Avatr`)",
  "label": null, "help": "declare `#[Component] function Avatr()` in a .phem file, or check the `use` imports",
  "start": {"line": 30, "character": 13}, "end": {"line": 30, "character": 18}}]}]}
```

The JSON fields follow Language Server Protocol (LSP) conventions:

- **`file`**: the path from the project root. Files without diagnostics aren't listed
- **`severity`**: `error` or `warning`
- **`label`**, **`help`**: the span's label and the hint, or `null`
- **`start`**, **`end`**: `line` starts at 0, and `character` counts UTF-16 code units

Both formats leave out hints, and warnings from Composer packages. Package errors stay in.

#### Find the Source Root

When you check one file and don't pass `--src`, `phemc` takes the source root from `autoload.psr-4` in your `composer.json`. That matters when your app has more than one source root, like one directory per kernel:

```json
"autoload": {
    "psr-4": {
        "Admin\\": "apps/admin/src/",
        "App\\": "src/"
    }
}
```

Each of these directories is a build of its own (`phemc build apps/admin/src`, `phemc build src`), so a file compiles with the components of its own directory:

```sh
phemc check apps/admin/src/Dashboard/DashboardPage.phem   # compiles apps/admin/src
phemc check src/Ui/HomePage.phem                          # compiles src
```

`src/` counts too, even when it isn't in `autoload.psr-4`, because `.phem` files don't need Composer's autoloader. A directory inside another one (`"App\\Admin\\": "src/Admin/"`) is part of the outer directory's build. A file outside these directories uses `src`, or the first PSR-4 directory when there's no `src/`. Pass `--src` to pick the source root yourself.

`phemc mcp` and the language server use the same rule for each file. `phemc components`, `phemc search` and the MCP lists read every one of these directories that has `.phem` files.

### `phemc fmt`

Format the markup in your `.phem` files. PHP code stays as you wrote it:

```sh
phemc fmt src
```

It prints `Formatted <path>` for each file it changes. Pass `.phem` files or directories; with no path, it formats `src`. It skips `vendor/`, `var/` and `node_modules/` inside directories.

| Option | Default | Effect |
|---|---|---|
| `--check` | off | Writes nothing. Prints `<path> is not formatted` for each file it would change, and fails if there's one |
| `--indent <N\|tab>` | `4` | The indent unit: 1 to 16 spaces, or `tab` |

Use `--check` in CI:

```sh
phemc fmt --check src
```

```text
src/Ui/TodoList.phem is not formatted
phemc: 1 of 12 files are not formatted. Run `phemc fmt src`.
```

A file that doesn't parse stays as it is: the command shows its error, as `phemc check` does, formats the others, and exits with code 1. It also exits with code 1, without writing anything, when a path doesn't exist, a file isn't a `.phem` file, or the `--indent` value is invalid.

Editors get the same formatting from the language server (see [Use Phem in your editor](editors.md#what-the-language-server-does)).

#### Formatting Rules

- **Indentation**: each markup line gets the base indent plus one unit per depth. The base indent is the indent of the line where the literal starts (usually the `return` line), and it isn't changed. Children of an element, a fragment, or a Twig block branch go one level deeper. Closing tags, `{% else %}`, `{% elseif %}` and `{% end... %}` sit at their opening's depth, except the closing tag of kept content (below), which stays as written. Blank lines get no indent.
- **Twig delimiters**: one space inside `{{ }}` and `{% %}`, so `{{x}}` becomes `{{ x }}` and `{%if a%}` becomes `{% if a %}`. This applies to spreads (`{{ ...props }}`) and attribute values (`id={{ x }}`) too. `-` and `~` modifiers stay against their delimiter (`{{- x -}}`). Padding that contains a line break, and an empty `{{ }}`, stay as written.
- **Attributes**: one space between the tag name and each attribute on the same line, and none before `>`. Line breaks between attributes stay. A continuation line goes one level deeper than its element, and a `>` or `/>` on its own line sits at the element's depth. Spaces around `=` stay.
- **Self-closing tags**: one space before `/>`, so `<input/>` becomes `<input />`.
- **Blank lines**: consecutive blank lines in markup collapse into one. Blank lines in PHP code, Twig expressions and kept content stay.
- **Line breaks**: the formatter never adds a line break and only removes them by collapsing blank lines. The compiled PHP keeps the formatted file's line numbers, so the Xdebug map stays correct after the next build.
- **Kept as written**: the text within a line (only leading whitespace changes, and trailing spaces on text lines go away); the content of `<pre>`, `<textarea>`, `<script>` and `<style>` (their start tag still formats); `{% verbatim %}`; HTML and Twig comments; quoted attribute values; the code of a Twig expression or tag (its first line moves with the indent, the following lines don't); and the body of a Twig block that captures its text, such as `{% set x %}`, `{% trans %}`, `{% apply %}` (its filter gets the text with its whitespace: `nl2br`, `markdown_to_html`) and extension tags. Only `if`, `for`, `with`, `autoescape`, `block`, `embed`, `cache`, `guard`, `sandbox`, `macro` and `spaceless` get their body formatted.
- **Nested markup**: a markup literal inside a Twig expression formats from the indent of its own start line.

> [!NOTE]
> The formatter re-indents an element's text. HTML collapses that whitespace, except in `<pre>`, `<textarea>`, or an element styled `white-space: pre` in CSS. The formatter can't see your CSS, so put text whose whitespace matters in a `<pre>`.

Before:

```php
#[Component]
function TodoList(array $items, bool $compact = false): Node {
  $count = \count($items);
    return <section   class="todos">
  <h2>Todos ({{count}})</h2>
          {%if items is empty%}
      <p>Nothing to do.</p>
  {%else%}
    <ul>
    {%- for item in items -%}
           <li  class="todo" data-id={{item.id}}>{{item.title}}</li>
    {%- endfor -%}
    </ul>


  {%endif%}
      <input type="checkbox"
  name="compact"
          checked={{compact}}/>
      <pre>
  keep   this
      </pre>
    </section>;
}
```

After `phemc fmt`:

```php
#[Component]
function TodoList(array $items, bool $compact = false): Node {
  $count = \count($items);
    return <section class="todos">
        <h2>Todos ({{ count }})</h2>
        {% if items is empty %}
            <p>Nothing to do.</p>
        {% else %}
            <ul>
                {%- for item in items -%}
                    <li class="todo" data-id={{ item.id }}>{{ item.title }}</li>
                {%- endfor -%}
            </ul>

        {% endif %}
        <input type="checkbox"
            name="compact"
            checked={{ compact }} />
        <pre>
  keep   this
      </pre>
    </section>;
}
```

### Docs and Components for Coding Agents

`phemc docs`, `phemc components`, `phemc examples` and `phemc search` give a coding agent the docs of the installed Phem version, plus the components, examples and guides of your app and its packages. For their options and output, see [Command reference](ai-agents.md#command-reference).

### `phemc mcp`

`phemc mcp` runs the Model Context Protocol (MCP) server on stdin/stdout for coding agents. It takes `--project <dir>` (default `.`), the project root, and `--src <dir>`, your app's source root. Without `--src`, it finds the source roots in `composer.json` (see [Find the Source Root](#find-the-source-root)): `phem_check` compiles a file with its own root, and the lists read all the roots. For the tools and each agent's setup, see [Connect a coding agent to the MCP server](mcp-server.md).

### `phemc lsp`

`phemc lsp` runs the language server on stdin/stdout. It has no command-line options; the editor passes two initialization options, `sourceDir` (empty by default: the source roots of `composer.json`, see [Find the Source Root](#find-the-source-root)) and `buildDir` (default `var/phem`). To set up your editor and see what the server does, read [Use Phem in your editor](editors.md).

## Diagnostic Codes

```text
E011

  × `<Profile>` has no prop `persn`
```

Codes starting with `E` are errors and stop the build. `W` codes are warnings and don't. `H` codes are hints: only editors show them, often with a quick fix, and `phemc build` and `phemc check` leave them out.

| Code | Meaning |
|---|---|
| E001–E006 | Syntax: an unclosed or mismatched tag, a void element that isn't self-closed (E004, quick fix in editors), more than one root, or an open tag other than `<?phem` (`<?php`, the old `<?phpm`, `<?phemx`) |
| E010–E015 | An unknown component (E010, quick fix in editors; also a function without `#[Component]`, or an unknown `replaces` target); an unknown or missing prop; children or a slot the component doesn't accept; a slot passed twice (as a prop and a `<Card.footer>` tag, or as two tags); a slot tag outside its component's tag; the old slot syntax `<Card:footer>` (E013, quick fix in editors); a duplicate component (also one named after a built-in like `Phem\Root`, or an enum declared in two files); or a required context with no provider above the component |
| E016, E017 | A replacement (`#[Component(replaces: ...)]`) that doesn't accept a prop or slot of the original, requires one the original doesn't, or declares one of the original's `Bound` props with another type. Also: a replacement in a package, a second replacement of the same component, a component replacing itself, replacing a replacement, a page or a built-in, a page replacing a component, or a `replaces` value that isn't `Name::class` or a string (`self::class` included) |
| E018 | A literal value for a backed enum prop that isn't one of its cases (`variant="big"`, `level="03"`, an empty value or a bare attribute), when the enum is declared in a `.phem` file, or a `layout` of `<Image>` that isn't `constrained`, `fixed` or `full-width` |
| E020 | A call to a hook function (`Phem\useState`, …). Phem keeps state in `#[Component]` classes, and gives a stable id with `#[Id]` |
| E030–E033 | An undefined variable in markup; markup in an unsupported expression (including a prop that isn't an `Html` slot); an invalid attribute; or an invalid `phem:bind` (not a `#[State]` property, not a form field, a type that can't hold the field's value, an `aria-invalid` on the field, or a text in a bound `<textarea>` whose `Bound` prop isn't optional) |
| E040–E047 | A class component without `render()`; a readonly `#[State]` property; a `#[Prop]` property that isn't public, or is static or `#[State]`; a second `#[Prop(rest: true)]` property, or one whose type doesn't accept an array; a `#[Context]` or `#[Provide]` type that isn't a single class, interface or enum (or a `#[Context]` property that's static, readonly, a prop or state); `#[Component]` on an abstract class; `mount` or `render` passed as a handler (`onClick={{ mount }}`); or a handler call whose arguments don't fit the method (too many, one for an `Event` or `Reply` parameter, a named one, or a literal of the wrong type) |
| E050, E052, E053 | `export default` (not PHP; use `#[Page]`); Symfony's `#[Route]` on a function (use `#[Page]`) or on a class that isn't a component; `#[Broadcast]` on something that isn't a page or component, on an error page, or on a page's method; or `#[Broadcast(handlers: false)]` on a page, a function component, a method, or a class with `#[Broadcast]` on a handler |
| E056 | A page (class or function) or an error page used as a tag |
| E057 | `#[BroadcastKey]` on a static property, on a constructor parameter, on a property that isn't a `#[Prop]` or `#[State]` in a component with `#[State]`, on a page, or in a component with no `#[Broadcast]` on itself or on a handler |
| E058 | `#[Validated]` on a function, or on a handler of a component with no non-static `#[State]` property of type `Phem\Validation` (one from a trait or parent class counts); or a component with more than one `Validation` property |
| E059, E060 | `#[ErrorPage]` on a class (error pages are functions), or in a package (only the app has error pages). See [Error pages](error-pages.md) |
| E061 | An invalid `phem:error`: not a `#[State]` property or `Bound` prop; a component with no `Validation` property; an element with an `id`, content or `phem:bind`; a void element; or a component tag whose component has no `id` prop or no `children` |
| E062 | A class name in markup with a case or constant the enum doesn't have (`OrderStatus.Canceled`), or `cases()` on a component, when the enum is declared in a `.phem` file. See [Classes in markup](syntax.md#classes-in-markup) |
| E063 | `path()` or `url()` on a class or function that isn't a page with a route (`path(Card)`, or an error page) |
| E064 | A class name in markup used anywhere other than `Class.NAME`, `Class.cases()` or `path(Page)`, like `{{ OrderStatus }}` or `OrderStatus.from('paid')` |
| E065 | An invalid `phem:feed`: not a `Feed` property of the class component (a function component, a local variable hiding the property, a property of another type, or an expression); a `Feed` property that isn't public, or is static, readonly, promoted or nullable, or has `#[State]`, `#[Prop]`, `#[Path]`, `#[Header]` or `#[Context]`; on a component tag or a `<Dynamic>`; on an element with an `id`, a spread, `phem:bind` or `phem:error`; or a feed element that renders more than once (in a `{% for %}` loop, inside a feed item, or a second element for the same feed) |
| E066 | Invalid content in a `phem:feed` element: anything other than one `{% for item in feed %}` loop over the feed; a loop over another value; a loop with `{% else %}` or a key (`{% for key, item in feed %}`); an item that isn't exactly one element (text, a Twig output or tag, or two elements); an item element with an `id`; or an item that reads `loop` or renders a component tag |
| E067 | A call to a private method in a class's markup. Twig only calls public methods |
| E068 | A class or function named with a PHP reserved name that PHP can't declare: a reserved word (`Switch`, `List`, `Match`, `Default`, `Function`), or, for a class, a type name (`String`, `Int`, `Null`) |
| E069 | A component tag inside `<Head>`, which accepts only `<title>`, `<meta>` and `<link>`. Put the tags in the `<Head>`, or the `<Head>` in the component |
| E070 | Symfony's `#[Cache]` (`Symfony\Component\HttpKernel\Attribute\Cache`) with `public: true`, `smaxage` or `target` on a page (class or function), unless it has `noStore: true`. Use Phem's `#[Cache]` (see [Cache Pages in an HTTP Cache](caching.md)), or keep the private directives |
| E071 | Phem's `#[Cache]` and Symfony's `#[Cache]` on one page. Phem's sets the whole `Cache-Control` header, so keep one of them |
| E072 | More than 100 elements, fragments and Twig blocks inside each other in one markup. Move a part of the markup to a component |
| E073 | `#[Path]`, `#[Prop]`, `#[State]`, `#[Url]` or `#[Header]` on a parameter of a function or a method. They mark properties, so a promoted constructor parameter is fine. A page function gets a route value in the parameter with its name, without an attribute (see [Read route values](pages.md#read-route-values)) |
| E074 | `#[Async]` on a method the page can't call that way: a function, a static method, `mount()`, `render()` or the constructor, or a method with `#[On]` or `#[Validated]`. Call the slow method from a normal handler with `$reply->then()` (see [Hand over the result](events.md#hand-over-the-result)) |
| E075 | An `#[Async]` handler assigns a `#[State]` property. Another event can change the state while it runs, so give the value to a method with `$reply->then($this->show(...), $value)`, and change the property there |
| W002–W003 | A list item without a `key`, or an event the browser doesn't send (`onMouseEnter`) |
| W004 | `#[Page]`, `#[ErrorPage]`, `#[Route]`, `#[Component]`, `#[State]`, `#[Prop]`, `#[Path]`, `#[Header]` (only with no import of another `Header`), `#[Context]`, `#[Provide]`, `#[Broadcast]`, `#[BroadcastKey]` or `#[Validated]` without its `use` import (`Phem\Attribute\...`, `Symfony\Component\Routing\Attribute\Route`). Quick fix in editors |
| W005 | A `<title>` outside `<Head>`, `<svg>` and a document's `<head>`. Put a page title in a `<Head>`: `<Head><title>Home</title></Head>`. A `<title>` directly in `<head>` is the document's default title |
| W006 | `phem:debounce`, `phem:throttle`, `phem:prevent` or `phem:lock` on an element with no handler; `phem:key` without `onKeyDown` or `onKeyUp`; `phem:poll` without `onPoll`, or `onPoll` without `phem:poll`; or `phem:modal` on anything but a link with an `href` |
| W007 | `phem:live` on an element without `phem:bind` |
| W008 | A `render()` or function component that isn't pure: it reads a constructor service, a static property, a superglobal, the clock or a random value (see [Keep `render()` pure](components.md#keep-render-pure)) |
| H001 | A variable that just copies a property for the markup (`$rows = $this->lines;`), since the markup can read the property directly. The quick fix removes the copy and uses the property name in the markup. A copy that holds an older value of the property isn't flagged (see [Read the properties in the markup](components.md#read-the-properties-in-the-markup)) |
| H002 | An unused `use` import. The editor fades it, and the quick fix removes the import (or just the name in a group use like `use function App\Ui\{Avatar, Layout};`). A name counts as used in PHP code, a PHPDoc tag (`@param list<Card> $cards`), a component tag (`<Card />`, `<Card.footer>`) or markup's Twig code (`path(TeamPage)`, `Status.Draft`), but not in a string (`'App\Ui\Card'`) or a fully qualified name (`\App\Ui\Card`). **Organize Imports** removes every unused import in the file (see [Editor support](editors.md)) |

## Static Analysis (PHPStan)

PHPStan can't read `.phem` files, because markup isn't PHP. Point it at the compiled PHP in `var/phem/php/` instead: it's plain PHP with the same line numbers as your `.phem` files. Exclude the compiled packages, which your app can't change:

```yaml
# phpstan.dist.neon
parameters:
    level: 8
    paths:
        - src
        - var/phem/php
    excludePaths:
        - var/phem/php/vendor
```

Run `phemc build src` first (`phemc build src --no-warmup` in CI). PHPStan only reads `.php` files, so it skips the `.phem` files in `src/`. Given this `.phem` file:

```php
#[Component]
function Tally(array $items): Node {
    $n = count($items);
    return <p id="count">{{ n }}</p>;
}
```

`phemc` writes this PHP, on the same lines:

```php
#[Component]
function Tally(array $items): Node {
    $n = count($items);
    return new \Phem\Element('Ui/Report/Tally.0.twig', ['n' => $n]);
}
```

PHPStan reports the compiled file's path with the `.phem` line (shown here with `--error-format=raw`). Fix the error at that line in the `.phem` file named on the compiled file's first line:

```text
var/phem/php/Ui/Report/Tally.php:12:Function App\Ui\Report\Tally() has parameter $items with no value type specified in iterable type array.
```

PHPStan doesn't see two things:

- **Expressions in markup** (`{{ name == current }}`), because they're Twig. `phemc check` checks the variables, components and props in markup.
- **Variables that may be undefined at the markup**. `phemc` writes them as `$name ?? null`, and the template gets `null`.

`phemc` writes a plain `$name` when the variable is always defined at the markup: a parameter, a loop variable inside its loop, or an assignment in an earlier statement (including every branch of an `if` with an `else`, or of a `try` and its `catch`). Elsewhere, like an alternative-syntax block (`if (...): ... endif;`) or after a `goto` label, it writes `$name ?? null`. If PHPStan then reports `nullCoalesce.variable`, assign the variable in a statement before the markup.

php-cs-fixer, PHP_CodeSniffer and Rector don't work on `.phem` files, and changes to the compiled PHP don't flow back to the source.

## Console Commands

`PhemBundle` adds two Symfony console commands that work on the compiled output:

| Command | Effect |
|---|---|
| `bin/console phem:warmup` | Compiles the `phemc` templates into the Twig cache and dumps the router cache. `phemc build` runs it unless you pass `--no-warmup` |
| `bin/console phem:render [path]` | Prints the HTML of the page at `path` (`/` by default) without a server. It exits with code 1 when the response isn't successful, and doesn't catch errors, so the console shows them with their `.phem` location |

`bin/console debug:router` lists the routes of your pages and their events (`phem_event.*`).

## Build Directory Configuration

The compiler reads no config file; its options are the command-line options above. The bundle finds the output through the `build_dir` option, which must match `--out`:

```yaml
# config/packages/phem.yaml
phem:
    build_dir: '%kernel.project_dir%/var/phem'
```

`build_dir` defaults to `%kernel.project_dir%/var/phem`, the same directory as the `--out` default. If you move the output, set both.
