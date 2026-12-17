# Troubleshoot Failed Events and Limits

Find the symptom you see below: each section explains the likely cause and how to fix it. For the page the browser shows when a whole request fails with a 404 or a 500, see [Error pages](error-pages.md).

## An Event Fails and the Page Doesn't Change

When the server answers an event with an error status, like a `500` or a `403`, the browser keeps the page as it was and shows a message at the bottom: "Something went wrong. Please try again." Clicking the message closes it.

To find out why the handler failed, check the server log. The browser console also logs each failure as `[phem] event failed`, with the status and the response body.

### Change the Default Error Message

Set `data-phem-error-message-value` on the `<Root>` element of your document:

```html
<Root data-phem-error-message-value={{ 'The change was not saved.' }}>
```

The message is a `div` with the `phem-error` class and `role="alert"`, so you can style it.

### Show Your Own Error Message

Before it shows the message, the browser dispatches a `phem:error` event on the handler's component. Call `event.preventDefault()` to replace the default message with your own. The event bubbles, so one listener on the document handles every component:

```js
document.addEventListener('phem:error', (event) => {
    if (event.detail.status === 403) {
        event.preventDefault()
        alert('You can’t change this item.')
    }
})
```

The detail has the `handler`, the `status` (`null` after a network error), and the `ids` of the request's DOM events (see [Track an event from JavaScript](client-side.md#track-an-event-from-javascript)).

