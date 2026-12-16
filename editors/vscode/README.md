# Phem for Visual Studio Code

Language support for [Phem](https://github.com/phemphp/phem) `.phem` files. A `.phem` file is
PHP with markup in it, the same way a `.jsx` file is JavaScript with JSX.

```php
<?phem

namespace App\Ui\Common;

use Phem\Attribute\{Component, State};
use Phem\Node;

#[Component]
final class Counter
{
    #[State]
    public int $count = 0;

    public function increment(): void
    {
        ++$this->count;
    }

    public function render(): Node
    {
        return (
            <button type="button" onClick={{ increment }}>
                Clicked {{ count }} times
            </button>
        );
    }
}
```

The extension includes the Phem language server. You do not need to install `phemc`, PHP or
Rust.

## Features

- **Syntax highlighting** for PHP, markup, Twig, and the JavaScript and CSS in `<script>` and
  `<style>`.
- **Diagnostics as you type**, also for unsaved changes. The extension checks all the `.phem`
  files in your source directory, because one file can use the components of another file.
- **Completion** for components and their props and slots, the values of a backed enum prop
  (`<Button variant="|" />`), HTML elements and attributes, Phem events (`onClick`) and
  attributes (`phem:loading`), Twig variables, filters and tags, PHP members, route names in
  `path('...')`, the translation keys of `translations/` in `'...'|trans` and `t('...')`, and the
  asset paths in `asset('...')` (with go to definition and a warning for a path with no file). The Twig filters, functions and tests also include the methods of the app with
  `#[AsTwigFilter]`, `#[AsTwigFunction]` and `#[AsTwigTest]`, and the route names include the
  `#[Route]` controllers and the routes of the router cache (`config/routes/` and the bundles). For the built-in controllers: the names in `data-controller`, the
  `data-phem-<controller>-target` attributes and their parts, and the
  `data-phem-<controller>-<name>-value` attributes. The hover shows their docs.
- **Skeletons** of a new file: in an empty `.phem` file, the completion shows `component`,
  `class component` and `page`, with the namespace of the PSR-4 directory and the name of the
  file.
- **Quick fixes** (`Cmd`+`.` or `Ctrl`+`.`): add the `use` import of an unknown component (E010)
  or of an attribute (W004), change the old slot syntax `<Card:footer>` to `<Card.footer>`
  (E013), self-close a void element (E004), remove the copy of a property (H001), and remove an
  unused import (H002). The editor fades an unused import.
- **Organize Imports** (`Shift`+`Alt`+`O`): remove the unused imports and sort the other imports.
- **Highlight** of the names of a declaration in the file: put the cursor on a component, a
  function, a method, a property, a prop, a slot, a constant or an enum case. The editor
  highlights its declaration, its tags, its imports, its PHP names, its Twig names and its Twig
  handlers. An assignment in the PHP code (`$this->count++`) has the color of a write.
- **Folding** of the elements, the components, the slot tags, the Twig blocks (`{% for %}` to
  `{% endfor %}`), the classes, the methods, the functions, the `use` imports, the block comments
  and the regions (`// region` to `// endregion`).
- **Formatting** of the markup (**Format Document**, `Shift`+`Alt`+`F`, or
  `editor.formatOnSave`): the indentation from the line of each literal, one space in `{{ x }}`
  and `{% if a %}`, and one space between the attributes. The editor gives the indent size. The
  PHP code, the text inside a line and `<pre>` stay as written (see `phemc fmt` in the docs).
- **Semantic highlighting** of the markup: a tag that resolves to a component, the props of a
  component tag, the events (`onClick`), and the Twig names that are props, states, methods,
  parameters, variables, enum cases and Twig functions get the colors of your theme. An unknown
  tag keeps the color of the grammar. The theme must enable the semantic highlighting
  (`editor.semanticHighlighting.enabled`).
- **Rename** (`F2`) of components, functions, classes, methods, properties, props, slots,
  constants and enum cases, at the declaration or at a usage. It changes the tags, the closing
  tags, the slot tags, the attributes, the imports, the PHP names, the Twig names and the Twig
  handlers in the `.phem` files, and the PHP names and the imports in the `.php` files of the
  project. A method changes with its overrides, and a page changes its default route name in
  `path('...')`.
- **Auto import.** When you accept a component, a class or a function, the extension adds the
  `use` statement.
- **Go to definition** (`F12` or `Cmd`+click) on components, slots, props, PHP symbols, Twig
  variables, event handlers, route names (also to a `#[Route]` controller method, and to the controller method or the page of a route of the router cache: `config/routes/` and the bundles) and the Twig
  filters, functions and tests of the app.
- **Signature help** in the arguments of a call: the parameters of a PHP function or method, of
  a Twig handler (`onClick={{ remove(1, |) }}`) and of a Twig function or filter
  (`path('app_home', |)`). The parameter of the argument at the cursor is in bold.
- **Hover** with signatures, props, and the docs of Twig, HTML elements and HTML attributes.
- **Find references** (`Shift+F12`) for components, functions, methods, properties, props,
  slots, constants and enum cases. A usage count (`2 usages`) shows above each component,
  function and method. Click it to see the usages.
- **Tag editing.** When you type the `>` of an open tag, the extension adds the closing tag:
  `<Card.footer>` becomes `<Card.footer>|</Card.footer>`. A void element (`<br>`) gets no
  closing tag. When you change the name of a tag, the name of its closing tag changes too
  (linked editing).
- **Outline** (`Cmd+Shift+O`) with the namespace, the components, the pages and the classes.
- **Go to Symbol in Workspace** (`Cmd+T`) finds the components and the pages of the project,
  by their name (`team` finds `TeamPage`) or by the path of a page (`/team`).
- **Twig comments.** `Cmd+/` adds `{# ... #}` in markup.
- **Breakpoints** in the PHP code of a `.phem` file, with Xdebug 3.5 or later. See
  [Debugging](#debugging).
- **Compiled output.** **Phem: Open Compiled Template** opens the Twig template of the markup at
  the cursor, and **Phem: Open Compiled PHP** opens the compiled PHP at the line of the cursor.
  The commands are in the command palette and in the context menu of the editor. Run
  `phemc build` first.

On Windows and Linux, use `Ctrl` instead of `Cmd`.

## Requirements

Keep the built-in PHP extension (`vscode.php`) enabled. The extension uses its grammar to
highlight the PHP code.

The extension finds your project from the nearest `composer.json` file. It reads the Composer
autoload files to find your classes, so run `composer install` first.

## Settings

| Setting                | Default | Description                                                                                  |
|------------------------|---------|----------------------------------------------------------------------------------------------|
| `phem.phemc.sourceDir` | (empty) | The directory of your `.phem` files, relative to the project root. Only these files get diagnostics. Empty means the directories of `autoload.psr-4` in `composer.json` (or `src` when there are none), each checked on its own. |
| `phem.phemc.buildDir`  | `var/phem` | The build directory of `phemc build` (`--out`), relative to the project root. The **Open Compiled** commands open its files. |
| `phem.phemc.path`      | empty   | The path of a native `phemc` binary. When empty, the extension uses its bundled server.     |
| `phem.autoClosingTags` | `true`  | Add the closing tag after you type the `>` of an open tag.                                   |

The server restarts when you change a `phem.phemc` setting. To hide the usage counts, set
`"editor.codeLens": false`. The extension turns on `editor.linkedEditing` for the `.phem` files.
To turn it off, set `"[phem]": { "editor.linkedEditing": false }`.

## Tailwind CSS and Emmet

The [Tailwind CSS IntelliSense](https://marketplace.visualstudio.com/items?itemName=bradlc.vscode-tailwindcss)
extension works in `.phem` files with no setup. The Phem extension adds `phem` to
`tailwindCSS.includeLanguages`. You get the completion, the hover and the lint of the classes in
`className`, also in the strings of a Twig expression:

```php
<button className="px-4 py-2 bg-blue-500">…</button>
<button className={{ classes('px-4 py-2 bg-blue-500') }} {{ ...rest }}>…</button>
<button className={{ ['btn text-sm', {'font-bold': active}] }}>…</button>
```

The classes in the PHP code (`Phem\classes('px-4')`) get no completion.

Emmet is off in `.phem` files. To turn it on, add this to your settings:

```json
"emmet.includeLanguages": { "phem": "html" }
```

Then `div.card` and `ul>li` expand in the markup. Emmet reads the whole file as HTML, so it also
shows suggestions in the PHP code: `label` suggests `<label></label>`, and `foo.bar` suggests
`<foo class="bar"></foo>`.

## Debugging

You can set a breakpoint in the PHP code of a `.phem` file, for example in the handler of an event.
Xdebug runs the compiled PHP in `var/phem/php/`, and `phemc build` writes the map of these files to
their `.phem` files in `.xdebug/phem.map` when the `PHEM_XDEBUG` environment variable is on. Set
`PHEM_XDEBUG=1` where you run `phemc build`: without it, the build writes no map. Xdebug 3.5 or
later reads this map, so the debugger stops in the `.phem` file.

1. Install the [PHP Debug](https://marketplace.visualstudio.com/items?itemName=xdebug.php-debug)
   extension.
2. Turn on the path map of Xdebug in the `php.ini` of your development environment:

   ```ini
   xdebug.mode=debug
   xdebug.path_mapping=1
   ```

3. Add a `Listen for Xdebug` configuration to `.vscode/launch.json`:

   ```json
   {
       "name": "Listen for Xdebug",
       "type": "php",
       "request": "launch",
       "port": 9003
   }
   ```

A breakpoint in the markup or in the Twig code does not stop. Only the PHP code runs.

## Troubleshooting

- **No PHP highlighting:** enable the built-in PHP extension.
- **No diagnostics for a file:** make sure that the file is in `phem.phemc.sourceDir`, or, when it's empty, in a directory of `autoload.psr-4` in `composer.json`.
- **Something looks wrong:** open the **Output** view and select **Phem** to see the server
  messages. Run **Phem: Restart Language Server** to start the server again.

PHP extensions such as Intelephense do not read `.phem` files. The Phem server gives the PHP,
Twig and HTML support in these files.

## Known limits

- Only the PHP extensions Core, standard, date, SPL, pcre, json, mbstring, ctype, random, filter,
  hash and intl have completion and hover.
- The constructor arguments (`new Box($scientist)`) and the method calls in Twig do not bind the
  `@template` names. Add a `@var` tag with the type instead (`@var Box<int, Scientist>`).
- Find references and rename work only on a declaration of a `.phem` file. They find the usages
  in the `.phem` and the `.php` files of the project, but not in `vendor/` and `var/`.
- The server reads the `.php` files on disk, so the extension saves the unsaved `.php` files
  before a rename.
- Rename does not change a name in a string or a comment, and it does not rename the file.

## Third-party notices

The language server bundles the PHP declarations of
[JetBrains/phpstorm-stubs](https://github.com/JetBrains/phpstorm-stubs), under the
[Apache License 2.0](https://github.com/JetBrains/phpstorm-stubs/blob/master/LICENSE).

## Links

- [Phem documentation](https://phem.dev)
- [Report an issue](https://github.com/phemphp/phem/issues)
- [Build the extension from source](https://github.com/phemphp/phem/blob/main/editors/vscode/DEVELOPMENT.md)
