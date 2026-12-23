# Build Components and Manage Their State

Use a function when a component just displays the [props](syntax.md) it receives. Use a class when it needs to remember a value, handle an event or [use a service](#use-services-in-a-component).

## Keep State Between Events

This counter starts at zero. Mark `$count` with `#[State]` so the next click starts from the previous count.

```php
use Phem\Attribute\{Component, State};
use Phem\Node;

#[Component]
final class Counter
{
    #[State] public int $count = 0;

    public function increment(): void
    {
        ++$this->count;
    }

    public function render(): Node
    {
        return <button onClick={{ increment }}>Clicked {{ count }} times</button>;
    }
}
```

Each click runs `increment()` and then `render()`. Put two counters on a page and clicking one leaves the other unchanged. A page class can have state too.

Use `#[Prop]` for a value the parent supplies on each render. A prop is required unless it has a default or accepts `null`. If the parent changes a `readonly` prop, Phem creates a new instance and restores its state.

### Store Only JSON Values in the State

Phem sends signed JSON to the browser. Use scalars, arrays, backed enums or [draft objects](#keep-a-draft-object-in-the-state) that can be serialized to JSON.

For a custom value object, implement `Phem\State\StateValue`, as `Validation` does. Return a JSON value from `toState()` and rebuild the object in `static fromState(mixed $state)`. Return an initial object for `fromState(null)`.

Keep these objects immutable. A child that receives a value object as a prop renders again when you pass a different instance.

> [!WARNING]
> Users can read the state and send back an older signed copy. [Keep limits and permissions on the server](security.md#keep-security-decisions-out-of-the-state).

### Keep a Layout's State Between Pages

Visiting another page normally resets component state. To keep a sidebar collapsed as you move between pages, mark the shared layout as persistent.

```php
#[Component(persistent: true)]
final class AppLayout
{
    #[State] public bool $collapsed = false;
    // ...
}
```

If the destination page also renders `AppLayout` inside `<Root>`, Phem [keeps the layout's state and DOM elements](pages.md#keep-a-layout-between-visits). The same rules about replaying state apply across visits.

### Keep a Draft Object in the State

To edit a product, copy the editable fields into a plain PHP object. Keep that draft in `#[State]` and apply it to the entity only after validation succeeds.

```php
final class ProductDraft
{
    #[Assert\NotBlank]
    public string $name = '';

    public ?int $categoryId = null;

    public ?\DateTimeImmutable $availableFrom = null;

    public static function of(Product $product): self
    {
        $draft = new self();
        $draft->name = $product->name;
        $draft->categoryId = $product->category->id;
        $draft->availableFrom = $product->availableFrom;

        return $draft;
    }
}

#[Component]
final class ProductForm
{
    #[Prop] public Product $product;

    #[State, Assert\Valid] public ProductDraft $draft;

    #[State] public Validation $validation;

    public function mount(): void
    {
        $this->draft = ProductDraft::of($this->product);
    }

    public function clearName(): void
    {
        $this->draft->name = '';
    }

    #[Validated, Transactional]
    public function save(): void
    {
        $this->product->apply($this->draft);
    }

    public function render(): Node
    {
        return (
            <form onSubmit={{ save }}>
                <input phem:bind={{ draft.name }} phem:live />
                <p phem:error={{ draft.name }} className="error" />
                <input type="date" phem:bind={{ draft.availableFrom }} />
                <button type="submit">Save</button>
            </form>
        );
    }
}
```

The Symfony Serializer converts the draft to JSON. On the next event, it rebuilds a `ProductDraft` from that data.

```json
{"draft":{"name":"Desk","categoryId":3,"availableFrom":"2026-11-08T00:00:00+00:00"},"validation":[]}
```

Follow these rules when defining a draft.

- Install `symfony/serializer`. Phem uses it for class-typed state, including dates, except for backed enums and `StateValue` objects.
- Use typed public properties, including in nested objects. Phem skips getters. [`phem:bind`](forms.md#bind-a-property-of-a-draft-object) can update any public property that isn't `readonly`.
- Give the state property a specific class type. With `array`, `object` or a union type, the draft comes back as an array. For multiple objects, [use a typed list inside a draft](#keep-a-list-of-objects-in-a-draft).
- Keep Doctrine entities out of state, even inside a draft. Phem throws a `LogicException` because the copy can go stale and expose fields to the browser. Pass the entity ID as a prop or use `#[Path]` on the page.

A handler can edit the draft directly, even in a child that received it as a prop. After the handlers run, Phem gives the changed draft a new identity so children that receive it render again.

#### Keep a List of Objects in a Draft

A draft can hold a list of objects, like the lines of an order. Type the property as `array` and add a `@var` tag with the item class:

```php
final class LineDraft
{
    #[Assert\NotBlank(message: 'Give a product.')]
    public string $product = '';

    #[Assert\Positive(message: 'Give a quantity above 0.')]
    public int $qty = 1;
}

final class OrderDraft
{
    #[Assert\NotBlank(message: 'Give a customer.')]
    public string $customer = '';

    /** @var list<LineDraft> */
    #[Assert\Valid, Assert\Count(min: 1, minMessage: 'Add a line.')]
    public array $lines = [];
}
```

The state keeps each line as JSON, and the Serializer turns it back into a `LineDraft` on the next event:

```json
{"draft":{"customer":"Ada","lines":[{"product":"","qty":1}]},"validation":[]}
```

Symfony's PropertyInfo reads `@var` with a PHPDoc parser. If you already use `phpdocumentor/reflection-docblock` (included in `symfony/serializer-pack`), you can skip the two parsers below. Otherwise, install the following runtime dependencies.

```bash
composer require symfony/property-info phpstan/phpdoc-parser phpdocumentor/type-resolver
```

Keep both parsers in `require`. PropertyInfo only uses the PHPStan extractor when both are available as regular dependencies. Without type information, the Serializer restores arrays, so `#[Assert\Valid]` has no objects to validate and dates may stay as strings.

Phem checks that each object survives a round trip through the Serializer. It runs the check when the first item appears and again when the structure changes, such as when you add a new map key. If a `LineDraft` would come back as an array, you get a `LogicException`.

```
<OrderForm> keeps a LineDraft object in #[State] $draft.lines.0, but the next event gets an array: the Serializer does not know its type. Give OrderDraft::$lines a "@var list<LineDraft>" tag (or another list or map of LineDraft), and install symfony/property-info, phpstan/phpdoc-parser and phpdocumentor/type-resolver with composer require (not --dev).
```

The same check covers the other ways a list can lose its objects:

- **Another class in the list.** The Serializer gives every item the class of the type, so a `ProductDraft`, or a subclass of `LineDraft`, in a `list<LineDraft>` would come back as a plain `LineDraft`. To keep several classes in one list, map them with Symfony's `#[DiscriminatorMap]` on the base class.
- **An interface or an abstract class** as the item type, with no `#[DiscriminatorMap]`: the Serializer can't create the items at all.
- **An array shape**, like `list<array{line: LineDraft, n: int}>`: the Serializer doesn't create the objects inside a shape. Use a small class for the row instead.
- **An enum in an untyped list**: it would come back as its value, a string or an int.

A list of a union, like `list<Status|LineDraft>`, works when the Serializer gives every item back as it was.

To bind a field of a line and show its error, see [Bind a property of a draft object](forms.md#bind-a-property-of-a-draft-object).

### Keep UI-Only State in the Browser

Don't put a value in `#[State]` when only the browser needs it, like whether a panel is open. A dialog opened by two handlers costs a request on each open and each close:

```php
#[State] public bool $askingCancel = false;

public function openCancel(): void
{
    $this->askingCancel = true;
}

public function closeCancel(): void
{
    $this->askingCancel = false;
}
```

The `phem-dialog` controller opens and closes the dialog in the browser. Only the action that changes data goes to the server:

```html
<div data-controller="phem-dialog">
    <button data-phem-dialog-target="trigger">Cancel the order</button>
    <dialog data-phem-dialog-target="popup">
        <h2 id="cancel-title" data-phem-dialog-target="title">Cancel the order?</h2>
        <button onClick={{ cancel }} data-phem-dialog-target="close">Yes, cancel it</button>
        <button data-phem-dialog-target="close">No</button>
    </dialog>
</div>
```

Keep the value in the state only when the server decides it, for example when a handler opens the dialog after it finds a problem. Then set `data-phem-dialog-open-value={{ askingCancel }}` (see [Open a modal dialog](controllers.md#open-a-modal-dialog)). The same goes for [tabs](controllers.md#switch-between-tabs) and [confirmations](controllers.md#ask-for-confirmation-before-an-event).

### Don’t Use Hook Functions

Phem has no hooks. Calling `Phem\useState`, `useReducer`, `useRef`, `useMemo`, `useCallback` or `useId` is error E020. Use `#[State]` properties instead, [context](#pass-a-value-down-the-tree-with-context) in place of `useContext`, and [`#[Id]`](#link-elements-with-stable-ids) in place of `useId`.

## Use Services in a Component

Declare services in your constructor. Symfony injects them automatically. Use `mount()` to load the initial data.

```php
use Phem\Attribute\{Component, Prop, State};
use Phem\Node;

#[Component]
final class TodoList
{
    #[Prop] public int $limit = 10;

    #[State] public array $todos = [];

    public function __construct(
        private readonly TodoRepository $repository,
    ) {
    }

    public function mount(): void
    {
        $this->todos = $this->repository->latest($this->limit);
    }

    public function refresh(): void
    {
        $this->todos = $this->repository->latest($this->limit);
    }

    public function render(): Node
    {
        return (
            <section>
                <ul>
                    {% for todo in todos %}
                        <li key={{ todo.id }}>{{ todo.title }}</li>
                    {% endfor %}
                </ul>
                <button onClick={{ refresh }}>Refresh</button>
            </section>
        );
    }
}
```

`mount()` runs after Phem sets the props, so it can use `$this->limit`. It runs on the first render only. On later events, Phem restores `$todos` from the browser, so the repository isn't called again unless a handler like `refresh()` calls it.

`mount()` resolves its parameters the way a [handler](events.md#get-services-and-the-user-in-a-handler) or a Symfony controller action does: it can take the `Request`, services, `#[Autowire]`, `#[CurrentUser]` and any other value resolver. A service that only `mount()` needs can be a parameter instead of a constructor argument:

```php
public function mount(#[CurrentUser] User $user, ProjectRepository $projects, Request $request): void
{
    $this->name = $user->getName();
    $this->projects = $projects->findForMember($user, $request->query->getInt('limit', 10));
}
```

The `Request` is the request that renders the component. On a page load, that's the page request. When `mount()` runs during an event (a component that appears for the first time, or one with no `#[State]` and no feed, see the table below), it's the event request, a `POST` to the page URL.

Route values don't go to `mount()` parameters, even when a parameter has the same name: read them from [`#[Path]` properties](pages.md#read-route-values), which convert them. A `mount()` that a component inherits from a parent class gets its services too. A `mount()` with no parameters is a plain method call.

To fail the request, throw an HTTP exception such as `NotFoundHttpException` from `mount()`. The response gets its status, whether the page or a component inside it throws (see [Fail a page with an HTTP status](pages.md#fail-a-page-with-an-http-status)).

Phem creates a new object for each component in each request. Here's what runs when:

| Step | First render | Event |
|---|---|---|
| Constructor | Runs | Runs |
| Props and contexts | Set | Set |
| State | Set by `mount()` | Restored from the browser |
| Handler | Doesn’t run | Runs |
| `render()` | Runs | Runs when the component can change |

A component with no `#[State]` has nothing to restore, so its `mount()` runs every time it renders. The exception is a component with a [feed](feeds.md): the browser keeps its items, so `mount()` runs once. A page's `mount()` can also return a `RedirectTo` (see [Redirect before a page renders](pages.md#redirect-before-a-page-renders)).

To configure a component's service, for example to bind a scalar argument, define it in `config/services.yaml` with its class name as the ID. Phem keeps your definition and only marks it as not shared, so each component instance gets its own object.

## Keep `render()` Pure

For the same inputs, `render()` must return the same markup. Read props, state, context and properties set by `mount()` or a handler in this request. Avoid calling services or reading the clock, session or static properties.

```php
// Wrong: the output changes when the database changes.
public function render(): Node
{
    $unread = $this->messages->countUnread();

    return <span>{{ unread }}</span>;
}

// Right: mount() calls the service, and render() reads the state.
#[State] public int $unread = 0;

public function mount(): void
{
    $this->unread = $this->messages->countUnread();
}

public function render(): Node
{
    return <span>{{ unread }}</span>;
}
```

> [!WARNING]
> Phem skips `render()` when nothing it depends on changed, so work done there won't run when you expect.

An event renders the component that owns the handler and every component whose state changed. A child that gets the same props as before doesn't render again, and the browser keeps its HTML.

`phemc` reports W008 for a `render()` that reads a service, a static property, a superglobal, the clock or a random value. In debug mode, Phem also renders the full page after each event and logs a warning for each component whose HTML changed without a render.

### Pass the Changed Value, Not the Changed Object

An object that a handler changes in place, such as a Doctrine entity, counts as the same prop. Pass the changed value to the child (`<LeadTime days={{ settings.leadDays }} />`), not the object (`settings={{ settings }}`), so Phem sees the change.

Slots are different: they belong to the component that passes them. When that owner renders again, a child with slots renders again too, even with the same props. Here, `Panel` gets the same `title` after `setLead()`, but it still renders because `LeadTimeSettings` owns its children:

```php
#[Component]
function Panel(string $title, ?Html $children = null): Node
{
    return (
        <fieldset>
            <legend>{{ title }}</legend>
            {{ children }}
        </fieldset>
    );
}

#[Component]
final class LeadTimeSettings
{
    private Settings $settings; // a Doctrine entity

    public function __construct(
        private readonly SettingsRepository $repository,
    ) {
    }

    public function mount(): void
    {
        $this->settings = $this->repository->current();
    }

    public function setLead(int $days): void
    {
        $this->settings->setLeadDays($days);
    }

    public function render(): Node
    {
        return (
            <Panel title="Lead time">
                {% for days in 0..2 %}
                    <button key={{ days }} role="radio" aria-checked={{ days == settings.leadDays ? 'true' : 'false' }} onClick={{ setLead(days) }}>{{ days }}</button>
                {% endfor %}
            </Panel>
        );
    }
}
```

### Render the Full Page After a Shared Change

When a handler changes data that other components read, call `$reply->refresh()` to render the whole page again:

```php
public function add(Reply $reply): void
{
    $this->todos->add($this->title);
    $reply->refresh();
}
```

To render only the components that show the data, dispatch a domain event from the handler and add `#[On]` to those components (see [Update Other Components With Events](events.md#update-other-components-with-events)).

## Share State Between Two Components

To make two buttons share a count, keep the count in their parent. Give both buttons the same value and click handler.

```php
#[Component]
function MyButton(int $count, Closure $onClick): Node
{
    return <button onClick={{ onClick }}>Clicked {{ count }} times</button>;
}

#[Page('/counters')]
final class CountersPage
{
    #[State] public int $count = 0;

    public function handleClick(): void
    {
        ++$this->count;
    }

    public function render(): Node
    {
        return (
            <Document title="Counters">
                <MyButton count={{ count }} onClick={{ handleClick }} />
                <MyButton count={{ count }} onClick={{ handleClick }} />
            </Document>
        );
    }
}
```

Both buttons show the same count, and clicking either one updates both.

## Pass a Value Down the Tree With Context

Use context when a value depends on where a component appears. For example, each `<Tab>` needs the nearest `<Tabs>`. Context lets it read that value without passing props through every component in between. Use a service for request-wide data like the current user.

Add `#[Provide]` to a class to provide the component itself:

```php
use Phem\Attribute\{Component, Context, Prop, Provide, State};
use Phem\{Html, Node};

#[Component, Provide]
final class Tabs
{
    #[State] public string $active = 'general';
    #[Prop] public ?Html $children = null;

    public function select(string $name): void
    {
        $this->active = $name;
    }

    public function render(): Node
    {
        return <div role="tablist">{{ children }}</div>;
    }
}
```

Each `Tab` reads the nearest `Tabs` with `#[Context]` and calls its `select` handler:

```php
#[Component]
function Tab(string $name, string $label, #[Context] Tabs $tabs): Node
{
    return (
        <button role="tab" aria-selected={{ tabs.active == name }} onClick={{ tabs.select(name) }}>
            {{ label }}
        </button>
    );
}

<Tabs>
    <Tab name="general" label="General" />
    <Tab name="security" label="Security" />
</Tabs>
```

The value is live: when `Tabs` changes, each `Tab` renders again. A class component reads a context with a property: `#[Context] public Theme $theme = Theme::Light;`. To provide one property instead of the whole component, put `#[Provide]` on it: `#[State, Provide] public Theme $theme = Theme::Light;`.

The type is the key. Phem takes the nearest component above that provides a value of that type, so the type must be a class, an interface or an enum (a scalar or an array is error E044). A context with no default that isn't nullable is required: the render fails when nothing above provides it (E015 when the compiler can tell).

## Link Elements With Stable Ids

If you render a field twice, each label needs to point to its own input. Add `#[Id]` to a string property to generate a unique ID per instance. You can use it in `for` and derive related IDs for `aria-describedby`.

```php
use Phem\Attribute\{Component, Id, Prop};
use Phem\Node;

#[Component]
final class EmailField
{
    #[Prop] public string $label;
    #[Id] public string $id;

    public function render(): Node
    {
        return (
            <>
                <label htmlFor={{ id }}>{{ label }}</label>
                <input type="email" id={{ id }} aria-describedby="{{ id }}-hint" />
                <p id="{{ id }}-hint">We never share your email.</p>
            </>
        );
    }
}
```

Two `<EmailField>`s on one page get two different ids:

```html
<label for="phem-3f2a91c04b7e">Email</label>
<input type="email" id="phem-3f2a91c04b7e" aria-describedby="phem-3f2a91c04b7e-hint">
<p id="phem-3f2a91c04b7e-hint">We never share your email.</p>
```

The id comes from the component's position in the tree, so it's the same on every request and after every event, and the browser's links never break. Like [state](#keep-state-between-events), it follows the position: give the components of a list a `key`, or put them in a keyed element, to keep their ids when items are added or removed. Phem sets the id before `mount()`, and it isn't part of the state.

A function component takes the id as a parameter. It isn't a prop, so the parent doesn't pass it (with rest props, an `id` that the parent passes wins):

```php
#[Component]
function Hint(string $text, #[Id] string $id): Node
{
    return <span id={{ id }} role="tooltip">{{ text }}</span>;
}
```

To let the parent choose the id, add `#[Id]` to a nullable prop. The parent's value wins, and the instance gets its own id when the parent gives none:

```php
#[Prop, Id] public ?string $id = null;
```

The property must be a `string` (a `?string` for a prop), and it can't be readonly, static or a `#[State]`. A page renders once in its document, so it writes its ids itself: a function page can't take an `#[Id]` parameter.

Components in a Twig template and in a [push](real-time.md) get ids too. They get no events, so Phem makes them unique in the document instead of the same on every request. A push that replaces or updates its target gets the same ids each time, so the morph keeps the focus and what the user typed.

## Keep State in the URL

Add `#[Url]` to a state property to put its value in the query string. A shared link, a reload or the Back button can then restore the same filters and page number.

```php
use Phem\Attribute\{Component, State, Url};

#[Component]
final class Catalog
{
    #[State, Url(as: 'q')] public string $query = '';    // ?q=php
    #[State, Url(history: true)] public int $page = 1;    // ?page=2
    #[State, Url] public array $tags = [];                // ?tags[]=a&tags[]=b
}
```

The first render reads the query string before `mount()`, so `mount()` can load the data the URL asks for, like page 3 of a list:

```php
#[State, Url(history: true)] public int $page = 1;
#[State] public array $rows = [];

public function mount(OrderRepository $orders): void
{
    $this->rows = $orders->page($this->page); // GET /orders?page=3 loads page 3
}
```

The URL still wins: when `mount()` sets a `#[Url]` property that the query string has, Phem puts the URL's value back after `mount()`. After each event, the browser writes the values into the URL, and a value equal to the default removes its key. `#[Url]` takes three arguments:

- **`as`**: the query string key, when it differs from the property name. Only letters, digits, `_` and `-`.
- **`history`**: `true` adds a browser history entry for each change.
- **`except`**: the value that removes the key, when it isn't the property's default. Use it for a property that `mount()` sets: `#[State, Url(except: 'name')] public string $sort;`.

The property can be a string, int, float, bool, backed enum, or an array of them. A bool is `1` or `0` (`true` and `false` work too). An array with keys goes into the URL as `filters[status]=open`, with only the keys that differ from the default.

Treat query parameters as user input. If a value doesn't match the property's type, Phem ignores it and keeps the existing value. This includes invalid UTF-8 and numbers outside the range of a float, such as `?min=1e999`.

A configuration mistake raises a `LogicException`. Check that the property has `#[State]`, its type and key are valid, the key is unique and `except` matches the property type.

The [Table example](https://phem.dev/ui/table/#server-data) uses `#[Url]` to keep the sort order, search query, and current page in the URL.

## Give a Component Variants

For styles like primary and danger, use a backed enum prop, and give each case its classes in an enum method instead of class constants:

```php
enum Variant: string
{
    case Primary = 'primary';
    case Danger = 'danger';

    public function classes(): string
    {
        return match ($this) {
            self::Primary => 'bg-blue-500 text-white',
            self::Danger => 'bg-red-600 text-white',
        };
    }
}

#[Component]
function Button(string $label, Variant $variant = Variant::Primary): Node
{
    return <button className={{ classes('px-4 py-2', variant.classes()) }}>{{ label }}</button>;
}
```

A caller writes `<Button label="Delete" variant="danger" />`. `phemc` checks the value (`variant="big"` is E018), and editors complete the cases. See [Add variants to a component](package-authoring.md#add-variants-to-a-component) for the full pattern, and [Combine the variants of two axes](package-authoring.md#combine-the-variants-of-two-axes) for classes that depend on two props.

## Read the Properties in the Markup

A method's markup can read every property of its class, private ones included. Don't copy a property into a variable just for the markup:

```php
public function render(): Node
{
    $rows = $this->lines; // hint H001

    return (
        <ul>
            {% for line in rows %}
                <li key={{ line.id }}>{{ line.name }}</li>
            {% endfor %}
        </ul>
    );
}
```

Write `{% for line in lines %}` instead. The HTML is the same. Editors show hint H001 on the copy, and its quick fix removes it. A copy isn't flagged when it keeps an older value (the method changes the property afterwards) or when the PHP code also uses it, as in `count($rows)`.

## Order of a Class Component

Write the parts of a class component in this order. Only `render()` is required.

| Part | What it is |
|---|---|
| Inputs | `#[Prop]` properties that the parent sets, `#[Context]` properties that a component above provides, and the `#[Id]` property |
| State | `#[State]` properties that the browser keeps between events |
| Services | Constructor arguments that the container autowires. They're never props |
| `mount()` | Optional. Loads the data when there's no state yet, or before each render when the component has no `#[State]`. Its parameters get the arguments of a Symfony controller, as a handler's do |
| Handlers | Public methods that change the state. A handler can't be named `mount` or `render` (E046) |
| `render()` | Required. Reads only the props, the state and the contexts |
