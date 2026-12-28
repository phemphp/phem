# Design Components That Fit How Phem Works

Start with a function that renders the data it receives. When a user needs to change something, decide which component should remember the change and which part of your app should save it.

## Let the Server Own the UI

For a Like button, one PHP method can change the value and one Twig expression can choose the icon.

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

Click the empty heart. Phem runs `toggle()` on the server and replaces the outline with a filled heart. The browser remembers `liked` between clicks. To keep the like after a reload, save it in the handler.

Each click makes [a round trip to the server](#design-for-the-round-trip).

## Use the Smallest Form of a Component

Choose the component based on what it needs to do.

| You need | Use |
|---|---|
| show markup | a `#[Component]` function that only returns markup |
| props and some PHP | a `#[Component]` function |
| state, handlers, or services | a `#[Component]` class |
| a URL | `#[Page]` on a function or a class |

Phem renders `Badge` as plain Twig because the function only returns markup. `AboutPage` can also be a function, even though its `LikeButton` keeps state.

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

For the same inputs, `render()` should return the same markup. Phem relies on this to skip components whose inputs haven't changed. A database query inside `render()` could return different results without Phem knowing it needs to run again.

Load data in `mount()` or a handler. In `render()`, read props, state, context and values set earlier in the request. See [how to fix warning W008](components.md#keep-render-pure).

## Treat State as UI State, Not Trusted Data

The browser can send back an earlier copy of the state while its signature is still valid. Imagine a poll that lets each user vote three times. If you store the remaining votes in `#[State]`, a user can reuse the original state and get all three votes back.

```php
// Wrong: replaying an older state restores the votes.
#[State] public int $votesLeft = 3;
```

Check the limit in the database on every vote. In this example, `Poll` and `PollOption` are Doctrine entities. `Poll::vote()` checks the user's votes before recording another one. The component only remembers whether to show a thank-you message.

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

An older copy of the state can hide the message. It can't change the number of votes in the database.

Use [`#[State]`](components.md#store-only-json-values-in-the-state) for values you can afford to lose, like a draft or an open panel. Add [`#[Url]`](components.md#keep-state-in-the-url) to filters, tabs or page numbers that should survive a reload or appear in a shared link.

## Pass Data Down and Events Up

If two buttons display the same count, keep it in their closest shared parent. Pass both buttons the same `count` and `onClick` props. Clicking either button runs the parent's handler and updates both labels.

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

Where a value comes from determines how to pass it.

| The value | Channel |
|---|---|
| comes from the parent | a prop |
| depends on the position in the tree (a theme, the nearest `<Tabs>`) | `#[Provide]` and `#[Context]` |
| is the same for the whole request (the current user, a repository) | a service in the constructor |

For example, Symfony can inject a repository into the constructor.

```php
public function __construct(
    private readonly TodoRepository $repository,
) {
}
```

## Compute in PHP, Show in Twig

Calculate the order total in PHP, where you can reuse and test the tax calculation. Let Twig display the result.

```php
// Wrong: business logic in the markup.
return <p>{{ (order.items|reduce((s, i) => s + i.price * i.qty, 0)) * 1.21 }}</p>;

// Right: PHP computes the value, and the markup shows it.
$total = $this->order->totalWithTax();

return <p>{{ total }}</p>;
```

You can also store markup in a variable or array and return it later. It's a `Phem\Element`, so pass it directly to the template without casting it to a string.

```php
$content = $isLoggedIn ? <AdminPanel /> : <LoginForm />;

return <div>{{ content }}</div>;
```

## Pass Handlers Instead of Calling Them

`onClick={{ save }}` runs `save()` when the user clicks. The same timing applies when you supply an argument. In the list below, `remove(s)` tells Phem which scientist to remove when someone clicks **Remove**.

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

A PHP closure can capture the same value with `$remove = fn () => $this->remove($s)`. After the click, Phem renders the component that owns the handler again.

Use a stable `key` for each row. When a row disappears, the browser can keep focus and Stimulus controllers on the right elements.

## Use Symfony for Everything Else

- Use Symfony route options on `#[Page]`. It extends `#[Route]`.
- Protect pages with the firewall, `access_control` and `#[IsGranted]`. Events use `POST` on the page's URL.
- Inject services through the constructor. Symfony creates a fresh object for each class component.
- Call `$form->handleRequest($request)` in the handler when you use a Symfony form.
- Add `#[Transactional]` to let Phem flush and commit Doctrine changes after the handler.

Here, only administrators can rename a user. Doctrine loads the `User` identified by `{id:user}`, and Phem saves the change when the transaction commits.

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

A menu should open as soon as the user clicks. Let Stimulus toggle the menu and mark the attributes it controls with `data-phem-client`. Phem then preserves those attributes when the server updates the page.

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

A click can make Phem render the list around the button again. Paginate long lists to limit how much work each click triggers.

For a slow widget, use `<Suspense lazy>` to show the rest of the page first and keep it usable while the widget loads. Wrap the widget in `<ErrorBoundary>` if it can fail. The chart below shows a loading message while it waits and a fallback if it fails.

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

Run `phemc` in CI to catch unclosed tags, extra root elements, unknown components, invalid props or slots, and impure renders.

```sh
vendor/bin/phemc check src
```

Give each prop a precise type and each component the `Node` return type, so the compiler, PHP and PHPStan check every call. To run PHPStan on the compiled PHP, see [Static analysis](compiler.md#static-analysis-phpstan).

## Test Without a Browser

Use `mount()` to test one component. Use `visit()` to include the page's routing and access rules.

```php
$this->mount(Counter::class, ['label' => 'Clicks'])
    ->click('button')
    ->assertSee('Clicks 1 times')
    ->assertState('count', 1);
```

See [Testing components and pages](testing.md) for the full API.

## Review a Component Before You Finish It

- Can a function handle the job, or does the component need state or services?
- Does `render()` produce the same HTML for the same inputs?
- Would losing or replaying the state change a permission or bypass a limit?
- Should a shared link restore the current filters, tab or page number?
- Does each list item have a stable `key`?
- Does `phemc check` pass?
