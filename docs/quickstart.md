# Create Your First Phem App

In about 10 minutes, you'll create a Symfony app, install Phem, and add a counter button to its home page. You'll end up with a dev server that recompiles your `.phem` files every time you save.

## Before You Begin

You need:

- **[Symfony CLI](https://symfony.com/download)** to create the app and run the dev server
- **PHP 8.4 or later**
- **[Composer](https://getcomposer.org)** to install Phem

## Create the App and Install Phem

Create a Symfony web app and add the `phem/phem` package:

```sh
symfony new my-app --webapp
cd my-app
composer require phem/phem
```

Flex asks before it runs the Phem recipe, because the recipe lives in the Flex "contrib" repository. Answer `y`. Run the rest of the commands in this guide from `my-app/`.

The recipe configures everything, so there's no config file or routes file to write. It adds a home page and the HTML document that wraps every page:

```text
my-app/
├── src/
│   └── Ui/
│       ├── Layout/
│       │   └── Document.phem   the HTML document of every page
│       └── HomePage.phem       the page at /
└── .symfony.local.yaml         runs the phemc watcher with the server
```

> [!TIP]
> If Composer didn't ask about the recipe, Flex skipped it. Allow contrib recipes and install it again:
>
> ```sh
> composer config extra.symfony.allow-contrib true
> composer recipes:install phem/phem --force
> ```

## Start the Dev Server

```sh
symfony serve
```

Besides serving the app, `symfony serve` runs `phemc`, the Phem compiler, in watch mode. On the first start, the watcher downloads `phemc` and compiles your `.phem` files:

```text
[phemc] Downloading phemc v0.3.1 (phemc-mac-arm64)...
[phemc] phemc: compiled 2 file(s), 2 template(s), 1 page(s); 7 file(s) changed, 0 warning(s) in 7 ms
[phemc] phem: compiled 2 template(s) into the Twig cache in 32 ms
[phemc] phem: dumped the router cache in 9 ms
[phemc] phemc: hot reload at http://127.0.0.1:53817/5f0c9a3e2b7d41c8a6e0f1b2c3d4e5e1
[phemc] phemc: watching 1 source dir(s), 1 code dir(s) and 1 asset dir(s) for changes
```

Open the URL that `symfony serve` prints (`https://127.0.0.1:8000` by default). You'll see "Hello, World!". Leave the server running.

## Look at the Document and the Home Page

The recipe gave you two components. Open them to see how a page fits together.

### The HTML Document

`src/Ui/Layout/Document.phem` holds the `<html>`, `<head>` and `<body>` that every page renders into:

```php title="src/Ui/Layout/Document.phem"
<?phem

namespace App\Ui\Layout;

use Phem\Attribute\Component;
use Phem\{Head, Html, Node, Root};

#[Component]
function Document(Html $children, string $title = 'My app'): Node
{
    return (
        <html>
            <head>
                <meta charset="utf-8" />
                <meta name="viewport" content="width=device-width, initial-scale=1" />
                <Head>
                    <title>{{ title }}</title>
                </Head>
                {{ head() }}
                {{ importmap('app') }}
            </head>
            <body>
                <Root>{{ children }}</Root>
            </body>
        </html>
    );
}
```

Two lines make the page interactive:

- **`<Root>`** marks the part of the page where Phem listens for events like clicks.
- **`{{ importmap('app') }}`** loads `assets/app.js`, which starts the `phem` Stimulus controller in the browser.

Whatever a page puts inside `<Document>` arrives as `children`. A page sets its own title with the `title` prop, `<Document title="World">`, and `{{ head() }}` prints it (see [Wrap the pages in a document](pages.md#wrap-the-pages-in-a-document)).

### The Home Page

A page is a component with a `#[Page]` attribute, and that attribute is its Symfony route. This one has no state, so it's a plain function:

```php title="src/Ui/HomePage.phem"
<?phem

namespace App\Ui;

use Phem\Attribute\Page;
use Phem\Node;

use function App\Ui\Layout\Document;

#[Page('/')]
function HomePage(): Node
{
    return (
        <Document title="World">
            <h1>Hello, World!</h1>
        </Document>
    );
}
```

By convention, page names end with `Page`.

## Add a Counter

A component that remembers something between clicks is a class. Its `#[State]` properties hold the values, and its methods handle events on the server.

Create `src/Ui/Counter.phem`:

```php title="src/Ui/Counter.phem" sandbox="counter"
<?phem

namespace App\Ui;

use Phem\Attribute\{Component, State};
use Phem\Node;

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
            <button type="button" onClick={{ increment }}>
                Clicked {{ count }} times
            </button>
        );
    }
}
```

Clicking the button runs `increment()` on the server, and Phem updates the button with the new count.

## Put Two Counters on the Page

Add the counter to the home page twice. `Counter` is in the same namespace as `HomePage`, so you don't need to import it:

```php title="src/Ui/HomePage.phem" sandbox="counter"
<?phem

namespace App\Ui;

use Phem\Attribute\Page;
use Phem\Node;

use function App\Ui\Layout\Document;

#[Page('/')]
function HomePage(): Node
{
    return (
        <Document title="World">
            <h1>Hello, World!</h1>
            <Counter />
            <Counter />
        </Document>
    );
}
```

Save both files, and the watcher rebuilds:

```text
[phemc] phemc: change detected, rebuilding
[phemc] phemc: compiled 3 file(s), 3 template(s), 1 page(s); 7 file(s) changed, 0 warning(s) in 8 ms
[phemc] phem: compiled 3 template(s) into the Twig cache in 15 ms
[phemc] phem: dumped the router cache in 4 ms
[phemc] phemc: hot reload sent to 1 tab group(s)
```

You don't need to reload: the page in your browser shows the two counters as soon as the build ends. Click the buttons. Each one keeps its own count, because each `<Counter />` has its own state. Change the button's text and save: the page updates again, and the counts stay. See [Hot Reload](hot-reload.md).

If a file has an error, the watcher prints it with the line in your `.phem` file and keeps serving the previous build. To follow the watcher output from another terminal, run `symfony server:log`.

## Next Steps

- [Build a task list](tutorial.md) to learn props, lists, forms and tests step by step.
- [The compiler reference](compiler.md) covers the `phemc` commands, diagnostics and editor support.
- [Deployment](deployment.md) shows how to build for production and package a Docker image.
- [Components and state](components.md) and [Handle events](events.md) go deeper into what you just used.
