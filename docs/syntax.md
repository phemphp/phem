# `.phem` Syntax Reference

Write PHP and Twig markup in the same `.phem` file. At build time, `phemc` turns each block of markup into a Twig template.

For working examples, see [components](components.md), [pages](pages.md), [events](events.md) and [forms](forms.md).

## File Structure and Open Tag

Start every file with `<?phem`. Declare namespaces, imports, functions and classes as you would in PHP.

```php
<?phem
namespace App\Ui\Common;

use Phem\Attribute\Component;
use Phem\Node;

#[Component]
function MyButton(): Node
{
    return <button>I'm a button</button>;
}
```

Other opening tags, including `<?php` and `<?phpm`, cause error E006. Phem requires PHP 8.4 or later. To use newer syntax, such as PHP 8.5's `|>` operator, run the app on a PHP version that supports it.

## Component Declarations

Add `#[Component]` to a function or class. A function returns a `Phem\Node` directly. A class returns it from `render()`.

```php
#[Component]
final class Counter
{
    #[Prop] public string $label = 'Clicked';
    #[State] public int $count = 0;

    public function increment(): void
    {
        ++$this->count;
    }

    public function render(): Node
    {
        return <button onClick={{ increment }}>{{ label }} {{ count }} times</button>;
    }
}
```

Render a component with a tag like `<Counter label="Clicks" />`. The compiler checks `use function` imports first, then `use` imports, then the current namespace. For `<Common\Card />`, it resolves `Common` through an import or the current namespace. Use `<\App\Ui\Card />` for a fully qualified name.

A function without `#[Component]` is a PHP helper. Calling it as a tag causes error E010.

In class markup, Phem looks for a local variable, then a property, then a method. Inherited members and traits count too. Methods must be public (E067). A method takes precedence over a Twig function with the same name, except `render()`, which remains Symfony's Twig function.

The attribute determines when a method runs.

