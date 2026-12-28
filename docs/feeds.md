# Show Long Lists With Feeds

Use a feed for a chat, activity log or list that grows as you scroll. Phem sends new and changed items while the browser keeps the rest of the list.

## Know When to Use a Feed

For a short list, keep the items in `#[State]` or load them when the component renders. A long list can make the state large or require repeated queries.

A `Phem\Feed` keeps items out of component state. An event can add a message without reloading the chat history. Existing rows keep their focus and any changes the user made in the browser.

## Show a Feed

Declare a public `Feed` property without an attribute. This chat loads the latest 50 messages in `mount()` and displays them in a list marked with `phem:feed`.

```php
use Phem\Attribute\{Component, Prop, State};
use Phem\Feed;
use Phem\Node;

#[Component]
final class ChatRoom
{
    #[Prop] public Room $room;
    #[State] public string $draft = '';
    public Feed $messages;

    public function __construct(private readonly MessageRepository $repository)
    {
    }

    public function mount(): void
    {
        $this->messages->append(...$this->repository->latest($this->room, 50));
    }

    public function render(): Node
    {
        return (
            <section>
                <ul phem:feed={{ messages }}>
                    {% for message in messages %}
                        <li>
                            <span>{{ message.text }}</span>
                            <button onClick={{ remove(message) }}>Delete</button>
                        </li>
                    {% endfor %}
                </ul>
                <form onSubmit={{ send }}>
                    <input name="draft" phem:bind={{ draft }} />
                </form>
            </section>
        );
    }
}
```

Inside `phem:feed`, use a single `{% for %}` loop that renders one element per item. The compiler checks both rules (E065 and E066). Phem gives each element an ID and a signed copy of its item.

```html
<ul id="phem12c0dd1e70d1-messages" data-phem-feed>
    <li id="phem12c0dd1e70d1-messages-Message-da6187-3" data-phem-item="WyJBcHBcXEVudGl0eVxcTWVzc2FnZSIseyJpZCI6M31d.k9Xq…">
        <span>Three</span> <button data-phem-on-click="phem12c0dd1e70d1.1a46ffd3e34e">Delete</button>
    </li>
    …
</ul>
```

Because the browser keeps the items, a component with a feed runs `mount()` on its first render only, even when it has no `#[State]`.

## Change the Feed in a Handler

Call a method of the feed in a handler:

```php
public function send(): void
{
    $message = $this->repository->add($this->room, $this->draft);
    $this->messages->append($message);
    $this->draft = '';
}
```

The response carries only the new item, as a Turbo Stream. If the component's own HTML changed too, Phem morphs it first and keeps the feed's items, then applies the feed's changes.

| Method | Effect in the browser |
|---|---|
| `append($a, $b)` | Adds the items at the end, in order |
| `prepend($a, $b)` | Adds the items at the start, in order |
| `update($item)` | Renders the item again, in place |
| `delete($item)` | Removes the item |
| `reset($a, $b)` | Replaces all the items |

Appending or prepending an item that's already in the list moves it.

## Handle Events in an Item

A handler in an item works as in any list:

```php
public function remove(Message $message): void
{
    $this->repository->remove($message);
    $this->messages->delete($message);
}
```

The browser sends the item's signed copy with the event. The server checks the signature and loads the item again by its identifier. After the handler, the item renders again, even if you don't call `update()`. If the item is gone from the database, or the signature is invalid, the handler doesn't run and the page reloads (409).

In `remove()` above, the order of the two calls doesn't matter: the feed keeps the identifier of the item it got from the browser, so the delete still finds the element after Doctrine clears the id of the removed entity. For an item that you loaded yourself, call `delete()` before you remove it.

