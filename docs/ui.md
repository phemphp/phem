# Base UI components

Phem has the components of [Base UI](https://base-ui.com/react/components) (dialogs, menus, selects, comboboxes, tabs, toasts, fields and more), styled with Tailwind CSS v4. They are in the `Phem\Ui` namespace of `phem/phem`: you install nothing more. The `.phem` files hold the markup and the Tailwind classes. The headless Stimulus controllers of phem (`phem-dialog`, `phem-menu`, `phem-combobox`…) give the behavior in the browser.

See each component with its examples, their code and its API reference on the [Components pages](https://phem.dev/ui/dialog/) of the website. This guide shows how to set them up and customize them.

## Set up the components

1. Import the theme in your input CSS. The theme sets the colors, the radius and the shadows, and adds the sources of the components to the build, so you need no `@source` for them:

   ```css
   /* assets/styles/app.css */
   @import "tailwindcss";
   @import "../../vendor/phem/phem/assets/ui/theme.css";
   ```

   AssetMapper also has the theme as `@phem/ui/theme.css`, for a Tailwind build with AssetMapper. The theme is a Tailwind source (`@theme`, `@variant`), not CSS for the browser: import it in your input CSS, and do not link it in a page.

2. Enable the controllers of phem that the components use, in `assets/controllers.json` (see [Enable the controllers](controllers.md#enable-the-controllers)). Enable only the controllers of the components that you use, or all of them:

   ```json
   "@phem/phem": {
       "accordion": { "enabled": true, "fetch": "lazy" },
       "avatar": { "enabled": true, "fetch": "lazy" },
       "button": { "enabled": true, "fetch": "lazy" },
       "checkbox-group": { "enabled": true, "fetch": "lazy" },
       "collapsible": { "enabled": true, "fetch": "lazy" },
       "combobox": { "enabled": true, "fetch": "lazy" },
       "context-menu": { "enabled": true, "fetch": "lazy" },
       "dialog": { "enabled": true, "fetch": "lazy" },
       "drawer-provider": { "enabled": true, "fetch": "lazy" },
       "field": { "enabled": true, "fetch": "lazy" },
       "form": { "enabled": true, "fetch": "lazy" },
       "menu": { "enabled": true, "fetch": "lazy" },
       "menubar": { "enabled": true, "fetch": "lazy" },
       "navigation-menu": { "enabled": true, "fetch": "lazy" },
       "number-field": { "enabled": true, "fetch": "lazy" },
       "otp-field": { "enabled": true, "fetch": "lazy" },
       "popover": { "enabled": true, "fetch": "lazy" },
       "radio-group": { "enabled": true, "fetch": "lazy" },
       "scroll-area": { "enabled": true, "fetch": "lazy" },
       "select": { "enabled": true, "fetch": "lazy" },
       "slider": { "enabled": true, "fetch": "lazy" },
       "tabs": { "enabled": true, "fetch": "lazy" },
       "toast": { "enabled": true, "fetch": "lazy" },
       "toggle": { "enabled": true, "fetch": "lazy" },
       "toggle-group": { "enabled": true, "fetch": "lazy" },
       "toolbar": { "enabled": true, "fetch": "lazy" },
       "tooltip": { "enabled": true, "fetch": "lazy" }
   }
   ```

3. Use the components. Each Base UI part is a tag: the `X.Root` of Base UI is `X`, and each other part is `X<Part>`:

   ```php
   use Phem\Ui\{Accordion, AccordionItem};
   use function Phem\Ui\{AccordionHeader, AccordionPanel, AccordionTrigger};

   #[Page('/faq')]
   function FaqPage(): Node
   {
       return <Document>
           <Head><title>FAQ</title></Head>
           <Accordion>
               <AccordionItem value="what">
                   <AccordionHeader><AccordionTrigger>What is Phem?</AccordionTrigger></AccordionHeader>
                   <AccordionPanel>A library of UI server components for Symfony web apps.</AccordionPanel>
               </AccordionItem>
           </Accordion>
       </Document>;
   }
   ```

`vendor/bin/phemc components` lists the components. `vendor/bin/phemc components Dialog` shows the imports, the props and the parts of one component, and `vendor/bin/phemc examples Dialog` shows its examples.

The `format` and `locale` props of `Meter` and `Progress` need the `intl` extension of PHP.

## Customize

The components take their colors, radius and popup shadow from CSS variables, with the names of [shadcn/ui](https://ui.shadcn.com/docs/theming): `bg-background`, `text-foreground`, `border-input`, `bg-primary`… The default values give the look of the Tailwind demos of Base UI. The components have no `dark:` classes: the theme sets the dark values.

### Change the theme

Set the variables in a rule after the import:

```css
/* assets/styles/app.css */
@import "tailwindcss";
@import "../../vendor/phem/phem/assets/ui/theme.css";

:root {
    --primary: oklch(0.55 0.2 260);
    --primary-foreground: oklch(0.98 0 0);
    --ring: oklch(0.55 0.2 260);
    --radius: 0.625rem;
}
```

Each `<Checkbox>`, `<Switch>`, `<RadioGroup>` and pressed `<Toggle>` is now blue, and each control and popup is round.

| Variable | Used for |
|---|---|
| `--background`, `--foreground` | the box and the text of a control |
| `--popover`, `--popover-foreground` | the box and the text of a popup: popover, menu, select, dialog, drawer, toast |
| `--primary`, `--primary-foreground` | a checked, pressed or filled part: checkbox, switch, radio, toggle, slider, progress, meter |
| `--accent`, `--accent-foreground` | the hover and the open state |
| `--muted`, `--muted-foreground` | a track (avatar, meter, progress, scroll area); a description, a placeholder, a disabled text |
| `--border` | the border of a popup and of a frame (accordion, fieldset), and the separator in a popup |
| `--input` | the border of a control: button, input, select, checkbox, switch |
| `--ring` | the focus outline |
| `--destructive` | the error of a field |
| `--radius` | the radius: `rounded-popup` is `--radius`, `rounded-control` is `--radius * 0.8`. The joined parts of a `NumberField` and a row of `bordered` `TooltipTrigger`s are round on their outer corners only |

The theme adds these variables. In the Base UI look, one shadcn color has two roles here:

| Variable | Default | Used for |
|---|---|---|
| `--highlight`, `--highlight-foreground` | `--primary`, `--primary-foreground` | the highlighted item of a menu, a select or a combobox |
| `--separator` | `neutral-300` | the `<Separator>` component |
| `--accent-active` | `--accent` with 10% of `--foreground` | a control while the pointer presses it (`active:`) |
| `--overlay` | `black / 20%` | the backdrop of a dialog |
| `--drawer-overlay` | `--overlay`, `black / 70%` in dark mode | the backdrop of a drawer |
| `--link` | `blue-700`, `blue-500` in dark mode | the hover color of a link in a toolbar |
| `--match` | `blue-800`, `blue-500` in dark mode | the matched text in an item (`ComboboxHighlight`) |
| `--popup-shadow` | an offset shadow, none in dark mode | the shadow of a popup (`shadow-popup`) |
| `--disabled-foreground` | `--muted-foreground` | the text of a disabled control or item |
| `--disabled-border` | `--muted-foreground` | the border of a disabled control |
| `--disabled-opacity` | none (full opacity) | the opacity of a disabled control or item |
| `--control-height` | `2rem` (`h-8`) | the height of a control: button, input, select, toggle, tab, the trigger of a menu (`h-control`, `size-control`). An input of an `OTPField` is `0.5rem` larger |

### Use a shadcn theme

Paste a theme of shadcn (or of a theme generator for shadcn) after the import. It sets the shadcn variables. Add these lines for the shadcn look of the highlight, the separator, the popups, the disabled controls, the height of the controls, the drawer and the links:

```css
:root {
    --highlight: var(--accent);
    --highlight-foreground: var(--accent-foreground);
    --separator: var(--border);
    --popup-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1); /* shadow-md */
    --disabled-foreground: var(--foreground);
    --disabled-border: var(--input);
    --disabled-opacity: 0.5;
    --control-height: 2.25rem; /* h-9 */
    --drawer-overlay: var(--overlay);
    --link: var(--primary);
    --match: var(--primary);
}
```

The border of a popup needs no line: shadcn and the theme both use `--border` for it.

### Dark mode

The theme sets the dark values with `@variant dark`, so it follows the dark variant of your build. Declare a custom variant before the import. The variant must match the `<html>` element itself, because the theme sets the variables on `:root`:

```css
@import "tailwindcss";
@custom-variant dark (&:where(.dark, .dark *));
@import "../../vendor/phem/phem/assets/ui/theme.css";
```

The default variant of Tailwind (the `prefers-color-scheme` media query) also works. The variant of shadcn, `&:is(.dark *)`, does not match `<html>`: a shadcn theme sets its own dark values in `.dark { … }`, but the dark values of the variables of the theme do not apply.

### Add classes

Each part merges the `className` of the caller into its classes. The Tailwind class merger of phem is on by default, so a class of the caller replaces a class of the same group (see [Merge Tailwind classes](styling.md#merge-tailwind-classes)):

```php
<Button className="h-9 rounded-md">Save</Button>
// class="… h-9 rounded-md …": h-control and rounded-control are removed
```

A class replaces only a class with the same variants. The joined parts of a `NumberField` have `first:rounded-s-control last:rounded-e-control`, so pass the same variants to change them:

```php
<NumberFieldDecrement className="first:rounded-s-none" />
// class="… first:rounded-s-none …": first:rounded-s-control is removed
```

By default, the merger reads the theme of the components, so it knows `rounded-control`, `rounded-popup` and `shadow-popup`. When your entry CSS has its own `@theme` names, set the `css` option to your entry. It imports the theme, so the merger reads the names of the two files:

```yaml
# config/packages/phem.yaml
phem:
    class_merger:
        tailwind:
            css: '%kernel.project_dir%/assets/styles/app.css'
```

### Replace the Button

The parts that are a button render the `Button` component: `DialogTrigger`, `DialogClose`, `AlertDialogTrigger`, `AlertDialogClose`, `DrawerTrigger`, `DrawerClose`, `PopoverTrigger`, `PopoverClose`, `MenuTrigger`, `SelectTrigger`, `CollapsibleTrigger`, `ToastAction` and `ToastClose`. So one replacement of `Button` changes all of them:

```php
use Phem\Ui\Button;

#[Component(replaces: Button::class)]
function AppButton(?Html $children = null, mixed ...$rest): Node
{
    return <Button className={{ classes('h-9 px-4') }} {{ ...rest }}>{{ children }}</Button>;
}
// <DialogTrigger>, <MenuTrigger> and <SelectTrigger> now have h-9 and px-4 too.
```

Each part merges its own classes over the classes of `Button` (`MenuTrigger` adds its caret padding). A trigger in a `Toolbar` or a `Menubar` is an item of the bar: it keeps the look of the bar and does not render `Button`.

### Style a part with its slot

Each part has a `data-slot`: the kebab case of its name, with no final `Root`. `DialogPopup` is `data-slot="dialog-popup"`, `OTPFieldInput` is `data-slot="otp-field-input"`, and `SwitchRoot` is `data-slot="switch"`, as in shadcn. A part that renders another part keeps its own name: `AlertDialogPopup` is `alert-dialog-popup`, not `dialog-popup`. App CSS and a parent can then style a part without a `className`:

```css
/* assets/styles/app.css */
[data-slot="dialog-popup"] {
    @apply w-[32rem];
}
```

```php
<DialogPopup className="has-data-[slot=dialog-description]:gap-2">
    <DialogTitle>Notifications</DialogTitle>
    <DialogDescription>You are all caught up.</DialogDescription>
</DialogPopup>
```

A `data-slot` of the caller replaces the name: `<Button data-slot="save">`. The icons have no slot. `MenuPayload`, `PopoverPayload`, `PreviewCardPayload` and `ComboboxChipTemplate` render a `<template>`, which does not show, so they have no slot either, and they take no `className`. The other payloads render an element and have a slot: `DialogPayload` is `dialog-payload`. The `data-phem-*-target` attributes are the API of the controllers: do not style them.

## Names

The Base UI `X.Root` is the `X` tag, and each other part is `X<Part>`: `Dialog`, `DialogTrigger`, `DialogPopup`, `DialogTitle`… A root that shares its props with its parts is a class with `#[Provide]` (import it with `use`). The parts are function components (import them with `use function`). A part that shares its props with the parts in it is also a class: `AccordionItem` and `MenuRadioGroup`.

- **Portal and Positioner**: they have no tag. A popup goes in the top layer (`popover="manual"`, or a native `<dialog>`), and the Positioner props (`side`, `align`, `sideOffset`…) are props of the root.
- **Backdrop**: the `::backdrop` of the native `<dialog>`, styled by the popup classes.
- **Ids**: parts take their ids from a `value` (or the `id` of the root), because the morph needs ids from the server render.

All 37 Base UI components are here. The parts follow the Base UI anatomy, with one exception: the root of **Switch** is `SwitchRoot`, because `switch` is a reserved word in PHP.

## Use them with a coding agent

phem ships the examples of the components (`examples/ui/`, the `extra.phem.examples` key of its `composer.json`) and this guide (`extra.phem.guide`) for the coding agents. In an app, `phemc` gives them to the agent (see [AI agents](ai-agents.md)):

```sh
vendor/bin/phemc components                  # the families, one line each
vendor/bin/phemc components Dialog           # the props, the context and the anatomy of a component
vendor/bin/phemc examples Dialog             # the examples that use Dialog
vendor/bin/phemc search "dialog with a form" # the best components and examples for a task
```

Follow these rules when you write code with the components:

- **Families**: a family is one file of `src/Ui/` (`Dialog.phem`): its root and its parts. Import the root and the class parts with `use`, and the function parts with `use function`, as `phemc components <name>` shows.
- **Anatomy**: a part goes inside the component of its context, as the anatomy of the root shows. A popup part goes inside its root, and the root has the Positioner props.
- **Start from an example**: each example is one use case of base-ui.com, with the text of its page. Copy the closest one, and keep its classes, its `handle` and its data attributes.
- **Check**: run `vendor/bin/phemc check <file>` after each change.