- `aria-valuetext={{ text(value) }}` calls `$this->text($value)` while rendering the markup. The same applies to `{% if canEdit() %}`.
- `onClick={{ remove(item) }}` waits until the user clicks. See [passing arguments to handlers](events.md#pass-arguments-to-a-handler).

## Markup Literals

Markup looks like HTML, and its text and attribute values are Twig expressions.

### Markup Rules

```php
return (
    <>
        <label htmlFor="email">Email</label>
        <input id="email" className="field" />
        <br />
    </>
);
```

- **Closed tags**: close every tag, void elements included (`<br />`, `<img ... />`).
- **One root**: return one root. Wrap several elements in a fragment: `<>...</>`.
- **Tag case**: a lowercase tag is an HTML element. A capitalized or qualified tag (`<Common\Card />`) is a component.
- **Attribute names**: you can write `className` for `class` and `htmlFor` for `for`.
- **Start position**: a markup literal can start wherever a PHP expression starts: after `return`, `yield`, `echo`, `print`, `=`, `??=`, `(`, `,`, `=>`, `?`, `:`, `??`, `[`, `.`, `!`, `&&`, `||`, `and`, `or` or `xor`.
- **Multi-line markup**: wrap markup that spans several lines in parentheses.

Phem marks each component's root element with the component ID (`data-phem-c`). When the root isn't a single element (a fragment, text, or another component), Phem wraps it in a `<phem-c>` element. That element isn't valid inside `<table>`, `<tr>` or `<select>`, so a row or option component must return exactly one element.

### Expressions and Attribute Values

Text and attribute values are Twig. Your PHP variables are the Twig variables (`$user` becomes `user`), and Symfony's `app` global is available too (`{{ app.user.userIdentifier }}`):

```php
#[Component]
function Profile(): Node
{
    $user = ['name' => 'Hedy Lamarr', 'imageUrl' => '/img/hedy.jpg', 'imageSize' => 90];

    return (
        <>
            <h1>{{ user.name }}</h1>
            <img
                className="avatar"
                src={{ user.imageUrl }}
                alt={{ 'Photo of ' ~ user.name }}
                style={{ {width: user.imageSize, height: user.imageSize} }}
            />
        </>
    );
}
```

| You write | You get |
|---|---|
| `{{ expr }}` in text | The value, escaped. Markup prints as HTML |
| `attr="text {{ expr }}"` | A string with the value in it |
| `attr={{ expr }}` | The value. `null` and `false` remove the attribute, and `true` renders a boolean attribute |
| `style={{ {...} }}` | A style built from a hash. camelCase keys become kebab-case. Numbers get `px`, except for unitless properties (`opacity`, `zIndex`, …). A value that could add another declaration, like one with a `;`, a comment or a backslash that isn't a hex escape (`"\f101"` is fine), is left out |
| `{{ ...attrs }}` in a tag | Every attribute in the hash. A later attribute replaces an earlier one |

A few attributes print booleans as text instead: `data-*`, `aria-*`, `value`, `contenteditable`, `draggable`, `spellcheck`, `focusable`, `autoreverse`, `externalResourcesRequired` and `preserveAlpha`. So `data-open={{ false }}` renders `data-open="false"`. Use `null` to remove them.

Every Twig filter, test and tag works. Don't write PHP in markup: compute values in PHP before the `return`.

Phem won't render a `javascript:` URL that comes from an expression in a URL attribute (`href`, `src`, `action`), and a spread never renders an inline script such as an `onclick` string.

### Classes in Markup

Markup can read an enum's cases, a class's constants, and link to a page by its class name. Import the class with `use`, as in PHP:

```php
use App\Entity\Order;
use App\Entity\OrderStatus;
use App\Ui\Shop\ProductPage;
use Phem\Attribute\{Page, Path};
use Phem\Node;

use function App\Ui\Layout\Document;

#[Page('/staff/orders/{id:order}')]
final class StaffOrderPage
{
    #[Path] public Order $order;

    public function render(): Node
    {
        return (
            <Document title="Order {{ order.id }}">
                {% if order.status == OrderStatus.Cancelled %}
                    <p>Cancelled</p>
                {% endif %}
                <select name="status">
                    {% for s in OrderStatus.cases() %}
                        <option key={{ s.value }} value={{ s.value }}>{{ s.name }}</option>
                    {% endfor %}
                </select>
                <a href={{ path(StaffOrdersPage) }}>Back to the orders</a>
                <a href={{ path(ProductPage, {product: order.product}) }}>View in the shop</a>
            </Document>
        );
    }
}
```

`StaffOrdersPage` lives in the same namespace, so it needs no import. The links render the routes' URLs:

```html
<a href="/staff/orders">Back to the orders</a>
<a href="/products/42">View in the shop</a>
```

A capitalized name is a class, not a template variable, when the file imports it (`use`, or `use function` for a function page), or when a component or enum in the `.phem` files has that name in the file's namespace.

| You write | You get |
|---|---|
| `OrderStatus.Cancelled` | The case or constant (`OrderStatus::Cancelled`) |
| `OrderStatus.cases()` | The enum's list of cases |
| `path(ProductPage)`, `path(ProductPage, {...})` | The page's path (`/products/42`) |
| `url(ProductPage, {...})` | The page's absolute URL (`https://example.com/products/42`) |

`path()` and `url()` take values by prop name or by route parameter. For the route `/products/{id:product}`, `{product: product}` fills `id` from the entity's identifier, and `{id: 42}` works too. A backed enum gives its value, and any extra values go to the query string. A page needs a `name:` in `#[Page]` only when you link to it by string: `path('home')`.

`phemc` checks these names (E062, E063, E064), but it only knows the enums declared in `.phem` files. For a class in a `.php` file, Twig checks the case or constant when it compiles the template, and since `phemc build` runs that step (`phem:warmup`), the build still reports the error. Static method calls like `OrderStatus.from('paid')` aren't allowed: call them in PHP before the `return`.

### Conditional Markup

A markup literal is a value, so a PHP `if` can pick one:

```php
if ($isLoggedIn) {
    $content = <AdminPanel />;
} else {
    $content = <LoginForm />;
}

return <div>{{ content }}</div>;
```

Or write the condition in Twig. The `and` form renders the markup only when the condition is true:

```twig
<div>
    {{ isLoggedIn ? <AdminPanel /> : <LoginForm /> }}
</div>
<div>
    {{ isLoggedIn and <AdminPanel /> }}
</div>
<div>
    {% if isLoggedIn %}
        <AdminPanel />
    {% else %}
        <LoginForm />
    {% endif %}
</div>
```

### Lists and Keys

Render a list with a Twig loop, and give each item a `key`:

```php
#[Component]
function ShoppingList(array $products): Node
{
    return (
        <ul>
            {% for product in products %}
                <li key={{ product.id }}>{{ product.title }}</li>
            {% endfor %}
        </ul>
    );
}
```

Twig's `loop` variable works inside the children and the slots of a component too. It's the `loop` of the `{% for %}` around the component:

```php
{% for product in products %}
    <Card key={{ product.id }} title={{ product.title }}>
        <p>{{ loop.index }} of {{ loop.length }}</p>
        {% if not loop.last %}<hr />{% endif %}
    </Card>
{% endfor %}
```

The component itself doesn't see the caller's `loop`. If its own markup needs the position, pass it as a prop: `<Row number={{ loop.index }} />`.

An array of markup prints as a list too:

```php
$items = array_map(fn ($product) => <li key={{ product.id }}>{{ product.title }}</li>, $products);

return <ul>{{ items }}</ul>;
```

After an event, the browser matches items by key. When an earlier item goes away, each remaining item keeps its element, along with its focus and any client-side changes.

A component inside a keyed item belongs to that item, even without a `key` of its own. Its state stays with the item, and its element never moves into another item:

```php
{% for todo in todos %}
    <li key={{ todo.id }}><TodoTimer todo={{ todo }} /></li>
{% endfor %}
```

Delete the first todo, and each remaining `TodoTimer` keeps its own state. The same goes for a keyed component tag, like `<TodoRow key={{ todo.id }} todo={{ todo }} />`: the components in its markup and in its slot belong to its item. Two lists of one component can use the same keys, and their components stay apart.

Write the `key` as an attribute of the element. A `key` inside a spread (`{{ ...attrs }}`) still keys the element for the browser, but its components don't belong to the item.

## Component Props

Props are a component's inputs: a function component's parameters, or a class component's `#[Prop]` properties.

### Props, Children and Slots

A function component's props are its parameters:

```php
use Phem\{Html, Node};

#[Component]
function Card(string $title, ?Html $children = null, ?Html $footer = null): Node
{
    return (
        <section className="card">
            <h2>{{ title }}</h2>
            {{ children }}
            <footer>{{ footer ?? 'No footer' }}</footer>
        </section>
    );
}
```

The caller passes `title` as an attribute, the tag's content as `children`, and the `footer` slot with a `<Card.footer>` tag:

```php
<Card title="Hello">
    <p>The content of the card.</p>
    <Card.footer>Updated today</Card.footer>
</Card>
```

A slot can also be passed as a prop holding markup. These two tags render the same thing:

```php
<Card title="Hello" footer={{ <em>Updated today</em> }}>
    <p>The content of the card.</p>
</Card>

<Card title="Hello">
    <p>The content of the card.</p>
    <Card.footer>
        <em>Updated today</em>
    </Card.footer>
</Card>
```

```html
<section class="card">
    <h2>Hello</h2>
    <p>The content of the card.</p>
    <footer>
        <em>Updated today</em>
    </footer>
</section>
```

A slot prop's value follows the rules for markup in `{{ }}`: one markup literal, a branch of `?:`, or markup after `and`, as in `footer={{ saved ? <em>Saved</em> : <em>Draft</em> }}`. `children` can be a prop too: `children={{ <p>Body</p> }}`. The compiler checks a slot prop like a slot tag (variables, feeds, `phem:error`). A `{% set %}` inside a slot prop doesn't define the variable after the tag.

Pass each slot once: as a prop, as a tag, or (for `children`) as content. Passing a slot twice, or putting a slot tag outside its component's tag, is E013. Markup in a prop that isn't an `Html` slot is E031. That includes every prop of a class whose parent class or trait is outside your sources, because the compiler can't see its slots; use a slot tag there instead.

A function component doesn't get services. Every parameter is a prop, even one with a service type, so the caller must pass it. Load the data in a function page or in a class component's `mount()`, and pass it down as a prop. Class components get services through the constructor (see [Services and `mount()`](components.md#use-services-in-a-component)).

A class component's props are its public `#[Prop]` properties. A prop without a default is required, unless it's nullable, in which case it gets `null`.

Props take values in these forms:

- **String**: `prop="text"`
- **Any value**: `prop={{ expr }}`
- **`true`**: a bare `prop`
- **Children**: the tag's content goes to the `$children` prop
- **Named slot**: `<Card.footer>` or `footer={{ <em>...</em> }}` goes to the prop of that name. An `Html` slot with no `?` and no default is required, and leaving it out is E011. The old `<Card:footer>` form is E013

An unknown prop is an error, unless the component has rest props.

A slot the caller leaves out is `null`. A slot the caller passes is a `Phem\Html` object, and objects are always truthy in Twig, even when the markup is empty. To render a wrapper only when the slot has content, use the `empty` test:

```php
{% if footer is not empty %}
    <footer>{{ footer }}</footer>
{% endif %}
```

Both `<Card title="Hello" />` and `<Card title="Hello"><Card.footer></Card.footer></Card>` then render no `<footer>`.

Twig prints a `Phem\Html` value without escaping it. A filter that returns a string, like `|trim`, gives text, and Twig escapes that. The `in` operator doesn't read a slot's markup, so `'x' in footer` is always false; search `(footer ~ '')` instead.

A regular Twig template in your app can render a component too, without state: `{% phem_component 'App\\Ui\\Common\\Profile' with {person: person} %}`.

### Rest Props

A variadic parameter collects, as a hash, every prop that no other parameter takes. Spread it on an element to forward attributes and handlers:

```php
#[Component]
function CountButton(int $count, mixed ...$rest): Node
{
    return <button type="button" {{ ...rest }}>Clicked {{ count }} times</button>;
}

<CountButton count={{ count }} onClick={{ handleClick }} className="primary" aria-label="Count" />
```

Order matters: the caller can override `type` because it comes before the spread, while an attribute after the spread is fixed. Type the parameter `mixed`, since the values can be strings, booleans or handlers.

In a class, the rest prop is an `array` property with `#[Prop(rest: true)]`:

```php
#[Prop(rest: true)] public array $attrs = [];
```

### Enum Props

A prop typed with a backed enum takes a case's value. The caller writes the value, and Phem converts it with `::from()`:

```php
enum Variant: string
{
    case Primary = 'primary';
    case Outline = 'outline';
}

#[Component]
function Button(Variant $variant = Variant::Primary, ?Html $children = null): Node
{
    return <button className="btn btn-{{ variant.value }}">{{ children }}</button>;
}

<Button variant="outline">Save</Button>   // $variant is Variant::Outline
```

A value that isn't a case throws an error listing the valid values, and `phemc` catches literal values at build time (E018). Editors complete the case values in `variant="..."`. For classes per case, see [Variants of a component](package-authoring.md#add-variants-to-a-component).

### Merge of Classes

```php
<button className={{ classes('px-4 py-2', {'opacity-50': disabled}) }} {{ ...rest }}>
```

`classes()` marks a component's default classes, so a caller's `className` merges into them instead of replacing them. It takes the same inputs as clsx: strings, lists and condition maps. See [Merge the classes of the caller](styling.md#merge-the-classes-of-the-caller).

## Pages

Add `#[Page]` to a function or a class to give it a URL. A page doesn't need `#[Component]`:

```php
#[Page('/about')]
function AboutPage(): Node
{
    return (
        <Document title="About us">
            <h1>About us</h1>
        </Document>
    );
}
```

`#[Page]` extends Symfony's `#[Route]` and takes the same options. A class page receives route parameters in `#[Path]` properties, and a function page in parameters of the same name. Link to a page by name: `<a href={{ path(AboutPage) }}>About</a>` (see [Classes in markup](#classes-in-markup)). For the document, `<Root>`, routes and route values, see [Build pages and routes](pages.md).

## Events and Directives

Event attributes (`on*`), directives (`phem:*`) and `data-phem-*` attributes connect elements to server handlers and to client-side behavior.

### Event Handlers

Pass a handler to an `on*` attribute:

```php
#[Component]
function MyButton(): Node
{
    $handleClick = fn () => error_log('You clicked me!');

    return <button onClick={{ handleClick }}>Click me</button>;
}
```

A handler can be:

- **A closure variable**: `onClick={{ handleClick }}`, as above
- **A method name** in a class: `onClick={{ increment }}`
- **A member path**: `onClick={{ tabs.select }}` runs `$tabs->select()`
- **A prop of type `Closure`**
- **A call with arguments**: `onClick={{ remove(item) }}` runs `remove($item)` on the click, not during the render. See [Pass arguments to a handler](events.md#pass-arguments-to-a-handler)

The supported events are `onClick`, `onDoubleClick`, `onChange`, `onInput`, `onSubmit`, `onKeyDown`, `onKeyUp`, `onFocus`, `onBlur`, `onFocusIn`, `onFocusOut`, `onDragStart`, `onDragOver`, `onDrop`, `onPaste`, `onContextMenu`, `onPointerDown`, `onPointerUp`, `onScroll`, `onCall`, `onVisible` and `onPoll`. `phemc` warns about any other event (W003).

Three of them aren't plain DOM events. `onCall` runs when your JavaScript dispatches a `phem:call` event (see [Call a handler from your JavaScript](events.md#call-a-handler-from-your-javascript)). `onVisible` fires when the element scrolls into view (see [Load more when an element comes into view](events.md#load-more-when-an-element-comes-into-view)). `onPoll` fires at the `phem:poll` interval (see [Poll the server](events.md#poll-the-server)). For what a handler receives and returns, see [Handle events](events.md).

### Directives (`phem:*`)

A `phem:*` attribute adds Phem behavior to an element:

```php
<input phem:bind={{ query }} phem:live phem:debounce={{ 300 }} />
<span phem:loading={{ save }}>Saving…</span>
```

| Directive | Effect |
|---|---|
| `phem:bind={{ prop }}` | Binds a form field to a `#[State]` property or a `Bound` prop. On a component tag, it passes the property to the child's `Bound` prop. See [Bound fields](forms.md#bind-a-field-to-state-without-a-handler) and [Bind a parent property from a child component](forms.md#bind-a-parent-property-from-a-child-component) |
| `phem:live` | Sends each change of a bound field right away. `phem:live={{ expr }}` turns it on only when the value is `true`, and any other value renders no attribute |
| `phem:error={{ prop }}` | Renders the element only when the bound property has a validation error, and fills in the error's id and message. See [Show the error of a bound field](forms.md#show-the-error-of-a-bound-field). Not to be confused with the browser's `phem:error` event |
| `phem:loading={{ handler }}` | Shows the element only while the handler runs. See [Loading states](events.md#show-a-loading-state) |
| `phem:debounce={{ ms }}` | Waits until the user pauses for `ms` milliseconds. `'blur'` waits until the field loses focus. See [Debounce and throttle](events.md#control-when-typing-sends-an-event) |
| `phem:throttle={{ ms }}` | Sends at most one event every `ms` milliseconds |
| `phem:key="keys"` | Sends `onKeyDown` or `onKeyUp` only for these keys, like `"Enter"` or `"ctrl+s Escape"`. See [Filter keys and stop events](events.md#filter-keys-and-stop-events) |
| `phem:shortcut="keys"` | Clicks the element, or focuses a field, when the user presses these keys anywhere on the page, like `"mod+k"` or `"j ArrowDown"`. See [Add keyboard shortcuts](events.md#add-keyboard-shortcuts) |
| `phem:stop` | Stops the element's events (and its content's) from reaching handlers around it. `phem:stop={{ expr }}` turns it on only when the value is `true` |
| `phem:prevent` | Cancels the default action of the event, such as following a link. `phem:prevent={{ expr }}` turns it on only when the value is `true` |
| `phem:lock` | Sets `aria-disabled="true"` on the element as soon as its event starts, without waiting for the server, and blocks further events until the response arrives. `phem:lock={{ expr }}` turns it on only when the value is `true`. See [Disable the element while its event runs](events.md#disable-the-element-while-its-event-runs) |
| `phem:poll={{ ms }}` | Sends the element's `onPoll` event every `ms` milliseconds while the tab is visible. `null` stops polling. See [Poll the server](events.md#poll-the-server) |
| `phem:scroll-into-view` | After a user event, scrolls to the element if it's new. `phem:scroll-into-view={{ expr }}` turns it on only when the value is `true`, and any other value renders no attribute. See [Scroll to a new item](events.md#scroll-to-a-new-item-after-an-event) |
| `phem:announce` | After a user event, announces the element's text to screen readers if it changed. Hidden content isn't announced, and a nested `phem:announce` element doesn't announce twice. `phem:announce={{ expr }}` turns it on only when the value is `true`, and any other value renders no attribute. See [Announce a new text](events.md#announce-the-new-text-of-an-element) |
| `phem:modal` | On a link: opens the linked page in a modal over the current page and updates the URL. Back closes the modal, and a reload shows the full page. `phem:modal={{ expr }}` turns it on only when the value is `true`, and any other value renders no attribute. See [Open a page in a modal](pages.md#open-a-page-in-a-modal) |
| `phem:prefetch="mode"` | On a link: when Turbo loads the linked page before the click. `"mount"` loads it when the link shows, `{{ false }}` turns the prefetch off, and `"hover"` is the default. See [Prefetch the linked page](pages.md#prefetch-the-linked-page) |
| `phem:keep-scroll` | On a scrolling element: keeps the visible content in place across renders. `phem:keep-scroll="end"` also sticks to the end when the user is at the end (a chat). See [Keep the scroll position](feeds.md#keep-the-scroll-position-of-a-list) |
| `phem:progress={{ handler }}` | Shows a file upload's progress. See [File uploads](forms.md#accept-file-uploads) |
| `phem:stream="name"` | The element that gets the chunks a `#[Streamed]` handler of its component sends to `name` while it runs, also in the children of another component. See [Stream a handler's output](events.md#stream-a-handlers-output) |
| `phem:cancel={{ handler }}` | A click stops the stream of a `#[Streamed]` handler, with no request. See [Stop a stream](events.md#stop-a-stream) |
| `phem:feed={{ prop }}` | Renders a `Feed` property: the element holds one `{% for %}` loop over the feed, with one element per item, and the browser keeps the items. See [Feeds](feeds.md) |

The on/off directives (`phem:live`, `phem:stop`, `phem:prevent`, `phem:lock`, `phem:scroll-into-view`, `phem:announce` and `phem:modal`) aren't like a plain `data-*` attribute: `phem:announce={{ false }}` renders nothing, not `data-phem-announce="false"`, and `true` renders the bare attribute.

The value of `phem:bind` and `phem:error` is a property name, or a path into an array property or a draft object: `phem:bind={{ filters.status }}`, `phem:bind={{ rows[i].name }}`, `phem:bind={{ draft.address.city }}`. Write it without spaces or filters. `phemc` checks directive values (E032, E033, E061, E065, E066).

### Data Attributes (`data-phem-*`)

```php
<form onSubmit={{ save }} data-phem-guard>
```

These attributes change how the browser treats an element:

| Attribute | Effect |
|---|---|
| `data-phem-client="hidden"` | The morph leaves the listed attributes alone. See [Client code with Stimulus](client-side.md#keep-stimulus-changes-through-the-morph) |
| `data-phem-ignore` | The morph leaves the element and its content alone |
| `data-phem-guard` | Asks the user to confirm before leaving the page with unsaved changes. See [Unsaved changes](forms.md#warn-about-unsaved-changes) |
| `data-phem-guard-unsaved={{ expr }}` | On a `data-phem-guard` element: asks while the value is true, even with no dirty field, for changes the server has but hasn't saved. See [Ask until the changes are saved](forms.md#ask-until-the-changes-are-saved) |
| `data-phem-guard-dialog` | A selector for a `<dialog>` that asks the `data-phem-guard` question instead of `window.confirm()`. See [Unsaved changes](forms.md#warn-about-unsaved-changes) |
| `data-phem-guard-accept` | The label of the accept button in the `data-phem-guard-dialog` dialog |
| `data-phem-guard-message-value` | On the `<Root>` element: the question for a `data-phem-guard` without a value. Defaults to "You have unsaved changes. Leave the page?" |
| `data-phem-disable={{ false }}` | On a form: don't lock the form's controls (`aria-disabled` on buttons, `readonly`, `disabled`) while its submit event runs. See [The browser shows feedback while an event runs](architecture.md#the-browser-shows-feedback-while-an-event-runs) |
| `data-phem-autofocus-keyboard` | On a link or an event element: opens the iOS keyboard for the `phem-autofocus` field that appears after the round trip. See [Open the iOS keyboard](controllers.md#open-the-ios-keyboard-after-a-round-trip) |
| `data-phem-transition` | Animates changes with the View Transitions API. See [Transitions](client-side.md#animate-changes-with-view-transitions) |
| `data-phem-upload="chunked"` | On a file input, or on an `onDrop` or `onPaste` element: uploads the files to the server in chunks before the event. See [Upload a large file in chunks](forms.md#upload-a-large-file-in-chunks) |
| `data-phem-upload="direct"` | Uploads the files straight to storage, like S3, before the event. See [Upload a file to a storage](forms.md#upload-a-file-to-a-storage-such-as-s3) |

## Built-in Components

Phem ships six built-in components in the `Phem` namespace: `<Dynamic>`, `<Root>`, `<Head>`, `<Image>`, `<Suspense>` and `<ErrorBoundary>`.

### Dynamic Element

Tag names are static. To pick the tag at runtime, use `<Dynamic>` (`use Phem\Dynamic;`):

```php
#[Component]
function Button(string $tag = 'button', ?Html $children = null, mixed ...$rest): Node
{
    return (
        <Dynamic tag={{ tag }} className={{ classes('px-4 py-2') }} {{ ...rest }}>
            {{ children }}
        </Dynamic>
    );
}

<Button type="submit">Save</Button>          // <button class="px-4 py-2" type="submit">Save</button>
<Button tag="a" href="/docs">Docs</Button>   // <a class="px-4 py-2" href="/docs">Docs</a>
```

The other props become the element's attributes and handlers. `<Dynamic>` renders an HTML element, not a component. Since the tag can come from data, the runtime rejects elements that can run a script or load a resource (`script`, `style`, `iframe`, `object`, `base`, …). Write those as static markup.

### Other Built-in Components

```php
<Head>
    <title>Home</title>
</Head>
<Suspense>
    <Suspense.fallback>
        <p>Loading…</p>
    </Suspense.fallback>
    <SlowReport />
</Suspense>
```

| Component | Use |
|---|---|
| `<Root>` (`Phem\Root`) | A page's root element, inside your app's document. See [The `<Root>` element](pages.md#render-the-root-element) |
| `<Head>` (`Phem\Head`) | A page's `<title>`, `<meta>` and `<link>` tags. It renders an inert `<template data-phem-head>` where it stands, and the document prints the winning tags with `{{ head() }}`. See [Set the title and the meta tags](pages.md#set-the-title-and-the-meta-tags) |
| `<Image>` (`Phem\Image`) | An `<img>` with its size, lazy loading, a `srcset` from a CDN, and a preload for the main image with `priority`. See [Show images](images.md) |
| `<Suspense>` (`Phem\Suspense`) | Loads its content after the page, and keeps the page usable in the meantime. Slots: `fallback`, `error`. See [Content that loads after the page](resilience.md#load-slow-content-after-the-page) |
| `<ErrorBoundary>` (`Phem\ErrorBoundary`) | Shows its `fallback` slot when its content throws. See [Errors in a part of the page](resilience.md#show-a-fallback-when-part-of-the-page-fails) |

## Markup as a PHP Value

```php
$badge = $isNew ? <span>New</span> : null;
```

A markup literal is a value. `phemc` compiles `<p>{{ x }}</p>` to a `Phem\Element` object, and Phem renders it only when markup prints it. Markup that never prints, like the other branch of a condition, renders no component. Don't cast markup to a string in PHP.

`Phem\Node` is the type of markup. A literal is a `Phem\Element`, and markup passed as a prop (`$children`) is a `Phem\Html`; both are `Node`s. Use `?Node` for a component that can render nothing, and `Node|string` for one that can return text.

A prop's type decides what an array of markup becomes. An `array` prop gets a PHP array, so you can read or reorder the items. Any other type gets a `Phem\HtmlList`, which prints as one block.

## Template Components

A component whose body is just `return <markup>;` compiles to a plain Twig template. It renders through a Twig `include` or `embed` with no PHP call, so it's faster. You write it like any other component. A function with `#[Component(persistent: true)]` is the exception: it always renders through PHP, because the browser has to keep track of it between visits.

## PHP Attributes

```php
use Phem\Attribute\{Component, Prop, State};
```

Phem's PHP attributes live in the `Phem\Attribute` namespace:

| Attribute | On | Effect |
|---|---|---|
| `#[Component]` | a function or a class | Makes a component. `replaces:` replaces a package's component (see [Replace a component of a package](packages.md#replace-a-component-of-a-package)). `persistent: true` keeps a layout between visits (see [Keep a layout between visits](pages.md#keep-a-layout-between-visits)) |
| `#[Page]` | a function or a class | Gives a component a URL |
| `#[ErrorPage]` | a function | Renders an HTTP error page. See [Error pages](error-pages.md) |
| `#[Prop]` | a property | Makes a prop. `rest: true` makes it the rest prop |
| `#[State]` | a property | Makes state. See [State](components.md#keep-state-between-events) |
| `#[Path]` | a property | Receives a route parameter |
| `#[Header]` | a page property | Receives a request header. See [Read request headers](pages.md#read-request-headers) |
| `#[Url]` | a `#[State]` property | Keeps the value in the query string. See [State in the URL](components.md#keep-state-in-the-url) |
| `#[Provide]`, `#[Context]` | a class, a property or a parameter | Passes a value down to nested components. See [Context](components.md#pass-a-value-down-the-tree-with-context) |
| `#[Id]` | a property or a parameter | Gives the instance a stable id for `for` and `aria-*` links. See [Stable ids](components.md#link-elements-with-stable-ids) |
| `#[Validated]` | a handler | Validates the state before the handler runs. See [Live validation](forms.md#validate-a-form-while-the-user-types) |
| `#[MapForm]` | a handler parameter | Gives the handler the submitted form as an object. See [Map a form to an object](forms.md#map-a-form-to-an-object) |
| `#[On]` | a component method or class | Runs the method, or renders the component again, when a handler dispatches the event. See [Update other components with events](events.md#update-other-components-with-events) |
| `#[Async]` | a handler | Lets the page answer other events while the handler runs, also with `#[Streamed]`. See [Keep the page usable during a slow handler](events.md#keep-the-page-usable-during-a-slow-handler) |
| `#[Streamed]` | a handler | Sends chunks to the page while the handler runs. See [Stream a handler's output](events.md#stream-a-handlers-output) |
| `#[Transactional]` | a class or a handler | Runs the handler in a transaction. See [Transactions](resilience.md#save-handler-changes-in-a-transaction) |
| `#[Broadcast]`, `#[BroadcastKey]` | a page, a component, a handler, a prop or a property | Sends real-time updates. `on:` refreshes after an entity changes. See [Real-time updates](real-time.md) |
