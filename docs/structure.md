# Organize Your Project

Keep each page next to the components it uses. In a typical Symfony app, that means one folder per feature under `src/Ui/`.

## Project Layout

By default, `phemc` reads `.phem` files from `src/` and writes compiled files to `var/phem/`. A project that uses FrankenPHP might look like this.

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

Your PHP classes and `.phem` files share the same source directory.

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

The directory names are conventions. Phem finds `#[Page]` functions and classes anywhere under the source root. See [how to wrap pages in a document](pages.md#wrap-the-pages-in-a-document) and [how Symfony loads page routes](pages.md#load-the-routes-of-the-pages).

## Organize the UI

Group pages by feature, such as scientists, administration or checkout. Match the namespace to the directory. For example, `src/Ui/Scientist/` maps to `App\Ui\Scientist`.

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

- End page names with `Page`. Keep `HomePage` in `src/Ui/` and put `ScientistPage` in `src/Ui/Scientist/`.
- Give components short names like `ScientistCard`. Keep them alongside the pages that use them.
- Put the shared `Document` in `src/Ui/Layout/` and reusable components like `Badge` in `src/Ui/Common/`.
- Split a large feature into smaller directories as it grows, as in `Admin/User/`.

`ScientistPage` can use `ScientistCard` directly because they share a namespace. It imports `Document` from `App\Ui\Layout`.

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
