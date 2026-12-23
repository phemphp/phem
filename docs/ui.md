# Base UI Components

Phem includes the components of [Base UI](https://base-ui.com/react/components) (dialogs, menus, selects, comboboxes, tabs, toasts, fields and more), styled with Tailwind CSS v4. They live in the `Phem\Ui` namespace of `phem/phem`, so there's nothing extra to install. Each component's markup and classes are in a `.phem` file, and Phem's headless Stimulus controllers (`phem-dialog`, `phem-menu`, `phem-combobox`…) handle the browser behavior.

Browse every component with live examples, code and API reference on the [Components pages](https://phem.dev/ui/dialog/). This guide covers setup and customization.

## Set Up the Components

1. Import the theme in your input CSS. It sets the colors, radius and shadows, and registers the components as Tailwind sources, so you don't need an `@source` for them:

   ```css
   /* assets/styles/app.css */
   @import "tailwindcss";
   @import "../../vendor/phem/phem/assets/ui/theme.css";
   ```

   With AssetMapper, the theme is also available as `@phem/ui/theme.css`. It's a Tailwind source (`@theme`, `@variant`), not browser CSS, so import it in your input CSS rather than linking it in a page.

2. Enable the controllers the components use in `assets/controllers.json` (see [Enable the controllers](controllers.md#enable-the-controllers)). Enable just the ones you need, or all of them:

   ```json
   "@phem/phem": {
       "accordion": { "enabled": true, "fetch": "lazy" },
       "avatar": { "enabled": true, "fetch": "lazy" },
       "button": { "enabled": true, "fetch": "lazy" },
       "calendar": { "enabled": true, "fetch": "lazy" },
       "carousel": { "enabled": true, "fetch": "lazy" },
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

3. Use the components. Base UI's `X.Root` is the `X` tag, and every other part is `X<Part>`:

   ```php
   use Phem\Ui\{Accordion, AccordionItem};
   use function Phem\Ui\{AccordionHeader, AccordionPanel, AccordionTrigger};

   #[Page('/faq')]
   function FaqPage(): Node
   {
       return (
           <Document title="FAQ">
               <Accordion>
                   <AccordionItem value="what">
                       <AccordionHeader>
                           <AccordionTrigger>What is Phem?</AccordionTrigger>
                       </AccordionHeader>
                       <AccordionPanel>A library of UI server components for Symfony web apps.</AccordionPanel>
                   </AccordionItem>
               </Accordion>
           </Document>
       );
   }
   ```

`vendor/bin/phemc components` lists the components. `vendor/bin/phemc components Dialog` shows one component's imports, props and parts, and `vendor/bin/phemc examples Dialog` shows its examples.

The `format` and `locale` props of `Meter` and `Progress`, and the `locale` prop of `Calendar`, need PHP's `intl` extension.

## Bind a Component to State

The form components take `phem:bind`, like a plain field: the browser keeps the value while the user works, and the next event sends it to a `#[State]` property (see [Bind a field to state](forms.md#bind-a-field-to-state-without-a-handler)). That gives them live validation and the unsaved changes guard, and the handler reads the state instead of `$e->form`:

```php
#[State] public string $status = 'open';
#[State] public int $priority = 2;
#[State] public array $price = [20, 60];
#[State] public array $labels = ['bug'];
#[State] public array $apples = ['gala-apple'];
```

```php
<Select phem:bind={{ status }}>…</Select>
<NumberField phem:bind={{ priority }}>…</NumberField>
<Slider phem:bind={{ priority }} max={{ 5 }}>…</Slider>
<Slider phem:bind={{ price }}>…two SliderThumb parts…</Slider>
<Combobox id="labels" multiple filter="contains" phem:bind={{ labels }}>…</Combobox>
<CheckboxGroup phem:bind={{ apples }}>…a Checkbox for each apple…</CheckboxGroup>
<Calendar phem:bind={{ date }} />
```

A bound component sends its value with the next event. To send each choice right away, as `phem:live` does on a field, give a `Select` the `live` prop. That's what a filter needs:

```php
<Select phem:bind={{ status }} live>…</Select>
```

A bound `Select` or `RadioGroup` sends a choice whenever it differs from the server's value, so a filter can go back to the value it had when the page loaded.

A `Slider` binds a number for one thumb, or an array for a range: a range sends a list of strings, like `['20', '75']`. A `Combobox` with `multiple` binds the list of the chosen values, in the order of the choices. Render a `ComboboxChip` for each bound value, so the user sees it. A bound multiple `Combobox` keeps the choices in the browser, so a choice runs no `onClick` handler round trip with a pending chip: for choices that the server saves at once, don't bind it. When the server doesn't accept a value (a `2.5` for an `int`), the component goes back to the server's value.

A `CheckboxGroup` binds the list of the checked values, in the order of the checkboxes. The browser checks the boxes without a round trip, and a click on a `parent` checkbox changes the list too. A bound value that has no checkbox in the group stays in the list, so a group can show part of a longer selection.

## Build a Data Table

`Table` and `Pagination` render a list that the server sorts, filters and pages. They have no state of their own: you keep the sort, the search and the page in `#[State, Url]` properties, load the rows in `mount()` and in the handlers, and the morph updates the rows. The URL keeps the view, so a reload, a shared link and the Back button show the same rows.

```php
use Phem\Attribute\{Component, State, Url};
use Phem\Node;
use Phem\Ui\{Pagination, Sort, SortDirection, Table};

use function Phem\Ui\{Input, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow};

#[Component]
final class OrderList
{
    #[State, Url] public string $sort = '-date';
    #[State, Url(history: true)] public int $page = 1;
    #[State, Url(as: 'q')] public string $query = '';
    #[State] public array $rows = [];
    #[State] public int $pages = 1;

    public function __construct(private readonly OrderRepository $orders)
    {
    }

    public function mount(): void
    {
        $this->load();
    }

    public function sortBy(string $sort): void
    {
        $this->sort = $sort;
        $this->page = 1;
        $this->load();
    }

    public function goTo(int $page): void
    {
        $this->page = $page;
        $this->load();
    }

    public function search(): void
    {
        $this->page = 1;
        $this->load();
    }

    public function render(): Node
    {
        $sorted = (string) $this->sorting();

        return (
            <div>
                <Input type="search" phem:bind={{ query }} onInput={{ search }} phem:debounce={{ 300 }} aria-label="Search orders" />
                <Table sort={{ sorted }} onSort={{ sortBy }}>
                    <TableHeader>
                        <TableRow>
                            <TableHead sortKey="ref">Order</TableHead>
                            <TableHead sortKey="customer">Customer</TableHead>
                            <TableHead sortKey="date">Date</TableHead>
                            <TableHead sortKey="total" align="end">Total</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {% for order in rows %}
                            <TableRow key={{ order.id }}>
                                <TableCell header>{{ order.ref }}</TableCell>
                                <TableCell>{{ order.customer }}</TableCell>
                                <TableCell>{{ order.date }}</TableCell>
                                <TableCell align="end">{{ order.total }}</TableCell>
                            </TableRow>
                        {% else %}
                            <TableEmpty colSpan={{ 4 }}>No orders match “{{ query }}”.</TableEmpty>
                        {% endfor %}
                    </TableBody>
                </Table>
                <Pagination page={{ page }} pages={{ pages }} onPage={{ goTo }} label="Page {page}" aria-label="Pages of orders">
                    <Pagination.previous>Previous</Pagination.previous>
                    <Pagination.next>Next</Pagination.next>
                </Pagination>
            </div>
        );
    }

    private function load(): void
    {
        $result = $this->orders->find($this->query, $this->sorting(), $this->page, perPage: 10);

        $this->pages = $result->pages;
        $this->rows = $result->rows;
    }

    private function sorting(): Sort
    {
        return Sort::parse($this->sort, ['ref', 'customer', 'date', 'total'])
            ?? new Sort('date', SortDirection::Descending);
    }
}
```

`mount()` sees the values of the query string, so `/orders?page=3&sort=total` loads page 3, sorted by total (see [Keep state in the URL](components.md#keep-state-in-the-url)).

### Sort

A `TableHead` with a `sortKey` becomes a button when the `Table` has an `onSort` handler. A click calls the handler with the next sort: `total` sorts up, `-total` sorts down, and a click on another column sorts it up. The sorted head gets `aria-sort`, and the button keeps the focus after the morph. Without `onSort`, the head shows the sort as plain text.

The sort comes from the URL, so it's user input. `Sort::parse()` takes the keys your query accepts and returns `null` for anything else, so pick a default sort for that case. Give the parsed sort back to the `Table`, so the heads show the sort the rows really have. Check the page size against a list the same way, and let the query clamp the page: `Pagination` shows the last page for `?page=99`, and `PageRange::of()` does the same for a list you write yourself.

> [!NOTE]
> On the first render, the URL's values win over what `mount()` writes to a `#[Url]` property. Parse them where you read them, as `sorting()` does, instead of writing a fixed value back in `mount()`.

### Pages

`Pagination` calls `onPage` with the page of the clicked button. The current page has `aria-current="page"`, and the Previous and Next buttons are `aria-disabled` at the ends of the list, so they keep the focus. The kit has no built-in text: give the Previous and Next texts in the `previous` and `next` slots, and the name of each page button in `label`. Without the slots, `Pagination` renders the page numbers only.

`siblings` sets how many pages show on each side of the current page, and `boundaries` how many at the start and at the end. The list always has the same length, so the buttons don't move as the user pages through. To write the list yourself, give `Pagination` children: `PaginationList`, a `PaginationItem` for each entry of `PageRange::of($page, $pages)`, and a `PaginationLink` or a `PaginationEllipsis` in each.

### Select Rows

Put the table in a `CheckboxGroup` bound to an array state. A `parent` checkbox in the head checks every row of the page, and the next event sends the ids of the checked rows:

```php
#[State] public array $selected = [];

<CheckboxGroup phem:bind={{ selected }} allValues={{ ids }} aria-label="Orders">
    <Table>
        <TableHeader>
            <TableRow>
                <TableHead><Checkbox parent aria-label="Select all orders"><CheckboxIndicator /></Checkbox></TableHead>
                <TableHead>Order</TableHead>
            </TableRow>
        </TableHeader>
        <TableBody>
            {% for order in rows %}
                <TableRow key={{ order.id }}>
                    <TableCell><Checkbox value={{ order.id }} aria-label={{ 'Select ' ~ order.ref }}><CheckboxIndicator /></Checkbox></TableCell>
                    <TableCell header>{{ order.ref }}</TableCell>
                </TableRow>
            {% endfor %}
        </TableBody>
    </Table>
</CheckboxGroup>
```

The browser checks the rows without a round trip, so the server only learns the selection with the next event. Show the bulk actions with CSS rather than from the state: for example, a toolbar with `hidden group-has-[tbody_[data-slot=checkbox][data-checked]]:flex` inside a `group` element. A checked row gets the `bg-muted` background. The ids come from the browser, so check them against your database in the handler.

### Loading and Empty States

While an event runs, Phem sets `aria-busy="true"` on the component after 200 ms, and `TableBody` dims until the new rows arrive. To show a message, add an element with `phem:loading={{ handler }}`. Put a `TableEmpty` with the number of columns in the `{% else %}` of the loop, for a search with no rows.

## Show a Skeleton While Content Loads

`Skeleton` is a muted block that pulses where content is about to appear. It has no size of its own, so give it the size and the shape of the content it stands in for with `className`:

```php
use function Phem\Ui\Skeleton;

<Skeleton className="h-4 w-[250px]" />
<Skeleton className="size-12 rounded-full" />
```

```html
<div data-slot="skeleton" class="animate-pulse rounded-control bg-muted motion-reduce:animate-none h-4 w-[250px]"></div>
<div data-slot="skeleton" class="animate-pulse bg-muted motion-reduce:animate-none size-12 rounded-full"></div>
```

Your `rounded-full` takes the place of `rounded-control`, like any class you pass (see [Add Classes](#add-classes)), and any other attribute goes to the `<div>`. The pulse stops for a user who prefers reduced motion.

A skeleton doesn't know when the content is ready. Put it in the `fallback` slot of a [`<Suspense>`](resilience.md#load-slow-content-after-the-page): the page sends the skeleton right away, and the content takes its place when it's ready:

```php
use Phem\Suspense;

<Suspense>
    <Suspense.fallback>
        <div className="flex items-center gap-4">
            <Skeleton className="size-12 rounded-full" />
            <div className="grid gap-2">
                <Skeleton className="h-4 w-[250px]" />
                <Skeleton className="h-4 w-[200px]" />
            </div>
            <span className="sr-only">Loading the author…</span>
        </div>
    </Suspense.fallback>
    <AuthorCard author={{ author }} />
</Suspense>
```

To show a skeleton only while a handler runs, wrap it in an element with [`phem:loading`](events.md#show-a-loading-state).

An empty skeleton says nothing to a screen reader, so add a visually hidden text next to it, like the `sr-only` one above. A skeleton can also wrap text and take its size: `<Skeleton className="w-fit text-transparent">Loading the name</Skeleton>`.

It renders a `<div>`, so keep it out of a `<p>`: the browser moves a `<div>` out of a paragraph.

## Let an AI Agent Use Them

The [agent bridge](agents-in-the-page.md) reads the components through their controllers: an agent sees a `Select` as a select with its items, a `SwitchRoot` as a switch, and `Tabs` as tabs, and changes them with actions like `setValue`. Mark what needs a person with `data-agent-confirm`, and keep things away from the agent with `data-agent-hidden` and `data-agent-secret`. The components pass these attributes to their root element like any other:

```php
<Button data-agent-confirm="Deletes the project" onClick={{ delete }}>Delete</Button>
<Field data-agent-secret>…</Field>
```

## Customize

The components take their colors, radius and popup shadow from CSS variables named like [shadcn/ui](https://ui.shadcn.com/docs/theming)'s: `bg-background`, `text-foreground`, `border-input`, `bg-primary`… The defaults match the look of Base UI's Tailwind demos. There are no `dark:` classes in the components; the theme sets the dark values.

### Change the Theme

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

Every `<Checkbox>`, `<Switch>`, `<RadioGroup>` and pressed `<Toggle>` turns blue, and controls and popups get rounder. See the [Theme Variables Reference](#theme-variables-reference) for every variable.

### Use a Shadcn Theme

Paste a shadcn theme (or one from a shadcn theme generator) after the import. It sets the shadcn variables. A few of the theme's extra variables default to the Base UI look, so add these lines to get the shadcn look everywhere:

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

### Dark Mode

The theme sets its dark values with `@variant dark`, so it follows your build's dark variant. Tailwind's default (the `prefers-color-scheme` media query) works as is. For a class-based toggle, declare a custom variant before the import:

```css
@import "tailwindcss";
@custom-variant dark (&:where(.dark, .dark *));
@import "../../vendor/phem/phem/assets/ui/theme.css";
```

> [!WARNING]
> The variant must match the `<html>` element itself, because the theme sets its variables on `:root`. shadcn's variant, `&:is(.dark *)`, doesn't match `<html>`, so the theme's own dark values (like `--popup-shadow` or `--link`) won't apply.

### Add Classes

Every part merges the caller's `className` into its own classes. Phem's Tailwind class merger is on by default, so your class replaces one from the same group (see [Merge Tailwind classes](styling.md#merge-tailwind-classes)):

```php
<Button className="h-9 rounded-md">Save</Button>
// class="… h-9 rounded-md …": h-control and rounded-control are removed
```

A class only replaces one with the same variants. The joined parts of a `NumberField` use `first:rounded-s-control last:rounded-e-control`, so pass the same variants to change them:

```php
<NumberFieldDecrement className="first:rounded-s-none" />
// class="… first:rounded-s-none …": first:rounded-s-control is removed
```

The merger reads the components' theme by default, so it knows `rounded-control`, `rounded-popup` and `shadow-popup`. If your input CSS defines its own `@theme` names, point the `css` option to it. Since it imports the components' theme, the merger reads both:

```yaml
# config/packages/phem.yaml
phem:
    class_merger:
        tailwind:
            css: '%kernel.project_dir%/assets/styles/app.css'
```

### Replace the Button

The parts that are buttons render the `Button` component: `DialogTrigger`, `DialogClose`, `AlertDialogTrigger`, `AlertDialogClose`, `DrawerTrigger`, `DrawerClose`, `PopoverTrigger`, `PopoverClose`, `MenuTrigger`, `SelectTrigger`, `CollapsibleTrigger`, `ToastAction` and `ToastClose`. One replacement of `Button` changes all of them:

```php
use Phem\Ui\Button;

#[Component(replaces: Button::class)]
function AppButton(?Html $children = null, mixed ...$rest): Node
{
    return <Button className={{ classes('h-9 px-4') }} {{ ...rest }}>{{ children }}</Button>;
}
// <DialogTrigger>, <MenuTrigger> and <SelectTrigger> now have h-9 and px-4 too.
```

Each part still merges its own classes on top (`MenuTrigger` adds padding for its caret). Triggers inside a `Toolbar` or `Menubar` are bar items: they keep the bar's look and don't render `Button`.

### Style a Part With Its Slot

Every part has a `data-slot` attribute: its name in kebab case, without a trailing `Root`. `DialogPopup` is `dialog-popup`, `OTPFieldInput` is `otp-field-input`, and `SwitchRoot` is `switch`, as in shadcn. A part that renders another part keeps its own name: `AlertDialogPopup` is `alert-dialog-popup`.

Use slots to style a part from your CSS or from a parent, without a `className`:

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

Pass your own `data-slot` to rename a part: `<Button data-slot="save">`. Icons have no slot, and neither do `MenuPayload`, `PopoverPayload`, `PreviewCardPayload` and `ComboboxChipTemplate`, which render an invisible `<template>` and take no `className`. Other payloads render an element and have a slot (`DialogPayload` is `dialog-payload`).

> [!NOTE]
> Don't style the `data-phem-*-target` attributes. They're the controllers' API, not a styling hook.

### Right-to-Left Text

Set `dir="rtl"` on the page or on a parent, and a `Menu` follows it. Its items start on the right, the popup aligns with the right edge of its trigger, and a submenu opens to the left, with the caret of its `MenuSubmenuTrigger` pointing that way:

```php
<div dir="rtl" lang="ar">
    <Menu>
        <MenuTrigger>المكونات</MenuTrigger>
        <MenuPopup>
            <MenuItem>التوثيق</MenuItem>
            <MenuCheckboxItem><MenuItemIndicator /><MenuItemLabel>السمات</MenuItemLabel></MenuCheckboxItem>
        </MenuPopup>
    </Menu>
</div>
```

The items use logical classes (`ps-4 pe-8 text-start`), so override them with logical classes too.

## Names

The components follow Base UI's anatomy. `X.Root` is the `X` tag and each part is `X<Part>`: `Dialog`, `DialogTrigger`, `DialogPopup`, `DialogTitle`… A root that shares its props with its parts is a class with `#[Provide]`, so import it with `use`. Parts are function components, imported with `use function`. A part that shares props with its own children is also a class, like `AccordionItem` and `MenuRadioGroup`.

All 37 Base UI components are included, with a few differences:

- **Portal and Positioner** have no tag. Popups render in the top layer (`popover="manual"` or a native `<dialog>`), and Positioner props (`side`, `align`, `sideOffset`…) go on the root.
- **Backdrop** is the native `<dialog>`'s `::backdrop`, styled through the popup's classes.
- **Ids** come from a `value` (or the root's `id`), because the morph needs ids that come from the server render.
- **Switch**'s root is `SwitchRoot`, because `switch` is a reserved word in PHP.

Base UI has no table, no pagination and no breadcrumb, so `Table`, `Pagination` and `Breadcrumb` follow the anatomy of [shadcn/ui](https://ui.shadcn.com/docs/components/table) instead:

- `Table`, `TableCaption`, `TableHeader`, `TableBody`, `TableFooter`, `TableRow`, `TableHead`, `TableCell` and `TableEmpty`.
- `Pagination`, `PaginationList`, `PaginationItem`, `PaginationLink`, `PaginationEllipsis`, `PaginationPrevious` and `PaginationNext`.
- `Breadcrumb`, `BreadcrumbList`, `BreadcrumbItem`, `BreadcrumbLink`, `BreadcrumbPage`, `BreadcrumbSeparator` and `BreadcrumbEllipsis`.

They render native elements and need no controller.

shadcn's `render` prop has no equivalent here, and `Breadcrumb` doesn't need one. `BreadcrumbLink` renders an `<a>` that Turbo follows, so pass it an `href` (from `path()` for a route) and any other attribute of a link. For a dropdown, put a `Menu` in a `BreadcrumbItem`: inside a `Breadcrumb`, `MenuTrigger` looks like one of its links instead of a button. The kit has no built-in text, so label the `Breadcrumb` yourself:

```php
<Breadcrumb aria-label="Breadcrumb">
    <BreadcrumbList>
        <BreadcrumbItem>
            <BreadcrumbLink href={{ path('home') }}>Home</BreadcrumbLink>
        </BreadcrumbItem>
        <BreadcrumbSeparator />
        <BreadcrumbItem>
            <Menu>
                <MenuTrigger>Components</MenuTrigger>
                <MenuPopup>
                    <MenuLinkItem href={{ path('docs') }}>Documentation</MenuLinkItem>
                    <MenuLinkItem href={{ path('themes') }}>Themes</MenuLinkItem>
                </MenuPopup>
            </Menu>
        </BreadcrumbItem>
        <BreadcrumbSeparator />
        <BreadcrumbItem>
            <BreadcrumbPage>Breadcrumb</BreadcrumbPage>
        </BreadcrumbItem>
    </BreadcrumbList>
</Breadcrumb>
```

Base UI has no skeleton either, so `Skeleton` follows [shadcn/ui](https://ui.shadcn.com/docs/components/base/skeleton) too. It's a single tag with no parts and no controller (see [Show a Skeleton While Content Loads](#show-a-skeleton-while-content-loads)).

Base UI has no badge, so `Badge` follows [shadcn/ui](https://ui.shadcn.com/docs/components/base/badge): a label for a status or a count. It's a single tag with no parts and no controller. The `variant` prop picks the colors: `default`, `secondary`, `destructive` or `outline`.

```php
use function Phem\Ui\Badge;

<Badge>New</Badge>
<Badge variant="destructive">Failed</Badge>
<Badge tag="a" href="/orders" variant="outline">Orders</Badge>
```

```html
<span data-slot="badge" data-variant="default" class="… bg-primary text-primary-foreground [a&amp;]:hover:bg-primary/80">New</span>
<span data-slot="badge" data-variant="destructive" class="… bg-destructive/10 text-destructive [a&amp;]:hover:bg-destructive/20">Failed</span>
<a data-slot="badge" data-variant="outline" class="… border-border text-foreground [a&amp;]:hover:bg-accent [a&amp;]:hover:text-accent-foreground" href="/orders">Orders</a>
```

A badge is a `<span>`. shadcn turns it into a link with its `render` prop; here you pass `tag="a"` with `href`, and the link gets a hover color. An `<svg>` placed directly in the badge, before or after the text, gets the size of the text.

Two more things differ from shadcn. There are no `ghost` and `link` variants. And the radius is `rounded-control`, so a badge is square with the default theme and rounded with a shadcn theme. Add `rounded-full` for a pill, as in `<Badge className="h-5 min-w-5 rounded-full px-1 tabular-nums">8</Badge>` for a count.

Base UI has no keyboard key either, so `Kbd` follows [shadcn/ui](https://ui.shadcn.com/docs/components/base/kbd): `Kbd` is one key, and `KbdGroup` holds the keys of a shortcut. Neither needs a controller.

```php
use function Phem\Ui\{Kbd, KbdGroup};

<Kbd>Esc</Kbd>
<KbdGroup>
    <Kbd>Ctrl</Kbd>
    <span>+</span>
    <Kbd>K</Kbd>
</KbdGroup>
```

```html
<kbd data-slot="kbd" class="pointer-events-none inline-flex h-5 w-fit min-w-5 … rounded-control bg-muted px-1 font-[family-name:inherit] text-xs font-medium text-foreground select-none …">Esc</kbd>
<kbd data-slot="kbd-group" class="inline-flex items-center gap-1 font-[family-name:inherit]">
    <kbd data-slot="kbd" class="…">Ctrl</kbd>
    <span>+</span>
    <kbd data-slot="kbd" class="…">K</kbd>
</kbd>
```

Both render a `<kbd>`: in HTML, a `<kbd>` that contains other `<kbd>` elements is one input made of several keys. A key ignores the pointer, so when you put one in a `Button` or at the end of an `Input`, a click on the key goes to the control behind it. A `KbdGroup` doesn't do that, so add `pointer-events-none` to a group that sits on top of an input. An `<svg>` in a key gets the size of the text, unless you give it a `size-*` class. A key with only an icon needs a text for screen readers, and an `aria-label` won't do because a `<kbd>` has no role, so put a `<span className="sr-only">Arrow up</span>` in the key.

A few things differ from shadcn. The radius is `rounded-control`, like `Badge`. The text is `text-foreground`, not `text-muted-foreground`: with the default theme, the muted text is too faint to read on the muted background. A key and a group keep the font of the text around them (`font-[family-name:inherit]`) where shadcn sets `font-sans` on the key. And there are no tooltip colors: shadcn inverts a key inside its dark tooltip, but a `TooltipPopup` here has the popover colors, so the key already reads well on it.

Base UI has no spinner, so `Spinner` follows [shadcn/ui](https://ui.shadcn.com/docs/components/base/spinner). It's a single tag with no parts and no controller:

```php
use function Phem\Ui\{Button, Spinner};

<Spinner />
<Spinner className="size-6 text-muted-foreground" />
<Button disabled>
    <Spinner aria-hidden="true" />
    Please wait
</Button>
```

The first one renders:

```html
<svg data-slot="spinner" role="status" aria-label="Loading" class="block size-4 shrink-0 animate-spin" …>…</svg>
```

A spinner takes the color of the text around it, and a `size-*` class changes its size. A screen reader calls it "Loading", or whatever you pass as `aria-label`. When a text next to it already says what's happening, as in the button above, add `aria-hidden="true"` so the reader doesn't hear it twice.

To show a spinner only while a handler runs, wrap it in an element with [`phem:loading`](events.md#show-a-loading-state): `<span phem:loading={{ save }}><Spinner /></span>`. When you know the size and the shape of what's coming, a [`Skeleton`](#show-a-skeleton-while-content-loads) is a better fit, and `Progress` is the one to use when you know how far along the work is.

The icon is a ring with a gap where shadcn uses the spokes of Lucide's loader. It's also available on its own as `SpinnerIcon`, which is decorative and doesn't turn.

Base UI has no label outside a field, so `Label` follows [shadcn/ui](https://ui.shadcn.com/docs/components/base/label). It's a native `<label>` with no controller. Pass the `id` of the control as `htmlFor`, or put the control inside the label:

```php
use Phem\Ui\{Checkbox, Input};
use function Phem\Ui\{CheckboxIndicator, Label};

<Label htmlFor="email">Your email address</Label>
<Input id="email" type="email" />

<Label className="font-normal">
    <Checkbox name="terms"><CheckboxIndicator /></Checkbox>
    Accept terms and conditions
</Label>
```

The first label renders:

```html
<label data-slot="label" class="text-sm font-bold text-foreground data-disabled:text-disabled-foreground data-disabled:opacity-(--disabled-opacity) flex items-center gap-2 select-none has-[&gt;[data-disabled]]:text-[color-mix(in_oklab,var(--disabled-foreground,var(--muted-foreground))_calc(var(--disabled-opacity,1)*100%),transparent)] peer-data-disabled:text-disabled-foreground peer-data-disabled:opacity-(--disabled-opacity) group-data-disabled:text-disabled-foreground group-data-disabled:opacity-(--disabled-opacity)" for="email">Your email address</label>
```

A click on the first label focuses the input, and a click on the second one checks the checkbox. In a `Field`, use `FieldLabel` instead: the field links it to the control for you.

A `Checkbox`, a `Radio` or a `SwitchRoot` renders a `<span>`, which `htmlFor` can't point to. When the label sits next to one of them rather than around it, give the control `nativeButton` and an `id`:

```php
<Checkbox id="updates" nativeButton><CheckboxIndicator /></Checkbox>
<Label htmlFor="updates" className="font-normal">Send me product updates</Label>
```

A label looks disabled on its own when the disabled control is directly inside it. When they're siblings, CSS needs a hint, and it depends on which comes first. If the control does, add `peer` to it. If the label does, add `group` and `data-disabled` to their parent:

```php
<div className="flex items-center gap-2">
    <Checkbox id="updates" nativeButton disabled className="peer"><CheckboxIndicator /></Checkbox>
    <Label htmlFor="updates" className="font-normal">Send me product updates</Label>
</div>

<div data-disabled="" className="group flex flex-col gap-1">
    <Label htmlFor="email">Your email address</Label>
    <Input id="email" disabled />
</div>
```

These hints only change how the label looks. The control still needs its own `disabled`.

Three things differ from shadcn. The text is bold, like `FieldLabel`, so add `font-normal` next to a checkbox or a switch. The disabled look follows `data-disabled` instead of `:disabled`, which never matches a `<span>`. And no control has the `peer` class by default, so you add it where you need it.

Base UI has no textarea either, so `Textarea` follows [shadcn/ui](https://ui.shadcn.com/docs/components/base/textarea). It's a native `<textarea>` with no controller, and it takes the same props as `Input`: `defaultValue` for its first text, `phem:bind` for a state, and `disabled`:

```php
use Phem\Ui\{Field, Textarea};
use function Phem\Ui\{FieldDescription, FieldLabel};

<Textarea aria-label="Message" placeholder="Type your message here." />
<Textarea aria-label="Message" phem:bind={{ message }} />

<Field id="message">
    <FieldLabel>Message</FieldLabel>
    <Textarea name="message" defaultValue="Hello" />
    <FieldDescription>We answer in one day.</FieldDescription>
</Field>
```

In a `Field`, it's the control of the field, so the label and the description link to it. The last one renders this textarea:

```html
<textarea data-slot="textarea" data-phem-field-target="control" class="block field-sizing-content min-h-16 w-full border border-input rounded-control bg-background px-2 py-1.5 text-sm any-pointer-coarse:text-base font-normal text-foreground placeholder:text-muted-foreground focus:outline-2 focus:-outline-offset-1 focus:outline-ring data-disabled:border-disabled-border data-disabled:text-disabled-foreground data-disabled:opacity-(--disabled-opacity)" name="message" id="message-control">
Hello</textarea>
```

The line break after the start tag isn't part of the value: HTML ignores it, and it protects a value that starts with a line break of its own.

When you bind it, it shows the state and ignores `defaultValue`, even if the state is an empty string.

The textarea grows with its text (`field-sizing: content`), starting at `min-h-16`. Add a `max-h-*` class to limit it, and it scrolls from there. A browser without `field-sizing` keeps a fixed height, which you can set with `rows`. It fills the width of its parent, so set the width on the parent or with a `w-*` class.

Base UI has no carousel, so `Carousel` follows [shadcn/ui](https://ui.shadcn.com/docs/components/base/carousel) as well: `Carousel`, `CarouselContent`, `CarouselItem`, `CarouselPrevious` and `CarouselNext`, plus `CarouselCurrent` and `CarouselCount` for a "Slide 2 of 5" status. Unlike the others it needs a controller, `carousel`. shadcn builds on Embla; here the slides sit in a native scroll container with CSS scroll snap, and [`phem-carousel`](controllers.md#scroll-through-slides-in-a-carousel) adds the buttons, the arrow keys, the mouse drag and the autoplay:

```php
<Carousel className="w-full max-w-xs" aria-label="Photos">
    <CarouselContent>
        {% for photo in photos %}
            <CarouselItem key={{ photo.id }}>
                <img src={{ photo.url }} alt={{ photo.title }} />
            </CarouselItem>
        {% endfor %}
    </CarouselContent>
    <CarouselPrevious aria-label="Previous photo" />
    <CarouselNext aria-label="Next photo" />
</Carousel>
```

Two things differ from shadcn:

- The space between the slides is one variable, `--carousel-gap` (`1rem` by default), instead of a `-ml-4` on the content and a `pl-4` on each item. Set it on the `Carousel`: `className="[--carousel-gap:0.25rem]"`. The size of a slide is still a `basis-*` class on its `CarouselItem`.
- Embla's `opts`, `plugins` and `setApi` become props, parts and an event:

| shadcn / Embla | Phem |
|---|---|
| `opts={{ align: "start", loop: true }}` | `align={{ Align.Start }}` and `loop` |
| `orientation="vertical"` | `orientation={{ Orientation.Vertical }}` |
| `opts={{ direction: "rtl" }}` | `dir="rtl"` on the `Carousel` |
| `plugins={[Autoplay({ delay: 2000 })]}` | `autoplay={{ 2000 }}` |
| `api.selectedScrollSnap()`, `api.scrollSnapList().length` | `<CarouselCurrent />` and `<CarouselCount>5</CarouselCount>` |
| `api.scrollTo(2)` | `index={{ 2 }}` |
| `api.on("select", ...)` | the `phem-carousel:select` event |

A vertical carousel needs a height, or all its slides show in one column and there's nothing to scroll. Put it on the `CarouselContent`:

```php
<Carousel orientation={{ Orientation.Vertical }} aria-label="Photos">
    <CarouselContent className="h-[270px]">...</CarouselContent>
</Carousel>
```

The `className` of `CarouselContent` goes to the track that holds the slides (`data-slot="carousel-track"`), as in shadcn, not to the element that scrolls around it.

`index` is the slide the server wants to show (from 0). A render with a new `index` scrolls there, and a render with the same `index` leaves the user's slide alone. `loop` wraps around: "next" on the last slide scrolls back to the first one, rather than looping endlessly as Embla does. The kit has no built-in text, so give the two buttons an `aria-label`. At the ends of a carousel without `loop`, they're `aria-disabled` and keep the focus.
Base UI has no calendar either, so `Calendar` follows [shadcn/ui](https://ui.shadcn.com/docs/components/base/calendar), which wraps React DayPicker. Here the server renders the first months, and the [`phem-calendar`](controllers.md#select-days-in-a-calendar) controller does the rest in the browser: it selects the days and shows the other months, with no request and no JS dependency. A day is a string (`2026-12-18`), and so is a month (`2026-12`):

```php
<Calendar className="rounded-popup border border-border" />
<Calendar defaultSelected="2026-12-18" name="due" />
<Calendar mode="range" months={{ 2 }} defaultSelected={{ ['2026-01-12', '2026-02-11'] }} name="stay" />
```

None of these three calendars has a server handler. `Calendar` is a form component: the browser keeps the selection while the user works. `defaultSelected` sets the first one, and `name` adds a hidden input for a form: `due`, or `stay[from]` and `stay[to]` for a range. To read the selection in your component, bind it to state. The state gets it with the next event, as with any [bound component](#bind-a-component-to-state):

```php
#[State] public string $date = '';
#[State] public array $stay = [];
```

```php
<Calendar phem:bind={{ date }} />
<Calendar mode="range" phem:bind={{ stay }} />
```

A day binds to a string, and an empty string is no day. A range binds to a list of two days, and an empty list is no range. When a handler changes the bound state, the calendar shows the new selection, which is how a "Today" button works.

A click on the selected day clears it, unless you set `required`. With `mode="range"`, the first click starts the range, and a later click moves the start (a day before the range) or the end (any other day). A click on the start or the end keeps only that day.

`defaultMonth` sets the first month, and the browser keeps the month from there. Two calendars ask the server for their months instead:

- A calendar with `month` and `onMonth`: the parent owns the month, which lets a button outside of the calendar jump to a date.
- A calendar with children: only your PHP can render them, for example a price under each day.

The selection of the browser stays through these renders.

To run a handler on each choice, pass `selected` and `onSelect`. The server then owns the selection: a click shows the choice at once, calls `onSelect` with the new selection (a day or `null`, or the list of a range), and the render after it wins. If the handler keeps another day, the calendar goes back to it:

```php
<Calendar selected={{ date }} onSelect={{ select }} />
```

shadcn passes DayPicker's props through. Here they're props of `Calendar`:

| shadcn / DayPicker | Phem |
|---|---|
| `mode="single"`, `mode="range"` | the same, or `mode={{ SelectionMode.Range }}` |
| `selected`, `onSelect` | `phem:bind`, or the same with strings in place of `Date` objects |
| `required` | the same |
| `month`, `defaultMonth`, `onMonthChange` | `month`, `defaultMonth`, `onMonth` |
| `numberOfMonths={2}` | `months={{ 2 }}` |
| `captionLayout="dropdown"` | the same, or `captionLayout={{ CaptionLayout.Dropdown }}` |
| `startMonth`, `endMonth`, `disabled={{ before, after }}` | `min` and `max`: two days that also stop the buttons and limit the dropdowns |
| `disabled={dates}` | `disabled={{ days }}`, a list of days |
| `modifiers={{ booked: dates }}`, `modifiersClassNames` | `modifiers={{ {booked: days} }}` puts `data-booked` on the cells, which you style from `className` |
| `showOutsideDays`, `fixedWeeks`, `showWeekNumber`, `weekStartsOn` | the same |
| `locale={ar}`, `dir="rtl"` | `locale="ar"` (it needs `intl`) and `dir="rtl"` |
| `components={{ DayButton }}` | the parts, see below |
| `className="[--cell-size:--spacing(10)]"` | the same |

Without a `locale`, the names are in English and the week starts on Sunday. With one, the names and the first day of the week come from `intl`. The four texts for a screen reader are props too: `previousLabel`, `nextLabel`, `monthLabel` and `yearLabel`. "Today" is the day of the server; pass `today` when the user is in another time zone.

A disabled day renders a `disabled` button, and the Previous and Next buttons are `aria-disabled` at `min` and `max`, so they keep the focus. Each cell has `data-day` and the state attributes of the day: `data-selected`, `data-today`, `data-outside`, `data-disabled`, `data-range-start`, `data-range-middle` and `data-range-end`.

To change what a day shows, write the months yourself with the parts: `CalendarMonths`, `CalendarNav` (or `CalendarPrevious` and `CalendarNext`), `CalendarMonth`, `CalendarCaption`, `CalendarGrid`, `CalendarWeekdays`, `CalendarWeeks`, `CalendarWeek` and `CalendarDay`. A part without children renders its default content, so you only write down to the level you change. `MonthGrid::of()` returns the weeks of a month:

```php
<Calendar mode="range" phem:bind={{ range }} month={{ month }} onMonth={{ show }} className="[--cell-size:--spacing(12)]">
    <CalendarMonths>
        <CalendarNav />
        <CalendarMonth month={{ month }}>
            <CalendarCaption />
            <CalendarGrid>
                <CalendarWeekdays />
                <CalendarWeeks>
                    {% for week in weeks %}
                        <CalendarWeek key={{ week[0] }} week={{ week }}>
                            {% for day in week %}
                                <CalendarDay key={{ day }} date={{ day }}>
                                    {{ day|date('j') }}
                                    <span>{{ prices[day] ?? '' }}</span>
                                </CalendarDay>
                            {% endfor %}
                        </CalendarWeek>
                    {% endfor %}
                </CalendarWeeks>
            </CalendarGrid>
        </CalendarMonth>
    </CalendarMonths>
</Calendar>
```

The keyboard is the one of DayPicker, from the same controller. The days have one tab stop: the day that had the focus last, else the selected day, else today. The arrow keys move by a day or a week, <kbd>Home</kbd> and <kbd>End</kbd> go to the ends of the week, and <kbd>PageUp</kbd> and <kbd>PageDown</kbd> move by a month, or by a year with <kbd>Shift</kbd>. A move skips the disabled days and stops at `min` and `max`. When it leaves the months on screen, the calendar shows the month of the new day (through `onMonth` when you own the month) and focuses the day. In your own months, `CalendarDay` renders the parts the controller needs.

One thing DayPicker does isn't here: the calendar is Gregorian only, so shadcn's Persian example has no equivalent.

## Use Them With a Coding Agent

phem ships the components' examples (`examples/ui/`, via the `extra.phem.examples` key of its `composer.json`) and this guide (`extra.phem.guide`) for coding agents. In an app, `phemc` serves them to the agent (see [AI agents](ai-agents.md)):

```sh
vendor/bin/phemc components                  # the families, one line each
vendor/bin/phemc components Dialog           # the props, the context and the anatomy of a component
vendor/bin/phemc examples Dialog             # the examples that use Dialog
vendor/bin/phemc search "dialog with a form" # the best components and examples for a task
```

Follow these rules when you write code with the components:

- **Families**: a family is one file of `src/Ui/` (`Dialog.phem`) with a root and its parts. Import the root and class parts with `use`, and function parts with `use function`, as `phemc components <name>` shows.
- **Anatomy**: put each part inside the component whose context it needs, as the root's anatomy shows. A popup part goes inside its root, and the root takes the Positioner props.
- **Start from an example**: each example is one use case from base-ui.com, with the text of its page. Copy the closest one, and keep its classes, its `handle` and its data attributes.
- **Check**: run `vendor/bin/phemc check <file>` after each change.

## Theme Variables Reference

The shadcn variables:

| Variable | Used for |
|---|---|
| `--background`, `--foreground` | a control's box and text |
| `--popover`, `--popover-foreground` | a popup's box and text: popover, menu, select, dialog, drawer, toast |
| `--primary`, `--primary-foreground` | a checked, pressed or filled part: checkbox, switch, radio, toggle, slider, progress, meter, and the selected day of a calendar; a badge |
| `--secondary`, `--secondary-foreground` | a secondary badge |
| `--accent`, `--accent-foreground` | hover and open states |
| `--muted`, `--muted-foreground` | a track (avatar, meter, progress, scroll area), a skeleton, the box of a keyboard key, and today and the days inside a range in a calendar; descriptions, placeholders, disabled text |
| `--border` | borders of popups and frames (accordion, fieldset), and separators in popups; the border of an outline badge |
| `--input` | a control's border: button, input, select, checkbox, switch |
| `--ring` | the focus outline |
| `--destructive` | a field's error, a destructive badge |
| `--radius` | `rounded-popup` is `--radius`, `rounded-control` is `--radius * 0.8`. The joined parts of a `NumberField` and a row of `bordered` `TooltipTrigger`s are only rounded on their outer corners |

The theme adds these, where one shadcn color has two roles in the Base UI look:

| Variable | Default | Used for |
|---|---|---|
| `--highlight`, `--highlight-foreground` | `--primary`, `--primary-foreground` | the highlighted item of a menu, select or combobox |
| `--separator` | `neutral-300` | the `<Separator>` component |
| `--accent-active` | `--accent` with 10% of `--foreground` | a control while it's pressed (`active:`) |
| `--overlay` | `black / 20%` | a dialog's backdrop |
| `--drawer-overlay` | `--overlay`, `black / 70%` in dark mode | a drawer's backdrop |
| `--link` | `blue-700`, `blue-500` in dark mode | the hover color of a link in a toolbar |
| `--match` | `blue-800`, `blue-500` in dark mode | the matched text in an item (`ComboboxHighlight`) |
| `--popup-shadow` | an offset shadow, none in dark mode | a popup's shadow (`shadow-popup`) |
| `--disabled-foreground` | `--muted-foreground` | the text of a disabled control or item |
| `--disabled-border` | `--muted-foreground` | the border of a disabled control |
| `--disabled-opacity` | none (full opacity) | the opacity of a disabled control or item |
| `--control-height` | `2rem` (`h-8`) | a control's height: button, input, select, toggle, tab, menu trigger (`h-control`, `size-control`). An `OTPField` input is `0.5rem` larger |
