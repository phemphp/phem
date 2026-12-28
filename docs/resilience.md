# Handle Slow and Failing Work on the Server

Use a transaction to save related changes together, `<Suspense>` to load slow content later and `<ErrorBoundary>` to show a fallback if a component fails.

## Save Handler Changes in a Transaction

Add `#[Transactional]` to a handler to run it in a Doctrine transaction. Put the attribute on the class to cover all its handlers. Phem flushes and commits when the handler returns and rolls back if it throws.

```php
use Doctrine\ORM\EntityManagerInterface;
use Phem\Attribute\{Component, Prop, Transactional};
use Phem\{Node, Reply};

#[Component, Transactional]
final class TodoItem
{
    #[Prop] public Todo $todo;

    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function toggle(): void
    {
        $this->todo->done = !$this->todo->done;   // saved at the commit
    }

    public function delete(Reply $reply): void
    {
        $this->em->remove($this->todo);           // deleted at the commit
        $reply->refresh();                        // the list renders again without the row
    }

    public function render(): Node
    {
        return (
            <li>
                <input type="checkbox" checked={{ todo.done }} onChange={{ toggle }} />
                {{ todo.title }}
                <button onClick={{ delete }}>Delete</button>
            </li>
        );
    }
}
```

Only the handler runs inside the transaction. `mount()` and `render()` run outside it. If a parent passes a handler to a child, the parent's attribute applies.

## Load Slow Content After the Page

Wrap a slow report in `<Suspense>` so visitors see the rest of the page right away. Phem shows the `fallback` slot first, then replaces it with the report.

```php
use Phem\Suspense;

<Document title="Sales">
    <Suspense>
        <Suspense.fallback>
            <p>Loading the sales report…</p>
        </Suspense.fallback>
        <SalesReport />
    </Suspense>
    <Suspense lazy>
        <Suspense.fallback>
            <p>Loading the chart…</p>
        </Suspense.fallback>
        <Suspense.error>
            <p>The chart isn't available right now.</p>
        </Suspense.error>
        <ActivityChart />
    </Suspense>
</Document>
```