The built-in [toasts](controllers.md#show-toast-messages) listen to `phem:error` too, and show the error as a toast instead of the default message.

## An Event Fails on an Unstable Network

A network error, a `502` or a `503` can be temporary, so the browser retries the event before it reports a failure. It tries up to 3 more times, waiting 500 ms, 1 s, then 2 s, or longer if the response has a `Retry-After` header. A `Retry-After` of more than 30 seconds, like a maintenance page, fails the event right away instead. While the browser is offline, it waits for the connection to come back, and that wait doesn't count as a try. When the last try fails, you get `phem:error`.

Events run one at a time, so a server that never answers would hold up every event after it. The browser stops waiting after 30 seconds and the event fails with `phem:error`. It doesn't retry it, because the server may still be running the handler. If a handler needs longer, raise the limit on `<Root>`, or set it to `0` to wait as long as it takes:

```html
<Root data-phem-timeout-value={{ 120000 }}>
```

An event that sends files has no time limit, since a large upload on a slow connection can take minutes. For a [`#[Streamed]` handler](events.md#stream-a-handlers-output), the limit is the longest wait for the next chunk, so a long stream doesn't time out as long as it keeps sending.

To change the number of retries or the first wait, set these values on `<Root>`:

```html
<Root data-phem-retries-value={{ 5 }} data-phem-retry-delay-value={{ 1000 }}>
```

With these values, the browser tries 5 more times and waits 1 s, 2 s, 4 s, 8 s, then 16 s.

### A Handler Runs Two Times

If the connection drops while the response is on its way back, the handler has already run, but the browser can't tell that apart from a request that never arrived. It retries, and the handler runs a second time.

Make handlers safe to run again: check whether the change is already done before you make it. If you can't, turn the retries off for the page:

```html
<Root data-phem-retries-value={{ 0 }}>
```

### Keep the Events of an Offline Page After a Reload

Events that wait for the connection live in the page, so a reload or a closed tab loses them. To keep them, turn on the offline queue:

```html
<Root data-phem-offline-queue-value="true">{{ children }}</Root>
```

The browser now stores the waiting events, with their bound values and files, in IndexedDB. The next time the user opens the same URL, the browser sends the stored events before anything else and renders the page from the answer.

For example, a user adds two notes on a train with no connection, then closes the tab:

```php
#[Page('/notes')]
final class NotesPage
{
    #[State] public string $draft = '';
    #[State] public array $notes = [];

    public function add(): void
    {
        $this->notes[] = $this->draft;
        $this->draft = '';
    }

    public function render(): Node
    {
        return (
            <Document title="Notes">
                <input aria-label="Note" phem:bind={{ draft }} />
                <button type="button" onClick={{ add }}>Add</button>
                <ul>
                    {% for note in notes %}
                        <li>{{ note }}</li>
                    {% endfor %}
                </ul>
            </Document>
        );
    }
}
```

The next day they open `/notes` again. The page loads with no notes, the browser sends the two `add` events, each with its own `draft`, and both notes appear.

The browser dispatches two events on `<Root>` while it replays:

| Event | When | `detail` |
| --- | --- | --- |
| `phem:replay` | Before it sends the stored events | `events`: how many |
| `phem:replay-failed` | The server refused one of them. The ones after it aren't sent, and the page doesn't reload | `events`: how many weren't saved; `status`: `409` |

```js
document.addEventListener('phem:replay-failed', (event) => {
    alert(`${event.detail.events} changes made offline were not saved.`)
})
```

Keep these limits in mind:

- **Stored events expire.** They're dropped after one hour. Change it with `data-phem-offline-queue-max-age-value` (in seconds, `0` for no limit), and keep it in line with `phem.state_max_age`, because the server refuses an older state with a `409` anyway. A deploy that changes the page's component tree also gives a `409`.
- **Only user events are stored.** Suspense loads, polls, `onVisible` events and refreshes aren't, because the next load runs them again.
- **There's no offline page by default.** Reloading with no connection shows the browser's own error page. Turn on [`phem.pwa`](pwa.md#show-a-page-when-the-network-fails) to show an offline page instead.
- **Passwords are never stored.** While a waiting event carries a password field's value, the page's events stay in memory only.
- **A modal keeps its own events.** Events made in a page opened with [`phem:modal`](pages.md#open-a-page-in-a-modal) are sent only when that page opens in a modal again, because a page can render a different tree in a modal. The full page at the same URL leaves them alone.
- **The data stays on the device.** Bound values and files sit in the browser until the server gets them. Don't turn the queue on for pages with data a shared computer shouldn't keep.
- **Handlers can run twice,** as with a [retry](#a-handler-runs-two-times).

## The Page Reloads After an Event

When the server can't use the state the browser sent, it answers `409` and the browser reloads the page. That reload is the fix, so there's no `phem:error`. The usual causes:

- **You deployed or changed `phem.secret`**, so the state's signature isn't valid any more.
- **The state is too old.** It's older than `phem.state_max_age` (one hour by default).
- **The session changed** since the page loaded, for example after a login or logout (`phem.state_bind_session`, on by default).
- **The state belongs to another URL** of the same page, like `/items/3` instead of `/items/4`.
- **An entity of the route was deleted**, so the reload shows the 404 page.
- **The page's component tree changed**, for example after a deploy.
- **A component's properties changed** in a deploy, and the old state doesn't fit them any more, for example a value whose enum case you removed. Phem logs a warning with the cause. If every event of a page reloads it, check that log: a state that your own code can't restore (a `#[State]` object the serializer can't rebuild) gives the same reload.
- **The handler isn't on the page any more**, for example a row that another user removed, or a feed item that's gone.

A reload loses anything the user typed and didn't save. If users leave pages open for a long time, raise `phem.state_max_age`, or set it to `0` for no limit:

```yaml
# config/packages/phem.yaml
phem:
    state_max_age: 604800
```

### A Real-Time Refresh Shows an Error, Not a Reload

A refresh comes from a push, not from the user, so Phem protects unsaved work. If the refresh finds that the user can't see the page any more (a `401`, `403`, `404` or `410`) and a `data-phem-guard` form has unsaved changes, the browser dispatches `phem:error` with status `409` instead of reloading. The user can copy their changes first. See [Real-time updates](real-time.md).

## An Event Fails With a 413

The event body is larger than `phem.max_event_size` (1 MB by default, `0` for no limit). The body includes the page's state, so a large state is the usual cause. The browser gzips bodies, but the server checks the size after decompressing.

### The State of the Page Is Too Large

Every event must be able to carry the full state, in case the [state cache](#an-event-makes-two-requests) has lost it. When the state can't fit, Phem throws a `LogicException` in debug mode and logs an error in production. The message names the page, the state's size, and its largest entry.

Keep less in `#[State]`: store an id and load the rows in `render()`. If the state really must be large, raise the limit:

```yaml
# config/packages/phem.yaml
phem:
    max_event_size: 2097152 # 2 MB
```

### The Files of an Event Are Too Large

Uploaded files have their own limit, `phem.max_upload_size` (8 MB by default), and PHP's `post_max_size` and `upload_max_filesize` apply too. See [Limit the upload size](forms.md#limit-the-upload-size).

## An Event Makes Two Requests

You see a `409` in the network tab, then the same event again. That's a state cache miss, and it's expected.

For a state of 4 KB or more (`phem.state_cache_min_size`), the server keeps the state in the `cache.phem.state` pool, and events send only its signature. If the pool has dropped the state, the server answers `409` before the handler runs, and the browser resends the event with the full state. The handler still runs once.

The pool loses states when it evicts entries, when the server restarts, or when the event reaches another server. Use a pool like Redis or APCu, and with more than one server, one that they all share:

```yaml
# config/packages/cache.yaml
framework:
    cache:
        pools:
            cache.phem.state:
                adapter: cache.adapter.redis
                default_lifetime: 1800
```

To send the full state with every event instead, set `phem.state_cache: false`. Events with files always send the full state.

## An Event Is Dropped With a 429

A `#[RateLimit]` on the page or the handler dropped the event: the handler didn't run. The browser doesn't retry. It dispatches `phem:rate-limited` with `retryAfter` (in seconds) in the detail, instead of `phem:error`. See [Rate limits](security.md#rate-limit-events).

## An Event Fails With a 400, 403, 405 or 415

Phem's browser client doesn't send these. Look for a proxy, a script or a test that sends events with a different body or headers:

| Status | Cause |
| --- | --- |
| `400` | The body isn't valid: not JSON, nested deeper than 8 levels, no handler, broken gzip, or files with no state. Also more than 100 stale components, 100 boundaries in one load or 100 feed items, or a feed item longer than 1024 bytes. Also a `#[MapDetail]` detail that isn't valid (see [Map the Detail to an Object](events.md#map-the-detail-to-an-object)) |
| `403` | The event comes from another origin |
| `405` | A `POST` to the page has no `X-Phem-Event` header, and the page's route doesn't accept `POST` |
| `415` | The `Content-Type` isn't JSON or `multipart/form-data`, or the `Content-Encoding` isn't `gzip`. A body with files can't use `gzip` |

## Events Feel Slow

Each event is a round trip: about 1 ms on the server, plus the network. For interactions that must respond instantly, like a menu that opens or a character counter, use a Stimulus controller (see [Client-side behavior](client-side.md)).

### A Click in a Long List Is Slow

An event renders every component on the path to its handler again, so a click on one row renders the whole list. The browser keeps the rows that didn't change, but the server still goes through all of them: on 5000 rows, a click takes about 46 ms. Paginate long lists.

### A Deep Component Tree Is Slow

Render time grows faster than the depth of the tree: 200 nested components take about 5 ms, 800 take about 45 ms. Real pages rarely go past 50 levels, where the cost is under 1 ms.

## Limits Reference

Set the `phem.*` options in `config/packages/phem.yaml`, and the `data-phem-*` values on the `<Root>` element:

| Limit | Default | Change it with |
| --- | --- | --- |
| Event body size, with the state | 1 MB (`1048576` bytes) | `phem.max_event_size` (`0` for no limit) |
| Files of one event, together | 8 MB (`8388608` bytes) | `phem.max_upload_size` (`0` for no limit) |
| Smallest state kept in the state cache | 4 KB (`4096` bytes) | `phem.state_cache_min_size` |
| State cache | On, in the `cache.phem.state` pool | `phem.state_cache` |
| Age of a state | `3600` seconds (one hour) | `phem.state_max_age` (`0` for no limit) |
| Smallest event body that the browser compresses | 1 KB | Not configurable |
| Retries after a network error, `502` or `503` | 3 | `data-phem-retries-value` |
| First wait before a retry, doubled each time | 500 ms | `data-phem-retry-delay-value` |
| Longest `Retry-After` the browser waits for | 30 seconds | Not configurable |
| Wait for the server's answer, for an event without files | 30 seconds (`30000` ms) | `data-phem-timeout-value` (`0` for no limit) |
| Keep waiting events after a reload | Off | `data-phem-offline-queue-value` |
| Age of a stored offline event | `3600` seconds (one hour) | `data-phem-offline-queue-max-age-value` (`0` for no limit) |
| Default error message | "Something went wrong. Please try again." | `data-phem-error-message-value` |