The signature ties the item to this feed and this component instance (the page, its route values and the component's position), so a message from `/chat/a` isn't valid in `/chat/b`. When the room comes from the state instead of the URL, give the component a key (see [Start a new feed](#start-a-new-feed)).

> [!WARNING]
> The signature doesn't tie the item to a user. A user can send back any item they saw in the same instance, so check access in the handler (see [Keep security decisions out of the state](security.md#keep-security-decisions-out-of-the-state)).

## Load Older Items

Keep the position in a `#[State]` property, and prepend the next batch:

```php
#[State] public ?int $oldest = null;

public function mount(): void
{
    $latest = $this->repository->latest($this->room, 50);
    $this->messages->append(...$latest);
    $this->oldest = $latest[0]->id ?? null;
}

public function older(): void
{
    $older = $this->repository->before($this->room, $this->oldest, 50);
    $this->messages->prepend(...$older);
    $this->oldest = $older[0]->id ?? null;
}
```

```php
{% if oldest %}
    <button onClick={{ older }}>Older</button>
{% endif %}
```

For infinite scroll, give the handler to `onVisible` instead. The browser loads older items when the element comes into view:

```php
{% if oldest %}
    <p onVisible={{ older }}>Loading older messages…</p>
{% endif %}
<ul phem:feed={{ messages }}>…</ul>
```

The browser keeps the user's place, so the trigger leaves the view and fires again when the user scrolls back up to it. See [Load more when an element comes into view](events.md#load-more-when-an-element-comes-into-view).

## Keep the Scroll Position of a List

Add `phem:keep-scroll` to the element that scrolls:

```php
<div className="feed" phem:keep-scroll>
    <ul phem:feed={{ posts }}>
        {% for post in posts %}
            <li>{{ post.text }}</li>
        {% endfor %}
    </ul>
</div>
```

After each update (an event's response, a push, a refresh), the item at the top of the view stays in place. The user keeps reading the same post when new ones arrive above it.

For a chat, use `phem:keep-scroll="end"`. When the list is scrolled to the bottom, it stays at the bottom, so new messages show. When the user has scrolled up, the message in view stays in place:

```php
<div className="messages" phem:keep-scroll="end">
    <ul phem:feed={{ messages }}>…</ul>
</div>
```

`phem:keep-scroll={{ expr }}` takes `true`, `'end'`, or `false`/`null` for no attribute. The browser finds the item in view again by its key or `id` (feed items have one), so give your items a key in lists that aren't feeds.

> [!NOTE]
> With `flex-direction: column-reverse`, the browser already keeps the end in view. Use plain `phem:keep-scroll` there, not `"end"`.

For a full chat, with a button that goes back to the end and questions that move to the top, use [`phem-message-scroller`](controllers.md#scroll-a-conversation) instead of `phem:keep-scroll`.

To scroll to a new item after an event, see [Scroll to a new item after an event](events.md#scroll-to-a-new-item-after-an-event).

## Push Changes to Other Browsers

Add `#[Broadcast]` and a `#[BroadcastKey]` to the component, and push changes with `feed()` on `Streams::toComponent()`:

```php
#[Component, Broadcast(handlers: false)]
final class ChatRoom
{
    #[Prop, BroadcastKey] public Room $room;
    public Feed $messages;

    public function send(): void
    {
        $message = $this->repository->add($this->room, $this->draft);
        $this->messages->append($message);
        $this->draft = '';

        $this->streams->toComponent(self::class, ['room' => $this->room])
            ->feed('messages')
            ->append($message);
    }
}
```

`feed()` has `append()`, `prepend()`, `update()` and `delete()`. The push carries only the signed item, not markup, and it reads the item's identifier right away: push a `delete()` before you remove the entity. Each browser that shows the feed sends it back with a refresh and gets the rendered item, handlers included. A `delete()` removes the element right away, with no request. The browser that sent the event skips the push, since its feed already changed.

The signature covers the broadcast key, so a push to room A never lands in room B's feed. Phem doesn't check whether each user may see the item: push only to the instances whose users may see it, or check access in the item's markup.

`feed()` works only on `toComponent()`. `toPage()` and `everywhere()` throw a `LogicException`.

## Start a New Feed

The feed belongs to the component instance. To show another list, give the component a `key`. A new key makes a new instance, so `mount()` loads the new list:

```php
<ChatRoom key={{ room.id }} room={{ room }} />
```

To replace the items in the same instance, call `reset()`.

## Know the Limits

- **Items are entities.** Phem identifies an item by its class and identifier, and loads it again for an event. A feed can hold items of several classes, even when two of them share an identifier or a short name: the element id contains the class's short name and a hash of its full name (`…-messages-Message-da6187-3`). A Doctrine proxy of an entity gets the same id as the entity. An object it can't identify throws when it renders. The identifier must be made of scalars or Stringable objects (like a UUID), not an association.
- **Items hold plain markup.** An item can use the component's handlers and template components (functions that only return markup), but not a component with its own state or render (E066).
- **The loop only names the item.** An event renders only new and changed items, so a loop key (`{% for key, message in messages %}`) and `loop.index` wouldn't match the item's position (E066). Read the value from the item, or use CSS (`:nth-child()`, `counter()`).
- **One element per feed, always rendered.** Don't put the feed element in a loop, inside another feed's item, or twice (E065). Render it even when the list is empty, because `mount()` adds the first items only once. Hide it with CSS or `hidden`, not `{% if %}`. Don't put its component in a parent that reads its children without printing them either (`{% if children is not empty and open %}`), or the list is empty when the parent shows it.
- **No ids of your own.** The feed element can't have an `id`, `phem:bind` or `phem:error`, and an item's element can't have an `id`. `phem:feed` can't come from a spread.
- **A plain property.** The feed property is public, not static, readonly, promoted or nullable, and has no `#[State]`, `#[Prop]`, `#[Path]`, `#[Header]` or `#[Context]` (E065).
- **100 pushed items per event.** The next refresh sends the rest.

## Test a Feed

`ComponentTester` applies the feed's changes as the browser does:

```php
$page = $this->visit('/chat/lobby');
$page->fill('input[name="draft"]', 'Six')->submit('form');

$page->assertSelectorTextContains('[data-phem-feed] > li:last-child', 'Six');
```

`receive()` handles a feed's pushes: it removes a deleted item and fetches new items with the refresh (see [Test real-time updates](testing.md#test-real-time-updates)).
