# Use Phem with Coding Agents

Use `phemc` to give your coding agent access to the docs and components installed in your project. An agent with shell access can also check the `.phem` files it writes. These commands run locally without an API key.

To let an agent fill in forms or press buttons in a running app, see [the browser agent bridge](agents-in-the-page.md).

## Know What the Agent Gets

Each command returns entries with stable keys. Use the key to read one section, component or example.

| Command | Text | Key |
|---|---|---|
| `phemc docs` | Documentation built into your version of the compiler | `events`, `events#poll-the-server` |
| `phemc components` | Components in your app and its packages | `Acme\Ui\Dialog` |
| `phemc examples` | Examples included in installed packages | `Acme\Ui\Examples\DialogFormDemo` |
| `phemc docs <package>` | A package's guide for agents | `acme/ui`, `acme/ui#naming` |

`phemc search` looks across all four sources. To keep the agent's context small, start with the section titles (`phemc docs --toc`) and component names (`phemc components`), then read only the entries the task needs.

## Follow the Workflow

When you ask an agent to write `.phem` code, have it follow these steps.

1. Run `phemc docs --toc` and `phemc components` once to list the available sections and components.
2. Run `phemc search "<task>"`. Read the most relevant results with `phemc docs <key>`, `phemc components <name>` or `phemc examples <key>`.
3. Adapt the closest example. Check which props are available and how the parts nest with `phemc components <name>`.
4. Run `phemc check <file>` on each changed `.phem` file. Exit code 1 means the file has errors. Fix them and run the check again.

For example, an agent building a settings dialog with a form could use these commands.

```sh
vendor/bin/phemc search "dialog with a form"
vendor/bin/phemc examples DialogFormDemo
vendor/bin/phemc components Dialog
vendor/bin/phemc check src/Ui/SettingsDialog.phem
```

To check a draft before saving it, pipe it to `phemc check -`. Pass the file's future path with `--stdin-path`, so imports and other components resolve:

```sh
cat draft.phem | vendor/bin/phemc check - --stdin-path src/Ui/SettingsDialog.phem --format json
```

## Connect the Agent to the MCP Server

`phemc mcp` exposes the same texts as Model Context Protocol (MCP) tools, so the agent can call them without a shell: `phem_search`, `phem_doc`, `phem_components`, `phem_component`, `phem_examples` and `phem_check`. The server also hands the agent the workflow above when it connects. For Claude Code, run this from the project root:

```sh
claude mcp add --scope project phem -- vendor/bin/phemc mcp
```

For Cursor, VS Code, Codex and other agents, see [Connect a coding agent to the MCP server](mcp-server.md).

## Add the Workflow to the Agent's Instructions

Most agents read an instructions file in the project, like `AGENTS.md` or `CLAUDE.md`. Copy this into it:

```markdown
## Phem

This app uses Phem: `.phem` files are PHP with markup literals. Before you write `.phem` code:

- Run `vendor/bin/phemc docs --toc` and `vendor/bin/phemc components` once, to know the keys.
- Run `vendor/bin/phemc search "<task>"`, then read the best keys with `vendor/bin/phemc docs <key>`,
  `vendor/bin/phemc components <name>` or `vendor/bin/phemc examples <key>`.
- Start from the closest example, and use only the props and the parts that `phemc components` shows.
- After each change, run `vendor/bin/phemc check <file>` and correct all the errors.
```

The commands print Markdown. Add `--format json` when a tool reads the output.

## Use Claude Code

