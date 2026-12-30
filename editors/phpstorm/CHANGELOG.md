# Changelog

## 0.29.1

- Internal cleanup of the language server. Nothing changes in the editor.

## 0.29.0

- The language server reports `#[Path]`, `#[Prop]`, `#[State]`, `#[Url]` and `#[Header]` on a parameter (E073):
  they mark properties.
- The language server reports `#[Async]` on something that the page cannot call that way (E074), and an `#[Async]`
  handler that assigns a `#[State]` property (E075).

## 0.28.2

- Fix: a controller of the app that extends a built-in controller
  (`@phem/phem/dist/phem_context_menu_controller.js`) has all the parts and the values of its parent in the completion.

## 0.28.1

- Fix: the language server crashed on markup with thousands of nested tags. It reports more than 100 levels now
  (E072).
- Fix: "Format Document" broke a tag such as `<Chart/ >`. The language server reports the `/` now (E001).

## 0.28.0

- Completion and hover docs for the new `phem-resizable` controller: its parts and its values.
- Completion and hover docs for the new `phem-chart` controller: its parts and its values.
- Completion and hover docs for the new `phem-message-scroller` controller: its parts and its values.
- Completion and hover docs for the new `phem-questionnaire` controller: its parts and its values.
- The language server reports a `phem:stream` with no name, or with a name that is not valid, on the tag of a
  component too (E032).

## 0.27.0

- Completion and hover docs for the new `phem-sidebar` controller: its parts and its values.

## 0.26.0

- Completion and hover docs for the new parts of the `phem-combobox` controller: the `separator` part and
  the `keep-text` value.

## 0.25.0

- A bound `<textarea>` can have a text when its `Bound` prop is optional (`?Bound $value = null`):
  the language server reports E033 only for the other bound textareas, and its help says how to
  give a default text.

## 0.24.1

- A `@param` tag with a callable type that names its parameters
  (`@param \Closure(string $value): void $onChange`) gives its type to the right parameter
  (`$onChange`), not to the `$value` of the type.

## 0.24.0

- Completion and hover docs for the `phem-carousel` controller: its parts and its values.
- Completion and hover docs for the `phem-calendar` controller: its parts and its values.

## 0.23.0

- Completion, hover docs and an import fix for the built-in `<Image>` (`Phem\Image`): an `<img>`
  with the size of its asset, lazy loading, a `srcset` and, with `priority`, a preload.
- The language server reports a missing `src` or `alt` of `<Image>` (E011), a `layout` that isn't
  `constrained`, `fixed` or `full-width` (E018), and a literal URL without `width` and `height`, a
  size that isn't a positive integer, a quoted `priority`, a prop with no value, or children
  (E032).

## 0.22.0

- Completion and hover docs for `phem:stream="name"` and `phem:cancel={{ handler }}`, the target
  and the Stop button of a `#[Streamed]` handler.
- The language server reports E032 for a `phem:stream` name that isn't letters, digits, `_` and
  `-` starting with a letter, and for a `phem:stream` with no value.
- The compiled Twig opens a key scope (`{% do phem_key_scope(key, site) %}`) in a keyed element
  that can render a component.
- The language server knows the `input` target of `phem-checkbox-group`: a hidden `<select
  multiple>` that a bound group keeps in sync with its checked items.

## 0.21.0

- With no `sourceDir`, the language server finds the source directories of the app in
  `autoload.psr-4` of `composer.json`, and checks each one on its own, as `phemc build <dir>`
  does. An app with one directory for each kernel (`apps/admin/src/` and `src/`) no longer gets
  a false E010 for the components of a directory that is not `src`. The default of the source
  directory setting is now empty: set it to use one directory only.
- **Open Compiled Template** and **Open Compiled PHP** check that the build output comes from
  the file. A file of another source directory with the same path gets an error, not the output
  of the other file.

## 0.20.0

- The language server reports E070: Symfony's `#[Cache]` with `public: true`, `smaxage` or
  `target` on a page.
- The language server reports E071: Phem's `#[Cache]` and Symfony's `#[Cache]` on one page.
- The compiled Twig uses `{% phem_component %}`, not `{% component %}`.

## 0.19.1

- The language server does not stop on a type with letters that are not ASCII (`Größe $size`)
  in a component, or on a variable with such letters in a conditional return type of a
  docblock (`($café is int ? A : B)`). The editor restarted it, and it stopped again on the
  same file.
