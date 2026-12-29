# My App

A Symfony app with [Phem](https://phem.dev), [Tailwind CSS](https://tailwindcss.com) and the Phem components.

```sh
composer dev
```

Open the address that it prints. Save a file, and the open pages update. If you use the Symfony CLI, `symfony serve` works too.

| Command | What it does |
|---|---|
| `composer dev` | Starts the app. Add a port to choose it: `composer dev 8080` |
| `composer test` | Checks the `.phem` files and runs the tests |

## Where Things Are

| Path | What you'll find |
|---|---|
| `src/Ui/HomePage.phem` | The page at `/` |
| `src/Ui/Layout/Document.phem` | The HTML around every page |
| `src/Ui/Shop/`, `src/Shop/` | The example: the product cards and the cart |
| `assets/styles/app.css` | Tailwind and your theme |
| `tests/` | The tests of the page |

## Remove the Example

1. Delete `src/Shop/`, `src/Ui/Shop/`, `src/Ui/NextSteps.phem` and `tests/Ui/HomePageTest.php`.
2. Delete the `<CartCount />` line and its `use` line from `src/Ui/Layout/Document.phem`.
3. Put your own page in `src/Ui/HomePage.phem`.

Next, [build a task list](https://phem.dev/tutorial/) or [look at the components](https://phem.dev/ui/).
