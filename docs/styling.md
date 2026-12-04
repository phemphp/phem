# Style components

Phem renders plain HTML, so you style it with any CSS. This guide shows you how to let a caller add classes to a component, and how to merge Tailwind classes of the same group.

## Merge the classes of the caller

With a spread, a caller’s `className` replaces the classes of the component. Mark the default classes with `classes()` to merge the caller’s classes into them instead:

```php
#[Component]
function Button(?Html $children = null, mixed ...$rest): Node
{
    return (
        <button className={{ classes('px-4 py-2 bg-blue-500') }} {{ ...rest }}>
            {{ children }}
        </button>
    );
}

<Button className="bg-red-500">Delete</Button>
// class="px-4 py-2 bg-red-500" with the Tailwind merger
```

Position decides who wins. `classes()` before the spread sets defaults that the caller can change, and `classes()` after the spread sets classes that the caller can’t remove. `classes()` takes the same inputs as clsx: strings, lists and condition maps (`{'active': isActive}`). A `class` attribute takes a list too: `className={{ ['btn', {'active': isActive}] }}`. In PHP code, call `Phem\classes()`. For the classes of the variants of a component, see [Combine the variants of two axes](package-authoring.md#combine-the-variants-of-two-axes).

`style` doesn’t merge: the last value wins.

## Merge Tailwind classes

The merger of `classes()` is the Tailwind merger (Tailwind CSS v4). It removes the earlier classes of the same group, so `px-2` then `px-4` gives `px-4`, and it removes the duplicates of the other classes. It is on by default, with [tales-from-a-dev/tailwind-merge-php](https://github.com/tales-from-a-dev/tailwind-merge-php), a dependency of phem. Point it to your input CSS:

```yaml
# config/packages/phem.yaml
phem:
    class_merger:
        tailwind:
            css: '%kernel.project_dir%/assets/styles/app.css'
```

The merger only knows the default values of the Tailwind theme. A custom value from your `@theme` isn’t in its group. For example, it puts `text-caption` with the text colors, so a later color removes the size. The `css` option fixes this: Phem reads the `@theme` blocks of the file and its relative imports when the container builds. In production, clear the cache after you change the theme. With no `css` option, Phem reads the theme of the [Base UI components](ui.md) (`assets/ui/theme.css`), so the merger knows `rounded-control`, `rounded-popup` and `shadow-popup`. When your input CSS uses the components, it imports that theme, so the merger reads the names of the two files.

The merger accepts these other options:

- **`prefix`**: the prefix of your Tailwind build (`@import "tailwindcss" prefix(tw);`), without the colon, for example `tw`
- **`cache`**: the id of a PSR-16 cache service for the merged classes, for example `app.psr16_cache`
- **`theme`**: theme names by hand, by theme key, for example `{ text: [caption, price-lg] }`. The names of a key replace the names that Phem reads from the `css` file. Another key than the [valid keys](configuration.md#class-merger) fails the container build

To use your own merger, set `class_merger.service` to the id of a `Phem\Dom\ClassMerger` service, for example `App\Ui\MyClassMerger`. It replaces the Tailwind merger. To only remove the duplicates, set `tailwind: false`.

For the completion of the Tailwind classes in VS Code, see [VS Code](editors.md#vs-code).

## Change the default styles of Phem

The `phem.css` file of the client gives a default look to the error message of a failed event, to the toasts, and to the modal of a `phem:modal` link (see [Client assets](installation.md#client-assets) and [Style the modal](pages.md#style-the-modal)). The toast and modal rules are in `:where()`, so a rule of your CSS overrides them with no extra specificity:

```css
[data-phem-toast] { background: var(--color-ink); border-radius: 0; }
[data-phem-toast][data-type="success"] { background: var(--color-brand); }
```

The other built-in controllers ship no CSS. Style them with their data attributes and CSS variables, such as `[data-open]`, `[data-side]` and `var(--anchor-width)` (see [Learn the conventions](controllers.md#learn-the-conventions)).

A toast part with a `class` attribute gets no default style from `phem.css`: its classes give all the look. Use this for Tailwind. Tailwind puts its utilities in a cascade layer, and a style that is not in a layer always wins over a layer, also with `:where()`:

```html
<template data-phem-toast-target="template">
    <div class="flex gap-3 rounded-none bg-white p-3 shadow data-limited:hidden">
        <div class="flex-1" data-phem-toast-content>
            <strong data-phem-toast-title></strong>
            <p data-phem-toast-description></p>
        </div>
        <button class="px-1" data-phem-toast-close aria-label="Close">×</button>
    </div>
</template>
```

To change the `.phem-error` message, load your CSS after `phem.css`, or use a selector with a higher specificity.
