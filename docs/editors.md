# Use Phem in your editor

The Phem language server (`phemc lsp`) gives the editors the diagnostics of `phemc check` as you type, and completion, go to definition, find references, rename, formatting, hover and the outline of the `.phem` files. This page shows you how to set up each editor, and what the server does. For the coding agents, see [Use Phem with coding agents](ai-agents.md).

## Choose an editor

| Editor | Install | Server | Closing tag as you type | Open Compiled | Markup colors |
|---|---|---|---|---|---|
| [VS Code](#vs-code) | Marketplace extension | Bundled | Yes | Yes | TextMate grammar and semantic tokens |
| [PhpStorm](#phpstorm) | JetBrains Marketplace plugin | Bundled, or a `phemc` binary | Yes | Yes | TextMate grammar and semantic tokens |
| [Zed](#zed) | Zed extension | `vendor/bin/phemc` | Yes | No | Tree-sitter grammar, and semantic tokens with a setting |
| [Neovim](#neovim) | Config | `vendor/bin/phemc` | Yes, with the config | No | Tree-sitter grammar and semantic tokens |
| [Helix](#helix) | Config | `vendor/bin/phemc` | No | No | Tree-sitter grammar |

The VS Code extension and the PhpStorm plugin bundle the server compiled to WebAssembly, so they don’t need a `phemc` binary. The other editors run the `vendor/bin/phemc lsp` of the application, so the server has the same version as the compiler and the runtime. **Open Compiled** needs the code of a plugin. Zed adds the closing tag as you type from the grammar, and Neovim with a few lines of config (see [What the language server does](#what-the-language-server-does)).

## VS Code

Install the `yceruto.phem` extension from the Visual Studio Marketplace. It includes the server, so you don’t need `phemc`, PHP or Rust. Keep the built-in PHP extension (`vscode.php`) enabled: the extension uses its grammar for the PHP code.

The extension finds the project from the nearest `composer.json`. The `phem.phemc.sourceDir` (default `src`) and `phem.phemc.buildDir` (default `var/phem`) settings give the initialization options of the server. `phem.phemc.path` runs a native `phemc` binary instead of the bundled server. For the other settings and the troubleshooting, see `editors/vscode/README.md`.

The extension turns on the [Tailwind CSS IntelliSense](https://marketplace.visualstudio.com/items?itemName=bradlc.vscode-tailwindcss) extension in `.phem` files. You get the completion, the hover and the lint of the classes in `className`, also in `className={{ classes('px-4 py-2') }}` and in a list. The classes in the PHP code (`Phem\classes()`) get no completion. To turn on Emmet too, see [Tailwind CSS and Emmet](../editors/vscode/README.md#tailwind-css-and-emmet).

## PhpStorm

PhpStorm 2026.3 or later. Install the [Phem plugin](https://plugins.jetbrains.com/plugin/36117-phem) from the JetBrains Marketplace: open **Settings > Plugins > Marketplace**, and search for `Phem`. The plugin runs the bundled server with Node.js, or a `phemc` binary.

Open **Settings > Languages & Frameworks > Phem** to set the source directory, the build directory, the path of `phemc` and the path of Node.js. The plugin keeps the paths of the executables in the application settings, so a project can’t make PhpStorm run an executable. For more, see `editors/phpstorm/README.md`.

## Zed

Zed starts a language server only from an extension. Install the **Phem** extension: open **zed: extensions**, search for `Phem`, and click **Install**. The extension adds the `Phem` language for the `.phem` files, and it starts `vendor/bin/phemc lsp` in the root of the Zed project. So open the directory of `composer.json` in Zed. Zed opens a new project in Restricted Mode, and it starts the server only after you click **Trust and Continue**.

The extension uses the Phem Tree-sitter grammar (`editors/tree-sitter-phem/`), so the PHP code, the markup and the Twig code get their colors. When you type the `>` of a start tag, Zed adds the closing tag: `<ul>` becomes `<ul></ul>`. The `jsx_tag_auto_close` setting of Zed turns this off. In the markup, **editor: toggle comments** writes a Twig comment (`{# #}`).

The grammar colors each capitalized tag as a component. The semantic tokens of the server add what only the server knows: for example, an unknown tag (`<Missing />`) loses the color of a component, and a name in the Twig code gets the color of a prop, a method or a local variable. To get them, enable the semantic tokens, and give the initialization options when they are not the defaults. Add them to `.zed/settings.json` in the project, or to `~/.config/zed/settings.json`:

```json
{
  "languages": {
    "Phem": { "semantic_tokens": "combined" }
  },
  "lsp": {
    "phem": {
      "initialization_options": { "sourceDir": "src", "buildDir": "var/phem" }
    }
  }
}
```

`combined` adds the colors of the semantic tokens to the colors of the grammar. To start another `phemc`, set `lsp.phem.binary` (`{ "path": "/usr/local/bin/phemc", "arguments": ["lsp"] }`). **zed: open log** shows an error of the server start (see `editors/zed/README.md`).

## Use another editor

An editor with an LSP client can run `vendor/bin/phemc lsp` without a Phem plugin. The config has four parts:

- **File type**: the `phem` file type for the `.phem` files
- **Command**: `vendor/bin/phemc lsp`, started in the project root. The root is the directory of `composer.json`
- **Initialization options**: `sourceDir` and `buildDir` (see [What the language server does](#what-the-language-server-does))
- **Highlighting**: the Tree-sitter grammar in `editors/tree-sitter-phem/` parses the PHP code, the markup and the Twig code of a `.phem` file. Its `queries/` directory has the queries of Neovim and Helix. For another editor, write the queries for its capture names from these queries (see [the README of the grammar](../editors/tree-sitter-phem/README.md)). The TextMate grammar of the VS Code extension (`editors/vscode/syntaxes/phem.tmLanguage.json`) is for the editors that read TextMate grammars

The diagnostics, completion, hover, go to definition, find references, rename, formatting and the other standard LSP features work. Three features are custom requests, so they need some code in the editor: the closing tag as you type (`phem/closingTag`, see the autocmd of [Neovim](#neovim)), **Open Compiled Template** and **Open Compiled PHP** (`phem/compiledFiles`). Zed adds the closing tag from the grammar instead. Before a rename, save the `.php` files (see [What the language server does](#what-the-language-server-does)).

### Neovim

Neovim 0.11 or later. Add the server to `~/.config/nvim/init.lua`:

```lua
vim.filetype.add({ extension = { phem = 'phem' } })

vim.lsp.config('phem', {
  -- Starts the server in the root, so the relative path works in a subdirectory.
  cmd = function(dispatchers, config)
    return vim.lsp.rpc.start({ 'vendor/bin/phemc', 'lsp' }, dispatchers, { cwd = config.root_dir })
  end,
  filetypes = { 'phem' },
  root_markers = { 'composer.json' },
  init_options = { sourceDir = 'src', buildDir = 'var/phem' },
})
vim.lsp.enable('phem')
```

For the colors, install the Phem Tree-sitter grammar (`editors/tree-sitter-phem/`) and its queries with [nvim-treesitter](https://github.com/nvim-treesitter/nvim-treesitter) (the `main` branch, which needs the `tree-sitter` CLI). Add the parser to `init.lua`, then run `:TSInstall phem`:

```lua
vim.api.nvim_create_autocmd('User', {
  pattern = 'TSUpdate',
  callback = function()
    require('nvim-treesitter.parsers').phem = {
      install_info = {
        url = 'https://github.com/phemphp/phem',
        location = 'editors/tree-sitter-phem',
        queries = 'editors/tree-sitter-phem/queries/neovim',
      },
    }
  end,
})

vim.api.nvim_create_autocmd('FileType', {
  pattern = 'phem',
  callback = function()
    vim.treesitter.start()
  end,
})
```

Without `revision`, nvim-treesitter installs the grammar of the `main` branch. To install the grammar of your phem version, add `revision` with the tag of the release (for example `revision = 'v0.13.0'`). `:TSUpdate` installs it again after a change of `revision`. The grammar colors the PHP code, the markup and the Twig code, and the content of `<script>` and `<style>`. The queries also give the folds, and the indentation of nvim-treesitter (`indentexpr`, see its README). Neovim enables the semantic tokens of the server by default, and they add what only the server knows: for example, a name in the Twig code gets the color of a prop, a method or a local variable.

For the closing tag as you type, add this autocmd. After the `>` of a start tag, it asks the server for the closing tag (`phem/closingTag`) and inserts it after the cursor:

```lua
vim.api.nvim_create_autocmd('InsertCharPre', {
  pattern = '*.phem',
  callback = function(args)
    if vim.v.char ~= '>' then
      return
    end

    vim.schedule(function()
      local client = vim.lsp.get_clients({ bufnr = args.buf, name = 'phem' })[1]
      if not client or vim.api.nvim_get_current_buf() ~= args.buf then
        return
      end

      local win = vim.api.nvim_get_current_win()
      local tick = vim.api.nvim_buf_get_changedtick(args.buf)
      local params = vim.lsp.util.make_position_params(win, client.offset_encoding)
      client:request('phem/closingTag', params, function(err, tag)
        if err or type(tag) ~= 'string' or vim.api.nvim_buf_get_changedtick(args.buf) ~= tick then
          return
        end

        local row, col = unpack(vim.api.nvim_win_get_cursor(win))
        vim.api.nvim_buf_set_text(args.buf, row - 1, col, row - 1, col, { tag })
      end, args.buf)
    end)
  end,
})
```

### Helix

Add the language, the server and the Phem Tree-sitter grammar (`editors/tree-sitter-phem/`) to `.helix/languages.toml` in the project, or to `~/.config/helix/languages.toml`:

```toml
[language-server.phem]
# Helix starts the server in the root, and `sh` finds the relative path there.
command = "sh"
args = ["-c", "exec vendor/bin/phemc lsp"]
config = { sourceDir = "src", buildDir = "var/phem" }

[[language]]
name = "phem"
scope = "source.phem"
file-types = ["phem"]
roots = ["composer.json"]
language-servers = ["phem"]
grammar = "phem"

[[grammar]]
name = "phem"
source = { git = "https://github.com/phemphp/phem", rev = "main", subpath = "editors/tree-sitter-phem" }
```

Helix sends `config` as the initialization options. Helix finds `.helix/languages.toml` in the root of the Git repository. To get the grammar of your phem version, set `rev` to the tag of the release (for example `rev = "v0.13.0"`). Then fetch and build the grammar (a C compiler is necessary), and copy its queries to the runtime directory of Helix, with the same `rev`:

```sh
hx --grammar fetch && hx --grammar build
mkdir -p ~/.config/helix/runtime/queries/phem
for query in highlights injections indents; do
  curl -fsSL -o ~/.config/helix/runtime/queries/phem/$query.scm \
    https://raw.githubusercontent.com/phemphp/phem/main/editors/tree-sitter-phem/queries/helix/$query.scm
done
```

The grammar colors the PHP code, the markup and the Twig code, and the content of `<script>` and `<style>`. Helix has no semantic tokens, so a component tag gets its color from its capitalized name, and the Twig names get the color of a variable. Helix can’t add the closing tag as you type. `hx --health phem` shows the server, the parser and the queries that Helix found.

## Use Claude Code

The Phem plugin for Claude Code runs the `vendor/bin/phemc lsp` of the application: after each edit of a `.phem` file, Claude Code gets the diagnostics. The plugin also adds the MCP server, the skills and a check hook (see [Use Claude Code](ai-agents.md#use-claude-code)).

## What the language server does

`phemc lsp` runs the language server on stdin and stdout. It takes no command-line option. The editor can give two initialization options: `sourceDir` (default `src`), and `buildDir` (default `var/phem`). The server checks only the `.phem` files of `sourceDir`. `buildDir` is the build directory of `phemc build` (its `--out` option), relative to the project root: the server reads the compiled files there. The server reports the same diagnostics as `phemc check` while you type, and a warning for an `asset()` path with no file (see **Asset paths** below). After a change, the server lexes only the changed files again, and generates the code again only for the files whose input changed: the changed files, and the files that use a component, a parent class or a trait whose declaration changed. It adds completion, signature help, go to definition, find references, document highlight, folding, semantic tokens, formatting, rename, tag editing, a code lens with the usage count of each function, class and method, quick fixes (for E004, E010, E013, W004, H001 and H002), refactors of the markup (Wrap with Element and Extract Component), Organize Imports, hover, the outline of `.phem` files and the workspace symbols.

- **Signature help**: in the arguments of a call, the editor shows the parameters of the function or the method, and it marks the parameter of the argument at the cursor. It works for a PHP call (`$this->remove(`, `slugify(`, `Scientist::create(`, `new Scientist(`), a PHP built-in function (`mb_strlen(`), a Twig handler call (`onClick={{ remove(1, | ) }}`), a method of a Twig variable (`{{ user.like(| ) }}`), a Twig function (`{{ path('app_home', | ) }}`) and a Twig filter (`{{ name|split(| ) }}`, also a filter of the app: `{{ price|money(| ) }}`). A named argument (`force: true`, and `force = true` in Twig) marks its parameter. The commas of an array, a hash, a nested call and a string do not count. The signature shows the summary of the doc comment. An overloaded PHP built-in function (`strtr`, `session_set_save_handler`) shows each overload, and the editor selects the overload with the fewest parameters that takes the argument at the cursor: `strtr($s, |` selects `strtr(string $str, array $replace_pairs)`, and `strtr($s, 'a', |` selects `strtr(string $string, string $from, string $to)`
- **PHP built-in functions and classes**: the completion, the hover and the signature help know the functions, classes, interfaces, methods and constants of PHP 8.4 (the extensions Core, standard, date, SPL, pcre, json, mbstring, ctype, random, filter, hash, intl, Reflection, PDO, tokenizer, session, dom, SimpleXML, xmlwriter, xmlreader, xml, libxml, curl, sodium, openssl, zip, zlib, fileinfo, iconv and bcmath), in the PHP code and in the Twig code (`{{ at.format('Y') }}`). They come from the JetBrains `phpstorm-stubs`, so the server knows them with no PHP installed. A function, class or constant of the project or of `vendor/` with the same name comes first, and the built-in items come last in the list, also a namespace that only PHP declares (`Dom`). The hover of an overloaded built-in function shows each overload. A global function or constant needs no import: PHP finds it from a namespace. The hover of a global constant shows its name and where it is from (`PHP_EOL`, and also a constant of the project: `const LIMIT = 10;`), also on the string of `constant('App\\Ui\\LIMIT')` in the Twig code. Go to definition of a global constant of the project or of `vendor/` goes to its name in `const LIMIT = 10;` or in `define('LIMIT', 10)`, also from a `use const` import and from the string of `constant('LIMIT')` in the Twig code. Twig removes a single `\` from a string, so `constant('App\Ui\LIMIT')` is not a name of the constant: write `\\`. In `define('App\\Ui\\FLAG', 1)`, the name of the constant is `App\Ui\FLAG`, and go to definition goes to `FLAG`. A built-in symbol has no go to definition: the stubs never open in the editor. Find references on a built-in function, class or method gives its usages in the project (`mb_strlen($s)`, `new \DateTimeImmutable()`, `$at->format('Y')`), with no declaration. The rename of a built-in function, class or method, and of a method that a PHP interface declares (`count()` of `Countable`), stops with an error. The other extensions (`redis`, `gd`, `mysqli`, ...) have no completion
- **Generic types**: the server reads the `@template` tags of a class, and the type arguments of the `@extends`, `@implements` and `@use` tags of its child class (also with the `phpstan-` and `psalm-` prefixes). A method of the parent class that returns a template name gets the type argument. With `/** @extends ServiceEntityRepository<Scientist> */` on `ScientistRepository`, `$repo->find(1)->` completes the members of `Scientist`, and `foreach ($repo->findAll() as $s)` and `{% for s in repo.findAll %}` give `$s` the type `Scientist`. This also works through more than one parent (`ServiceEntityRepository<T>` extends `EntityRepository<T>`). A `@use` tag can be on the class or on the `use` statement of the trait. Without a type argument, a template name has the type of its bound (`@template T of Model`), or no type. A variable with a generic type also binds the template names of its class: with `/** @var Box<int, Scientist> $box */` (or a `@param` tag, also in Twig: `{{ box.get. }}`), `$box->get()->` completes the members of `Scientist`. The template names of a method or a function get the types of the arguments of the call: `@param class-string<T> $className` with `getRepository(Scientist::class)` (also a named argument: `className: Scientist::class`), and `@param T $value` with `pick($scientist)`. So `$em->getRepository(Scientist::class)->find(1)->` completes the members of `Scientist`. A template name of a method with no argument for it has the type of its bound. The constructor arguments (`new Box($scientist)`) and the method calls in Twig do not bind the template names
- **Twig extensions and routes of the app**: the completion, the hover, go to definition and the signature help of the Twig filters, functions and tests also show the methods of the app with `#[AsTwigFilter]`, `#[AsTwigFunction]` and `#[AsTwigTest]`. Go to definition goes to the method. The signature drops the parameters that Twig gives: the value of a filter or a test, the environment, the context, the charset and the sandbox state (`formatMoney(int $cents, string $currency = 'EUR')` with `#[AsTwigFilter('money')]` shows `money(currency = 'EUR')`). An app item with the name of a built-in item replaces it. `path('` and `url('` also complete the routes of the `#[Route]` attributes of the controllers, with the class prefix of the path and of the name, and the default name of Symfony (`App\Controller\ApiController::export` gives `app_api_export`). The hover and go to definition of a route name go to the method. The server reads only the `.php` files of the `autoload` PSR-4 directories of `composer.json` (usually `src/`), not the `autoload-dev` directories (tests and fixtures). It reads them on disk, so save a `.php` file to see its change. The type of an environment parameter must resolve to `Twig\Environment` through the `use` imports of the file. The routes of `config/routes/` and of the bundles come from the router cache (see the next item)
- **Routes of the router cache**: `path('` and `url('` also show the other routes of the router cache of the `dev` environment (`var/cache/dev/url_generating_routes.php`): the routes of `config/routes/` (YAML, PHP or XML files) and of the bundles (`_profiler_home`). The server can't run `bin/console`, so it reads this file. `phem:warmup` writes it, so `phemc build` and `phemc watch` keep it up to date. Symfony also writes it on a request in debug mode. The server reads the file again when its modification time or its size changes
  - **Hover**: the path (`/blog/{slug}`) and the controller (`App\Controller\BlogController::show()`, or a service: `web_profiler.controller.profiler::homeAction`)
  - **Go to definition**: the method of a controller of the app (`Class::method`, or `__invoke()` of an invokable class), or the `.phem` page of a page route (`controller: App\Ui\BlogPage`). A service controller and a class outside the `autoload` directories have no definition
  - **Localized routes**: the routes of the locales (`about.en`, `about.fr`) give one route with the name that the Twig code uses (`about`), with the path of the first locale
  - **Live routes first**: a route of a `.phem` page or of a `#[Route]` controller replaces a route of the cache with the same name, or with the same page or controller. So the old name of a renamed or a removed route doesn't show before the next warmup. A `#[Page]` with no path has no route of its own: its routes come from the route file
  - **Not shown**: the `phem_event.*` routes and the class-name aliases (`path(BlogPage)` uses the class)
  - **Changes**: after you change a file in `config/routes/`, run `phemc build` (a `.phem` change in `phemc watch` also does it). With an `APP_ENV` other than `dev`, the build writes another cache, so the editor shows the routes of the last `dev` build
- **Translation keys**: in the string of `{{ 'cart.|'|trans }}` and of `{{ t('cart.|') }}`, the completion shows the keys of the translation files of the app. Each item shows the text in the default locale, and its doc shows the text of each locale and the file of the key. The item replaces all the text of the string. The server reads the files of `translations/` and of its subdirectories (or of the `framework.translator.default_path` option), in the formats YAML, XLIFF (1.2 and 2.0), PHP and JSON. The name of a file gives its domain and its locale: `messages.en.yaml`, `admin+intl-icu.fr.xlf`. The nested keys of a YAML, PHP or JSON file join with a dot (`cart.empty`). The default locale is the `framework.default_locale` option of `config/packages/translation.yaml` or `framework.yaml` (`en` by default). A key that is not in the default locale shows the text of its first locale
  - **Domain**: the keys of the domain of the call: the second argument of `trans()` (`'user.|'|trans({}, 'admin')`), the third argument of `t()`, or a `domain:` argument. Without a domain, the domain of the last `{% trans_default_domain %}` before the string in the same markup, or `messages`. When an expression gives the domain (`trans({}, domain)`), the completion shows the keys of all the domains, and the doc shows the domain of each key
  - **Not shown**: the keys of the bundles (`validators`, `security`), because the server can't run `bin/console`, and the keys with the quote of the string (`it's` in `'...'`). The server reads the files on disk, so save a translation file to see its change
- **Asset paths**: in the string of `{{ asset('images/|') }}`, the completion shows the files and the directories of one level of the assets of the app. A directory item ends with `/` and opens the list again, and typing `/` in the path also opens it. The detail of a file item shows its file, and the doc of an image shows the image. The item replaces all the path. Go to definition (F12) on the path opens its file, and the hover shows the file and the image. A path with no file gets the warning `unknown-asset` (source `phem`), for example a typo in `asset('images/lgo.svg')`
  - **Paths**: the logical paths of AssetMapper, then the files of `public/`, as `asset()` finds them. A path that two directories have goes to the file of the first directory. The server reads the AssetMapper paths of the container cache of the `dev` environment (`var/cache/dev/`), so the paths of the bundles and their namespaces (`@symfony/stimulus-bundle/`) are there too. `phemc build` writes the cache (as for the routes). With no cache, the server reads the mapping form of `framework.asset_mapper.paths` in `config/packages/asset_mapper.yaml` or `framework.yaml`, else it uses `assets/`
  - **Not shown**: the dot files, the files of the `excluded_patterns` of the cache, the PHP files of `public/`, and, with AssetMapper, the compiled assets in `public/assets/` (the `framework.asset_mapper.public_prefix` option)
  - **Warning**: only for a call with one literal path (`asset('images/logo.svg')`). Not for a path with `~` or `#{}`, a second argument (a package), a URL or an absolute path. Without the container cache, a bundle can add a namespace that the server does not know, so the warning shows only when the directory of the path exists (`images/` for `images/lgo.svg`). With the `framework.assets.json_manifest_path` option (Webpack Encore), the manifest gives the paths, so the server shows no warning. A project with no asset directory (no AssetMapper directory and no `public/`, for example a package) gets no warning. A new or a deleted file in an `assets/` directory checks the files again. For a new file in `public/`, edit the `.phem` file
- **Twig code in a quoted attribute value**: the compiler compiles the Twig code in a quoted value (`href="/en{{ path('home') }}"`), and all the features of the Twig code work there too: the completion, the hover, go to definition, the signature help, find references, the semantic tokens and the highlight of the delimiters. For example, the route names complete in `href="/en{{ path('|') }}"`, and F12 on the path of `src="{{ asset('images/logo.svg') }}"` opens the file. A string of the Twig code can use the quote of the value (`title="{{ "Hi"|trans }}"`). The text of the value around the Twig code is not Twig code. The server reads the Twig code only when its `}}` is on the line of its `{{`: while you type `{{` in a value, the editor adds no `}}`, and the rest of the file must not become Twig code. Only `{{ }}` is Twig code in a value: `{% %}` is text there, as in the compiler
- **Skeletons**: in a new `.phem` file, the completion shows three skeletons: `component` (a function component), `class component` and `page` (a `#[Page]` class). The file must be empty, or have only one word at its start (`comp`). The namespace comes from the PSR-4 directory of the file (`src/Ui/Common/Counter.phem` is in `App\Ui\Common`), and the name from the name of the file (`Counter`). A page gets the `Page` suffix and a path in kebab case (`TeamMembers.phem` gives `TeamMembersPage` with `/team-members`). Outside the PSR-4 directories, the skeleton has no `namespace` line. The name and the page path are snippet placeholders, and the cursor goes into the `<div>`
- **Enum values**: in the value of a backed enum prop (`<Button variant="|" />`), the completion shows the values of the cases, in the order of the enum. Each item shows its case (`Variant::Outline`) and the doc comment of the case. The prop item writes `variant=""`, and the list of the values opens. The type names one enum, nullable or not, and each case has a literal value, as for E018. The enum can also be in a `.php` file
- **Quick fixes**: add the `use` import of an unknown component (E010, one fix for each component with the name) or of an attribute (W004), change the old slot syntax `<Card:footer>` to `<Card.footer>` in the tag and in its closing tag (E013), self-close a void element (E004, `<br>` becomes `<br />`, and a `</br>` directly after it goes away), remove the copy of a property (H001), and remove an unused import (H002). No import fix shows for a qualified name (`<Parts\Card>`, `#[\App\Component]`), for a function without `#[Component]`, for a page, for a tag whose name is a function import, or when the file imports or declares another symbol with the same short name
- **Refactors**: on a selection of markup, the server gives two code actions. The selection must cover complete sibling nodes of one markup literal (the white space around them doesn't count), or the cursor must be in an open tag (the element of the tag). A selection that cuts a node, that is in PHP code, or that is in the text of a `<script>`, a `<style>` or a `<textarea>` has no refactor. A refactor changes the indent of the lines, but not of a line whose white space is content: a line in a `<pre>`, a `<textarea>`, a `<script>` or a `<style>`, in an attribute value, or in Twig code
  - **Wrap with Element** (`refactor.rewrite`): the markup goes into a new `<div>`. Markup on one line stays on one line. Markup on more lines goes on its own lines, with one more indent. The linked edit of the tag names (see **Tag editing**) then changes the two names of the new tag together: put the cursor in `div` and type the new name
  - **Extract Component** (`refactor.extract`): the markup moves to a new function component in a new file of the same directory and namespace, and a tag of the new component replaces the markup. The name is `NewComponent` (`NewComponent2` when the directory has this file, the file declares or imports this name, or the namespace has it already). Rename it with F2: the rename also renames its file (not in PhpStorm, see **Rename limits**). Each variable that the markup reads from the code around it becomes a parameter, in the order of its first use: a prop, a state, a property, a parameter, a local variable, or a `{% for %}` variable. The type of a parameter is the class of the value (with its `use` import), the native type as written (`string`, `?int`), `array` for a list, else `mixed`. A union or an intersection keeps all its types (`Todo|Note`), or is `mixed` when a parent class in another file declares it. A class of the namespace whose short name is also an import gets its qualified name (`\App\Ui\Tag`). A handler of the class (`onClick={{ remove(todo.id) }}`) becomes a `\Closure` parameter, and the tag passes the handler (`remove={{ remove }}`). The `key` of the root element goes to the new tag, where the list has it. The markup goes into a fragment (`<>`) unless it is one element: more than one node, a Twig block (`{% for %}`), a Twig output or a text. The new file keeps the imports of the components, the enums and the classes that the markup uses. A global Twig variable (`app`) stays as it is. The server doesn't offer it when the selection has a `{% set %}` that binds its variable after the selection (a `{% set %}` in an element or in an `{% if %}` also does, but not in a `{% for %}` or in the content of a component), when the markup reads a variable named `key` or `children` (the tag can't pass it: `key` is the key of a list item, and Phem gives the content of the tag to `children`), and in an editor that can't create a file in a workspace edit (`resourceOperations`). The server also doesn't compute it for the automatic requests of the editor on each cursor move (`triggerKind` 2): the refactor menu and `Ctrl+.` show it

  ```php
  // src/Ui/TodoList.phem: select the <li>, then "Extract Component `NewComponent`"
  {% for todo in todos %}
      <NewComponent key={{ todo.id }} todo={{ todo }} remove={{ remove }} />
  {% endfor %}

  // src/Ui/NewComponent.phem: the new file
  #[Component]
  function NewComponent(Todo $todo, \Closure $remove): Node
  {
      return (
          <li>
              {{ todo.title }}
              <button onClick={{ remove(todo.id) }}>Remove</button>
          </li>
      );
  }
  ```

- **Organize Imports**: the server removes the unused imports of a `.phem` file (the imports of H002) and sorts the other imports (`source.organizeImports`). The class imports come first, then the `use function` imports, then the `use const` imports, each block in alphabetical order, with a blank line between the blocks. A group use (`use function App\Ui\{Avatar, Layout};`) stays a group on one line, with its names in order. The server gives no edit when the imports are already in order, or when other code or a comment is between two `use` statements or on their lines (`use Phem\Node; // note`). A CRLF file keeps its line breaks. VS Code runs it with **Organize Imports** (`Shift+Alt+O`) and with `"editor.codeActionsOnSave": {"source.organizeImports": "explicit"}`. PhpStorm shows it in the `Alt+Enter` list
- **Find references**: on a component, a function, a class, a method, a property, a prop, a slot, a class constant, an enum case or a global constant (`const` or `define()`), at its declaration or at a usage. A component has its tags (not the closing tags, the slot tags and the imports). A function and a method have their calls and the Twig handlers (`onClick={{ save }}`). A property or a prop has its PHP names (`$this->title`, `$title` in a function component), its Twig names (`{{ title }}`) and the attributes of the tags (`<Card title="Hello" />`). A slot also has the slot tags (`<Layout.footer>`, not the closing tags). A constant or a case has its PHP names (`Status::Open`, `self::SIZE`) and its Twig names (`{{ Status.Open }}`). A global constant has its PHP names (`LIMIT`, `\App\Ui\LIMIT`, not the `use const` import) and the string of `constant('App\\Ui\\LIMIT')` in the Twig code. Twig has no namespace, so this string always has the fully qualified name. `{{ LIMIT }}` is a Twig variable, not the constant. The names of the constants have case: `limit` is another constant. A PHP built-in function, class or method has its usages in the project, with no declaration (see **PHP built-in functions and classes**)
- **Document highlight**: on the same names as find references, the server gives the names of the declaration in the current file (`textDocument/documentHighlight`): the declaration, the tags, the closing tags, the slot tags, the imports, the attributes of the tags, the PHP names, the Twig names and the Twig handlers. The declaration and an assignment in the PHP code (`$this->count = 1`, `$this->count += 1`, `++$this->count`) write the value. The other names read it. The editor shows the two kinds in different colors. The search reads only the open documents, so it is fast on each move of the cursor
- **Folding**: the server gives the folding ranges of a `.phem` file (`textDocument/foldingRange`): an element, a component, a slot tag, a Twig block (`{% for %}` to `{% endfor %}`), a class, a method, a function, a group of `use` imports, a block comment (`/* */`, `{# #}`, `<!-- -->`) and a region of the PHP code (`// region` to `// endregion`, or `#region`). The last line of an element, a Twig block or a body (`</ul>`, `{% endfor %}`, `}`) stays visible. A range on one line doesn't fold, and an element or a block without its end doesn't fold. The editor uses these ranges and not the indentation
- **Semantic tokens**: the server tells the editor what each name of the markup is (`textDocument/semanticTokens/full`), and the editor colors it with its theme. The TextMate grammar sees only the shape of the text, so it colors each capitalized tag as a component and each Twig name as a variable. The server gives a token only to a name that it resolves: a component tag (`class`, with `defaultLibrary` for a built-in component such as `<Root>`), a prop or a slot of a component tag (`property`), an event attribute (`event`, `onClick`), and in the Twig code a prop, a state or a property (`property`), a method or a handler (`method`), a parameter (`parameter`), a local variable or a `{% for %}` variable (`variable`), a class constant (`property` with `readonly`), an enum (`enum`), an enum case (`enumMember`), a class (`class`), a function (`function`), and a Twig filter, function or test (`function`, with `defaultLibrary` for a built-in item). The grammar colors the other names: an unknown tag (`<Missing />`, the error E010 marks it), the HTML elements and attributes, the Twig tags, the strings and the PHP code. In VS Code, the theme must enable the semantic highlighting (`editor.semanticHighlighting.enabled`, most themes do)
- **Formatting**: the server formats the markup of a `.phem` file (`textDocument/formatting`) with the rules of [`phemc fmt`](compiler.md#phemc-fmt), and with the indent options of the editor (`tabSize` and `insertSpaces`). As with `--indent`, the server uses from 1 to 16 spaces: a smaller or a larger `tabSize` becomes 1 or 16. The PHP code stays as written. A file that does not parse gets no edits. VS Code formats with **Format Document** and `editor.formatOnSave`. PhpStorm formats with **Code > Reformat Code**, with the indent of **Settings | Editor | Code Style | Other File Types**
- **Rename**: on a component, a function, a class, a method, a property, a prop, a slot, a class constant, an enum case or a global constant (`const` or `define()`), at its declaration or at a usage. It changes the declaration, the tags, the closing tags, the slot tags (`<Layout.footer>`), the attributes of the tags (`<Card title="Hello" />`), the `use` imports (an import with an alias keeps its alias), the PHP names (`$this->title`, `Status::Open`), the Twig names (`{{ title }}`, `{{ Status.Open }}`), the class names in Twig (`path(TeamPage)`), the Twig handlers (`onClick={{ save }}`) and the strings of `constant('App\\Ui\\LIMIT')` in the Twig code. The rename of a prop of a function component also changes its variable in the function (`$title`). A method changes with the same method of its parent and child classes. A page with a default route name also changes this name in `path('app_ui_teampage')` and `url('...')`. A function or a class in a file with its name also renames the file, when the file declares no other function, class or constant: the rename of `Card` to `Panel` moves `src/Ui/Card.phem` to `src/Ui/Panel.phem`. The file keeps its name when a file with the new name exists already, and in an editor that can’t rename a file in a workspace edit (`resourceOperations`). The server refuses a rename that breaks the code, with a message: a declaration in a `.php` file or in a package, a component that another component replaces (`#[Component(replaces: ...)]`), the alias of an import (change it in the `use` statement), a prop of a component that another component replaces, the `children` slot (Phem gives the content of a tag to it by its name), `render()` and the magic methods, a method that a class outside the `.phem` files declares or overrides, a name that isn’t a PHP name, a component name that starts with a lowercase letter, a reserved name of PHP (E068, `$this`, a constant `class`, a global constant `true`, `false` or `null`), a global constant that the namespace, `vendor/` or PHP has already, a constant of a namespace with the name of a global constant (`App\Ui\PHP_EOL`: the names without a namespace would get it), a name that the namespace, the class, the file of the declaration or a file with a usage has already (an import, or a symbol of its namespace that the file uses), a property, a constant or a case that the class has already, a parameter or a variable that the function component has already, and a Twig variable of the markup (`{% for item in items %}`, `{% set label %}`) that would hide the new name of a prop or a property
- **Usages in `.php` files**: find references, the usage count and the rename also search the `.php` files of the project (not `vendor/` and `var/`). A call in a controller (`Initials('Ada')`) is a usage, and the rename changes it and its `use function` import. The server reads the `.php` files on disk: the VS Code extension and the PhpStorm plugin save the unsaved `.php` files before a rename, and another editor must save them first
- **Rename limits**: the declaration must be in a `.phem` file. A name in a string or a comment doesn’t change (`#[Component(replaces: 'App\Ui\Card')]`, a route name in PHP code, a route name with a `name:` argument, a Twig attribute that reads a getter: `user.fullName` for `getFullName()`). The string of `constant('...')` in the Twig code is the exception: it changes. A named argument (`new Card(title: 'x')`) doesn’t change. The rename doesn’t rename a file with other declarations or another name (`Cards.phem` with `Card` and `BigCard`). PhpStorm doesn’t rename the file
- **Move a file**: when you move a `.phem` file or a folder to another directory in the editor, the server changes the namespace of each moved file to the PSR-4 namespace of its new directory (`workspace/willRenameFiles`). It also changes the `use` imports of the moved functions, classes and constants (`use const`, a group import keeps its layout), the qualified names (`\App\Ui\Card`, `<\App\Ui\Card />`), the relative names of a moved file (`<Common\Layout />`), the strings of `constant('App\\Ui\\LIMIT')` in the Twig code and the default route names of a moved page (`path('app_ui_teampage')`), in the `.phem` and the `.php` files of the project. A file that used a moved name through its namespace gets an import, and a moved file gets an import for a name of its old namespace (also a constant: `use const App\Ui\LIMIT;`). A `define()` constant doesn’t change: its name is the string, not a name of the namespace of the file. Files that move together keep their names. A file keeps its namespace when it isn’t the PSR-4 namespace of its old path, when the new namespace already has one of its names, when the move changes the constant of a name without a namespace (the moved file brings a constant with the name of a global constant, or the file uses a global constant that the new namespace declares), when the new directory isn’t in a PSR-4 directory, and when you only rename the file in its directory (the class keeps its name: use **Rename** on the class). A name in a string or a comment doesn’t change. The server reads the moved files again at their new paths, also in an editor without a file watcher (`workspace/didRenameFiles`). VS Code supports these requests. PhpStorm doesn’t send them
- **Tag editing**: the server links the name of an open tag and the name of its closing tag (`textDocument/linkedEditingRange`), so a change of one name also changes the other. The VS Code extension uses it as a standard LSP feature. The PhpStorm plugin sends the request itself, because the LSP API of PhpStorm has no linked editing. It works for an HTML element, a component (`<Card>`), a slot tag (`<Card.footer>`) and a raw element (`<script>`). A self-closing tag, a fragment (`<>`) and two tags with different names have no link. The `phem/closingTag` request (a text document and a position) gives the closing tag to add after the `>` of an open tag (`"</Card.footer>"`), or `null`: in PHP code (`->`, `$a > $b`), in Twig code, in an attribute value, in a comment and after a void element (`<br>`), which must be self-closed. The VS Code extension and the PhpStorm plugin use it to add the closing tag as you type
- **Workspace symbols**: the server finds the components and the pages of the `.phem` files of the project and of its packages (`workspace/symbol`), also the unsaved changes of an open file. A query matches the characters of a name in their order, with no case: `team` and `tp` find `TeamPage`. A page also has one symbol for each route path, so the query `/team` finds the page of `#[Page('/team')]`. The container of a page shows its paths (`/team`), and the container of a component shows its namespace. The built-in components have no file, so they have no symbol. VS Code shows the symbols with **Go to Symbol in Workspace** (`Cmd+T`), and PhpStorm with **Navigate > Symbol**
- **Compiled output**: the `phem/compiledFiles` request (a text document and a position) gives the compiled files of a `.phem` file in `buildDir`: `{"php": {"uri", "line"}, "templates": [{"uri", "name", "line", "current"}]}`. The PHP file has the line of the position, because the compiled PHP keeps the line numbers of the `.phem` file. Each template has the line of its markup, from 0, and `current` marks the template of the markup at the position. A package file has the compiled files of the application that installs the package. When the file has no build output, the server refuses the request with a message (`No build output in `var/phem`. Run `phemc build`.`). The VS Code extension and the PhpStorm plugin use it for **Open Compiled Template** and **Open Compiled PHP** (see [Open the compiled output](debugging.md#open-the-compiled-output))
- **Stimulus controllers**: `data-controller="|"` shows the [built-in controllers](controllers.md), then the controllers of the app and of its packages. The server finds them as StimulusBundle does. The files of `assets/controllers/` are the controllers of the app: `clipboard_controller.js` is `clipboard`, and `admin/user_card-controller.ts` is `admin--user-card`. The packages that `assets/controllers.json` enables give their controllers, with the name of the `symfony.controllers` of their `assets/package.json` (`@symfony/ux-chartjs` gives `symfony--ux-chartjs--chart`). The server reads the `static targets` and the `static values` of each file, and of the parent class that the file imports. On the element of a controller, the completion shows its `data-<controller>-<name>-value` attributes. On each HTML element, it shows the `data-<controller>-target` attributes, with the controllers of the elements around it first, and their parts in the value. The hover of a controller name, a part or a value shows what it is: a built-in controller has a link to the docs, and a controller of the app has the first paragraph of the doc comment of its class and its file. Go to definition of a controller of the app goes to its class, a part to its name in `static targets`, and a value attribute to the value in `static values`. It also works on the tag of a component. The server reads the files on disk, so save a controller file to see its change. It does not read the `controller_paths` option of StimulusBundle, and it does not see the controllers that `app.js` registers itself

The server also checks the `.phem` files of the Composer packages together with the application:

- **Package components**: completion, definition and hover work for package components in the files of the application
- **Package errors**: the server shows an error of a package file in that file, also at its real path for a package of a Composer path repository. Only the application that installs a package checks its files, so a linked package in the same workspace doesn’t check itself
- **Reloads**: the server reads the package roots and files once, then again after a Composer change, after a package file changes on disk, and when a source directory or a package root appears or goes away
- **Wrong package root**: when it can’t read a package root (a bad `extra.phem.source`), it shows the error once (and again after a Composer change), and checks only the files of the application
