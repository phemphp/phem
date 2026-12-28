# Phem Cheatsheet

Look up common `.phem` patterns here or run `phemc docs cheatsheet` in your terminal. See the [syntax reference](syntax.md) for all the rules and [component design](principles.md) for when to use each pattern.

## Write a File

Start with `<?phem`. Use a function for markup, a class for state and handlers, and `#[Page]` for a URL.

```php
<?phem
namespace App\Ui;

use Phem\Attribute\{Component, Page, Prop, State};
use Phem\{Html, Node};

// Markup and props: a function component.
#[Component]
function Badge(string $label, ?Html $children = null): Node
{
    return <span className="badge">{{ label }} {{ children }}</span>;
}

// State, handlers or services: a class component.
#[Component]
final class Counter
{
    #[Prop] public string $label = 'Clicks';
    #[State] public int $count = 0;

    public function increment(): void
    {
        ++$this->count;
    }

    public function render(): Node
    {
        return <button onClick={{ increment }}>{{ label }}: {{ count }}</button>;
    }
}

// A URL: a page. A page needs no #[Component].
#[Page('/counter')]
function CounterPage(): Node
{
    return (
        <Document title="Counter">
            <Counter label="Clicks" />
        </Document>
    );
}
```

## Write Markup

| You write | It means |
|---|---|
| `<div>`, `<Card />`, `<Ui\Card />` | A lowercase tag is HTML. A capitalized or qualified tag is a component |
| `<br />`, `<img ... />` | Close every tag, void elements included |
| `<>...</>` | Group siblings in a fragment to return a single root |
| `return (<div>...</div>);` | Parentheses are optional and help group multiline markup |
| `className`, `htmlFor` | The `class` and `for` attributes |
| `{{ user.name }}` | Read `$user` as `user` in Twig |
| `attr={{ expr }}` | The value. `null` and `false` remove the attribute |
| `attr="text {{ expr }}"` | A string with the value in it |
| `{{ ...rest }}` | Spreads a hash of attributes. A later attribute replaces an earlier one |
| `{% if x %}...{% endif %}`, `{{ x and <A /> }}`, `{{ x ? <A /> : <B /> }}` | Conditions |
| `{% for i in items %}<li key={{ i.id }}>...</li>{% endfor %}` | Use a stable key so Phem can match each item after the list changes |
| `<Card.footer>...</Card.footer>` or `footer={{ <em>...</em> }}` | A named slot: an `Html` prop |
| `onClick={{ save }}`, `onClick={{ remove(item) }}` | A server handler. A call runs on the click, not during the render |
| `phem:bind={{ query }}` | Binds a field to a `#[State]` property or a `Bound` prop |
| `phem:loading={{ save }}`, `phem:debounce={{ 300 }}`, `phem:lock` | Client-side directives |
| `#[Async]` on a handler, `$reply->then($this->show(...), $result)` | The page takes other events while the slow handler runs. `show()` then changes the state. Add `#[Streamed]` to show its output while it runs |
| `<p phem:stream="answer"></p>`, `phem:cancel={{ ask }}` | Where a `#[Streamed]` handler's chunks go, and its Stop button |
| `<a href={{ path(PhotoPage, {id: 42}) }} phem:modal>` | Opens the linked page in a modal and updates the URL |
| `<a href={{ path(CheckoutPage) }} phem:prefetch="mount">` | Loads the linked page when the link shows. `{{ false }}` turns the prefetch on hover off |
| `{{ path(AboutPage) }}`, `{{ OrderStatus.Paid }}` | A class name in markup. Import it with `use` |
| `<Image src="images/hero.jpg" alt="Hero" priority />` | An `<img>` with the size of the asset, lazy loading and a `srcset`. `priority` preloads the main image of the page |
| `<Head><title>Home</title></Head>`, `{{ head() }}` | A page's title and meta tags. The document prints them with `{{ head() }}` in `<head>`, and the deepest tag wins |

## Follow the Rules

Where the compiler can catch a broken rule, the code `phemc check` reports is in parentheses.

1. **Open tag**: start the file with `<?phem`, not `<?php` (E006).
2. **Import each component**: a function component with `use function`, a class with `use` (E010). A tag for a function without `#[Component]` is also E010.
3. **Import each attribute**: `use Phem\Attribute\{Component, Page, Prop, State};` (W004).
4. **Pass the props the component declares**: no unknown props, and every required one (E011). See the props with `phemc components <name>`.
5. **Put a part inside its root**: a part with a required context needs its provider above it (E015). The anatomy in `phemc components <root>` shows where each part goes.
6. **Close the tags, return one root**: close every tag and void element, and wrap two roots in `<>...</>` (E001–E005).
7. **Use only variables in scope**: markup reads its function's PHP variables, or its class's props, state, properties and methods (E030). Compute values in PHP before the `return`, not in Twig.
8. **Keep `render()` pure**: no services, clock, random values, static properties or superglobals in `render()` or a function component (W008). Load data in `mount()` or a handler.
9. **Use a class for state**: `#[State]` goes on a public property of a `#[Component]` class. Hook functions like `useState` don't exist (E020). A `#[State]` property can't be readonly (E041).
10. **Pass a handler, don't call it**: `onClick={{ save }}` or `onClick={{ remove(item) }}`, never `mount` or `render` (E046). The arguments must fit the method (E047).
11. **Give each list item a `key`** (W002).
12. **Use events the browser sends**: `onClick`, `onChange`, `onInput`, `onSubmit`, `onKeyDown`… not `onMouseEnter` (W003).
13. **Use `#[Page]` for a URL**: not `export default` (E050), and not Symfony's `#[Route]` on a function (E052). A page isn't a tag (E056).
14. **Give a backed enum prop a case's value**: `variant="outline"` (E018).
15. **Keep security in the database**: the user can replay an older state, so limits and permissions never live in `#[State]`. Put filters, tabs and page numbers in the URL with `#[Url]`.
16. **Update a far component with an event**: when a handler changes data that another component shows, like the cart counter of the header, dispatch a domain event and add `#[On(CartChanged::class)]` to that component. Don't pass state up through the layout. See [Update Other Components With Events](events.md#update-other-components-with-events).

## Find and Check

| Task | Command | MCP tool |
|---|---|---|
| Find a doc, component or example for a task | `phemc search "<task>"` | `phem_search` |
| Read a doc or a section | `phemc docs <key>` (`--toc` lists the keys) | `phem_doc` |
| List the components of the app and its packages | `phemc components` | `phem_components` |
| Read a component's props, context and anatomy | `phemc components <name>` | `phem_component` |
| Read an example as a complete file | `phemc examples <name>` | `phem_examples` |
| Check a file after a change | `phemc check <file>` | `phem_check` |

Run the commands from the project root with `vendor/bin/phemc`. See [Use Phem with coding agents](ai-agents.md).
