# Handle Slow and Failing Work on the Server

Some handlers need to save several changes at once, some components are slow, and some can fail. This page shows how to keep each of those from breaking the page. To push changes to other browsers, see [Push Updates to Other Browsers](real-time.md).

## Save Handler Changes in a Transaction

Add `#[Transactional]` to a handler method to run it in a Doctrine transaction, or to the class to cover every handler. Phem flushes and commits when the handler returns and rolls back when it throws, so you don't call `flush()` yourself:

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

The transaction only wraps the handler; `render()` and `mount()` run outside it. A handler that a parent passes down as a prop follows the parent's attribute.

## Load Slow Content After the Page

One slow component delays the whole page. Wrap it in `<Suspense>`, and the page sends the `fallback` slot right away and the slow content when it's ready:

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

By default, a boundary is streamed: the same response sends the page with its fallbacks, then one chunk per boundary. With `lazy`, the browser loads the content with an event once the fallback scrolls into view.

If the content throws, the `error` slot shows. Without an `error` slot, the fallback stays (a streamed boundary retries with an event, and that event fails).

To show the progress of a slow handler instead, in the browser that sent the event, stream its output (see [Stream a handler's output](events.md#stream-a-handlers-output)).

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