By default, a boundary is streamed: the same response sends the page with its fallbacks, then one chunk per boundary. With `lazy`, the browser loads the content with an event once the fallback scrolls into view, and visitors can [click and type in the meantime](#use-the-page-while-it-loads).

If the content throws, the `error` slot shows. Without an `error` slot, the fallback stays (a streamed boundary retries with an event, and that event fails).

To show the progress of a slow handler instead, in the browser that sent the event, stream its output (see [Stream a handler's output](events.md#stream-a-handlers-output)). To let the user click elsewhere while a slow handler runs, mark it `#[Async]` (see [Keep the page usable during a slow handler](events.md#keep-the-page-usable-during-a-slow-handler)).

### Use the Page While It Loads

A boundary that loads with an event, such as a `lazy` one, doesn't hold up the page. While the server renders the report below, a click on **Next year** changes the title right away:

```php
use Phem\Attribute\{Component, State};
use Phem\{Node, Suspense};

#[Component]
final class SalesPanel
{
    #[State] public int $year = 2026;

    public function nextYear(): void
    {
        ++$this->year;
    }

    public function render(): Node
    {
        return (
            <section>
                <h2>Sales in {{ year }}</h2>
                <button id="next" onClick={{ nextYear }}>Next year</button>
                <Suspense lazy key={{ year }}>
                    <Suspense.fallback>
                        <p>Loading the report of {{ year }}…</p>
                    </Suspense.fallback>
                    <SalesReport year={{ year }} />
                </Suspense>
            </section>
        );
    }
}
```

The `key` ties the boundary to its year. After the click, the page shows "Loading the report of 2027…" and loads that report, and the report of 2026 never appears. The same happens for a click after the report has loaded, so changing the year never waits for a slow report.

Without the `key`, the boundary stays the same one. Its content appears with the props that the page has by then: if they changed during the load, Phem renders `SalesReport` again with the new year before showing it. That's fine for fast content, but other handlers wait for this second render. A component that reads the report into a `#[State]` property in [`mount()`](components.md#use-services-in-a-component) keeps the one of 2026, because `mount()` doesn't run again, so give its boundary a `key`.

A few things to know about a load:

- It runs beside the page's handlers, like an [`#[Async]` handler](events.md#keep-the-page-usable-during-a-slow-handler). The two share a limit of four at the same time on a page, and each one keeps a PHP worker busy until it ends.
- Phem closes the session before it renders the content, so the visitor's clicks don't wait for the session's lock. Content that uses the session opens it again and holds the lock until it's done.
- If a handler dispatches an event that the content hears with [`#[On]`](events.md#update-other-components-with-events), the content loads again, because it may have read its data before the change.
- A [real-time update](real-time.md) that arrives during the load shows right after it.
- When the page changed during the load, the browser sends one more short request to put the content in the page. A [`#[RateLimit]`](security.md#rate-limit-events) on the page counts it.

### Keep the Content After It Loads

Once the content has loaded, it stays while the visitor uses the rest of the page. Another button in `SalesPanel` renders the panel again, but not `SalesReport`: like any [child component](components.md#keep-render-pure), it renders again only when it gets different props.

A component with a `mount()` and no `#[State]` is the exception. It has nothing to restore, so its `mount()` runs, and reads the data again, each time the component around it renders. Keep slow data in a `#[State]` property, and `mount()` runs once:

```php
use Phem\Attribute\{Component, Prop, State};
use Phem\Node;

#[Component]
final class SalesReport
{
    #[Prop] public int $year;

    /** @var array<string, int> */
    #[State] public array $totals = [];

    public function __construct(private readonly SalesRepository $sales)
    {
    }

    public function mount(): void
    {
        $this->totals = $this->sales->totalsByRegion($this->year);
    }

    public function render(): Node
    {
        return (
            <ul>
                {% for region, total in totals %}
                    <li key={{ region }}>{{ region }}: {{ total }} €</li>
                {% endfor %}
            </ul>
        );
    }
}
```

The boundary's `key={{ year }}` gives each year a new `SalesReport`, so `mount()` runs for the new year.

### Use the Page While It Streams

While the page streams, visitors can read it, follow links and type in fields. Its handlers wait for the end of the stream, because that's when the browser gets the page's state. A click, a submit or a changed field isn't lost: the browser keeps the event and calls the handler when the stream ends, in the order the events came. Until then, a clicked button or a submitted form has `aria-busy="true"` and the `phem-loading` class, so you can style it as busy. A form is sent with the values its fields have when the stream ends.

If rendering fails while the page streams, the page never gets its state, and its handlers can't run until the visitor reloads it. Phem shows the [error message](failed-events.md#an-event-fails-and-the-page-doesnt-change) when it had kept an event, and again for each submit. The form keeps its fields, because Phem stops the browser from sending it and loading the page again. A form with its own `action` or with `method="get"` still submits the way you wrote it.

Key handlers (`onKeyDown`), menus, dialogs and other Stimulus controllers also start when the stream ends, and do nothing before that. If visitors need them right away, use `lazy`: the page starts at once, and its handlers run while the boundary loads.

### Know the Limits of Streaming

- Turbo visits can't read a stream, so they load the boundaries with an event, like `lazy`.
- A streamed page has no HTTP cache and no web debug toolbar, and a [PWA](pwa.md#keep-a-copy-of-each-page) keeps no copy of it.
- A page with `#[Cache]` doesn't stream; the browser loads its boundaries with an event, so the cache keeps only the page's shell (see [Use `<Suspense>` on a Cached Page](caching.md#use-suspense-on-a-cached-page)).
- Turn off any buffering between PHP and the browser, such as compression in a proxy, or the chunks arrive all at once.

To load every boundary with an event instead of streaming, turn off `suspense_stream`:

```yaml
# config/packages/phem.yaml
phem:
    suspense_stream: false
```

## Show a Fallback When Part of the Page Fails

An exception while rendering any component fails the whole request. When part of the page might fail, wrap it in `<ErrorBoundary>`, and its `fallback` slot shows in its place:

```php
use Phem\ErrorBoundary;

<ErrorBoundary>
    <ErrorBoundary.fallback>
        <p>The stock quote isn't available right now.</p>
    </ErrorBoundary.fallback>
    <StockQuote />
</ErrorBoundary>
```

Phem logs the exception and tries the content again on each render. The boundary catches errors in rendering and in `mount()`, but not in handlers. It catches an HTTP exception such as a `NotFoundHttpException` too, so the page keeps its `200` (see [Fail a page with an HTTP status](pages.md#fail-a-page-with-an-http-status)). When a whole request fails with a 404 or a 500, the browser gets your app's [error page](error-pages.md).
