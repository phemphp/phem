# Debug a Phem App

When a page or an event doesn't do what you expect, the Symfony profiler, Xdebug and the compiled output show you what Phem did. For an event that fails, start with [Troubleshoot failed events and limits](failed-events.md).

## Inspect Requests in the Symfony Profiler

In debug mode, Phem adds a panel to the Symfony profiler. Install the profiler in development:

```sh
composer require --dev symfony/web-profiler-bundle symfony/stopwatch
```

The Phem panel shows each page request and each event:

- **Request**: the page, the handler and its source, and the outcome (rendered, redirect, reload or rate limit)
- **Component tree**: each component's state, its own render time, and the contexts it provides and reads
- **Event passes**: which components rendered before and after the handler, which rendered only because a context above them changed, and which changed and got morphed
- **State**: the size of the signed state, and whether it came from the state cache
- **Inputs and outputs**: the bound values, the browser events the handler dispatched, and the dev-mode warnings
- **Transaction**: the handler's Doctrine transaction, whether it committed or rolled back, and its time
- **Real-time updates**: the Turbo Streams the request pushed to Mercure with their topics, and the stale components an event rendered again (see [Real-time updates](real-time.md))

The Performance panel shows the render passes, the handler and the transaction in the `phem` category. With the profiler on, the browser console logs each event with a link to its Phem panel.

## Set Breakpoints With Xdebug

You can set a breakpoint in the PHP code of a `.phem` file, like an event handler, and step through it. You need Xdebug 3.5 or later, and the Phem extension for VS Code or the Phem plugin for PhpStorm.

Turn on Xdebug's path mapping in the `php.ini` of your development environment:

```ini
xdebug.mode=debug
xdebug.path_mapping=1
```

Set `PHEM_XDEBUG=1` wherever you run `phemc build`, like your shell profile or the `environment` of your dev container. It tells the build to write the Xdebug map:

```bash
export PHEM_XDEBUG=1
```

The map is off by default, so a project that doesn't use Xdebug gets no `.xdebug/` directory. When the variable is missing or set to `0`, `false`, `off` or `no`, the build removes the map that an earlier build wrote, prints a note about it, and leaves any other file in `.xdebug/` alone.

Now set a breakpoint in a `.phem` file:

```php
#[Component]
final class Counter
{
    #[State] public int $count = 0;

    public function increment(): void
    {
        $this->count++; // a breakpoint here stops when the browser sends the increment event
    }
}
```

Xdebug runs the compiled PHP in `var/phem/php/`, which keeps the `.phem` file's line numbers, and your editor shows `src/Ui/Counter.phem` at the same line. It works because, with `PHEM_XDEBUG=1`, `phemc build` writes a map from each compiled file to its `.phem` file in `.xdebug/phem.map`, in the project root, along with a `.gitignore` so Git ignores it.

Set up your editor:

- **VS Code**: install the [PHP Debug](https://marketplace.visualstudio.com/items?itemName=xdebug.php-debug) extension and add a `Listen for Xdebug` configuration (`"type": "php"`, `"request": "launch"`, `"port": 9003`) to `.vscode/launch.json`. When PHP runs in a container, add `pathMappings` for the project directory (`{ "/app": "${workspaceFolder}" }`).
- **PhpStorm**: use the usual Xdebug setup (**Settings > PHP > Debug** and **Settings > PHP > Servers**). The Phem plugin reads `.xdebug/phem.map` itself, so it works even without `xdebug.path_mapping`.

Breakpoints in markup don't stop: the markup compiles to a Twig template, not to PHP.

## Open the Compiled Output

To see what the compiler wrote for a `.phem` file, open its compiled files from your editor. Run `phemc build` (or `phemc watch`) first: the editor reads the build directory, `var/phem/`, so changes you haven't built yet don't show.

- **Open Compiled Template** opens the Twig template of the markup at the cursor.
- **Open Compiled PHP** opens the compiled PHP at the cursor's line.

For example, with the cursor in the markup of `CounterPage::render()`:

```php
// src/Ui/Counter/CounterPage.phem
public function render(): Node
{
    return (
        <Document title="Counter">
            <output id="count">{{ count }}</output>   {# the cursor is here #}
        </Document>
    );
}
```

**Open Compiled Template** opens `var/phem/templates/Ui/Counter/CounterPage.1.twig`. Each markup in a file gets its own numbered template, in order. When the cursor isn't in markup, the editor lists the file's templates for you to pick. **Open Compiled PHP** opens `var/phem/php/Ui/Counter/CounterPage.php`.

In VS Code, run **Phem: Open Compiled Template** and **Phem: Open Compiled PHP** from the command palette or the editor's context menu. In PhpStorm, they're in the editor's **Go To** menu and in the **Navigate** menu. If you build to another directory (`phemc build --out` and `phem.build_dir`), set it in the editor too: `phem.phemc.buildDir` in VS Code, or **Build directory** in PhpStorm's Phem settings.

## Render a Page From the Console

`bin/console phem:render [path]` prints the HTML of the page at `path` (`/` by default) without a server. It exits with code 1 when the response isn't successful, and it doesn't catch errors, so you see them with their `.phem` location.

`bin/console debug:router` lists the routes of your pages and their events (`phem_event.*`).