- The bundled compiler reports an unclosed heredoc for `<<<"EOT` or `<<<'EOT` at the end of a
  file. Before, the language server stopped.

## 0.19.0

- A `#[Header]` property of a page is a prop, like a `#[Path]` property: the diagnostics report a
  `#[Header]` property that is not public or is static (E042), or that is a feed (E065). A
  `#[Header]` with no import gets W004 and its quick fix. A `Header` attribute of another library
  is not a prop.
- The bundled compiler renders no attribute for `phem:stop`, `phem:prevent`, `phem:lock`,
  `phem:scroll-into-view`, `phem:announce`, `phem:modal` and `phem:live` with a value other
  than `true` (`phem:announce={{ false }}`). With `true`, it renders the bare attribute
  (`data-phem-announce`).

## 0.18.0

- Go to definition works on the built-in Twig filters, functions and tests: it opens their
  `new TwigFilter()` declaration in `vendor/` (`{{ s|upper }}` opens Twig's `CoreExtension`).
- The completion, the hover and the signature help know the Twig items of `getFilters()`,
  `getFunctions()` and `getTests()` in the app, also with a runtime class
  (`[AppRuntime::class, 'money']`). Go to definition opens their declaration.

## 0.17.0

- The completion of the values of `phem-sortable` shows `marker`: `gap` shows a drag with a hole
  at the place of the item and a gap at the drop place.

## 0.16.0

- The completion of the targets of `phem-slider` shows `hiddenInput`: the bound field of a
  slider (`phem:bind`).
- The language server knows `#[Component(persistent: true)]`: a persistent function component
  is never a template component, because it needs a fiber.
- The Debugging section of the README tells you to set `PHEM_XDEBUG=1`: `phemc build` writes
  `.xdebug/phem.map` only with this environment variable.

## 0.15.0

- The completion of the targets of `phem-theme` shows `switch`: a `phem-toggle` switch for the
  dark theme.

## 0.14.0

- W005 accepts a `<title>` written directly in the `<head>` of a document: it is the default
  title of the document.
- The completion of the attributes of an HTML element shows `phem:prefetch`, and the compiler
  checks its value: `"mount"` loads the page of the link when the link shows, `{{ false }}` turns
  the prefetch off, and `"hover"` is the default. It warns when `phem:prefetch` is not on a link
  with an `href`.

## 0.13.0

- An `#[Id]` parameter of a function component is not a prop: the completion of the props does
  not show it, and the compiler does not ask for it.

## 0.12.0

- `phem:modal` is in the completion of the attributes, with its doc: a click on the link opens
  its page in a modal, with the URL of the link. W006 reports `phem:modal` on an element that is
  not a link with an `href`.

## 0.11.0

- The built-in `<Head>` tag is in the completion of the tags, with its doc, and `head()` is in
  the completion of the Twig functions. W005 now accepts a `<title>` in a `<Head>` and reports
  a `<title>` in the `<head>` of a document, and its help shows `<Head><title>Home</title></Head>`.
  A component tag in a `<Head>` is an error (E069).
- Find references, document highlight and the rename work on a global constant
  (`const LIMIT = 10;`, `define('LIMIT', 10)`): its PHP names and the string of
  `constant('App\\Ui\\LIMIT')` in the Twig code. The move of a `.phem` file changes the names of
  its constants: a file that declares or uses a constant of its old namespace gets the new
  namespace too. The name of `define('App\\Ui\\FLAG', 1)` is `App\Ui\FLAG`: before, the
  server kept the `\\` of the string. Go to definition and the hover also work on the string of
  `constant('App\\Ui\\LIMIT')`.
- The Twig code in a quoted attribute value (`href="/en{{ path('home') }}"`) gets the
  completion, the hover, go to definition, the signature help, find references and the semantic
  tokens. Before, the route names, the translation keys and the asset paths had no completion
  there.
- Go to definition works on a global constant (`const LIMIT = 10;`, `define('LIMIT', 10)`),
  also from a `use const` import. Find references on a PHP built-in function, class or method
  (`mb_strlen($s)`, `new \DateTimeImmutable()`) gives its usages in the project.
- Go to definition of a declaration in another open file with unsaved changes goes to its name
  in the text of the editor, not to the place of the name in the file on disk.
- The signature help shows each overload of a PHP built-in function, and it selects the
  overload that takes the arguments (`strtr($s, |` selects `strtr(string $str, array
  $replace_pairs)`). The hover shows each overload. The `Dom` namespace of PHP comes after the
  namespaces and the classes of the project in the completion.
- 18 more PHP extensions get the completion, the hover and the signature help: Reflection,
  PDO, tokenizer, session, dom, SimpleXML, xmlwriter, xmlreader, xml, libxml, curl, sodium,
  openssl, zip, zlib, fileinfo, iconv and bcmath (`new \PDO(|`, `new \DOMDocument()`).
- The diagnostics come faster after a change in a large project: the server lexes only the
  changed files again, and generates the code again only for the files whose input changed. In
  a project of 500 files of 7 kB, a change gets its diagnostics in 28 ms, not 115 ms.
- The paths of `{{ asset('images/|') }}` complete from AssetMapper and `public/`. Go to
  definition opens the file, the hover shows the image, and a path with no file gets a warning.
- The translation keys of `translations/` complete in `{{ 'cart.|'|trans }}` and
  `{{ t('cart.|') }}`, with the text of each locale (YAML, XLIFF, PHP and JSON files).
- Refactors of the markup: **Wrap with Element** puts the selected markup in a new `<div>`, and
  **Extract Component** moves it to a new function component in a new file
  (`NewComponent.phem`), with a parameter for each variable that it reads.
- The Stimulus controllers of the app (`assets/controllers/`) and of the packages complete in
  `data-controller`, with their parts and their values. The hover shows the doc comment and the
  file of a controller, and go to definition opens the controller file.
- The language server follows the moves of `.phem` files and folders in the editors that send
  `workspace/willRenameFiles` (for example VS Code). PhpStorm does not send it, so a move in
  PhpStorm keeps the namespace and the imports.
- An unused `use` import is faded (hint H002), with the quick fix "Remove the unused import".
- Organize Imports: removes the unused imports and sorts the other imports, in the order class,
  function, constant.

## 0.10.0

- The completion and the hover of the `pwa_head()` Twig function: the tags of `phem.pwa` (the
  link of the web app manifest, the theme color and the script that registers the service
  worker).
- The completion and the hover of the `phem-install` controller in `data-controller`: the
  button that installs the application.
- Generic types of a variable and of a method. A variable with a generic type binds the
  `@template` names of its class: with `/** @var Box<int, Scientist> $box */`, `$box->get()->`
  completes the members of `Scientist`. The `@template` names of a method or a function get the
  types of the arguments of the call (`@param class-string<T>`, `@param T`), so
  `$em->getRepository(Scientist::class)->find(1)->` completes the members of `Scientist`.
- Generic types: the `@template` tags of a class get the type arguments of the `@extends`,
  `@implements` and `@use` tags of its child class. With
  `/** @extends ServiceEntityRepository<Scientist> */`, `$repo->find(1)->` completes the members
  of `Scientist`, and `{% for s in repo.findAll %}` gives `s` the type `Scientist`. A template
  name with no type argument is no longer read as a class of the namespace (`App\Repository\T`).
- The completion, the hover and the signature help of the PHP built-in
  functions, classes, methods and constants (`str_contains()`, `mb_strlen()`,
  `DateTimeImmutable::format()`, `PHP_EOL`), from the JetBrains phpstorm-stubs, for the
  extensions Core, standard, date, SPL, pcre, json, mbstring, ctype, random, filter, hash and
  intl. The symbols of the project and of `vendor/` come first. A global constant of the
  project (`const LIMIT = 10;`) also has a hover now. The rename of a built-in function or
  class, and of a method that a PHP interface declares (`count()` of `Countable`), now stops
  with an error.
- The Marketplace page shows the current features: the rename and the find usages of the
  properties, the props, the slots, the constants and the enum cases, also in the `.php` files,
  the PHP built-in functions and classes, the Twig filters, functions and tests of the app, the
  routes of `config/routes/` and of the bundles, the semantic highlighting, and the folding of
  the slot tags, the block comments and the regions.

## 0.9.0

- `path('` and `url('` complete, hover and go to definition the routes of `config/routes/` and
  of the bundles. The server reads them in the router cache of the `dev` environment
  (`var/cache/dev/url_generating_routes.php`), which `phemc build` and `phemc watch` write. Go
  to definition goes to the controller method of the app (also `__invoke()`) or to the page. A
  localized route shows its name once (`about`). Requires phem with the new `phem:warmup`.
- Fix: a `#[Page]` with no path has no route in `path('`.

## 0.8.2

- The plugin uses no deprecated API of PhpStorm 2026.3: the popup of **Open Compiled Template**
  and the linked tag editing use their replacements, and the usage count (the code lens) no
  longer has the code for PhpStorm 2026.2, which the plugin does not support since 0.8.1. They
  work as before.

## 0.8.1

- The plugin requires PhpStorm 2026.3 or later. The breakpoints in `.phem` files use the
  template path mapper of the PHP debugger, which is an internal API in PhpStorm 2026.2. With
  PhpStorm 2026.2, keep the plugin 0.7.0.

- Formatting of the markup. **Code > Reformat Code** indents the markup with the indent of
  **Settings | Editor | Code Style | Other File Types**, adds the spaces in `{{ x }}` and
  `{% if a %}`, and removes the extra spaces between the attributes. The PHP code stays as
  written. A file with an error stays as written.

- Semantic highlighting of the markup. A tag that resolves to a component, the props of a
  component tag, the events (`onClick`), and the Twig names that are props, states, methods,
  parameters, variables, enum cases and Twig functions get the colors of the color scheme.

- Code folding of the elements, the components, the slot tags, the Twig blocks
  (`{% for %}` to `{% endfor %}`), the classes, the methods, the functions, the `use` imports,
  the block comments and the regions (`// region` to `// endregion`).

- Highlight of the usages in the file. The caret on a component, a function, a method, a
  property, a prop, a constant or an enum case highlights its declaration, its tags, its
  imports, its PHP names, its Twig names and its Twig handlers. An assignment in the PHP code
  (`++$this->count`) has the color of a write.

- Open the compiled output. **Open Compiled Template** opens the Twig template of the markup at
  the caret. Outside the markup, a popup shows the templates of the file. **Open Compiled PHP**
  opens the compiled PHP at the line of the caret. The actions are in the **Go To** menu of the
  editor and in the **Navigate** menu. The new project setting **Build directory** (default
  `var/phem`) is the build directory of `phemc build`.

- Breakpoints in `.phem` files. A breakpoint in the PHP code of a `.phem` file stops in its
  compiled PHP, and the debugger shows the `.phem` file. The plugin reads the map of
  `.xdebug/phem.map`, which `phemc build` writes.

- Twig extensions and routes of the app. The completion, the hover and go to definition of the
  Twig filters, functions and tests show the methods with `#[AsTwigFilter]`, `#[AsTwigFunction]`
  and `#[AsTwigTest]`. `path('` completes the routes of the `#[Route]` controllers.

- Go to Symbol in Workspace. **Navigate > Symbol** finds the components and the pages of the
  project, also of the packages. A query finds a page by its name (`team` or `tp` finds
  `TeamPage`) or by its path (`/team`). A page shows its paths, and a component shows its
  namespace.

- Skeletons of a new file. In an empty `.phem` file, the completion shows `component`,
  `class component` and `page`. Each skeleton writes the `<?phem` tag, the namespace of the
  PSR-4 directory of the file (`src/Ui/Common/Counter.phem` is in `App\Ui\Common`), the
  imports, and the name of the file. A page gets the `Page` suffix and a path in kebab case
  (`TeamMembers.phem` gives `TeamMembersPage` with `/team-members`).

- Linked tag names. When you change the name of an open tag, the plugin changes the name of its
  closing tag, and the reverse: `<div>...</div>` becomes `<section>...</section>`. It works for
  an HTML element, a component (`<Card>`) and a slot tag (`<Card.footer>`). One undo reverts the
  two names. The new setting **Change the closing tag with the open tag**
  (**Settings > Languages & Frameworks > Phem**) turns it off.

- The closing tag. When you type the `>` of an open tag, the plugin adds its closing tag:
  `<Card.footer>` becomes `<Card.footer>|</Card.footer>`. It adds nothing in PHP code (`->`), in
  Twig code, in an attribute value and after a void element (`<br>`). The new setting
  **Add the closing tag** (**Settings > Languages & Frameworks > Phem**) turns it off. A change
  of a setting that is not a path or the source directory does not restart the server.

- Parameter info in the arguments of a call: the parameters of a PHP function or method
  (`$this->remove(`, `new Scientist(`), of a Twig handler (`onClick={{ remove(1, |) }}`), of a
  method of a Twig variable, and of a Twig function or filter (`path('app_home', |)`). The
  editor marks the parameter of the argument at the cursor, also for a named argument.

- Find references and rename also search the `.php` files of the project. A call of a function
  of a `.phem` file in a controller (`Initials('Ada')`) is a usage, and the rename changes it and
  its `use function` import. The server reads the `.php` files on disk, so the rename saves the
  unsaved `.php` files first.

- Find references and rename for properties, props, slots, class constants and enum cases. A
  prop has its PHP names (`$this->title`), its Twig names (`{{ title }}`) and the attributes of
  the tags (`<Card title="Hello" />`). A slot also has its slot tags (`<Layout.footer>`). The
  rename refuses a new name that a `{% for %}` or a `{% set %}` of the markup declares.

## 0.7.0

- A name in a group import goes to its own symbol: in
  `use function App\Ui\Cards\{BigCard, Card};`, go to definition and hover on `Card` open `Card`,
  not `BigCard`. The label of a named argument (`currency: Currency::Eur`) and the name of an
  enum case (`case Card;`) are not class names any more.
- Completion for the value of a backed enum prop: `<Button variant="|" />` shows the values of
  the cases. The prop item writes `variant=""`.
- Quick fixes for an unknown component (E010, add the import), an attribute without its `use`
  import (W004), the old slot syntax `<Card:footer>` (E013), and a void element that is not
  self-closed (E004).
- Rename for components, functions, classes and methods. It changes the tags, the closing tags,
  the slot tags, the imports, the PHP names and the Twig handlers in the `.phem` files.
- Completion and hover for the built-in controllers: the `data-controller` values, the
  `data-phem-<controller>-target` attributes and their parts, and the
  `data-phem-<controller>-<name>-value` attributes. The hover also shows on the tag of a
  component.

## 0.6.0

- Completion for the `palette_script()` Twig function of the `phem-palette` controller.

## 0.5.0

- The language server does not report E054 and E055 any more: the `#[Async]` event handlers
  are removed from phem. W004 does not check the `use` import of `#[Async]` any more.

## 0.4.1

- The language server reads the docblocks with the same code as the component catalog of
  `phemc components`. The hover and the docblock types do not change.

## 0.4.0

- A handler call in the markup that gives an argument to a `Phem\Reply` parameter shows the
  E047 error, as for a `Phem\Event` parameter. The hover of an `on*` attribute names
  `Phem\Reply`, and the help of an impure `render()` names `$reply->refresh()`.

## 0.3.0

- Completion for `phem:lock`, which disables the element of a handler while its
  event runs. A `phem:lock` on an element with no handler shows the W006 warning.

## 0.2.1

- A variable named after a Twig word operator (`matches`, `in`, `and`…) in the place of an
  operand, such as `{% for id in matches %}`, is a variable: no false error for an unknown
  variable.

## 0.2.0

- A field with an optional `Bound` prop can have its own `value` or `checked` next to
  `phem:bind`, with no E033.
- E068 for a class or a function with a reserved name of PHP (`Switch`, `List`).
- A call of a method in the markup of a class component (`{{ text() }}`) calls the method of
  the class. A call of a private method gives E067.
- A named slot tag is now `<Card.footer>`, not `<Card:footer>`: highlighting, completion after
  `<Card.`, hover and go-to-definition. The old form gives an error with a hint, and the
  completion after `<Card:` writes the new name.
- A named slot or the children can be a prop with markup: `<Card footer={{ <em>Saved</em> }} />`.
  Completion, hover and go-to-definition for it.
- Completion for the Phem attribute `phem:announce`, and a diagnostic for a text value.

## 0.1.0

- The first version on the JetBrains Marketplace.
- Syntax highlighting for `.phem` files: PHP, markup literals, Twig, and the JavaScript and CSS
  of `<script>` and `<style>`.
- Diagnostics as you type, from the Phem language server.
- Completion of components, props, slots, HTML and Phem attributes, Twig, routes, and PHP
  symbols.
- Go to Declaration, Quick Documentation, Find Usages, and a usage count above each
  declaration.
- The structure view and the breadcrumbs.
- Settings for the source directory, the Node.js path, and the `phemc` path.
