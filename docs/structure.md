# Organize Your Project

A Phem project is a regular Symfony app with `.phem` files in its source root. Here's what goes where, and how to arrange your pages and components in `src/Ui/`.

## Project Layout

The compiler only needs a source root (`src/` here), and the bundle only needs the output directory and the routes:

```text
my-app/
├── composer.json        phem/phem, symfony/asset-mapper, symfony/runtime, …
├── .symfony.local.yaml  the phemc worker of `symfony serve`
├── .env                 APP_ENV, APP_SECRET (signs the component state)
├── Caddyfile            FrankenPHP: public/index.php in worker mode
├── bin/console
├── config/
│   ├── bundles.php      FrameworkBundle, TwigBundle, StimulusBundle, PhemBundle
│   ├── packages/        phem.yaml (optional), asset_mapper.yaml
│   ├── routes.yaml      { resource: routing.controllers }
│   └── services.yaml
├── src/                 the source root: .phem files and PHP classes
├── assets/              app.js, bootstrap.js, controllers.json
├── importmap.php        app, @hotwired/stimulus, @hotwired/turbo
├── public/              index.php (Symfony Runtime) and static files
└── var/
    ├── phem/            the phemc output (don't commit)
    └── cache/           the Symfony cache (don't commit)
```

If you use Doctrine, add DoctrineBundle to `config/bundles.php`. You'll need it for transactions, `#[Path]` entities and `#[Broadcast(on: …)]` entity refreshes.

Your PHP classes live in the source root next to the `.phem` files:

```text
src/
├── Kernel.php
├── Model/               optional: Doctrine entities
├── Repository/          services that components get injected
├── DataFixtures/        optional: Doctrine fixtures
└── Ui/                  the pages and their components, by context
    ├── Layout/
    │   └── Document.phem      the HTML document, with a <Root>
    ├── HomePage.phem          #[Page('/')]
    └── Example/
        ├── CounterPage.phem   #[Page('/examples/counter')]
        └── Counter.phem       a component of the page
```

These directories are only a convention. Any class with `#[Page]` and a `render()` method, or any function with `#[Page]`, is a page, in whatever `.phem` file under the source root. For the document component and its `<Root>`, see [The document of the pages](pages.md#wrap-the-pages-in-a-document). For the routes file, see [Route loading](pages.md#load-the-routes-of-the-pages).

## Organize the UI

Put your `.phem` files in `src/Ui/` and group them by context (scientists, admin, checkout), not into `Component/` and `Page/` directories. The namespace follows the directory, so `src/Ui/Scientist/` is `App\Ui\Scientist`:

```text
src/Ui/                      App\Ui
├── Common/                  App\Ui\Common
│   └── Badge.phem
├── Layout/                  App\Ui\Layout
│   └── Document.phem
├── HomePage.phem            #[Page('/')]
├── Scientist/               App\Ui\Scientist
│   ├── ScientistsPage.phem  the list
│   ├── ScientistPage.phem   one scientist
│   ├── ScientistCard.phem   used by both pages
│   └── ScientistFilters.phem
└── Admin/
    └── User/                App\Ui\Admin\User
        ├── EditUserPage.phem
        └── UserForm.phem
```

- **Pages** end with `Page` (`HomePage`, `ScientistPage`) and go in their context's directory. A page without a context, like the home page, stays in `src/Ui/`.
- **A page's components** sit next to the page, in the same namespace. Their names have no suffix (`ScientistCard`, not `ScientistCardComponent`).
- **Common components** used by more than one context, like a button or a badge, go in `src/Ui/Common/`.
- **The layout**, the HTML document that wraps your pages, goes in `src/Ui/Layout/` (`Document`).
- **Subcontexts** get their own directory when a context grows (`src/Ui/Admin/User/`).

Since a page and its components share a namespace, the page uses them without a `use` import. It only imports common and layout components. Here, `ScientistCard` resolves to `App\Ui\Scientist\ScientistCard`, and `Document` comes from `App\Ui\Layout`:

```php
<?phem

namespace App\Ui\Scientist;

use App\Model\Scientist;
use Phem\Attribute\{Page, Path};
use Phem\Node;

use function App\Ui\Layout\Document;

#[Page('/scientists/{id:scientist}')]
final class ScientistPage
{
    #[Path] public Scientist $scientist;

    public function render(): Node
    {
        return (
            <Document title={{ scientist.name }}>
                <ScientistCard scientist={{ scientist }} />
            </Document>
        );
    }
}
```

When a second context starts using one of a page's components, move it to `src/Ui/Common/`.
