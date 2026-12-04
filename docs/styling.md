# Style Components

Phem renders plain HTML, so you can style it with any CSS. The two things Phem adds are a way for callers to add classes to your components, and a Tailwind-aware merge so those classes don't fight each other.

## Merge the Classes of the Caller

Wrap a component's default classes in `classes()`, and spread the remaining props after them:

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

The caller's `className` merges into the defaults instead of replacing them. Without `classes()`, the spread would replace the whole `class` attribute.

Position decides who wins. Put `classes()` before the spread for defaults the caller can change, and after the spread for classes the caller can't remove.

`classes()` takes the same inputs as clsx: strings, lists and condition maps like `{'active': isActive}`. A plain `className` accepts a list too: `className={{ ['btn', {'active': isActive}] }}`. In PHP code, call `Phem\classes()`. For components with variants, see [Combine the Variants of Two Axes](package-authoring.md#combine-the-variants-of-two-axes).

`style` doesn't merge: the last value wins.

## Merge Tailwind Classes

By default, `classes()` uses a Tailwind CSS v4 merger ([tales-from-a-dev/tailwind-merge-php](https://github.com/tales-from-a-dev/tailwind-merge-php), installed with Phem). It drops earlier classes from the same group, so `px-2` followed by `px-4` gives `px-4`, and it removes duplicates.

Point it to your input CSS so it knows your theme:

```yaml
# config/packages/phem.yaml
phem:
    class_merger:
        tailwind:
            css: '%kernel.project_dir%/assets/styles/app.css'
```

Out of the box, the merger only knows Tailwind's default theme. A custom name from your `@theme` can land in the wrong group: `text-caption` looks like a text color, so a later color class would remove it. With `css` set, Phem reads the `@theme` blocks of that file and its relative imports when the container builds. In production, clear the cache after you change the theme.

Without `css`, Phem reads the theme of the [Base UI components](ui.md) (`assets/ui/theme.css`), so the merger knows `rounded-control`, `rounded-popup` and `shadow-popup`. If your input CSS imports that theme, setting `css` covers both files.

Other options:

- **`prefix`**: your Tailwind prefix without the colon, for example `tw` for `@import "tailwindcss" prefix(tw);`
- **`cache`**: the id of a PSR-16 cache service for merged classes, for example `app.psr16_cache`
- **`theme`**: theme names by key, for example `{ text: [caption, price-lg] }`. A key's names replace the ones Phem reads from `css`. An unknown key fails the container build (see the [valid keys](configuration.md#class-merger))

To use your own merger, set `class_merger.service` to the id of a `Phem\Dom\ClassMerger` service, such as `App\Ui\MyClassMerger`. To only remove duplicates, set `tailwind: false`.

For Tailwind class completion in VS Code, see [VS Code](editors.md#vs-code).

## Change the Default Styles of Phem

The client's `phem.css` styles three things: the error message of a failed event (`.phem-error`), toasts, and the modal of a `phem:modal` link (see [Client assets](installation.md#client-assets) and [Style the modal](pages.md#style-the-modal)).

The toast and modal rules are wrapped in `:where()`, so any rule of yours overrides them:

```css
[data-phem-toast] { background: var(--color-ink); border-radius: 0; }
[data-phem-toast][data-type="success"] { background: var(--color-brand); }
```

To override `.phem-error`, load your CSS after `phem.css` or use a more specific selector.

> [!TIP]
> With Tailwind, give each toast part a `class` attribute. A part with a `class` gets no default style from `phem.css`, which matters because Tailwind's utilities live in a cascade layer, and unlayered styles always beat layered ones, even inside `:where()`.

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

The other built-in controllers ship no CSS. Style them through their data attributes and CSS variables, such as `[data-open]`, `[data-side]` and `var(--anchor-width)` (see [Learn the conventions](controllers.md#learn-the-conventions)).
