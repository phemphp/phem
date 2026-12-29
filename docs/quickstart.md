# Create Your First Phem App

Create an app that runs right away, watch one click update three components, then write a component of your own.

## Before You Begin

You need PHP 8.4 or later and [Composer](https://getcomposer.org). If you already have a Symfony app, follow the [installation guide](installation.md).

## Create the App

```sh
composer create-project phem/starter my-app
```

Composer installs a Symfony app with Phem, Tailwind CSS and the [Phem components](ui.md), then starts it. Open the address that it prints, usually `http://127.0.0.1:8000`. You should see **Your Phem app is running**.

Leave it running. It compiles your `.phem` files and your CSS whenever you save, and updates the open pages. Press **Ctrl+C** to stop it. To start it again, run this command from `my-app/`.

```sh
composer dev
```

If you use the [Symfony CLI](https://symfony.com/download), `symfony serve` does the same over HTTPS.

## See One Click Update Three Components

Click **Add to cart** on a product. Its button, the cart below and the counter at the top all change, and the browser sent one request.

The three components don't know each other. In `src/Ui/Shop/ProductCard.phem`, the click runs `add()`:

```php
public function add(Cart $cart, EventDispatcherInterface $events): void
{
    $cart->add($this->product);
    $events->dispatch(new CartChanged());
}
```

Every component with `#[On(CartChanged::class)]` renders again with the new cart. See [how components listen to events](events.md#update-other-components-with-events).

## Make a Mistake

Open `src/Ui/HomePage.phem`, change `product=` to `prodct=` and save. The terminal shows the line:

```text
  x `<ProductCard>` has no prop `prodct`
    ,-[src/Ui/HomePage.phem:26:58]
 25 |                 {% for product in products %}
 26 |                     <ProductCard key={{ product.value }} prodct={{ product }} />
    :                                                          ^^^^^^
 27 |                 {% endfor %}
    `----
  help: its props are: product
```

The page keeps the last version that works. Fix the name, save, and the page updates. Your [editor](editors.md) can show the same errors as you type.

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

Replace `src/Ui/HomePage.phem` with the code below. It takes the place of the shop, so delete the test of the shop too, `tests/Ui/HomePageTest.php`. Both files use the `App\Ui` namespace, so you can use `<Counter />` without an import.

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

The code of the shop is in `src/Shop/` and `src/Ui/Shop/`. The `README.md` of your app lists what to delete when you don't need it any more.

## Next Steps

[Build a task list](tutorial.md) to connect a checkbox, a form and a counter. For more on the code you just wrote, see [component state](components.md) and [event handlers](events.md).
