# Push Updates to Other Browsers

When one user changes something, everyone else with the page open can see it right away, without waiting for their next event. Phem sends these updates through a Mercure hub.

To show a handler's progress only in the browser that sent the event, such as an AI answer as it's written, you don't need a hub: [stream the handler's output](events.md#stream-a-handlers-output) instead.

To update other components of the same page after a handler, such as the cart counter in the header after "Add to cart", you don't need a hub either: [dispatch an event that they listen to](events.md#update-other-components-with-events). Add `#[Broadcast]` to those components when other users must see the change too.

## Push Changes From a Handler

Add `#[Broadcast]` to a page so it receives updates from other requests:

```php
use Phem\Attribute\{Broadcast, Component, Page, State, Transactional};
use Phem\Stream\Streams;

#[Page('/guestbook'), Broadcast]
final class GuestbookPage
{
    // ... renders <SignForm />, <GuestbookStats id="guestbook-stats" />
    // and <ul id="entries">
}
```

Then a handler pushes changes with `Phem\Stream\Streams`. This form signs the guestbook and updates every open guestbook page:

```php
#[Component]
final class SignForm
{
    #[State] public string $message = '';

    public function __construct(
        private readonly GuestbookRepository $repository,
        private readonly Streams $streams,
    ) {
    }

    #[Transactional]
    public function sign(): void
    {
        $entry = new Entry($this->message);
        $this->repository->add($entry);
        $this->message = '';

        $this->streams->toPage(GuestbookPage::class)
            ->prepend('entries', <GuestbookEntry entry={{ entry }} />)
            ->refresh('guestbook-stats');
    }
}
```

Every other browser on `/guestbook` gets the new entry at the top of the list and re-renders the stats. The streams go out after the transaction commits, and Phem drops them if the handler throws.

### Choose Which Pages Get the Update

`Streams` has one method per audience:

- **`toPage(GuestbookPage::class)`**: every URL of a page
- **`toPage(GuestbookPage::class, ['id' => 42])`**: one URL of a page
- **`toPage(OrderPage::class, ['order' => $order])`**: the URL of a page with a `#[Path]` entity
- **`toComponent(Inbox::class)`**: every page that renders a component with `#[Broadcast]`
- **`everywhere()`**: every page with `#[Broadcast]`

For a function page or component, pass its first-class callable: `toPage(GuestbookPage(...))`, `toComponent(Inbox(...))`.

To target one URL, give a value for each `#[Path]` property. Pass a `#[Path]` entity as the entity itself, not its id; then every route of the page gets the update, so `/orders/{order}`, `/orders/{id:order}` and `/o/{slug:order}` all match the same order. If you only have the id, use a Doctrine reference:

```php
$this->streams->toPage(OrderPage::class, ['order' => $entityManager->getReference(Order::class, 42)])->refresh();
```

### Change the Page With Stream Actions

The actions are Turbo Stream's: `append`, `prepend`, `before`, `after`, `replace`, `update` and `remove`. Each takes the target element's `id`. To tell other viewers what changed, push a toast instead (see [Show a Toast in Other Browsers](#show-a-toast-in-other-browsers)). `replace()` and `update()` morph the target by default, so focus and fields the user is editing survive. Pass `false` as the third argument to swap the target without morphing: `->replace('cart', <Cart />, false)`.

> [!WARNING]
> Pushed markup goes to every viewer as-is. Don't push data meant for one user. Use `refresh($target)` instead: each browser then re-renders the component around the target itself, with its own access rules.

### Keep Pushed Content in the Server Render

Pushed content must also be part of the normal render, so load it in `mount()`; otherwise the next event removes it. Give each pushed item an `id`, so the user who made the change doesn't see it twice.

For long lists, use a feed instead: the browser keeps the items, and `->feed('messages')->append($entry)` pushes a new item that each browser renders with its own handlers (see [Show Long Lists With Feeds](feeds.md#push-changes-to-other-browsers)).

## Refresh the Pages That Show an Entity

Often you don't need a stream at all. Add `on:` to `#[Broadcast]` to name the Doctrine entities a page or component shows, and after each flush that inserts, updates or deletes one of them, Phem refreshes it in every browser:

```php
use Phem\Attribute\{Broadcast, BroadcastKey, Component, Page, Path, Prop};

// The order's URL, also when one of its lines changes.
#[Page('/staff/orders/{id:order}'), Broadcast(on: [Order::class, OrderLine::class])]
final class StaffOrderPage
{
    #[Path] public Order $order;
}

// Every instance, for a new or deleted Order, a status change, or any OrderLine change.
#[Component, Broadcast(on: [Order::class => ['status'], OrderLine::class])]
final class StaffAlerts
{
}

// Only the instances that show the changed line.
#[Component, Broadcast(on: OrderLine::class)]
final class StaffOrderLine
{
    #[Prop, BroadcastKey] public OrderLine $line;
}
```

When a handler of `StaffOrderPage` ships the order, the commit refreshes `/staff/orders/42` and every `<StaffAlerts>` in every browser:

```php
#[Transactional]
public function ship(): void
{
    $this->order->status = OrderStatus::Shipped;
}
```

This needs DoctrineBundle; without it, `on:` does nothing.

### Choose the URLs and the Instances

The changed entity decides what refreshes:

- **A page** refreshes the URLs where a `#[Path]` property holds the entity. A change to `Order` 42 refreshes `/staff/orders/42` only.
- **A component** refreshes the instances where a `#[BroadcastKey]` prop holds the entity.
- **A related entity** follows its to-one association. `OrderLine` has a `ManyToOne` to `Order`, so a changed line refreshes its order's page. If a line moves to another order, both pages refresh.
- **Without such a property**, every URL of the page or every instance of the component refreshes.

A page with several `#[Path]` properties, such as `/shops/{shop}/orders/{order}`, still refreshes by the entity alone: a changed order refreshes its URL in every shop.

### Refresh Only for Some Fields

List fields to refresh only when one of them is updated. Fields can be associations or collections on the owning side. Inserts and deletes always refresh:

```php
#[Component, Broadcast(on: [Order::class => ['status', 'customer']])]
```

A flush doesn't write the inverse side of an association (`mappedBy`), such as `Order::$lines`. To refresh when lines change, add `OrderLine::class` to `on:`.

An `on:` class that doesn't exist fails the container build with a `LogicException`. At the first flush, Phem checks the Doctrine mapping, and a class that isn't an entity, an unknown field, or the inverse side of an association throws a `LogicException`.

The same rules purge pages with `#[Cache]` from a shared HTTP cache (see [Purge the Cache When the Data Changes](caching.md#purge-the-cache-when-the-data-changes)).

### Know the Limits

- Only Doctrine ORM flushes refresh. DQL `UPDATE` or `DELETE` and plain SQL bypass the unit of work, so push a refresh with `Streams` for those.
- In a command or a Messenger handler, refreshes go out when the command or message ends. These processes have no FrankenPHP request, so they need the `publisher_key` and `publish_url` options (see [Use a Standalone Mercure Hub](#use-a-standalone-mercure-hub)); without them, Phem logs an error and the refreshes are lost. In other long-running processes, call `Streams::flush()`.
- A flush during the render of a pushed refresh doesn't refresh other browsers. Otherwise a `mount()` that saves a "last seen" date would make two browsers refresh each other forever. Save that kind of data in a handler, or leave its entity out of `on:`.
- A class component with `on:` still refreshes after its own handlers (see [Refresh a Component After Its Own Handlers](#refresh-a-component-after-its-own-handlers)). If a handler and a flush refresh the same instances, the browser renders them once. Use `handlers: false` if only entity changes should refresh it.
- `on:` goes on a page or a component, not on a handler method or a closure.

## Skip the Refresh in the Browser That Sent the Event

The browser that sent an event already has the result, so it doesn't render the same thing twice or send a second request for it. When a handler refreshes its own page, or a component that the event rendered on the way to the handler (the component that owns the handler, or one around it), the event renders it right away, with all its children, the same way the refresh would. That browser gets it in the event's answer, while every other viewer renders it from the push:

```php
#[Page('/orders/{id:order}'), Broadcast(on: Order::class)]
final class OrderPage
{
    #[Path] public Order $order;

    // The handler renders the page, and its flush refreshes the page in every browser.
    #[Transactional]
    public function ship(): void
    {
        $this->order->ship();
    }
}
```

Other viewers re-render the page. The browser that clicked "Ship" gets the whole page, layout count included, in the answer to its click, and doesn't refresh it again. The same goes for `Streams::toComponent()`: the event renders the instances of the refreshed key that are on its page.

This covers refreshes published while the handlers run, from the handler itself, its flush, or a service such as a Doctrine listener. Every refresh of an event request also carries that event's token. For any other refresh, such as one of a component elsewhere on the page, of an element id (`refresh('stats')`), or one published after the handlers, the browser that sent the event skips the components its event rendered, along with all their children, and sends a refresh for the rest.

## Show a Toast in Other Browsers

A refresh shows other viewers the new data, but not who changed it. Push a toast with the `toast` property to tell them. It has the same methods as [`$reply->toast`](controllers.md#show-toast-messages) (`info()`, `success()`, `warning()`, `error()` and `show()`), with one more argument, `toSender`. Each method returns the streams, so the chain goes on after the toast: `->toast->info('PHEM-12 is archived')->remove('task-12')`.

```php
use Phem\Attribute\{Broadcast, Component, Page, Path, Prop, Transactional};
use Phem\Reply;
use Phem\Stream\Streams;
use Symfony\Bundle\SecurityBundle\Security;

#[Page('/projects/{key:project}/board'), Broadcast(on: [Task::class])]
final class BoardPage
{
    #[Path] public Project $project;

    // ... renders a <TaskCard> for each task
}

#[Component]
final class TaskCard
{
    #[Prop] public Task $task;

    public function __construct(
        private readonly Security $security,
        private readonly Streams $streams,
    ) {
    }

    #[Transactional]
    public function review(Reply $reply): void
    {
        $this->task->status = TaskStatus::Review;
        $reply->toast->success($this->task->code.' moved to Review');

        $this->streams->toPage(BoardPage::class, ['project' => $this->task->project])
            ->toast->show($this->security->getUser()?->getUserIdentifier().' moved '.$this->task->code.' to Review', title: 'Board');
    }
}
```

When Ana moves `PHEM-12`, every other browser on the board refreshes it (the flush of `Task`, through `on:`) and then shows "Ana moved PHEM-12 to Review" in its `phem-toast` element. Ana's browser shows only her reply, "PHEM-12 moved to Review".

The rules:

- **The toast shows after the refresh.** Phem publishes a request's toasts after its other updates, on every topic, and the browser waits until the refreshes and stream actions it got before the toast are done. So the toast describes the page the user sees, and an `anchor` can point to an element the refresh added.
- **The page that sent the event skips it.** Like a refresh, a toast pushed during an event request carries that event's token, and that page already has its own reply. This includes the page under a [modal](pages.md#open-a-page-in-a-modal), and a page the handler redirects away from. Pass `toSender: true` to show it there too. A toast pushed from a command or a Messenger handler has no sender, so every browser shows it.
- **`toComponent()` shows it only where the component is.** `toComponent(TaskCard::class, ['task' => $task])->toast->show(...)` shows on the pages that render that task's card after the refresh, and `toComponent(TaskCard::class)` on the pages with any card.
- **No `phem-toast` element, no toast.** The page needs the [toast element](controllers.md#show-toast-messages), and `action` buttons call the `onCall` handler around it, as for a reply's toast.

An empty message or an invalid argument throws an `InvalidArgumentException` when you call `show()` or a type method, not when the push goes out.

> [!WARNING]
> Every viewer of the page gets the same toast. Don't put data in it that only some users may see.

In a test, `receive()` collects the pushed toasts, so `$other->receive()->assertToast('Ana moved PHEM-12 to Review', title: 'Board')` checks them (see [Test Real-Time Updates](testing.md#test-real-time-updates)).

## Handle a Refresh for a Page the User Can't See Anymore

A refresh can reach a page the user is no longer allowed to see. When the page, or any component in it, throws a `401`, `403`, `404` or `410` HTTP exception while the refresh renders, or a `#[Path]` entity no longer exists, the server answers `409` and the browser reloads the page and the user sees your error page instead of stale content.

A page without `#[State]` can throw in `mount()` when its entity is hidden:

```php
#[Page('/products/{id:product}'), Broadcast]
final class ProductPage
{
    #[Path] public Product $product;

    public function mount(): void
    {
        if ($this->product->hidden) {
            throw new NotFoundHttpException();
        }
    }
}
```

When a staff member hides the product, every open page for it loads your 404 page. This only applies to exceptions thrown by the render; a 403 from the firewall or a proxy shows the error banner, as it does after a handler.

If a `data-phem-guard` element has unsaved changes, the browser doesn't reload. It shows the error banner, so the user can copy their changes first.

## Refresh a Component After Its Own Handlers

A class component with `#[Broadcast]` doesn't need a stream for its own changes. After each of its handlers, other browsers showing it re-render it:

```php
use Phem\Attribute\{Broadcast, BroadcastKey, Component, Prop, State, Transactional};

#[Component]
final class LikeButton
{
    #[Prop, BroadcastKey] public Post $post;
    #[State] public bool $open = false;

    #[Transactional, Broadcast]
    public function like(): void
    {
        ++$this->post->likes;
    }

    // State of this browser only: no refresh.
    public function toggle(): void
    {
        $this->open = !$this->open;
    }
}
```

Put `#[Broadcast]` on specific handler methods to refresh only after those, or on the class to refresh after all of them.

### Target One Instance With a Broadcast Key

Props with `#[BroadcastKey]` identify an instance, so in the example above the refresh only reaches buttons for the same post.

A key doesn't have to come from the parent. Any property can be a key, including a private one that `mount()` sets, because Phem reads keys after the render:

```php
#[Component, Broadcast]
final class OrderList
{
    #[BroadcastKey] private int $customer;
    public array $orders = [];

    public function __construct(
        private readonly CurrentCustomer $customers,
        private readonly OrderRepository $repository,
    ) {
    }

    public function mount(): void
    {
        $this->customer = $this->customers->get()->id;
        $this->orders = $this->repository->findByCustomer($this->customer);
    }
}
```

A Doctrine listener can then refresh one customer's lists only:

```php
$this->streams->toComponent(OrderList::class, ['customer' => $order->customer->id])->refresh();
```

The key needs a value after every render. A component without `#[State]` runs `mount()` on every render, so any property works. A component with `#[State]` runs `mount()` only on the first render, so put the key on a `#[Prop]` or `#[State]` property.

### Receive Updates Without Refreshing After Handlers

Use `#[Broadcast(handlers: false)]` on the class to receive pushes from other requests without refreshing other browsers after its own handlers. It suits a component that shows one user's data, which other requests can change:

```php
use Phem\Attribute\{Broadcast, BroadcastKey, Component, Prop};

#[Component, Broadcast(handlers: false)]
final class BagContents
{
    #[Prop, BroadcastKey] public int $bag;

    public function __construct(
        private readonly BagRepository $bags,
    ) {
    }

    // A change for this user only: other browsers keep their bag.
    public function empty(): void
    {
        $this->bags->empty($this->bag);
    }
}
```

A staff handler can refresh every open bag, or just one:

```php
$this->streams->toComponent(BagContents::class)->refresh();

$this->streams->toComponent(BagContents::class, ['bag' => $bag->id])->refresh();
```

`handlers` only works on a class component. On a page, a function or a handler method, `phemc` reports E053, and Phem throws a `LogicException` on these and on closures. A class with `handlers: false` can't also have `#[Broadcast]` on a handler method or closure; to refresh after some handlers only, put `#[Broadcast]` on those handlers and leave it off the class.

## Sync the Tabs of One Browser Without a Hub

Each tab keeps its own state, so if a user changes data in one tab, another tab on the same page shows old data until its next event. To refresh the other tabs, set `data-phem-sync-tabs-value` on `<Root>`. You don't need `#[Broadcast]` or a Mercure hub for this:

```php
#[Page('/orders/{id:order}')]
final class OrderPage
{
    #[Path] public Order $order;

    public function render(): Node
    {
        return (
            <html lang="en">
                <head>{{ importmap('app') }}</head>
                <body>
                    <Root data-phem-sync-tabs-value="true">
                        <OrderLines order={{ order }} />
                    </Root>
                </body>
            </html>
        );
    }
}
```

After a successful event with a handler (including one that redirects), the tab tells the browser's other tabs on the same origin and path. Each of them re-renders its `<Root>` content, keeping any bound fields the user changed there. The query string and fragment don't matter, but a different path, such as the order list, doesn't refresh.

- Only events with a handler send the message. Failed events, refreshes, `phem:live` updates, `<Suspense>` loads, `onPoll` and `onVisible` don't, so tabs never refresh each other in a loop.
- A hidden tab refreshes once when it becomes visible again.
- A page restored from Turbo's cache refreshes if a message came while it was away. A page restored from the back/forward cache always refreshes.
- Messages never leave the browser. Use `#[Broadcast]` to update other users. When an event pushes a `refresh()` to a page that's connected to the hub, no message is sent, because the hub already refreshes the other tabs.

It's off by default because each event costs one extra request per other tab, and that request renders the whole `<Root>`, even if the handler changed nothing.

## Set Up the Mercure Hub in FrankenPHP

Phem publishes updates with FrankenPHP's `mercure_publish()` function. Add a hub to your site in the Caddyfile:

```caddyfile
mercure {
    name phem
    transport local
    issuer phem {
        subscriber {
            jwt {$MERCURE_SUBSCRIBER_JWT_KEY}
        }
    }
}
```

The `issuer` name must match the `phem.mercure.issuer` option (`phem` by default), or the hub rejects Phem's tokens. Then give Phem the subscriber key:

```yaml
# config/packages/phem.yaml
phem:
    mercure:
        subscriber_key: '%env(MERCURE_SUBSCRIBER_JWT_KEY)%'
```

With a subscriber key, updates are private: each page gets a cookie that grants access to its own topics only. Without one, updates are public, and the hub needs the `anonymous` directive.

The cookie also keeps the topics of the other pages the browser loaded, up to the 30 most recent topics, so several open tabs all keep their updates. A prefetched link's topics always fit, because Turbo can show that page without a new request. They take the place of the oldest topics, and the next prefetch replaces them, so hovering over many links cuts off at most one prefetch's worth of topics from the open tabs.

The cookie is `Secure`, so it works over HTTPS and on `localhost`. Browsers reject `__Secure-` and `__Host-` cookies on other plain-HTTP hosts, so Phem doesn't send it there and logs a warning; on such a host, set `phem.mercure.cookie_name` and the hub's `cookie_name` to the same name without the prefix. The cookie's path is the hub's (`/.well-known/mercure`), except for a `__Host-` cookie, which browsers only accept with the path `/`.

> [!WARNING]
> The cookie's token lasts as long as a state: `phem.state_max_age`, one hour by default (one day when it's `0`). Each event renews it. On a page with no events, the hub closes the connection when the token expires, and the page reloads (see [The page reloads after an event](failed-events.md#the-page-reloads-after-an-event)), losing anything the user typed but didn't save. Raise `state_max_age` for pages users leave open, such as dashboards.

```yaml
# config/packages/phem.yaml
phem:
    state_max_age: 86400
```

The browser connects to `phem.mercure.hub_url` (`/.well-known/mercure` by default). For a hub on another host or port, give its absolute URL:

```yaml
# config/packages/phem.yaml
phem:
    mercure:
        hub_url: 'https://mercure.example.com/.well-known/mercure'
```

### Name the Hub

Always give the hub a `name`. Caddy creates one server per port of the site, each with its own hub, and two unnamed hubs (for example with `SERVER_NAME=":80, https://localhost"`) stop Caddy from starting. The `local` transport is shared by name, so an update from a request on one port reaches pages on the other.

## Use a Standalone Mercure Hub

With another server, such as PHP-FPM or `symfony serve`, or when the hub runs separately from the app, Phem publishes through the hub's HTTP API. Commands and Messenger workers always publish this way, even when the app runs in FrankenPHP, and without a publisher key they don't publish at all.

Install Symfony's HttpClient:

```sh
composer require symfony/http-client
```

Add a publisher key to the hub:

```caddyfile
mercure {
    name phem
    transport local
    issuer phem {
        subscriber {
            jwt {$MERCURE_SUBSCRIBER_JWT_KEY}
        }
        publisher {
            jwt {$MERCURE_PUBLISHER_JWT_KEY}
        }
    }
}
```

Then give Phem the publisher key and the URL the server uses to reach the hub:

```yaml
# config/packages/phem.yaml
phem:
    mercure:
        subscriber_key: '%env(MERCURE_SUBSCRIBER_JWT_KEY)%'
        publisher_key: '%env(MERCURE_PUBLISHER_JWT_KEY)%'
        publish_url: 'http://mercure/.well-known/mercure'
```

Each push waits up to 2 seconds for the hub. If the hub is down or slow, Phem logs an error and the push is lost, but the request that made it still gets its response.

For private updates, serve the hub on the app's host (`/.well-known/mercure`) so the browser sends the cookie, and turn off proxy buffering:

```nginx
location /.well-known/mercure {
    proxy_pass http://mercure;
    proxy_http_version 1.1;
    proxy_set_header Connection "";
    proxy_buffering off;
    proxy_read_timeout 24h;
}
```
