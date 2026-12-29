# Troubleshoot Failed Events and Limits

Start with the failed request in your browser's Network tab. Check its status code and whether the browser retried the event or reloaded the page.

## An Event Fails and the Page Doesn't Change

If an event returns an error such as `500` or `403`, the page stays as it was. A message appears at the bottom of the page. Click **Something went wrong. Please try again.** to dismiss it.

Look for `[phem] event failed` in the browser console to see the status and response body. Check the server log for the exception. If the initial page request failed, see [error pages](error-pages.md).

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

The browser retries network errors, `502` and `503` responses up to three times. It waits 500 ms, then 1 second, then 2 seconds. A longer `Retry-After` takes precedence. If the header asks for more than 30 seconds, the event fails immediately.

Time spent offline doesn't count as a retry. The browser waits for the connection to return. If the final attempt fails, it dispatches `phem:error`.

A request that times out is different. After 30 seconds, the browser stops waiting and reports `phem:error` so the next event can run. It doesn't retry because the handler may still be running. To allow two minutes, set the timeout on `<Root>` in milliseconds. Use `0` to disable the timeout.

```html
<Root data-phem-timeout-value={{ 120000 }}>
```

An [`#[Async]` handler](events.md#keep-the-page-usable-during-a-slow-handler) has its own timeout, 120 seconds by default. The browser retries its request only when it fails within five seconds. After that, the slow handler was probably running. When it streams, the timeout applies between chunks too.

File uploads have no event timeout. For [streamed handlers](events.md#stream-a-handlers-output), the timeout applies between chunks. The stream can run longer as long as it keeps sending data.

To change the number of retries or the first wait, set these values on `<Root>`:

```html
<Root data-phem-retries-value={{ 5 }} data-phem-retry-delay-value={{ 1000 }}>
```

With these values, the browser tries 5 more times and waits 1 s, 2 s, 4 s, 8 s, then 16 s.

### A Handler Runs Two Times

If the connection drops after the handler saves a change, the browser never sees the response. A retry can then apply the same change twice.

Check whether the change has already been saved before applying it again. If you can't make the handler safe to repeat, turn off retries for the page.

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

When Phem can't restore the page state, it returns `409`. The browser reloads to get fresh state without dispatching `phem:error`. Check for these causes.

- **The signing key changed.** Check that every server uses the same `phem.secret` after a deploy.
- **The state is too old.** It's older than `phem.state_max_age` (one hour by default).
- **The session changed** since the page loaded, for example after a login or logout (`phem.state_bind_session`, on by default).
- **The state belongs to another URL** of the same page, like `/items/3` instead of `/items/4`.
- **An entity of the route was deleted**, so the reload shows the 404 page.
- **The page's component tree changed**, for example after a deploy.
- **The component can no longer read its state.** You may have removed an enum case or changed a property type. If the page reloads on every event, check the server log for a warning about a value the Serializer can't restore.
- **The handler isn't on the page any more**, for example a row that another user removed, or a feed item that's gone.

Reloading discards unsaved edits. If the state is expiring while users work, increase `phem.state_max_age`. The example allows seven days. A value of `0` disables expiry.

```yaml
# config/packages/phem.yaml
phem:
    state_max_age: 604800
```

### A Real-Time Refresh Shows an Error, Not a Reload

A refresh comes from a push, not from the user, so Phem protects unsaved work. If the refresh finds that the user can't see the page any more (a `401`, `403`, `404` or `410`) and a `data-phem-guard` form has unsaved changes, the browser dispatches `phem:error` with status `409` instead of reloading. The user can copy their changes first. See [Real-time updates](real-time.md).

## An Event Fails With a 413

The event body is larger than `phem.max_event_size` (1 MB by default, `0` for no limit). The body includes the page's state, so a large state is the usual cause. The browser gzips bodies, but the server checks the size after decompressing.

The fields of a form count too. PHP's `max_input_vars` doesn't apply to an event, so a form can send more than 1,000 fields as long as they fit in this size.

### The State of the Page Is Too Large

Every event must be able to carry the full state, in case the [state cache](#an-event-makes-two-requests) has lost it. When the state can't fit, Phem throws a `LogicException` in debug mode and logs an error in production. The message names the page, the state's size, and its largest entry.

Start with the largest entry. Keep an ID in `#[State]` and load the records you need in `mount()` or a handler. For long lists, consider a [feed](feeds.md). If the state still needs more room, increase the limit.

```yaml
# config/packages/phem.yaml
phem:
    max_event_size: 2097152 # 2 MB
```

### The Files of an Event Are Too Large

Uploaded files have their own limit, `phem.max_upload_size` (8 MB by default), and PHP's `post_max_size` and `upload_max_filesize` apply too. See [Limit the upload size](forms.md#limit-the-upload-size).

## An Event Makes Two Requests

A `409` followed by a successful retry usually means the server couldn't find the cached state. The handler still runs only once.

By default, Phem caches state of 4,096 bytes or more (`phem.state_cache_min_size`) in `cache.phem.state`. The browser can then send just the signature. If the entry is missing, Phem returns `409` before calling the handler, and the browser retries with the full state.

Entries can disappear after eviction or a restart. If requests can reach different servers, use a shared cache such as Redis.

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

Check the request headers, payload and server log. A proxy, a custom client or a test can change the request. For a `403`, also check the [page and handler permissions](security.md).

| Status | Cause |
| --- | --- |
| `400` | The body isn't valid: not JSON, nested deeper than 8 levels, no handler, broken gzip, or files with no state. Also more than 100 stale components, 100 boundaries in one load or 100 feed items, or a feed item longer than 1024 bytes. Also a `#[MapDetail]` detail that isn't valid (see [Map the Detail to an Object](events.md#map-the-detail-to-an-object)) |
| `403` | The event comes from another origin or the user lacks permission |
| `405` | A `POST` to the page has no `X-Phem-Event` header, and the page's route doesn't accept `POST`. A form gets a redirect to the page instead (see [Submit a Form Before the JavaScript Loads](forms.md#submit-a-form-before-the-javascript-loads)) |
| `415` | The `Content-Type` isn't JSON or `multipart/form-data`, or the `Content-Encoding` isn't `gzip`. A body with files can't use `gzip` |

## Events Feel Slow

A server event includes network and rendering time. Use the [Symfony profiler](debugging.md#inspect-requests-in-the-symfony-profiler) to see where the time goes. For menus and character counters, [handle the interaction in the browser](client-side.md).

### One Slow Handler Holds the Other Events

The events of a page run one after the other, so a click waits for a report that another click started. Mark the slow handler `#[Async]` to run it beside the others (see [Keep the Page Usable During a Slow Handler](events.md#keep-the-page-usable-during-a-slow-handler)). In debug mode, the browser console [names the handlers that are slow](debugging.md#find-slow-handlers).

### A Click in a Long List Is Slow

When one component renders all the rows, a click renders the whole list again, even if only one row changes. Make each row a component with its own state, so that only the clicked row renders again:

```html
{% for person in people %}
    <PersonRow key={{ person.id }} id={{ person.id }} name={{ person.name }} />
{% endfor %}
```

Phem still reads the list to find the row, but it stops at the clicked one. It can't stop there when the row gets a closure (`onStar={{ star }}`) or markup as a prop, or reads a context. Pass plain values when you can, and let the row [tell other components with an event](events.md#update-other-components-with-events).

For a very long list, paginate it, or use a [feed](feeds.md) if it grows over time.

### A Deep Component Tree Is Slow

Check the component tree in the profiler. If a click passes through many nested components, look for wrappers you can remove or simplify. Compare render times before and after the change.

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
| Wait for the answer of an `#[Async]` handler | 120 seconds | `#[Async(timeout: 300)]` (`0` for no limit) |
| `#[Async]` handlers and `<Suspense>` loads that run at the same time on a page | 4 | Not configurable |
| Keep waiting events after a reload | Off | `data-phem-offline-queue-value` |
| Age of a stored offline event | `3600` seconds (one hour) | `data-phem-offline-queue-max-age-value` (`0` for no limit) |
| Default error message | "Something went wrong. Please try again." | `data-phem-error-message-value` |
