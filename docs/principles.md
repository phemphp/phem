# Design Components That Fit How Phem Works

Phem rests on a few ideas: the server owns the UI, state is disposable, and Symfony handles everything that isn't a component. The rules on this page follow from those ideas, and the checklist at the end helps you review a component before you call it done.

## Let the Server Own the UI

In Phem, the server decides what the page shows, and the browser displays it. You don't write a client store, an API layer or JSON endpoints.

```php
#[Component]
final class LikeButton
{
    #[State]
    public bool $liked = false;

    public function toggle(): void
    {
        $this->liked = !$this->liked;
    }

    public function render(): Node
    {
        return (
            <button onClick={{ toggle }}>
                {{ liked ? '♥' : '♡' }}
            </button>
        );
    }
}
```

Clicking the button runs `toggle()` on the server. Phem renders the component again, and the browser morphs the new button into the page. The browser carries the signed state, so the server keeps no session between events.

The trade-off is that every event is a round trip, so [design for it](#design-for-the-round-trip).

## Use the Smallest Form of a Component

Each form of a component costs a little more than the one before it. Start small, and move up only when you need to:

| You need | Use |
|---|---|
| markup only | a function whose body is only `return <markup>;` (a template component: plain Twig, no PHP call) |
| props and some PHP | a `#[Component]` function |
| state, handlers, or services | a `#[Component]` class |
| a URL | `#[Page]` on a function or a class |

A template component is the fastest, because Phem renders it as plain Twig without calling PHP. A function page has no state of its own, but the components inside it can:

```php
#[Component]
function Badge(string $label): Node
{
    return <span className="badge">{{ label }}</span>;
}

#[Page('/about')]
function AboutPage(): Node
{
    return (
        <Document title="About us">
            <h1>About us</h1>
            <LikeButton />
        </Document>
    );
}
```

A function without `#[Component]` is a plain PHP function, which is what you want for helpers.

## Keep `render()` Pure

Phem only renders the components that can change, and it can only know that if `render()` returns the same markup for the same inputs. So `render()` should read only props, `#[State]` and `#[Context]` properties, and properties that `mount()` or a handler set in the same request. Load data in `mount()` or a handler, never in `render()`.

The compiler reports warning W008 when `render()` isn't pure. See [Keep `render()` pure](components.md#keep-render-pure) for details.

## Treat State as UI State, Not Trusted Data

State lives in the browser, so think of it as a note the user carries for you. The signature stops the user from editing it, but the browser can still send back an older state the server signed earlier, until that signature expires.

A vote limit in state is a bug, because replaying an older state restores the votes:

```php
// Wrong: replaying an older state restores the votes.
#[State] public int $votesLeft = 3;
```

Keep the limit in the database, and keep in state only what the UI shows. Here `Poll` and `PollOption` are Doctrine entities, and `Poll::vote()` counts the user's votes in the database before it adds one:

```php
#[Component]
final class PollVote
{
    #[Prop] public Poll $poll;
    #[State] public bool $voted = false;

    #[Transactional]
    public function vote(PollOption $option, #[CurrentUser] User $user): void
    {
        $this->poll->vote($option, $user);
        $this->voted = true;
    }

    public function render(): Node
    {
        return (
            <div>
                {% for option in poll.options %}
                    <button key={{ option.id }} onClick={{ vote(option) }}>{{ option.label }}</button>
                {% endfor %}
                {% if voted %}
                    <p>Thank you for your vote.</p>
                {% endif %}
            </div>
        );
    }
}
```

Replaying an older state just shows the buttons again with `voted` false. The next vote still goes through `Poll::vote()`, which refuses it.

As a rule, put in `#[State]` only values you can afford to lose or have rolled back: an open panel, a tab, a search term, a draft. State holds JSON values (scalars, arrays), backed enums, or plain objects the Serializer can encode. Put filters, tabs and page numbers in the URL with `#[Url]`, so they survive a reload and a shared link.

## Pass Data Down and Events Up

Data flows from parent to child through props, and changes flow back up through handlers. When two components show the same data, lift it to their nearest common parent. Here the parent owns one `count` and passes it, with one handler, to two buttons, so both update together:

```php
#[Component]
function MyButton(int $count, Closure $onClick): Node
{
    return (
        <button onClick={{ onClick }}>
            Clicked {{ count }} times
        </button>
    );
}

// In the parent:
<MyButton count={{ count }} onClick={{ handleClick }} />
<MyButton count={{ count }} onClick={{ handleClick }} />
```

Props aren't the only way in. Pick the channel that matches where the value comes from:

| The value | Channel |
|---|---|
| comes from the parent | a prop |
| depends on the position in the tree (a theme, the nearest `<Tabs>`) | `#[Provide]` and `#[Context]` |
| is the same for the whole request (the current user, a repository) | a service in the constructor |

A repository is the same everywhere in the tree, so it's a service, not a context:

```php
public function __construct(
    private readonly TodoRepository $repository,
) {
}
```

## Compute in PHP, Show in Twig

Twig is good at showing values and awkward at computing them. Prepare values in PHP before the `return`, and keep the markup for output:

```php
// Wrong: business logic in the markup.
return <p>{{ (order.items|reduce((s, i) => s + i.price * i.qty, 0)) * 1.21 }}</p>;

// Right: PHP computes the value, and the markup shows it.
$total = $this->order->totalWithTax();

return <p>{{ total }}</p>;
```

A markup literal is a value (a `Phem\Element`). You can store it in a variable, put it in an array or return it, but don't cast it to a string in PHP:

```php
$content = $isLoggedIn ? <AdminPanel /> : <LoginForm />;

return <div>{{ content }}</div>;
```

## Pass Handlers Instead of Calling Them

`onClick={{ save }}` passes the `save` method; it doesn't call it. Writing a call like `onClick={{ remove(s) }}` doesn't run `remove()` during the render either. Phem stores the handler with its arguments and runs it on click:

```php
public function render(): Node
{
    return (
        <ul>
            {% for s in scientists %}
                <li key={{ s.id }}>
                    <button onClick={{ remove(s) }}>Remove</button>
                </li>
            {% endfor %}
        </ul>
    );
}
```

Each row gets a handler bound to its own scientist, so a click removes the right row even after the list changes. A PHP closure that captures the value works too: `$remove = fn () => $this->remove($s)`. The component that owns the handler renders again after the event.

Give every list item a `key`, too. When an earlier item goes away, the browser keeps the right element, with its focus and its Stimulus controller.

## Use Symfony for Everything Else

Phem adds components to Symfony and replaces none of it. Use the tools you already know:

- **Routes**: `#[Page]` extends `#[Route]` and takes the same options.
- **Security**: an event is a `POST` to the page's URL, so `access_control`, the firewall and `#[IsGranted]` protect events too.
- **Services**: a class component is an autowired service, and each instance is a new object.
- **Forms**: use a Symfony form and call `$form->handleRequest($request)` in the handler.
- **Doctrine**: add `#[Transactional]` and Phem flushes and commits after the handler, so don't call `flush()` yourself.

This page uses several of them. Security restricts it to administrators, Doctrine loads the `User` from the `{id:user}` route value, and the rename is saved when Phem commits:

```php
#[IsGranted('ROLE_ADMIN')]
#[Page('/admin/users/{id:user}')]
final class EditUserPage
{
    #[Path] public User $user;

    #[Transactional]
    public function rename(Event $e): void
    {
        $this->user->name = $e->form['name'];
    }

    // ...
}
```

## Keep Browser-Only Work in the Browser

Opening a menu, toggling a class or focusing a field doesn't need the server. Write those as Stimulus controllers, and mark the attributes the client owns with `data-phem-client` so the morph leaves them alone:

```html
<span data-controller="dropdown">
    <button
        data-action="dropdown#toggle"
        data-phem-client="aria-expanded"
        aria-expanded="false"
    >⋯</button>
    <span data-dropdown-target="menu" data-phem-client="hidden" hidden>
        <button onClick={{ star }}>Star</button>
    </span>
</span>
```

The dropdown opens and closes in the browser, while the **Star** button inside it still sends an event to the server.

For an element a JavaScript library controls (a chart, a map, an editor), add `data-phem-ignore` so the morph skips it. Before you write a controller, check the [built-in ones](controllers.md), such as `phem-popover`, `phem-menu`, `phem-optimistic` and `phem-confirm`.

## Design for the Round Trip

Every event goes to the server, and its cost grows with the component tree on the path to the handler. Keep pages fast with:

- **Pagination**: a click on one row runs the `render()` of the whole list, so split long lists into pages.
- **Suspense**: put a slow part in a `<Suspense>` boundary, so the page doesn't wait for it.
- **Error boundaries**: put a part that can fail in an `<ErrorBoundary>`, so one broken widget doesn't break the page.

This chart loads after the page, and shows a fallback if it fails:

```php
<Suspense lazy>
    <Suspense.fallback>
        <p>Loading the chart…</p>
    </Suspense.fallback>
    <ErrorBoundary>
        <ErrorBoundary.fallback>
            <p>The chart is not available now.</p>
        </ErrorBoundary.fallback>
        <ActivityChart />
    </ErrorBoundary>
</Suspense>
```

## Let the Compiler Find Errors

`phemc` checks your markup at build time: closed tags, a single root, known components, props and slots, and impure renders. Treat every warning as a defect, and run the check in CI:

```sh
vendor/bin/phemc check src
```

Give each prop a precise type and each component the `Node` return type, so the compiler, PHP and PHPStan check every call. To run PHPStan on the compiled PHP, see [Static analysis](compiler.md#static-analysis-phpstan).

## Test Without a Browser

Phem's test helpers render components on the server. Test a component with `mount()`, and a page, including its security rules, with `visit()`:

```php
$this->mount(Counter::class, ['label' => 'Clicks'])
    ->click('button')
    ->assertSee('Clicks 1 times')
    ->assertState('count', 1);
```

See [Testing components and pages](testing.md) for the full API.

## Review a Component Before You Finish It

Before you call a component done, check that:

- It uses the smallest form that does the job.
- `render()` reads only props, state and context.
- A user can lose or replay every `#[State]` value without risk.
- Filters, tabs and page numbers survive a reload, through `#[Url]`.
- Each value comes through the right channel: a prop, a context or a service.
- Every list item has a `key`.
- The database, not the state, holds every limit and security decision.
- `phemc check` reports no diagnostics.
