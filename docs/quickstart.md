# Create Your First Phem App

Build a Symfony page with two counters. Click either button to see its count change independently, then edit the component and watch both buttons update.

## Before You Begin

Install [Symfony CLI](https://symfony.com/download), PHP 8.4 or later and [Composer](https://getcomposer.org). If you already have a Symfony app, follow the [installation guide](installation.md).

## Create the App and Install Phem

Create a Symfony web app and install `phem/phem`.

```sh
symfony new my-app --webapp
cd my-app
composer require phem/phem
```

When Symfony Flex asks to run the Phem recipe, answer `y`. Run the remaining commands from `my-app/`.

You should now have a home page in `src/Ui/HomePage.phem` and a shared layout in `src/Ui/Layout/Document.phem`. If those files are missing, [install the skipped recipe](installation.md#when-flex-skips-the-recipe).

## Start the Dev Server

```sh
symfony serve
```

Open the app URL printed by `symfony serve` (usually `https://127.0.0.1:8000`). You should see **Hello, World!**

Leave the server running. The recipe adds a watcher to `.symfony.local.yaml` that downloads the compiler on first use and rebuilds your `.phem` files whenever you save.

## Look at the Document and the Home Page

Open the two files Flex created. The layout is shared across pages, and the home page supplies the content for `/`.

### The HTML Document

In `src/Ui/Layout/Document.phem`, look for two lines.

- `{{ importmap('app') }}` loads `assets/app.js`, which starts Phem's Stimulus controller.
- `<Root>{{ children }}</Root>` wraps the content of each page. Phem listens for events inside `<Root>`.

You can leave this file as it is. See [how the document works](pages.md#wrap-the-pages-in-a-document) for the full example.

### The Home Page

In `src/Ui/HomePage.phem`, `#[Page('/')]` maps `HomePage()` to `/`. The heading inside `<Document title="World">` becomes the page content, and `World` is the browser tab's title.

## Add a Counter

Create `src/Ui/Counter.phem`. Use a class so each button can remember its count between clicks.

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

`#[State]` tells Phem to keep `$count` between events. When you click the button, Phem runs `increment()` on the server and displays the new count.

## Put Two Counters on the Page

Replace `src/Ui/HomePage.phem` with the code below. Both files use the `App\Ui` namespace, so you can use `<Counter />` without an import.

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

Save both files. Two buttons should appear without a reload. Click the first three times and the second twice. You should see **Clicked 3 times** and **Clicked 2 times**. Each `<Counter />` has its own state.

Now change `Clicked` to `Pressed` in `Counter.phem` and save. [Hot reload](hot-reload.md) updates both labels and keeps both counts.

If the page doesn't update, check the terminal for a file and line number. The watcher keeps the last successful build until you fix the error. You can also run `symfony server:log` in another terminal.

## Next Steps

[Build a task list](tutorial.md) to connect a checkbox, a form and a counter. For more on the code you just wrote, see [component state](components.md) and [event handlers](events.md).
