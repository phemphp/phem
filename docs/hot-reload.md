# Hot Reload

Edit a `.phem` file and save it. The browser shows the change while keeping the current count, open panels and text you've typed.

Hot reload requires debug mode and `phemc watch`. In the [starter app](quickstart.md), `composer dev` and `symfony serve` both start the watcher. In another app, `symfony serve` starts it when [`.symfony.local.yaml` has the `phemc` worker](installation.md#start-the-watcher-with-the-server).

## Save and See the Change

Start your app from the project root.

```sh
composer dev
```

Look for the hot reload address in the terminal.

```text
[phemc] phemc: compiled 3 file(s), 3 template(s), 1 page(s); 7 file(s) changed, 0 warning(s) in 7 ms
[phemc] phemc: hot reload at http://127.0.0.1:53817/5f0c9a3e2b7d41c8a6e0f1b2c3d4e5e1
[phemc] phemc: watching 1 source dir(s), 1 code dir(s) and 1 asset dir(s) for changes
```

Open the home page you built in the [quickstart](quickstart.md) and click one counter three times. In `Counter.phem`, add a hint below the button.

```php title="src/Ui/Counter.phem"
public function render(): Node
{
    return (
        <div>
            <button type="button" onClick={{ increment }}>
                Clicked {{ count }} times
            </button>
            <p className="hint">Click as often as you like.</p>
        </div>
    );
}
```

Save the file. The hint appears under both buttons, and the counter you clicked still reads **Clicked 3 times**.

The browser sends the current state to the server. Phem renders the page with your new code and updates it in place. Focus, scroll position and unsent field values stay where you left them.

## What Each Change Does

The watcher tells each open page which files changed. The browser then decides what to update.

| You change | What the page does |
|---|---|
| A page, component or persistent layout | Updates the HTML in place and keeps the current state |
| A PHP class under the source directory or a Twig template in `templates/` | Renders again with the current state |
| The `Document` around `<Root>` | Updates the surrounding body and preserves `<Root>` and elements added by scripts, such as a modal or the debug toolbar |
| A stylesheet in `assets/` or Tailwind output in `var/tailwind/` | Loads the new stylesheet before removing the old one |
| A JavaScript module or import map entry | Reloads the page so the module can run again |
| A changed `#[State]` type or a removed enum case | Reloads and logs which value could no longer be restored |
| An added or removed `#[State]` property | Uses the default for a new property and discards a removed property's value |
| The items of a [feed](feeds.md) | Render again, 100 items at most. Older items keep their markup until you load the page |

A build that fails changes nothing. The browser console says how many errors the build had, and the watcher prints them. Fix the file, save, and the page updates.

A render error after your change (a 500) doesn't show the page's error message either. The page stays as it was, and the console logs the status with the link to the [profiler](debugging.md). Your next save tries again.

When the state of a page doesn't fit the new code, the page loads again, and the console says why:

```text
[phem] hot reload: the page loads again: The state of <App\Ui\Signup> that the browser sent does not fit the class: …
```

A page with unsaved changes behind a `data-phem-guard` shows its error message instead, so you can copy your text first.

## Many Tabs

One tab of the site holds the connection to the watcher and passes each message to the other tabs. A tab you open later asks that tab for the last message, so it doesn't miss a save that happened while it loaded. When the tab with the connection closes, or gives up after the watcher stopped, another tab takes over. A hidden tab doesn't render at once: it renders one time when you come back to it, for all the saves since then.

The pages in Turbo's cache and the prefetched pages are dropped after each change, so the Back button and a prefetched link show the new code too.

## When the Watcher Stops

The page tries to connect again for a minute after the watcher stops, so restarting `symfony serve` or the watcher is fine: the open pages connect again and render with the newest build. After that minute, the page stops trying and logs one line. Load the page to connect again.

The watcher keeps its port and the token of its address between runs. If the port is taken, it picks another one, and the open pages can't find it: load them once.

A page rendered while no watcher runs has no hot reload. Start the watcher and load the page.

## FrankenPHP Worker Mode

The workers of FrankenPHP keep your PHP classes in memory. Pass the server command to `--exec`: the watcher restarts it after each build, and after a change of a PHP class or a Twig template, before it tells the browser. Until a first build passes, the command doesn't start, not even for a PHP change.

```sh
phemc watch src --exec "frankenphp run --config Caddyfile"
```

## Docker

The browser connects to the watcher, so the stream's port must be open to your machine. Give the watcher a fixed port on all interfaces, and the URL that the browser uses:

```sh
phemc watch src --hot 0.0.0.0:35729 --hot-url http://localhost:35729
```

```yaml title="compose.yaml"
services:
    php:
        ports:
            - "35729:35729"
```

Run the watcher in the same container as PHP. Before it adds hot reload to a page, PHP checks that the watcher answers on its address, so a page never tries to reach a watcher that isn't there.

## HTTPS Pages

Browsers treat `http://127.0.0.1` as a secure origin, so a page served over HTTPS (the default of `symfony serve`) can connect to the watcher. If your browser refuses (the console shows a mixed content error), serve the app over HTTP with `symfony serve --no-tls`.

## Turn It Off

Start the watcher with `--no-hot`, or turn it off in the config:

```yaml title="config/packages/phem.yaml"
phem:
    hot_reload: false
```

Without the kernel's debug mode, hot reload is always off, whatever the option says. `phemc build` never starts a stream.

## What It Doesn't Cover

- **Config and routes**: a change in `config/` or a new route rebuilds the container on the next request. Load the page to see it. A page whose route is gone loads again when it renders.
- **Twig pages of Symfony controllers**: a page with no Phem root has no state to keep, and no hot reload.

## How It Works

`phemc watch` opens a [Server-Sent Events](https://developer.mozilla.org/en-US/docs/Web/API/Server-sent_events) stream on `127.0.0.1` with a random port and a secret path. It writes the address to `hot.json` in the build directory (usually `var/phem/`).

In debug mode, PHP reads that address and puts it in `data-phem-hot-value` on the root element. The Phem controller connects to the stream. When a message arrives, each root sends a refresh request with the `hot` flag and its current state.

The server renders the whole page. If the document changed, it returns the new HTML and the previous version from the cache alongside the usual streams. The browser compares them so it can remove obsolete elements and keep anything scripts added.

OPcache checks for changes after each watcher message and on each hot render, so the first request after a build uses the new code.

## Reference

`phemc watch` options for hot reload:

| Option | Default | Effect |
|---|---|---|
| `--hot <addr>` | `127.0.0.1:0` | The address of the stream. Port `0` takes the port of the last run when it's free, else a random one |
| `--hot-url <url>` | from `--hot` | The origin the browser connects to. `0.0.0.0` gives `localhost` |
| `--no-hot` | | No stream and no `hot.json`. It can't go with the other options of this table |
| `--assets <dir>` | `assets` and `var/tailwind`, when they exist | A dir whose changes reload the stylesheets (repeatable) |
| `--code <dir>` | `templates`, when it exists | A dir whose `.php` and `.twig` changes render the pages again, besides the source dirs (repeatable) |

The config option:

| Option | Default | Effect |
|---|---|---|
| `hot_reload` | `true` | Adds hot reload to the pages when the kernel's debug mode is on and `phemc watch` runs |
