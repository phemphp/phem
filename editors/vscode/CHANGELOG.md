# Changelog

## 0.35.1

- Internal cleanup of the language server. Nothing changes in the editor.

## 0.35.0

- The language server reports `#[Path]`, `#[Prop]`, `#[State]`, `#[Url]` and `#[Header]` on a parameter (E073):
  they mark properties.
- The language server reports `#[Async]` on something that the page cannot call that way (E074), and an `#[Async]`
  handler that assigns a `#[State]` property (E075).

## 0.34.2

- Fix: a controller of the app that extends a built-in controller
  (`@phem/phem/dist/phem_context_menu_controller.js`) has all the parts and the values of its parent in the completion.

## 0.34.1

- Fix: the language server crashed on markup with thousands of nested tags. It reports more than 100 levels now
  (E072).
- Fix: "Format Document" broke a tag such as `<Chart/ >`. The language server reports the `/` now (E001).

## 0.34.0

- Completion and hover docs for the new `phem-resizable` controller: its parts and its values.
- Completion and hover docs for the new `phem-chart` controller: its parts and its values.
- Completion and hover docs for the new `phem-message-scroller` controller: its parts and its values.
- Completion and hover docs for the new `phem-questionnaire` controller: its parts and its values.
- The language server reports a `phem:stream` with no name, or with a name that is not valid, on the tag of a
  component too (E032).

## 0.33.0

- Completion and hover docs for the new `phem-sidebar` controller: its parts and its values.

## 0.32.0

- Completion and hover docs for the new parts of the `phem-combobox` controller: the `separator` part and
  the `keep-text` value.

## 0.31.0

- A bound `<textarea>` can have a text when its `Bound` prop is optional (`?Bound $value = null`):
  the language server reports E033 only for the other bound textareas, and its help says how to
  give a default text.

## 0.30.1

- A `@param` tag with a callable type that names its parameters
  (`@param \Closure(string $value): void $onChange`) gives its type to the right parameter
  (`$onChange`), not to the `$value` of the type.
- Security: the bundled `semver` is now 7.8.6, which fixes a denial of service in the parsing
  of version ranges (GHSA-rfgr-cjwv-66j6).

## 0.30.0

- Completion and hover docs for the `phem-carousel` controller: its parts and its values.
- Completion and hover docs for the `phem-calendar` controller: its parts and its values.

## 0.29.0

- Completion, hover docs and an import fix for the built-in `<Image>` (`Phem\Image`): an `<img>`
  with the size of its asset, lazy loading, a `srcset` and, with `priority`, a preload.
- The language server reports a missing `src` or `alt` of `<Image>` (E011), a `layout` that isn't
  `constrained`, `fixed` or `full-width` (E018), and a literal URL without `width` and `height`, a
  size that isn't a positive integer, a quoted `priority`, a prop with no value, or children
  (E032).

## 0.28.0

- Completion and hover docs for `phem:stream="name"` and `phem:cancel={{ handler }}`, the target
  and the Stop button of a `#[Streamed]` handler.
- The language server reports E032 for a `phem:stream` name that isn't letters, digits, `_` and
  `-` starting with a letter, and for a `phem:stream` with no value.
- The compiled Twig opens a key scope (`{% do phem_key_scope(key, site) %}`) in a keyed element
  that can render a component.
- The language server knows the `input` target of `phem-checkbox-group`: a hidden `<select
  multiple>` that a bound group keeps in sync with its checked items.

## 0.27.0

- With no `sourceDir`, the language server finds the source directories of the app in
  `autoload.psr-4` of `composer.json`, and checks each one on its own, as `phemc build <dir>`
  does. An app with one directory for each kernel (`apps/admin/src/` and `src/`) no longer gets
  a false E010 for the components of a directory that is not `src`. The default of the source
  directory setting is now empty: set it to use one directory only.
- **Open Compiled Template** and **Open Compiled PHP** check that the build output comes from
  the file. A file of another source directory with the same path gets an error, not the output
  of the other file.

