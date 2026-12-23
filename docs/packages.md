# Use and Customize Component Packages

Install a component package with Composer and use its tags alongside your own. You can restyle or replace individual components without forking the package.

## Install a Package

This example uses `acme/ui` as the package name. Phem's own [Base UI components](ui.md) are already included in `phem/phem`.

```sh
composer require acme/ui
```

If `symfony serve` is running with `phemc watch`, the watcher compiles the new package automatically. Otherwise, run `vendor/bin/phemc build src`. Import `Badge` like any other function component.

```php
use function Acme\Ui\Badge;

#[Page('/')]
function HomePage(): Node
{
    return (
        <Document title="Home">
            <Badge label="New" />
        </Document>
    );
}
```

For a one-off style change, pass `className` directly, as in `<Button className="w-full" />`. See [how classes merge](syntax.md#merge-of-classes). To share your own components, see [package authoring](package-authoring.md).

## Import the Pages of a Package

To expose a package's pages as routes, import the package by name. The optional prefix below puts its pages under `/ui`.

```yaml
# config/routes/acme_ui.yaml
acme_ui:
    resource: acme/ui
    type: phem
    prefix: /ui
```

Routes appear after the next build. If the package name is wrong, the error message lists the installed packages that provide pages.

### Render Package Pages in Your Document

A package page uses its own layout. Replace that layout with a component that wraps the page in your app's `Document`.

```php
use Acme\Ui\Layout;

#[Component(replaces: Layout::class)]
function PackageLayout(?Html $children = null): Node
{
    return (
        <Document title="Acme">
            {{ children }}
        </Document>
    );
}
```

## Replace a Component of a Package

Add `#[Component(replaces: ...)]` to a component of your app. Every tag of the original then renders your replacement, in your app and inside every package's components and pages. Inside the replacement, a tag of the original still means the original, so the replacement can wrap it.

Take this package, where `Notice` uses `Alert`:

```php
// vendor/acme/ui/src/Ui/Alert.phem
namespace Acme\Ui;

#[Component]
function Alert(string $type = 'info', ?Html $children = null): Node
{
    return <div className="alert alert-{{ type }}" role="alert">{{ children }}</div>;
}

#[Component]
function Notice(?Html $children = null): Node
{
    return (
        <section className="notice">
            <Alert type="warning">{{ children }}</Alert>
        </section>
    );
}
```

Your app replaces `Alert` with a version that adds a label and wraps the original:

```php
// src/Ui/Common/Alert.phem
namespace App\Ui\Common;

use Acme\Ui\Alert as UiAlert;

#[Component(replaces: UiAlert::class)]
function Alert(string $type = 'info', ?Html $children = null): Node
{
    $label = 'warning' === $type ? 'Careful' : 'Note';

    return (
        <UiAlert type={{ type }}>
            <strong>{{ label }}</strong>
            {{ children }}
        </UiAlert>
    );
}
```

Now `<Alert>Saved</Alert>` and `<Notice>Read this</Notice>` both render the replacement, including the alert inside `Notice`:

```html
<div class="alert alert-info" role="alert" data-phem-c="phemf06a118edb20">
    <strong>Note</strong>
    Saved
</div>
<section class="notice">
    <div class="alert alert-warning" role="alert" data-phem-c="phem57a1d908ae81">
        <strong>Careful</strong>
        Read this
    </div>
</section>
```

`phemc` rewrites the tags at compile time, so there's no runtime lookup. Set `replaces` to `Name::class` (or the class name as a string). For a function component, import it with `use`, not `use function`. PHP doesn't check that the class exists, in either form, so check the name. A component can't replace itself: `replaces: self::class` is E017.

### Rules for Replacements

`phemc` checks each replacement against the original:

- **Only the app replaces.** `replaces` in a package is E017. Theme packages extend a base package instead (see [Share behavior between theme packages](package-authoring.md#share-behavior-between-theme-packages)).
- **One replacement per component.** A second replacement is E017, and so is replacing a replacement, a page, a built-in component like `<Root>` or `<Suspense>`, or `self::class`. A page can't be a replacement either.
- **Compatible props and slots.** The replacement accepts every prop and slot of the original, or has a rest prop (`mixed ...$rest`), and requires nothing the original doesn't. A `Bound` prop must stay `Bound`. Otherwise it's E016.
- **The original's checks still apply.** An unknown prop on a tag of the original is E011, even if the replacement has a rest prop.
- **Contexts.** Consumers find a provider by type, so a replacement of a provider should extend or wrap the original. If the replacement needs a context that isn't provided above a tag, `phemc` reports E015 at that tag.

A few things follow the replacement automatically. It receives the original's streams (`$streams->toComponent(Counter::class)` refreshes replacements of `Counter` too). `{% phem_component 'Acme\\Ui\\Alert' %}` in a plain Twig template renders the replacement. The profiler shows what each replacement replaces, and in the editor, go to definition on a tag of the original opens the replacement.

## Add a Package to Your Tailwind Build

Tailwind CSS v4 skips files in `.gitignore`, which includes `vendor/`. Add each package's `.phem` directory with `@source`:

```css
/* assets/styles/app.css */
@import "tailwindcss";

@source "../../vendor/acme/ui/src/Ui";
```

The classes live in the `.phem` sources, so Tailwind doesn't need the compiled templates in `var/phem`.

If the package ships its theme (CSS variables and an `@theme` block) in a CSS file, import that too:

```css
/* assets/styles/app.css */
@import "tailwindcss";
@import "../../vendor/acme/ui/assets/theme.css";

@source "../../vendor/acme/ui/src/Ui";
```

Point the Tailwind merger's `css` option to your input CSS (see [Merge Tailwind classes](styling.md#merge-tailwind-classes)). Phem follows relative imports, so it reads the package's theme as well.

Packages ship their Stimulus controllers in the Symfony UX format, so Flex adds them to `assets/controllers.json` when you install the package.

## How phemc Builds Your Packages

`phemc build`, `check` and `watch` compile your app's `.phem` files and those of every installed package together. For how packages are found, where their output goes and how their errors are reported, see [Build the Composer packages](compiler.md#build-the-composer-packages).
