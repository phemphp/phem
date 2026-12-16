# Connect a Coding Agent to the MCP Server

`phemc mcp` is Phem's Model Context Protocol (MCP) server. A coding agent like Claude Code, Cursor, VS Code or Codex calls its tools to read the docs of your installed Phem version, find the components and examples of your installed packages, and check its `.phem` code with the compiler.

Every app that installs `phem/phem` already has it as `vendor/bin/phemc mcp`. It runs locally on stdin and stdout and needs no network or API key. For the workflow the agent follows, see [Use Phem with coding agents](ai-agents.md).

## Know the Tools

The server has six tools. Each returns the same text as a `phemc` command:

| Tool | What the agent gets | Same as |
|---|---|---|
| `phem_search` | The best docs, components and examples for a task | `phemc search "<task>"` |
| `phem_doc` | A doc or a section, or the keys of all the sections | `phemc docs <key>` |
| `phem_components` | The components of the app and of the installed packages | `phemc components` |
| `phem_component` | The props, the context and the anatomy of one component | `phemc components <name>` |
| `phem_examples` | The examples of the packages, as complete files | `phemc examples <name>` |
| `phem_check` | The errors and the warnings of a file or of a draft | `phemc check <file>` |

When the agent connects, the server sends it the workflow in its `instructions`: search, read the best keys, start from an example, then check each file. The tools read the project fresh on every call and never write anything. The arguments are in the [Tool Reference](#tool-reference).

## Prepare the Project

The server needs `phem/phem` installed (`composer require phem/phem` gives you `vendor/bin/phemc`) and PHP on the agent's machine, because `vendor/bin/phemc` is a PHP script that starts the binary for your platform.

It reads `composer.json`, `vendor/` and the source directories from its working directory. If the agent starts it somewhere else, pass the project root with `--project`. The server finds your source directories in `autoload.psr-4` of `composer.json`, so an app with one directory per kernel works as is: `phem_check` compiles a file with the components of its own directory, and `phem_components` and `phem_search` list the components of all of them (see [Find the Source Root](compiler.md#find-the-source-root)). To use one directory only, pass `--src` (relative to the project root):

```sh
vendor/bin/phemc mcp                                  # in the project root
vendor/bin/phemc mcp --project /path/to/app --src app # from another directory
```

Commit the agent's config file, so everyone on the project gets the server.

## Add the Server to the Agent

### Claude Code

Run this from the project root:

```sh
claude mcp add --scope project phem -- vendor/bin/phemc mcp
```

It writes `.mcp.json`:

```json
{
    "mcpServers": {
        "phem": {
            "command": "vendor/bin/phemc",
            "args": ["mcp"]
        }
    }
}
```

Claude Code starts the server in the directory where you run `claude`, so start it in the project root. It asks you to approve the server the first time. Run `/mcp` to see the server and its tools.

With the [Phem plugin](ai-agents.md#use-claude-code) you don't need `.mcp.json`: the plugin starts the same server, along with the skills, the check hook and the language server.

### Cursor

Add the server to `.cursor/mcp.json` in the project root. `${workspaceFolder}` is the project root:

```json
{
    "mcpServers": {
        "phem": {
            "command": "${workspaceFolder}/vendor/bin/phemc",
            "args": ["mcp", "--project", "${workspaceFolder}"]
        }
    }
}
```

Open **Cursor Settings › MCP** to see the server and its tools.

### VS Code

Add the server to `.vscode/mcp.json` in the project root. VS Code uses the `servers` key:

```json
{
    "servers": {
        "phem": {
            "type": "stdio",
            "command": "${workspaceFolder}/vendor/bin/phemc",
            "args": ["mcp", "--project", "${workspaceFolder}"]
        }
    }
}
```

Run **MCP: List Servers** from the Command Palette to start the server and see its tools in the chat's agent mode.

### Codex

Add the server to `.codex/config.toml` in the project root:

```toml
[mcp_servers.phem]
command = "vendor/bin/phemc"
args = ["mcp"]
```

Codex reads a project's config file only when you trust the project. Start `codex` in the project root.

### Another Agent

Any agent that supports stdio MCP servers takes a command and its arguments. Use absolute paths when you don't know the server's working directory:

- **Command**: `/path/to/app/vendor/bin/phemc`
- **Arguments**: `mcp`, `--project`, `/path/to/app`, and `--src <dir>` to use one source directory only

### PHP in a Container

If PHP only runs in a container, start the server there. Pass `-T` so Docker connects stdin and stdout without a terminal:

```json
{
    "mcpServers": {
        "phem": {
            "command": "docker",
            "args": ["compose", "exec", "-T", "php", "vendor/bin/phemc", "mcp"]
        }
    }
}
```

Replace `php` with your app's service name. `phem_check` reports paths relative to the project root, so they match inside and outside the container.

## Check the Server

From the project root, send an `initialize` message and a tool call:

```sh
printf '%s\n' \
  '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18"}}' \
  '{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"phem_search","arguments":{"query":"confirmation dialog","limit":3}}}' \
  | vendor/bin/phemc mcp
```

The server answers one response per line. Here the first search result is an example from the [Base UI components](ui.md):

```text
{"id":1,"jsonrpc":"2.0","result":{"capabilities":{"tools":{"listChanged":false}},"instructions":"Phem: `.phem` files are PHP with markup literals, …","protocolVersion":"2025-06-18","serverInfo":{"name":"phem","title":"Phem","version":"0.6.0"}}}
{"id":2,"jsonrpc":"2.0","result":{"content":[{"text":"# Search: confirmation dialog\n\n…1. `Phem\\Ui\\Examples\\DialogCloseConfirmationDemo` (example) …","type":"text"}],"isError":false}}
```

## Troubleshoot

- **A tool returns `source directory `src` does not exist`**: the server isn't running in the project root, or your `composer.json` has no `autoload.psr-4` directory. Pass `--project <dir>`, or `--src <dir>`.
- **The agent shows no tools**: the agent can't start the command. Run the configured command in a terminal from the same directory. Check that `vendor/bin/phemc` exists (`composer install`) and that `php` is on the agent's `PATH`.
- **A package's components are missing**: the server reads what Composer installed. Run `composer install` and call the tool again; no restart needed.
- **The docs are for an old version**: the docs are built into the binary. Run `composer update phem/phem`, then restart the server.

> [!WARNING]
> The server runs the project's `vendor/bin/phemc`. Only add it to projects you trust.

## Tool Reference

| Tool | Arguments | Same as |
|---|---|---|
| `phem_search` | `query`, optional `limit` (1 to 100, default 20) | `phemc search <query>` |
| `phem_doc` | optional `key` | `phemc docs <key>`, or `phemc docs --toc` with no key |
| `phem_components` | optional `package` | `phemc components` |
| `phem_component` | `name`, optional `package` | `phemc components <name>` |
| `phem_examples` | optional `name` and `package` | `phemc examples [<name>]` |
| `phem_check` | `path`, `code`, or both | `phemc check <file>`, or `phemc check - --stdin-path <path>` with the code |

`phem_check` compiles the project in memory, with `code` in place of the file at `path`, and returns the diagnostics of that file only, one per line (`- 6:35 error E011: ...`, lines and columns from 1). `path` must be relative to the project, with no `..`.

Protocol details:

- **Transport**: one JSON-RPC 2.0 message per line; logs go to stderr. Supported protocol versions are `2025-06-18`, `2025-03-26` and `2024-11-05`. With `2025-03-26`, a batch (a JSON array of messages) gets an array of responses.
- **Errors**: a missing key (with the closest keys), a wrong argument, or a project `phemc` can't read is a tool error (`isError`), so the agent can read it and retry. An unknown tool or method is a protocol error. A line that isn't valid JSON or UTF-8 gets a parse error, and the server keeps running after any failed call.
