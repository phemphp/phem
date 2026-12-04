# Understand Phem in Five Ideas

Phem is a component layer for Symfony. You write a component's logic and markup together in one `.phem` file, and the server renders the HTML, runs your event handlers, and updates only the parts of the page that change. There's no JavaScript, API, or client store to write.

> [!NOTE]
> Phem takes inspiration from [React Server Components](https://react.dev/reference/rsc/server-components) and JSX.

## A `.phem` File Is PHP With Markup in It

A `.phem` file is ordinary PHP that can also contain markup. The markup is Twig, so `{{ name }}` prints a value.

```php
<?phem

namespace App\Ui\Common;

use Phem\Attribute\Component;
use Phem\Node;

#[Component]
function Greeting(string $name): Node
{
    return <p>Hello, {{ name }}!</p>;
}
```

This defines a `Greeting` component that takes a `name` prop and renders a paragraph.

The `phemc` compiler turns your `.phem` files into plain PHP and Twig at build time, and reports errors at the line in your `.phem` file. Nothing parses `.phem` at runtime. See [Compiling](compiler.md) for more.

## A Page Is a Component With a URL

Add `#[Page]` to a component, and it becomes a Symfony route. You don't write a controller or a routes file.

```php
#[Page('/hello')]
function HelloPage(): Node
{
    return (
        <Document title="Hello">
            <Greeting name="Ada" />
        </Document>
    );
}
```

Visiting `/hello` renders `Greeting` inside `Document`. `Document` is a component your app defines once: it holds the `<html>`, `<head>` and `<body>` that wrap every page, and its `title` prop sets the page title.

By convention, page names end with `Page`, and `.phem` files live in `src/Ui/` (see [Organize the UI](structure.md#organize-the-ui)).

## A Component Is a Function or a Class

Pick the smallest form that does the job:

| You need | Use |
|---|---|
| markup and props | a `#[Component]` function |
| state, event handlers, or services | a `#[Component]` class |
| a URL | `#[Page]` on a function or a class |

A class component keeps its state in `#[State]` properties, and its `render()` method returns the markup. This counter goes up on each click:

```php
#[Component]
final class Counter
{
    #[State]
    public int $count = 0;

    public function increment(): void
    {
        ++$this->count;
    }

    public function render(): Node
    {
        return (
            <button onClick={{ increment }}>
                Clicked {{ count }} times
            </button>
        );
    }
}
```

### Methods That Phem Calls for You

Phem calls up to three methods of a class component, in this order:

- **`__construct()`** gets services. Components are Symfony services, so the constructor is autowired.
- **`mount()`** (optional) sets the first values from props and services. It runs when there's no state yet, so usually once, before the first render. A component without `#[State]` runs it before every render.
- **`render()`** (required) returns the markup. It should only read properties, so keep services and queries out of it.

`mount` and `render` are reserved names, so you can't use them as handlers. Name a handler anything else, like `increment()` above.

## Event Handlers Run on the Server

`increment()` is PHP, so it can't run in the browser. Each click is a round trip instead:

1. The browser sends the event and the component's signed state to the server.
2. The server rebuilds the component from that state and runs `increment()`.
3. The server renders what can change and sends back only the HTML that changed.
4. The browser morphs the page in place, so focus and scroll position don't move.

Think of the state as a sealed envelope the browser carries between requests. The server's signature means the browser can't change what's inside, and the server doesn't need a session to remember anything.

> [!WARNING]
> State is for the UI. The browser can replay an older envelope, so keep limits and security decisions in the database or the session. See [Treat state as UI state, not trusted data](principles.md#treat-state-as-ui-state-not-trusted-data).

## Symfony Does Everything Else

Phem adds components to Symfony and leaves the rest of the framework alone. You inject repositories and services through the constructor, and use security (`#[IsGranted]`), forms, validation and Doctrine as you would in a controller.

```php
#[IsGranted('ROLE_ADMIN')]
#[Page('/admin/users')]
final class UsersPage
{
    /** @var list<User> */
    private array $users = [];

    public function __construct(
        private readonly UserRepository $repository,
    ) {
    }

    public function mount(): void
    {
        $this->users = $this->repository->findAll();
    }

    public function render(): Node
    {
        return (
            <Document title="Users">
                <ul>
                    {% for user in users %}
                        <li key={{ user.id }}>{{ user.email }}</li>
                    {% endfor %}
                </ul>
            </Document>
        );
    }
}
```

Only administrators can open this page. The constructor gets the repository, `mount()` loads the users, and `render()` only reads them. Phem relies on that split to skip work (see [Keep `render()` pure](components.md#keep-render-pure)).

## What Phem Doesn't Do

Phem is built for server-rendered Symfony apps, and that sets its limits:

- **Instant browser-side behavior.** Every event is a round trip, so an animation or a drag belongs in a Stimulus controller.
- **Rich objects in state.** State holds JSON values, backed enums, and plain objects the Serializer can encode. A service, an entity, or a closure can't be state.
- **Single-page apps.** Phem renders pages on the server. It isn't a SPA framework.

## Next Steps

- [Create your first Phem app](quickstart.md) in a new Symfony project.
- [Build a task list](tutorial.md), one idea at a time.