## 0.26.0

- The language server reports E070: Symfony's `#[Cache]` with `public: true`, `smaxage` or
  `target` on a page.
- The language server reports E071: Phem's `#[Cache]` and Symfony's `#[Cache]` on one page.
- The compiled Twig uses `{% phem_component %}`, not `{% component %}`.

## 0.25.1

- The language server does not stop on a type with letters that are not ASCII (`Größe $size`)
  in a component, or on a variable with such letters in a conditional return type of a
  docblock (`($café is int ? A : B)`). The editor restarted it, and it stopped again on the
  same file.
- The bundled compiler reports an unclosed heredoc for `<<<"EOT` or `<<<'EOT` at the end of a
  file. Before, the language server stopped.

## 0.25.0

- A `#[Header]` property of a page is a prop, like a `#[Path]` property: the diagnostics report a
  `#[Header]` property that is not public or is static (E042), or that is a feed (E065). A
  `#[Header]` with no import gets W004 and its quick fix. A `Header` attribute of another library
  is not a prop.
- The bundled compiler renders no attribute for `phem:stop`, `phem:prevent`, `phem:lock`,
  `phem:scroll-into-view`, `phem:announce`, `phem:modal` and `phem:live` with a value other
  than `true` (`phem:announce={{ false }}`). With `true`, it renders the bare attribute
  (`data-phem-announce`).

## 0.24.0

