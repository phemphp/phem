# Build Pages and Routes

A page is a component with a URL. You don't write a controller or a routes file: add `#[Page]`, and Phem registers the Symfony route for you.

## Declare a Page

Add `#[Page]` to a class or a function. A page doesn't need `#[Component]`, and by convention its name ends with `Page` (see [Organize the UI](structure.md#organize-the-ui)):

```php
use Phem\Attribute\Page;
use Phem\Node;

use function App\Ui\Layout\Document;

#[Page('/')]
final class HomePage
{
    public function render(): Node
    {
        return (
            <Document title="Home">
                <h1>Welcome to my app</h1>
            </Document>
        );
    }
}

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

`#[Page]` extends Symfony's `#[Route]`, so it takes the same options: `name`, `methods`, `requirements`, `defaults`, `host` and so on. Repeat it to give a page more than one URL. On a function, use `#[Page]`, not `#[Route]` (E052).

You rarely need a `name`, because markup links to a page by its class (see [Link to a page](#link-to-a-page)). Without one, the route name comes from the class: `App\Ui\Example\CounterPage` becomes `app_ui_example_counterpage`, and its extra routes get `_1`, `_2`, and so on. A link to the class goes to its first route.

`#[Page]` has a few options of its own:

- **`firewall`**: the firewall that matches the route. It's the Symfony 8.2 `#[Route]` option, and it works on every supported Symfony version.
- **`offline`**: whether the PWA keeps a copy of the page (see [Keep private data out of the cache](pwa.md#keep-private-data-out-of-the-cache)).

To let a shared HTTP cache keep a page's response, add `#[Cache]` (see [Cache pages in an HTTP cache](caching.md)).

A function page's parameters get the same arguments as a Symfony controller: route values, the `Request`, services, `#[CurrentUser]` and the other value resolvers. It returns its markup, or a `RedirectTo` (see [Redirect before a page renders](#redirect-before-a-page-renders)).

A class page's `mount()` gets the same arguments, except route values: those go to [`#[Path]` properties](#read-route-values), and a `mount()` parameter with the name of a route value doesn't get it. For example, `public function mount(#[CurrentUser] User $user): void` gets the logged-in user without a `Security` service in the constructor.

## Wrap the Pages in a Document

Your app owns the HTML document. It's a regular component that returns the `<html>` element and prints the page in a `<Root>`. Phem adds the `<!DOCTYPE html>`:

```php
<?phem

namespace App\Ui\Layout;

use Phem\Attribute\Component;
use Phem\{Head, Html, Node, Root};

#[Component]
function Document(Html $children, string $title = 'My app'): Node
{
    return (
        <html lang="en">
            <head>
                <meta charset="utf-8" />
                <Head>
                    <title>{{ title }}</title>
                    <meta name="description" content="The app of the team" />
                </Head>
                {{ head() }}
                {{ importmap('app') }}
            </head>
            <body>
                <Root>{{ children }}</Root>
            </body>
        </html>
    );
}
```

Each page renders its content inside the document and passes its title with the `title` prop, as `HomePage` does above: `<Document title="Home">`. The document renders the title in its own `<Head>`, outside `<Root>`, so it stays the same after an event. For a title that changes with the state, or for more `<meta>` and `<link>` tags, put a `<Head>` in the page (see below). For another layout, such as an admin area, write another document component and use it in that area's pages.

### Keep a Layout Between Visits

A Turbo visit renders the next page on the server and swaps the `<body>`, so a sidebar loses its scroll position, an open menu closes, and the layout's `#[State]` starts over. To keep them, mark the layout component inside `<Root>` with `persistent: true`:

```php title="src/Ui/Layout/AppLayout.phem"
<?phem

namespace App\Ui\Layout;

use Phem\Attribute\{Component, Prop, State};
use Phem\{Html, Node};

#[Component(persistent: true)]
final class AppLayout
{
    #[Prop] public string $section = '';
    #[Prop] public Html $children;
    #[State] public bool $collapsed = false;

    public function toggle(): void
    {
        $this->collapsed = !$this->collapsed;
    }

    public function render(): Node
    {
        return (
            <div className="app">
                <nav id="sidebar" className={{ collapsed ? 'collapsed' : '' }}>
                    <button onClick={{ toggle }}>{{ collapsed ? 'Expand' : 'Collapse' }}</button>
                    <a href="/inbox">Inbox</a>
                    <a href="/settings">Settings</a>
                </nav>
                <main>
                    <h2>{{ section }}</h2>
                    {{ children }}
                </main>
            </div>
        );
    }
}
```

Each page wraps its content in the layout, inside the document:

```php title="src/Ui/Inbox/InboxPage.phem"
#[Page('/inbox')]
final class InboxPage
{
    public function render(): Node
    {
        return (
            <Document title="Inbox">
                <AppLayout section="Inbox">
                    <p>3 new messages</p>
                </AppLayout>
            </Document>
        );
    }
}
```

Collapse the sidebar on `/inbox`, then click "Settings". The browser sends the layout's state with the visit, and `/settings` renders `AppLayout` with `collapsed` still `true`. Instead of swapping the `<body>`, the client morphs it, so the layout's elements stay in the page: the sidebar keeps its scroll position, a menu stays open, an `<audio>` keeps playing, and the layout's Stimulus controllers stay connected. The props (`section`), the page's content and the page's own state are new, and the window scrolls to the top as on any visit.

The server marks the layout's element with its identity and its signed state:

```html
<div class="app" data-phem-c="phem1a2b3c4d5e6f"
     data-phem-persist="App\Ui\Layout\AppLayout"
     data-phem-persist-state="{
&quot;collapsed&quot;:true
}|8c1f…e27a.1765000000.3f9a…">
```

The Back and Forward buttons keep the current layout state too. When the cached copy of the page has an older state, the client gets the page again with the current one. If you start another visit before that request finishes, the client drops it and shows the cached copy, and your new page renders right after.

Keeping the layout's elements needs Turbo 8.0.14 or later, the first version with `Turbo.morphBodyElements`. With an older Turbo, the layout still keeps its state, but the visit swaps the `<body>` as usual.

A few rules apply:

- The layout is kept only between two pages that render the same component with the same `key`. `<AppLayout key="admin">` is a different layout from `<AppLayout>`. A visit to a page without it swaps the `<body>` as usual.
- A kept layout doesn't run `mount()` again and doesn't read its `#[Url]` properties: its state comes from the previous page. A layout with no `#[State]` has nothing to keep, so its `mount()` runs on each page, and so does the `mount()` of a layout with a [feed](feeds.md): the next page has no items to give it.
- The state goes in the `X-Phem-Persist` request header, which is limited to 4 KB. Above that, the browser warns in the console and the next page renders the layout fresh.
- The signature follows `state_max_age` and `state_bind_session`, like the state of a page. Each event signs it again, so a layout state expires only after `state_max_age` without an event, as the page does.
- The value also carries a hash of the names and types of the layout's `#[State]` properties, and the signature covers it. After a deploy that changes them, the state that a browser still holds is no longer valid, and the layout starts fresh. The same goes for a state that the class can't take anymore, like an enum case you removed: the visit renders the layout fresh instead of failing.
- A Turbo form sends the state too, and so does the redirect after it, so a form submit doesn't reset the layout. A request of a `<turbo-frame>` doesn't send it, but a link or a form inside a frame that targets `_top` does: that's a visit.
- The morph matches the layout's element by its position among the persistent elements, so it's kept even when the new page renders other content before it or gives it another `id`. After the morph, it has the `id` of the new page.
- The response of a page with a persistent layout has `Vary: X-Phem-Persist`, so an HTTP cache doesn't give a visit the response of another layout state.
- A function component can be persistent too. It has no state, so only its elements are kept.
- A page with `#[Cache]` keeps the layout's elements but not its state: a shared cache serves the same response to every visitor.
- A modal route (`phem:modal`) doesn't use it.
- The layout must render inside `<Root>`. Putting `persistent` on the document, or on a component outside `<Root>`, throws an error.

> [!WARNING]
> The browser keeps the layout's state and sends it with each visit. It can send back an older state that the server signed for that layout, so keep limits and security decisions out of it (see [Keep security decisions out of the state](security.md#keep-security-decisions-out-of-the-state)).

### Set the Title and the Meta Tags

The `title` prop of the document covers most pages. When a page needs more, `<Head>` (`Phem\Head`) holds its `<title>`, `<meta>` and `<link>` tags. Any component on the page can have one, and the document prints the winning tags with `{{ head() }}`. Its tags update with events, so this inbox shows the unread count in the tab title:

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

`GET /inbox` renders the page's tags in `<head>`, in place of the document's defaults:

```html
<head>
  <meta charset="utf-8">
  <template data-phem-head="4">
    <title>My app</title>
    <meta name="description" content="The app of the team">
  </template>
  <title data-phem-head="">(3) Inbox</title>
  <meta name="description" content="3 unread messages" data-phem-head="">
  <meta property="og:title" content="Inbox" data-phem-head="">
  <script type="importmap">…</script>
</head>
```

Each `<Head>` renders an inert `<template data-phem-head>` where it stands, so the tags update with the rest of the page. Click **Read one**, and the tab title becomes "(2) Inbox". When a component goes away, or a `{% if %}` hides its `<Head>`, the next tag wins again. This works for streamed `<Suspense>` boundaries and pushes too.

Which tag wins:

- **Duplicates**: every `<title>` is a duplicate of the others. Two `<meta>` tags are duplicates when they share a `name`, `property` or `http-equiv`, or both have `charset`. Two `<link>` tags are duplicates only when they're identical.
- **The deepest tag wins**: a page's tags beat its document's and layouts' defaults, and a component's tags beat the page's. At the same depth, the last one wins.

A few rules to keep in mind:

- A `<Head>` can hold only `<title>`, `<meta>` and `<link>`. Anything else throws a `\LogicException` when the page renders. A component tag inside it is E069, and `<Head>` takes no props (E011).
- Print `{{ head() }}` in the document's `<head>`: a page with `<Head>` tags whose document doesn't print it throws a `\LogicException`.
- A `<title>` written directly in the document's `<head>` is its default title too, as if it were in a `<Head>`. If that `<head>` doesn't print `{{ head() }}`, `phemc` adds it at the end, so a document with just `<title>{{ title }}</title>` works and a page's `<Head>` still replaces the title.
- Put the document's other default tags (`<meta>`, `<link>`) in a `<Head>` if a page should replace them. Written directly in `<head>`, they have no `data-phem-head`, so they stay next to the page's tags.
- Any other `<title>` outside a `<Head>` (or an `<svg>`) isn't the page title, and `phemc` reports W005.

> [!NOTE]
> The template is an element. A component that renders a `<Head>` next to its root element gets a `<phem-c>` wrapper (see [Markup rules](syntax.md#markup-rules)), which isn't valid inside a `<table>`, `<tr>` or `<select>`. Put the `<Head>` inside the root element instead: `<article><Head>…</Head>…</article>`.

### Preload Resources

A font, a hero image or a CDN that a component needs is found late: the browser sees it only when it reads the CSS or reaches the tag. Put a `<link rel="preload">` or `<link rel="preconnect">` in the component's `<Head>`, and the browser starts loading it from the page's `<head>`. For the main image of a page, use [`<Image priority>`](images.md#load-the-main-image-first), which writes the preload for you:

```php
use Phem\Attribute\Component;
use Phem\{Head, Node};

#[Component]
function Hero(): Node
{
    return (
        <section class="hero">
            <Head>
                <link rel="preload" href={{ asset('fonts/inter.woff2') }} as="font" type="font/woff2" crossorigin />
                <link rel="preconnect" href="https://cdn.example.com" />
            </Head>
            <h1>Welcome</h1>
        </section>
    );
}
```

Only the components that render on the page add their links, so a page without `Hero` doesn't preload its font. A page that renders `Hero` twice gets each link once.

Phem also sends these hints in HTTP. The response of the page gets a `Link` header with the page's `preload`, `modulepreload` and `preconnect` links, and Phem remembers them for the page's route. The next request to that route gets them in a `103 Early Hints` response before the page renders, so the browser fetches the font and opens the connection while PHP loads the page's data:

```http
HTTP/2 103
link: </assets/fonts/inter-3f2a1b.woff2>; rel="preload"; as="font"; type="font/woff2"; crossorigin, <https://cdn.example.com>; rel="preconnect"

HTTP/2 200
link: </assets/fonts/inter-3f2a1b.woff2>; rel="preload"; as="font"; type="font/woff2"; crossorigin, <https://cdn.example.com>; rel="preconnect"
content-type: text/html; charset=UTF-8
```

What to expect:

- **A route with route values gets only the hints that its URLs share.** The `103` goes to every URL of the route, so a link built from one URL's values, like a product's image, must not reach the others. Phem waits for two different URLs, keeps the links they both have, and each later render drops the links it doesn't have. So `/products/1` and `/products/2` share the font of the layout, but not their images. A route without route values gets the links of its last render.
- **New links show up within a day.** Phem keeps the hints in the `cache.phem.early_hints` pool on `cache.app`, one item per route, for a day after their last change. A render never adds a link to the hints of a route with route values, so a link you add shows in the `103` when the item expires or after a cache clear. The first requests after a deploy or a cache clear send no `103`.
- **Set `framework.trusted_hosts`, or Phem learns no hints.** A visitor can send any `Host` header, and a link built from it, like `absolute_url(asset(...))`, would send every later visitor to that host. With trusted hosts, Symfony rejects another host before the page renders. Without them, the page still gets its `Link` header, but no `103`:

  ```yaml
  # config/packages/framework.yaml
  framework:
      trusted_hosts: ['^example\.com$']
  ```

- **A render for one visitor doesn't change the hints.** The `103` goes to everyone who opens the route, so Phem doesn't keep the hints of a render that read the session (a logged-in user), that a stateless firewall authenticated, or that has a query string, since a visitor can put anything in it. That response still gets its own `Link` header. A page that only logged-in users see never gets a `103`.
- **Only FrankenPHP sends the `103`, and only over HTTP/2 and HTTP/3.** Browsers ignore a `103` over HTTP/1.1, and some HTTP/1.1 clients would take it for the final response. FrankenPHP serves HTTP/2 and HTTP/3 over HTTPS. The `103` goes after the page's controller attributes such as `#[IsGranted]`, so a denied request gets no hints. PHP-FPM doesn't send it, and the `Link` header still lets a CDN such as Cloudflare send its own Early Hints.
- **Only the links of a `<Head>` count.** A `<link>` written directly in the document's `<head>` isn't a hint.

> [!NOTE]
> Use a `<link>` in a `<Head>`, not the `preload()` Twig function of `symfony/web-link`. That function adds the link to the request while the component renders. An event renders only the components that changed, so a skipped component doesn't add its link again, and Phem never puts that link in the `103`.

Set `early_hints: false` in `config/packages/phem.yaml` to turn off the `Link` header and the `103` (see [Configuration](configuration.md)).

## Render the Root Element

`<Root>` (`Phem\Root`) renders the root element of a page. It carries the attributes of the `phem` Stimulus controller, which runs the page's events:

| In the document | Renders |
|---|---|
| `<Root>{{ children }}</Root>` | `<div id="phem-root" data-controller="phem" …>` with the page |
| `<Root tag="main" className="app">{{ children }}</Root>` | The same, with another tag and more attributes |

- **`tag`**: the tag name, `div` by default.
- **Other props** become attributes, as on an element (`className`, `style`, `data-*`).
- **`id`** is `phem-root` by default. `id={{ null }}` removes it.
- **`data-controller` and `data-action`**: your values come after Phem's.
- You can't change the state attributes, and the root element can't have an event handler.

A page renders exactly one `<Root>`. None, two, or a `<Root>` in a Twig template outside a page is an error.

Events only update what's inside `<Root>` (see [Keep `render()` pure](components.md#keep-render-pure)). The document around it, like a footer, doesn't change, and a component outside the root element doesn't get DOM events. A page's events go to the page's URL.

## Load the Routes of the Pages

Symfony 7.4 and later apps import the `routing.controllers` resource in `config/routes.yaml`. `PhemBundle` adds the pages' routes to it, so there's nothing to set up:

```yaml
controllers:
    resource: routing.controllers
```

An app created before Symfony 7.4 imports the pages with the `phem` type instead:

```yaml
# config/routes/phem.yaml
phem:
    resource: .
    type: phem
```

Use only one of the two. With both, each page gets its routes twice.

### Route a Page From a Route File

A page can also be the controller of a route in a route file, for example to give it a second URL, or to put a package's page at your own path:

```yaml
# config/routes.yaml
blog_archive:
    path: /archive/{page}
    controller: App\Ui\BlogPage
    defaults: { page: 1 }
```

It's a full page route: it gets the page's route values, events and access rules. Function pages work the same way (`controller: App\Ui\TagsPage`), and the controller can be a parameter (`'%app.blog_page%'`).

To keep all of a page's routes in your route files, give it a `#[Page]` with no path:

```php
#[Page]
final class BlogPage
{
    #[Path] public int $page;
}
```

Its first route gets the page's class as an alias, so `path()` and `RedirectTo` still work. A page of your app with no path and no route in a route file is an error.

Each route value needs a `#[Path]` property or a parameter, except values that an import adds (`prefix: /{tenant}`, the import's `defaults`). Defaults on `#[Path]` properties apply only to `#[Page]` routes, so set route file defaults in the route, as for a controller.

## Read Route Values

A class page gets a route value in a public `#[Path]` property with the same name. A function page gets it in the parameter with that name:

```php
use Phem\Attribute\{Page, Path};

#[Page('/items/{id}', requirements: ['id' => '\d+'])]
final class ItemPage
{
    #[Path]
    public int $id;

    public function render(): Node
    {
        return (
            <Document title="Item {{ id }}">
                <h1>Item {{ id }}</h1>
            </Document>
        );
    }
}

#[Page('/tags/{name}')]
function TagPage(string $name): Node
{
    return (
        <Document title="Tag {{ name }}">
            <h1>{{ name }}</h1>
        </Document>
    );
}
```

Phem converts the value to the declared type, so `/items/3` sets `$id = 3`. A value that doesn't fit returns a 404. A type with no converter, such as a backed enum, is an error until you [add a converter](#convert-route-values-to-your-own-types).

A Doctrine entity type gets the entity. `{scientist}` finds it by its identifier, and `{id:scientist}` maps the route value `id` to the property `scientist`. When nothing matches, the page returns a 404, unless the property is nullable (`?Scientist`), in which case it gets `null`:

```php
#[Page('/scientists/{id:scientist}')]
final class ScientistPage
{
    #[Path] public Scientist $scientist;
}
```

### Make a Route Value Optional

Give the property or the parameter a default value, as you would for a Symfony controller:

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

`/blog` renders `BlogPage` with `$page = 1`, and `/blog/3` with `$page = 3`. `path('App\\Ui\\BlogPage')` generates `/blog`. A backed enum default goes into the route as its value, and your converter turns it back into the enum. A nullable mapped entity with a `null` default (`?Scientist $scientist = null`) makes `/scientists` match without querying the database.

A default in the route's `defaults` option comes first. Only a scalar, `null` or a backed enum can be a route default. As in Symfony, only the last values of a path can be optional, and with localized paths a value is optional only when it's optional in every path.

### Convert Route Values to Your Own Types

A converter turns a route value into another type, like a date, an enum or a value object. Create a service that implements `Phem\Path\PathValueConverter`:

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

Every `#[Path]` property of that type now gets the converted value:

```php
#[Page('/agenda/{day}')]
final class AgendaPage
{
    #[Path] public \DateTimeImmutable $day;
}
```

Throw an `\UnexpectedValueException` when the value doesn't fit, and the page returns a 404. Your converters run before the built-in ones.

Links don't convert the value back, so pass the route value itself: `path(AgendaPage, {day: '2026-11-10'})`, or `['day' => $day->format('Y-m-d')]` in PHP.

## Read Request Headers

A class page gets a request header in a public `#[Header]` property, so it doesn't need the `RequestStack`:

```php
use Phem\Attribute\{Header, Page};

#[Page('/products')]
final class ProductsPage
{
    #[Header('Save-Data')] public bool $saveData = false;
    #[Header('CF-IPCountry')] public ?string $country = null;

    public function render(): Node
    {
        return (
            <Document>
                {% if not saveData %}<HeroVideo />{% endif %}
                <ProductList country={{ country }} />
            </Document>
        );
    }
}
```

A `bool` property is `true` when the request has the header, whatever its value. A `string` or `?string` property gets the header's value, and keeps its default when the request doesn't have the header. Those are the only types, and every `#[Header]` property needs a default.

Like a `#[Path]` property, a `#[Header]` property is a prop. Phem reads the header before `mount()`, and again on every event of the page, so the value is always the one of the current request. The browser sends its own headers (`Accept-Language`, `Save-Data`) with the events too, but a header that only the first visit had, say one that a proxy adds to page loads only, is missing from the events.

The page's response gets a `Vary` header with the names of its `#[Header]` properties, so an HTTP cache keeps one response per value.

The headers come from the browser, so don't trust their values. Only pages can have `#[Header]` properties: pass the value to a component as a prop. A `#[Header]` property can also be the subject of the page's [`#[IsGranted]`](security.md#the-subject-of-a-page).

## Link to a Page

Pass the page's class or function to `path()`, or to `url()` for an absolute URL. Import the page with `use` (or `use function`), as for a component tag:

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

With the route `/scientists/{id:scientist}`, the links render as:

```html
<nav>
    <a href="/">Home</a>
    <a href="/scientists/5?tab=papers">Marie Curie</a>
</nav>
```

You pass values by prop or by route value:

- **A prop mapped to a route value** gives that value: `{scientist: scientist}` gives `id`. An entity gives its mapped field (its identifier, or a public property or getter), and a prop mapped to two route values (`/blog/{year:post.year}/{slug:post}`) gives both. `{id: 5}` works too.
- **A backed enum** gives its value.
- **`_fragment`** sets the URL fragment: `{_fragment: 'comments'}` gives `#comments`.
- **Anything else** goes to the query string (`tab=papers`).

The third argument works as in Twig: `path(ScientistPage, {...}, true)` gives a relative path, and `url(ScientistPage, {...}, true)` a scheme-relative URL (`//example.com/...`).

`phemc` checks that the class is a page with a route (E063). A package's page has a route only when your app [imports the package's pages](packages.md#import-the-pages-of-a-package). The same values work in PHP, in `RedirectTo` and in `PageUrlGenerator::generate()`: `new RedirectTo(ScientistPage::class, ['scientist' => $scientist])`.

### Link to a Part of the Page

A link that only changes the hash, like `href="#"` or `href="#comments"`, doesn't start a Turbo visit. The browser jumps natively and the page doesn't reload:

```html
<a href="#">Top</a>
<a href="#comments">Comments</a>
```

Add `data-turbo-action="replace"` to replace the history entry instead of adding one.

### Prefetch the Linked Page

Turbo loads a page before the user clicks its link. When the pointer rests on a link for 100 ms, Turbo fetches the page, and a click within the next 10 seconds shows it without waiting for the server. You don't have to do anything for this. Moving the pointer away drops the prefetched page.

Use `phem:prefetch` to change when a link loads its page:

```php
<nav>
    <a href={{ path(CheckoutPage) }} phem:prefetch="mount">Checkout</a>
    <a href={{ path(LogoutPage) }} phem:prefetch={{ false }}>Log out</a>
</nav>
```

```html
<nav>
    <a href="/checkout" data-phem-prefetch="mount">Checkout</a>
    <a href="/logout" data-turbo-prefetch="false">Log out</a>
</nav>
```

- **`"hover"`** is Turbo's default, so it renders nothing.
- **`"mount"`** loads the page as soon as the link is on the page: after a page load or a visit, in a page opened in a modal, and when an event or a push adds the link. Use it for the page the user most likely opens next. A click shows the loaded copy at once as a preview, then Turbo fetches the page again and shows the fresh one, so the user never ends up on old data. The preview is only something to look at: its buttons send no events, and its `<Suspense>` boundaries don't load until the fresh page arrives.
- **`{{ false }}`** turns the prefetch off.

An expression works too: `phem:prefetch={{ fast ? 'mount' : 'hover' }}`. `null` keeps the default. `phemc` reports any other text (E032), and a warning when the element isn't a link with an `href` (W006).

Each `"mount"` link loads its page once. When an event of the user runs a handler, the handler may change the data that a prefetched page shows. So Phem drops the pages that the links prefetched, ignores a page that was still loading, and the `"mount"` links load their pages again after a second without events. Events that the browser sends on its own (a poll, `onVisible`, a loading boundary) and `phem:live` updates don't drop them, and neither does a push. A page that redirects, or that answers with an error, isn't kept.

A prefetch is a normal `GET` request with an `X-Sec-Purpose: prefetch` header, so the page's `mount()` runs for each one. Turn the prefetch off for a link whose page has a side effect, such as a `GET` logout or a page that marks notifications as read. A `"mount"` load sends an `X-Phem-Preload` header, and its response can't start or end the browser's session in the background. Phem removes a new session cookie (a login form that starts a session would make the current page's state invalid) and a cookie that clears the session (a layout that shows the last flash message leaves the session empty). The other cookies stay, because the server already acted on them (a remember-me login rotates its token, for example). If the Back button lands on a page that only a `"mount"` load cached, Turbo shows that copy and Phem fetches the page again, the same as after a click. Each `"mount"` link costs a request on every page view, so keep it for a few links.

## Open a Page in a Modal

Add `phem:modal` to a link to open its page in a modal over the current one. The URL changes to the link's URL, so the user can share it, and the page underneath keeps its scroll position and state:

```php
<?phem

namespace App\Ui\Photos;

use App\Entity\Photo;
use App\Repository\PhotoRepository;
use Phem\Attribute\{Page, Path, State};
use Phem\Node;

use function App\Ui\Layout\Document;

#[Page('/photos')]
final class GalleryPage
{
    private array $photos = [];

    public function __construct(
        private readonly PhotoRepository $repository,
    ) {
    }

    public function mount(): void
    {
        $this->photos = $this->repository->latest();
    }

    public function render(): Node
    {
        return (
            <Document title="Gallery">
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
            <Document title={{ photo.name }}>
                <img src={{ photo.url }} alt={{ photo.name }} />
                <button onClick={{ like }}>Like ({{ likes }})</button>
            </Document>
        );
    }
}
```

Click a photo, and the browser shows `/photos/42` with a `<dialog>` that holds `PhotoPage`'s root element, without its document:

```html
<dialog data-phem-modal-route aria-label="Sunset">
    <button type="button" data-phem-modal-close aria-label="Close">×</button>
    <div data-controller="phem" data-phem-url-value="https://example.com/photos/42" …>
        <img src="/photos/42.jpg" alt="Sunset">
        <button>Like (0)</button>
    </div>
</dialog>
```

`PhotoPage` doesn't change: the same page works as a full page and as a modal. Here's what to expect:

- **Each page keeps its events.** The modal's events go to `/photos/42`, and the gallery's go to `/photos`, even while the modal is open.
- **History works.** Back closes the modal, and Forward opens it again. Escape, a backdrop click and the close button go back to the page underneath. A `phem:modal` link inside the modal replaces its page.
- **The modal sets the head.** Its `<Head>` tags win while it's open, and the page underneath gets its own back on close. A page with another document (another layout) also brings its stylesheets, but not its importmap, so the page underneath must load the JavaScript that the modal page needs. Under a CSP with nonces, a script with the nonce of the modal page's response doesn't run.
- **A reload shows the full page**, and so do a shared link and a Ctrl/Cmd click.
- **Unsaved changes are guarded.** A modal page with a `data-phem-guard` and a changed field, or an unsaved one (`data-phem-guard-unsaved`), asks before it closes (see [Warn before leaving with unsaved changes](forms.md#warn-about-unsaved-changes)).
- **A redirect back closes the modal.** When a handler of the modal page redirects to the page under the modal (the same path, with no query or the same query), the modal closes as if the user went back. The page under keeps its state and its query, shows the handler's toasts, and renders again for the new data. The guard doesn't ask. A redirect anywhere else, or with another query, visits that page as usual.

That makes a "Save and close" button a plain redirect. It works in the modal, where the board under it keeps its filters, and on the full page, where it visits the board:

```php
#[Validated]
public function save(Event $e): ?RedirectTo
{
    $this->tasks->save($this->task, $this->draft);

    if ('close' !== ($e->form['then'] ?? null)) {
        return null;
    }

    return new RedirectTo(BoardPage::class, ['project' => $this->task->project]);
}
```

```html
<button type="submit">Save</button>
<button type="submit" name="then" value="close">Save and close</button>
```

Enter in a field submits the form with its first submit button, so put the plain "Save" first. Use CSS (`order`) to show the buttons in another order.

The browser fetches the page with a modal header, and every event of the page in the modal sends it too. To render less in a modal, read it in a [`#[Header]` property](#read-request-headers) with the `Header::MODAL` name. Here, the task page skips its app shell in a modal:

```php
#[Page('/tasks/{id:task}')]
final class TaskPage
{
    #[Path] public Task $task;
    #[Header(Header::MODAL)] public bool $modal = false;

    public function render(): Node
    {
        if ($this->modal) {
            return <Document><TaskForm task={{ task }} /></Document>;
        }

        return <AppShell><TaskForm task={{ task }} /></AppShell>;
    }
}
```

Because the events carry the header, they render the same tree as the modal, so `TaskForm` keeps its state and its bound fields. The response varies on the header, so an HTTP cache keeps both versions apart.

A link opens normally when it can't open in a modal: it has a `target` or `download`, it points to another origin, or the response isn't a same-origin page with a `<Root>`. `phem:modal={{ expr }}` turns the modal on only when the value is `true`. Any other value leaves the attribute out, so the link opens normally.

### Style the Modal

`phem.css` gives the dialog a default look: a centered box, a dark backdrop and a close button at the top right. The box stays centered under a CSS reset such as Tailwind's preflight, because the rule sets `margin: auto` on the dialog. The rules are in `:where()`, so any rule of yours overrides them:

```css
dialog[data-phem-modal-route] { width: min(64rem, 100vw); border-radius: 0; }
dialog[data-phem-modal-route]::backdrop { background: rgb(0 0 0 / 0.8); }
[data-phem-modal-close] { font-size: 2rem; }
```

The modal also fades and zooms in a little when it opens, and does the reverse when it closes, with its backdrop fading along. These are CSS transitions: the open state starts from `@starting-style`, and the closed state is `:not([open])`. Phem keeps a closed dialog on the page until its transitions end, then removes it. While it fades, it's inert and marked with `data-phem-modal-closing`, and its elements drop their `id`s, so the page underneath is fully back. Change the transitions like any other rule, for example to slide the modal up from the bottom on a phone:

```css
@media (max-width: 40rem) {
  dialog[data-phem-modal-route] { margin: auto 0 0; transition-property: translate, overlay, display; }
  dialog[data-phem-modal-route]:not([open]) { translate: 0 100%; }
  @starting-style { dialog[data-phem-modal-route][open] { translate: 0 100%; } }
}
```

`transition: none` turns the animation off. With `prefers-reduced-motion: reduce`, there's none by default.

The close button's screen reader label is "Close". Translate it with `data-phem-modal-close-label` on the document's `<Root>`:

```php
<body>
    <Root data-phem-modal-close-label="Cerrar">{{ children }}</Root>
</body>
```

## Redirect Before a Page Renders

A page can redirect when the browser opens it, for example after it checks a token in the link. Return a `RedirectTo` from a function page, or from a class page's `mount()`. The page doesn't render, and the response is a `302`:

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

A function page that can return either declares `RedirectTo|Node`. In a class page, `mount()` returns `?RedirectTo`, and `null` renders the page:

```php
use App\Entity\Order;
use Phem\Attribute\{Page, Path, State};
use Phem\Node;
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
            <Document title="Order {{ order.id }}">
                <h1>Order {{ order.id }}</h1>
                <p>{{ note }}</p>
            </Document>
        );
    }
}
```

During an event, a page redirects only when it renders, and then the browser visits the URL:

- A page with `#[State]` runs `mount()` only on the first render, so it doesn't redirect in an event.
- A function page, or a page with no `#[State]`, renders before the handler. If it returns a `RedirectTo`, the handler doesn't run.
- After the handler, the page renders again only when the handler is the page's own method, or calls `$reply->refresh()`.

Only a page can redirect from `mount()`. Any other component throws a `LogicException`, so redirect from a handler instead.

### Show a Toast on the Target Page

A page that redirects can tell the user why. Inject `Phem\Toasts` and call it before you return the `RedirectTo`:

```php
use Phem\Attribute\Page;
use Phem\Node;
use Phem\RedirectTo;
use Phem\Toasts;

#[Page('/checkout')]
final class CheckoutPage
{
    public function __construct(
        private readonly Cart $cart,
        private readonly Toasts $toasts,
    ) {
    }

    public function mount(): ?RedirectTo
    {
        if ($this->cart->isEmpty()) {
            $this->toasts->warning('Your cart is empty.');

            return new RedirectTo(ShopPage::class);
        }

        return null;
    }

    // render() …
}
```

`GET /checkout` answers `302 Location: /shop`, and Symfony's flash bag keeps the toast. The next render of `/shop` puts it on the root element, and the browser removes the attribute and shows the toast once:

```html
<div id="phem-root" data-controller="phem" … data-phem-flash="[{&quot;name&quot;:&quot;toast&quot;,&quot;detail&quot;:{&quot;message&quot;:&quot;Your cart is empty.&quot;,&quot;type&quot;:&quot;warning&quot;}}]">
```

This needs `framework.session`. Without it, the toast is dropped. A visitor with no session cookie doesn't get a session started for this, a page reads the session only right after such a redirect, and a redirect to a page with `#[Cache]` drops the toast, since that page never reads the session. If `/shop` is still a Twig page, it shows the toast with `app.flashes`. See [Show a Toast After a Redirect](controllers.md#show-a-toast-after-a-redirect) and [Show Symfony Flashes as Toasts](controllers.md#show-symfony-flashes-as-toasts).

### Show a Toast When the Page Loads

A `mount()` that doesn't redirect can show toasts too. They show on the page itself, once, after it loads:

```php
use Phem\Attribute\Page;
use Phem\Toasts;

#[Page('/dashboard')]
final class DashboardPage
{
    public function __construct(
        private readonly Trial $trial,
        private readonly Toasts $toasts,
    ) {
    }

    public function mount(): void
    {
        if ($this->trial->endsSoon()) {
            $this->toasts->warning('Your trial ends in 3 days.');
        }
    }

    // render() …
}
```

The toast goes in the same response, so it needs no session:

```html
<div id="phem-root" data-controller="phem" … data-phem-flash="[{&quot;name&quot;:&quot;toast&quot;,&quot;detail&quot;:{&quot;message&quot;:&quot;Your trial ends in 3 days.&quot;,&quot;type&quot;:&quot;warning&quot;}}]">
```

A page with `#[Cache]` shows none, because a shared cache would keep one visitor's toast for everyone. Neither does a `<Suspense>` boundary that streams after the page. A flash that your code adds with `addFlash()` while the page renders shows the same way. In a test, `$this->visit('/dashboard')->assertToast('Your trial ends in 3 days.')` sees it.

## Fail a Page With an HTTP Status

Throw a Symfony HTTP exception, such as `NotFoundHttpException` or `AccessDeniedHttpException`, from `mount()`, and the response gets its status, as from a controller. Any component of the page can throw it, not only the page. So a component that loads a record by its id can answer a 404 when the record doesn't exist:

```php
<?phem

namespace App\Ui\Orders;

use App\Entity\Order;
use App\Repository\OrderRepository;
use Phem\Attribute\{Component, Page, Prop};
use Phem\Node;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function App\Ui\Layout\Document;

#[Component]
final class OrderSummary
{
    #[Prop] public int $id;
    public Order $order;

    public function mount(OrderRepository $orders): void
    {
        $this->order = $orders->find($this->id) ?? throw new NotFoundHttpException('No order.');
    }

    public function render(): Node
    {
        return <p>Order {{ order.id }}: {{ order.total }}</p>;
    }
}

#[Page('/orders/{id}/summary', requirements: ['id' => '\d+'])]
function OrderSummaryPage(int $id): Node
{
    return (
        <Document>
            <OrderSummary id={{ id }} />
        </Document>
    );
}
```

`GET /orders/999/summary` gets a `404 Not Found`, and the browser shows your [error page](error-pages.md) for a 404. In a test, `$this->visit('/orders/999/summary')->assertStatus(404)` sees the same status, and `$this->mount()` throws the `NotFoundHttpException`.

In an event, a component that mounts for the first time (for example, one that a click shows) fails the event with that status, and the browser dispatches `phem:error` (see [Failed events](failed-events.md#an-event-fails-and-the-page-doesnt-change)). A [refresh](real-time.md) that throws a `401`, `403`, `404` or `410` loads the page again instead.

Two places keep the page's status:

- **A boundary catches it.** Inside an [`<ErrorBoundary>`](resilience.md#show-a-fallback-when-part-of-the-page-fails), or a `<Suspense>` with an `error` slot, the HTTP exception is an error like any other: the fallback or the `error` slot shows, and the page is a `200`.
- **A streamed boundary renders too late.** A [`<Suspense>` boundary that streams](resilience.md#load-slow-content-after-the-page) renders after the response has started with a `200`, so its status can't change. Without an `error` slot, the fallback stays, and the event that tries the content again fails with the status. To answer a 404 for a missing record, load it outside the boundary, for example in the page's `mount()` or in a `#[Path]` property.
