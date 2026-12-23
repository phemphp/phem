# Understand Phem in Five Ideas

With Phem, you can build interactive Symfony pages in PHP and Twig. A button can call a PHP method and show the result without reloading the page.

## A `.phem` File Is PHP With Markup in It

Write a component's PHP and markup in the same `.phem` file. This one greets someone by name.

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

`Greeting` takes one input, called a *prop*. Pass `name="Ada"` and Twig replaces `{{ name }}` with `Ada`. The result is `<p>Hello, Ada!</p>`.

At build time, [`phemc`](compiler.md) checks your `.phem` files and converts them to PHP and Twig. If it finds an error, it points to the line in your source file.

## A Page Is a Component With a URL

Use `#[Page]` to give a component a Symfony route. Here's how to show the greeting at `/hello`.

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

Open `/hello` and you'll see **Hello, Ada!** with **Hello** as the page title. Your app's [`Document` component](pages.md#wrap-the-pages-in-a-document) supplies the `<html>`, `<head>` and `<body>` that all your pages share.

By convention, [put components in `src/Ui/`](structure.md#organize-the-ui) and end page names with `Page`.

## A Component Is a Function or a Class

A function is enough for `Greeting` because its parent supplies the name. A counter needs to remember how many times you've clicked it. Use a class and mark the value you want to keep with `#[State]`.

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

When Phem creates a class component, each method has a specific job.

1. In `__construct()`, ask Symfony for any services you need.
2. In `mount()`, set initial values from props or services. Phem calls it when there's no saved state. For a component without `#[State]`, that means every render.
3. In `render()`, return the markup using the values you've prepared.

Only `render()` is required. Phem reserves `mount` and `render`, so give event handlers their own names, like `increment`.

## Event Handlers Run on the Server

When you click the counter, `onClick={{ increment }}` tells Phem which method to run.

1. The browser sends the click and the page's signed state to Symfony.
2. Phem restores `$count` and calls `increment()`.
3. The server renders the counter again and sends back the updated HTML and state.
4. The browser updates the button in place. The rest of the page stays put.

The browser remembers the count between clicks, so Phem doesn't need a session to store it.

> [!WARNING]
> The signature lets Phem detect edits to the state. Users can still read it and send back an older copy. [Keep limits and permissions on the server](principles.md#treat-state-as-ui-state-not-trusted-data).

## Symfony Does Everything Else

Use the same services, security checks, forms and validation you use in a Symfony controller. For example, an admin page can load its users from a Doctrine repository.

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

`#[IsGranted]` restricts the page to administrators. Symfony injects `UserRepository`, `mount()` fetches the users, and [`render()`](components.md#keep-render-pure) displays them without running another query.

## What Phem Doesn't Do

- Phem renders pages on the server. For interactions that need an immediate response, like dragging a row, use [a Stimulus controller](client-side.md).
- [Component state](components.md#store-only-json-values-in-the-state) can hold JSON values, backed enums and serializable drafts. Keep services, Doctrine entities and closures out of it.

## Next Steps

- [Create your first Phem app](quickstart.md) in a new Symfony project.
- [Build a task list](tutorial.md) with checkboxes, a form and tests.
