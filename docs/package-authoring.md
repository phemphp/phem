# Make a Component Package

A Composer package can ship `.phem` components, like a UI kit with its own theme. Apps install it and use the components as their own. To use a package in your app, see [Use and customize component packages](packages.md).

## Declare the Components in composer.json

Put the `.phem` files in `src/Ui`, point `extra.phem.source` to that directory, require `phem/phem`, and autoload `src/` with PSR-4:

```json
{
    "name": "acme/ui",
    "type": "library",
    "require": {
        "phem/phem": "^0.3"
    },
    "autoload": {
        "psr-4": {
            "Acme\\": "src/"
        }
    },
    "extra": {
        "phem": {
            "source": "src/Ui"
        }
    }
}
```

A typical package looks like this:

```text
acme-ui/
├── assets/                CSS and Stimulus controllers (optional)
├── src/
│   ├── Ui/                the components (extra.phem.source)
│   │   ├── Badge.phem     namespace Acme\Ui
│   │   ├── Button.phem
│   │   └── Variant.php    a plain PHP class next to the components
│   └── AcmeUiBundle.php   only if the package changes the app's config
├── tests/
│   ├── app/src/           a test app that uses the package
│   └── Kernel.php         the test kernel (see "Test a Package")
└── composer.json
```

Namespaces follow directories, as in PSR-4: `src/Ui/Badge.phem` is in `Acme\Ui`. The app's `phemc build` compiles the `.phem` files, so they don't need the autoloader. The autoloader is for the package's other PHP classes, like an enum or a service. `phemc` only reads `.phem` files, so `.php` files can sit next to them.

The package doesn't need to be a Symfony bundle: `phemc` finds the components through `extra.phem.source`, and the app's `PhemBundle` renders them. Keep `"type": "library"` unless the package has to change the app's configuration (see [Add a Bundle to a Package](#add-a-bundle-to-a-package)).

Once an app runs `composer require acme/ui`, its pages can use the components:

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

## Write Components That Apps Can Customize

Apps customize package components in three ways, and each one depends on a choice you make:

