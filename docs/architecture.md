# Understand How Phem Runs Your Components

You can use Phem without knowing its internals, but a few rules make more sense once you see the path a component takes: why Phem needs no session, why `render()` must stay pure, and what the browser does while it waits. This page follows a `.phem` file from the compiler to the browser and back.

## The Path From a `.phem` File to the Browser

The top half of the diagram runs once, at build time and at boot. The bottom half runs on every request and every event:

![The Phem pipeline: phemc compiles a .phem file to PHP, Twig templates and a manifest. phem:warmup fills the Twig cache. PhemBundle registers the components as services and the #[Page] classes as routes. HttpKernel renders the HTML for the browser, and the browser sends events back as a POST and gets Turbo Streams with the morph and the state.](images/architecture.webp)

The sections below follow the diagram in order.

## The Compiler Turns `.phem` Files Into PHP and Twig

All parsing happens at build time, so production never reads a `.phem` file. `phemc`, a compiler written in Rust, finds the markup literals inside your PHP, checks them (closed tags, a single root, known components and props), and writes PHP files and Twig templates.

Each markup literal becomes a value in the PHP output, `new \Phem\Element(template, vars)`, that points to its own compiled template (for example `@phemc/x.0.twig`). The literal describes what to render, and the renderer renders it later.

After the build, `bin/console phem:warmup` compiles every template into the Twig cache and dumps the router cache. In production, nothing parses `.phem` or `.twig` sources at runtime, and OPcache preloads the PHP code.

## Symfony Registers Your Components and Routes

`PhemBundle` reads the manifest that `phemc` writes. It registers each `#[Component]` and `#[Page]` class as an autowired, non-shared service, so every component on a page is a new object with its own dependencies.

`#[Page]` is a Symfony `#[Route]`, so the bundle's route loader reads it the same way the attribute loader reads controller routes. A page renders inside its document: a component of your app that contains a `<Root>` (`Phem\Root`), the element around the part of the page that events update.

The compiled templates use your app's Twig environment, so extensions like `path()` work in markup. A class name in markup (`OrderStatus.Cancelled`, `path(ProductPage)`) compiles to a string in a call to `phem_constant()`, `enum_cases()`, `phem_path()` or `phem_url()`. In debug mode, Symfony rebuilds the container and routes after each `phemc build`.

## Component Tags Become Twig Tags

A component tag in markup compiles to a `{% phem_component %}` Twig tag, in one of two forms. The prefix keeps it apart from the `component` tag of Symfony UX TwigComponent, so both packages work in one app.

- **Include form** for a self-closing tag, like `<Badge label="New" />`.
- **Embed form** for a tag with children. The children and named slots (`<Card.footer>`) become Twig blocks.

A component whose body is only `return <markup>;` is a template component: it renders as plain Twig, with no PHP call. Every other function component (a persistent one included) and every `#[Component]` class goes through the `Renderer` service.

## The Browser Keeps the State

Phem keeps no session on the server, so the browser remembers each component's state between events. The `phem` Stimulus controller on the `<Root>` element stores the `#[State]` properties of every component on the page in one signed JSON value, and sends it back with each event.

The server sends that value and its signature in the `data-phem-state-value` and `data-phem-signature-value` attributes of the root. The controller reads them when the page starts, keeps them in memory, and removes the attributes, so a large state doesn't sit in the DOM and an event doesn't write it back. When Turbo caches the page for the Back button, the controller puts the attributes back first, so the restored page carries on from the state it shows.

### The Server Signs the State

Think of the signature as a wax seal: anyone can read the state, but nobody can change it without breaking the seal. Phem signs the state, its page component and the signing time with an HMAC, and by default the session id too. The key is the `phem.secret` option, which defaults to `kernel.secret` (from `APP_SECRET`).

The server rejects a state whose signature doesn't match, or one older than `phem.state_max_age` (one hour by default).

### Large State Goes Through a Cache

A state under 4 KB (4,096 bytes by default) travels with each event, along with its signature. For a larger state, the server stores it in a cache pool keyed by its signature, and the browser sends only the signature.

If the pool doesn't have the entry, because it expired or the request reached another machine, the browser resends the event with the full state, compressed. The cache is only an optimization: the browser always keeps the state (see [State cache](failed-events.md#an-event-makes-two-requests)).

### The Server Renders Only What Changed

The state also records the shape of the last render: each component's parent and a hash of its HTML. When an event arrives, the server rebuilds the components on the path from the page to the handler, restores their state, and runs the handler, inside a Doctrine transaction if the handler or its component has `#[Transactional]`.

Then it renders again only the components that can change:

- the component that owns the handler,
- the components whose state changed,
- their children that get new props or slots.

It compares each one's new HTML with the previous hash, and answers with a Turbo Stream `replace` (`method="morph"`) for each component that changed. A component's HTML holds a placeholder for each child component, so when only a child changes, only the child's element is morphed and the elements around it stay as they are. The response also carries the changed state entries and the new signature, so a big page doesn't download its whole state on every event.

Phem keeps the response small in a few more ways:

- **JSON patches**: an entry that changed slightly gets a patch of its JSON text, the shape gets only the changed hashes, and a large `#[State]` list where one item changed gets only that item.
- **Kept components**: a component that didn't render again comes back as a `<template data-phem-keep>` placeholder, and the browser keeps its current HTML. Adjacent kept components share one placeholder (`first..last`).
- **Feeds**: the items of a `Phem\Feed` aren't in the state or in their component's hash. An event renders only the items it changes, and the browser keeps the rest (see [Feeds](feeds.md)).

All of this relies on a pure `render()`: Phem assumes a component with the same inputs gives the same HTML (see [Keep `render()` pure](components.md#keep-render-pure)). Only the content of `<Root>` changes; the document around it, like the title, stays the same. Events wait in a queue, so each one starts from the newest state.

### The Browser Shows Feedback While an Event Runs

While an event is in flight, the `phem` controller shows the user what's going on:

- **Loading state**: after 200 ms, the element that sent the event and its component get `aria-busy="true"` and the `phem-loading` class. Style it with something like `.phem-loading { opacity: .5 }`, and change the delay with `data-phem-loading-delay-value` on `<Root>`.
- **Targeted indicators**: an element with `phem:loading={{ save }}` shows only while a `save` event runs (see [Loading states](events.md#show-a-loading-state)).
- **Form lock**: during a submit, the form's buttons get `aria-disabled="true"` and ignore clicks, text fields become read-only, other controls are disabled, and a second submit is ignored. Style locked buttons with `[aria-disabled="true"]`, not `:disabled`. Add `data-phem-disable={{ false }}` to the form to turn the lock off.
- **Element lock**: an element with `phem:lock` gets `aria-disabled="true"` as soon as its event goes, and ignores clicks until the answer arrives (see [Disable the element while its event runs](events.md#disable-the-element-while-its-event-runs)).
- **Offline state**: while the browser is offline, `<Root>` has the `phem-offline` class and events wait for the connection. With `data-phem-offline-queue-value`, they survive a reload (see [Offline queue](failed-events.md#keep-the-events-of-an-offline-page-after-a-reload)).

If an event fails, for example with a 500, the browser shows a default error message, which a `phem:error` listener can replace (see [Failed events](failed-events.md#an-event-fails-and-the-page-doesnt-change)). After a network error, a 502 or a 503, the browser retries with a growing wait between tries (see [Retries](failed-events.md#an-event-fails-on-an-unstable-network)).

To animate an update, add `data-phem-transition` to an element, and its components morph inside a view transition (see [Transitions](client-side.md#animate-changes-with-view-transitions)).

## Real-Time Updates Go Through Mercure

Events update the browser that sent them; real-time updates reach every other open page. A page with `#[Broadcast]`, or with a component that has it, opens one connection to the Mercure hub (the one built into FrankenPHP, or a standalone hub).

A handler pushes Turbo Streams to open pages with `Phem\Stream\Streams`. A push is either plain markup (`prepend`, `update`, `remove`, and so on) or a `refresh()`, which makes each browser render a component again through a normal event. A `#[Broadcast]` component refreshes itself in other browsers after its handlers run, unless you set `handlers: false`. See [Real-time updates](real-time.md).

Without a hub, `data-phem-sync-tabs-value` on `<Root>` refreshes the other tabs of the same page in one browser after an event (see [Sync the tabs of one browser](real-time.md#sync-the-tabs-of-one-browser-without-a-hub)).

## FrankenPHP Keeps the Kernel in Memory

In production, [FrankenPHP](https://frankenphp.dev) runs `public/index.php` in worker mode (see the Caddyfile in [Deployment](deployment.md)). Each worker boots the Symfony kernel once and keeps it in memory, which saves the boot cost on every event.

Symfony Runtime passes each request to the kernel, and the kernel resets its services (`kernel.reset`) between requests, so each request starts clean. Caddy serves the static files in `public/`. The same `public/index.php` also runs on PHP-FPM.

## Where to Find Event Size and Render Cost Limits

This page explains the mechanism. For the maximum event size, the state cache settings and the cost of a render, see [Errors and limits](failed-events.md).
