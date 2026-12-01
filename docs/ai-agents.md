# Use Phem with coding agents

This page shows you how to give a coding agent (Claude Code, Codex, Cursor or any agent that can run a shell command) the correct data to write `.phem` code. The agent reads the docs of the installed version of Phem and the components of the installed packages, and it checks its code with the compiler.

## Know what the agent gets

The `phemc` commands give the agent four kinds of text. Each text has a stable key, so the agent can read it again later:

| Command | Text | Key |
|---|---|---|
| `phemc docs` | The docs of the installed version of Phem, in the `phemc` binary | `events`, `events#poll-the-server` |
| `phemc components` | The components of the app and of the installed packages, from their sources | `Acme\Ui\Dialog` |
| `phemc examples` | The examples that the packages ship | `Acme\Ui\Examples\DialogFormDemo` |
| `phemc docs <package>` | The guide that a package ships for agents | `acme/ui`, `acme/ui#naming` |

`phemc search` searches all of them. The same query always gives the same result, and the commands need no network and no API key.

The texts are small. The docs of Phem are about 170,000 tokens, and the agent needs its context for your code. The section map of the docs (`phemc docs --toc`) is about 7,600 tokens, the map of the components of `phem/ui-base` (`phemc components`) is about 1,800 tokens, and one component or one doc section is about 500 tokens.

## Follow the workflow

Tell the agent to use this workflow for each task that writes `.phem` code:

1. **Load the maps once.** Run `phemc docs --toc` and `phemc components`. The agent then knows the keys of the docs and the component families.
2. **Look up before you write.** Run `phemc search "<the task in a few words>"`, then read the 1 to 3 best keys: `phemc docs <key>`, `phemc components <name>`, or `phemc examples <key>`.
3. **Compose from an example.** Start from the closest example of the package, and use the props and the parts that `phemc components` shows. A part goes inside the component that the anatomy shows.
4. **Check after you write.** Run `phemc check <file>` for each changed `.phem` file. The command exits with code 1 when the file has an error. Correct the errors and check again.

For example, for "a settings dialog with a form":

```sh
vendor/bin/phemc search "dialog with a form"
vendor/bin/phemc examples DialogFormDemo
vendor/bin/phemc components Dialog
vendor/bin/phemc check src/Ui/SettingsDialog.phem
```

`phemc check -` checks a text on stdin before the agent saves it. Give `--stdin-path` with the path of the file, so the imports and the other components resolve:

```sh
cat draft.phem | vendor/bin/phemc check - --stdin-path src/Ui/SettingsDialog.phem --format json
```

## Connect the agent to the MCP server

`phemc mcp` gives the same texts as tools of the Model Context Protocol (MCP), so the agent can call them without a shell: `phem_search`, `phem_doc`, `phem_components`, `phem_component`, `phem_examples` and `phem_check`. The server also gives the agent the workflow above when it starts. For Claude Code, run this command from the project root:

```sh
claude mcp add --scope project phem -- vendor/bin/phemc mcp
```

To add the server to Cursor, VS Code, Codex or another agent, and to check it, see [Connect a coding agent to the MCP server](mcp-server.md).

## Add the workflow to the instructions of the agent

Most agents read a file of instructions in the project, for example `AGENTS.md` or `CLAUDE.md`. Copy this text into it:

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