- **Extra classes.** Wrap the default classes in `classes()`, so `<Button className="w-full" />` adds to them instead of replacing them. See [Merge of classes](syntax.md#merge-of-classes).
- **Another element.** Take the tag as a prop and render `<Dynamic tag={{ tag }}>`, so a `Button` can render as a link. See [Dynamic element](syntax.md#dynamic-element).
- **Replacement.** An app can replace any of your components everywhere, including inside your other components. Don't make classes `final`, so an app can extend one in its replacement. See [Replace a component of a package](packages.md#replace-a-component-of-a-package).

## Add Variants to a Component

A variant like `primary` or `outline` is just a backed enum prop (see [Enum props](syntax.md#enum-props)). Give each case its classes in an enum method:

```php
// vendor/acme/ui/src/Ui/Button.phem
namespace Acme\Ui;

enum Variant: string
{
    case Primary = 'primary';
    case Outline = 'outline';

    public function classes(): string
    {
        return match ($this) {
            self::Primary => 'bg-blue-500 text-white',
            self::Outline => 'border border-blue-500 text-blue-500',
        };
    }
}
```

Pass the variant's classes to `classes()` along with the base classes:

```php
#[Component]
function Button(string $label, Variant $variant = Variant::Primary, mixed ...$rest): Node
{
    return <button className={{ classes('px-4 py-2', variant.classes()) }} {{ ...rest }}>{{ label }}</button>;
}
```

An app picks a variant and can still add its own class:

```php
<Button label="Save" variant="outline" className="w-full" />
```

```html
<button class="px-4 py-2 border border-blue-500 text-blue-500 w-full">Save</button>
```

`phemc` checks literal prop values, so `variant="big"` is E018. With the [Tailwind class merger](styling.md#merge-tailwind-classes), a caller's class replaces a variant class from the same group: `className="border-red-500"` on the outline button drops `border-blue-500`.

> [!WARNING]
> Write full class names in the source (`'bg-blue-500'`, not `'bg-'.$color`). Tailwind scans the source files, so it can't find a class built at runtime.

### Combine the Variants of Two Axes

With two enum props, some classes only apply to a combination, like bold text for a `danger` badge in the `lg` size. A `match` on one enum can't express that. Use `Phem\variants()`, which works like cva: base classes, classes for each value of each axis, and compound variants.

Put the recipe in a method of the main enum, and pass the other props as arguments:

```php
// vendor/acme/ui/src/Ui/Badge.phem
namespace Acme\Ui;

use Phem\ClassList;

use function Phem\variants;

enum Tone: string
{
    case Info = 'info';
    case Danger = 'danger';

    public function classes(Size $size): ClassList
    {
        static $recipe = variants(
            base: 'rounded',
            variants: [
                'tone' => ['info' => 'bg-blue-100 text-blue-800', 'danger' => 'bg-red-100 text-red-800'],
                'size' => ['sm' => 'px-2 text-xs', 'lg' => 'px-3 text-sm'],
            ],
            compound: [
                [['tone' => Tone::Danger, 'size' => Size::Lg], 'font-bold'],
            ],
        );

        return $recipe->apply(tone: $this, size: $size);
    }
}

enum Size: string
{
    case Sm = 'sm';
    case Lg = 'lg';
}

#[Component]
function Badge(string $label, Tone $tone = Tone::Info, Size $size = Size::Sm, mixed ...$rest): Node
{
    return <span className={{ tone.classes(size) }} {{ ...rest }}>{{ label }}</span>;
}
```

```php
<Badge label="Failed" tone="danger" size="lg" className="ml-2" />
<Badge label="New" />
```

```html
<span class="rounded bg-red-100 text-red-800 px-3 text-sm font-bold ml-2">Failed</span>
<span class="rounded bg-blue-100 text-blue-800 px-2 text-xs">New</span>
```

The `static` variable builds the recipe once instead of for every badge. The enums are still the props, so `phemc` still checks their values (E018), and the PHP defaults act as the default variants.

How `apply()` behaves:

- **Order.** Base classes first, then each axis in recipe order, then each matching compound variant.
- **Keys.** A backed enum uses its value, a pure enum its name, and a bool `'true'` or `'false'`. A `null` axis adds nothing.
- **Compound variants.** Each one is a `[conditions, classes]` pair, and matches when all conditions match. A condition can list several values: `['tone' => [Tone::Info, Tone::Danger]]`.
- **Result.** A `ClassList`, so the caller's `className` merges into it like with `classes()`.
- **Strict.** An axis or value that isn't in the recipe throws, so a new enum case you forgot to add fails on the first render instead of losing its classes silently. Give a value with no classes an empty string: `'md' => ''`.

For a single axis, the enum method from the previous section is simpler.

## Support Controlled and Uncontrolled State

A package component often keeps a value in its `#[State]`, like the active tab of `Tabs`. Some apps only want to set the starting value; others want to own the value in their own state. Support both with two props:

- **`defaultValue`** (uncontrolled): copied to the state in `mount()`, then the component manages it.
- **`value` with an `onChange` closure** (controlled): the parent owns the value, and the component only calls `onChange`.

```php
// vendor/acme/ui/src/Ui/Tabs.phem
namespace Acme\Ui;

#[Component]
class Tabs
{
    /** @var list<string> */
    #[Prop] public array $names = [];
    #[Prop] public ?string $value = null;
    #[Prop] public ?string $defaultValue = null;
    #[Prop] public ?Closure $onChange = null;
    #[State] public string $active = '';

    public function mount(): void
    {
        $this->active = $this->defaultValue ?? $this->names[0] ?? '';
    }
```

The handler changes `active` only when `value` is `null`, and always calls `onChange`. `render()` shows `value ?? active`:

```php
    public function select(string $name): void
    {
        if (null === $this->value) {
            $this->active = $name;
        }

        if (null !== $this->onChange) {
            ($this->onChange)($name);
        }
    }

    public function render(): Node
    {
        $current = $this->value ?? $this->active;

        return (
            <div role="tablist">
                {% for name in names %}
                    <button key={{ name }} role="tab" aria-selected={{ name == current }} onClick={{ select(name) }}>{{ name }}</button>
                {% endfor %}
            </div>
        );
    }
}
```

An app can use both modes on the same page:

```php
#[Page('/settings')]
final class SettingsPage
{
    #[State] public string $tab = 'general';

    public function show(string $name): void
    {
        $this->tab = $name;
    }

    public function render(): Node
    {
        return (
            <Document title="Settings">
                <Tabs names={{ ['general', 'security'] }} defaultValue="security" />
                <Tabs names={{ ['general', 'security'] }} value={{ tab }} onChange={{ show }} />
                <p>{{ tab }}</p>
            </Document>
        );
    }
}
```

Clicking "security" in the second `Tabs` runs `select('security')`, which calls the page's `show('security')`. The page renders again, and the second `Tabs` receives the new `value`. This needs no special feature: any component whose state changed renders again after an event. A controlled component without `onChange` is read-only.

## Ship Pages in a Package

A package can declare `#[Page]` pages, but they only become routes when an app imports them (see [Import the pages of a package](packages.md#import-the-pages-of-a-package)). A package page can't import the app's `Document`, so give it a layout component with a default document and a `<Root>`:

```php
#[Component]
function Layout(?Html $children = null): Node
{
    return (
        <html lang="en">
            <head>
                <title>Acme UI</title>
            </head>
            <body>
                <Root>{{ children }}</Root>
            </body>
        </html>
    );
}

#[Page('/gallery')]
function GalleryPage(): Node
{
    return (
        <Layout>
            <Badge label="New" />
        </Layout>
    );
}
```

The app can replace `Layout` with a component that renders its own `Document`.

Only the app has error pages, so `#[ErrorPage]` in a package is E060. Ship the error content as a component and let the app render it.

## Share Behavior Between Theme Packages

Two theme packages, like `acme/ui-tailwind` and `acme/ui-shadcn`, can share props, state, handlers and `#[Provide]`. Put abstract classes, with no `#[Component]` and no `render()`, in a base package:

```php
// vendor/acme/ui-base/src/UiBase/AbstractTabs.phem
namespace Acme\UiBase;

#[Provide]
abstract class AbstractTabs
{
    #[State] public string $active = '';
    #[Prop] public ?Html $children = null;

    public function select(string $name): void
    {
        $this->active = $name;
    }
}
```

Each theme extends the base class, adds `#[Component]`, and implements `render()`. Context consumers declare the base type, so they work with every theme:

```php
// vendor/acme/ui-tailwind/src/Ui/Tabs.phem
namespace Acme\Ui;

use Acme\UiBase\AbstractTabs;

#[Component]
class Tabs extends AbstractTabs
{
    public function render(): Node
    {
        return <div role="tablist" className={{ classes('flex gap-2') }}>{{ children }}</div>;
    }
}

#[Component]
function Tab(string $name, #[Context] AbstractTabs $tabs, ?Html $children = null): Node
{
    return (
        <button role="tab" aria-selected={{ tabs.active == name }} onClick={{ tabs.select(name) }}>
            {{ children }}
        </button>
    );
}
```

`#[Provide]` on a parent class applies to its children: Phem checks the parents, even though PHP doesn't inherit attributes. `#[Component]` isn't inherited, so the base class isn't a component. Putting `#[Component]` on an abstract class is E045, and a tag of the base class is E010. Leave theme classes non-`final` so an app can extend one and replace the original.

### Let Apps Switch Themes

Give each theme's components the same names (`Acme\Ui\Tabs`), so the app's imports don't change. Each theme declares a Composer `conflict` with the others, and can `provide` a virtual package for packages that need some theme:

```json
{
    "name": "acme/ui-tailwind",
    "require": { "acme/ui-base": "^1.0" },
    "conflict": { "acme/ui-shadcn": "*" },
    "provide": { "acme/ui-theme": "1.0" },
    "autoload": { "psr-4": { "Acme\\": "src/" } },
    "extra": { "phem": { "source": "src/Ui" } }
}
```

`composer require acme/ui-shadcn` then removes `acme/ui-tailwind`. If two themes end up installed anyway, `phemc` reports the duplicate components (E014).

## Ship CSS and Stimulus Controllers

Phem has no CSS feature for packages. Styles go through the app's Tailwind build, and Stimulus controllers use the Symfony UX format.

For styles, keep the classes in the `.phem` sources, and put theme tokens (CSS variables and an `@theme` block, as shadcn does) in a CSS file like `assets/theme.css`. The app adds both to its build, as shown in [Add a package to your Tailwind build](packages.md#add-a-package-to-your-tailwind-build).

> [!WARNING]
> Don't ship Tailwind CSS through the Symfony UX `autoimport`, the way `@phem/phem` ships `phem.css`. That file skips the app's Tailwind build. Use `autoimport` only for plain CSS.

For Stimulus controllers, add the `symfony-ux` keyword to `composer.json` and an `assets/package.json` with a `symfony.controllers` key. Flex then adds them to the app's `assets/controllers.json`:

```json
{
    "name": "@acme/ui",
    "symfony": {
        "controllers": {
            "combobox": {
                "main": "dist/combobox_controller.js",
                "fetch": "lazy",
                "enabled": true
            }
        }
    }
}
```

## Add a Bundle to a Package

A package only needs a bundle if it has to change the app's configuration, since only a bundle can prepend configuration or register services. For example, a package with styles in `assets/` needs a bundle to add that directory to AssetMapper. The components work the same either way.

Set `"type": "symfony-bundle"` in `composer.json`, so Flex adds the bundle to `config/bundles.php`. Put the bundle class in `src/`, outside `src/Ui`:

```php
// src/AcmeUiBundle.php
namespace Acme;

use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

class AcmeUiBundle extends AbstractBundle
{
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!interface_exists(AssetMapperInterface::class)) {
            return;
        }

        $builder->prependExtensionConfig('framework', [
            'asset_mapper' => [
                'paths' => [$this->getPath().'/assets' => '@acme/ui'],
            ],
        ]);
    }
}
```

Because the class is in `src/`, `getPath()` returns the package root. The app then loads the styles from the `@acme/ui/ui.css` logical path.

Require `symfony/config`, `symfony/dependency-injection` and `symfony/http-kernel`, and put `symfony/asset-mapper` in `suggest`, since the bundle only uses it when the app has it.

## Help Coding Agents Use the Components

Coding agents learn a package's components through `phemc components`, `phemc examples` and `phemc search` (see [Command reference](ai-agents.md#command-reference)). These read the installed sources in `vendor/`, so the agent always sees the installed version's API. Here's what feeds them:

- **Docblocks.** A component's docblock is its API doc. The first paragraph is a one-sentence summary; the rest says when and how to use it. Each prop gets a one-sentence description: the docblock of its `#[Prop]` property in a class, or its `@param` tag in the docblock of a function component (`@param bool $disabled The user can't press the button.`). `phemc components` shows the first sentence, and a class that extends another component inherits the descriptions with the props. Real types, defaults and enums (for closed lists) all show up in the catalog.
- **Families.** Put a root and its parts in one file named after the root (`Dialog.phem`). Parts that take a `#[Context]` of the root or another part show up as the root's anatomy.
- **Aliases.** List other names in an `@aliases` tag, so a search for `modal` finds `Dialog`.
- **Examples.** Put examples of real use cases in the directory that `extra.phem.examples` points to.
- **Guide.** Put what an agent must know about the whole package (naming rules, install steps) in the Markdown file that `extra.phem.guide` points to.

```json
{
    "extra": {
        "phem": {
            "source": "src/Ui",
            "examples": "examples",
            "guide": "README.md"
        }
    }
}
```

```php
/**
 * A modal dialog.
 *
 * The popup is a native `<dialog>`, so it needs no portal.
 *
 * @aliases modal, lightbox
 */
#[Component, Provide]
class Dialog
{
    /** The dialog is open on the first render. */
    #[Prop] public bool $defaultOpen = false;
}
```

An example is a `#[Component]` function or class in a `.phem` file of the examples directory, one file per family. Its docblock summary is its title. A component that other examples use (an icon, a demo part) counts as a helper, not an example. `phemc examples <key>` prints a complete file: the `use` statements, the constants and classes the example needs, the example, and its helpers.

```php
// examples/Dialog.phem
namespace Acme\Ui\Examples;

/**
 * Dialog with a form.
 *
 * Use it to edit a record without a page change.
 */
#[Component]
function DialogFormDemo(): Node
{
    return (
        <Dialog title="Edit">
            <DialogTrigger>Edit profile</DialogTrigger>
            <DialogPopup>…</DialogPopup>
        </Dialog>
    );
}
```

`phemc build` never compiles the examples into an app. A demo app of the package compiles them with `phemc build src --examples-of acme/ui`. Keep the examples and the guide in the Composer dist (not in `export-ignore`), because agents read them from `vendor/`. `examples` and `guide` are relative paths in the package. A missing or absolute path is an error.

The guide is also a doc for `phemc docs`: `phemc docs acme/ui` shows it, and `phemc docs acme/ui#naming` shows one section. `phemc components` lists the section keys.

## Test a Package

A package has no app, so its tests run against a small test app in `tests/app/src` with the pages and components the tests need. Extend `Phem\Test\TestKernel` and point PHPUnit to it:

```php
// tests/Kernel.php
namespace Acme\Ui\Tests;

final class Kernel extends \Phem\Test\TestKernel
{
}
```

```xml
<!-- phpunit.xml.dist -->
<php>
    <server name="KERNEL_CLASS" value="Acme\Ui\Tests\Kernel"/>
</php>
```

Then write tests with `InteractsWithPhem`, as in an app (see [Test components and pages](testing.md)):

```php
final class BadgeTest extends KernelTestCase
{
    use InteractsWithPhem;

    public function testTheBadgeShowsItsLabel(): void
    {
        $this->mount('Acme\Ui\Badge', ['label' => 'New'])->assertSee('New');
    }
}
```

When the kernel boots, it compiles the test app with `phemc` once per test run, along with the package itself (as an app would see it, so its pages need a route import). It finds `phemc` in `PHEMC_BIN`, `vendor/bin/phemc` or the `PATH`, and skips the test if there's none. The project dir is the package root.

The kernel registers FrameworkBundle, TwigBundle, StimulusBundle and PhemBundle, with `framework.test` and the `routing.controllers` routes. To customize it, override these methods (call the parent where there is one):

| Method | Use it to |
|---|---|
| `registerBundles()`, `configureContainer()`, `configureRoutes()` | add bundles, config or routes |
| `sourceDir()` | use another test app directory |
| `buildDir()` | change the `phemc` output directory (default `var/phem`, also the `phem.build_dir` option) |
| `examplesOf()` | also compile the [examples](#help-coding-agents-use-the-components) of packages, like `--examples-of`. Return package names, e.g. `['acme/ui']` |

### Check the Package in CI

In CI, run `vendor/bin/phemc check tests/app/src`. A package without a test app can run the same command: when the source dir doesn't exist in a package, `phemc` compiles just the package root. (In an app, a missing source dir is an error.)

Check the examples and search quality too, so examples can't go stale and a new component can't push an old one out of search results:

```sh
vendor/bin/phemc check tests/app/src --examples-of acme/ui
vendor/bin/phemc search --eval tests/retrieval.yaml
```

The eval file lists prompts of real tasks and the keys they must find (see [Command reference](ai-agents.md#command-reference)). The command exits with code 1 when a key isn't in the top 20.