The Phem plugin for [Claude Code](https://claude.com/claude-code) sets all of this up for you:

```sh
claude plugin marketplace add phemphp/phem
claude plugin install phem@phem
```

In a running session, run `/reload-plugins` after installing. The plugin adds:

- **Language server** (`vendor/bin/phemc lsp`): after each edit of a `.phem` file, Claude Code gets the `phemc` errors, warnings and hints. Its `LSP` tool also gets go to definition, find references, hover and the outline.
- **MCP server** (`vendor/bin/phemc mcp`): the [`phemc mcp` tools](mcp-server.md#know-the-tools), without `claude mcp add`.
- **Skills**: `phem` loads the [cheatsheet](cheatsheet.md), the list of docs (`phemc docs`) and the look-up, write, check workflow. `phem-ui` loads the installed packages' components (`phemc components`) and the workflow for starting from an example.
- **Check hook**: after each write or edit of a `.phem` file, it runs `phemc check <file>`. An error stops Claude (exit code 2) with the diagnostics, so it fixes the file; a warning goes to Claude as context. Other files, and projects without a working `phemc`, don't stop Claude.

With the plugin, you don't need the [instructions snippet](#add-the-workflow-to-the-agents-instructions): the skills provide it.

The language server starts the first time Claude Code edits a `.phem` file. After each edit, the conversation shows a summary like `Found 1 new diagnostic issues in 1 files`, and **Ctrl+O** shows the diagnostics. If the server doesn't start, open `/plugin` and read the **Errors** tab. For more, see `editors/claude-code/README.md`.

> [!WARNING]
> The plugin runs the `vendor/bin/phemc` of each project that has one. Only use it in projects you trust.

## Give the Docs to Another LLM

The website publishes the docs for LLMs, following [llms.txt](https://llmstxt.org):

- **`/llms.txt`**: one line per doc, linking to its raw Markdown (`/events.md`).
- **`/llms-full.txt`**: all the docs in one file, in navigation order, without the changelog (about 175,000 tokens).

Use `/llms-full.txt` for a chat that has no shell. In an app, prefer the `phemc` commands: they match your installed version and know your app's components.

## Check What the Agent Finds

The search matches a text's words, its headings, and a component's `@aliases`. When the agent misses something it needs, add the query to a retrieval eval and run it in CI. The eval is a YAML list of queries, each with the keys that must appear in its top 20 (or `--limit`):

```yaml
# tests/retrieval.yaml
- query: a modal with a form
  expect: [Acme\Ui\Dialog, Acme\Ui\Examples\DialogFormDemo]
- query: debounce the search input
  expect:
    - events#control-when-typing-sends-an-event
```

```sh
vendor/bin/phemc search --eval tests/retrieval.yaml
```

It prints the recall and any missing keys, and exits with code 1 when a key isn't in the top 20:

```text
phemc: retrieval eval: 2 quer(ies), 3/3 key(s) in the top 20 (recall@20 100.0 %)
```

To make a package easy to find, see [Help coding agents use the components](package-authoring.md#help-coding-agents-use-the-components).

## Command Reference

Run `phemc docs`, `phemc components`, `phemc examples` and `phemc search` from the project root. Their output always matches what's installed:

- **Docs** are built into the `phemc` binary, so they match the installed `phem/phem`.
- **Components** come from the `.phem` files of the app and the installed packages (`vendor/`): their docblocks, props, defaults, enum cases, and `#[Context]` and `#[Provide]` attributes.
- **Examples and guides** come from the packages that ship them (see [Help coding agents use the components](package-authoring.md#help-coding-agents-use-the-components)).

A doc's key is its file name (`events`); a section adds its heading's website anchor (`events#poll-the-server`). A component or example's key is its FQCN (`Acme\Ui\Dialog`). A package guide's key is the package name (`acme/ui`), and a section is `acme/ui#naming`.

| Command | Output |
|---|---|
| `phemc docs` | The docs, one line each |
| `phemc docs --toc` | The key and the title of each section of the docs |
| `phemc docs <key>` | A doc, a section with its subsections, or the guide of a package |
| `phemc components` | The component families of each package, one line each, and the sections of the package guides |
| `phemc components <name>` | One component: its docblock, its imports, its props, its context, its parts and its examples |
| `phemc examples` | All the examples, one line each |
| `phemc examples <name>` | The examples of a component, or the code of one example |
| `phemc search <query>` | The 20 best keys for the query, with their context |

| Option | Default | Effect |
|---|---|---|
| `--format <format>` | `md` | `md` prints Markdown for the agents; `json` prints JSON for the tools |
| `--src <dir>` | from `composer.json` | The source root of the application. Without it, the commands read every directory of `autoload.psr-4` that has `.phem` files, or `src` (see [Find the Source Root](compiler.md#find-the-source-root)) |
| `--package <name>` | none | `phemc components` and `phemc examples` show only this package (`app` for the application) |
| `--limit <n>` | `20` | `phemc search` gives `n` results |
| `--eval <file>` | none | `phemc search` runs a retrieval eval (see [Check What the Agent Finds](#check-what-the-agent-finds)) |

### Component Output

A family is the components of one file, and its root has the file's name. A part goes inside the components of its `#[Context]` types, so the anatomy comes straight from the sources:

```text
$ phemc components Dialog
# Dialog — Acme\Ui\Dialog (acme/ui)

A modal dialog.

Import: `use Acme\Ui\Dialog; use Acme\Ui\DialogViewport; use function Acme\Ui\{DialogTrigger, DialogPopup, DialogTitle};`
Source: vendor/acme/ui/components/Dialog.phem
Also called: modal, lightbox

## Props

| Prop | Type | Default | Description |
|---|---|---|---|
| defaultOpen | bool | false | The dialog is open on the first render. |
| title | string | required |  |
| children | ?Html | null |  |
| ...attrs | the other attributes | [] |  |

## Anatomy

Dialog
├─ DialogPopup
└─ DialogViewport
   └─ DialogPopup
Other parts: DialogTrigger, DialogTitle

## Examples

- `Acme\Ui\Examples\DialogFormDemo` Dialog with a form.
```

The Description column is the first sentence of the prop's docblock: the docblock of a `#[Prop]` property (also when a parent class or a trait declares it), or the `@param` tag of a function component's parameter.

### Search Output

`phemc search` ranks matches using BM25. It searches headings, aliases and prop descriptions. A component's aliases count as much as its name, however long its docblock is. `DialogPopup` matches both `dialog` and `popup`. Error codes like `E042` stay intact.

```text
$ phemc search "dialog with a form"
1. `Acme\Ui\Examples\DialogFormDemo` (example) DialogFormDemo — example of Dialog (acme/ui), uses Dialog, DialogTrigger, DialogPopup, DialogTitle, Button
   Dialog with a form.
```

If you misspell a key, the error suggests the closest matches. For example, searching for the component `Dialogg` suggests `Acme\Ui\Dialog`.