The Phem plugin for [Claude Code](https://claude.com/claude-code) does all of this for you. It gives Claude Code these parts of the application:

- **Language server** (`vendor/bin/phemc lsp`): after each edit of a `.phem` file, Claude Code gets the `phemc` errors, warnings and hints. Its `LSP` tool also gets go to definition, find references, hover and the outline
- **MCP server** (`vendor/bin/phemc mcp`): the tools of [`phemc mcp`](mcp-server.md#know-the-tools), so you don’t need `claude mcp add`
- **Skills**: `phem` loads the [cheatsheet](cheatsheet.md), the list of the docs (`phemc docs`) and the workflow (look up, write, check). `phem-ui` loads the components of the installed packages (`phemc components`) and the workflow to start from an example
- **Check hook**: after each write or edit of a `.phem` file, the hook runs `phemc check <file>`. An error stops Claude (exit code 2) with the diagnostics, so it corrects the file. A warning goes to Claude as context. Another file, a project with no `phemc`, or a project that `phemc` can't read doesn't stop Claude

Install the plugin:

```sh
claude plugin marketplace add phemphp/phem
claude plugin install phem@phem
```

In a running session, run `/reload-plugins` after the install. The plugin runs the `vendor/bin/phemc` of each project that has one, so use it only in projects that you trust.

The server starts the first time Claude Code edits a `.phem` file. After each edit, the conversation shows a summary such as `Found 1 new diagnostic issues in 1 files`, and **Ctrl+O** shows the diagnostics. If the server doesn’t start, open `/plugin` and read the **Errors** tab. For more, see `editors/claude-code/README.md`.

You don’t need the text of [Add the workflow to the instructions of the agent](#add-the-workflow-to-the-instructions-of-the-agent) with the plugin: the skills give it.

## Give the docs to another LLM

The website has the docs for the LLMs, as [llms.txt](https://llmstxt.org) proposes:

- **`/llms.txt`**: one line for each doc, with a link to its raw Markdown (`/events.md`)
- **`/llms-full.txt`**: all the docs in one file, in the order of the navigation, without the changelog. It is about 175,000 tokens: give it to a chat that has no shell, and prefer the `phemc` commands in an app, because they give the docs of the installed version and the components of the app

## Check what the agent finds

The search finds a text by its words, the words of its headings, and the `@aliases` of a component. When the agent doesn't find a text that it needs, add a query to a retrieval eval, and run it in CI. The file is a YAML list of queries, each with the keys that must be in its top 20 (or `--limit`):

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

The command prints the recall and the keys that it doesn’t find, and exits with code 1 when a key isn’t in the top 20:

```text
phemc: retrieval eval: 2 quer(ies), 3/3 key(s) in the top 20 (recall@20 100.0 %)
```

To make a package easy to find, see [Help coding agents use the components](package-authoring.md#help-coding-agents-use-the-components).

## Command reference

`phemc docs`, `phemc components`, `phemc examples` and `phemc search` run from the project root. Any agent that can run a shell command can use them. The texts match the installed versions:

- **Docs**: the docs of Phem are in the `phemc` binary, so they match the installed `phem/phem`
- **Components**: the catalog comes from the `.phem` files of the application and of the installed packages (`vendor/`). The docblocks, the props, the default values, the cases of an enum prop, and the `#[Context]` and `#[Provide]` attributes give its content
- **Examples and guides**: a package can give its examples and a guide for agents (see [Help coding agents use the components](package-authoring.md#help-coding-agents-use-the-components))

Each text has a stable key. A doc is its file name (`events`), and a section adds the anchor of its heading on the website (`events#poll-the-server`). A component or an example is its FQCN (`Acme\Ui\Dialog`). The guide of a package is the package name (`acme/ui`), and a section of it is `acme/ui#naming`.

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

The commands take these options:

| Option | Default | Effect |
|---|---|---|
| `--format <format>` | `md` | `md` prints Markdown for the agents; `json` prints JSON for the tools |
| `--src <dir>` | `src` | The source root of the application |
| `--package <name>` | none | `phemc components` and `phemc examples` show only this package (`app` for the application) |
| `--limit <n>` | `20` | `phemc search` gives `n` results |
| `--eval <file>` | none | `phemc search` runs a retrieval eval (see [Check what the agent finds](#check-what-the-agent-finds)) |

A family is the components of one file. Its root has the name of the file. A part goes inside the components of its `#[Context]` types, so the anatomy of a root comes from the sources:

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

`phemc search` is a lexical search (BM25). It reads each text with a context: the title and the headings of a doc section, or the family of a component. It splits `DialogPopup` into `dialog` and `popup`, it keeps a code such as `E042` whole, and it finds a component by the words of its `@aliases` tag. The same query always gives the same result:

```text
$ phemc search "dialog with a form"
1. `Acme\Ui\Examples\DialogFormDemo` (example) DialogFormDemo — example of Dialog (acme/ui), uses Dialog, DialogTrigger, DialogPopup, DialogTitle, Button
   Dialog with a form.
2. `forms#warn-about-unsaved-changes` (doc) Handle forms › Warn about unsaved changes — This guide shows you how to get the data of a form in a handler.
   A bound field that the user changed, and that the server hasn’t received yet, gets the `phem-dirty` class.
```

A wrong key is an error with the closest keys: ``phemc: no component `Dialogg`. Did you mean `Acme\Ui\Dialog`, …?``.
