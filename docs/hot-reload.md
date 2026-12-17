# Hot Reload

Save a `.phem` file, and the open page updates in your browser with its state intact: an open panel stays open, the text you typed stays in its field, and a counter keeps its count. Phem keeps the signed state of every component in the page, so after a build it can render the page again with that state and the new code, then morph the result in.

Hot reload only runs in debug mode, with `phemc watch`. There's nothing to set up: `symfony serve` runs the watcher through the recipe's `.symfony.local.yaml`.

## Save and See the Change

Start the dev server:

```sh
symfony serve
```

The watcher prints the address of its hot reload stream:

```text
[phemc] phemc: compiled 3 file(s), 3 template(s), 1 page(s); 7 file(s) changed, 0 warning(s) in 7 ms
[phemc] phemc: hot reload at http://127.0.0.1:53817/5f0c9a3e2b7d41c8a6e0f1b2c3d4e5e1
[phemc] phemc: watching 1 source dir(s), 1 code dir(s) and 1 asset dir(s) for changes
```

Open a page with the `Counter` from the [Quickstart](quickstart.md) and click it a few times, so it says "Clicked 3 times". Then add a line to its markup:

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

Save, and the watcher rebuilds and tells the browser:

```text
[phemc] phemc: change detected, rebuilding
[phemc] phemc: compiled 3 file(s), 3 template(s), 1 page(s); 2 file(s) changed, 0 warning(s) in 6 ms
[phemc] phemc: hot reload sent to 1 tab group(s)
```

The hint appears under the button, and the button still says "Clicked 3 times". The page didn't load again: the browser sent the page's state to the server, the server rendered the page with the new code, and the page morphed. Fields keep what you typed, even text that no event has sent yet, and the scroll position and focus stay where they were.

## What Each Change Does

The watcher sends a message after each build, and after a change of a file that isn't a `.phem` file. Each open page reacts to the kind of change:

| You change | What the page does |
|---|---|
| A component or a page (markup or PHP), also a persistent layout | Renders again with its state, and morphs |
| A PHP class in the source dir, or a Twig template in `templates/` | Renders again with its state, and morphs |
| The `Document` around `<Root>` | Renders again, and morphs the body around the root element. The root element stays as it is, and so does what scripts added to the page, such as an open modal route or the web debug toolbar |
| A stylesheet in `assets/` (or the Tailwind output in `var/tailwind/`) | Loads the new stylesheet, then removes the old one, so the page never shows without styles |
| A JavaScript file (an entry of the import map, a module script) | Loads again: a module can't run twice |
| A `#[State]` property whose type changed, or an enum case that's gone | Loads again, as after a deploy. The console says which state didn't fit |
| A `#[State]` property you removed or added | Renders again: the old value is dropped, and the new property starts with its default |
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

`phemc watch` serves a small [Server-Sent Events](https://developer.mozilla.org/en-US/docs/Web/API/Server-sent_events) stream on `127.0.0.1`, at a random port and a secret path, and writes its address to `hot.json` in the build dir (`var/phem/` by default). In debug mode, PHP reads that file and adds a `data-phem-hot-value` attribute to the root element of each page. The phem controller then loads a small module that opens the stream.

After a message, each root sends a refresh with a `hot` flag. The server renders the whole page, including the document around `<Root>`, with the state that the browser sent. The answer has the same streams as any event, plus the HTML of the document when it changed, and the document that the browser had. The server keeps the last documents in the cache dir for that: the browser compares the two, so it only removes what the old document had, and keeps what scripts added. OPcache checks for new files after each message of the watcher and on each hot render, so the first request after a build already runs the new code.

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
