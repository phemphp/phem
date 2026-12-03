# Compiler reference: `phemc` commands, options and output

`phemc` is the Rust compiler that turns `.phem` files into PHP and Twig. This page lists the `phemc` commands (`build`, `check`, `watch`, `lsp`) with their options and defaults, the files the build writes, the diagnostic codes, static analysis of the compiled code, and the related Symfony console commands. To install Phem, see [Install and configure Phem](installation.md). For the production build, see [Deploy a Phem app](deployment.md#build-for-production).

## Build pipeline

A Phem application is a Symfony application with `PhemBundle`, and it needs two build steps before it can serve a page:

1. `phemc build` compiles the `.phem` files to PHP and Twig, in `var/phem/`.
2. `bin/console phem:warmup` compiles the generated Twig templates into the Twig cache and dumps the router cache.

`phemc build` runs step 2 for you. At runtime, nothing parses a `.phem` or a `.twig` source.

## `phemc` commands

Each command runs from the project root, the directory that contains `bin/console`. Paths in arguments and options are relative to it:

| Command | Purpose |
|---|---|
| `phemc build <src>` | Compiles the sources, writes the output directory and warms up the Twig cache |
| `phemc check <src>` | Reports the diagnostics and writes nothing. `phemc check <file>` and `phemc check -` check one file |
| `phemc fmt [<paths>]` | Formats the markup of the `.phem` files. `--check` fails when a file is not formatted |
| `phemc watch <src>` | Builds, then rebuilds on each change, and restarts an optional command |
| `phemc lsp` | Runs the language server on stdin and stdout |
| `phemc mcp` | Runs the Model Context Protocol (MCP) server on stdin and stdout, for coding agents |
| `phemc docs [<key>]` | Shows the docs of this version of Phem, or the guide of a package |
| `phemc components [<name>]` | Shows the components of the application and of the packages, or one component |
| `phemc examples [<name>]` | Shows the examples of the packages, or the code of one example |
| `phemc search <query>` | Searches the docs, the components and the examples |

`phemc --help` lists the commands, `phemc <command> --help` lists the options of one command, and `phemc --version` prints the version.

### `phemc build`

`phemc build` compiles the `.phem` files of the source directory and of the Composer packages, writes the output directory, and then runs the Twig warmup:

```sh
phemc build src
```

It prints a summary on stderr:

```text
phemc: compiled 15 file(s), 24 template(s), 10 page(s); 43 file(s) changed, 0 warning(s) in 51 ms
phem: compiled 24 template(s) into the Twig cache in 250 ms
phem: dumped the router cache in 12 ms
```

The `<src>` argument is the source root of the application, for example `src`. The command takes these options:

| Option | Default | Effect |
|---|---|---|
| `--out <dir>` | `var/phem` | The output directory. Set the `phem.build_dir` option to the same path |
| `--php <bin>` | `php` | The PHP binary that runs the Twig warmup |
| `--no-warmup` | off | Skips `bin/console phem:warmup` after the build |
| `--examples-of <package>` | none | Compiles the examples of a package too (see [Help coding agents use the components](package-authoring.md#help-coding-agents-use-the-components)). Give it again for more packages |

The build has these properties:

- **Incremental output**: it writes a file only when its content changed, so the Twig cache and OPcache stay valid. It deletes the output of a removed source file or a removed package
- **All or nothing**: when a file has an error, it prints the diagnostics and `phemc: build failed: 1 error(s), 0 warning(s)`, writes nothing, and exits with code 1
- **Composer packages**: it also compiles the `.phem` files of each installed package that sets `extra.phem.source` in its `composer.json` (see [Build the Composer packages](#build-the-composer-packages)). The summary then counts them: `compiled 42 file(s) (2 package(s)), …`
- **Warmup environment**: the warmup runs in the environment of `APP_ENV`. When the project has no `bin/console` or no `vendor/autoload.php`, the build skips the warmup and says so. A failed warmup exits with code 1. The warmup also writes the router cache of the environment (`var/cache/<env>/url_generating_routes.php`). The language server reads the router cache of the `dev` environment (see [`phemc lsp`](#phemc-lsp)). When the `router` service can't dump its cache (it doesn't implement `WarmableInterface`), the warmup says so and succeeds

In debug mode (`APP_ENV=dev`), Symfony rebuilds the container and the routes when the manifest or a compiled page changes, so a new component, page or route doesn’t need `cache:clear`.

### Build output directory

The build writes the compiled application to `var/phem/` (or the `--out` directory):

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
.xdebug/phem.map                   the .phem file of each compiled PHP file, for Xdebug
```

Each markup literal becomes `new \Phem\Element('Ui/HomePage.0.twig', [...])` in the PHP code, and its template has the Twig name `@phemc/Ui/HomePage.0.twig`. The manifest lists each component (its kind, source, props, slots and `replaces` target), each page, and the `.phem` file and line of each template.

`var/phem/` isn’t a cache. It holds the compiled code of the application, it’s the same for all environments, and only `phemc build` writes it. `cache:clear` and `rm -rf var/cache` leave it in place. Don’t commit it.

The compiled PHP keeps the line numbers of the `.phem` file, and its first line names the source (`<?php /* compiled by phemc from src/Ui/Report/Tally.phem; do not edit */`). Because the manifest maps each template back to its `.phem` file and line, the Symfony error page and the console show `src/<file>.phem` (or `vendor/<package>/…` for a package) for an error in markup. Because `.xdebug/phem.map` maps each compiled PHP file to its `.phem` file, a breakpoint in a `.phem` file stops in its compiled PHP (see [Set breakpoints with Xdebug](debugging.md#set-breakpoints-with-xdebug)).

### Build the Composer packages

`phemc build`, `check`, and `watch` find packages in `installed.json` in the Composer dir of your vendor dir (`vendor/composer/`, or the `config.vendor-dir` of `composer.json`, or `COMPOSER_VENDOR_DIR`). They compile the `.phem` files of each package with `extra.phem.source` together with your app, in one build. This affects your build in these ways:

- **One manifest**: The manifest has the components of your app and all packages, so a package can use another package’s components (a theme can extend a base package).
- **Output paths**: A package compiles to `var/phem/php/vendor/<package>/` and `var/phem/templates/vendor/<package>/`. An app file with the same output path (in `src/vendor/<package>/`) is an error, so rename or move one of the two files.
- **Skipped directories**: A root doesn’t read the directory of another root (a test app in the root `.` of a package), a Composer vendor dir, `node_modules`, or `.git`.
- **Matching versions**: `phemc` compiles a package from its source. The package requires `phem/phem`, which ships `phemc`, so Composer installs a compatible version.
- **Errors and warnings**: An error in a package stops the build, and `phemc` shows it with its path in `vendor/`. Warnings of a package don’t show, because your app can’t fix them. Your app’s diagnostics about package components (an unknown prop, a missing slot) show as usual.
- **Duplicate components**: Two packages that declare the same component are E014, and the message gives the path of the other file.
- **Watch mode**: `phemc watch` also watches `vendor/composer/installed.json`, so it rebuilds with the new packages after `composer require` or `composer update`. It watches each package directory too, for a package in development (a Composer path repository). When a package root is wrong, it shows the error and keeps watching your app and `installed.json`, so fixing the package triggers a new build.
- **Template errors**: An error in a package template points to the package’s `.phem` file in `vendor/`.

### `phemc check`

`phemc check` reports all the diagnostics of the application and its packages, writes nothing, and exits with code 1 when there is at least one error. Use it in continuous integration (CI):

```sh
phemc check src
```

| Option | Default | Effect |
|---|---|---|
| `--format <format>` | `text` | `text` prints the diagnostics on stderr; `json` prints them on stdout, for editors and other tools |
| `--src <dir>` | `src` | The source root of the application, when the argument is a file or `-` |
| `--stdin-path <file>` | none | With `-`: the text on stdin replaces this file. Without it, the text is a new file of the application |
| `--examples-of <package>` | none | Checks the examples of a package too |

Give a `.phem` file in place of the source root to check only this file. The command compiles the whole project, so the imports and the components of the other files resolve, but it shows only the diagnostics of this file. Give `-` to check a text on stdin, for example a file that an agent writes before it saves it:

```sh
phemc check src/Ui/HomePage.phem
cat draft.phem | phemc check - --stdin-path src/Ui/HomePage.phem
```

The summary then names the file: `phemc: checked src/Ui/HomePage.phem: 0 error(s), 0 warning(s)`. A file that isn’t in a source root is a new file of the application.

In the `text` format, each diagnostic shows its code, the `.phem` line and column, a label and a hint, and the command ends with `phemc: checked 15 file(s): 1 error(s), 0 warning(s)`:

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

The `json` format keeps the same exit code:

```sh
phemc check src --format json
```

```json
{"files": [{"file": "src/Ui/Scientist/ScientistCard.phem", "diagnostics": [{"severity": "error",
  "code": "E010", "message": "unknown component `<Avatr>` (resolved to `App\\Ui\\Scientist\\Avatr`)",
  "label": null, "help": "declare `#[Component] function Avatr()` in a .phem file, or check the `use` imports",
  "start": {"line": 30, "character": 13}, "end": {"line": 30, "character": 18}}]}]}
```

The JSON fields follow the Language Server Protocol (LSP) conventions:

- **`file`**: the path from the project root. A file with no diagnostic isn’t in the list
- **`severity`**: `error` or `warning`
- **`label`**, **`help`**: the label of the span and the hint, or `null`
- **`start`**, **`end`**: `line` starts at 0, and `character` counts UTF-16 code units

Both formats leave out the warnings of a Composer package, because the application can’t fix them. The errors of a package stay in the list. Both formats also leave out the hints (see [Diagnostic codes](#diagnostic-codes)).

### `phemc fmt`

`phemc fmt` formats the markup of the `.phem` files. The PHP code stays as written. Give `.phem` files or directories. With no path, it formats `src`. In a directory, it skips the `vendor/`, `var/` and `node_modules/` directories:

```sh
phemc fmt src
```

It prints `Formatted <path>` for each file that it changes.

| Option | Default | Effect |
|---|---|---|
| `--check` | off | Writes nothing. Prints `<path> is not formatted` for each file that it would change, and fails when there is one |
| `--indent <N\|tab>` | `4` | The indent unit: a number of spaces from 1 to 16, or `tab` |

The command exits with code 1 when a file does not parse, or with `--check` when a file is not formatted. A file that does not parse stays as written: the command shows its error, as `phemc check` does, and formats the other files. The command also exits with code 1, and writes no file, when a path does not exist, when a file path is not a `.phem` file, or when the `--indent` value is not valid. Use `--check` in CI:

```sh
phemc fmt --check src
```

```text
src/Ui/TodoList.phem is not formatted
phemc: 1 of 12 files are not formatted. Run `phemc fmt src`.
```

The language server gives the same formatting in the editors (see [Use Phem in your editor](editors.md#what-the-language-server-does)).

#### Formatting

1. **Indentation**: each markup line starts with the base indent, and one indent unit for each depth. The base indent is the indent of the line where the literal starts (usually the `return` line), and it stays as written. The children of an element, of a fragment and of a branch of a Twig block are one depth deeper. A closing tag, `{% else %}`, `{% elseif %}` and `{% end... %}` are at the depth of their element or block. The closing tag of a kept element (rule 7) stays as written. A blank line gets no indent
2. **Twig delimiters**: one space inside `{{ }}` and `{% %}`: `{{x}}` becomes `{{ x }}`, and `{%if a%}` becomes `{% if a %}`. A `-` or `~` modifier stays next to its delimiter (`{{- x -}}`). This also applies to a spread (`{{ ...props }}`) and to an expression value (`id={{ x }}`). A padding with a line break and an empty `{{ }}` stay as written
3. **Attributes**: one space between the tag name and an attribute, and between two attributes on one line. No space before `>` on the same line. The line breaks between the attributes stay. A continuation line is one depth deeper than its element, and a `>` or `/>` on its own line is at the depth of its element. The spaces around `=` stay
4. **Self-closing tags**: one space before `/>`: `<input/>` becomes `<input />`
5. **Blank lines**: a row of blank lines in the markup becomes one blank line. The blank lines of the PHP code, of a Twig expression and of the kept content stay
6. **Line breaks**: the formatter never adds a line break, and it removes one only with rule 5. So the compiled PHP keeps the line numbers of the formatted file, and the Xdebug map stays correct after the next build
7. **Kept as written**: the text inside a line (only the whitespace at the start of a line changes, and the spaces at the end of a text line go away), the body of a Twig block that captures its text (`{% set x %}`, `{% trans %}`, `{% apply %}` (the filter gets the text with its whitespace: `nl2br`, `markdown_to_html`), and the tags of an extension: only `if`, `for`, `with`, `autoescape`, `block`, `embed`, `cache`, `guard`, `sandbox`, `macro` and `spaceless` format their body), the content of `<pre>`, `<textarea>`, `<script>` and `<style>` (their start tag still formats), `{% verbatim %}`, the HTML and Twig comments, the quoted attribute values, and the code of a Twig expression or tag (its first line moves with rule 1, its next lines stay). A markup literal inside a Twig expression formats from the indent of its own start line

The indentation of the text of an element changes. HTML collapses this whitespace, except in `<pre>`, in `<textarea>` and in an element with a `white-space: pre` style from CSS. The formatter can't see the CSS: put the text that keeps its whitespace in a `<pre>`.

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

### `phemc watch`

`phemc watch` runs a build, then rebuilds each time a `.phem` file changes. With `--exec`, it also starts a command after each successful build and restarts it after the next one:

```sh
phemc watch src --exec "frankenphp run --config Caddyfile"
```

It takes the options of `phemc build` (`--out`, `--php`, `--no-warmup`, `--examples-of`) and one more:

| Option | Default | Effect |
|---|---|---|
| `--exec <cmd>` | none | The command to start after a successful build, and to restart after each later successful build. It runs with `sh -c` |

The watcher behaves as follows:

- **Watched files**: the `.phem` files of the source root, of each package root and of the examples of `--examples-of`, and `vendor/composer/installed.json`. A change of `installed.json` (`composer require`, `composer update`) reads the package roots again and rebuilds
- **Debounce**: after a change, it waits until no change arrives for 150 ms, then builds once
- **Failed build**: it prints the diagnostics and `phemc: the previous build keeps running`. It doesn’t restart the command, so the previous server keeps serving the last good build. When the first build fails, the command doesn’t start until a build passes
- **Missing source root**: the command exits with an error. A wrong package root (a bad `extra.phem.source`) prints an error, and the watcher keeps watching the application and `installed.json` until you fix it

With PHP-FPM or the Symfony local web server, you don’t need `--exec`: the next request uses the new build. With FrankenPHP in worker mode, the workers keep the old components in memory, so pass the server command to `--exec`. Set `FRANKENPHP_WORKER_CONFIG="watch ./src/**/*.php"` to restart the workers when a PHP class changes too.

The Flex recipe of `phem/phem` adds `phemc watch` to `.symfony.local.yaml`, so `symfony serve` runs it as a worker. Run `symfony server:log` to see its diagnostics:

```yaml
workers:
    phemc:
        cmd: ['vendor/bin/phemc', 'watch', 'src']
```

### Docs and components for coding agents

`phemc docs`, `phemc components`, `phemc examples` and `phemc search` give a coding agent the docs of the installed version of Phem, and the components, the examples and the guides of the application and of the installed packages. For the commands, their options and their output, see [Command reference](ai-agents.md#command-reference).

### `phemc mcp`

`phemc mcp` runs the Model Context Protocol (MCP) server on stdin and stdout, for the coding agents. It takes two options: `--project <dir>` (default `.`), the project root, and `--src <dir>` (default `src`), the source root of the application. For the tools and the setup of each agent, see [Connect a coding agent to the MCP server](mcp-server.md).

### `phemc lsp`

`phemc lsp` runs the language server on stdin and stdout. It takes no command-line option. The editor gives two initialization options: `sourceDir` (default `src`) and `buildDir` (default `var/phem`). To set up an editor, and for the features of the server, see [Use Phem in your editor](editors.md).

## Diagnostic codes

Errors start with `E` and stop the build; warnings start with `W` and don’t. Hints start with `H`: only the editors show them, often with a quick fix, and `phemc build` and `phemc check` leave them out. `phemc` reports these codes:

| Code | Meaning |
|---|---|
| E001–E006 | Syntax: an unclosed or mismatched tag, a void element that isn’t self-closed (E004, quick fix in the editors), more than one root, or an open tag other than `<?phem` (`<?php`, the old `<?phpm`, `<?phemx`) |
| E010–E015 | An unknown component (E010, quick fix in the editors; also a function without `#[Component]`, or the target of a `replaces`), an unknown or missing prop, children or a slot that the component doesn’t accept, a slot that the tag gives two times (with a prop and a `<Card.footer>` tag, or with two tags), a slot tag outside the tag of its component, the old slot syntax `<Card:footer>` (E013, quick fix in the editors), a duplicate component (also a component named after a built-in component such as `Phem\Root`, or an enum that two files declare), or a required context with no provider above the component |
| E016, E017 | A replacement (`#[Component(replaces: ...)]`) that doesn’t accept a prop or slot of the original, requires one that the original doesn’t require, or declares a `Bound` prop of the original with another type. Also a replacement in a package, a second replacement of a component, a component that replaces itself, the replacement of a replacement, a page or a built-in component, a page that replaces a component, or a `replaces` value that isn’t `Name::class` or a string (`self::class` included) |
| E018 | A literal value of a backed enum prop that isn’t the value of a case (`variant="big"`, `level="03"`, an empty value or a bare attribute), when the enum is in a `.phem` file |
| E020 | A call to a hook function (`Phem\useState`, …). Phem keeps state in `#[Component]` classes |
| E030–E033 | An undefined variable in markup, markup in an unsupported expression (also in a prop that isn’t an `Html` slot), an invalid attribute, or an invalid `phem:bind` (not a `#[State]` property, not a form field, a type that can’t take the value of the field, or an `aria-invalid` on the field) |
| E040–E047 | A class component without `render()`, a readonly `#[State]` property, a `#[Prop]` property that isn’t public or is static or `#[State]`, a second `#[Prop(rest: true)]` property or one whose type doesn’t accept an array, a `#[Context]` or `#[Provide]` type that isn’t one class, interface or enum (or a `#[Context]` property that is static, readonly, a prop or state), `#[Component]` on an abstract class, `mount` or `render` passed as a handler (`onClick={{ mount }}`), or a handler call whose arguments don’t fit the method (too many, one for an `Event` or a `Reply` parameter, a named one, or a literal of another type) |
| E050, E052, E053 | `export default` (not PHP; use `#[Page]`), the Symfony `#[Route]` on a function (use `#[Page]`) or on a class that isn’t a component, `#[Broadcast]` on something that isn’t a page or a component, on an error page or on a method of a page, or `#[Broadcast(handlers: false)]` on a page, a function component, a method, or a class with `#[Broadcast]` on a handler |
| E056 | A page (class or function) or an error page used as a tag |
| E057 | `#[BroadcastKey]` on a static property, on a constructor parameter, on a property that isn’t a `#[Prop]` or a `#[State]` in a component with `#[State]`, on a page, or in a component with no `#[Broadcast]` on it or on a handler |
| E058 | `#[Validated]` on a function, or on a handler of a component with no non-static `#[State]` property of type `Phem\Validation` (a property of a trait or a parent class counts), or a component with more than one `Validation` property |
| E059, E060 | `#[ErrorPage]` on a class (an error page is a function), or in a package (only the application has error pages). See [Error pages](error-pages.md) |
| E061 | An invalid `phem:error`: not a `#[State]` property or a `Bound` prop, a component with no `Validation` property, an element with an `id`, content or `phem:bind`, a void element, or a component tag whose component has no `id` prop or no `children` |
| E062 | A class name in markup with a case or a constant that the enum doesn’t have (`OrderStatus.Canceled`), or `cases()` of a component, when the enum is in a `.phem` file. See [Classes in markup](syntax.md#classes-in-markup) |
| E063 | `path()` or `url()` of a class or a function that isn’t a page with a route (`path(Card)`, or an error page) |
| E064 | A class name in markup in another place than `Class.NAME`, `Class.cases()` or `path(Page)`, for example `{{ OrderStatus }}` or `OrderStatus.from('paid')` |
| E065 | An invalid `phem:feed`: not a `Feed` property of the class component (a function component, a local variable that hides the property, a property of another type, or an expression), a `Feed` property that isn’t public or is static, readonly, promoted or nullable, or has `#[State]`, `#[Prop]`, `#[Path]` or `#[Context]`, on the tag of a component or a `<Dynamic>`, on an element with an `id`, a spread, a `phem:bind` or a `phem:error`, or a feed element that renders more than one time (in a `{% for %}` loop, in an item of a feed, or a second element for the same feed) |
| E066 | Invalid content in a `phem:feed` element: content other than one `{% for item in feed %}` loop on the feed, a loop on another value, a loop with `{% else %}` or with a key (`{% for key, item in feed %}`), an item that isn’t one element (text, a Twig output, a Twig tag, or two elements), an item element with an `id`, or an item that reads `loop` or renders a class or a function component tag |
| E067 | A call of a private method in the markup of a class: Twig calls only a public method |
| E068 | A class or a function with a reserved name of PHP, which PHP cannot declare: a reserved word (`Switch`, `List`, `Match`, `Default`, `Function`), or for a class the name of a type (`String`, `Int`, `Null`) |
| E069 | A component tag in a `<Head>`: a `<Head>` can have only `<title>`, `<meta>` and `<link>` tags. Put the tags in the `<Head>`, or put the `<Head>` in the component |
| W002–W003 | A list item without `key`, or an event that the browser doesn’t send (`onMouseEnter`) |
| W004 | `#[Page]`, `#[ErrorPage]`, `#[Route]`, `#[Component]`, `#[State]`, `#[Prop]`, `#[Path]`, `#[Context]`, `#[Provide]`, `#[Broadcast]`, `#[BroadcastKey]` or `#[Validated]` without its `use` import (`Phem\Attribute\...`, `Symfony\Component\Routing\Attribute\Route`). Quick fix in the editors |
| W005 | A `<title>` outside `<Head>` and `<svg>`, also in the `<head>` of a document. Put the title of a page, and the default title of the document, in a `<Head>`: `<Head><title>Home</title></Head>` |
| W006 | `phem:debounce`, `phem:throttle`, `phem:prevent` or `phem:lock` on an element with no handler, `phem:key` on an element with no `onKeyDown` or `onKeyUp`, `phem:poll` on an element with no `onPoll`, `onPoll` on an element with no `phem:poll`, or `phem:modal` on an element that isn’t a link with an `href` |
| W007 | `phem:live` on an element with no `phem:bind` |
| W008 | A `render()` or a function component that isn’t pure: it reads a constructor service, a static property, a superglobal, the clock or a random value (see [Keep `render()` pure](components.md#keep-render-pure)) |
| H001 | A variable that only copies a property for the markup (`$rows = $this->lines;`). The markup reads the property. The quick fix removes the copy and uses the name of the property in the markup. A copy that keeps an older value of the property isn't a hint (see [Read the properties in the markup](components.md#read-the-properties-in-the-markup)) |
| H002 | A `use` import that the file doesn't use. The editor fades it. The quick fix removes the import, or only its name in a group use (`use function App\Ui\{Avatar, Layout};`). A name is used when the PHP code, a PHPDoc tag (`@param list<Card> $cards`), a component tag (`<Card />`, `<Card.footer>`) or the Twig code of the markup (`path(TeamPage)`, `Status.Draft`) has it. A name that is only in a string (`'App\Ui\Card'`) or in a fully qualified name (`\App\Ui\Card`) doesn't use the import. **Organize Imports** in the editors removes all the unused imports of the file (see [Editor support](editors.md)) |

## Static analysis (PHPStan)

PHPStan can’t read a `.phem` file, because markup isn’t PHP. Run it on the compiled PHP in `var/phem/php/` instead: that code is plain PHP with the same line numbers as the `.phem` file. Add the output directory to the PHPStan paths, and exclude the compiled packages, which your application can’t change:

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

Run `phemc build src` first (`phemc build src --no-warmup` in CI). PHPStan reads only `.php` files, so it skips the `.phem` files in `src/`. For this `.phem` file:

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

PHPStan reports the line of the `.phem` file in the path of the compiled file (here with `--error-format=raw`). Fix the error in the `.phem` file that the first line of the compiled file names, at the same line:

```text
var/phem/php/Ui/Report/Tally.php:12:Function App\Ui\Report\Tally() has parameter $items with no value type specified in iterable type array.
```

PHPStan doesn’t see two things:

- **Expressions in markup** (`{{ name == current }}`): they’re Twig. `phemc check` checks the variables, components and props in markup
- **Variables that can be undefined at the markup**: `phemc` writes them as `$name ?? null`, and the template gets `null`

`phemc` writes `$name` when the variable is always defined at the markup: a parameter, a loop variable inside its loop, or an assignment in a statement before the markup (also in each branch of an `if` with an `else`, or of a `try` and its `catch`). In other code, for example an alternative syntax block (`if (...): ... endif;`) or after a `goto` label, it writes `$name ?? null`. If PHPStan then reports `nullCoalesce.variable`, assign the variable in a statement before the markup.

php-cs-fixer, PHP_CodeSniffer and Rector don’t work on `.phem` files, and a change in the compiled PHP doesn’t go back to the source.

## Console commands

`PhemBundle` adds two Symfony console commands that work on the compiled output:

| Command | Effect |
|---|---|
| `bin/console phem:warmup` | Compiles the `phemc` templates into the Twig cache and dumps the router cache. `phemc build` runs it, unless you pass `--no-warmup` |
| `bin/console phem:render [path]` | Prints the HTML of the page at `path` (`/` by default) without a server. It exits with code 1 when the response isn’t successful, and doesn’t catch errors, so the console shows them with the `.phem` location |

`bin/console debug:router` lists the routes of the pages and of their events (`phem_event.*`).

## Build directory configuration

The compiler reads no configuration file: its options are the command-line options above. The bundle reads the output with the `build_dir` option, which must match `--out`:

```yaml
# config/packages/phem.yaml
phem:
    build_dir: '%kernel.project_dir%/var/phem'
```

`build_dir` defaults to `%kernel.project_dir%/var/phem`, the same directory as the `--out` default. Set both when you move the output.
