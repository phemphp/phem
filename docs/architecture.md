# Understand How Phem Runs Your Components

When you click a counter, Symfony runs a PHP method and the browser updates one button. Here's how Phem gets from the code in your `.phem` file to that update.

## The Path From a `.phem` File to the Browser

The top half of the diagram shows what happens when you build and boot the app. The bottom half follows the first page request and subsequent clicks.

![The Phem pipeline: phemc compiles a .phem file to PHP, Twig templates and a manifest. phem:warmup fills the Twig cache. PhemBundle registers the components as services and the #[Page] classes as routes. HttpKernel renders the HTML for the browser, and the browser sends events back as a POST and gets Turbo Streams with the morph and the state.](images/architecture.webp)

## The Compiler Turns `.phem` Files Into PHP and Twig

At build time, `phemc` checks that tags close, markup has a single root, and component names and props are valid. It writes PHP, Twig templates and a manifest. Production requests never need to parse `.phem` files.

Each block of markup becomes a `Phem\Element` in the generated PHP. The element pairs a template name, such as `@phemc/x.0.twig`, with its variables. The renderer uses both to produce HTML.

After the build, `bin/console phem:warmup` compiles the templates into the Twig cache and prepares the router cache. You can also [preload the generated PHP](deployment.md#turn-on-the-opcache-preload) in production.

## Symfony Registers Your Components and Routes

`PhemBundle` reads the manifest that `phemc` writes. It registers each `#[Component]` and `#[Page]` class as an autowired, non-shared service, so every component on a page is a new object with its own dependencies.

Because `#[Page]` extends Symfony's `#[Route]`, the bundle can load page routes like controller routes. Your app's document wraps the page in `<Root>` (`Phem\Root`). Events update the content inside that element.

The compiled templates use your app's Twig environment, so extensions like `path()` work in markup. A class name in markup (`OrderStatus.Cancelled`, `path(ProductPage)`) compiles to a string in a call to `phem_constant()`, `enum_cases()`, `phem_path()` or `phem_url()`. In debug mode, Symfony rebuilds the container and routes after each `phemc build`.

## Component Tags Become Twig Tags

Phem compiles component tags to `{% phem_component %}`. The prefix lets you use Symfony UX TwigComponent's `component` tag in the same app.

- **Include form** for a self-closing tag, like `<Badge label="New" />`.
- **Embed form** for a tag with children. The children and named slots (`<Card.footer>`) become Twig blocks.

If a function only returns markup, Phem can render it directly in Twig. Persistent functions, functions with additional PHP logic and class components use the `Renderer` service.

## The Browser Keeps the State

The browser keeps all the page's `#[State]` values together as signed JSON. Phem doesn't need a server session to remember a counter between clicks.

On the first render, `<Root>` carries the JSON in `data-phem-state-value` and its signature in `data-phem-signature-value`. The `phem` Stimulus controller moves both into memory and removes the attributes. Before Turbo caches the page, the controller restores them so the Back button brings back the right state.

### The Server Signs the State

The browser can read the state. If it changes the JSON, the server rejects the signature. A valid signature can still belong to an [older copy of the state](security.md#keep-security-decisions-out-of-the-state).

Phem signs the JSON, page component and timestamp with an HMAC. By default it also includes the session ID when available, except on shared cached pages. The key is `phem.secret`, which defaults to `kernel.secret` (usually `APP_SECRET`). Signatures expire after `phem.state_max_age`, one hour by default.

### Large State Goes Through a Cache

By default, the browser sends the JSON and its signature with each event when the state is smaller than 4,096 bytes. At or above that size, Phem caches the JSON by signature and the browser can send just the signature.

If the entry has expired or the request reaches a different server, the browser still has the full state. It [retries the event with the compressed JSON](failed-events.md#an-event-makes-two-requests).

### The Server Renders Only What Changed

The state records each component's parent and a hash of its previous HTML. Phem uses that information to decide what to run and what to send back.

1. Phem rebuilds the components from the page down to the handler, restores their state and calls the handler. `#[Transactional]` wraps the handler in a Doctrine transaction.
2. Phem renders the component that owns the handler, components whose state changed and children that received new props or slots.
3. For each component whose HTML hash changed, Phem sends a Turbo Stream `replace` with `method="morph"`. The browser updates the matching element in place.

In the first step, Phem stops at the handler and doesn't render the rest of the page. In a list of 200 rows, a click on row 5 reads 5 rows, not 200. When the component also has child components, Phem finishes that component first. It renders the full path only when the component reads a [context](components.md#pass-a-value-down-the-tree-with-context) or gets a closure or markup as a prop, because its handler can then affect the components above it. It does the same for an `#[Async]` handler: there is no second step, and Phem must know which components of the page listen to the events of the handler.

A parent uses placeholders for its children. If only a counter changes, its parent keeps the same hash and the browser updates just that counter. This works because [`render()` gives the same output for the same inputs](components.md#keep-render-pure).

The response includes the new signature and only the state entries that changed. Phem can send a JSON patch for a small edit, a single changed item in a large list, or just the hashes that changed in the component tree.

Inside the HTML it sends, Phem puts a `<template data-phem-keep>` placeholder for each component that didn't render or that rendered the same HTML as before, and the browser keeps that component's element. When one row of a long table changes, the response has that row and a placeholder for the others. Adjacent components can share one placeholder (`first..last`). After an event from a form or a field, a component with a field that has no `phem:bind` is sent in full, so the field gets the server's value again. [Feeds](feeds.md) keep their items out of both the state and the parent's hash, so an event can update individual rows.

Events run in order. Each starts with the latest state and updates content inside `<Root>`. A slow handler with [`#[Async]`](events.md#keep-the-page-usable-during-a-slow-handler) runs beside them, and hands its result to a method that takes its turn in the queue. The load of a [`<Suspense lazy>`](resilience.md#use-the-page-while-it-loads) boundary runs beside them too. If the state changed in the meantime, the browser sends both signed states, and the server puts the loaded content into the current page.

### The Browser Shows Feedback While an Event Runs

After 200 ms, the controller adds `aria-busy="true"` and the `phem-loading` class to the element that sent the event and its component. Change the delay with `data-phem-loading-delay-value` on `<Root>` or [show a message for a specific handler](events.md#show-a-loading-state).

On submit, Phem prevents a second submission, makes text fields read-only and disables other controls. It ignores button clicks and marks buttons with `aria-disabled="true"`, so style them with `[aria-disabled="true"]`. To opt out, add `data-phem-disable={{ false }}` to the form. You can also [lock an individual button](events.md#disable-the-element-while-its-event-runs) until the response arrives.

When the browser goes offline, `<Root>` gets the `phem-offline` class and events wait for the connection. See [offline queues](failed-events.md#keep-the-events-of-an-offline-page-after-a-reload), [automatic retries](failed-events.md#an-event-fails-on-an-unstable-network) and [error messages](failed-events.md#an-event-fails-and-the-page-doesnt-change).

To animate an update, use [`data-phem-transition`](client-side.md#animate-changes-with-view-transitions).

## Real-Time Updates Go Through Mercure

An event normally updates only the browser that sent it. To reach other viewers, add `#[Broadcast]` to a page or component. The page opens one connection to a Mercure hub, either standalone or built into FrankenPHP.

Use `Phem\Stream\Streams` to push markup (`prepend`, `update`, `remove`) or call `refresh()` to ask each browser to fetch a fresh render. A `#[Broadcast]` component also [refreshes other viewers after its handlers run](real-time.md#refresh-a-component-after-its-own-handlers) unless you set `handlers: false`.

To [sync tabs in one browser](real-time.md#sync-the-tabs-of-one-browser-without-a-hub), set `data-phem-sync-tabs-value` on `<Root>`. This works without a hub.

## FrankenPHP Keeps the Kernel in Memory

When you [deploy with FrankenPHP](deployment.md) in worker mode, each worker boots Symfony once and reuses the kernel for subsequent requests. Symfony Runtime passes requests to the kernel, which resets services tagged with `kernel.reset` between requests.

Caddy serves static files from `public/`. The same `public/index.php` also works with PHP-FPM.

## Where to Find Event Size and Render Cost Limits

See the [limits reference](failed-events.md#limits-reference) for request sizes and cache settings. If a click takes too long, start with [Events Feel Slow](failed-events.md#events-feel-slow).