- Go to definition works on the built-in Twig filters, functions and tests: it opens their
  `new TwigFilter()` declaration in `vendor/` (`{{ s|upper }}` opens Twig's `CoreExtension`).
- The completion, the hover and the signature help know the Twig items of `getFilters()`,
  `getFunctions()` and `getTests()` in the app, also with a runtime class
  (`[AppRuntime::class, 'money']`). Go to definition opens their declaration.

## 0.23.0

- The completion of the values of `phem-sortable` shows `marker`: `gap` shows a drag with a hole
  at the place of the item and a gap at the drop place.

## 0.22.0

- The completion of the targets of `phem-slider` shows `hiddenInput`: the bound field of a
  slider (`phem:bind`).
- The language server knows `#[Component(persistent: true)]`: a persistent function component
  is never a template component, because it needs a fiber.
- The Debugging section of the README tells you to set `PHEM_XDEBUG=1`: `phemc build` writes
  `.xdebug/phem.map` only with this environment variable.

## 0.21.0

- The completion of the targets of `phem-theme` shows `switch`: a `phem-toggle` switch for the
  dark theme.

## 0.20.0

- W005 accepts a `<title>` written directly in the `<head>` of a document: it is the default
  title of the document.
- The completion of the attributes of an HTML element shows `phem:prefetch`, and the compiler
  checks its value: `"mount"` loads the page of the link when the link shows, `{{ false }}` turns
  the prefetch off, and `"hover"` is the default. It warns when `phem:prefetch` is not on a link
  with an `href`.

## 0.19.0

- An `#[Id]` parameter of a function component is not a prop: the completion of the props does
  not show it, and the compiler does not ask for it.

## 0.18.0

- `phem:modal` is in the completion of the attributes, with its doc: a click on the link opens
  its page in a modal, with the URL of the link. W006 reports `phem:modal` on an element that is
  not a link with an `href`.

## 0.17.0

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
  (`NewComponent.phem`), with a parameter for each variable that it reads. Rename the new
  component with F2: its file gets the new name.
- The Stimulus controllers of the app (`assets/controllers/`) and of the packages complete in
  `data-controller`, with their parts and their values. The hover shows the doc comment and the
  file of a controller, and go to definition opens the controller file.
- The move of a `.phem` file or a folder to another directory changes the namespace of the moved
  files, and the imports and the qualified names of their functions and classes in the project.
- The rename of a component, a function or a class also renames its file, when the file has its
  name and declares nothing else: `Card` to `Panel` moves `Card.phem` to `Panel.phem`.
- An unused `use` import is faded (hint H002), with the quick fix "Remove the unused import".
- Organize Imports: removes the unused imports and sorts the other imports, in the order class,
  function, constant.

## 0.16.0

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

## 0.15.0

- `path('` and `url('` complete, hover and go to definition the routes of `config/routes/` and
  of the bundles. The server reads them in the router cache of the `dev` environment
  (`var/cache/dev/url_generating_routes.php`), which `phemc build` and `phemc watch` write. Go
  to definition goes to the controller method of the app (also `__invoke()`) or to the page. A
  localized route shows its name once (`about`). Requires phem with the new `phem:warmup`.
- Fix: a `#[Page]` with no path has no route in `path('`.

## 0.14.0

- Formatting of the markup. **Format Document** and `editor.formatOnSave` indent the markup,
  add the spaces in `{{ x }}` and `{% if a %}`, and remove the extra spaces between the
  attributes. The PHP code stays as written. A file with an error stays as written.

- Semantic highlighting of the markup. A tag that resolves to a component, the props of a
  component tag, the events (`onClick`), and the Twig names that are props, states, methods,
  parameters, variables, enum cases and Twig functions get the colors of the theme. Before, the
  grammar colored each capitalized tag as a component and each Twig name as a variable.

- Folding of the elements, the components, the slot tags, the Twig blocks
  (`{% for %}` to `{% endfor %}`), the classes, the methods, the functions, the `use` imports,
  the block comments and the regions (`// region` to `// endregion`).
  Before, the folds followed the indentation.

- Highlight of the names of a declaration in the file. The cursor on a component, a function, a
  method, a property, a prop, a constant or an enum case highlights its declaration, its tags,
  its imports, its PHP names, its Twig names and its Twig handlers. An assignment in the PHP
  code (`++$this->count`) has the color of a write.

- Open the compiled output. **Phem: Open Compiled Template** opens the Twig template of the
  markup at the cursor. Outside the markup, a quick pick shows the templates of the file.
  **Phem: Open Compiled PHP** opens the compiled PHP at the line of the cursor. The commands are
  in the command palette and in the context menu of the editor. The new setting
  `phem.phemc.buildDir` (default `var/phem`) is the build directory of `phemc build`.

- Tailwind CSS in `.phem` files. The extension adds `phem` to `tailwindCSS.includeLanguages`,
  so the Tailwind CSS IntelliSense extension completes, shows and checks the classes in
  `className`, also in `className={{ classes('px-4') }}`. The README shows how to turn on Emmet.

- Breakpoints in `.phem` files. With Xdebug 3.5 or later and `xdebug.path_mapping=1`, a
  breakpoint in the PHP code of a `.phem` file stops in its compiled PHP, and the debugger shows
  the `.phem` file.

- Twig extensions and routes of the app. The completion, the hover and go to definition of the
  Twig filters, functions and tests show the methods with `#[AsTwigFilter]`, `#[AsTwigFunction]`
  and `#[AsTwigTest]`. `path('` completes the routes of the `#[Route]` controllers.

- Go to Symbol in Workspace. `Cmd+T` (`Ctrl+T`) finds the components and the pages of the
  project, also of the packages. A query finds a page by its name (`team` or `tp` finds
  `TeamPage`) or by its path (`/team`). A page shows its paths, and a component shows its
  namespace.

- Skeletons of a new file. In an empty `.phem` file, the completion shows `component`,
  `class component` and `page`. Each skeleton writes the `<?phem` tag, the namespace of the
  PSR-4 directory of the file (`src/Ui/Common/Counter.phem` is in `App\Ui\Common`), the
  imports, and the name of the file. A page gets the `Page` suffix and a path in kebab case
  (`TeamMembers.phem` gives `TeamMembersPage` with `/team-members`).

- Tag editing. When you type the `>` of an open tag, the extension adds the closing tag:
  `<Card.footer>` becomes `<Card.footer>|</Card.footer>`. It adds nothing in PHP code (`->`), in
  Twig code, in an attribute value and after a void element (`<br>`). The new setting
  `phem.autoClosingTags` (default `true`) turns it off. When you change the name of a tag, the
  name of its closing tag changes too: the extension turns on `editor.linkedEditing` for the
  `.phem` files.

- Signature help in the arguments of a call: the parameters of a PHP function or method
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

## 0.13.0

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

## 0.12.0

- Completion for the `palette_script()` Twig function of the `phem-palette` controller.

## 0.11.0

- The language server does not report E054 and E055 any more: the `#[Async]` event handlers
  are removed from phem. W004 does not check the `use` import of `#[Async]` any more.

## 0.10.1

- The language server reads the docblocks with the same code as the component catalog of
  `phemc components`. The hover and the docblock types do not change.

## 0.10.0

- A handler call in the markup that gives an argument to a `Phem\Reply` parameter shows the
  E047 error, as for a `Phem\Event` parameter. The hover of an `on*` attribute names
  `Phem\Reply`, and the help of an impure `render()` names `$reply->refresh()`.

## 0.9.0

- Completion for `phem:lock`, which disables the element of a handler while its
  event runs. A `phem:lock` on an element with no handler shows the W006 warning.

## 0.8.1

- A variable named after a Twig word operator (`matches`, `in`, `and`…) in the place of an
  operand, such as `{% for id in matches %}`, is a variable: no false error for an unknown
  variable.

## 0.8.0

- A field with an optional `Bound` prop can have its own `value` or `checked` next to
  `phem:bind`, with no E033.
- E068 for a class or a function with a reserved name of PHP (`Switch`, `List`).
- A call of a method in the markup of a class component (`{{ text() }}`) calls the method of
  the class. A call of a private method gives E067.

## 0.7.0

- A named slot tag is now `<Card.footer>`, not `<Card:footer>`: highlighting, completion after
  `<Card.`, hover and go-to-definition. The old form gives an error with a hint, and the
  completion after `<Card:` writes the new name.
- A named slot or the children can be a prop with markup: `<Card footer={{ <em>Saved</em> }} />`.
  Completion, hover and go-to-definition for it.

## 0.6.0

- Completion for the Phem attribute `phem:shortcut`, and diagnostics for its keys.
- `phem:key` and `phem:shortcut` take the `mod+` modifier: Command on a Mac, Ctrl on other
  systems.
- Completion for the `theme_script()` Twig function of the `phem-theme` controller.
- Completion for the Phem attribute `phem:announce`, and a diagnostic for a text value.

## 0.5.1

- The README links to the documentation at https://phem.dev.

## 0.5.0

- The extension id is now `yceruto.phem` (before: `phem.phem`). Uninstall the old
  extension: `code --uninstall-extension phem.phem`.
- Completion for the Phem attributes `phem:scroll-into-view` and `phem:keep-scroll`.
- Completion for the Phem attributes `phem:key`, `phem:stop`, `phem:prevent` and `phem:poll`,
  and for the events `onVisible` and `onPoll`.
- The files are now `.phem` files that open with `<?phem` (before: `.phpm` and `<?phpm`). The
  language id is now `phem`.
- Find references on a component, a function, or a method: the tags of a component, the calls
  of a function, and the calls and the Twig handlers of a method, in the `.phem` files of the
  project. `Cmd`+click on a declaration also shows them.
- A usage count (`2 usages`) above each component, function, and method. Click it to see the
  usages, then click one to go to it.
- Completion for the Phem attribute `phem:error`: on an HTML element, and on the tag of a
  component with an `id` prop. The diagnostics show the new E061.
- Class names in markup: completion of the cases and the constants after `OrderStatus.` (and
  `cases()` of an enum), and of the pages in `path(` and `url(`, with their import. Go to
  definition and hover on the class and on the case. The diagnostics show the new E062, E063 and
  E064.
- The extension runs the Phem language server (the `phemc-lsp` crate of the compiler). The
  completion, the definition, the hover, and the outline come from the server. The JavaScript
  copy of the parser is removed. The PhpStorm plugin uses the same server.
- The extension contains the server, compiled to WebAssembly, and runs it with the Node of
  VS Code. You do not need a `phemc` binary.
- The diagnostics of the compiler show as you type, also for unsaved changes. Before, they
  showed only on save, and only with a `phem.phemc.path` setting.
- `phem.phemc.path` now runs a native `phemc lsp` as the server. Empty: the bundled server.
- Completion for the Phem attributes `phem:bind`, `phem:live` and `phem:progress`.
- The **Phem: Restart Language Server** command starts the server again. Use it after you
  install a new server build.

## 0.4.0

- Completion for the Phem attributes of an HTML element: `phem:loading`, `phem:debounce`, and
  `phem:throttle`. In the Twig value of `phem:debounce`, completion also suggests `'blur'`.
- A `#[Prop(rest: true)]` property of a class component is its rest prop. Completion and hover
  do not show it as a named prop, and the outline shows it as "rest props".
- A property of a class component is a prop only with `#[Prop]` (or `#[Path]` on a page).
  Completion, hover, and the outline do not show the other public properties as props.
- A function is a component only with `#[Component]`, as a class. The other functions of a
  `.phpm` file are plain PHP functions: completion does not suggest them as component tags.
- The project is now Phem. The extension id is `phem.phem`, the language id is `phpm`, and
  the files are `.phpm` files that open with `<?phpm`. The compiler is `phemc`, and the settings
  are `phem.phemc.path` and `phem.phemc.sourceDir`.
- Completion for class members after `->`, `?->`, and `::`, with the parents, the traits, the
  interfaces, and the docblock types. Completion for variables after `$`.
- Twig completion: variables (PHP scope, class properties and methods, `{% for %}`,
  `{% set %}`, `loop`), attributes after a dot (properties, methods, getters, array keys),
  filters, tests, functions (Twig and Symfony), tags with the end tags of the open blocks, and
  the route names in `path('...')` and `url('...')`.
- Twig tags that the extension does not know (new Twig tags, or tags of extensions like
  `{% component %}`) open a block when their end tag follows. Completion gives their end tag,
  and hover shows the block of an end tag.
- HTML completion: element names, attributes per element, global and ARIA attributes, and the
  values of the enumerated attributes.
- Go to definition and hover for components, slots, props, classes, functions, members, PHP
  variables, Twig variables and attributes, handlers, and route names. Hover for the Twig
  filters, functions, tests, tags, and the HTML elements and attributes.
- An outline: the namespace, the components with their props and slots, the pages with their
  paths, and the classes with their members.
- phemc diagnostics on save, with the new `phem.phemc.path` and `phem.phemc.sourceDir` settings. It
  uses `phemc check --format json`.
- The `.`, `>`, `|`, `$`, `%`, `'`, and `"` characters start the completion where it applies.
- Completion and hover for the built-in `<Root>` component (`Phem\Root`): its `tag` prop and
  its `children`. Completion adds the `use Phem\Root;` import.

- The Twig delimiters `{{ }}` and `{% %}` are one bracket pair, and they always have the color of
  the first bracket level. Before, the two braces of a delimiter had different colors, and the
  color changed with the depth (yellow in a template, blue in a function body).

## 0.2.0

- Completion for component tags, with the required props and the import of the component.
- Completion for props, named slots (`<Card:footer>`), Phem events, and closing tags.
- Completion for `use`, `use function`, and `use const` statements, from the `.phpm` files and the
  Composer autoload maps.
- Completion for class and function names in PHP code, with the `use` statement.
- A new icon: the elePHPant with a Twig sprig. The extension has a 128x128 icon too.

## 0.1.0

- First release: syntax highlighting for `.phpm` files (PHP, markup literals, Twig), and comments
  that use `{# #}` inside markup.
