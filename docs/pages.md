# Build pages and routes

A page is a component with a URL. This guide shows you how to declare a page, wrap the pages in the HTML document of your app, render the root element, load the routes of the pages, read and convert route values, link to a page, and redirect before a page renders.

## Declare a page

Add `#[Page]` to a class or a function to make it a page. A page needs no `#[Component]`, and by convention its name ends with `Page` (see [Organize the UI](structure.md#organize-the-ui)):

```php
use Phem\Attribute\Page;
use Phem\{Head, Node};

use function App\Ui\Layout\Document;

#[Page('/')]
final class HomePage
{
    public function render(): Node
    {
        return (
            <Document>
                <Head><title>Home</title></Head>
                <h1>Welcome to my app</h1>
            </Document>
        );
    }
}

#[Page('/about')]
function AboutPage(): Node
{
    return <Document><Head><title>About us</title></Head><h1>About us</h1></Document>;
}
```

`#[Page]` extends the Symfony `#[Route]` attribute, so it takes the same options: `name`, `methods`, `requirements`, `defaults`, `host` and the others. Repeat it to give a page more than one URL. With no `name`, the route name comes from the class: `App\Ui\Example\CounterPage` becomes `app_ui_example_counterpage`, and the next routes of the page get `app_ui_example_counterpage_1`, `_2` and so on. A link with the class of the page (`path(CounterPage)`, `RedirectTo`) goes to its first route. Markup links to a page with its class, so most pages need no `name` (see [Link to a page](#link-to-a-page)). On a function, use `#[Page]`, not `#[Route]` (E052). `#[Page]` takes `firewall` (the firewall that matches the route, a `#[Route]` option of Symfony 8.2) with all the supported versions of Symfony: it sets the `_firewall` default. `#[Page]` also takes `offline`: see [Keep private data out of the cache](pwa.md#keep-private-data-out-of-the-cache). To let a shared HTTP cache keep the response of a page, add `#[Cache]` (see [Cache pages in an HTTP cache](caching.md)).

The parameters of a function page get the same arguments as a Symfony controller: route values, the `Request`, services, `#[CurrentUser]` and the other value resolvers. A function page returns its markup, or a `RedirectTo` to send the browser to another page (see [Redirect before a page renders](#redirect-before-a-page-renders)).

## Wrap the pages in a document

The application owns the HTML document. It’s a component in the `.phem` sources like any other: it returns the `<html>` element and prints the page content in a `<Root>`. Phem adds the `<!DOCTYPE html>`:

```php
<?phem

namespace App\Ui\Layout;

use Phem\Attribute\Component;
use Phem\{Head, Html, Node, Root};

#[Component]
function Document(Html $children): Node
{
    return (
        <html lang="en">
            <head>
                <meta charset="utf-8" />
                <Head>
                    <title>My app</title>
                    <meta name="description" content="The app of the team" />
                </Head>
                {{ head() }}
                {{ importmap('app') }}
            </head>
            <body><Root>{{ children }}</Root></body>
        </html>
    );
}
```

Each page renders its content inside the document, and sets its title in a `<Head>`, as `HomePage` does above (see [Set the title and the meta tags](#set-the-title-and-the-meta-tags)). The `<Head>` of the document gives the defaults, and `{{ head() }}` prints the tags. For another layout, such as an admin area, write another document component and use it in the pages of that area.

### Set the title and the meta tags

`<Head>` (`Phem\Head`) is the built-in component that holds the `<title>`, `<meta>` and `<link>` tags of a page. Import it with `use Phem\Head;`. The document prints the winning tags of all the `<Head>` tags of the page with `{{ head() }}` in its `<head>`. A page, or any component of the page, can have a `<Head>`:

```php
use Phem\Attribute\{Page, State};
use Phem\{Head, Node};

use function App\Ui\Layout\Document;

#[Page('/inbox')]
final class InboxPage
{
    #[State] public int $unread = 3;

    public function read(): void
    {
        --$this->unread;
    }

    public function render(): Node
    {
        return (
            <Document>
                <Head>
                    <title>({{ unread }}) Inbox</title>
                    <meta name="description" content="{{ unread }} unread messages" />
                    <meta property="og:title" content="Inbox" />
                </Head>
                <button type="button" onClick={{ read }}>Read one</button>
            </Document>
        );
    }
}
```

`GET /inbox` renders:

```html
<head>
  <meta charset="utf-8">
  <template data-phem-head="4"><title>My app</title><meta name="description" content="The app of the team"></template>
  <title data-phem-head="">(3) Inbox</title>
  <meta name="description" content="3 unread messages" data-phem-head="">
  <meta property="og:title" content="Inbox" data-phem-head="">
  <script type="importmap">…</script>
</head>
<body>
  <div id="phem-root" data-controller="phem" …>
    <phem-c data-phem-c="phem57010d97c286">
      <template data-phem-head="8"><title>(3) Inbox</title><meta name="description" content="3 unread messages"><meta property="og:title" content="Inbox"></template>
      <button type="button" data-phem-on-click="…">Read one</button>
    </phem-c>
  </div>
</body>
```

A `<Head>` renders an inert `<template data-phem-head>` with its tags where it stands. `{{ head() }}` prints the winning tags of all the templates of the page, each with `data-phem-head`. The templates stay in the page, so a morph, a streamed boundary or a push changes them with the rest of the page. After each change, the `phem` controller puts the winning tags in `<head>` again: it changes only the tags with `data-phem-head`.

The rules:

- **Allowed tags**: a `<Head>` can have `<title>`, `<meta>` and `<link>` tags. Another element, or text, throws a `\LogicException` when the page renders. A component tag in a `<Head>` is an error (E069). `<Head>` takes no props (E011).
- **Duplicates**: all the `<title>` tags are duplicates. Two `<meta>` tags are duplicates when they have the same `name`, `property` or `http-equiv` (in this order, with no case), or when both have `charset`. Two `<link>` tags are duplicates only when they are the same.
- **The deepest tag wins**: `data-phem-head` on a template is its depth. A component is two levels deeper than the markup that renders it, and the content of a slot is one level deeper than the component that prints it. So the tags of the page win over the defaults of its document and of its layouts, because the page gives their content. The tags of a component in the page win over the tags of the page. With the same depth, the last tag in the page wins. The first tag of a key gives the place of the winning tag in `<head>`.
- **Events**: the template of a component that an event renders again changes with the morph, and `document.title` becomes "(2) Inbox". When a component goes away, or a `{% if %}` hides its `<Head>`, its template goes away, and the next tag wins: the title of the page comes back.
- **Streamed boundaries**: a `<Head>` in a `<Suspense>` boundary is in the chunk of the boundary (see [Load slow content after the page](resilience.md#load-slow-content-after-the-page)). The controller puts its tags in `<head>` at the end of the stream. A boundary that fails shows its fallback, and the tags of its content go away.
- **Pushes**: a `<Head>` in a pushed item or a refresh comes with the push, and its tags change `<head>` too.
- **One element**: the template is an element. A component that renders a `<Head>` next to its root element gets a `<phem-c>` around its HTML (see [Markup rules](syntax.md#markup-rules)). `<phem-c>` has `display: contents`, so the layout doesn’t change, but it isn’t valid in a `<table>`, a `<tr>` or a `<select>`. To keep the root element, put the `<Head>` inside it: `<article><Head>…</Head>…</article>`.

Print `{{ head() }}` in the `<head>` of the document only: when a page has `<Head>` tags and its document doesn’t print `{{ head() }}`, the render throws a `\LogicException`. Put the default tags of the document in a `<Head>` too, not directly in `<head>`: the controller doesn’t change a tag with no `data-phem-head`, so a `<title>` of the document would stay next to the title of the page.

A `<title>` outside a `<Head>` isn’t the page title, and `phemc` reports it (W005). A `<title>` inside a `<Head>` or an `<svg>` is valid.

## Render the root element

`<Root>` (`Phem\Root`) is the built-in component that renders the root element of a page. Import it with `use Phem\Root;`:

| In the document | Renders |
|---|---|
| `<Root>{{ children }}</Root>` | `<div id="phem-root" data-controller="phem" …>` with the page |
| `<Root tag="main" className="app">{{ children }}</Root>` | The same, with another tag and more attributes |

The root element carries the attributes of the `phem` Stimulus controller, which pass the component state to the controller. Its props work this way:

- **`tag`**: the tag name, `div` by default
- **Other props**: attributes, as on an element (`className`, a class list, `style`, `data-*`)
- **`id`**: `phem-root` by default. `id={{ null }}` removes it
- **`data-controller`, `data-action`**: your values come after the Phem values
- **State attributes**: you can’t change them, and the root element can’t have an event handler

A page renders exactly one `<Root>`. A page with no `<Root>` or with two is an error, and so is a `<Root>` in a Twig template outside a page.

Events render only the components that can change (see [Keep `render()` pure](components.md#keep-render-pure)), and the browser updates only the content of the `<Root>`. The document around it, such as the title or a footer, doesn’t change. A component after the root element renders, but the `phem` controller doesn’t receive its DOM events. The browser sends the events of a page to the page URL, and only a page route runs them. A page in a modal sends its events to its own URL (see [Open a page in a modal](#open-a-page-in-a-modal)).

## Load the routes of the pages

A Symfony application (7.4 and later) imports the `routing.controllers` resource in `config/routes.yaml`, which holds the routes of the `#[Route]` controllers. `PhemBundle` adds the routes of the `#[Page]` pages to that resource, so the pages need no routes file:

```yaml
controllers:
    resource: routing.controllers
```

An application without this resource, created before Symfony 7.4, imports the pages with the `phem` type:

```yaml
# config/routes/phem.yaml
phem:
    resource: .
    type: phem
```

Use only one of the two. With both, each page gets its routes twice, and the last import replaces the routes of the first.

### Route a page from a route file

A page can have a route in a route file, as a controller can. Set the page as the controller of the route:

```yaml
# config/routes.yaml
blog_archive:
    path: /archive/{page}
    controller: App\Ui\BlogPage
    defaults: { page: 1 }
```

The route is a page route, as a `#[Page]` route is: it gets the route values, the events and the access rules of the page. Use it to give a page a second URL, or to put the page of a package at your own path. A function page works the same way: `controller: App\Ui\TagsPage`.

To keep all the routes of a page in your route files, give the page a `#[Page]` with no path. Phem then adds no route for it:

```php
#[Page]
final class BlogPage
{
    #[Path] public int $page;
}
```

The first route of such a page has the name of the page as an alias, so `path('App\\Ui\\BlogPage')` and `RedirectTo` work. A page of your app with no path and no route in a route file is an error when the routes load. The controller can also be a parameter: `controller: '%app.blog_page%'`.

The route values of a route file need a `#[Path]` property or a parameter, as the values of a `#[Page]` route do. The values that an import adds to a `#[Page]` route, such as `prefix: /{tenant}` or the `defaults` of the import, don't need one.

The default values of the `#[Path]` properties and the parameters apply only to the `#[Page]` routes (see [Make a route value optional](#make-a-route-value-optional)). In a route file, set the defaults of the route, as for a controller.

## Read route values

A class page receives a route value in a public `#[Path]` property whose name is the name of the route value. A function page receives it in the parameter with that name:

```php
use Phem\Attribute\{Page, Path};
use Phem\Head;

#[Page('/items/{id}', requirements: ['id' => '\d+'])]
final class ItemPage
{
    #[Path]
    public int $id;

    public function render(): Node
    {
        return <Document><Head><title>Item {{ id }}</title></Head><h1>Item {{ id }}</h1></Document>;
    }
}

#[Page('/tags/{name}')]
function TagPage(string $name): Node
{
    return <Document><Head><title>Tag {{ name }}</title></Head><h1>{{ name }}</h1></Document>;
}
```

Each route value needs a `#[Path]` property or a parameter. Phem converts the value to the declared type, so `/items/3` sets `$id = 3`. A value that doesn’t fit the type returns a 404 response. A type with no converter, such as a backed enum, is an error of the page: add a converter for it (see [Convert route values to your own types](#convert-route-values-to-your-own-types)).

A Doctrine entity type receives the entity. `{scientist}` finds it by its identifier, and `{id:scientist}` maps the route value `id` to the property `scientist`. When no entity matches, the page returns a 404, but a nullable property (`?Scientist`) gets `null`:

```php
#[Page('/scientists/{id:scientist}')]
final class ScientistPage
{
    #[Path] public Scientist $scientist;
}
```

For other types, such as a date or a value object, see [Other types of route values](#convert-route-values-to-your-own-types).

### Make a route value optional

A default value makes a route value optional, as a default value does for a parameter of a Symfony controller. The default value of the `#[Path]` property or of the parameter becomes the default of the route:

```php
#[Page('/blog/{page}', requirements: ['page' => '\d+'])]
final class BlogPage
{
    #[Path] public int $page = 1;
}

#[Page('/tags/{sort}')]
function TagsPage(Sort $sort = Sort::Name): Node
{
    // ...
}
```

`/blog` renders `BlogPage` with `$page = 1`, and `/blog/3` renders it with `$page = 3`. `path('App\\Ui\\BlogPage')` generates `/blog`. A backed enum gives its value to the route (`'name'`). Your converter of the enum type turns it back into the enum (see [Convert route values to your own types](#convert-route-values-to-your-own-types)). A mapped value gets the default of its property: `{id:scientist}` and `?Scientist $scientist = null` make `/scientists` match with no scientist, and Phem doesn't query the database. An untyped property has the default `null`, as in PHP, so `#[Path] public $page;` makes `{page}` optional too.

A default in the `defaults` option of the route comes first. Only a scalar, `null` or a backed enum can be a route default. Phem ignores the other default values, such as an object.

As in Symfony, only the last route values of a path can be optional. A default value of another route value doesn't become a route default, so a URL without this value is still an error:

```php
#[Page('/notes/{id}/edit')]
final class EditNotePage
{
    #[Path] public int $id = 0; // `/notes/edit` doesn't match, and path() needs the id
}
```

With localized paths, a route value is optional only when it is optional in all the paths.

### Convert route values to your own types

A converter turns a route value into another type, such as a date, an enum or a value object. Create a service that implements `Phem\Path\PathValueConverter`:

```php
use Phem\Path\{PathProp, PathValueConverter};

final class DateConverter implements PathValueConverter
{
    public function supports(PathProp $prop): bool
    {
        return \DateTimeImmutable::class === $prop->type->getName();
    }

    public function convert(PathProp $prop, mixed $value): ?\DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value)
            ?: throw new \UnexpectedValueException(\sprintf('"%s" is not a date.', $value));
    }
}
```

A `#[Path]` property of that type now receives the converted value:

```php
#[Page('/agenda/{day}')]
final class AgendaPage
{
    #[Path] public \DateTimeImmutable $day;
}
```

Throw an `\UnexpectedValueException` when the value doesn’t fit, and the page returns a 404. Your app’s converters run before the built-in ones.

A link doesn’t convert the value back. Give the route value itself: `path(AgendaPage, {day: '2026-11-10'})`, or `['day' => $day->format('Y-m-d')]` in PHP.

## Link to a page

Link to a page with its class or its function in `path()`, or in `url()` for an absolute URL. Import the page with `use` (or `use function`), as for a component tag:

```php
use App\Entity\Scientist;
use App\Ui\Scientists\ScientistPage;
use Phem\Attribute\Component;
use Phem\Node;

use function App\Ui\HomePage;

#[Component]
function ScientistLink(Scientist $scientist): Node
{
    return (
        <nav>
            <a href={{ path(HomePage) }}>Home</a>
            <a href={{ path(ScientistPage, {scientist: scientist, tab: 'papers'}) }}>{{ scientist.name }}</a>
        </nav>
    );
}
```

With the route `/scientists/{id:scientist}` of `ScientistPage`, the links render this way:

```html
<nav>
    <a href="/">Home</a>
    <a href="/scientists/5?tab=papers">Marie Curie</a>
</nav>
```

The values are by prop or by route value:

- **A prop with a route value** gives its route value: `{scientist: scientist}` gives `id`. An entity gives the value of the mapped field (`id` of `{id:scientist}`, `slug` of `{slug:post}`): its identifier, or a public property or a getter of the field. A prop with two route values (`/blog/{year:post.year}/{slug:post}`) gives the two. `{id: 5}` works too.
- **A backed enum** gives its value.
- **`_fragment`** sets the fragment of the URL: `{_fragment: 'comments'}` gives `#comments`.
- **The other values** go to the query string (`tab=papers`).

The third argument works as in Twig: `path(ScientistPage, {...}, true)` gives a relative path, and `url(ScientistPage, {...}, true)` gives a URL with no scheme (`//example.com/...`).

`phemc` checks that the class is a page with a route (E063). A page of a package has a route only when your app imports the pages of the package (see [Import the pages of a package](packages.md#import-the-pages-of-a-package)). The same values work in PHP, in `RedirectTo` and in `PageUrlGenerator::generate()`: `new RedirectTo(ScientistPage::class, ['scientist' => $scientist])`. Markup also reads the cases of an enum with its class name (see [Classes in markup](syntax.md#classes-in-markup)).

### Link to a part of the page

A link that changes only the hash of the page starts no Turbo visit. The browser does its native jump, and the focus does not go to `<body>`. This applies to `href="#"`, `href="#comments"`, and a URL with the same path and query string as the page:

```html
<a href="#">Top</a>
<a href="#comments">Comments</a>
```

A click on **Top** scrolls to the top of the page and sets the URL to `…#`. The page does not load again. With `data-turbo-action="replace"` on the link, the jump replaces the history entry and adds no new entry.

## Open a page in a modal

Add `phem:modal` to a link to open its page in a modal over the current page. The URL changes to the URL of the link, so the user can share it. The current page stays under the modal, with its scroll position and its state:

```php
<?phem

namespace App\Ui\Photos;

use App\Entity\Photo;
use App\Repository\PhotoRepository;
use Phem\Attribute\{Page, Path, State};
use Phem\{Head, Node};

use function App\Ui\Layout\Document;

#[Page('/photos')]
final class GalleryPage
{
    public function __construct(
        private readonly PhotoRepository $repository,
    ) {
    }

    public function render(): Node
    {
        $photos = $this->repository->latest();

        return (
            <Document>
                <Head><title>Gallery</title></Head>
                {% for photo in photos %}
                    <a key={{ photo.id }} href={{ path(PhotoPage, {photo: photo}) }} phem:modal>
                        <img src={{ photo.thumb }} alt={{ photo.name }} />
                    </a>
                {% endfor %}
            </Document>
        );
    }
}

#[Page('/photos/{id:photo}')]
final class PhotoPage
{
    #[Path] public Photo $photo;
    #[State] public int $likes = 0;

    public function like(): void
    {
        ++$this->likes;
    }

    public function render(): Node
    {
        return (
            <Document>
                <Head><title>{{ photo.name }}</title></Head>
                <img src={{ photo.url }} alt={{ photo.name }} />
                <button onClick={{ like }}>Like ({{ likes }})</button>
            </Document>
        );
    }
}
```

The link renders with `data-phem-modal`. After a click, the browser shows `/photos/42`, and the page has a `<dialog>` with the root element of `PhotoPage`, with no document around it:

```html
<a href="/photos/42" data-phem-modal><img src="/thumbs/42.jpg" alt="Sunset"></a>

<dialog data-phem-modal-route aria-label="Sunset">
    <button type="button" data-phem-modal-close aria-label="Close">×</button>
    <div data-controller="phem" data-phem-url-value="https://example.com/photos/42" …>
        <img src="/photos/42.jpg" alt="Sunset">
        <button>Like (0)</button>
    </div>
</dialog>
```

The modal works this way:

- **The page loads as a normal page.** The browser fetches the page of the link, with the `X-Phem-Modal: 1` header, and takes its `<Root>`. The page doesn’t need a change: the same `PhotoPage` is a full page and the content of a modal. A page can read the header to render less in a modal: `$request->headers->has('X-Phem-Modal')`. Then add `Vary: X-Phem-Modal` to its response, so an HTTP cache keeps the two versions apart.
- **Each page keeps its events.** The events of the modal go to `/photos/42`, and the events of the gallery go to `/photos`, also while the modal is open. Each event changes only the components of its own page. When the two pages have an element with the same `id` (a field of the same component), the id refers to the element of the modal while it is open: a `<label for>`, a `form="…"` and `document.getElementById()` find it.
- **The history works.** Back closes the modal, and Forward opens it again. Escape, a click on the backdrop and the close button go back in the history to the page under the modal, also after a link to another page or to a fragment in the modal. A link to a fragment (`href="#comments"`) keeps the modal open. A page in the modal with a `data-phem-guard` and a changed field asks before it leaves, with the browser's `confirm()`: on a close, on Back, and on a `phem:modal` link in it. When the browser blocks the dialog, the modal closes (see [Warn before leaving with unsaved changes](forms.md#warn-about-unsaved-changes)).
- **The page in the modal sets the head.** Its `<Head>` tags win while the modal is open: the title of the browser tab, the `<meta>` tags and the `<link>` tags. The tags of the page under the modal come back when the modal closes. A page with another document (another layout) also gets the stylesheets and the `<style>` blocks of its `<head>` while the modal is open, but not its importmap: the page under the modal must load its JavaScript. The scripts of the page in the modal run, as in a full load. A script with the `nonce` of another response doesn’t run under a CSP with nonces.
- **A reload shows the full page.** So does a visit to the URL, a shared link, and a click with Ctrl or Cmd (a new tab).
- **A `phem:modal` link in the modal replaces the page in the modal**, with a new history entry. Another link visits its page, as usual.

The browser visits the page of the link as usual when the link can’t open in a modal: a link with a `target` or a `download`, a link to another origin, and a response that isn’t a page of the same origin with a `<Root>` (an error, or a redirect to another site).

`phem:modal={{ expr }}` turns it on only when the value is `true`. A `#[Url]` property of the page in the modal changes the URL, but it replaces the history entry of the modal and adds no entry. While the modal is open, a push (see [Real-time updates](real-time.md)) changes the elements of the page that receives it. An element of the document out of the two root elements, such as a header, belongs to the page under the modal: only its pushes change it.

### Style the modal

`phem.css` gives the dialog a default look: a box in the center of the screen, a dark backdrop, and the close button at the top right. The rules are in `:where()`, so a rule of your CSS replaces them:

```css
dialog[data-phem-modal-route] { width: min(64rem, 100vw); border-radius: 0; }
dialog[data-phem-modal-route]::backdrop { background: rgb(0 0 0 / 0.8); }
[data-phem-modal-close] { font-size: 2rem; }
```

The close button has the label "Close" for screen readers. Give it the label in the language of your app with `data-phem-modal-close-label` on the `<Root>` of the document:

```php
<body><Root data-phem-modal-close-label="Cerrar">{{ children }}</Root></body>
```

## Redirect before a page renders

A page can redirect when the browser opens it, for example after it checks a link token. Return a `RedirectTo` from a function page, or from the `mount()` of a class page. The page doesn’t render, and the response is a `302`:

```php
use Phem\Attribute\Page;
use Phem\RedirectTo;

use function App\Ui\Account\AccountPage;
use function App\Ui\Account\LinkVoidPage;

#[Page('/v/{token}', requirements: ['token' => Customers::TOKEN_PATTERN])]
function VerifyLink(string $token, VerifyLinks $links): RedirectTo
{
    return $links->verify($token)
        ? new RedirectTo(AccountPage(...), headers: ['Referrer-Policy' => 'no-referrer'])
        : new RedirectTo(LinkVoidPage(...));
}
```

`GET /v/abc123` with a valid token gets this response, with no HTML:

```http
HTTP/1.1 302 Found
Location: /account
Referrer-Policy: no-referrer
```

A function page can return a `RedirectTo` or markup. Declare the return type as `RedirectTo|Node`. In a class page, `mount()` returns `?RedirectTo`, and `null` renders the page:

```php
use App\Entity\Order;
use Phem\Attribute\{Page, Path, State};
use Phem\{Head, Node};
use Phem\RedirectTo;

use function App\Ui\Layout\Document;

#[Page('/orders/{id:order}')]
final class OrderPage
{
    #[Path] public Order $order;
    #[State] public string $note = '';

    public function mount(): ?RedirectTo
    {
        if ($this->order->isArchived()) {
            return new RedirectTo(ArchivedOrderPage::class, ['order' => $this->order]);
        }

        $this->note = $this->order->note;

        return null;
    }

    public function render(): Node
    {
        return (
            <Document>
                <Head><title>Order {{ order.id }}</title></Head>
                <h1>Order {{ order.id }}</h1>
                <p>{{ note }}</p>
            </Document>
        );
    }
}
```

`ArchivedOrderPage` is another class page in the same namespace, with the route `/orders/{id:order}/archived`: the prop `order` gives the route value `id` (see [Link to a page](#link-to-a-page)).

In an event, a page redirects only when it renders, and then the browser visits the URL, as for a handler that redirects:

- A page with `#[State]` runs `mount()` only on the first render, so it doesn’t redirect in an event.
- A function page, or a page with no `#[State]`, renders before the handler. If it returns a `RedirectTo` then, the handler doesn’t run.
- After the handler, the page renders again only when the handler is a method of the page, or when the handler calls `$reply->refresh()`. A handler of a child component doesn’t make the page redirect.

Only a page can redirect from `mount()`. A component that isn’t a page throws a `LogicException`, so return the `RedirectTo` from a handler instead.
