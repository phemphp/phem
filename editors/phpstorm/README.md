# Phem for PhpStorm

This plugin adds support for Phem `.phem` files to PhpStorm. A `.phem` file is a PHP file that
contains markup literals and Twig.

The plugin gives:

- Syntax highlighting. The plugin uses the TextMate grammar of the VS Code extension
  (`editors/vscode/syntaxes/phem.tmLanguage.json`).
- Comments and brace matching. They come from the language configuration of the VS Code
  extension. In markup, **Comment with Line Comment** writes a Twig comment (`{# ... #}`).
- A file icon for `.phem` files.
- Language features from the Phem language server:
  - diagnostics, as you type;
  - completion, with snippets and `use` imports, also for the values of a backed enum prop and
    for the built-in controllers (`data-controller`, the parts and the values);
  - the skeletons of a new file: in an empty `.phem` file, the completion shows `component`,
    `class component` and `page`, with the namespace of the PSR-4 directory and the name of
    the file;
  - quick fixes (`Alt`+`Enter`): the `use` import of an unknown component (E010) or of an
    attribute (W004), the old slot syntax `<Card:footer>` (E013), a void element that is not
    self-closed (E004), the copy of a property (H001), and an unused import (H002), which the
    editor fades;
  - Organize Imports in the `Alt`+`Enter` list: removes the unused imports and sorts the other
    imports;
  - the highlight of the usages in the file: the caret on a component, a function, a method, a
    property, a prop, a slot, a constant or an enum case highlights its names in the file;
  - code folding of the elements, the components, the slot tags, the Twig blocks, the classes,
    the methods, the functions, the `use` imports, the block comments and the regions;
  - formatting of the markup (**Code > Reformat Code**), with the indent of **Settings | Editor
    | Code Style | Other File Types**. The PHP code stays as written;
  - semantic highlighting of the markup: the component tags, the props, the events, and the
    Twig names that are props, states, methods, parameters, variables, enum cases and Twig
    functions;
  - rename (`Shift`+`F6`) of components, functions, classes, methods, properties, props, slots,
    constants and enum cases, in the `.phem` and the `.php` files;
  - go to definition;
  - the Twig filters, functions and tests of the app (`#[AsTwigFilter]`, `#[AsTwigFunction]`
    and `#[AsTwigTest]`) and the routes of the `#[Route]` controllers and of the router cache (`config/routes/` and the bundles), in the completion, the
    hover and go to definition;
  - the translation keys of `translations/` in the completion of `'...'|trans` and `t('...')`;
  - the asset paths of AssetMapper and `public/` in `asset('...')`: completion, go to definition,
    and a warning for a path with no file;
  - find usages of the components, the functions, the methods, the properties, the props, the
    constants and the enum cases, and a usage count above each component, function and method
    (see [Usages](#usages));
  - hover (quick documentation);
  - parameter info (`Cmd`+`P` or `Ctrl`+`P`) in the arguments of a call: a PHP function or
    method, a Twig handler (`onClick={{ remove(1, |) }}`), a Twig function or a Twig filter;
  - the structure view and the breadcrumbs (document symbols);
  - **Navigate > Symbol** (workspace symbols): the components and the pages of the project, by
    their name (`team` finds `TeamPage`) or by the path of a page (`/team`);
  - the closing tag: when you type the `>` of an open tag, the plugin adds its closing tag
    (`<Card.footer>` becomes `<Card.footer>|</Card.footer>`). A void element (`<br>`) gets no
    closing tag, and PHP code (`->`) and Twig code get nothing;
  - the linked tag names: when you change the name of an open tag, the plugin changes the name
    of its closing tag, and the reverse (`<div>...</div>` becomes `<section>...</section>`);
  - the compiled output: **Open Compiled Template** opens the Twig template of the markup at the
    caret, and **Open Compiled PHP** opens the compiled PHP at the line of the caret. They are in
    the **Go To** menu of the editor and in the **Navigate** menu. Run `phemc build` first.

## Usages

**Find Usages** (`Alt+F7`) and **Show Usages** (`Cmd+Alt+F7`) on a component, a function, a
method, a property, a prop, a constant or an enum case show where the project uses it:

- a component: its tags (`<Card />`). The closing tags, the slot tags, and the imports do not
  count;
- a function: its calls;
- a method: its calls (`$this->increment()`) and the Twig handlers (`onClick={{ increment }}`);
- a property or a prop: its PHP names (`$this->title`), its Twig names (`{{ title }}`) and the
  attributes of the tags (`<Card title="Hello" />`). A slot also has its slot tags
  (`<Layout.footer>`);
- a constant or an enum case: its PHP names (`Status::Open`) and its Twig names
  (`{{ Status.Open }}`).

Above each component, function, and method of a `.phem` file, a usage count (`2 usages`) shows
the number of usages. Click it to see the usages in a popup. Click a usage to go to its file and
position. A page, `render()`, and the magic methods (`__construct()`) have no usage count.

The server finds the usages in the `.phem` and the `.php` files of the project, but not in
`vendor/` and `var/`. It reads the `.php` files on disk, so the plugin saves the unsaved `.php`
files before a rename.

## Requirements

- PhpStorm 2026.3 or later.
- One of these:
  - Node.js. The plugin runs the bundled server (`server/phem-lsp.cjs` and `server/phem-lsp.wasm`)
    with Node.js.
  - A native `phemc` binary. Set its path in the settings. The plugin then runs `phemc lsp`.

## Build

You need Docker (for the server), Java 21, and Gradle 9. Run the command in the repository root:

```sh
make phpstorm
```

`make phpstorm` builds the server (`make lsp`), then runs `gradle buildPlugin` in
`editors/phpstorm`. The build writes the plugin to
`editors/phpstorm/build/distributions/phem-phpstorm-<version>.zip`.

The build copies these files into the plugin:

- From `editors/vscode`: `package.json`, `language-configuration.json`,
  `markup-language-configuration.json`, and `syntaxes/phem.tmLanguage.json`. They become the
  TextMate bundle in `bundles/phem`.
- From `editors/vscode/icons/phem.svg`: the file icon and the plugin icon.
- From `editors/server`: `phem-lsp.cjs` and `phem-lsp.wasm`. They go into `server`. If the files
  are missing, the build shows a warning and continues. The plugin then needs a `phemc` path.

The build uses the local PhpStorm in `/Applications/PhpStorm.app`. It does not download the IDE.
To use a different IDE, set a Gradle property (run the commands in `editors/phpstorm`):

```sh
# Use a different local PhpStorm.
gradle buildPlugin -PphpstormPath=/path/to/PhpStorm.app

# Download a PhpStorm version and build against it.
gradle buildPlugin -PphpstormVersion=2026.3
```

To check the plugin against the IDE, run the plugin verifier:

```sh
gradle verifyPlugin
```

To check the plugin against all the PhpStorm versions that it supports, run this command in the
repository root. It downloads each IDE, so it is slow:

```sh
make phpstorm-verify
```

## Publish

The plugin ID on the JetBrains Marketplace is `phem`. You cannot change it after the first
upload.

Upload the first version manually:

1. Run `make phpstorm-verify` and fix the compatibility problems. It builds the plugin against
   the oldest supported PhpStorm (`phpstormMinVersion` in `gradle.properties`) and verifies it
   against all the supported versions.
2. Run `make phpstorm`.
3. Go to https://plugins.jetbrains.com/plugin/add and select the vendor.
4. Upload `build/distributions/phem-phpstorm-<version>.zip`.
5. Set the license, the tags, and the `Stable` channel. Then submit.

JetBrains moderators examine the first version before it shows on the Marketplace.

Publish the next versions from Gradle. For each version after the first one:

1. Increase `pluginVersion` in `gradle.properties`. The Marketplace refuses a version that it
   already has.
2. Add a `## <version>` section with the list of the changes at the top of `CHANGELOG.md`. The
   build uses this section as the change notes of the plugin. The build of the plugin fails when
   the section is missing or empty. The publish doesn't change `CHANGELOG.md`: the build turns
   off the `patchChangelog` task of the changelog plugin.
3. Run this command in the repository root:

   ```sh
   make phpstorm-publish
   ```

   It builds the plugin against the oldest supported PhpStorm, verifies it, and uploads it.

### The publish token

`make phpstorm-publish` needs a JetBrains Marketplace token. Make it at
https://plugins.jetbrains.com/author/me/tokens with the account that owns the plugin. The
Marketplace shows it only once.

Keep the token in the macOS Keychain, not in a file of the project or in your shell profile.
Agents can read the files of the project and the environment of the shell. Add the token one
time. The command asks for the value, so it does not go in the shell history:

```sh
security add-generic-password -a "$USER" -s phem-jetbrains-marketplace -w
```

`make phpstorm-publish` reads the item only when it runs, and it does not show the value. A
`PUBLISH_TOKEN` environment variable overrides the item. `.claude/settings.json` denies the
`security` commands that print a Keychain item, so Claude Code cannot read the token itself.

To change the token, delete the item and add it again:

```sh
security delete-generic-password -s phem-jetbrains-marketplace
```

The VS Code token is also in the Keychain: `vsce login yceruto` stores it there.

## Install

On macOS, build the plugin and install it in the newest PhpStorm configuration:

```sh
make phpstorm-install
```

Then restart PhpStorm. To install it in a different configuration, set `PHPSTORM_PLUGINS` to its
`plugins` directory.

Or install the zip file in PhpStorm:

1. Open **Settings > Plugins**.
2. Click the gear icon, then click **Install Plugin from Disk...**.
3. Select `editors/phpstorm/build/distributions/phem-phpstorm-<version>.zip`.
4. Restart PhpStorm if it asks you to.

## Settings

Open **Settings > Languages & Frameworks > Phem**.

| Setting          | Scope       | Default | Description                                                                                                         |
|------------------|-------------|---------|---------------------------------------------------------------------------------------------------------------------|
| phemc path       | Application | Empty   | The path of a `phemc` binary. When you set it, the plugin runs `phemc lsp`. When it is empty, the plugin runs the bundled server. |
| Node.js path     | Application | Empty   | The `node` executable for the bundled server. When it is empty, the plugin uses `node` from `PATH`.                 |
| Add the closing tag | Application | On   | Add the closing tag when you type the `>` of an open tag.                                                           |
| Change the closing tag with the open tag | Application | On | Change the name of the closing tag when you change the name of the open tag, and the reverse.               |
| Source directory | Project     | (empty) | The directory of the `.phem` files, relative to the project root (the nearest directory with `composer.json`). Empty: the directories of `autoload.psr-4` in `composer.json` (or `src` when there are none), each checked on its own. |
| Build directory  | Project     | `var/phem` | The build directory of `phemc build` (`--out`), relative to the project root. The **Open Compiled** actions open its files. |

The plugin keeps the paths of the executables in the application settings, not in the project.
Thus a project cannot make PhpStorm run an executable.

When you change a path, the source directory or the build directory, the plugin restarts the server.

## Debugging

You can set a breakpoint in the PHP code of a `.phem` file, for example in the handler of an event.
Xdebug runs the compiled PHP in `var/phem/php/`, and `phemc build` writes the map of these files to
their `.phem` files in `.xdebug/phem.map` when the `PHEM_XDEBUG` environment variable is on. Set
`PHEM_XDEBUG=1` where you run `phemc build`: without it, the build writes no map. The plugin reads
this map: it sets the breakpoint in the compiled PHP, and the debugger shows the `.phem` file.

Use the usual Xdebug setup of PhpStorm (**Settings > PHP > Debug** and **Settings > PHP >
Servers**). The plugin needs no settings of its own, but the build needs `PHEM_XDEBUG=1`. A
breakpoint in the markup or in the Twig code does not stop. Only the PHP code runs.

## Language server

The plugin uses the LSP API of the IntelliJ Platform (`com.intellij.platform.lsp`). PhpStorm 2026.3
has this API, and it supports all the features of the Phem server: diagnostics, completion
(with snippets, `additionalTextEdits`, `completionItem/resolve`, and trigger characters), go to
definition, references, document highlight, folding ranges, semantic tokens, formatting, rename, code actions, code lenses, hover, signature help, document symbols, and workspace symbols. Thus the plugin does not need LSP4IJ or another plugin.

The plugin also sends the custom requests `phem/closingTag` (for the closing tag) and
`phem/compiledFiles` (for the **Open Compiled** actions) of the server (see
`PhemLanguageServer`). The API has no linked editing, so the plugin sends
the `textDocument/linkedEditingRange` request itself (see `PhemLinkedTagEditing`). When the
caret goes into the name of a tag, the plugin gets the two names. At the end of a command that
changes one name, it changes the other name in the same command, so one undo reverts the two
names.

The plugin starts one server for each project, when you open the first `.phem` file. The plugin
sends the language id `phem` and these `initializationOptions`:

```json
{ "sourceDir": "", "buildDir": "var/phem" }
```

An empty `sourceDir` makes the server use the directories of `autoload.psr-4` in `composer.json`.

The plugin starts the server in one of two modes. Both modes use stdio.

- Bundled: `node --no-warnings <plugin>/server/phem-lsp.cjs`.
- Native: `<phemc> lsp`.

The working directory is the project directory.

To see the status of the server, click the language services widget (`{}`) in the status bar.
To see the messages between the IDE and the server, add `#com.intellij.platform.lsp:trace` in
**Help > Diagnostic Tools > Debug Log Settings**.

## Limits

- The file type of `.phem` files is the TextMate file type. PhpStorm does not parse `.phem`
  files as PHP. The PHP features of PhpStorm (inspections, refactorings) do not work in `.phem`
  files. Find usages comes from the Phem server.
- The grammar includes `source.php`, `source.js`, and `source.css`. They come from the TextMate
  bundles of PhpStorm (PHP, JavaScript, and CSS). If you disable these bundles in
  **Settings > Editor > TextMate Bundles**, the PHP, JavaScript, and CSS code has no highlighting.
- If you assigned the `*.phem` pattern to a different file type, remove it in
  **Settings > Editor > File Types**. Otherwise the TextMate grammar does not apply.
- The IDE sends `workspace/didChangeWatchedFiles` only for the patterns that the server registers
  (`client/registerCapability`). The IDE sends events only for files in the project.
- Only the PHP extensions Core, standard, date, SPL, pcre, json, mbstring, ctype, random, filter,
  hash and intl have completion and hover in the Phem server.

If the plugin cannot load the TextMate bundle, add it manually:

1. Open **Settings > Editor > TextMate Bundles**.
2. Click **+** and select the `editors/vscode` directory.

## Third-party notices

The language server bundles the PHP declarations of
[JetBrains/phpstorm-stubs](https://github.com/JetBrains/phpstorm-stubs), under the
[Apache License 2.0](https://github.com/JetBrains/phpstorm-stubs/blob/master/LICENSE).
