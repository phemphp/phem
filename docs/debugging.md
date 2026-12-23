# Debug a Phem App

Use the Symfony profiler to see which handler ran, which components rendered and how long each step took. If a request failed, [start with its HTTP status](failed-events.md).

## Inspect Requests in the Symfony Profiler

Install the profiler in your development environment.

```sh
composer require --dev symfony/web-profiler-bundle symfony/stopwatch
```

In debug mode, reproduce the problem and open the Phem panel. For an event, follow the link in the browser console.

| What to check | Where to look |
|---|---|
| Did the expected handler run? | **Request** shows the page, handler, source and outcome. |
| Which component took the most time? | **Component tree** lists render times, state and context for each component. |
| Why did a component render again? | **Event passes** shows what rendered before and after the handler, which contexts changed and what the browser updated. |
| How much state did the event carry? | **State** shows the size and whether Phem used the cache. |
| What did the handler receive and send? | **Inputs and outputs** lists bound values, browser events and development warnings. |
| Did Doctrine save the change? | **Transaction** shows the duration and whether it committed or rolled back. |
| Which updates reached Mercure? | **Real-time updates** lists [streams and topics](real-time.md) and components that needed a fresh render. |

In the Performance panel, look under `phem` to compare the time spent rendering, running the handler and processing the transaction.

## Set Breakpoints With Xdebug

To step through a handler in a `.phem` file, install Xdebug 3.5 or later and the Phem extension for VS Code or plugin for PhpStorm.

Turn on Xdebug's path mapping in the `php.ini` of your development environment:

```ini
xdebug.mode=debug
xdebug.path_mapping=1
```

Set `PHEM_XDEBUG=1` wherever you run `phemc build`, like your shell profile or the `environment` of your dev container. It tells the build to write the Xdebug map:

```bash
export PHEM_XDEBUG=1
```

Phem writes no map by default. If you unset `PHEM_XDEBUG` or set it to `0`, `false`, `off` or `no`, the next build removes the previous map and prints a note. Other files in `.xdebug/` stay untouched.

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
