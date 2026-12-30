# Handle Events

Connect a browser event to a PHP method with an attribute like `onClick` or `onChange`. Phem calls the method on the server and updates the page with the result.

## Respond to a Click, a Key or a Change

This button calls `like()` each time you click it.

```php title="src/Ui/LikeButton.phem"
#[Component]
final class LikeButton
{
    #[State] public int $likes = 0;

    public function like(): void
    {
        ++$this->likes;
    }

    public function render(): Node
    {
        return <button onClick={{ like }}>♥ {{ likes }}</button>;
    }
}
```

Click the heart and the number goes up by one. Phem renders `LikeButton` again and updates the button in place, keeping focus and scroll position.

Phem also renders components whose state changed and children that received new props or slots. If another component reads the same data from the database, [notify it with an event](#update-other-components-with-events) or use `$reply->refresh()` to render the whole page.

A [disabled control has no handler](security.md#a-disabled-element-has-no-handler). With `<button onClick={{ publish }} disabled={{ not ready }}>`, Phem only registers `publish` when `ready` is true.

## Read the Event

To read the value the user typed, add a `Phem\Event` parameter to your handler.

```php
public function search(Event $e): void
{
    $this->query = $e->value;
}
```

Read `$e->value` for a field's value, `$e->checked` for a checkbox and `$e->key` for a key press. See the [event reference](#event-and-reply-reference) for the other properties.

### Read the Value in a Type

Use `$e->value` for the raw value the browser sent. Most fields send strings, some elements such as `<progress>` send numbers, and elements without a value send `null`. Call `$e->value()` to convert it.

```php
public function search(Event $e): void
{
    $this->query = $e->value()->toString()->trim()->lower()->toString();
}

public function setQuantity(Event $e): void
{
    $this->quantity = $e->value()->toInt(default: 1);
}

public function setDue(Event $e): void
{
    $this->due = $e->value()->toDateTime();
}
```

The first `toString()` returns a Symfony [`UnicodeString`](https://symfony.com/doc/current/string.html). Call `trim()`, `lower()` or `truncate()` on it, then use `toString()` again to get a PHP string. `toInt()`, `toFloat()` and `toBool()` return native PHP values.

`toDateTime()` returns a `DateTimeImmutable`. It understands `date`, `datetime-local`, `month`, `week` and `time` inputs. A date without a time starts at midnight. For other formats, use `toDateTime('d/m/Y')`. The second argument sets the time zone.

- An empty field returns the default you supply, or `''`, `0`, `0.0` or `false` for the corresponding type. `toDateTime()` returns `null`. Use `isEmpty()` to distinguish a blank field from zero.
- An invalid value throws `Phem\InvalidValue` and stops the handler with HTTP 400. A successful conversion only checks the type. Your handler still needs to check whether the requested quantity is in stock.

> [!WARNING]
> Read a checkbox's state from `$e->checked`. Its value defaults to `on` even when unchecked. For `<select multiple>`, `$e->value` gives you only the first selected option. [Bind the field](forms.md#bind-a-field-to-state-without-a-handler) to get all selections.

#### Read Text the User Typed

When someone types a date by hand, a typo should give them a chance to correct it. Use an `OrNull` method to get `null` for blank or invalid input without throwing an exception.

```php
public function setDue(Event $e): void
{
    $this->due = $e->value()->toDateTimeOrNull('d/m/Y');
    $this->dueError = null === $this->due && !$e->value()->isEmpty() ? 'Use the format dd/mm/yyyy.' : null;
}
```

`toIntOrNull()`, `toFloatOrNull()` and `toBoolOrNull()` work the same way. With `Y` in the format, the year needs its four digits: `24/12/26` doesn't fit `d/m/Y`.

On a text field, `onChange` waits until the user stops typing for 150 ms, so you don't get one request per key. [Change the wait](#control-when-typing-sends-an-event) if you need to.

## Reply to the Browser

Add a `Phem\Reply` parameter to show a toast, tell a screen reader, send a browser event, or render the whole page:

```php
use Phem\{Event, Node, Reply};

#[Component]
final class PhotoForm
{
    public function __construct(private readonly PhotoStore $photos)
    {
    }

    public function save(Event $e, Reply $reply): void
    {
        $this->photos->store($e->files['photo']);

        $reply->clearFiles();
        $reply->toast->show('Saved');
    }

    public function render(): Node
    {
        return (
            <form onSubmit={{ save }}>
                <input type="file" name="photo" />
                <button>Save</button>
            </form>
        );
    }
}
```

A handler can declare the `Event`, the `Reply`, both or neither, in any position. Each handler call gets its own reply. See the [reference](#event-and-reply-reference) for every method.

## Respond to a Drop, a Paste or a Right-Click

These events go to the server too: `onDragStart`, `onDragOver`, `onDrop`, `onPaste`, `onContextMenu`, `onPointerDown`, `onPointerUp` and `onScroll` (see [the full list](syntax.md#event-handlers)).

A drop or a paste sends its files. The handler gets them in `$e->files` as a list of Symfony `UploadedFile` objects:

```php
#[Component]
final class PhotoDrop
{
    #[State] public array $names = [];

    public function __construct(
        #[Autowire('%kernel.project_dir%/var/photos')] private readonly string $photoDir,
    ) {
    }

    public function add(Event $e): void
    {
        foreach ($e->files as $file) {
            $file->move($this->photoDir, $file->getClientOriginalName());
            $this->names[] = $file->getClientOriginalName();
        }
    }

    public function render(): Node
    {
        return (
            <div>
                <div class="dropzone" onDrop={{ add }}>Drop the photos here</div>
                <textarea onPaste={{ add }}></textarea>
                <p>{{ names|join(', ') }}</p>
            </div>
        );
    }
}
```

To validate the files first, give the handler a [`#[MapUploadedFile]` parameter](forms.md#map-the-files-to-a-parameter): it gets all the dropped or pasted files. The same [upload size limits](forms.md#limit-the-upload-size) as a form apply. A drop or paste of plain text sends an empty `$e->files`, and the text is in `$e->text`. A paste fires before the text lands in the field, so `$e->value` still holds the old value.

`onDrop` cancels the browser's default (opening the file), except for a text drop into a text field. `onContextMenu` cancels the browser's menu, so you can render your own. `onPaste` keeps the default, so the text still goes in the field.

`onDragOver` and `onScroll` fire many times a second. While one event waits in the queue, a newer event of the same handler replaces it, so the server only gets the latest. Add `phem:throttle` to send at most one per period:

```html
<div onScroll={{ track }} phem:throttle={{ 200 }}>…</div>
```

## Pass Arguments to a Handler

Pass an argument in the `on*` attribute to identify the item the user clicked. Phem saves the argument during rendering and calls the method when the event occurs.

```php
enum CancelReason: string
{
    case OutOfStock = 'out_of_stock';
    case CustomerAsked = 'customer_asked';
    case Duplicate = 'duplicate';

    public function label(): string
    {
        return match ($this) {
            self::OutOfStock => 'Out of stock',
            self::CustomerAsked => 'The customer asked',
            self::Duplicate => 'Duplicate order',
        };
    }
}

#[Component]
final class CancelOrder
{
    #[State] public ?CancelReason $reason = null;

    public function pickReason(?CancelReason $reason): void
    {
        $this->reason = $reason;
    }

    public function render(): Node
    {
        $reasons = CancelReason::cases();

        return (
            <div>
                {% for r in reasons %}
                    <button key={{ r.value }} aria-pressed={{ r == reason ? 'true' : 'false' }} onClick={{ pickReason(r) }}>{{ r.label }}</button>
                {% endfor %}
                <button onClick={{ pickReason(null) }}>Clear</button>
            </div>
        );
    }
}
```

Clicking "Out of stock" runs `pickReason(CancelReason::OutOfStock)`, and clicking "Clear" runs `pickReason(null)`. Arguments keep their PHP value: the handler gets the enum case, not the string `'out_of_stock'`, and an entity stays an entity.

The browser can't change the arguments. It only sends the handler's id, which includes a fingerprint of the arguments, so you don't need to re-check them the way you would a `value` attribute read from `$e->value`.

The arguments fill the first parameters in order. Put the `Event`, the `Reply` and any services after them:

```php
public function remove(int $index, Reply $reply): void
{
    unset($this->slots[$index]);
    $reply->announce('Slot removed');
}

// <button onClick={{ remove(loop.index0) }}>Remove</button>
```

A call works for a closure prop too. The child's arguments come after the parent's. Here, each print of a shirt gets its own size picker:

```php
enum Size: string
{
    case Small = 's';
    case Large = 'l';
}

#[Component]
function SizePicker(Closure $onPick): Node
{
    $sizes = Size::cases();

    return (
        <div>
            {% for size in sizes %}
                <button key={{ size.value }} onClick={{ onPick(size) }}>{{ size.name }}</button>
            {% endfor %}
        </div>
    );
}

#[Component]
final class ShirtOrder
{
    /** @var array<string, string> the size of each print */
    #[State] public array $sizes = [];

    public function pickSize(string $print, Size $size): void
    {
        $this->sizes[$print] = $size->value;
    }

    public function render(): Node
    {
        return (
            <div>
                <SizePicker onPick={{ pickSize('front') }} />
                <SizePicker onPick={{ pickSize('back') }} />
            </div>
        );
    }
}
```

Clicking "Large" in the second picker runs `pickSize('back', Size::Large)`. The state stores the case's value (`'l'`): a property typed as an enum gets its case back after an event, but array items stay strings.

`phemc` checks calls to the class's methods (E047): the number of arguments, named arguments, a literal of the wrong type, and an argument that lands on an `Event` or `Reply` parameter:

```php
public function remove(Reply $reply, int $index): void {}
// <button onClick={{ remove(1) }}>x</button>
```

```
E047 `onClick` gives the argument `1` to the `Reply` parameter `$reply` of `remove()`
help: put the parameters of the arguments first: `remove(…, Reply $reply)`
```

## Get Services and the User in a Handler

Symfony resolves handler arguments just as it does for controller actions. A class method can request the `Request`, services, the current user through `#[CurrentUser]` or values from other argument resolvers.

```php
public function save(Event $e, Reply $reply, NoteRepository $notes, #[CurrentUser] User $user): void
{
    $notes->add($user, $e->value);
    $reply->toast->show('Saved');
}
```

A closure in `render()` gets the same parameters except services: type them, as in `fn (Reply $reply) => $reply->toast->show('Copied')`, and inject services through the constructor.

A class component's `mount()` gets the same parameters, except the event and the reply (see [Use services in a component](components.md#use-services-in-a-component)). A handler or a `mount()` that the component inherits from a parent class gets its services too.

## Show a Loading State

To show **Saving…** while a save is in progress, put `phem:loading={{ save }}` on the message.

```html
<button onClick={{ save }}>Save</button>
<span phem:loading={{ save }} className="spinner">Saving…</span>
```

The message starts hidden and appears only while this component's `save` handler runs. To show a spinner on just the row being removed, include the argument, as in `<span phem:loading={{ remove(row.id) }}><Spinner /></span>`.

After 200 ms, the element that sent the event and its component also get `aria-busy="true"` and the `phem-loading` class. Set `data-phem-loading-delay-value` on `<Root>` to change the delay.

### Disable the Element While Its Event Runs

To prevent a second click, add `phem:lock` to the button. Phem sets `aria-disabled="true"` immediately and removes it when the response arrives. If the user leaves the page first and returns with the Back button, the button is unlocked too.

```php
#[Component]
final class Checkout
{
    public function submit(): void
    {
        // A slow request.
    }

    public function render(): Node
    {
        return (
            <button onClick={{ submit }} phem:lock aria-labelledby="submit-label">
                <span id="submit-label">
                    <span className="in-aria-disabled:hidden">Submit</span>
                    <span className="not-in-aria-disabled:hidden">Submitting</span>
                </span>
            </button>
        );
    }
}
```

While locked, the element sends no other event, so a double click sends one event. It keeps focus because it isn't `disabled`. Style it with `[aria-disabled="true"]`, or the `aria-disabled:` and `in-aria-disabled:` Tailwind variants as above.

`phem:lock={{ expr }}` locks only when the value is `true`. Any other value leaves the attribute out. A `<form>` already locks itself on submit, so it doesn't need `phem:lock`. `phemc` warns about `phem:lock` on an element without a handler (W006).

## Keep the Page Usable During a Slow Handler

The events of a page run one after the other, so each handler starts from the state the previous one left. If a handler takes ten seconds, every click after it waits ten seconds too. Mark that handler `#[Async]`, and the page answers the other events while it runs. In debug mode, Phem [tells you which handlers are slow](debugging.md#find-slow-handlers) in the browser console.

```php
use Phem\Attribute\{Async, Component, State};
use Phem\{Node, Reply};

#[Component]
final class SalesReport
{
    #[State] public int $year = 2026;
    #[State] public string $summary = '';

    public function __construct(private readonly ReportBuilder $reports)
    {
    }

    public function previousYear(): void
    {
        --$this->year;
        $this->summary = '';
    }

    #[Async]
    public function generate(Reply $reply): void
    {
        $summary = $this->reports->build($this->year);

        $reply->then($this->show(...), $this->year, $summary);
    }

    private function show(int $year, string $summary): void
    {
        if ($year === $this->year) {
            $this->summary = $summary;
        }
    }

    public function render(): Node
    {
        return (
            <section>
                <h2>Sales in {{ year }}</h2>
                <button id="previous" onClick={{ previousYear }}>Previous year</button>
                <button id="generate" onClick={{ generate }} phem:lock>Generate the report</button>
                <p phem:loading={{ generate }}>Building the report…</p>
                <p>{{ summary }}</p>
            </section>
        );
    }
}
```

`generate()` reads the state the page had at the click, and it can't change that state, because the user may click **Previous year** while the report builds. Instead, it hands its result to `show()` with `$reply->then()`. When `generate()` ends, `show()` runs as the page's next event, on the state the page has by then. That's why it compares the year: the report for 2026 doesn't belong under "Sales in 2025".

The loading message and the button's lock last until `show()` is done. Only the button gets `aria-busy` and the `phem-loading` class, not its component, since the rest of it still works. If the user clicks the button again without `phem:lock`, the second report starts after the first one ends. A page runs up to four `#[Async]` handlers and [`<Suspense>` loads](resilience.md#use-the-page-while-it-loads) at the same time.

### Hand Over the Result

`$reply->then()` takes a method of a component on the page, then the values for its first parameters. The method can be private. It's a handler like any other: it can ask for the `Reply`, the user or a service after those values, and attributes such as `#[IsGranted]` and `#[Transactional]` work on it.

The values can be anything JSON can hold, plus the objects that `#[State]` can keep, such as a backed enum. For an entity or a large result, save it and pass its id.

> [!WARNING]
> The values travel through the browser. They're signed, so the user can't change them, but the user can read them and send the same call again. Don't pass a secret, and don't count on a method to run only once: a payment checks in the database that the order isn't paid yet.

You can call `then()` several times, and the methods run in that order. If the component has left the page by then, its method doesn't run. If the handler returns a redirect, no method runs.

A normal handler can call `then()` too, also with an `#[Async]` method. Use it to change the page or to validate a form before the slow work starts:

```php
#[Validated]
public function order(Reply $reply): void
{
    $this->status = 'Checking your card…';

    $reply->then($this->pay(...), $this->orderId);
}

#[Async]
private function pay(int $orderId, Reply $reply): void
{
    $receipt = $this->payments->charge($orderId);

    $reply->then($this->paid(...), $receipt->number);
}
```

The page shows "Checking your card…" right away. `pay()` then runs beside the other events, and `paid()` shows the receipt.

### Know What an Async Handler Can Do

Toasts, `$reply->announce()`, `$reply->dispatch()` and a redirect work as in any handler, once it ends. Anything that changes the page belongs in the method you pass to `then()`:

- A change of a `#[State]` property or a [feed](feeds.md) throws a `LogicException`. `phemc` reports an assignment in the handler itself (E075).
- `$reply->refresh()` and `$reply->clearFiles()` throw too, and so does an event that a component on the page hears with [`#[On]`](#update-other-components-with-events).
- `#[Validated]` and `#[On]` can't go on the same method (E074).

To show the result while it comes in, such as the answer of an AI model, add `#[Streamed]` to the handler too (see [Take Other Events While It Streams](#take-other-events-while-it-streams)).

The handler can run for 120 seconds. Set another limit with `#[Async(timeout: 300)]`, or `0` for none. This limit replaces `data-phem-timeout-value`, and Phem raises PHP's `max_execution_time` to match when it's lower. If a proxy such as nginx has a shorter timeout, raise that one yourself. The browser [retries a failed request](failed-events.md#an-event-fails-on-an-unstable-network) only in its first five seconds, so a proxy that gives up doesn't start the slow work a second time.

PHP's default session files let one request of a user run at a time, so Phem closes the session before the handler starts. If the handler uses the session, PHP opens and locks it again, and the user's other clicks wait until the handler ends. Read what you need from the session first, and call `$session->save()` before the slow part.

Each running handler keeps a PHP worker busy. When many users can start one, add a [rate limit](security.md#rate-limit-events), and check that the server has enough workers left for the other pages.

If the user leaves the page, the handler usually runs to its end, but the methods of `then()` don't run, and its `$reply` toasts don't show. A toast that the handler [pushes](real-time.md#show-a-toast-in-other-browsers) shows on the user's next page too, if that page gets it. For work that must survive a visit, or that takes minutes, send a [Messenger](https://symfony.com/doc/current/messenger.html) message and [push the result](real-time.md) to the page.

## Stream a Handler's Output

To display an AI response as it arrives or show progress during a long import, add `#[Streamed]` to the handler. Send each update through `$reply->stream`.

```php
use Phem\Attribute\{Component, State, Streamed};
use Phem\{Event, Node, Reply};

#[Component]
final class ChatBox
{
    /** @var list<array{role: string, text: string}> */
    #[State] public array $messages = [];

    public function __construct(private readonly Assistant $assistant)
    {
    }

    #[Streamed]
    public function ask(Event $e, Reply $reply): void
    {
        $question = trim((string) ($e->form['question'] ?? ''));
        $this->messages[] = ['role' => 'user', 'text' => $question];

        $answer = '';
        foreach ($this->assistant->stream($question) as $token) {
            $reply->stream->append('answer', $token);
            $answer .= $token;
        }

        $this->messages[] = ['role' => 'assistant', 'text' => $answer];
    }

    public function render(): Node
    {
        return (
            <section>
                <ol>
                    {% for message in messages %}
                        <li key={{ loop.index0 }} className={{ message.role }}>{{ message.text }}</li>
                    {% endfor %}
                </ol>
                <p phem:stream="answer" className="assistant"></p>
                <form onSubmit={{ ask }}>
                    <textarea name="question"></textarea>
                    <button>Send</button>
                </form>
            </section>
        );
    }
}
```

Each `append('answer', $token)` goes to the browser right away and lands at the end of the component's `phem:stream="answer"` element. While chunks arrive, the element has `aria-busy="true"`, and the browser dispatches `phem:chunk` on it (with `detail.handler` and `detail.target`), so a script can keep a chat log scrolled to the bottom.

When the handler returns, the event ends as any other: the component renders again and the page morphs. The `answer` paragraph is empty in that render, and the new `<li>` shows the full text. Every `phem:stream` element that got a chunk goes back to its server render, even when the handler changed nothing else in the component. So keep the final result in the state or the database, and treat the streamed text as a preview of it.

A string is text, so you don't have to escape a token. To stream markup, pass a `Node`, and use `replace()` to swap the content instead of adding to it:

```php
#[Streamed, Transactional]
public function import(Reply $reply): void
{
    foreach ($this->csv->rows() as $i => $row) {
        $product = $this->importer->import($row);
        $reply->stream->append('log', <li>{{ product.sku }} imported</li>);
        $reply->stream->replace('progress', \sprintf('%d rows', $i + 1));
    }
}
```

```html
<ul phem:stream="log"></ul>
<p phem:stream="progress"></p>
```

The element can also be inside another component. It belongs to the component that writes the markup, so `ChatBox` can stream its answer into a [`Bubble`](ui.md):

```php
<Bubble variant="muted">
    <BubbleContent phem:stream="answer" />
</Bubble>
```

On a component's tag, `phem:stream` is an attribute like any other: `BubbleContent` puts it on its element with `{{ ...rest }}`.

A few rules keep this predictable:

- The handler needs `#[Streamed]`. The response's headers go out before the handler runs, so Phem has to know in advance. Without it, `$reply->stream` throws a `LogicException`.
- A target name has letters, digits, `_` and `-`, and starts with a letter. The chunk goes to the element that the handler's own component writes, not to one that a child component writes in its own `render()`, so two `ChatBox` instances on a page don't mix their answers.
- The event holds the queue until its answer: other events of the page wait. Add `#[Async]` when the user should be able to do something else in the meantime (see [Take Other Events While It Streams](#take-other-events-while-it-streams)). `phem:loading`, `phem:lock` and the form's lock last until the answer too.
- `data-phem-timeout-value` on `<Root>` counts the time between two chunks, not the whole stream. A handler that keeps sending can run longer than the timeout. The PHP time limit restarts at each chunk as well.
- If the handler throws after some chunks, each `phem:stream` element gets its old content back and the page shows the usual error (see [Handle failed events](failed-events.md)). A `403` or a `429` behaves as it does without a stream.

Since the headers are already sent, no handler of the event can set cookies or headers: `$reply->clearHistory()` throws, and a `RedirectResponse` keeps only its URL (Phem logs a warning when it had cookies). A component that the handler adds gets its [live updates](real-time.md) from the next event on. The Symfony profiler doesn't see the handler's work either, because it collects the profile before the handler runs.

The session stays open until the stream ends, so the handler can use it. With PHP's default file sessions (or Symfony's `PdoSessionHandler`), the session is locked for that time: another request of the same user, such as a page in a new tab, waits until the stream ends. For long streams, add `#[Async]` (see the next section), or use a session handler that doesn't lock, such as Symfony's `RedisSessionHandler`.

A proxy or a compression layer that buffers the response holds the chunks back until the end. See [Turn off buffering for streams](deployment.md#turn-off-buffering-for-streams).

### Take Other Events While It Streams

With `#[Streamed]` alone, a click on another button only takes effect after the answer. Add [`#[Async]`](#keep-the-page-usable-during-a-slow-handler), and the user can like a message, close a panel or write the next question while the answer comes in.

An `#[Async]` handler can't change the state, so the chat needs three methods. `ask()` shows the question, `answer()` streams, and `add()` keeps the full answer:

```php
use Phem\Attribute\{Async, Component, State, Streamed};
use Phem\{Node, Reply};

#[Component]
final class ChatBox
{
    /** @var list<array{role: string, text: string}> */
    #[State] public array $messages = [];
    #[State] public string $question = '';

    public function __construct(private readonly Assistant $assistant)
    {
    }

    public function ask(Reply $reply): void
    {
        $this->messages[] = ['role' => 'user', 'text' => $this->question];

        $reply->then($this->answer(...), $this->question);
        $this->question = '';
    }

    #[Async, Streamed]
    public function answer(string $question, Reply $reply): void
    {
        $answer = '';
        foreach ($this->assistant->stream($question) as $token) {
            $reply->stream->append('answer', $token);
            $answer .= $token;
        }

        $reply->then($this->add(...), $answer);
    }

    public function add(string $answer): void
    {
        $this->messages[] = ['role' => 'assistant', 'text' => $answer];
    }

    public function render(): Node
    {
        return (
            <section>
                <ol>
                    {% for message in messages %}
                        <li key={{ loop.index0 }} className={{ message.role }}>{{ message.text }}</li>
                    {% endfor %}
                </ol>
                <p phem:stream="answer" className="assistant"></p>
                <form onSubmit={{ ask }}>
                    <textarea phem:bind={{ question }} aria-label="Question"></textarea>
                    <button>Send</button>
                    <button type="button" phem:cancel={{ answer }} phem:loading={{ answer }}>Stop</button>
                </form>
            </section>
        );
    }
}
```

The question appears and the field is empty right after the click on **Send**. Then the answer grows in its paragraph. When another event renders the component in the meantime, the streamed text stays where it is, and so does a selection the user made in it. If the element leaves the page, because the user closed its panel for example, the text goes on in the background and shows in full when the element is back.

At the end, the text stays until the last method of `$reply->then()` has run. Here, the new `<li>` takes the place of the paragraph's text in one step. Without a `then()`, the element goes back to its server render when the handler ends.

A second question waits for the first answer, because a page runs a handler once at a time. Then its answer comes in the same paragraph.

What you know about both attributes still applies, with two additions:

- The `timeout` of `#[Async]` counts the time between two chunks.
- The session works as in any `#[Async]` handler: it's closed until you use it. But the response has started by then, so its cookie can't change anymore. The handler can't sign the user in, or start a session for a visitor who has none.

For example, this handler counts the user's questions after the answer. Between the two uses of the session, the user's other clicks don't wait:

```php
#[Async, Streamed]
public function answer(string $question, Request $request, Reply $reply): void
{
    $session = $request->getSession();
    $language = $session->get('language', 'English');
    $session->save();

    foreach ($this->assistant->stream($question, $language) as $token) {
        $reply->stream->append('answer', $token);
    }

    $session->set('questions', $session->get('questions', 0) + 1);
}
```

`save()` closes the session, and the next `get()` or `set()` opens it again with the values that other requests wrote in the meantime. For a visitor without a session, `get()` returns the default, and a handler that writes a value fails with a `LogicException` at its end. Write a first value in the normal handler that calls this one, and the visitor has a session by the time the stream starts.

### Stop a Stream

Give the user a Stop button with `phem:cancel`. It takes the handler, like `phem:loading`:

```html
<button type="button" phem:cancel={{ ask }} phem:loading={{ ask }} phem:shortcut="Escape">Stop</button>
```

The button shows while `ask` runs, and a click (or Escape) stops the stream in the browser, with no new request. The `phem:stream` elements get their old content back, no error shows, and `phem:done` has `cancelled: true`. An `ask` event that still waits in the queue doesn't go at all (`phem:drop`). A Stop button in the form stays clickable while the form is locked.

On the server, the next `append()` or `replace()` throws `Phem\StreamClosed`. The same happens when the user closes the tab or leaves the page. Let it bubble up to stop the handler, and a `#[Transactional]` handler rolls back. Or catch it to keep a partial result:

```php
try {
    foreach ($this->assistant->stream($question) as $token) {
        $reply->stream->append('answer', $token);
        $answer .= $token;
    }
} catch (StreamClosed) {
    $answer .= ' (stopped)';
}

$this->conversations->save($question, $answer);
```

The browser doesn't read the answer of a stopped event, so the page keeps its state from before the event, and the next render shows what the handler saved. The methods of `$reply->then()` don't run either. Phem notices the stop when it writes a chunk, so a handler that does slow work between two chunks finishes that work first. `phem:cancel` only works on a `#[Streamed]` handler: on any other handler it throws a `LogicException`, because a normal handler can't be stopped.

## Filter Keys and Stop Events

By default, `onKeyDown` and `onKeyUp` send every key press. Use `phem:key` to send only the combinations you want to handle.

```php
#[Component]
final class Composer
{
    #[State] public array $sent = [];

    public function send(Event $e): void
    {
        $this->sent[] = $e->key;
    }

    public function render(): Node
    {
        return (
            <form>
                <textarea name="body" onKeyDown={{ send }} phem:key="ctrl+Enter meta+Enter"></textarea>
                <input onKeyDown={{ send }} phem:key="Escape" />
            </form>
        );
    }
}
```

Separate shortcuts with spaces. Use a character (`s`, `?`) or a key name (`Enter`, `Escape`, `Tab`, `ArrowUp`, `Space`). Names are case-insensitive. You can also pass an expression such as `phem:key={{ shortcut }}`.

- Prefix a key with `ctrl+`, `shift+`, `alt+` or `meta+` (Command on a Mac). Use `mod+` for Command on Apple devices and Ctrl elsewhere.
- Modifiers must match exactly. `Enter` leaves Shift+Enter free to insert a new line.
- For punctuation, write `phem:key="?"`. Phem ignores Shift for nonletters because some keyboards need it to type the character.

Keys pressed while an input method composes a word, as for Japanese, Chinese or Korean, never send `onKeyDown` or `onKeyUp`. The Enter that picks a word stays in the field and doesn't send the message.

A click goes to the closest element with an `onClick`, so clicking anywhere in a row with `onClick` runs the row's handler. Add `phem:stop` to keep an element's events, and those of its content, from the handlers around it:

```html
<tr onClick={{ open(order) }}>
    <td>{{ order.number }}</td>
    <td>
        <button onClick={{ star(order) }} phem:stop>★</button>
    </td>
    <td phem:stop>
        <a href="{{ order.invoiceUrl }}">Invoice</a>
    </td>
</tr>
```

Clicking the star runs `star`, and clicking the invoice link opens it. Neither runs `open`.

Add `phem:prevent` to cancel the event's default action. This link runs `add` instead of opening its page, but still works without JavaScript:

```html
<a href="/cart/add/{{ product.id }}" onClick={{ add(product) }} phem:prevent>Add to cart</a>
```

`phem:stop` and `phem:prevent` also take a bool: `phem:stop={{ inRow }}`. They apply only when the value is `true`, and any other value leaves the attribute out. `phemc` checks the keys of `phem:key` (E032), and warns about `phem:key` without `onKeyDown` or `onKeyUp`, and `phem:prevent` without a handler (W006).

## Add Keyboard Shortcuts

Add `phem:shortcut` to a button, link or field to make it accessible from anywhere on the page. The shortcut clicks the element or, for a field, moves focus to it.

```php
#[Component]
final class Board
{
    #[State] public int $selected = 0;

    public function next(): void
    {
        ++$this->selected;
    }

    public function previous(): void
    {
        $this->selected = max(0, $this->selected - 1);
    }

    public function render(): Node
    {
        return (
            <div>
                <input type="search" name="q" placeholder="Search (/)" phem:shortcut="/" />
                <button onClick={{ previous }} phem:shortcut="k ArrowUp">Previous</button>
                <button onClick={{ next }} phem:shortcut="j ArrowDown">Next</button>
                <div data-controller="phem-dialog">
                    <button data-phem-dialog-target="trigger" phem:shortcut="mod+k" aria-keyshortcuts="Meta+K Control+K">Commands</button>
                    <dialog data-phem-dialog-target="popup">…</dialog>
                </div>
            </div>
        );
    }
}
```

`/` focuses the search field, `j` sends the `next` event, and `Cmd+K` (`Ctrl+K` on Windows and Linux) opens the dialog with no round trip. Keys use the [`phem:key` syntax](#filter-keys-and-stop-events), and the shortcut cancels the key's default action, so `/` doesn't end up in the field.

A shortcut doesn't run when it would get in the user's way:

- A key without `ctrl+`, `alt+`, `meta+` or `mod+` doesn't run while the focus is on a control that uses it, such as `j` in a text field or `ArrowDown` in a `<select>`. `Escape` runs even in a control.
- A key that something else on the page handles first, like `Escape` closing an open popover, doesn't run the shortcut.
- A disabled, hidden or inert element doesn't run. While a modal dialog is open, only its shortcuts run.

When two elements share a shortcut, the first one that can run gets it. `phemc` checks the keys (E032).

Phem doesn't display the shortcut. Add a `<kbd>` to the label, and `aria-keyshortcuts` for screen readers (`Meta+K Control+K` for `mod+k`).

## Control When Typing Sends an Event

For text fields, `onChange` and `onInput` wait until the user pauses for 150 ms. To change that delay for one field, choose one of these options.

```html
<input onChange={{ search }} phem:debounce={{ 300 }} />
<input onChange={{ validate }} phem:debounce={{ 'blur' }} />
<input type="range" onInput={{ preview }} phem:throttle={{ 500 }} />
```

| Attribute | The event goes |
|---|---|
| `phem:debounce={{ 300 }}` | When no new event comes for 300 ms; `0` turns the wait off |
| `phem:debounce={{ 'blur' }}` | When the field loses focus |
| `phem:throttle={{ 500 }}` | Right away, then at most once every 500 ms; the last event always goes |

`onSubmit` and `onBlur` never wait. Any other event, like a click, first flushes the waiting events, so the server always gets the input before the click. Set `data-phem-debounce-value` on the `<Root>` element to change the default wait.

## Redirect After a Handler

Return a `Phem\RedirectTo` to send the browser to another page. The current page doesn't render again, and Turbo visits the new one:

```php
use Phem\RedirectTo;

public function delete(): RedirectTo
{
    $this->scientists->remove($this->scientist);

    return new RedirectTo(ScientistsPage::class, ['page' => 2]);
}
```

Name a class page by its class, or a function page by its callable (`ScientistPage(...)` with `use function`). The second argument holds route values, and any extra values go in the query string. The `headers` argument adds response headers, and the redirect's headers and cookies go with the event's answer. For a URL that isn't a page, return a Symfony `RedirectResponse`.

The handler's browser events go with the redirect: its toasts, announcements and `$reply->dispatch()` events fire once on the next page, after it renders. The answer of the event carries them next to the URL:

```json
{
    "redirect": "/scientists",
    "events": [
        {"name": "toast", "detail": {"message": "The scientist is deleted.", "type": "success"}},
        {"name": "scientist-deleted", "detail": {"id": 7}}
    ]
}
```

The browser keeps them in `sessionStorage` until the next page connects, so they also survive a full page load. A redirect to another site drops them. A redirect to a URL of your app that isn't a Phem page, like a Symfony controller with a Twig template, puts the toasts in the flash bag for `app.flashes` and drops the other events (see [Show Symfony Flashes as Toasts](controllers.md#show-symfony-flashes-as-toasts)). See [Show a Toast After a Redirect](controllers.md#show-a-toast-after-a-redirect).

While the next page loads, the current page sends no more events. A second click on **Delete** in that moment does nothing, instead of deleting another row, and so does a click that was already waiting for the first one to finish. A redirect to another site, like a payment page, keeps the events off until the browser leaves. If the page stays, because the redirect ends in a file download, a `turbo:before-visit` listener cancels the visit, or Turbo morphs the same page in place, its events work again.

A redirect from a page in a modal to the page under it closes the modal instead, and the events fire on the page under it right away (see [Open a Page in a Modal](pages.md#open-a-page-in-a-modal)).

## Update Other Components With Events

When someone clicks **Add to cart** on a product card, the count in the header should change too. Dispatch `CartChanged` from the card's handler and listen for it with `#[On]` in the components that display the cart.

```php
use App\Cart\CartChanged;
use Phem\Attribute\{Component, On, Prop, State};
use Phem\{Node, Reply};
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

#[Component]
final class ProductCard
{
    #[Prop] public Product $product;

    public function add(Cart $cart, EventDispatcherInterface $events): void
    {
        $cart->add($this->product);
        $events->dispatch(new CartChanged($cart->id));
    }

    public function render(): Node
    {
        return <button onClick={{ add }}>Add to cart</button>;
    }
}

#[Component]
final class CartCounter
{
    #[State] public int $count = 0;

    public function mount(Cart $cart): void
    {
        $this->count = $cart->count();
    }

    #[On(CartChanged::class)]
    public function reload(CartChanged $event, Cart $cart, Reply $reply): void
    {
        $this->count = $cart->count();
        $reply->announce(\sprintf('%d items in your cart', $this->count));
    }

    public function render(): Node
    {
        return <a href="/cart">Cart ({{ count }})</a>;
    }
}
```

`CartChanged` is a plain object. One click sends one request, and its answer morphs the counter in the header. The two components don't know each other, and no state has to go up through the layout.

After the handler returns, Phem runs `reload()` on each `CartCounter` of the page, then renders the counter again. A listener method takes arguments like a handler: the heard object by its type, `Reply`, the `Event` of the click, services, and `#[CurrentUser]`. The handler middleware runs around it too, so `#[IsGranted]` and `#[Transactional]` work, and it can return a `RedirectTo`.

When the component only needs to render again, because `mount()` already reads fresh data, put `#[On]` on the class instead of a method:

```php
#[Component, On(CartChanged::class)]
final class CartTotal
{
    public string $total = '0.00';

    public function mount(Cart $cart): void
    {
        $this->total = $cart->total();
    }

    public function render(): Node
    {
        return <span>{{ total }}</span>;
    }
}
```

A class-level `#[On]` needs a component that mounts on each render: one with a `mount()` and no `#[State]`. A component with state keeps it between events, so it needs a method that changes it. A function component can't listen, because it gets only its props, not the services it would need to read fresh data.

### Publish Events With Messenger

Domain events often go through a Messenger bus, published by a command handler once its transaction commits. Components hear the messages of a bus with the same `#[On]`:

```php
public function add(MessageBusInterface $commandBus): void
{
    $commandBus->dispatch(new AddToCart($this->product->id));
}
```

```php
#[AsMessageHandler(bus: 'command.bus')]
final class AddToCartHandler
{
    public function __construct(
        #[Target('event.bus')] private readonly MessageBusInterface $eventBus,
    ) {
    }

    public function __invoke(AddToCart $command): void
    {
        // ... change the cart, the doctrine_transaction middleware commits
        $this->eventBus->dispatch(new CartChanged($cartId), [new DispatchAfterCurrentBusStamp()]);
    }
}
```

`CartCounter` doesn't change. Phem adds a middleware to each bus, right after `dispatch_after_current_bus`, so it's outside your `doctrine_transaction` and hears a delayed message when it really runs. It hears a message after the bus returns without an error.

A message that a transport sends to a worker isn't heard: it runs later, and the database doesn't have its changes yet when the answer goes back. To update the pages from the worker, use [`#[Broadcast]` and `Streams`](real-time.md).

### Know What a Listener Hears

- `#[On(CartChanged::class)]` hears an instance of the class, so a parent class or an interface works too, as Messenger routes it, also when the EventDispatcher dispatches it with another name. For an event that you only know by its name, use the name: `#[On('cart.cleared')]`. `#[On]` is repeatable, and a union type gets the event of each: `reload(CartChanged|CartCleared $event)`.
- Phem hears events only while a handler or a listener of an event request runs. A render, `mount()`, a page load, a command or a worker dispatches nothing to the components.
- The listeners run after the whole handler returns, after the commit of `#[Transactional]`. A handler that throws, or a commit that fails, drops its events, so a listener never sees a change that didn't commit.
- Phem hears an EventDispatcher event after all its listeners ran, whatever its name. A listener that stops the propagation stops it for the components too.
- Only the components on the page after the handler hear the event. A component that the handler removed doesn't hear it, and a component that shows later reads fresh data in `mount()`.
- The listeners run in the order of the events, then of the components on the page, then of the methods. A listener that dispatches an event starts another round. More than 10 rounds throws a `LogicException`: a listener hears its own event, directly or through other listeners.
- The browser never names a listener. Phem finds the listening components in the page's signed state, so the client can't call a listener directly.

These are server events: the browser never sees them. To send an event to the JavaScript on the page, use [`$reply->dispatch()`](#send-events-to-your-javascript).

The events stay on the page of the event. To update other tabs and other users, add [`#[Broadcast]`](real-time.md) to the components that show the data.

To test a listener on its own, give it the event with [`hear()`](testing.md#test-a-listener).

## Send Events to Your JavaScript

Call `$reply->dispatch()` to send an event to the JavaScript on the page:

```php
public function save(Reply $reply): void
{
    $this->scientists->save($this->scientist);
    $reply->dispatch('saved', ['id' => $this->scientist->id]);
}
```

After the morph, the browser dispatches `phem:saved` on the component's element, and it bubbles up to `window`. A Stimulus controller can listen for it:

```html
<div data-controller="chart" data-action="phem:saved@window->chart#reload"></div>
```

A service can dispatch events too by injecting `Phem\BrowserEventDispatcher`, and its events keep their order with the handler's. A handler that fails dispatches nothing. After a [redirect](#redirect-after-a-handler), the events fire on the next page's root element (`#phem-root`), so listen on `window` for them.

Names can contain letters, digits and `_ - . :`, and the detail must be JSON-encodable. Phem reserves `call`, `before-queue`, `queue`, `send`, `receive`, `done`, `error`, `rate-limited`, `upload-progress`, `clear-files` and `chunk`. Anything else throws an `InvalidArgumentException`.

## Scroll to a New Item After an Event

Add `phem:scroll-into-view` to an element that an event adds, like a new comment, and the browser scrolls to it after the morph:

```php
#[State] public ?int $added = null;

public function add(): void
{
    $this->added = $this->repository->add($this->draft)->id;
}
```

```php
<ul>
    {% for comment in comments %}
        <li key={{ comment.id }} phem:scroll-into-view={{ comment.id is same as(added) }}>{{ comment.text }}</li>
    {% endfor %}
</ul>
```

The browser scrolls to the first element that just got the attribute, only as far as needed. An element that keeps it on later events doesn't scroll again. Give list items a `key`, or the morph may reuse one item's element for another and scroll again.

Only the user's own events scroll: page loads, `onPoll`, `onVisible`, `<Suspense>` boundaries and pushes don't move the view. Focus doesn't move either (see [Focus a field after an event](controllers.md#focus-a-field-after-an-event)). Without a value, the attribute is always on; with `{{ expr }}`, only when the value is `true`.

## Announce a Change to Screen Readers

A screen reader doesn't notice every change a morph makes, like a new result count. Call `$reply->announce()` to tell the user without showing a toast:

```php
public function search(Reply $reply): void
{
    $this->results = $this->products->search($this->query);
    $reply->announce(\sprintf('%d results', \count($this->results)));
}
```

After the morph, the browser puts the message in a hidden, polite live region that's in the page from the start. Repeating the same message reads it again. An empty message throws an `InvalidArgumentException`, and a handler that fails announces nothing. After a redirect, the next page announces the message.

A component or service that the handler calls can inject `Phem\Announcements` and call `$this->announcements->announce('3 results')`. In a test, check the message with `assertAnnounced('3 results')`.

### Announce the New Text of an Element

A component without a handler can't call `$reply->announce()`. For example, a grid loads its products in `mount()` while its parent has the handler. Don't announce in `mount()`, since it also runs on page load. Add `phem:announce` to the element with the text instead:

```php
#[Component]
final class ProductGrid
{
    #[Prop] public string $query = '';

    /** @var list<Product> */
    public array $products = [];

    public function __construct(private readonly Products $catalog) {}

    public function mount(): void
    {
        $this->products = $this->catalog->search($this->query);
    }

    public function render(): Node
    {
        return (
            <section>
                <p phem:announce>{{ products|length }} results</p>
                <ul>
                    {% for product in products %}
                        <li key={{ product.id }}>{{ product.name }}</li>
                    {% endfor %}
                </ul>
            </section>
        );
    }
}
```

```php
<input type="search" phem:bind={{ query }} phem:live />
<ProductGrid query={{ query }} />
```

After the user's event, the browser announces the element's text if it changed: `3 results` → `12 results` announces `12 results`, and a new `Saved` element announces `Saved`. The same text, or an empty one, announces nothing. To repeat the same text, call `$reply->announce()`.

The text is what a screen reader would read, so hidden content doesn't count. A `phem:announce` inside another one is part of the outer text. As with scrolling, page loads, polls, `onVisible` and pushes don't announce. `phem:announce={{ expr }}` adds the attribute only when the value is `true`. Any other value, `false` included, leaves it out.

## Call a Handler From Your JavaScript

To send data from a JavaScript editor, map or sortable list, put `onCall` on an element. Dispatch `phem:call` from that element or one of its children. The PHP handler receives the data in `$e->detail`.

```php
#[Component]
final class Board
{
    #[State] public array $cards = ['a', 'b', 'c'];

    public function move(Event $e): void
    {
        // The browser makes the detail: check it.
        $card = $e->detail['card'] ?? null;
        $index = $e->detail['index'] ?? null;
        if (!\is_string($card) || !\is_int($index) || !\in_array($card, $this->cards, true)) {
            return;
        }

        $cards = array_values(array_diff($this->cards, [$card]));
        array_splice($cards, max(0, min($index, \count($cards))), 0, [$card]);
        $this->cards = $cards;
    }

    public function render(): Node
    {
        return (
            <ul data-controller="sortable" onCall={{ move }}>
                {% for card in cards %}
                    <li key={{ card }}>{{ card }}</li>
                {% endfor %}
            </ul>
        );
    }
}
```

The library's Stimulus controller dispatches the event when the user drops a card:

```js
this.element.dispatchEvent(new CustomEvent("phem:call", { detail: { card: "c", index: 0 } }))
```

> [!WARNING]
> The browser builds the detail, so a user can change it. Validate it in the handler, as you would `$e->value`, or map it to an object with `#[MapDetail]` (see [Map the Detail to an Object](#map-the-detail-to-an-object)).

The event doesn't need `bubbles: true`, and the closest `onCall` handler gets it. The detail must be JSON-encodable, or no event is sent and the console shows an error. Without a detail, `$e->detail` is `null`. A `phem:call` with no `onCall` handler around it logs a warning. The event's type is `call`, and it goes through the same queue as other events, so `phem:debounce`, `phem:throttle` and `phem:loading` work. In a test, send it with `call()`.

For sortable lists, the built-in `phem-sortable` controller dispatches this event for you (see [Sort a list with drag and drop](controllers.md#sort-a-list-with-drag-and-drop)).

### Map the Detail to an Object

Checking each key by hand gets long. Put `#[MapDetail]` on a handler parameter instead, and Phem maps the detail to that class with the Symfony Serializer, then checks it with the Validator:

```php
use Symfony\Component\Validator\Constraints as Assert;

final class MoveCard
{
    public function __construct(
        #[Assert\NotBlank] public readonly string $id,
        #[Assert\PositiveOrZero] public readonly int $index,
        #[Assert\NotBlank] public readonly string $list,
    ) {
    }
}
```

```php
use Phem\Attribute\MapDetail;

#[Component]
final class Board
{
    #[State] public array $columns = ['todo' => ['a', 'b', 'c'], 'done' => ['d']];

    public function move(#[MapDetail] MoveCard $move): void
    {
        if (!isset($this->columns[$move->list])) {
            return;
        }

        foreach ($this->columns as $name => $cards) {
            $this->columns[$name] = array_values(array_diff($cards, [$move->id]));
        }

        array_splice($this->columns[$move->list], min($move->index, \count($this->columns[$move->list])), 0, [$move->id]);
    }

    // render() puts onCall={{ move }} on each list
}
```

A drop that sends `{"id": "b", "index": 0, "list": "done"}` gives the handler `MoveCard(id: 'b', index: 0, list: 'done')`. The Serializer keeps the JSON types, so `"index": "0"` is an error, not a cast to `0`.

When the detail isn't valid, the handler doesn't run, no transaction starts, and the event fails with a 400. A detail that isn't a JSON object (a string, a number, a list or no detail at all) is a 400 too. No field shows an error and no toast appears, because a script built the detail, not the user. The exception is `Phem\Detail\InvalidDetail`, and its message lists the violations, so the log and the Symfony profiler show what went wrong:

```text
The detail of the call is not valid: "index": This value should be either positive or zero.
```

When a value has the wrong type, the message lists only the type errors, and the constraints don't run. Map to a class made for the detail (a DTO), not to an entity, because the browser can send any key.

`#[MapDetail]` takes two options:

- `validationGroups`: the Validator groups. No group means the default group.
- `serializationContext`: the Serializer context, like `['allow_extra_attributes' => false]` to reject unknown keys.

`#[MapDetail]` works only in an `onCall` handler, and it always needs a detail: a nullable parameter doesn't get `null`, the event is a 400. On another event, like `onClick`, it throws a `LogicException`. `$e->detail` still holds the raw detail. A markup call can't pass a `#[MapDetail]` parameter (`onCall={{ move(card) }}` throws a `LogicException`), because the detail gives its value.

In a `visit()` test, the event's response is a 400:

```php
$this->visit('/board')
    ->call('ul', ['id' => 'b', 'index' => -1, 'list' => 'done'])
    ->assertStatus(400);
```

A `mount()` test runs the events in the test process, so the same call throws the `InvalidDetail` exception.

`#[MapDetail]` needs `symfony/serializer` with PropertyInfo, and `symfony/validator` for the constraints. Without the Validator, a type error is still a 400, but the constraints don't run.

## Load More When an Element Comes Into View

To load the next page of a list as the user scrolls, put `onVisible` on an element after the last row. The browser sends the event when that element comes into view. Remove the element when there are no more rows.

```php
#[Component]
final class Timeline
{
    /** @var array<int, string> the titles of the posts, by id */
    #[State] public array $posts = [];
    #[State] public bool $hasMore = true;

    public function __construct(private readonly PostRepository $repository)
    {
    }

    public function more(): void
    {
        $next = $this->repository->titles(offset: \count($this->posts), limit: 20);
        $this->posts += $next;
        $this->hasMore = 20 === \count($next);
    }

    public function render(): Node
    {
        return (
            <ul>
                {% for id, title in posts %}
                    <li key={{ id }}>{{ title }}</li>
                {% endfor %}
                {% if hasMore %}
                    <li onVisible={{ more }}>Loading…</li>
                {% endif %}
            </ul>
        );
    }
}
```

The event fires once each time the element enters the view. If the update pushes the element down but it's still visible, it fires again, so the list keeps loading until it fills the screen. An update that adds nothing, or a failed event, stops the loading. The event's type is `visible`, and only the element itself sends it (`phem:stop` doesn't apply).

For a long list whose items stay in the browser, use a feed (see [Load older items](feeds.md#load-older-items)).

## Poll the Server

To refresh a status periodically without a [Mercure hub](real-time.md), set `onPoll` to the handler and `phem:poll` to the interval in milliseconds.

```php
#[Component]
final class ExportStatus
{
    #[Prop] public int $export;
    #[State] public string $status = 'running';

    public function __construct(private readonly ExportRepository $exports)
    {
    }

    public function refresh(): void
    {
        $this->status = $this->exports->status($this->export);
    }

    public function render(): Node
    {
        $interval = 'done' === $this->status ? null : 2000;

        return (
            <p onPoll={{ refresh }} phem:poll={{ interval }}>Export: {{ status }}</p>
        );
    }
}
```

The paragraph polls every 2 seconds and stops once the export is done, because a `null` or `false` interval turns polling off. A new poll never starts while the last one runs. Polling pauses while the tab is hidden or the browser is offline, and catches up when the tab comes back.

The interval is a whole number of milliseconds, 1 or more. `phemc` checks a literal value (E032), and the runtime throws an `InvalidArgumentException` for anything else. `phemc` also warns about `phem:poll` without `onPoll` and the reverse (W006).

`onVisible` and `onPoll` events go through the usual queue, so `phem:throttle`, `phem:loading` and `phem:before-queue` work as usual. In a test, send them with `visible()` and `poll()` (see [Simulate user actions](testing.md#simulate-user-actions)).

## Run Code Around Every Handler

A handler middleware runs code around each handler, like a security check, a log entry or a metric. Create a service that implements `Phem\Handler\HandlerMiddleware`:

```php
final class LoginRequired implements HandlerMiddleware
{
    public function __construct(
        private readonly Security $security,
    ) {
    }

    public function handle(HandlerCall $call, \Closure $next): mixed
    {
        if (null === $this->security->getUser()) {
            return new RedirectTo(LoginPage::class);
        }

        return $next();
    }
}
```

`$next()` runs the next middleware and then the handler. Return without calling it to stop the event. The middleware runs for every handler, so check `$call` to limit it. `$call->reply` is the `Reply` of the handler, so the middleware can show a toast or dispatch an event:

```php
final class ReadOnlyMode implements HandlerMiddleware
{
    public function __construct(
        private readonly Maintenance $maintenance,
    ) {
    }

    public function handle(HandlerCall $call, \Closure $next): mixed
    {
        if ($this->maintenance->isOn()) {
            $call->reply->toast->warning('The site is read-only for a few minutes.');

            return null;
        }

        return $next();
    }
}
```

The `Phem\Handler\HandlerCall` also knows the handler, its attributes and its arguments. This middleware logs each call of a handler that has your own `#[Audited]` attribute:

```php
final class AuditMiddleware implements HandlerMiddleware
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {
    }

    public function handle(HandlerCall $call, \Closure $next): mixed
    {
        foreach ($call->attributes(Audited::class) as $audited) {
            $this->logger->info($audited->message, [
                'handler' => $call->name(),
                'arguments' => $call->arguments(),
            ]);
        }

        return $next();
    }
}
```

For `onClick={{ delete(todo) }}`, `name()` is `TodoList::delete()` and `arguments()` is `['todo' => $todo]`.

| Member | What it gives |
|---|---|
| `$call->event` | The `Event` from the browser |
| `$call->reply` | The `Reply` of this call |
| `$call->component` | The component object, or `null` for a static function |
| `$call->handler` | The handler, as a closure |
| `$call->function` | The `\ReflectionFunction` of the handler |
| `$call->name()` | The handler's name, for a log: `TodoList::delete()`, or `TodoList closure` for a closure in `render()` |
| `$call->method()` | The `\ReflectionMethod` of the handler, or `null` for a closure in `render()` |
| `$call->arguments()` | The arguments from the markup, by parameter name. Phem resolves the others, like services, after the middleware |
| `$call->attributes(Audited::class)` | The attributes of that class on the handler |
| `$call->parameters()` | The parameters of the handler, as Symfony `ArgumentMetadata` objects |

### Order Your Middleware With Priorities

The tag priority sets the order: a higher priority runs first, around the others.

| Priority | Built-in middleware |
|---|---|
| 200 | `#[IsGranted]` |
| 100 | `#[RateLimit]` |
| 50 | The Symfony profiler (debug only) |
| 10 | `RedirectTo` |
| 0 | The pushes of `Streams` |
| -50 | `#[Validated]` |
| -60 | `#[MapForm]`, `#[MapUploadedFile]`, `#[MapDetail]` |
| -100 | `#[Transactional]` |
| -1000 | `#[Broadcast]` |

The default is 0, outside the transaction. To run inside it, set a priority between -100 and -1000 with `#[AsTaggedItem(priority: -150)]`. A middleware above 10 runs outside the `RedirectTo` middleware, so it must return a Symfony `RedirectResponse` instead of a `RedirectTo`.

## Event and Reply Reference

### `Phem\Event`

| Property | Value |
|---|---|
| `$e->type` | The DOM event type, such as `click`, `change` or `submit`, or `visible`, `poll` or `call` for events the browser makes itself. In a method that `$reply->then()` called, `then`, or the type of the browser's own event that started it |
| `$e->value` | The element's value. A controller can show different text in a field: the `phem-combobox` input gives the user's text, not the selected label (see [Select one item of a list of the server](controllers.md#select-one-item-of-a-list-of-the-server)) |
| `$e->value()` | The value in a checked type (see [`Phem\EventValue`](#phemeventvalue)) |
| `$e->checked` | Whether a checkbox is checked |
| `$e->key` | The key of a key event |
| `$e->form` | The form's fields by name, sent by a submit, a change or a click (see [Map a form to an object](forms.md#map-a-form-to-an-object)) |
| `$e->files` | The form's files, or the list of dropped or pasted files (see [Accept file uploads](forms.md#accept-file-uploads)) |
| `$e->text` | The text of a drop or a paste, or `null` for other events |
| `$e->detail` | The detail of a `phem:call` event (`onCall`), or `null`. The browser builds it, so validate it, or map it with `#[MapDetail]` (see [Map the Detail to an Object](#map-the-detail-to-an-object)) |

### `Phem\EventValue`

`$e->value()` returns it (see [Read the Value in a Type](#read-the-value-in-a-type)). Each `to...()` conversion throws `Phem\InvalidValue`, a 400, when the value isn't of the type.

| Method | Returns |
|---|---|
| `toString(string $default = '')` | A Symfony `UnicodeString` of a string or a number. The default is for `null` and for an empty string. A string of spaces stays as it is |
| `toInt(int $default = 0)` | An `int`. A number with no fraction counts, as a number input sends it: `05`, `5.0`, `1e3`. `1.5` and `12abc` aren't integers |
| `toFloat(float $default = 0.0)` | A `float`, with a dot as the decimal separator |
| `toBool(bool $default = false)` | `true` for `1` and `true`, `false` for `0` and `false`. Not for a checkbox: its value is always `on`, so read `$e->checked` |
| `toDateTime(?string $format = null, ?DateTimeZone $timezone = null)` | A `DateTimeImmutable`, or `null` for an empty value. With no format, the value of an HTML input: a `date`, a `datetime-local`, a `month` (its first day), a `week` (its Monday) or a `time` (on 1970-01-01). The parts the value doesn't have are zero. A local time that a daylight saving change skips moves forward an hour |
| `toIntOrNull()`, `toFloatOrNull()`, `toBoolOrNull()`, `toDateTimeOrNull(...)` | The same value, or `null` for an empty value and for one that isn't of the type. They never throw |
| `isEmpty()` | Whether the value is `null`, an empty or blank string, or an empty list |
| `raw` | The value as the browser sent it, the same as `$e->value` |

### `Phem\Reply`

| Method | Effect |
|---|---|
| `$reply->toast->success('Saved')` | Shows a toast after the morph. It has `info()`, `success()`, `warning()`, `error()` and `show()` (no type), with a duration, a title and more (see [Show toast messages](controllers.md#show-toast-messages)) |
| `$reply->announce('3 results')` | Tells a screen reader, with no toast (see [Announce a change to screen readers](#announce-a-change-to-screen-readers)) |
| `$reply->dispatch('saved', ['id' => 1])` | Sends a browser event to your JavaScript (see [Send events to your JavaScript](#send-events-to-your-javascript)) |
| `$reply->then($this->show(...), $summary)` | Calls a method of a component on the page after the handler, as the next event (see [Hand Over the Result](#hand-over-the-result)) |
| `$reply->refresh()` | Renders the whole page after the handler |
| `$reply->clearFiles()` | Empties the submitted file inputs in the browser (see [Accept file uploads](forms.md#accept-file-uploads)) |
| `$reply->clearHistory()` | Clears Turbo's cache of old pages in every tab, so Back doesn't show them again (see [Clear the History at Logout](security.md#clear-the-history-at-logout)) |
| `$reply->stream->append('answer', $text)` | Sends text or a `Node` to the `phem:stream="answer"` element while a `#[Streamed]` handler runs. `replace()` swaps the element's content. Throws `Phem\StreamClosed` when the browser stopped the stream (see [Stream a handler's output](#stream-a-handlers-output)) |
