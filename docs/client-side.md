# Add Client-Side Behavior

A dropdown should open immediately, even on a slow connection. Use HTML, CSS or [a built-in controller](controllers.md) for interactions that can happen entirely in the browser.

## Keep Stimulus Changes Through the Morph

After a server event, Phem updates the existing HTML to match the response. This is called a *morph*. If a [Stimulus](https://stimulus.hotwired.dev/) controller opened a dropdown, the next update could reset `aria-expanded` to `false`.

The morph skips a component that renders the same HTML as before, so a change you made to its elements in the browser stays until its HTML changes. Don't count on that for an attribute your controller owns, because any later change to the component can reset it.

List the attributes Stimulus controls in `data-phem-client` so Phem leaves them alone.

```html
<button data-action="dropdown#toggle" data-phem-client="aria-expanded" aria-expanded="false">⋯</button>
```

When a JavaScript library manages an entire element, such as a chart, map or editor, add `data-phem-ignore` to preserve its attributes and contents.

```html
<div data-controller="chart" data-phem-ignore></div>
```

If the user moves focus while waiting for the server, Phem respects the new focus. If the update removes the focused element, Phem looks for a replacement with the same `id`.

### Keep Controllers Across Visits

When two pages share a [persistent layout](pages.md#keep-a-layout-between-visits), Phem updates the body in place. The layout's controllers stay connected. Listen for `phem:layout-kept` on `document` to react to the new page.

```js
connect() {
  this.refresh = () => this.highlightCurrentLink()
  document.addEventListener("phem:layout-kept", this.refresh)
}

disconnect() {
  document.removeEventListener("phem:layout-kept", this.refresh)
}
```

Give each `data-phem-ignore` element in a persistent layout a stable `id`. Phem keeps it across visits only if the IDs match.

## Use HTML and CSS Before a Controller

For many interactions you can use the browser's built-in controls and style their current state with CSS.

| Need | Use |
|---|---|
| A textarea that grows with its text | `textarea { field-sizing: content; }` (not in Firefox yet) |
| An error style once the user leaves a field | `input:user-invalid { border-color: red; }`, with `required`, `pattern`, `min` or `maxlength` on the field |
| A dimmed submit button while a field is invalid | `form:has(:invalid) button[type=submit] { opacity: .5; }`. The server must still validate |
| A section that opens, with no server state | `<details data-phem-client="open">` and `<summary>`. Without `data-phem-client`, the morph closes it when the HTML of its component changes. Use `phem-collapsible` to animate its height |
| A style that depends on a checked box | `.row:has(input:checked) { background: #eef; }` |

## Track an Event From JavaScript

The element that sent an event receives these browser events. Each one has the `handler` ID in its `detail`:

| Event | When |
|---|---|
| `phem:before-queue` | Before the event joins the queue. Call `preventDefault()` to cancel it (see [Hold an event](#hold-an-event-and-send-it-later)) |
| `phem:queue` | The event joins the queue. `detail.id` is the DOM event's id, and `detail.type` its type, such as `click`, `load`, `poll` or `visible` for an event that the browser sends by itself, or `then` for a call of [`$reply->then()`](events.md#hand-over-the-result) |
| `phem:send` | The request starts |
| `phem:receive` | The server accepted the event, before the morph |
| `phem:done` | The event ended. `detail.ok` is `false` if it failed. For a redirect, `detail.redirect` is the URL, and this event fires before the visit. For an event that a [`phem:cancel` button](events.md#stop-a-stream) stopped, `detail.cancelled` is `true`. An [`#[Async]` handler's](events.md#keep-the-page-usable-during-a-slow-handler) event ends after its `$reply->then()` calls |
| `phem:drop` | The event won't be sent: a held event was dropped (see [Hold an event](#hold-an-event-and-send-it-later)), the element left the page while the event waited, the component of a `$reply->then()` call or the `<Suspense>` boundary of a load left the page (its `phem:done` has `detail.dropped`), or the page is leaving after a redirect (see [Redirect After a Handler](events.md#redirect-after-a-handler)). If the element is gone, its component's root gets this event. For an event that had joined the queue, `detail.ids` lists its DOM event ids |

While a [`#[Streamed]` handler](events.md#stream-a-handlers-output) runs, each `phem:stream` element that gets a chunk dispatches `phem:chunk`, with the `handler` and the `target` name in its `detail`.

A visit that keeps a persistent layout dispatches `phem:layout-kept` on `document` after its morph (see [Keep controllers across visits](#keep-controllers-across-visits)).

Every `phem:send` gets exactly one `phem:done`, even when the event fails, redirects or reloads the page, so you can use the pair to track a request.

One request can carry several DOM events, for example when a new `input` event replaces one that was waiting. `phem:send`, `phem:receive`, `phem:done` and `phem:error` list their DOM event ids in `detail.ids`.

After the morph, a bound field whose value the server didn't accept gets the server's value back and dispatches a bubbling `phem:reset`. Listen to it if your controller displays a field's value, like a character count.

Pushes (see [Push updates to other browsers](real-time.md)) have no sending element, so they fire none of these events. Instead, the root element has a `data-phem-push-pending` attribute until the page has applied its pushes. Browser tests wait on it (see [Test with a real browser](testing.md#test-with-a-real-browser)).

## Update the Page Before the Server Answers

The `phem-optimistic` controller changes the page right away, so the user doesn't wait for the round trip:

```html
<li key={{ id }} data-controller="phem-optimistic">
    {{ subject }}
    <button onClick={{ delete }} data-action="phem-optimistic#hide">Delete</button>
</li>
```

Clicking **Delete** hides the item at once. When the server answers, the morph shows the real render: it confirms the change, or reverts it if the event failed. If the event is never sent, for example because the user answers no to a [`phem-confirm`](controllers.md) question, the change is reverted right away. Put the action on the same element as the event handler.

Actions take params as `data-phem-optimistic-*-param` attributes. A `target` param applies the action to the named targets instead of the controller element:

```html
<button onClick={{ like }} data-controller="phem-optimistic"
        data-action="phem-optimistic#toggleClass phem-optimistic#increment"
        data-phem-optimistic-class-param="liked" data-phem-optimistic-increment-target-param="count">
    ♥ <span data-phem-optimistic-target="count">{{ likes }} likes</span>
</button>
```

To add an item to a list, use `insert` with a `target` param that names a `<template>` target. It inserts a copy just before the template. Inside the copy, an element with `data-phem-optimistic-field="body"` shows the value of the form's `body` field (several values are joined with ", ").

See the [Optimistic Actions Reference](#optimistic-actions-reference) for all actions.

## Use the Built-in Controllers

Phem ships Stimulus controllers for common UI patterns: collapsibles, accordions, popovers, tooltips, menus, comboboxes, sortable lists, dialogs, tabs, toasts, copy buttons, character counts and more. Their state survives the morph. See [Build UI with the built-in controllers](controllers.md). For an install button and an offline page, see [Make your app a Progressive Web App](pwa.md).

## Hold an Event and Send It Later

To build your own confirmation, cancel the event in `phem:before-queue`, and call `event.detail.resume()` once the user agrees:

```js
element.addEventListener("phem:before-queue", (event) => {
    event.preventDefault()
    askTheUser().then((yes) => (yes ? event.detail.resume() : event.detail.drop()))
    event.detail.signal.addEventListener("abort", closeTheQuestion)
})
```

`resume()` sends the held event once, with the original DOM event's values. Phem reads those values after all `phem:before-queue` listeners run, so a listener can still change a field.

When the user says no, call `drop()`. It aborts `event.detail.signal` and dispatches `phem:drop` on the element, so a `phem-optimistic` change made by the same click is reverted. If you never call either one, the held event waits until the element goes away.

A morph or removal of the element drops the held event too, and so does a Turbo visit, before Turbo caches the page. Close your question on `abort` so the cached page doesn't show it. After a drop, `resume()` does nothing.

Phem waits only for the built-in `phem-confirm` to load (see [Load It Lazily](controllers.md#load-it-lazily)). An event that waits for it keeps the values from the moment of the click, so a listener that runs after the load can't change them. Your own listener exists only once its controller connects, so keep that controller eager (the default for your app's controllers, without `/* stimulusFetch: 'lazy' */`). Otherwise, a click before its file loads sends the event without a question.

## Animate Changes With View Transitions

Add `data-phem-transition` to an element to animate its components' changes with the [View Transitions API](https://developer.mozilla.org/docs/Web/API/View_Transition_API). On `<Root>`, every event on the page gets a transition. The default is a cross-fade.

The attribute's value is a transition type you can target in CSS:

```html
<ul data-phem-transition={{ 'slide' }}>
```

```css
html:active-view-transition-type(slide)::view-transition-old(root) { animation: slide-out .2s ease-in; }
html:active-view-transition-type(slide)::view-transition-new(root) { animation: slide-in .2s ease-out; }
```

Browsers without support, and users with `prefers-reduced-motion: reduce`, get no transition.

## Optimistic Actions Reference

| Action | Changes | Params |
|---|---|---|
| `hide`, `show` | The `hidden` attribute | |
| `addClass`, `removeClass`, `toggleClass` | A class | `class`, or the controller's `class` value (`data-phem-optimistic-class-value`) |
| `setAttribute` | An attribute | `attribute`, `value` |
| `removeAttribute`, `toggleAttribute` | An attribute | `attribute` |
| `setText` | The text | `text` |
| `increment`, `decrement` | The first integer in the text | `by` |
| `insert` | Adds a copy of a `<template>` | `target` (required) |

Every action also accepts a `target` param.
