# Build UI With the Built-in Controllers

Use Phem's Stimulus controllers to add dialogs, menus, tabs and other interactions to your own HTML. A popover, for example, can open, close and handle keyboard input without a request.

You supply the markup and styles. The controllers follow [Base UI](https://base-ui.com) conventions. For ready-made components styled with Tailwind, see the [component index](ui.md#component-index).

## Enable the Controllers

The optional controllers are off by default. To use popovers and dialogs, add these entries under `@phem/phem` in `assets/controllers.json`. Keep the existing `phem` entry.

```json
"@phem/phem": {
    "popover": { "enabled": true, "fetch": "lazy" },
    "dialog": { "enabled": true, "fetch": "lazy" }
}
```

Find each key and its example in the [controller reference](#controller-reference). See also [optimistic updates](client-side.md#update-the-page-before-the-server-answers) and [the PWA install button](pwa.md#add-an-install-button).

## Learn the Conventions

The examples below use a popover to show how controllers find elements and expose state to your CSS.

### Parts

Each part of a component is a Stimulus target. For a popover, mark the button as `trigger` and the panel it opens as `popup`.

```html
<div data-controller="phem-popover">
    <button data-phem-popover-target="trigger">Share</button>
    <div data-phem-popover-target="popup" hidden>...</div>
</div>
```

Click **Share** to open the panel. The controller adds roles and ARIA attributes such as `aria-expanded` and `aria-controls`. It preserves any you set yourself.

Phem uses IDs to match elements during page updates, so the controller doesn't generate IDs for parts. When a target has no ID, you may see `aria-controls=""` in the inspector. The browser still knows which element the button controls.

[Editor support](editors.md) includes completion and hover help for controller names, targets and `-value` attributes.

### State in Data Attributes

Style a controller's current state with CSS selectors like `[data-open]` or Tailwind variants like `data-open:opacity-100`.

| Attribute | Part | When |
|---|---|---|
| `data-open`, `data-closed` | The root, the popup, the panel | The part is open or closed. The `nav`, the lists and the arrow of a navigation menu get `data-open` while an item is open |
| `data-state`, `data-collapsible` | A panel of `phem-sidebar` | `expanded` or `collapsed`, and what the collapsed panel does (`icon`, `offcanvas`) |
| `data-popup-open` | A trigger | Its popup is open |
| `data-panel-open` | A trigger of `phem-collapsible` | Its panel is open |
| `data-side`, `data-align` | A positioned popup, its arrow | The side (`top`, `bottom`, `left`, `right`, `inline-start`, `inline-end`) and alignment (`start`, `center`, `end`) after a flip |
| `data-highlighted` | An item of a menu or combobox | The item has the focus or the highlight |
| `data-selected` | An item of a combobox with `multiple` | The item is chosen |
| `data-expanded` | The `phem-toast` element, a toast | The pointer or focus is on the stack |
| `data-swiping`, `data-swipe-direction` | A toast, a drawer | The user is swiping it, and in which direction |
| `data-pressed` | A toggle button, a toggle group item, the trigger of a menu, context menu, popover or select | The button is pressed, or its popup is open |
| `data-checked`, `data-unchecked`, `data-indeterminate` | A switch, checkbox or radio, and its indicator | The control is checked, unchecked or mixed |
| `data-valid`, `data-invalid`, `data-dirty`, `data-touched`, `data-filled`, `data-focused` | The parts of a field | The validation state and the user's input |
| `data-visible` | A scroll button of `phem-message-scroller`, a scroll arrow of `phem-select` | There is more content on its side |
| `data-dragging`, `data-scrolling` | A slider, a handle of `phem-resizable`, a scroll area | The user drags a thumb or a handle, or scrolls |
| `data-collapsed` | A panel of `phem-resizable` | The panel is collapsed |
| `data-disabled` | An item, a tab | The element is disabled |
| `data-readonly`, `data-required` | A form control | The control is read-only or required |
| `data-orientation` | The parts of `phem-tabs` | `horizontal` or `vertical` |
| `data-active` | A tab, a link of `phem-scrollspy`, a mark of `phem-chart`, a question of `phem-questionnaire` | The tab is selected, the link's section is in view, the pointer is on the mark, or the question shows |
| `data-status` | A question and a button of `phem-questionnaire` | `unanswered`, `answered` or `skipped` |
| `data-starting-style`, `data-ending-style` | A part that opens or closes | The first frame of the open, and the duration of the close |
| `data-instant` | A popup | The change shouldn't animate (see [Animations](#animations)) |

### Animations

For an opening transition, style the first frame with `data-starting-style`. When the popup closes, the controller sets `data-ending-style` and waits for the animation to finish before adding `hidden`.

```css
.popup {
    transition: opacity 150ms, transform 150ms;
    transform-origin: var(--transform-origin);
}
.popup[data-starting-style],
.popup[data-ending-style] {
    opacity: 0;
    transform: scale(0.95);
}
.popup[data-instant] {
    transition: none;
}
```

To skip transitions for actions like pressing Escape or moving between menus, use `[data-instant] { transition: none }` or Tailwind's `data-instant:transition-none`. The attribute records the cause (`click`, `dismiss`, `focus`, `delay` or `group`). Your CSS decides whether to animate.

CSS transitions can reverse smoothly if the popup reopens while closing. You can also use keyframes on `[data-closed]`. Without an animation, the popup closes immediately.

### Press Outside

Pressing outside a popup, non-modal dialog or navigation menu closes it. Dragging from inside to outside, for example to select text, leaves it open. On touchscreens, scrolling and long presses also leave menus and selects open.

### Position

`phem-popover`, `phem-tooltip`, `phem-menu`, `phem-context-menu`, `phem-combobox`, `phem-select` and `phem-navigation-menu` place their popup next to its anchor (the trigger or the input). The controller sets the popup's `top` and `left`, so its `transform` stays free for your animations. Set these values to change the position:

| Value | Default | Effect |
|---|---|---|
| `side` | `bottom` (`top` for a tooltip) | `top`, `bottom`, `left`, `right`, `inline-start` or `inline-end` |
| `align` | `center` (`start` for a menu and a combobox) | `start`, `center` or `end` on the other axis |
| `side-offset` | `0` | Distance (px) from the anchor |
| `align-offset` | `0` | Shift (px) on the other axis |
| `collision-padding` | `5` | Space (px) to keep from the viewport edges |
| `collision-padding-inline` | same as `collision-padding` | Space (px) to keep from the left and right edges only |
| `flip` | `true` | `false` keeps the popup on its side when it doesn't fit |
| `arrow-padding` | `5` | Space (px) between the arrow and the popup's corners |

For example, `data-phem-popover-side-value="top"`. When the popup doesn't fit, it flips to the other side and shifts to stay in the viewport. It follows its anchor on scroll and resize. The popup also gets these CSS variables:

- `--anchor-width` and `--anchor-height`: the anchor's size, for a list as wide as its input.
- `--available-width` and `--available-height`: the space up to the viewport edge, for a `max-height`.
- `--transform-origin`: the point a scale animation should grow from. It's the anchor's center, on the popup's edge next to the anchor, and stays `arrow-padding` px away from the popup's corners, as in Base UI. A popup aligned to `start` or `end` grows from the anchor's center too, not from its own corner.

The `arrow` part gets its `left` or `top` so it points at the anchor's center. Give it `position: absolute`, and put it on the popup's edge with `[data-side]`:

```css
.arrow[data-side="bottom"] { top: -8px; }
.arrow[data-side="top"] { bottom: -8px; rotate: 180deg; }
```

> [!TIP]
> A parent with `overflow: hidden`, a `transform` or a `filter` can clip a positioned popup. Add `popover="manual"` to the popup, and the controller shows it in the top layer, above everything else.

### The Morph

A controller's state belongs to the browser, so the morph after an event doesn't touch its state attributes or position. The `open` value (or `active` for `phem-tabs`) is the exception: the server render sets its initial value, and a render with a new value changes the state. For example, a handler can open a dialog with `data-phem-dialog-open-value={{ editing }}`. If the user changed the state while the request was in flight, the user's change wins, just as with a bound field.

### The Source of a Change

The change events of the controllers (`phem-select:change`, `phem-toggle:change`, `phem-slider:change`…) carry a `source` in their detail: `keyboard`, `mouse`, `touch` or `pen` when a person made the change, `agent` for a step of the [agent bridge](agents-in-the-page.md), and `programmatic` for a script, such as a call to a controller's method or a render after a round trip:

```js
document.addEventListener('phem-select:change', (event) => {
  console.log(event.detail.value, event.detail.source) // "fuji" "keyboard"
})
```

## Show and Hide a Section

Use `phem-collapsible` for a **Show more** button or an optional section of a form.

```html
<div data-controller="phem-collapsible">
    <button data-phem-collapsible-target="trigger">Details</button>
    <div data-phem-collapsible-target="panel" hidden>
        <button onClick={{ star }}>Star</button>
    </div>
</div>
```

Clicking **Details** opens and closes the panel. The `toggle`, `open` and `close` actions do the same from any other element. Set `data-phem-collapsible-open-value="true"` to start open.

The root and the panel get `data-open` or `data-closed`, and the trigger gets `aria-expanded` and `data-panel-open`. A collapsible doesn't close on Escape or a click outside; for a dropdown, use `phem-popover` or `phem-menu`.

### Animate the Height

The panel gets its content's size in `--collapsible-panel-height` and `--collapsible-panel-width`:

```css
.panel { height: var(--collapsible-panel-height); overflow: hidden; transition: height 200ms; }
.panel[data-starting-style], .panel[data-ending-style] { height: 0; }
```

The variables are px values during the animation and `auto` once the panel is open, so content that grows later isn't cut. Because `auto` isn't a length, use them only in `height` or `width`, not in `calc()`, `max-height` or a keyframe.

### Let the Browser Search Find the Collapsible Text

With `data-phem-collapsible-hidden-until-found-value="true"`, a closed panel gets `hidden="until-found"`: the browser's find (Ctrl+F) sees its text and opens the panel, without an animation. Add `data-phem-collapsible-hidden-until-found` to a single panel to do this for that panel only.

### Remember a Dismissed Banner

Set `data-phem-collapsible-persist-value` to a key, and the state goes in `localStorage`. A banner the user closed stays closed after a reload:

```html
<div data-controller="phem-collapsible"
     data-phem-collapsible-open-value="true"
     data-phem-collapsible-persist-value="promo-2026">
    <div data-phem-collapsible-target="panel">
        New plans for 2026.
        <button data-phem-collapsible-target="trigger" aria-label="Dismiss">×</button>
    </div>
</div>
```

The stored state wins over the server's `open` value. Use a new key for a new banner. Only the user's clicks and the `toggle`, `open` and `close` actions store the state, and other collapsibles with the same key follow it, even in other tabs.

The server still renders the banner open, so a dismissed banner flashes until the controller connects and closes it.

## Open One Item of an Accordion at a Time

`phem-accordion` shows a list of items that open and close. Opening one closes the others:

```html
<div data-controller="phem-accordion">
    <div data-value="shipping" data-phem-accordion-target="item">
        <h3 data-phem-accordion-target="header">
            <button id="shipping-trigger" data-phem-accordion-target="trigger">Shipping</button>
        </h3>
        <div id="shipping-panel" data-phem-accordion-target="panel" hidden>Two days.</div>
    </div>
    <div data-value="returns" data-phem-accordion-target="item">
        <h3 data-phem-accordion-target="header">
            <button id="returns-trigger" data-phem-accordion-target="trigger">Returns</button>
        </h3>
        <div id="returns-panel" data-phem-accordion-target="panel" hidden>Thirty days.</div>
    </div>
</div>
```

Each `item` has one `trigger` and one `panel`. Clicking a trigger opens or closes its item. Every part of an item gets `data-open` or `data-closed` and `data-index` (its position, from 0), and the root and panels get `data-orientation`. A disabled trigger (`disabled` or `aria-disabled="true"`) doesn't open, and its item's parts get `data-disabled`.

Give each trigger and panel an `id`, for example `id={{ 'faq-' ~ key ~ '-panel' }}` in a loop. The controller links them with `aria-controls` and `aria-labelledby` (and gives the panel `role="region"`) only when both have one.

Set `data-phem-accordion-multiple-value="true"` to let several items stay open. The `open` value lists the open items, each identified by its `data-value`, its `key` or its index, so the server can open one with `data-phem-accordion-open-value={{ ['returns'] }}`.

Panels animate like a collapsible's, with `--accordion-panel-height` and `--accordion-panel-width`. `data-phem-accordion-hidden-until-found-value="true"` (or `data-phem-accordion-hidden-until-found` on one panel) lets the browser's find open an item.

### Accordion Keyboard

Tab moves between the triggers. With `data-phem-accordion-roving-focus-value="true"`, ArrowDown, ArrowUp, Home and End move between them too (ArrowRight and ArrowLeft with `data-phem-accordion-orientation-value="horizontal"`). The focus wraps from the last trigger to the first unless `data-phem-accordion-loop-focus-value="false"`.

## Show a Section From the Value of a Field

`phem-depends` shows a panel when a field has a certain value, without a round trip. Use it for an "Other" option that asks for text, or a checkbox that reveals more fields:

```html
<div data-controller="phem-depends">
    <select phem:bind={{ reason }} data-phem-depends-target="field">
        <option value="price">Price</option>
        <option value="other">Other</option>
    </select>
    <div data-phem-depends-target="panel" data-phem-depends-match="other" hidden>
        <input phem:bind={{ reasonOther }} aria-label="Other reason" />
    </div>
</div>
```

The panel shows when the field's value is one of the words in `data-phem-depends-match`, like `data-phem-depends-match="price quality"`. An empty `data-phem-depends-match` shows the panel whenever the field has any value. The panel gets `data-open`, and the root gets the field's current words in `data-field-value`.

The `field` targets act as one field:

| Field | Its value |
|---|---|
| A `<select>`, a text field | The value. Empty text has no value |
| A checkbox | `checked` or `unchecked` |
| A group of checkboxes (several checkboxes, a `phem:bind` list, or a `name` ending in `[]`) | The checked values: the panel shows when any of its words is checked |
| A group of radio buttons | The checked button's value |

A hidden panel disables its form controls, so a submit doesn't send them. Those controls get `data-phem-depends-disabled`.

> [!WARNING]
> A `phem:bind` property keeps its value when its panel hides, so your handler shouldn't trust the value of a hidden field. Validate on the server too: the controller only changes what the user sees.

## Show a Popover

Use `phem-popover` to show a share panel, filter form or date picker next to the button that opens it.

```html
<div data-controller="phem-popover" data-phem-popover-align-value="end">
    <button data-phem-popover-target="trigger">Share</button>
    <div data-phem-popover-target="popup" popover="manual" hidden>
        <div data-phem-popover-target="arrow"></div>
        <h2 data-phem-popover-target="title" id="share-title">Share</h2>
        <p data-phem-popover-target="description">Send the link to a friend.</p>
        <button onClick={{ copyLink }}>Copy the link</button>
        <button data-phem-popover-target="close">Close</button>
    </div>
</div>
```

Clicking **Share** opens the panel. Clicking it again, or clicking **Close**, closes it. The panel stays open, in place, when a handler inside it like `copyLink` updates the page.

### Popover Keyboard and Focus

Opening the popover moves focus to its `[autofocus]` element, or to the first thing you can tab to. Escape, a click outside, or tabbing away closes it and returns focus to the trigger.

To keep it open until the user clicks a trigger or **Close**, add `data-phem-popover-dismiss-value="false"`.

### Popover Accessibility

The panel gets `role="dialog"`. Screen readers announce it by its `title` part and describe it by its `description` part, and you don't need to add ids. A popup with its own `aria-label` keeps it.

### Open on Hover

```html
<div data-controller="phem-popover" data-phem-popover-open-on-hover-value="true">
```

The panel opens after the pointer rests on the trigger for the `delay` value (300 ms), and closes after the `close-delay` value (0 ms) once the pointer leaves both. The user can move the pointer diagonally into the panel without closing it. Touch and keyboard users can still click to open it.

A panel opened by a click stays open when the pointer leaves. A click within 500 ms of the hover opening the panel keeps it open too, so a click that lands just after the delay doesn't close what the user asked for. A later click closes it.

### Open One Popover From Several Triggers

One popover can serve several triggers. Each `trigger` part is one, and so is any element in the page with `data-phem-popover-for` set to the root's `id` (a detached trigger). The popover opens next to the trigger you click. Clicking another trigger moves it there, and clicking the same one closes it.

To change the content per trigger, give each trigger a `data-phem-popover-payload`, and put a matching `<template data-payload>` in the `viewport` part. A payload without a template shows as text:

```html
<button data-phem-popover-for="panels" data-phem-popover-payload="notifications">Notifications</button>
<button data-phem-popover-for="panels" data-phem-popover-payload="profile">Profile</button>

<div id="panels" data-controller="phem-popover">
    <div data-phem-popover-target="popup" popover="manual" hidden>
        <div data-phem-popover-target="viewport">
            <template data-payload="notifications">
                <h2 data-phem-popover-target="title">Notifications</h2>
                <p data-phem-popover-target="description">You are all caught up.</p>
            </template>
            <template data-payload="profile">
                <h2 data-phem-popover-target="title">Jason Eventon</h2>
                <a href="/settings">Profile settings</a>
            </template>
        </div>
    </div>
</div>
```

The viewport shows a copy of the template in a `<div data-current>`, and the popup takes its name from the `title` part inside it. Moves between triggers animate like a tooltip's (see [Open one tooltip from several triggers](#open-one-tooltip-from-several-triggers)). The `open` action takes a `trigger-id` param: `<button data-action="phem-popover#open" data-phem-popover-trigger-id-param="profile">`.

### Show a Preview Card of a Link

A popover with `open-on-hover` and a link as its trigger is a preview card. Base UI waits 600 ms to open it and 300 ms to close it:

```html
<div data-controller="phem-popover" data-phem-popover-open-on-hover-value="true"
     data-phem-popover-delay-value="600" data-phem-popover-close-delay-value="300">
    <a href="/users/ada" data-phem-popover-target="trigger">Ada</a>
    <div data-phem-popover-target="popup" hidden>
        <img src="/ada.png" alt="" /> <a href="/users/ada/posts">Posts</a>
    </div>
</div>
```

Clicking the link follows it. Hovering or focusing it opens the card after the delay. The card only adds to the link, so it gets no role, the link gets no popup ARIA, and Tab skips the links inside the card. Put the card's information on the linked page too.

A card can serve several links: give each link `data-phem-popover-for` and a `data-phem-popover-payload`, and put the cards in `<template data-payload>` parts of the `viewport`:

```html
<p>
    Discover <a href="/wiki/Typography" data-phem-popover-for="cards" data-phem-popover-payload="typography">typography</a>
    or <a href="/wiki/Art" data-phem-popover-for="cards" data-phem-popover-payload="art">art</a>.
</p>
<div id="cards" data-controller="phem-popover" data-phem-popover-open-on-hover-value="true"
     data-phem-popover-delay-value="600" data-phem-popover-close-delay-value="300">
    <div data-phem-popover-target="popup" hidden>
        <div data-phem-popover-target="viewport">
            <template data-payload="typography">…</template>
            <template data-payload="art">…</template>
        </div>
    </div>
</div>
```

## Show a Tooltip

Use `phem-tooltip` to show a short label when a user hovers over an element or focuses it with the keyboard.

```html
<button onClick={{ archive }} data-controller="phem-tooltip" aria-label="Archive">
    <svg aria-hidden="true">...</svg>
    <span data-phem-tooltip-target="popup" hidden>Archive</span>
</button>
```

The trigger is the root, or a `trigger` part inside it. The tooltip opens after the pointer rests on it for the `delay` value (600 ms) and closes after the `close-delay` value (0 ms). Keyboard focus opens it at once. Escape, a blur, or pressing the trigger closes it; set `data-phem-tooltip-close-on-click-value="false"` to keep it open on a press. The pointer can move onto the tooltip unless `data-phem-tooltip-hoverable-value="false"`.

A tooltip that opens within 400 ms of another one closing skips the delay and gets `data-instant="delay"`. Add this rule to show one tooltip at a time as the pointer moves along a toolbar:

```css
[data-phem-tooltip-target="popup"][data-instant] { transition: none }
```

### Tooltip Accessibility

When the tooltip's text is the trigger's accessible name, as above, the tooltip gets no ARIA, so screen readers don't read the name twice. When it says something else, it describes the trigger: the popup gets `role="tooltip"` and the trigger gets `aria-describedby`, even while it's closed.

```html
<button data-controller="phem-tooltip" aria-label="Archive">
    <span id="archive-tip" data-phem-tooltip-target="popup" hidden>Moves the message out of the inbox</span>
</button>
```

Touch screens show no tooltip. Give the trigger its own label for touch and screen-reader users, and don't put important information only in a tooltip: use a popover with `open-on-hover` instead.

### Open One Tooltip From Several Triggers

One tooltip can serve several triggers: each `trigger` part, and any element with `data-phem-tooltip-for` set to the root's `id`. The tooltip moves to the trigger that opened it and shows its `data-phem-tooltip-payload` in the `viewport` part:

```html
<div class="toolbar">
    <button data-phem-tooltip-for="tools" data-phem-tooltip-payload="Listen to audio preview" aria-label="Listen to audio preview">…</button>
    <button data-phem-tooltip-for="tools" data-phem-tooltip-payload="Set a timer" aria-label="Set a timer">…</button>
</div>

<span id="tools" data-controller="phem-tooltip">
    <span data-phem-tooltip-target="popup" popover="manual" hidden>
        <span data-phem-tooltip-target="viewport"></span>
    </span>
</span>
```

While it's open, hovering or focusing another trigger moves it at once. A payload can also name a `<template data-payload>` in the viewport for markup content (see [Open one popover from several triggers](#open-one-popover-from-several-triggers)). A trigger without a payload shows the viewport's server-rendered content.

During a move, the new content gets `data-current` and `data-starting-style`, and the old one gets `data-previous` and `data-ending-style` until its animation ends. Both get `data-activation-direction`, the direction of the new trigger from the old one: up to two words among `left`, `right`, `up` and `down` (match one with `~=`). The popup gets its content's size in `--popup-width` and `--popup-height` during the change, and `auto` at rest:

```css
[data-phem-tooltip-target="popup"] {
    width: var(--popup-width, auto);
    height: var(--popup-height, auto);
    transition: top .35s, left .35s, width .35s, height .35s;
}
[data-current], [data-previous] { transition: translate .35s, opacity .175s }
[data-activation-direction~="right"] [data-current][data-starting-style] { translate: 50%; opacity: 0 }
[data-activation-direction~="right"] [data-previous][data-ending-style] { translate: -50%; opacity: 0 }
```

The `trigger-id` value holds the `id` of the open tooltip's trigger. The server opens the tooltip next to a trigger with `data-phem-tooltip-open-value="true"` and `data-phem-tooltip-trigger-id-value="timer"`. From inside the root, the `show` action does the same:

```html
<button data-action="phem-tooltip#show" data-phem-tooltip-trigger-id-param="timer">Open</button>
```

## Build a Menu of Actions

Use `phem-menu` to open a list of actions the user can navigate with the keyboard.

```html
<div data-controller="phem-menu">
    <button data-phem-menu-target="trigger">Actions</button>
    <div data-phem-menu-target="popup" hidden>
        <button data-phem-menu-target="item" onClick={{ rename }}>Rename</button>
        <button data-phem-menu-target="item" onClick={{ duplicate }} disabled={{ locked }}>Duplicate</button>
        <div data-phem-menu-target="separator"></div>
        <div data-phem-menu-target="group">
            <span data-phem-menu-target="groupLabel">View</span>
            <button data-phem-menu-target="item" role="menuitemcheckbox" aria-checked={{ pinned ? 'true' : 'false' }}
                    data-phem-menu-close-on-click="false" onClick={{ togglePin }}>Pin</button>
        </div>
        <button data-phem-menu-target="item" onClick={{ delete }}>Delete</button>
    </div>
</div>
```

The menu opens when the user presses the trigger. Clicking an item runs its handler and closes the menu. An item with `data-phem-menu-close-on-click="false"`, like **Pin**, keeps the menu open, so the user sees the new `aria-checked` after the update. A press outside or moving focus away closes the menu too.

The user can also press the trigger, drag to an item and release to pick it, like in a desktop menu.

With `data-phem-menu-open-on-hover-value="true"`, the menu opens when the pointer rests on the trigger for the `delay` value (100 ms). A menu opened by a press or a click stays open when the pointer leaves. A press within 500 ms of the hover opening the menu keeps it open too, and a later press closes it.

When the pointer leaves a menu that opened on hover, the menu closes and focus goes to the page, not back to the trigger, so a mouse user doesn't see a focus ring on it. Escape and the keyboard still return focus to the trigger.

### Menu Keyboard and Focus

| Key | On | Action |
|---|---|---|
| Enter, Space, ArrowDown | The trigger | Opens the menu on the first item |
| ArrowDown, ArrowUp | An item | Moves the focus (ArrowRight and ArrowLeft with `data-phem-menu-orientation-value="horizontal"`) |
| Home, End | An item | Moves to the first or last item |
| A letter | An item | Moves to the next item that starts with it |
| Enter, Space | An item | Clicks the item |
| Escape | The menu | Closes the menu and returns focus to the trigger |
| Tab, Shift+Tab | The menu | Closes the menu (Shift+Tab focuses the trigger) |

The focus wraps from the last item to the first unless `data-phem-menu-loop-focus-value="false"`. Moving the pointer over an item highlights it unless `data-phem-menu-highlight-item-on-hover-value="false"`. The highlighted item gets `data-highlighted`.

The keys skip an item with `disabled`. An item with `aria-disabled="true"` can still get the focus, so keyboard users can find it, but clicking it does nothing. Both get `data-disabled`.

### Menu Accessibility

The popup gets `role="menu"`, items get `menuitem`, a group gets `group` (labelled by its `groupLabel`), and a separator gets `separator`. The trigger gets `aria-haspopup="menu"` and `aria-expanded`, plus `data-popup-open` and `data-pressed` while the menu is open.

### Events and Scripting

The menu dispatches `phem-menu:open` and `phem-menu:close`. A script can open it with the focus on an item, with `menu.open("first")` or `menu.open("last")`. The `open` action (`data-action="phem-menu#open"`) focuses the popup.

To put menus in a bar, see [Build a menu bar](#build-a-menu-bar).

### Add Checkbox Items and Radio Items

An item with `role="menuitemcheckbox"` or `role="menuitemradio"` is checkable. Without a handler, the browser keeps its state:

```php
<div data-controller="phem-menu">
    <button data-phem-menu-target="trigger">View</button>
    <div data-phem-menu-target="popup" hidden>
        <button data-phem-menu-target="item" role="menuitemcheckbox" aria-checked="true" data-phem-menu-close-on-click="false">Word wrap</button>
        <div data-phem-menu-target="separator"></div>
        <div data-phem-menu-target="group">
            <button data-phem-menu-target="item" role="menuitemradio" data-value="list" aria-checked="true" data-phem-menu-close-on-click="false">List</button>
            <button data-phem-menu-target="item" role="menuitemradio" data-value="grid" aria-checked="false" data-phem-menu-close-on-click="false">Grid</button>
        </div>
    </div>
</div>
```

Clicking a checkbox item toggles it. Clicking a radio item checks it and unchecks the other radio items in its `group` part (or the other ungrouped ones). Each item gets `data-checked` or `data-unchecked` to match its `aria-checked`. The server's `aria-checked` is the initial state, and a new value from the server replaces it.

After a change, the item dispatches `phem-menu:change` (`phem-context-menu:change` in a context menu) with `checked` and `value` (the item's `data-value`) in its detail:

```php
<div data-controller="phem-menu" data-action="phem-menu:change->layout#set">
```

An item with an `onClick` handler takes its state from the server instead, like **Pin** in the first menu: the click doesn't change it in the browser, and the update shows the new `aria-checked`. So a handler that refuses the change leaves the item as it was.

### Add a Submenu

Put a `phem-menu` inside the popup of a menu. Its trigger becomes an item of the outer menu:

```html
<div data-controller="phem-menu">
    <button data-phem-menu-target="trigger">Actions</button>
    <div data-phem-menu-target="popup" hidden>
        <button data-phem-menu-target="item" onClick={{ rename }}>Rename</button>
        <div data-controller="phem-menu">
            <button data-phem-menu-target="trigger">Move to</button>
            <div data-phem-menu-target="popup" hidden>
                {% for folder in folders %}
                    <button key={{ folder.id }} data-phem-menu-target="item" onClick={{ move(folder.id) }}>{{ folder.name }}</button>
                {% endfor %}
            </div>
        </div>
        <button data-phem-menu-target="item" onClick={{ delete }}>Delete</button>
    </div>
</div>
```

Hovering **Move to** opens the submenu after 100 ms, and the pointer can cross other items on its way there. Click, Enter, Space or ArrowRight opens it with the focus on its first item. ArrowLeft, Escape or Shift+Tab closes it and returns focus to **Move to** (the arrows swap in a right-to-left page). When the pointer leaves the submenu, it closes and focus goes back to the parent menu, which stays open. Clicking an item in the submenu runs its handler and closes all the menus.

The submenu's popup opens on the `inline-end` side and gets `data-nested`. A trigger with `aria-disabled="true"` doesn't open it. Set `data-phem-menu-open-on-hover-value="false"` on the submenu to open it only with a click or a key.

### Lock the Page While the Menu Is Open

Set `data-phem-menu-modal-value="true"` for a modal menu. While it's open, the page doesn't scroll and nothing outside the menu reacts to the pointer. A press outside closes the menu without clicking what's underneath.

A menu opened on hover doesn't lock the page, since the lock would take the pointer away from the trigger.

### Open One Menu From Several Triggers

One menu can serve several triggers, like a popover (see [Open one popover from several triggers](#open-one-popover-from-several-triggers)). Each `trigger` part is one, and so is any element with `data-phem-menu-for` set to the root's `id`. The menu opens next to the trigger that opened it, and Escape returns focus there. Pressing another trigger moves an open menu, except a modal one, which closes instead.

To change the items per trigger, give each trigger a `data-phem-menu-payload` and put a matching `<template data-payload>` in the `viewport` part. The copied items work like any other:

```html
<button data-phem-menu-for="file-menu" data-phem-menu-payload="file">File</button>
<button data-phem-menu-for="file-menu" data-phem-menu-payload="edit">Edit</button>

<div id="file-menu" data-controller="phem-menu">
    <div data-phem-menu-target="popup" popover="manual" hidden>
        <div data-phem-menu-target="viewport">
            <template data-payload="file">
                <button data-phem-menu-target="item" onClick={{ newFile }}>New</button>
            </template>
            <template data-payload="edit">
                <button data-phem-menu-target="item" onClick={{ undo }}>Undo</button>
                <button data-phem-menu-target="item" onClick={{ redo }}>Redo</button>
            </template>
        </div>
    </div>
</div>
```

Moves between triggers animate like a tooltip's, with `--popup-width`, `--popup-height` and `data-activation-direction`. The `open` action takes a `trigger-id` param: `<button data-action="phem-menu#open" data-phem-menu-trigger-id-param="edit-trigger">`.

### Filter the Items

An `input` part filters the items of the `list` part as the user types:

```html
<div data-controller="phem-menu" data-phem-menu-auto-highlight-value="input">
    <button data-phem-menu-target="trigger">Actions</button>
    <div data-phem-menu-target="popup" popover="manual" hidden>
        <input data-phem-menu-target="input" aria-label="Filter actions">
        <button data-phem-menu-target="clear" aria-label="Clear">×</button>
        <div data-phem-menu-target="empty" hidden>No actions found.</div>
        <div data-phem-menu-target="list">
            <button data-phem-menu-target="item" onClick={{ save }}>Save</button>
            <button data-phem-menu-target="item" onClick={{ saveAs }}>Save as…</button>
            <button data-phem-menu-target="item" data-label="Move to folder" onClick={{ move }}>Move</button>
        </div>
    </div>
</div>
```

Typing hides the items whose text doesn't contain the query, ignoring case, accents and punctuation. An item's `data-label` replaces its text for matching. A `group` with no visible items hides, the `empty` part shows when nothing matches, and the `clear` part empties the input. The query resets when the menu closes.

The input keeps the focus while the arrow keys move the highlight, and Enter clicks the highlighted item. The `auto-highlight` value `input` highlights the first match while there's a query, and `always` does it even with an empty query. ArrowRight or Enter on a submenu's trigger opens it, and ArrowLeft or Escape goes back.

With `data-phem-menu-filter-value="false"`, the controller hides nothing, and the server renders the matching items instead, for example from an `onInput` handler on the input.

## Build a Menu Bar

`phem-menubar` is a bar of menus, like an application's menu bar. Each menu is a `phem-menu` inside it:

```html
<div data-controller="phem-menubar">
    <div data-controller="phem-menu">
        <button data-phem-menu-target="trigger">File</button>
        <div data-phem-menu-target="popup" hidden>
            <button data-phem-menu-target="item" onClick={{ create }}>New</button>
            <button data-phem-menu-target="item" onClick={{ save }}>Save</button>
            <div data-controller="phem-menu">
                <button data-phem-menu-target="trigger">Export</button>
                <div data-phem-menu-target="popup" hidden>
                    <button data-phem-menu-target="item" onClick={{ export('pdf') }}>PDF</button>
                </div>
            </div>
        </div>
    </div>
    <div data-controller="phem-menu">
        <button data-phem-menu-target="trigger">Edit</button>
        <div data-phem-menu-target="popup" hidden>
            <button data-phem-menu-target="item" onClick={{ undo }}>Undo</button>
        </div>
    </div>
</div>
```

Only one menu is open at a time. While one is open, hovering another trigger switches to its menu at once, and both popups get `data-instant="group"`. The items, submenus and keys inside a menu are those of [`phem-menu`](#build-a-menu-of-actions).

| Value | Default | Description |
|---|---|---|
| `orientation` | `horizontal` | `horizontal` or `vertical`: which arrow keys move between triggers |
| `loop-focus` | `true` | The arrow keys wrap from the last trigger to the first |
| `modal` | `true` | While a menu is open, the page doesn't scroll and only the menubar reacts to the pointer |
| `disabled` | `false` | No menu opens |

Set a value with `data-phem-menubar-<name>-value`, for example `data-phem-menubar-orientation-value="vertical"`. In a vertical menubar, the popups open on the `inline-end` side.

### Menu Bar Keyboard

The triggers share one tab stop. ArrowRight and ArrowLeft move between them (ArrowDown and ArrowUp when vertical), Home and End jump to the ends, and ArrowDown, Enter or Space opens a menu. Inside an open menu, ArrowRight and ArrowLeft switch to the next or previous menu, Escape closes it, and Shift+Tab focuses its trigger while it stays open.

The root gets `role="menubar"`, `aria-orientation`, `data-orientation`, `data-modal`, `data-disabled`, and `data-has-submenu-open` while a menu is open. The triggers get `role="menuitem"`.

## Build a Navigation Menu

`phem-navigation-menu` shows a site's main links, with a panel of links (a content) under some items. The open item's content shows in one shared popup:

```html
<nav data-controller="phem-navigation-menu" data-phem-navigation-menu-side-offset-value="8">
    <ul data-phem-navigation-menu-target="list">
        <li data-phem-navigation-menu-target="item" data-value="overview">
            <button data-phem-navigation-menu-target="trigger">
                Overview <span data-phem-navigation-menu-target="icon">▾</span>
            </button>
            <div data-phem-navigation-menu-target="content" hidden>
                <a data-phem-navigation-menu-target="link" href="/start">Quick start</a>
                <a data-phem-navigation-menu-target="link" href="/releases">Releases</a>
            </div>
        </li>
        <li data-phem-navigation-menu-target="item" data-value="guides">
            <button data-phem-navigation-menu-target="trigger">Guides</button>
            <div data-phem-navigation-menu-target="content" hidden>
                <a data-phem-navigation-menu-target="link" href="/styling">Styling</a>
            </div>
        </li>
        <li data-phem-navigation-menu-target="item">
            <a data-phem-navigation-menu-target="link" href="/blog" aria-current="page">Blog</a>
        </li>
    </ul>
    <div data-phem-navigation-menu-target="backdrop" hidden></div>
    <div data-phem-navigation-menu-target="positioner" hidden>
        <div data-phem-navigation-menu-target="popup">
            <div data-phem-navigation-menu-target="arrow"></div>
            <div data-phem-navigation-menu-target="viewport"></div>
        </div>
    </div>
</nav>
```

Each item has either a trigger and a content, or a link. Hovering a trigger opens its content after the `delay` value, and the menu closes once the pointer has left it for the `close-delay` value. Clicking a trigger toggles its content, and a menu opened by a click or a key stays open when the pointer leaves. A click outside, Escape or moving focus away closes it. A link with `data-phem-navigation-menu-close-on-click="true"` closes the menu too.

The contents stay in their items in the server render. While an item is open, its content moves into the `viewport` part. Without a viewport, the content shows in its item and your CSS places it.

The `value` value holds the open item's value: its `data-value`, its `key` or its position, or empty when closed. Set it to open an item on load, or from a handler. The controller dispatches `phem-navigation-menu:change` with `{ value }` when the user opens, switches or closes an item.

| Value | Default | Description |
|---|---|---|
| `value` | empty | The open item's value |
| `delay` | `50` | Time (ms) the pointer rests on a trigger before its content opens |
| `close-delay` | `50` | Time (ms) the pointer is outside the menu before it closes |
| `orientation` | `horizontal` | `horizontal` or `vertical`: which arrow keys move through the list |
| `loop-focus` | `true` | The arrow keys wrap from the last trigger or link to the first |
| `side`, `align`, `side-offset`, `align-offset`, `collision-padding`, `arrow-padding` | `bottom`, `center`, `0`, `0`, `5`, `5` | The popup's position next to the open trigger, as in [Position](#position) |

### Navigation Menu Keyboard and Focus

| Key | On | Action |
|---|---|---|
| ArrowRight, ArrowLeft | A trigger or link of the list | Moves to the next or previous one (ArrowDown and ArrowUp when vertical) |
| ArrowDown, Enter, Space | A trigger | Opens its content, keeping the focus on the trigger (ArrowRight when vertical) |
| Tab | The open item's trigger | Moves into the content |
| Tab | The last element of the content | Moves to the next trigger |
| Arrow keys | A link in a content | Moves between the content's links. A field keeps its arrow keys |
| Escape | The menu | Closes the menu and returns focus to the trigger |

### Animate the Popup

The `positioner` part (or the `popup` part, without a positioner) is placed next to the open trigger, with the attributes and variables of [Position](#position). The popup gets the open content's size in `--popup-width` and `--popup-height` (the positioner in `--positioner-width` and `--positioner-height`). They're `auto` at rest and px values while the open item changes, so a transition can animate the size. On the first open, the positioner gets `data-instant`, so only moves between triggers animate:

```css
[data-phem-navigation-menu-target="popup"] {
    width: var(--popup-width);
    height: var(--popup-height);
    transition: width 200ms, height 200ms;
}
[data-phem-navigation-menu-target="viewport"] {
    position: relative;
    overflow: hidden;
}
[data-phem-navigation-menu-target="content"] { transition: opacity 200ms, translate 200ms; }
[data-phem-navigation-menu-target="content"][data-starting-style][data-activation-direction="right"] { translate: 50% 0; opacity: 0; }
[data-phem-navigation-menu-target="content"][data-ending-style][data-activation-direction="right"] { translate: -50% 0; opacity: 0; }
```

When the open item changes, the old and new contents get `data-activation-direction` (`right` or `left`, `down` or `up` when vertical). The contents, positioner, popup and backdrop get `data-open`, `data-closed` and the usual [animation](#animations) attributes. The `nav`, the lists and the arrow get `data-open` while an item is open.

A trigger gets `aria-expanded`, `data-popup-open` and `data-pressed` while its item is open, and `data-disabled`. Its icon gets `data-popup-open`. A link with `aria-current="page"` or `data-active` from the server gets both.

### Nest a Navigation Menu

A navigation menu inside a content is a nested menu. Give it its own positioner, popup and viewport, and its content shows next to its trigger while the outer menu stays open. With only a viewport, its content shows inside the outer content. Escape closes the nested menu first:

```html
<div data-phem-navigation-menu-target="content" hidden>
    <a data-phem-navigation-menu-target="link" href="/quick-start">Quick start</a>
    <div data-controller="phem-navigation-menu" data-phem-navigation-menu-orientation-value="vertical"
         data-phem-navigation-menu-side-value="right" data-phem-navigation-menu-align-value="end">
        <ul data-phem-navigation-menu-target="list">
            <li data-phem-navigation-menu-target="item" data-value="handbook">
                <button data-phem-navigation-menu-target="trigger">Handbook</button>
                <div data-phem-navigation-menu-target="content" hidden>
                    <a data-phem-navigation-menu-target="link" href="/styling">Styling</a>
                </div>
            </li>
        </ul>
        <div data-phem-navigation-menu-target="positioner" hidden>
            <div data-phem-navigation-menu-target="popup">
                <div data-phem-navigation-menu-target="viewport"></div>
            </div>
        </div>
    </div>
</div>
```

The arrow keys of the outer content reach the nested triggers, but don't open them: use Enter, Space, a click or the pointer.

## Open a Menu on a Right Click

`phem-context-menu` is a `phem-menu` that opens at the pointer, in place of the browser's menu. Its trigger is an area of the page:

```html
<div data-controller="phem-context-menu">
    <div data-phem-context-menu-target="trigger" class="file">{{ file.name }}</div>
    <div data-phem-context-menu-target="popup" hidden>
        <button data-phem-context-menu-target="item" onClick={{ open(file.id) }}>Open</button>
        <button data-phem-context-menu-target="item" onClick={{ rename(file.id) }}>Rename</button>
        <div data-phem-context-menu-target="separator"></div>
        <button data-phem-context-menu-target="item" onClick={{ delete(file.id) }}>Delete</button>
    </div>
</div>
```

A right click on the trigger opens the menu with its top-left corner at the pointer, and another right click moves it. The Menu key and Shift+F10 open it below the focused element, and a 500 ms long press opens it on a touch screen. Put the popup outside the trigger.

The parts, keys, submenus and values are those of `phem-menu`, with `data-phem-context-menu-` in their names. The popup gets `data-instant="click"` when it opens. Escape returns focus to the element that had it before. A plain click doesn't open the menu, and the trigger gets `data-popup-open` and `data-pressed` but no ARIA, because it isn't a button. Opened with the `open` action or `data-phem-context-menu-open-value` from the server, the menu shows below the trigger.

## Suggest Values While the User Types

As the user types, the browser sends the text to the server. The server renders matching suggestions, and `phem-combobox` handles keyboard navigation and accessibility attributes.

```php
#[Component]
final class CityField
{
    private const array CITIES = ['Lyon', 'Paris', 'Parma', 'Porto'];

    #[State] public string $query = '';
    #[State] public string $city = '';

    public function choose(string $city): void
    {
        $this->city = $city;
    }

    public function render(): Node
    {
        $text = strtolower(trim($this->query));
        $results = '' === $text || $text === strtolower($this->city) ? [] : array_values(array_filter(
            self::CITIES,
            static fn (string $name): bool => str_starts_with(strtolower($name), $text),
        ));

        return (
            <div data-controller="phem-combobox">
                <input data-phem-combobox-target="input" phem:bind={{ query }} phem:live aria-label="City" />
                <div data-phem-combobox-target="popup" hidden>
                    <ul data-phem-combobox-target="list">
                        {% for name in results %}
                            <li key={{ name }} id={{ 'city-' ~ name }} data-phem-combobox-target="item" onClick={{ choose(name) }}>{{ name }}</li>
                        {% endfor %}
                    </ul>
                    <p data-phem-combobox-target="empty">No city.</p>
                </div>
            </div>
        );
    }
}
```

The popup opens when the user types or presses ArrowDown or ArrowUp, and closes when the input is emptied. The focus stays in the input. Clicking an item runs its handler (here `choose`) or follows its link, writes the item's label (its `data-label`, or its text) into the input, and closes the popup. The input then sends the label as if the user had typed it, after the item's handler, so your handler doesn't need to write the text. The controller dispatches `phem-combobox:select` with the `item` in its detail.

The `empty` part is a live region: keep it in the page without `hidden`. It has content only while the list is empty, so screen readers announce "No city." when that happens. A `status` part gets `role="status"`, for a text like "3 cities". The popup and the list get `data-empty` when no item is visible, and the input gets `data-list-empty`. Use `var(--anchor-width)` to make the popup as wide as the input.

Other parts:

- A `trigger` button opens and closes the popup.
- A `clear` button empties the input. It shows only when there's something to clear.
- An `inputGroup` part (the box around the input and its buttons) gets `role="group"` and `data-popup-open`, and the popup is positioned against it.

With `data-phem-combobox-open-on-input-click-value="true"`, a click on the input opens the popup, and emptying the input keeps it open.

### Keyboard and Highlight

| Key | Action |
|---|---|
| ArrowDown, ArrowUp | Opens the popup, then moves the highlight. Past the last item, the highlight returns to the input, unless `data-phem-combobox-loop-focus-value="false"` |
| Enter | Chooses the highlighted item. Without a highlight, it closes the popup and submits the form |
| Escape | Closes the popup. A second Escape clears the input, like the `clear` part |

The highlighted item gets `data-highlighted`, and the input points to it with `aria-activedescendant`. Give each item a stable `id` in a list that changes, so the highlight survives an update. Hovering an item highlights it, and typing removes the highlight.

### Search Inside the Popup

The input can sit in the popup, as a search. A `trigger` button opens the popup, and a `value` part inside it shows the selected label, or its `placeholder`:

```html
<div data-controller="phem-combobox" data-phem-combobox-filter-value="contains" data-phem-combobox-selection-mode-value="single">
    <button type="button" data-phem-combobox-target="trigger">
        <span data-phem-combobox-target="value" placeholder="Select country"></span>
    </button>
    <div data-phem-combobox-target="popup" hidden>
        <input data-phem-combobox-target="input" aria-label="Country" />
        <ul data-phem-combobox-target="list">...</ul>
    </div>
</div>
```

The input gets the focus when the popup opens, and starts empty each time. A choice, Escape or a click outside returns focus to the trigger. The popup gets `role="dialog"`, so give it an `aria-label`. The trigger gets `data-placeholder` while nothing is selected.

### Choose More Than One Value

Set `data-phem-combobox-multiple-value="true"` to choose several items, for a tags field. Show the chosen values as `chip` parts, each with a `chipRemove` part:

```php
#[Component]
final class TagField
{
    private const array TAGS = ['bug', 'docs', 'feature', 'question'];

    #[State] public string $query = '';
    #[State] public array $tags = [];

    public function toggle(string $tag): void
    {
        $this->tags = \in_array($tag, $this->tags, true)
            ? array_values(array_diff($this->tags, [$tag]))
            : [...$this->tags, $tag];
        $this->query = '';
    }

    public function render(): Node
    {
        $text = strtolower(trim($this->query));
        $results = array_values(array_filter(self::TAGS, static fn (string $tag): bool => str_starts_with($tag, $text)));

        return (
            <div data-controller="phem-combobox" data-phem-combobox-multiple-value="true">
                {% for tag in tags %}
                    <span key={{ tag }} data-phem-combobox-target="chip">
                        {{ tag }}
                        <button data-phem-combobox-target="chipRemove" onClick={{ toggle(tag) }} aria-label={{ 'Remove ' ~ tag }}>×</button>
                    </span>
                {% endfor %}
                <input data-phem-combobox-target="input" phem:bind={{ query }} phem:live aria-label="Tags" />
                <div data-phem-combobox-target="popup" hidden>
                    <ul data-phem-combobox-target="list">
                        {% for tag in results %}
                            <li key={{ tag }} id={{ 'tag-' ~ tag }} data-phem-combobox-target="item"
                                aria-selected={{ tag in tags ? 'true' : 'false' }} onClick={{ toggle(tag) }}>{{ tag }}</li>
                        {% endfor %}
                    </ul>
                </div>
            </div>
        );
    }
}
```

The server marks the chosen items with `aria-selected="true"`, and they get `data-selected`. A choice keeps the popup open so the user can pick more, unless the input had text. The input holds no free text: closing the popup clears it. Give each chip the `data-value` of its item, and a chosen item stays at the end of the list even when the server's results no longer include it.

| Key | On | Action |
|---|---|---|
| ArrowLeft | The start of the input | Focuses the last chip |
| Backspace | An empty input | Removes the last chip |
| ArrowLeft, ArrowRight | A chip | Moves between the chips and back to the input |
| Backspace, Delete | A chip | Removes it |

Tab skips the chips. A `chips` part (the row of chips and the input) gets `role="toolbar"` while a chip shows.

### Select One Item of a List of the Browser

With a browser-filtered list (see [Filter a list in the browser](#filter-a-list-in-the-browser)) and `data-phem-combobox-selection-mode-value="single"`, the combobox keeps one selected item, like a select with a search:

```php
<div data-controller="phem-combobox" data-phem-combobox-filter-value="contains"
     data-phem-combobox-selection-mode-value="single" data-phem-combobox-open-on-input-click-value="true">
    <div data-phem-combobox-target="inputGroup">
        <input data-phem-combobox-target="input" aria-label="Fruit" />
        <button type="button" data-phem-combobox-target="clear" aria-label="Clear">×</button>
    </div>
    <input type="hidden" name="fruit" data-phem-combobox-target="value" />
    <div data-phem-combobox-target="popup" hidden>
        <ul data-phem-combobox-target="list">
            {% for fruit in fruits %}
                <li key={{ fruit.id }} data-value={{ fruit.id }} data-phem-combobox-target="item">{{ fruit.name }}</li>
            {% endfor %}
        </ul>
    </div>
</div>
```

Clicking an item selects it: it gets `data-selected` and `aria-selected="true"`, the input shows its label, the hidden `value` part gets its `data-value`, and the combobox dispatches `phem-combobox:change` with the `item` and `value`. The `inputGroup` gets `data-placeholder` while nothing is selected.

The item the server renders with `data-selected` is the initial selection, and a render that changes `data-selected` resets it. The input holds no free text: when the popup closes, it shows the selected label again. Clearing the text, or clicking `clear`, removes the selection.

### Select One Item of a List of the Server

The `single` mode also works when the server searches, like Base UI's async search. Search in the input's `onChange` handler, and bind the hidden `value` part to the selection:

```php
#[Component]
final class ReviewerField
{
    #[State] public string $query = '';
    #[State] public string $selected = '';
    #[State] public array $people = [];

    public function __construct(private readonly PersonRepository $repository)
    {
    }

    public function search(Event $e): void
    {
        $this->query = $e->value()->toString()->trim()->toString();
        $this->people = $this->repository->search($this->query);
    }

    public function render(): Node
    {
        return (
            <div data-controller="phem-combobox" data-phem-combobox-selection-mode-value="single" data-phem-combobox-open-on-input-click-value="true">
                <input data-phem-combobox-target="input" onChange={{ search }} aria-label="Reviewer" />
                <button type="button" data-phem-combobox-target="clear" aria-label="Clear">×</button>
                <input type="hidden" data-phem-combobox-target="value" phem:bind={{ selected }} />
                <div data-phem-combobox-target="popup" hidden>
                    <div data-phem-combobox-target="status">
                        <span data-phem-combobox-status="pending" hidden>Searching…</span>
                        <span data-phem-combobox-status="error" hidden>Failed to fetch people.</span>
                        <span data-phem-combobox-status="idle" hidden>Start typing to search people…</span>
                        <span data-phem-combobox-status="empty" hidden>No matches for "{{ query }}".</span>
                    </div>
                    <p data-phem-combobox-target="empty">Try a different search term.</p>
                    <ul data-phem-combobox-target="list">
                        {% for person in people %}
                            <li key={{ person.id }} id={{ 'person-' ~ person.id }} data-value={{ person.id }} data-label={{ person.name }} data-phem-combobox-target="item">{{ person.name }}</li>
                        {% endfor %}
                    </ul>
                </div>
            </div>
        );
    }
}
```

Choosing an item selects it in the browser. The selected label isn't a search, so the input's event sends an empty text: after a click on **Lindsay Walton**, the server gets `search` with `$e->value` set to `""` and `selected: "lindsay"`. The browser keeps the selected item in the list even when the next results don't include it. The server can also mark it, for example with `data-selected={{ person.id == selected ? '' : null }}`. Give an item a `data-label` when its text holds more than its label, like a name and an email.

The elements with `data-phem-combobox-status` inside the `status` part show the search state. Only the current one shows:

| Status | Shows |
|---|---|
| `pending` | While the input's event runs, after the loading delay (see [Show a loading state](events.md#show-a-loading-state)) |
| `error` | When the input's last event failed. Phem shows no error message for it (see [An event fails and the page doesn’t change](failed-events.md#an-event-fails-and-the-page-doesnt-change)) |
| `idle` | When the list is empty and there's no text to search |
| `empty` | When no item matches the text |
| `results` | When items show, for a text like "3 results found" that the server renders |
| `more` | With `results`, when the `limit` value hides matches of the [browser filter](#filter-a-list-in-the-browser) |

While the input's event runs, the input and the popup get `aria-busy="true"`.

### Show a Choice Before the Server Answers

With a server list, an item's `onClick` handler can save the choice right away, for example by assigning a reviewer. The browser shows the choice before the handler answers:

- With `multiple`, a click adds a chip copied from the `chipTemplate` part, a `<template>` in the chips box. `{label}` in the template becomes the item's label.
- With the `single` mode, the browser selects the item.

While the handler runs, the new chip (or the `clear` part in `single` mode) gets `data-pending`. The server's answer replaces the browser's chip with its own. If the handler fails, the chip gets `data-failed` instead, Phem shows no error message, and after one second the choice is undone.

```php
#[Component]
final class ReviewersField
{
    #[State] public string $query = '';
    #[State] public array $people = [];
    #[State] public array $chosen = [];

    public function __construct(private readonly PersonRepository $repository)
    {
    }

    public function search(Event $e): void
    {
        $this->query = $e->value()->toString()->trim()->toString();
        $this->people = $this->repository->search($this->query);
    }

    public function toggle(string $id): void
    {
        $others = array_values(array_filter($this->chosen, static fn (array $person): bool => $person['id'] !== $id));
        // assign() throws when the person cannot review.
        $this->chosen = $others !== $this->chosen ? $others : [...$this->chosen, $this->repository->assign($id)];
    }

    public function render(): Node
    {
        return (
            <div data-controller="phem-combobox" data-phem-combobox-multiple-value="true">
                <div data-phem-combobox-target="chips">
                    {% for person in chosen %}
                        <span key={{ person.id }} data-value={{ person.id }} data-phem-combobox-target="chip">
                            {{ person.name }}
                            <button type="button" data-phem-combobox-target="chipRemove" onClick={{ toggle(person.id) }} aria-label="Remove {{ person.name }}">×</button>
                        </span>
                    {% endfor %}
                    <template data-phem-combobox-target="chipTemplate">
                        <span data-phem-combobox-target="chip">
                            {label}
                            <button type="button" data-phem-combobox-target="chipRemove" aria-label="Remove {label}">…</button>
                        </span>
                    </template>
                    <input data-phem-combobox-target="input" onChange={{ search }} aria-label="Reviewers" />
                </div>
                <div data-phem-combobox-target="popup" hidden>
                    <ul data-phem-combobox-target="list">
                        {% for person in people %}
                            <li key={{ person.id }} id={{ 'person-' ~ person.id }} data-value={{ person.id }} data-label={{ person.name }}
                                aria-selected={{ person.id in chosen|column('id') ? 'true' : 'false' }}
                                data-phem-combobox-target="item" onClick={{ toggle(person.id) }}>{{ person.name }}</li>
                        {% endfor %}
                    </ul>
                </div>
            </div>
        );
    }
}
```

Style `data-pending` with a spinner and `data-failed` with a warning icon. The `ComboboxChipTemplate`, `ComboboxChipRemove` and `ComboboxClear` [Base UI components](ui.md) do it for you.

### Choose More Than One Item of a List of the Browser

With a browser list and `data-phem-combobox-selection-mode-value="multiple"`, the browser keeps the chosen items and sends no event per choice. The server renders every chip once, each with its item's `data-value` and `hidden` while unchosen:

```php
<div data-controller="phem-combobox" data-phem-combobox-filter-value="contains"
     data-phem-combobox-selection-mode-value="multiple" data-phem-combobox-multiple-value="true">
    <div data-phem-combobox-target="chips" aria-label="Selected languages">
        {% for id, label in languages %}
            <span key={{ id }} data-value={{ id }} hidden data-phem-combobox-target="chip">
                {{ label }}
                <button type="button" data-phem-combobox-target="chipRemove" aria-label="Remove {{ label }}">×</button>
            </span>
        {% endfor %}
        <input data-phem-combobox-target="input" aria-label="Languages" placeholder="e.g. TypeScript"
               data-phem-combobox-description="{count} selected" />
    </div>
    <div data-phem-combobox-target="popup" hidden>
        <ul data-phem-combobox-target="list">
            {% for id, label in languages %}
                <li key={{ id }} data-value={{ id }} data-phem-combobox-target="item">{{ label }}</li>
            {% endfor %}
        </ul>
    </div>
</div>
```

Clicking an item toggles its value and shows or hides its chip, in the order of the choices. `chipRemove` removes one value, and `clear` removes them all. Each change dispatches `phem-combobox:change` with the `item` (or `null`) and the `value` (an array). While values are chosen, the input drops its `placeholder` and gets an `aria-description` from `data-phem-combobox-description` (`{count}` is the number of values).

Items rendered with `data-selected`, and chips rendered without `hidden`, are the initial values. To submit the values with a form, put a hidden input in each chip (`<input type="hidden" name="languages" value="js">`): the fields of a hidden chip are disabled.

### Bind the Chosen Values to State

To keep the chosen values in a `#[State]` array instead of sending them with a form, add a hidden `<select multiple>` with `phem:bind` as a `value` part. Phem renders a selected option for each bound value, and the controller keeps the options in step with the chips:

```php
#[State] public array $languages = ['ts', 'go'];
```

```php
<div data-controller="phem-combobox" data-phem-combobox-filter-value="contains"
     data-phem-combobox-selection-mode-value="multiple" data-phem-combobox-multiple-value="true">
    <!-- the chips and the list, as above -->
    <select multiple hidden phem:bind={{ languages }} data-phem-combobox-target="value">
        {% for id in languages %}<option value={{ id }}></option>{% endfor %}
    </select>
</div>
```

Selecting or removing an item fires `input` and `change` on the `<select>`. The next event sends the selected values in order, for example `['go', 'rust']`. Returning to the server's selection clears the dirty flag.

The `<select>` supplies the initial values, including choices that have no visible chip. If the server rejects an edit, the combobox restores the server's list.

Use binding when choices should stay in the browser until the next event. If item handlers save each choice immediately, binding can remove the pending chip. The [Base UI combobox](ui.md) generates the field for `<Combobox multiple phem:bind={{ languages }}>`.

### Choose More Than One Item of a List of the Server

The `multiple` mode works with a server list too, for a form that sends the choices on submit. The items have no `onClick`, and a choice adds a chip from the `chipTemplate`. `{label}` becomes the item's label, and `{value}` (in attributes) its value:

```php
<form onSubmit={{ save }}>
    <div data-controller="phem-combobox" data-phem-combobox-selection-mode-value="multiple" data-phem-combobox-multiple-value="true">
        <div data-phem-combobox-target="chips" aria-label="Selected reviewers">
            <template data-phem-combobox-target="chipTemplate">
                <span data-phem-combobox-target="chip" aria-label="{label}">
                    {label}
                    <input type="hidden" name="reviewers" value="{value}" />
                    <button type="button" data-phem-combobox-target="chipRemove" aria-label="Remove {label}">×</button>
                </span>
            </template>
            <input data-phem-combobox-target="input" onChange={{ search }} aria-label="Reviewers" />
        </div>
        <div data-phem-combobox-target="popup" hidden>
            <ul data-phem-combobox-target="list">
                {% for person in people %}
                    <li key={{ person.id }} data-value={{ person.id }} data-label={{ person.name }} data-phem-combobox-target="item">{{ person.name }}</li>
                {% endfor %}
            </ul>
        </div>
    </div>
    <button type="submit">Submit</button>
</form>
```

The browser's chips stay through updates until the server renders a chip with the same `data-value`. The submit handler gets the values in `$e->form['reviewers']`: a string for one value, a list for several. For choices the server saves at once, use an `onClick` handler instead (see [Show a choice before the server answers](#show-a-choice-before-the-server-answers)).

### Filter a List in the Browser

A short, fixed list doesn't need a round trip per letter. Render all the items once and set `data-phem-combobox-filter-value` to `contains`, `starts-with` or `fuzzy`:

```php
#[Component]
final class FruitField
{
    private const array FRUITS = ['Apple', 'Banana', 'Cherry', 'Éclair', 'Lemon'];

    public function render(): Node
    {
        $fruits = self::FRUITS;

        return (
            <div data-controller="phem-combobox" data-phem-combobox-filter-value="contains">
                <input data-phem-combobox-target="input" name="fruit" aria-label="Fruit" />
                <div data-phem-combobox-target="popup" hidden>
                    <ul data-phem-combobox-target="list">
                        {% for name in fruits %}
                            <li key={{ name }} id={{ 'fruit-' ~ loop.index }} data-phem-combobox-target="item">{{ name }}</li>
                        {% endfor %}
                    </ul>
                    <p data-phem-combobox-target="empty">No fruit.</p>
                </div>
            </div>
        );
    }
}
```

Items that don't match get `hidden`. Matching ignores case and accents, so "ecl" finds "Éclair", using the page's language or `data-phem-combobox-locale-value` (a Symfony locale like `fr_FR` works). With `fuzzy`, the typed characters must appear in order, so "nwy" finds "New York". `data-phem-combobox-limit-value="10"` shows only the first 10 matches.

Choosing an item writes its label into the input and fires its `input` and `change` events, so `phem:bind` or `onChange` gets the value. Items can still have an `onClick` handler.

- **Groups:** put items in `group` parts with a `groupLabel` heading. A group without visible items hides.
- **Separators:** a `separator` part shows only while there's a visible item before and after it, so a filter leaves no stray lines.
- **Text to skip:** the filter and the label ignore any element in an item with `data-phem-combobox-aside`, such as a keyboard shortcut.
- **Keywords:** an item's `data-keywords` adds extra search terms, one per line.
- **Highlighted matches:** a `highlight` part in an item wraps the matching text in `<mark>` elements, with the class from `data-phem-combobox-mark-class`. It works with server lists too.

```twig
<li id="fruit-lemon" data-phem-combobox-target="item" data-keywords="citrus
sour"><span data-phem-combobox-target="highlight" data-phem-combobox-mark-class="font-bold">Lemon</span></li>
```

An element with `data-phem-combobox-text` is a text template the browser fills in: `{count}` is the number of matches the `limit` hides, and `{query}` is the input's text. Use it in the `more` status and in the `empty` part:

```twig
<div data-phem-combobox-target="status">
    <span data-phem-combobox-status="more" hidden>
        <span data-phem-combobox-text="Hiding {count} results (type a more specific query to narrow results)"></span>
    </span>
</div>
<p data-phem-combobox-target="empty">
    <span data-phem-combobox-text='No results found for "{query}"'></span>
</p>
```

The `mode` value sets the input's `aria-autocomplete`:

| `mode` | Items | The input on ArrowDown and ArrowUp |
|---|---|---|
| `list` (default) | Filtered | Doesn't change |
| `both` | Filtered | Shows the highlighted label |
| `inline` | Not filtered | Shows the highlighted label |
| `none` | Not filtered | Doesn't change |

With `both` and `inline`, Escape restores what the user typed, and a bound input sends the typed text, not the label.

### Highlight, Inline Lists and Grids

| Value | Effect |
|---|---|
| `data-phem-combobox-auto-highlight-value="true"` | Highlights the first item when the user types, or when an arrow key opens the popup |
| `data-phem-combobox-auto-highlight-value="always"` | An open list always has a highlight |
| `data-phem-combobox-keep-highlight-value="true"` | The highlight stays when the pointer leaves the items |
| `data-phem-combobox-highlight-item-on-hover-value="false"` | The pointer doesn't move the highlight |

Without a `popup` part, the list is inline and always open. Use it for a command palette in a dialog. Give an item `data-phem-dialog-target="close"` and choosing it closes the dialog:

```php
<div data-controller="phem-combobox" data-phem-combobox-filter-value="contains" data-phem-combobox-auto-highlight-value="always" data-phem-combobox-keep-highlight-value="true">
    <input data-phem-combobox-target="input" aria-label="Search commands" />
    <div data-phem-combobox-target="list">
        <div data-phem-combobox-target="item" data-phem-dialog-target="close">New Window</div>
        <div data-phem-combobox-target="item" data-phem-dialog-target="close">New Tab</div>
    </div>
</div>
```

In that palette, choosing an item still writes its label in the input. When the items are commands rather than values, add `data-phem-combobox-keep-text-value="true"`: a choice runs the item's handler or opens its link, and leaves the text, the filter and the highlight alone. With a server list, Enter does nothing until the search for the new text answers, so it never runs a command from the old results. It has no effect on a combobox that keeps a selection.

```php
<div data-controller="phem-combobox" data-phem-combobox-filter-value="contains"
     data-phem-combobox-auto-highlight-value="always" data-phem-combobox-keep-text-value="true">
    <input data-phem-combobox-target="input" aria-label="Search commands" />
    <div data-phem-combobox-target="list" aria-label="Commands">
        <div data-phem-combobox-target="item" onClick={{ archive }}>Archive <kbd data-phem-combobox-aside>⌘E</kbd></div>
        <a data-phem-combobox-target="item" href="/settings" tabindex="-1">Settings</a>
    </div>
</div>
```

The [Command component](https://phem.dev/ui/command/) builds this markup for you.

An inline list in a `<dialog>` resets when the dialog closes: the input gets its default value back, the filter and highlight reset, and the list scrolls to the top. A `phem:bind` input gets the value it had when the page loaded, and the bound state follows.

With `data-phem-combobox-grid-value="true"`, the list is a grid, for an emoji picker. Put the items directly in `row` parts. The arrow keys move the highlight in two dimensions, and ArrowUp on the first row returns it to the input. With a browser filter, the visible items refill the rows after each filter, keeping the first row's size.

#### Insert a Choice Into a Text Field

With `data-phem-combobox-insert-into-value` set to the `id` of an `input` or `textarea`, a choice inserts the item's `data-value` at that field's caret and focuses it. The choice selects nothing, but `phem-combobox:select` still fires:

```php
<input id="message" aria-label="Message" />
<div data-controller="phem-combobox" data-phem-combobox-grid-value="true" data-phem-combobox-filter-value="contains" data-phem-combobox-insert-into-value="message">
    <button type="button" data-phem-combobox-target="trigger" aria-label="Choose emoji">😀</button>
    <div data-phem-combobox-target="popup" hidden>
        <input data-phem-combobox-target="input" aria-label="Search emojis" />
        <div data-phem-combobox-target="list">
            <div data-phem-combobox-target="row">
                <span data-phem-combobox-target="item" data-value="😀" data-label="grinning face">😀</span>
                <span data-phem-combobox-target="item" data-value="😎" data-label="smiling face with sunglasses">😎</span>
            </div>
        </div>
    </div>
</div>
```

With the caret after `Hi ` in `Hi !`, searching `sun` and pressing ArrowDown and Enter gives `Hi 😎!`. In the [Base UI components](ui.md), it's the `insertInto` prop of Combobox and Autocomplete:

```php
<Autocomplete id="emoji" grid filter="contains" insertInto="message">
    <ComboboxTrigger aria-label="Choose emoji">😀</ComboboxTrigger>
    <ComboboxPopup>
        <ComboboxInput aria-label="Search emojis" />
        <ComboboxList>
            <ComboboxRow>
                <ComboboxItem value="😀" label="grinning face">😀</ComboboxItem>
            </ComboboxRow>
        </ComboboxList>
    </ComboboxPopup>
</Autocomplete>
```

## Sort a List With Drag and Drop

With `phem-sortable`, users can reorder items by mouse, touch, pen or keyboard. Dropping an item calls the list's [`onCall` handler](events.md#call-a-handler-from-your-javascript). Give lists the same `group` to let users move items between them.

```php
#[Component]
final class Board
{
    #[State] public array $columns = ['todo' => ['a', 'b', 'c'], 'done' => ['d']];

    public function move(Event $e): void
    {
        // The browser makes the detail: check it.
        $card = $e->detail['id'] ?? null;
        $index = $e->detail['index'] ?? null;
        $to = $e->detail['list'] ?? null;
        if (!\is_string($card) || !\is_int($index) || !\is_string($to) || !isset($this->columns[$to])) {
            return;
        }

        foreach ($this->columns as $name => $cards) {
            $this->columns[$name] = array_values(array_diff($cards, [$card]));
        }

        array_splice($this->columns[$to], max(0, min($index, \count($this->columns[$to]))), 0, [$card]);
    }

    public function render(): Node
    {
        return (
            <div class="board">
                {% for name, cards in columns %}
                    <ul key={{ name }} data-controller="phem-sortable" data-phem-sortable-group-value="board"
                        data-phem-sortable-list-value={{ name }} onCall={{ move }}>
                        {% for card in cards %}
                            <li key={{ card }} data-phem-sortable-target="item" data-phem-sortable-id={{ card }}>{{ card }}</li>
                        {% endfor %}
                    </ul>
                {% endfor %}
            </div>
        );
    }
}
```

Pressing an item and moving it 5 px starts a drag. A line marks where the item will land, in this list or another list of the group. On release, the item moves there, and the handler gets this detail when card `b` is dropped at the top of `done`:

```json
{"id": "b", "index": 0, "list": "done"}
```

`id` is the item's `data-phem-sortable-id`, `index` is its new position (from 0), and `list` is the list's `list` value. Dropping an item where it was sends nothing, and Escape cancels the drag. After the update, the list shows the server's order, so an item your handler didn't move goes back. The item also goes back if the event fails.

> [!WARNING]
> The browser builds the detail, so validate it in your handler, as the example does, or map it with `#[MapDetail]`.

Instead of checking each key, map the detail to a class with `#[MapDetail]`. The Serializer keeps the JSON types and the Validator checks the constraints. A detail that isn't valid fails the event with a 400, and the handler doesn't run (see [Map the Detail to an Object](events.md#map-the-detail-to-an-object)):

```php
use Symfony\Component\Validator\Constraints as Assert;

final class MoveCard
{
    public function __construct(
        #[Assert\NotBlank] public readonly string $id,
        #[Assert\PositiveOrZero] public readonly int $index,
        #[Assert\NotBlank] public readonly string $list,
    ) {
    }
}
```

```php
use Phem\Attribute\MapDetail;

public function move(#[MapDetail] MoveCard $move): void
{
    if (!isset($this->columns[$move->list])) {
        return;
    }

    foreach ($this->columns as $name => $cards) {
        $this->columns[$name] = array_values(array_diff($cards, [$move->id]));
    }

    array_splice($this->columns[$move->list], min($move->index, \count($this->columns[$move->list])), 0, [$move->id]);
}
```

### Handles and Touch

You can drag a card by its linked title. Clicking without moving still opens the link. Buttons, inputs, dialogs and popovers inside a card keep their normal behavior and never start a drag.

Add a `handle` target to limit dragging to that part of the item. On touchscreens, handles respond immediately. Without a handle, users must hold the item for 250 ms before dragging so they can still scroll.

### Show the Move With a Gap

The default drop marker is a line. With `marker` set to `gap`, a pointer drag shows the move instead: the item stays in its place as an empty hole, a copy of it follows the pointer, and the list under the pointer opens a gap of the item's size where it will land. Give every list of the group the same value:

```html
<ul data-controller="phem-sortable" data-phem-sortable-group-value="board"
    data-phem-sortable-list-value="todo" data-phem-sortable-marker-value="gap">
```

During the drag, the item gets `data-sortable-hole` (`phem.css` hides its content), the copy gets `data-sortable-ghost` and goes at the end of the `<body>`, and the item where the gap opens gets `data-sortable-gap="start"`, with the size in `--sortable-gap`. At the end of a list, the last item gets `data-sortable-gap="end"`, and an empty list gets `data-sortable-gap="inside"`. `phem.css` turns the size into a margin with a short transition. Style the holes and the copy with the attributes:

```css
[data-sortable-hole] { outline: 2px dashed #94a3b8; }
[data-sortable-ghost] { rotate: 2deg; box-shadow: 0 8px 24px rgb(0 0 0 / 0.2); }
```

A keyboard drag still moves the item itself, step by step.

### Sortable List Keyboard

Space or Enter on an item (or its handle) picks it up. The arrow keys of the `orientation` value (`vertical` by default) move it in its list, and the other arrows move it to the previous or next list of the group. Space or Enter drops it, and Escape cancels. Items that can't take focus get `tabindex="0"`; set `tabindex="-1"` on an item the keyboard should skip.

### Style the Drag

During a drag, the item gets `data-dragging`, the group's lists get `data-sorting`, and the list under the drop point gets `data-drop`. `phem.css` draws the drop line with the `::after` of the `data-drop` list. Change it with custom properties, and style the rest with the attributes:

```css
:root { --sortable-drop-color: #16a34a; --sortable-drop-thickness: 3px; }
[data-dragging] { opacity: 0.6; }
[data-sorting] { outline: 2px dashed #94a3b8; }
```

The line has `position: fixed`, so a `transform`, `filter` or `contain` on the list or its ancestors misplaces it. Avoid those, or draw your own marker on `[data-drop]::after`.

### Announcements

During a keyboard drag, screen readers hear each step:

```text
Picked up b. Position 2 of 3 in todo.
b: position 1 of 2 in done.
Dropped b at position 1 of 2 in done.
```

The item's name is its `aria-label`, its handle's `aria-label`, or its text. The list's name is its `aria-label` or its `list` value, so give lists a readable label such as `aria-label="To do"`. Translate the texts with the `picked-up-message`, `moved-message`, `dropped-message` and `cancelled-message` values, using `{item}`, `{position}`, `{count}` and `{list}`:

```html
<ul data-controller="phem-sortable" aria-label="Tâches"
    data-phem-sortable-picked-up-message-value="{item} pris, position {position} sur {count}.">
```

## Open a Modal Dialog

Use `phem-dialog` to open a native `<dialog>` as a modal.

```html
<div data-controller="phem-dialog">
    <button data-phem-dialog-target="trigger">Edit</button>
    <dialog data-phem-dialog-target="popup">
        <h2 data-phem-dialog-target="title" id="edit-title">Edit the title</h2>
        <input phem:bind={{ title }} />
        <button onClick={{ save }} data-phem-dialog-target="close">Save</button>
        <button data-phem-dialog-target="close">Cancel</button>
    </dialog>
</div>
```

Clicking **Edit** opens the dialog, and clicking a `close` part closes it after its `[data-ending-style]` animations. Escape and a click on the backdrop close it too. While it's open, the rest of the page is inert and doesn't scroll. The `open` and `close` actions work from any other element, and `phem:shortcut="mod+k"` on a trigger opens it with a key (see [Add keyboard shortcuts](events.md#add-keyboard-shortcuts)).

The server can open it with `data-phem-dialog-open-value={{ editing }}`. A dialog closed some other way, like a `<form method="dialog">`, updates the state too.

To keep the dialog open on Escape and backdrop clicks, set `data-phem-dialog-dismiss-value="false"`. For an alert dialog, set `data-phem-dialog-disable-pointer-dismissal-value="true"`, so only Escape and the `close` parts close it.

### Dialog Keyboard and Focus

Opening the dialog focuses its first focusable element. Tab and Shift+Tab cycle inside a modal dialog, and on close the focus returns to the element that had it before (see [Choose the focus](#choose-the-focus)).

### Dialog Accessibility

The dialog gets `aria-labelledby` from its `title` part and `aria-describedby` from a `description` part, with or without ids. The trigger gets `aria-haspopup="dialog"`, `aria-expanded` and `data-popup-open`. The dialog gets `data-open` or `data-closed`.

### Values

| Value | Default | Effect |
|---|---|---|
| `open` | `false` | The state: the dialog is open |
| `dismiss` | `true` | Escape and a backdrop click close the dialog |
| `disable-pointer-dismissal` | `false` | A backdrop click (or a press outside a non-modal dialog) doesn't close it |
| `modal` | `true` | `true`: a modal, the page is inert. `false`: the page stays active, and Escape or a press outside closes it. `trap-focus`: like `false`, but Tab stays in the dialog |
| `swipe-direction` | none | Makes it a drawer: `up`, `down`, `left` or `right` |
| `snap-points` | none | The heights where a drawer stops (see [Stop a drawer at snap points](#stop-a-drawer-at-snap-points)) |
| `snap-point` | the first one | The state: the drawer's current snap point |
| `snap-to-sequential-points` | `false` | A fast swipe doesn't skip a snap point |
| `confirm-close` | none | The `id` of a dialog that asks before closing (see [Ask before the close](#ask-before-the-close)) |
| `final-focus` | none | A CSS selector to focus after the close |
| `virtual-keyboard` | `false` | Tracks the phone keyboard (see [Lift the fields above the keyboard of a phone](#lift-the-fields-above-the-keyboard-of-a-phone)) |

### Stack Dialogs

A dialog opened inside an open dialog gets `data-nested`. Each dialog behind it gets `data-nested-dialog-open` and `--nested-dialogs`, the number of dialogs open inside it, so you can stack them:

```css
dialog[data-nested-dialog-open] { scale: calc(1 - 0.05 * var(--nested-dialogs)); }
```

### Open a Dialog From Several Triggers

Like a popover (see [Open one popover from several triggers](#open-one-popover-from-several-triggers)), a dialog can have several `trigger` parts, plus any element with `data-phem-dialog-for` set to the root's `id`. A menu item can be a detached trigger: the click closes the menu and opens the dialog. The `payload` part shows the trigger's `data-phem-dialog-payload` text:

```html
<button data-phem-dialog-for="details" data-phem-dialog-payload="Dialog 1">Open 1</button>
<button data-phem-dialog-for="details" data-phem-dialog-payload="Dialog 2">Open 2</button>

<div id="details" data-controller="phem-dialog">
    <dialog data-phem-dialog-target="popup">
        <h2 data-phem-dialog-target="title">
            <span data-phem-dialog-target="payload"></span>
        </h2>
        <button data-phem-dialog-target="close">Close</button>
    </dialog>
</div>
```

After a click on **Open 2**, the title reads `Dialog 2`. The `trigger-id` value holds the opening trigger's `id`: the server can set it with `data-phem-dialog-open-value="true"`, and the `open` action takes a `trigger-id` param.

### Ask Before the Close

If closing a dialog would discard edits, you can ask for confirmation first. Put a second `phem-dialog` inside the popup and set `confirm-close` to its `id`.

After the user changes a field, Escape, a click on the backdrop, a `close` part or the `close` action opens the confirmation. Add `data-phem-dialog-discard` to the discard button. Clicking it closes both dialogs and restores the server values.

```html
<div data-controller="phem-dialog" data-phem-dialog-confirm-close-value="discard">
    <button data-phem-dialog-target="trigger">Tweet</button>
    <dialog data-phem-dialog-target="popup">
        <form method="dialog">
            <textarea required></textarea>
            <button data-phem-dialog-target="close" type="button">Cancel</button>
            <button>Tweet</button>
        </form>
        <div id="discard" data-controller="phem-dialog" data-phem-dialog-disable-pointer-dismissal-value="true">
            <dialog data-phem-dialog-target="popup" role="alertdialog">
                <button data-phem-dialog-target="close">Go back</button>
                <button data-phem-dialog-target="close" data-phem-dialog-discard>Discard</button>
            </dialog>
        </div>
    </dialog>
</div>
```

Try typing in the text area, then press Escape. Choose **Go back** to keep editing or **Discard** to close both dialogs and clear your changes. If you haven't edited anything, the dialog closes immediately. Submitting a `<form method="dialog">` also skips confirmation.

### Choose the Focus

The dialog's `[autofocus]` element gets the first focus, without scrolling the dialog. After the close, the focus returns to the element that had it before the open. Set `final-focus` to a CSS selector to send it elsewhere: `data-phem-dialog-final-focus-value="#next-step"`.

### Add a Backdrop and a Viewport

The native `::backdrop` covers the page. For a backdrop with its own animation, add a `backdrop` part outside the dialog. It opens and closes with the dialog, with the usual [animation](#animations) attributes.

To place the popup inside a positioning box (Base UI's `Dialog.Viewport`), make the `<dialog>` the `viewport` part and put the `popup` part inside it. A press on the viewport outside the popup counts as a backdrop click:

```html
<div data-controller="phem-dialog">
    <button data-phem-dialog-target="trigger">Edit</button>
    <div class="backdrop" data-phem-dialog-target="backdrop" hidden></div>
    <dialog class="viewport" data-phem-dialog-target="viewport">
        <div class="popup" data-phem-dialog-target="popup">
            <h2 data-phem-dialog-target="title">Edit</h2>
            ...
        </div>
    </dialog>
</div>
```

### Close a Drawer With a Swipe

Set the `swipe-direction` value (`up`, `down`, `left` or `right`) to turn the dialog into a drawer that closes with a swipe in that direction:

```html
<div data-controller="phem-dialog" data-phem-dialog-swipe-direction-value="down">
    <button data-phem-dialog-target="trigger">Filters</button>
    <dialog data-phem-dialog-target="popup" class="sheet">...</dialog>
</div>
```

While the user swipes, the popup gets `data-swiping`, the distance in `--drawer-swipe-movement-x` or `--drawer-swipe-movement-y`, and the progress toward closing in `--drawer-swipe-progress` (0 to 1). Releasing past half the popup's size, or after a fast swipe, closes it. After the release, `--drawer-swipe-strength` (0.1 to 1) is smaller for faster swipes, so you can scale the transition with it:

```css
.sheet {
    margin: auto 0 0;
    width: 100%;
    transform: translateY(var(--drawer-swipe-movement-y, 0px));
    transition: transform calc(var(--drawer-swipe-strength, 1) * 300ms);
}
.sheet[data-swiping] { transition: none; }
.sheet[data-starting-style], .sheet[data-ending-style] { transform: translateY(100%); }
.sheet::backdrop { opacity: calc(1 - var(--drawer-swipe-progress, 0)); }
```

The popup also gets `data-swipe-direction`, and `data-swipe-dismiss` while a swipe close animates. Pressing a field, a button, a link or a label doesn't start a swipe, and neither does an element with `data-phem-swipe-ignore`. A mouse press in a `content` part selects text instead. Scrollable content scrolls first, and only swipes once it reaches its start.

Unlike a dialog, a drawer focuses its popup on open. Put `autofocus` on an element to focus that instead.

A drawer opened inside a drawer gives the one behind it `data-nested-drawer-open`, `--nested-drawers`, and `data-nested-drawer-swiping` while the front one is swiped. Each popup gets `--drawer-frontmost-height` (the height of the front drawer) and, while it's resizing, `--drawer-height`, so the drawer behind can match the front one's size, with each popup in a `viewport` part:

```css
.drawer[data-nested-drawer-open] { height: var(--drawer-frontmost-height); }
.drawer { height: var(--drawer-height, auto); }
```

### Stop a Drawer at Snap Points

A bottom sheet can stop at several heights. Set `snap-points` to a list of heights: a number from 0 to 1 is a fraction of the viewport, a larger number is px, and a string can use `px` or `rem`. The drawer opens at the first point:

```php
<div data-controller="phem-dialog" data-phem-dialog-swipe-direction-value="down" data-phem-dialog-snap-points-value={{ ['148px', 1] }}>
    <button data-phem-dialog-target="trigger">Details</button>
    <dialog class="sheet" data-phem-dialog-target="popup">...</dialog>
</div>
```

The popup gets `--drawer-snap-point-offset` (the distance from full height to the snap point), `--drawer-height`, and `data-expanded` at full height. Add the offset to the transform:

```css
.sheet { transform: translateY(calc(var(--drawer-snap-point-offset, 0px) + var(--drawer-swipe-movement-y, 0px))); }
```

On release, the drawer stops at the nearest snap point, or closes if that's nearer. A fast swipe jumps to the next point unless `data-phem-dialog-snap-to-sequential-points-value="true"`. The `snap-point` value holds the current point, and a change dispatches `phem-dialog:snap` with `snapPoint` in its detail. Snap points apply to `up` and `down` drawers.

### Open a Drawer With a Swipe From the Edge

A `swipeArea` part is a strip at the screen's edge. Swiping away from the edge opens the drawer, which follows the pointer:

```html
<div data-controller="phem-dialog" data-phem-dialog-swipe-direction-value="right" data-phem-dialog-modal-value="false">
    <div class="swipe-area" data-phem-dialog-target="swipeArea"></div>
    <dialog class="drawer" data-phem-dialog-target="popup">...</dialog>
</div>
```

The same CSS animates it: `--drawer-swipe-progress` goes from 1 at the edge to 0 when open. During a swipe, the controller dispatches `phem-dialog:swipe` with the `progress`, and the `viewport` and `backdrop` parts get `--drawer-swipe-progress` too. The dialog also dispatches `phem-dialog:open` and `phem-dialog:close`.

### Indent the Page Behind a Drawer

`phem-drawer-provider` shrinks the page while a drawer inside it is open, like Base UI's drawer Provider, Indent and IndentBackground:

```html
<div data-controller="phem-drawer-provider">
    <div class="indent-background" data-phem-drawer-provider-target="background"></div>
    <div class="indent" data-phem-drawer-provider-target="indent">
        <!-- the page, with drawers -->
    </div>
</div>
```

While a drawer is open, the `indent` and `background` parts get `data-active` (otherwise `data-inactive`) and `--drawer-swipe-progress`. Regular dialogs don't affect them:

```css
.indent { transition: transform 0.4s; transform-origin: center top; }
.indent[data-active] { transform: scale(calc(0.98 + 0.02 * var(--drawer-swipe-progress))) translateY(calc(0.5rem * (1 - var(--drawer-swipe-progress)))); }
```

### Lift the Fields Above the Keyboard of a Phone

Set `data-phem-dialog-virtual-keyboard-value="true"` on a bottom sheet with fields. While the on-screen keyboard covers the bottom of the screen, the popup gets its height in `--drawer-keyboard-inset`, and the focused field scrolls into view. The variable disappears when the keyboard closes, so always give it a fallback:

```css
.footer:focus-within { padding-bottom: calc(1rem + var(--drawer-keyboard-inset, 0px)); }
```

## Collapse a Sidebar

`phem-sidebar` collapses the side navigation of a layout. On a small screen, it opens the same navigation as a drawer.

```html
<div data-controller="phem-sidebar" data-phem-sidebar-open-value="true" class="layout">
    <div class="sidebar" data-phem-sidebar-target="panel" data-phem-sidebar-collapse="icon">
        <nav aria-label="Main">...</nav>
    </div>
    <main>
        <button data-phem-sidebar-target="trigger" phem:shortcut="mod+b" aria-label="Toggle sidebar">...</button>
    </main>
</div>
```

Clicking a trigger collapses the panel, and clicking again expands it. The controller only sets the state, and your CSS does the rest: the panel gets `data-state="collapsed"`, and `data-collapsible` gets the text of `data-phem-sidebar-collapse`. While the panel is expanded, `data-collapsible` is empty.

```css
.sidebar { width: 16rem; transition: width 200ms; }
.sidebar[data-collapsible="icon"] { width: 3rem; }
```

Use `offcanvas` for a panel that slides off the screen. If the focus is in the panel when it collapses, it moves to a visible trigger outside. Add `visibility: hidden` to the collapsed panel so Tab skips its links.

Triggers get `aria-expanded` and `aria-controls`. A trigger outside the layout needs `data-phem-sidebar-for` with the layout's `id`. The `toggle`, `open` and `close` actions work from any other element.

### Remember the Sidebar State

Set the `cookie` value to a name, and the state goes in that cookie for a year. Read the cookie on the server to render the next page in the same state:

```php
<div data-controller="phem-sidebar"
     data-phem-sidebar-open-value={{ open ? 'true' : 'false' }}
     data-phem-sidebar-cookie-value="sidebar_state">
```

The cookie is `true` or `false`, and it wins over the `open` value on load. If a cached page has the wrong state, the browser corrects it, but the sidebar moves as the page loads.

Without a cookie, the state lasts until the next page. A [persistent layout](pages.md#keep-a-layout-between-visits) keeps it between visits, but not after a reload.

### Turn the Sidebar Into a Drawer

Put the navigation in the `<dialog>` of a [`phem-dialog` drawer](#close-a-drawer-with-a-swipe), and mark it as the sidebar's `dialog` part:

```html
<div class="sidebar" data-phem-sidebar-target="panel" data-phem-sidebar-collapse="icon"
     data-controller="phem-dialog" data-phem-dialog-swipe-direction-value="left">
    <dialog role="group" aria-label="Sidebar" data-phem-dialog-target="popup" data-phem-sidebar-target="dialog">
        <nav aria-label="Main">...</nav>
    </dialog>
</div>
```

Your CSS decides when the panel is a drawer. Set `--phem-sidebar-drawer` to `1` for small screens. For large ones, show the closed dialog as part of the page:

```css
.sidebar { --phem-sidebar-drawer: 1; }

@media (width >= 48rem) {
    .sidebar { --phem-sidebar-drawer: 0; }
    .sidebar dialog { display: block; position: sticky; top: 0; height: 100vh; }
}
```

On a small screen, the triggers open and close the drawer, and the panel is always `expanded`, whatever the state of the large screen. That state and its cookie don't change. The drawer closes when the screen gets larger or when a link opens another page. For a button that changes the page in place, add `data-phem-dialog-target="close"`.

The `role="group"` keeps a screen reader from announcing a dialog on a large screen. The controller removes it while the drawer is open.

The [Sidebar component](https://phem.dev/ui/sidebar/) builds this markup for you, with its menus and its styles.

## Resize Panels

`phem-resizable` puts a handle between two panels. Dragging the handle makes one panel larger and the other smaller.

```html
<div class="group" data-controller="phem-resizable">
    <nav data-phem-resizable-target="panel" data-phem-resizable-size="25%" data-phem-resizable-min="160px">...</nav>
    <div class="handle" data-phem-resizable-target="handle" aria-label="Resize the navigation"></div>
    <main data-phem-resizable-target="panel">...</main>
</div>
```

```css
.group { display: flex; height: 100vh; }
.group > nav { flex: 0 1 25%; min-width: 160px; }
.group > main { flex: 1 1 0; min-width: 0; }
.handle { flex-shrink: 0; width: 4px; background: #ddd; cursor: col-resize; }
```

The controller sets each panel's size with inline styles. The `flex` and `min-width` rules above give the panels the same sizes before it starts, so nothing moves as the page loads.

For panels in a column, set `data-phem-resizable-orientation-value="vertical"` and `flex-direction: column`, and give the group a height. For a layout with rows and columns, put another group in a panel.

### Set the Size of a Panel

A size is a percentage of the group (`25%`, or just `25`) or a length in `px`, `rem`, `em`, `vw` or `vh`:

| Attribute | Effect |
|---|---|
| `data-phem-resizable-size` | The first size. Panels without one share the rest |
| `data-phem-resizable-min`, `data-phem-resizable-max` | The smallest and largest size |
| `data-phem-resizable-collapsed-size` | The size when the panel is collapsed. Without it, the panel doesn't collapse |

A panel whose first size is a length keeps that width when the window changes, and the other panels take up the difference. Leave at least one panel with a percentage or no size.

When a panel reaches its limit, the drag continues with the next one. Put the padding on an element inside the panel, because a panel can't get smaller than its own padding.

### Collapse a Panel

Give a panel a `collapsed-size` smaller than its `min`:

```html
<nav data-phem-resizable-target="panel" data-phem-resizable-size="25%"
     data-phem-resizable-min="160px" data-phem-resizable-collapsed-size="48px">...</nav>
```

Dragging the handle past the middle, between 160 and 48 pixels, collapses the panel. Dragging it back expands it. While it's collapsed, the panel has `data-collapsed`, so your CSS can hide the labels and keep the icons.

### Resize With the Keyboard

The handle is a `separator` that takes the focus. Name the panel before it in its `aria-label`; the controller adds the other ARIA attributes.

| Key | Effect |
|---|---|
| Arrow keys | Move the handle by 5% of the group. Change it with the `step` value |
| <kbd>Home</kbd>, <kbd>End</kbd> | Give the panel before the handle its smallest or largest size |
| <kbd>Enter</kbd> | Collapse or expand the panel next to the handle |

Double-clicking a handle restores the first size of the panel before it. Add `aria-disabled="true"` to a handle that shouldn't move.

### Remember the Sizes

The sizes stay when an event updates the page. To keep them between pages, set the `cookie` value to a name and give each panel an `id`:

```html
<div data-controller="phem-resizable" data-phem-resizable-cookie-value="mail_layout">
    <div id="list" data-phem-resizable-target="panel" data-phem-resizable-size="30%">...</div>
    <div data-phem-resizable-target="handle" aria-label="Resize the list"></div>
    <div id="message" data-phem-resizable-target="panel">...</div>
</div>
```

The cookie holds JSON such as `{"list":42.5,"message":57.5}`. A size is a percentage, a length (`"240px"`) or `"collapsed"`. Read it on the server and render the panels with those sizes. Validate the values first, since users can edit their cookies.

You can also set the sizes from the server with `data-phem-resizable-sizes-value="[30, 70]"`, one for each panel. Rendering a new value, or a new `data-phem-resizable-size`, replaces the sizes the user chose.

### React to a Resize

Each move dispatches `phem-resizable:change`. The end of a drag, or a key, dispatches `phem-resizable:commit`. Both have the panels' percentages in `sizes`, a `reason` (`drag`, `keyboard` or `reset`) and a `source`.

The [Resizable component](https://phem.dev/ui/resizable/) builds this markup for you, and reads the cookie on the server.

## Switch Between Tabs

When the user selects a tab, `phem-tabs` displays its panel and hides the others.

```html
<div data-controller="phem-tabs" data-phem-tabs-active-value="profile">
    <div data-phem-tabs-target="list" aria-label="Settings">
        <button data-phem-tabs-target="tab" data-value="profile">Profile</button>
        <button data-phem-tabs-target="tab" data-value="security">Security</button>
        <span data-phem-tabs-target="indicator"></span>
    </div>
    <div data-phem-tabs-target="panel" data-value="profile">...</div>
    <div data-phem-tabs-target="panel" data-value="security" hidden>...</div>
</div>
```

Each tab shows the panel with the same value: its `data-value`, its `key`, or its position. The `active` value holds the selected tab. Set it to pick a tab on load, or from a handler. Without one, the first enabled tab is selected. The selected tab gets `data-active`, and hidden panels get `data-hidden`. All the parts get `data-orientation` and `data-activation-direction` (`left`, `right`, `up`, `down` or `none`), and panels get `data-index` and the usual [animation](#animations) attributes.

### Tabs Keyboard and Focus

The arrow keys move between the tabs, skipping disabled ones, and Enter or Space selects the focused tab. Home and End jump to the ends. With `data-phem-tabs-activate-on-focus-value="true"`, focusing a tab selects it. With `data-phem-tabs-orientation-value="vertical"`, Up and Down replace Left and Right. The focus wraps unless `data-phem-tabs-loop-focus-value="false"`. Only one tab is in the Tab order.

A panel without focusable content gets `tabindex="0"`, so Tab reaches its text.

### Tabs Accessibility

The controller sets the tab roles and links each tab to its panel, with or without ids.

A tab isn't a link. For a bar of links to other pages, don't use `phem-tabs`: use a `<nav>` and mark the current page with `aria-current="page"` (no controller needed). For links with menus, use [`phem-navigation-menu`](#build-a-navigation-menu):

```html
<nav aria-label="Settings">
    <a href="/settings/profile" aria-current="page">Profile</a>
    <a href="/settings/security">Security</a>
</nav>
```

### Move an Indicator

The `indicator` part gets the selected tab's box, for a line that slides under it:

```css
[data-phem-tabs-target="indicator"] {
    position: absolute;
    left: var(--active-tab-left);
    width: var(--active-tab-width);
    bottom: 0;
    height: 2px;
    transition: left 200ms, width 200ms;
}
```

The variables are `--active-tab-left`, `--active-tab-top`, `--active-tab-right`, `--active-tab-bottom`, `--active-tab-width` and `--active-tab-height`, measured from inside the list's border.

### Let the Browser Search Find the Tabs Text

With `data-phem-tabs-hidden-until-found-value="true"` (or `data-phem-tabs-hidden-until-found` on one panel), hidden panels get `hidden="until-found"`, and the browser's find selects the tab that holds the text.

## Toggle a Button, a Switch or a Checkbox

`phem-toggle` gives a pressed or checked state to a toggle button, a switch or a checkbox:

```html
<button type="button" data-controller="phem-toggle" aria-label="Bold">B</button>

<label>
    <span role="switch" data-controller="phem-toggle">
        <span data-phem-toggle-target="indicator"></span>
        <input type="checkbox" hidden phem:bind={{ alerts }} data-phem-toggle-target="input" />
    </span>
    Alerts
</label>

<label>
    <span role="checkbox" data-controller="phem-toggle" data-phem-toggle-name-value="terms">
        <span data-phem-toggle-target="indicator">✓</span>
        <input type="checkbox" hidden data-phem-toggle-target="input" />
    </span>
    I accept the terms
</label>
```

The role determines which attributes change. A switch or checkbox uses `aria-checked` and either `data-checked` or `data-unchecked`. A toggle button uses `aria-pressed` and `data-pressed`.

Click the control or its label to toggle it. Space works on all three controls. Enter works on switches and toggle buttons.

In browsers that support the `focusVisible` option of `focus()`, clicking a label with the mouse focuses the control without a ring. Keyboard, screen reader and scripted label clicks keep the ring.

The `checked` value holds the state. Without it, the initial state comes from the input's `checked`, or from `aria-checked` or `aria-pressed`. Each change by the user dispatches `phem-toggle:change` with `{ checked, indeterminate, value }`.

| Value | Default | Effect |
|---|---|---|
| `checked` | `false` | The state (pressed, for a toggle button) |
| `indeterminate` | `false` | A mixed checkbox: `aria-checked="mixed"` and `data-indeterminate`. A click checks it |
| `disabled` | `false` | Blocks user changes, and adds `data-disabled` and `aria-disabled="true"` |
| `read-only` | `false` | Blocks user changes, and adds `data-readonly` and `aria-readonly="true"` |
| `required` | `false` | Adds `data-required`, `aria-required="true"`, and `required` on the input |
| `name`, `form` | | The input's `name` and `form` |
| `value` | `on` | What the input sends when checked |
| `unchecked-value` | | What an `<input type="hidden">` sends when unchecked |
| `keep-mounted` | `false` | Keeps a checkbox's indicator visible when unchecked |

A non-`<button>` element gets `role="button"` and `tabindex="0"` if it lacks them. A switch or checkbox inside a `<label>` gets named by that label, and its `indicator` parts get `aria-hidden="true"`.

### Toggle Form Field

The `input` target (or the first checkbox inside) is the form field:

- A checkbox input mirrors the state in `checked`. Hide it with `hidden` or a visually hidden class.
- An `<input type="hidden">` gets the `value` value when checked and `unchecked-value` when not. Without `unchecked-value`, it's disabled when unchecked, so the form doesn't send it.
- Use a checkbox input for a required control: the browser doesn't validate hidden inputs.
- User changes dispatch `input` and `change` on the input, so `phem:bind` and `phem:live` see them. With `phem:bind`, the input's value from the server sets the state after an update.

`phem-form` and `phem-field` focus the element, not the hidden input. See [Validate a switch, a checkbox or a radio group](#validate-a-switch-a-checkbox-or-a-radio-group).

The `indicator` targets (a check mark, a switch thumb) get the same data attributes as the element. A checkbox's indicator shows only while checked or indeterminate, with the open and close [animation](#animations) attributes.

`phem-checkbox-group` and `phem-toggle-group` set the state of their `phem-toggle` items. See [Select all the rows](#select-all-the-rows) and [Press one button of a group](#press-one-button-of-a-group).

## Press One Button of a Group

`phem-toggle-group` shares one state across a group of toggle buttons, like the alignment buttons of a text editor:

```html
<div data-controller="phem-toggle-group" data-phem-toggle-group-value-value='["left"]' aria-label="Alignment">
    <button type="button" data-phem-toggle-group-target="item" data-value="left">Left</button>
    <button type="button" data-phem-toggle-group-target="item" data-value="center">Center</button>
    <button type="button" data-phem-toggle-group-target="item" data-value="right">Right</button>
</div>
```

Clicking an item presses it, and clicking a pressed item releases it. Without `multiple`, pressing one item releases the others. The `value` value holds the pressed items' values (each item's `data-value`, its `phem-toggle` `value`, its `key`, or its position). Each user change dispatches `phem-toggle-group:change` with `{ value }`.

| Value | Default | Effect |
|---|---|---|
| `value` | `[]` | The pressed items' values |
| `multiple` | `false` | Several items can be pressed |
| `orientation` | `horizontal` | `horizontal` (Left and Right move the focus) or `vertical` (Up and Down) |
| `loop-focus` | `true` | The arrow keys wrap from the last item to the first |
| `disabled` | `false` | No item changes. Adds `data-disabled` and `aria-disabled="true"` |

The group gets `role="group"`, `data-orientation` and `data-multiple`. The items get `aria-pressed`, `data-pressed`, `data-orientation`, and `data-disabled` when they or the group are disabled.

### Toggle Group Keyboard

The items share one tab stop. The arrow keys move between them and skip disabled ones, Home and End jump to the ends, and Space or Enter presses the focused item.

### Use Toggle Items

An item can be a [`phem-toggle`](#toggle-a-button-a-switch-or-a-checkbox) button:

```html
<div data-controller="phem-toggle-group" data-phem-toggle-group-multiple-value="true" aria-label="Style">
    <button type="button" data-controller="phem-toggle" data-phem-toggle-group-target="item" data-value="bold">Bold</button>
    <button type="button" data-controller="phem-toggle" data-phem-toggle-group-target="item" data-value="italic">Italic</button>
</div>
```

The group owns their state, so don't give these items a `checked` value. A `phem-toggle` item with the `disabled` value is a disabled item. The group itself has no form field: use the `input` of a `phem-toggle` item, or `phem:bind` on a hidden input.

### Put the Group in a Toolbar

In a [`phem-toolbar`](#group-controls-in-a-toolbar), make the group a `group` part of the toolbar, and its items `item` parts of the toolbar too. The toolbar then handles the arrow keys, the tab stop and `data-orientation`, and the group keeps the pressed state:

```html
<div data-controller="phem-toolbar" aria-label="Editor">
    <div data-controller="phem-toggle-group" data-phem-toolbar-target="group" data-phem-toggle-group-value-value='["start"]' aria-label="Justify">
        <button type="button" data-phem-toggle-group-target="item" data-phem-toolbar-target="item" data-value="start">Start</button>
        <button type="button" data-phem-toggle-group-target="item" data-phem-toolbar-target="item" data-value="end">End</button>
    </div>
    <button type="button" data-phem-toolbar-target="item">Bold</button>
</div>
```

ArrowRight on **End** moves to **Bold**, and ArrowRight on **Bold** wraps back to **Start**.

## Group Controls in a Toolbar

`phem-toolbar` gives a row of controls a single tab stop, and the arrow keys move between them:

```html
<div data-controller="phem-toolbar" aria-label="Format">
    <div data-phem-toolbar-target="group" aria-label="Alignment">
        <button type="button" data-phem-toolbar-target="item">Left</button>
        <button type="button" data-phem-toolbar-target="item">Center</button>
    </div>
    <div data-phem-toolbar-target="separator"></div>
    <button type="button" data-phem-toolbar-target="item" aria-disabled="true" onClick={{ bold }}>Bold</button>
    <a href="/help" data-phem-toolbar-target="item">Help</a>
    <input data-phem-toolbar-target="item" aria-label="Zoom" value="100" />
</div>
```

An `item` is any focusable element: a button, a link, an input. A `group` part holds some items (it can be a [`phem-toggle-group`](#press-one-button-of-a-group)), and a `separator` divides them. The tab stop is the last focused item, or the first one.

| Value | Default | Description |
|---|---|---|
| `orientation` | `horizontal` | `horizontal` or `vertical`: which arrow keys move the focus |
| `loop-focus` | `true` | The arrow keys wrap from the last item to the first |
| `disabled` | `false` | Disables all the items |

### Toolbar Keyboard

ArrowRight and ArrowLeft move between items (ArrowDown and ArrowUp when vertical). Home and End don't move the focus. In a text input, ArrowLeft and ArrowRight move the caret, and only leave the input at the start or end of its text.

### Disabled Items

An item with `aria-disabled="true"` (or in a group with `aria-disabled="true"`, or in a disabled toolbar) stays in the focus order so keyboard users can find it, but clicks do nothing and inputs take no text. It gets `data-disabled` and `data-focusable`. An item with the native `disabled` attribute is skipped.

### Toolbar Accessibility

The toolbar gets `role="toolbar"` and `aria-orientation`, a group gets `role="group"`, and a separator gets `role="separator"` with the opposite orientation. All the parts get `data-orientation`.

## Choose One Option in a Radio Group

`phem-radio-group` builds a radio group from custom elements, for radios with your own style:

```html
<div data-controller="phem-radio-group" data-phem-radio-group-value-value={{ apple }} aria-label="Apple">
    <label>
        <span data-phem-radio-group-target="radio" data-value="fuji">
            <span data-phem-radio-group-target="indicator"></span>
        </span>
        Fuji
    </label>
    <label>
        <span data-phem-radio-group-target="radio" data-value="gala">
            <span data-phem-radio-group-target="indicator"></span>
        </span>
        Gala
    </label>
    <input type="hidden" name="apple" data-phem-radio-group-target="input" phem:bind={{ apple }} phem:live />
</div>
```

Clicking a radio, or its `<label>`, checks it. A mouse click on the `<label>` also focuses the radio without a focus ring, just like a click on the radio itself, while a label click from the keyboard, a screen reader or a script keeps the ring. The `value` value holds the checked radio's value (its `data-value`, its `key`, or its position). Without it, nothing is checked. A radio and its indicator get `data-checked` or `data-unchecked`, and the indicator shows only while checked, with the usual [animation](#animations) attributes.

| Value | Default | Description |
|---|---|---|
| `value` | none | The checked radio's value |
| `disabled` | `false` | Disables all the radios |
| `read-only` | `false` | The arrow keys move the focus, but nothing gets checked |
| `required` | `false` | Adds `aria-required` to the group and `required` to the inputs |

The group, radios and indicators get `data-disabled`, `data-readonly` and `data-required` to match.

### Radio Group Keyboard

The radios share one tab stop: the checked radio, or the first enabled one. ArrowDown and ArrowRight check the next radio, and ArrowUp and ArrowLeft the previous one, wrapping around and skipping disabled radios (`disabled` or `aria-disabled="true"`). Space checks the focused radio.

### Radio Group Accessibility

The group gets `role="radiogroup"`, and each radio gets `role="radio"` and `aria-checked`. The `<label>` around a radio names it.

### Radio Group Form Field

The `input` target submits the selected value. A hidden input stores it directly. A native radio becomes checked when its `value` matches.

A selection fires `input` and `change` on the field so `phem:bind` and `phem:live` can respond. The controller also emits `phem-radio-group:change` with the selected `value`.

An unbound input keeps its selection across server updates. With `phem:bind`, Phem compares each choice with the latest server value, even if you return to your original choice. If the server rejects a change, the control returns to the server value.

The browser doesn't validate an `<input type="hidden">`. For a required group, use an input the browser validates but the user doesn't see, like `<input hidden>`:

```html
<div data-controller="phem-radio-group" data-phem-radio-group-required-value="true" aria-label="Apple">
    ...
    <input name="apple" hidden data-phem-radio-group-target="input" />
</div>
```

`phem-form` and `phem-field` then focus the radio of the tab stop when the group is invalid.

## Give an Element the Keyboard of a Button

Use a `<button>` when you can. When a button must be another element (a `<div>` or a `<span>`, like a Base UI button with `nativeButton={false}`), `phem-button` gives it a button's keyboard:

```html
<div data-controller="phem-button" onClick={{ save }}>Save</div>
```

Enter clicks the element on key down, and Space on key up, so the handler runs as for a pointer click. The element gets `role="button"` and `tabindex="0"` unless you set them.

A button with `aria-disabled="true"` stays focusable, so keyboard users can find it, but neither keys nor clicks run its handler:

```html
<div data-controller="phem-button" aria-disabled={{ saving ? 'true' : null }} onClick={{ save }}>Save</div>
```

This also works on a native `<button>` that must stay focusable while disabled (`aria-disabled="true"` instead of `disabled`).

## Show an Avatar With a Fallback

`phem-avatar` shows a user's image once it loads, and a fallback like their initials until then:

```html
<span data-controller="phem-avatar" data-phem-avatar-delay-value="600">
    <img data-phem-avatar-target="image" src={{ user.avatarUrl }} alt={{ user.name }} />
    <span data-phem-avatar-target="fallback">{{ user.initials }}</span>
</span>
```

The image stays hidden until it loads, and a cached image shows at once. The fallback waits for the `delay` value (in ms, `0` by default), so a fast image doesn't flash it. A new `src` or `srcset` from the server loads the image again.

A fallback can have its own delay with `data-phem-avatar-delay="600"`. Render it with `hidden` so it doesn't show before the controller connects:

```html
<span data-controller="phem-avatar">
    <img data-phem-avatar-target="image" src={{ user.avatarUrl }} alt={{ user.name }} />
    <span data-phem-avatar-target="fallback" data-phem-avatar-delay="600" hidden>{{ user.initials }}</span>
</span>
```

The image gets `data-loading` while it loads, `data-error` if it fails, and `data-open` (with the [animation](#animations) attributes) once loaded. Each status change (`idle`, `loading`, `loaded` or `error`) dispatches `phem-avatar:status` with the `status`:

```html
<span data-controller="phem-avatar" data-action="phem-avatar:status->stats#avatar">...</span>
```

> [!WARNING]
> Don't give the image `loading="lazy"`. It loads while hidden, and the browser never loads a lazy image it doesn't show.

## Validate a Field in the Browser

Use `phem-field` to connect a control to its label, description and errors. The browser checks rules such as `required`, `type="email"`, `pattern` and `minlength`. Add `phem-form` to validate all fields before submitting.

```html
<form onSubmit={{ save }} data-controller="phem-form">
    <div data-controller="phem-field">
        <label data-phem-field-target="label">Name</label>
        <input id="name" name="name" required data-phem-field-target="control" />
        <p data-phem-field-target="description">Visible on your profile</p>
        <p data-phem-field-target="error" data-match="valueMissing" hidden>Enter your name.</p>
    </div>
    <button type="submit">Save</button>
</form>
```

Submitting with an empty name shows **Enter your name.**, focuses the input, and stops the submit before the `onSubmit` handler runs. Once the user fixes the value, the error goes away.

A field's parts are:

| Part | Element |
|---|---|
| `label` | A `<label>`, or another element that names the control |
| `control` | An `<input>`, `<select>`, `<textarea>` or custom control. A field can have several, like the slots of a [one-time code](#enter-a-one-time-code) |
| `description` | Text that describes the control. Zero or more |
| `error` | An error message. Zero or more |

The controller links the label and the descriptions and errors to the control, and sets `aria-invalid`. Don't set `aria-invalid` yourself.

### Choose When to Validate

| Value | Default | Description |
|---|---|---|
| `data-phem-field-validation-mode-value` | the form's mode, else `onSubmit` | `onSubmit`: validate on submit, then on each change. `onBlur`: validate when the control loses focus after a change. `onChange`: validate on each change |
| `data-phem-field-validation-debounce-time-value` | `0` | Wait (ms) after the last change before validating, in `onChange` mode |
| `data-phem-field-disabled-value` | `false` | Disables the controls |
| `data-phem-form-validation-mode-value` | `onSubmit` | On the form: the mode of the fields that don't set their own |

In every mode, an invalid field revalidates on each change, and Enter in an input validates. In `onBlur` mode, tabbing through an empty field without changing it shows no error.

### Show the Errors

An `error` part with `data-match` shows for one `ValidityState` key: `valueMissing`, `typeMismatch`, `patternMismatch`, `tooShort`, `tooLong`, `rangeUnderflow`, `rangeOverflow`, `stepMismatch`, `badInput` or `customError`. `data-match="valid"` shows when the field is valid, and `data-match="true"` always shows. Without `data-match`, the part shows for any error, and an empty part gets the browser's message:

```html
<div data-controller="phem-field" data-phem-field-validation-mode-value="onBlur">
    <label data-phem-field-target="label">Email</label>
    <input name="email" type="email" data-phem-field-target="control" />
    <p data-phem-field-target="error" hidden></p>
</div>
```

Render errors with `hidden` so they don't flash before the controller starts. They show and hide with the [animation](#animations) attributes. Screen readers announce an error that appears on blur, change or Enter. After a submit, they read it from the focused control instead.

### Submit the Form

The controller sets `novalidate` on the form so each field can display its own error. When you submit, `phem-form` checks every field. If validation fails, it stops the submission, focuses and selects the first invalid control, and dispatches `phem-form:invalid` with the invalid fields in `detail.fields`.

Controls outside a field use the browser's error message. A submit button with `formnovalidate` skips validation.

### Keep the Server Errors

A control the server renders with `aria-invalid="true"` has a server error: a `phem:bind` field with an error (see [Show the error of a bound field](forms.md#show-the-error-of-a-bound-field)), or a Symfony form with `form_row()`. The field stays invalid until the user changes the value, and the form won't resubmit the same value. After the `onSubmit` handler renders, the first control with a server error gets the focus:

```html
<div data-controller="phem-field">
    <label data-phem-field-target="label">Name</label>
    <input name="name" phem:bind={{ name }} data-phem-field-target="control" />
    <p phem:error={{ name }} data-phem-field-target="error" />
</div>
```

The `error` part the server points to (through `aria-describedby`, like the `phem:error` element) shows the server's message while the error stands. Once the user edits the value, the browser's errors take over. In a field with a server error part, an `error` part without `data-match` stays hidden, so a message doesn't show twice.

### Data Attributes and ARIA

All the parts (the field, labels, controls, descriptions and errors) get these attributes:

| Attribute | When |
|---|---|
| `data-valid` | The last validation found no error |
| `data-invalid` | The last validation found an error, or the control has a server error |
| `data-dirty` | The value differs from the server render |
| `data-touched` | The control has lost the focus once |
| `data-filled` | The control has a value |
| `data-focused` | The control has the focus |
| `data-disabled` | The field is disabled (the `disabled` value, disabled controls, or a disabled `<fieldset>`) |

Before the first validation, a field has neither `data-valid` nor `data-invalid`. The control gets `aria-invalid="true"` or `"false"`, and clicking any label focuses it.

### Validate a Switch, a Checkbox or a Radio Group

A [switch or checkbox](#toggle-a-button-a-switch-or-a-checkbox) and a [radio group](#choose-one-option-in-a-radio-group) keep their value in an input the user doesn't see. `phem-form` focuses the visible control when that input is invalid. To show an error, make the input the `control` part of a `phem-field`: the visible control gets `aria-invalid` and `aria-describedby`:

```html
<form onSubmit={{ save }} data-controller="phem-form">
    <div data-controller="phem-field">
        <label>
            <span role="switch" data-controller="phem-toggle" data-phem-toggle-required-value="true">
                <input type="checkbox" name="terms" hidden data-phem-toggle-target="input" data-phem-field-target="control" />
            </span>
            I accept the terms
        </label>
        <p data-phem-field-target="error" data-match="valueMissing" hidden>Accept the terms.</p>
    </div>
    <button type="submit">Save</button>
</form>
```

A switch on a native `<button>`, or one with an `unchecked-value`, keeps its value in an `<input type="hidden">`, which the browser doesn't validate. `phem-toggle` reports its validity to `phem-form` and `phem-field` instead, so a required unchecked switch still stops the submit.

> [!WARNING]
> Without `phem-form`, the browser doesn't check that hidden input, and the form submits.

```html
<form onSubmit={{ save }} data-controller="phem-form">
    <button type="button" role="switch" data-controller="phem-toggle" data-phem-toggle-required-value="true"
            data-phem-toggle-name-value="newsletter" data-phem-toggle-unchecked-value-value="no" aria-label="Newsletter">
        <input type="hidden" data-phem-toggle-target="input" />
    </button>
    <button type="submit">Save</button>
</form>
```

### Group the Fields

A fieldset needs no controller. Use a `<fieldset>` with a `<legend>`. A `disabled` fieldset disables its controls, and the fields inside get `data-disabled`:

```html
<fieldset disabled>
    <legend>Address</legend>
    <div data-controller="phem-field">...</div>
</fieldset>
```

Style the legend of a disabled fieldset with `fieldset:disabled > legend`.

## Ask One Question at a Time

`phem-questionnaire` splits a form into questions and shows one at a time, for a survey or a setup in steps. All the questions stay in the page, so moving between them sends no request, and the form submits all the answers at once:

```html
<form onSubmit={{ save }} data-controller="phem-questionnaire">
    <p role="progressbar" aria-label="Progress" data-phem-questionnaire-target="progress">
        Question <span data-phem-questionnaire-target="current"></span> of <span data-phem-questionnaire-target="count"></span>
    </p>

    <fieldset name="plan" data-phem-questionnaire-target="item" data-phem-questionnaire-required>
        <legend>Which plan do you want?</legend>
        <label><input type="radio" name="plan" value="plus" data-phem-questionnaire-target="choice" /> Plus</label>
        <label><input type="radio" name="plan" value="pro" data-phem-questionnaire-target="choice" /> Pro</label>
        <input name="plan" aria-label="Another plan" data-phem-questionnaire-target="input" />
        <p role="alert" data-phem-questionnaire-target="error" hidden>Choose a plan.</p>
    </fieldset>

    <fieldset name="notes" data-phem-questionnaire-target="item">
        <legend>Do we need to know something else?</legend>
        <textarea name="notes" aria-label="Notes"></textarea>
    </fieldset>

    <button type="button" data-phem-questionnaire-target="previous">Previous</button>
    <button type="button" data-phem-questionnaire-target="skip">Skip</button>
    <button type="button" data-phem-questionnaire-target="next">Next</button>
    <button type="submit" data-phem-questionnaire-target="submit">Send</button>
</form>
```

Each `item` is a `<fieldset>` with its own `name`. The controller shows only the buttons that apply: **Previous** from the second question on, **Skip** on an optional question, and **Next** or the submit button. Going to another question gives it the focus, so a screen reader reads its title.

Set `data-phem-questionnaire-item-value="notes"` to open a question by its name. Rendering a new value from a handler opens that question. The answers without `phem:bind` belong to the user, so an event doesn't reset them.

A `disabled` question doesn't show, count or send anything. Use it with [`phem-depends`](#show-a-section-from-the-value-of-a-field) for a question that depends on another answer.

### Accept Another Answer

A `choice` part is a native radio or checkbox, and an `input` part is a text field for an answer that isn't in the list. In a question with radios, there's only one answer: typing a text unchecks the radio, and choosing a radio empties the text. With checkboxes, the form sends both. An empty `input` sends nothing.

Any other form control works as an answer too, like the `<textarea>` above.

### Check the Answers

A question with `data-phem-questionnaire-required` needs an answer before the user can go on. The controls also check their own constraints, such as `type="email"`. If the answer isn't valid, the `error` parts of the question show, and the control gets the focus. An `error` part without text shows the browser's message, in the user's language.

An optional question never stops the user. **Skip** also empties its answer, and submits the form on the last question.

The submit checks all the questions, opens the first one that isn't valid, and dispatches `phem-questionnaire:invalid` with its name in `detail.item`.

### Show the Server Errors of a Question

Add `data-phem-questionnaire-invalid` to a question whose answer the server refused. A `phem:bind` control with an error doesn't need it. After the submit, the first question with a server error opens:

```html
<fieldset name="day" data-phem-questionnaire-target="item">
    <legend>Which day?</legend>
    <input type="date" phem:bind={{ day }} aria-label="Day" />
    <p phem:error={{ day }} data-phem-questionnaire-target="error" />
</fieldset>
```

The message goes away when the user changes the answer. It doesn't keep them from moving to another question.

### Questionnaire Keyboard

| Key | What it does |
|---|---|
| Enter | In a choice or a text field, goes to the next question, or submits the form on the last one |
| Ctrl+Enter, Cmd+Enter | Does the same from any element, for example a `<textarea>` |
| Arrow Up, Arrow Down | Go through the choices and the empty `input` |
| Arrow Left, Arrow Right | Go to the previous or the next question. On a radio or in a field, they keep their usual job |

To choose an answer with a key, set `data-phem-questionnaire-shortcuts-value` to `letters` (A to Z) or `numbers` (1 to 9). Put a `shortcut` part in the label of each choice to show its key:

```html
<label>
    <input type="radio" name="plan" value="plus" data-phem-questionnaire-target="choice" /> Plus
    <kbd data-phem-questionnaire-target="shortcut" aria-hidden="true"></kbd>
</label>
```

### Style the Questions

Each question and each button gets `data-status`: `unanswered`, `answered` or `skipped`. The question that shows has `data-active`, and `data-invalid` while it has an error. The `progress` part gets `--questionnaire-current` and `--questionnaire-count`, so you can draw a bar in CSS.

When another question opens, the controller dispatches `phem-questionnaire:change` with `item`, `current`, `count` and `source` (see [The source of a change](#the-source-of-a-change)). The `next`, `previous` and `skip` actions work from any element of the form.

A `<legend>` names its question only as the first child of the `<fieldset>`. For a title in another place, mark it as the `title` part. A `description` part is read with the title.

All the questions show until the controller connects. The [Questionnaire component](https://phem.dev/ui/questionnaire/) builds this markup for you, and its theme shows only the first question from the start.

## Edit a Number With Steps

`phem-number-field` is a text input for a number, with increment and decrement buttons, arrow keys, an optional mouse wheel, a scrub area and the locale's number format:

```html
<div data-controller="phem-number-field" data-phem-number-field-value-value="10"
     data-phem-number-field-min-value="0" data-phem-number-field-max-value="5000"
     data-phem-number-field-locale-value="de-DE">
    <span data-phem-number-field-target="scrubArea">
        <label for="amount">Amount</label>
        <span data-phem-number-field-target="scrubAreaCursor" hidden>↔</span>
    </span>
    <div data-phem-number-field-target="group">
        <button data-phem-number-field-target="decrement">−</button>
        <input id="amount" data-phem-number-field-target="input">
        <button data-phem-number-field-target="increment">+</button>
    </div>
    <input type="hidden" name="amount" data-phem-number-field-target="hiddenInput">
</div>
```

The `value` value holds the raw number (like `1234.5`), or an empty string for no value. The `input` part shows it in the locale's format, and the `hiddenInput` part holds the raw value for the form. Without a `hiddenInput`, put the `name` on the `input`, and the form gets the formatted text.

The user types in the locale's format, so `1.234,5` means `1234.5` in `de-DE`. The input rejects characters that can't be part of a number, and accepts a minus sign only when the value can be negative. Digits of other scripts, like `٤٢`, read as `42`. On blur, the input shows the formatted value, and a value outside the limits snaps to the nearest one. Enter commits the value without reformatting.

Pressing and holding a button repeats the step. The buttons get `disabled` at their limit, and the focus stays in the input. Dragging in the `scrubArea` changes the value too, and the `scrubAreaCursor` part follows the pointer while it's locked. Clicking the label still focuses the input.

| Value | Default | Description |
| --- | --- | --- |
| `value` | empty | The raw number, or empty for no value |
| `min`, `max` | none | The limits. Steps always stay inside them |
| `step` | `1` | The step of the arrow keys, buttons, wheel and scrub area |
| `small-step` | `0.1` | The step with Alt |
| `large-step` | `10` | The step with Shift |
| `allow-out-of-range` | `false` | A typed value outside the limits stays on blur |
| `snap-on-step` | `false` | Steps snap to a multiple of the step, from `min` (or 0) |
| `allow-wheel-scrub` | `false` | The mouse wheel changes the value while the input has focus |
| `format` | none | `Intl.NumberFormat` options as JSON: `{"style":"currency","currency":"EUR"}` |
| `locale` | the browser's | The locale of the format and the typed text. A Symfony locale like `pt_BR` works |
| `disabled`, `read-only`, `required` | `false` | The state of the inputs |
| `pixel-sensitivity` | `2` | How many pixels the scrub area needs per step |
| `direction` | `horizontal` | The scrub direction: `horizontal` or `vertical` |
| `teleport-distance` | none | Keeps the scrub cursor near the scrub area: it wraps at the area's edges plus half this distance (px) on each side |

### Number Field Keyboard

ArrowUp and ArrowDown add or remove one step (the small step with Alt, the large one with Shift). Home and End jump to `min` and `max`. The first step from an empty value goes to 0, kept inside the limits.

### Number Field Accessibility

The `group` part gets `role="group"`. The input gets `inputmode`, `aria-roledescription="Number field"`, `autocomplete="off"` and `spellcheck="false"` unless you set them. The buttons get `type="button"`, `tabindex="-1"` and an `aria-label` ("Increase" or "Decrease"). All the parts get `data-disabled`, `data-readonly`, `data-required`, and `data-scrubbing` while the user scrubs.

### Number Field Events

Each value change dispatches `phem-number-field:change` (with `value` and `reason`) and fires `input` on the inputs. The end of a change (a blur, a key, releasing a button or the scrub area, a wheel step) dispatches `phem-number-field:commit` and fires `change`. The `reason` is `input-change`, `input-clear`, `input-blur`, `keyboard`, `increment-press`, `decrement-press`, `wheel` or `scrub`.

## Enter a One-Time Code

`phem-otp-field` shows a code with one input per character (a slot), or [one input for the whole code](#one-input-for-the-whole-code):

```html
<label id="otp-label" for="otp-1">Verification code</label>
<div data-controller="phem-otp-field" data-phem-otp-field-auto-submit-value="true">
    <input id="otp-1" data-phem-otp-field-target="input" />
    <input data-phem-otp-field-target="input" />
    <input data-phem-otp-field-target="input" />
    <span data-phem-otp-field-target="separator">-</span>
    <input data-phem-otp-field-target="input" />
    <input data-phem-otp-field-target="input" />
    <input data-phem-otp-field-target="input" />
    <input type="hidden" name="code" data-phem-otp-field-target="hiddenInput" />
</div>
```

Typing a character fills the slot and moves to the next one. A paste, or the browser's autofill from a text message, fills the slots from the focused one. Characters the validation type refuses don't go in, and clicking past the first empty slot focuses that empty slot. The `hiddenInput` part holds the full value for forms and Phem events, and fires `input` and `change` when it changes.

| Value | Default | Description |
|---|---|---|
| `data-phem-otp-field-value-value` | `""` | The state: the slots' characters |
| `data-phem-otp-field-length-value` | the number of `input` parts | The number of slots |
| `data-phem-otp-field-validation-type-value` | `numeric` | `numeric` (digits), `alpha` (A to Z), `alphanumeric`, or `none` (anything but spaces) |
| `data-phem-otp-field-normalize-value` | | `uppercase` or `lowercase`, for a recovery code in capitals, for example |
| `data-phem-otp-field-input-mode-value` | `numeric` for `numeric`, else `text` | The slots' `inputmode` (the phone keyboard) |
| `data-phem-otp-field-mask-value` | `false` | Makes the slots `type="password"` |
| `data-phem-otp-field-auto-submit-value` | `false` | Submits the form when every slot is filled |
| `data-phem-otp-field-autocomplete-value` | `one-time-code` | The first slot's `autocomplete` |
| `data-phem-otp-field-disabled-value` | `false` | Disables the slots and the hidden input |
| `data-phem-otp-field-read-only-value` | `false` | The user can't change the value |
| `data-phem-otp-field-required-value` | `false` | Makes the slots `required` |

The root and the slots get `data-disabled`, `data-readonly`, `data-required`, `data-complete` (every slot is filled), `data-focused`, and `data-filled` (the root when it has a value, a slot when it holds a character).

### One-Time Code Keyboard

| Key | Action |
|---|---|
| Backspace | Removes the character and focuses the previous slot |
| Ctrl+Backspace (Command on a Mac) | Removes everything and focuses the first slot |
| Delete | Removes the slot's character |
| ArrowLeft, ArrowRight | Moves to the previous or next slot |
| Home, ArrowUp / End, ArrowDown | Moves to the first slot / the first empty slot |

The slots share one tab stop, so Tab leaves the field from any slot.

### One-Time Code Accessibility

The root gets `role="group"`, labelled by the first slot's label unless it has an `aria-label`. The other slots get labels like `aria-label="Character 2 of 6"`, and the separator gets `role="separator"`.

### One-Time Code Events

| Event | Detail |
|---|---|
| `phem-otp-field:change` | `value`, and `reason`: `input-change`, `input-clear`, `input-paste` or `keyboard` |
| `phem-otp-field:complete` | `value`, when typing or a paste fills every slot |
| `phem-otp-field:invalid` | `value`: text with a character the validation type refuses |

To validate the code and show errors, make the slots the `control` target of a surrounding [`phem-field`](#validate-a-field-in-the-browser), and set `data-phem-otp-field-required-value="true"`.

### One Input for the Whole Code

Some browsers don't autofill a code into separate inputs, and screen readers read each slot as its own field. For the best autofill and accessibility, use a single `codeInput` part instead. The `slot` parts are optional and only display the characters, so a boxed design keeps working:

```html
<label for="otp">Verification code</label>
<div data-controller="phem-otp-field" data-phem-otp-field-auto-submit-value="true">
    <input id="otp" name="code" data-phem-otp-field-target="codeInput" />
    <span data-phem-otp-field-target="slot"></span>
    <span data-phem-otp-field-target="slot"></span>
    <span data-phem-otp-field-target="slot"></span>
    <span data-phem-otp-field-target="separator">-</span>
    <span data-phem-otp-field-target="slot"></span>
    <span data-phem-otp-field-target="slot"></span>
    <span data-phem-otp-field-target="slot"></span>
</div>
```

The values, events and auto submit work the same. The input can carry the `name` itself. The differences:

- `length` defaults to the number of `slot` parts, or 6 without any.
- The input keeps its normal text editing keys, and gets a `pattern` for the full code (`[0-9]{6}` for `numeric`).
- A paste drops spaces, and dashes when the validation type refuses them, so `123-456` gives `123456`.
- The root gets no `role="group"`: the input uses the field's label.
- Each `slot` shows one character (`•` with `mask`), gets `aria-hidden="true"` and `data-filled`, and gets `data-active` where the caret is.

Put the input over the slots with CSS (`position: absolute`, a transparent text color and `caret-color: transparent`), so presses reach the input while the slots show the characters. Or show only the input, with a monospace font and `letter-spacing`. To validate with a [`phem-field`](#validate-a-field-in-the-browser), give the `control` target to the input.

## Select a Value on a Slider

`phem-slider` moves one thumb, or several for a range, along a track, with the pointer and the keys. Each thumb holds a native `<input type="range">`, which provides the ARIA and the form value:

```html
<div data-controller="phem-slider" data-phem-slider-value-value="[20, 60]"
     data-phem-slider-min-steps-between-values-value="10">
    <div id="price-label" data-phem-slider-target="label">Price</div>
    <output data-phem-slider-target="value"></output>
    <div data-phem-slider-target="control">
        <div data-phem-slider-target="track">
            <div data-phem-slider-target="indicator"></div>
            <div data-phem-slider-target="thumb">
                <input type="range" name="min" aria-label="Minimum price" class="sr-only">
            </div>
            <div data-phem-slider-target="thumb">
                <input type="range" name="max" aria-label="Maximum price" class="sr-only">
            </div>
        </div>
    </div>
</div>
```

The `value` value holds one number (`25`) for one thumb, or a JSON list (`[20, 60]`) for several. Hide the range inputs visually (with `sr-only`, for example): the controller moves the thumbs.

Pressing the `control` moves the nearest thumb there and starts a drag. Thumbs stay at least `min-steps-between-values` steps apart and don't cross. The controller positions the thumbs and the `indicator` with inline styles, and the `value` part shows the formatted values separated by " – ".

| Value | Default | Description |
| --- | --- | --- |
| `value` | `min` | A number, or a JSON list of numbers |
| `min`, `max` | `0`, `100` | The limits |
| `step` | `1` | The step between values, from `min` |
| `large-step` | `10` | The step with Shift, PageUp and PageDown |
| `min-steps-between-values` | `0` | The minimum steps between two thumbs |
| `thumb-collision-behavior` | `push` | When a dragged thumb meets another: `push` it, `swap` places, or stop (`none`) |
| `orientation` | `horizontal` | `horizontal` or `vertical` |
| `thumb-alignment` | `center` | `center`: the thumb's center reaches the control's edge. `edge`: the thumb stays inside |
| `disabled` | `false` | Ignores the user |
| `format` | none | `Intl.NumberFormat` options as JSON, for the `value` part and `aria-valuetext` |
| `locale` | the browser's | The locale of the format. A Symfony locale like `pt_BR` works |

### Bind a Slider to State

Add a hidden field with `phem:bind` as a `hiddenInput` part, and the slider writes its value there. Use an `<input type="hidden">` for one thumb, or a `<select multiple>` for a range:

```php
#[State] public int $volume = 50;
#[State] public array $price = [20, 60];
```

```php
<div data-controller="phem-slider" data-phem-slider-value-value={{ volume }}>
    <!-- the parts, as above -->
    <input type="hidden" phem:bind={{ volume }} data-phem-slider-target="hiddenInput">
</div>

<div data-controller="phem-slider" data-phem-slider-value-value={{ price|json_encode }}>
    <!-- the parts, as above -->
    <select multiple hidden phem:bind={{ price }} data-phem-slider-target="hiddenInput">
        {% for value in price %}<option value={{ value }}></option>{% endfor %}
    </select>
</div>
```

The field fires `input` as you drag and `change` when you release the thumb. The next event sends a number for one thumb or a list of strings like `['20', '75']` for a range.

Until you move a thumb, the field keeps the server's value. Even `null` or an out-of-range value leaves the field clean. If the server rejects an edit, the thumbs return to the server's value.

Bind a range to `<select multiple>`. An `<input>` keeps only the first value and triggers a console warning. The [Base UI slider](ui.md) creates the field for you with `<Slider phem:bind={{ volume }}>`.

### Slider Keyboard

On a thumb, ArrowRight and ArrowUp add a step, ArrowLeft and ArrowDown remove one (Shift for the large step), PageUp and PageDown use the large step, and Home and End go to the thumb's lowest and highest values. The arrows swap in a right-to-left page.

### Slider Accessibility

The root gets `role="group"`, and the root and unlabelled inputs are labelled by the `label` part. With two thumbs, the inputs get `aria-valuetext` like "20 start range" and "60 end range". All the parts get `data-orientation`, `data-disabled`, and `data-dragging` during a drag, and the thumbs get `data-index`.

### Slider Events

Each change dispatches `phem-slider:change` (with `value`, `values`, `index` and `reason`) and fires `input`. The end of a change (a pointer release or a key) dispatches `phem-slider:commit` and fires `change`. The `value` is a number for one thumb, or the list. The `reason` is `track-press`, `drag`, `keyboard` or `input-change`.

## Show Custom Scrollbars

`phem-scroll-area` puts custom scrollbars over a native scroll container:

```html
<div data-controller="phem-scroll-area" class="h-32 w-96">
    <div data-phem-scroll-area-target="viewport" class="h-full">
        <div data-phem-scroll-area-target="content">...</div>
    </div>
    <div data-phem-scroll-area-target="scrollbar" data-orientation="vertical" class="flex w-2">
        <div data-phem-scroll-area-target="thumb" class="w-full bg-neutral-900"></div>
    </div>
    <div data-phem-scroll-area-target="scrollbar" data-orientation="horizontal" class="flex h-2">
        <div data-phem-scroll-area-target="thumb" class="h-full bg-neutral-900"></div>
    </div>
    <div data-phem-scroll-area-target="corner"></div>
</div>
```

The `viewport` scrolls natively, so the wheel, touch and keyboard work as usual, but its native scrollbar is hidden. Each `scrollbar` has a `data-orientation` (`vertical` by default) and a `thumb` that the user can drag; clicking the track jumps there. A scrollbar hides when its axis doesn't overflow, unless it has `data-keep-mounted`. The `corner` fills the square between the two scrollbars. The controller sets the layout styles of the parts.

The viewport gets `tabindex="0"` when it overflows, so keyboard users can reach it.

The root, viewport, content and scrollbars get these attributes:

| Attribute | Description |
| :-- | :-- |
| `data-has-overflow-x`, `data-has-overflow-y` | The content is wider or taller than the viewport |
| `data-overflow-x-start`, `data-overflow-x-end` | The content continues past the start or end edge |
| `data-overflow-y-start`, `data-overflow-y-end` | The content continues past the top or bottom edge |
| `data-scrolling` | The user is scrolling (on a scrollbar and its thumb, only on their axis) |
| `data-hovering` | On the scrollbars only: the pointer is over the scroll area |

The `overflow-edge-threshold` value sets how far (px) from an edge its `data-overflow-*` attribute appears: a number, or a JSON object with `xStart`, `xEnd`, `yStart` and `yEnd`, like `data-phem-scroll-area-overflow-edge-threshold-value='{"yEnd": 20}'`.

| Variable | Part | Description |
| :-- | :-- | :-- |
| `--scroll-area-corner-width`, `--scroll-area-corner-height` | root | The corner's size, or `0px` when one axis doesn't overflow |
| `--scroll-area-overflow-x-start`, `--scroll-area-overflow-x-end`, `--scroll-area-overflow-y-start`, `--scroll-area-overflow-y-end` | viewport | The distance to each edge, in px, for a fade at the edges |
| `--scroll-area-thumb-height`, `--scroll-area-thumb-width` | scrollbar | The size of the thumb |

To show the scrollbars only while hovering or scrolling:

```css
[data-phem-scroll-area-target="scrollbar"] {
    opacity: 0;
    transition: opacity 150ms;
}

[data-phem-scroll-area-target="scrollbar"]:is([data-hovering], [data-scrolling]) {
    opacity: 1;
}
```

## Scroll a Conversation

`phem-message-scroller` scrolls a list of messages the way people expect from a chat. While you're at the end, new messages stay in view. Once you scroll up to read, nothing moves you.

```html
<div data-controller="phem-message-scroller">
    <div data-phem-message-scroller-target="viewport" class="viewport" tabindex="0" role="region" aria-label="Messages">
        <div data-phem-message-scroller-target="content" class="content" role="log">
            <div data-phem-message-scroller-target="item" id="message-1">...</div>
            <div data-phem-message-scroller-target="item" id="message-2">...</div>
        </div>
    </div>
    <button type="button" data-phem-message-scroller-target="end" inert>Scroll to the end</button>
</div>
```

```css
.viewport { display: flex; flex-direction: column-reverse; height: 400px; overflow-y: auto; }
.content { flex-shrink: 0; min-height: 100%; }
[data-phem-message-scroller-target="end"]:not([data-visible]) { visibility: hidden; }
```

With `column-reverse`, the browser opens the list at the end before the controller loads, so the page doesn't jump. The controller switches it to `column` when it connects. The messages keep their normal order in the HTML.

It handles every way a list can change: an event, a [streamed answer](events.md#stream-a-handlers-output), a [feed](feeds.md), a push, or an image that loads. Don't add `phem:keep-scroll` to the same element.

Give each item an `id` or a [`key`](syntax.md), so the controller recognizes a message after a render. In a feed, wrap the item in the `<li>`, which already has an `id`.

### Follow New Messages

The list follows its end until the user scrolls up or selects text in it. Scrolling back to the end, or clicking the `end` part, starts it again. If a single new message is taller than the viewport, the list shows its start, so the user can read it from the top.

Anywhere else, the message in view stays in place. When older messages load above it, the user keeps reading the same one.

Set `data-phem-message-scroller-auto-scroll-value="false"` to never follow. The button then tells the user that there's more below.

### Start a Turn at the Top

In a chat with an assistant, add `data-phem-message-scroller-anchor` to each question:

```html
<div data-phem-message-scroller-target="item" data-phem-message-scroller-anchor id="message-7">How do I...</div>
```

A new question moves to the top of the list, and the answer fills the free space below it. When the answer reaches the bottom, the list follows it. Use `scroll-margin-top` on the item to keep the end of the previous message visible above the question.

If the user is reading an older message, only their own event moves them to the new question. One that comes from a push or a poll doesn't.

### Choose the First Position

| `default-scroll-position` value | The list opens |
|---|---|
| `end` (default) | At the last message |
| `start` | At the first message |
| `last-anchor` | At the last question, when its answer is too long to fit |

If the URL has the hash of a message, as in `/chat/42#message-7`, the list opens there instead. Links to a message work too, and you can mark the current one with [`phem-scrollspy`](#mark-the-section-in-view).

### Show the Scroll Buttons

The `end` part scrolls to the end, and an optional `start` part to the start. Each one has `data-visible` while there are messages out of view on its side, and is `inert` otherwise. The root and the viewport get `data-overflow-y-start` and `data-overflow-y-end` in the same cases.

When one of them changes, the controller dispatches `phem-message-scroller:change` with `atStart` and `atEnd`. You can use it, for example, to mark the messages as read. A script can call `scrollToStart()` and `scrollToEnd()` on the controller.

The [Message Scroller component](https://phem.dev/ui/message-scroller/) builds this markup for you.

## Scroll Through Slides in a Carousel

`phem-carousel` turns a native scroll container into a carousel. The browser does the scrolling and the snapping, so touch, the trackpad and their momentum work as usual, and the slides scroll even before the controller loads. The controller adds the buttons, the arrow keys, a mouse drag, an autoplay and the selected slide:

```html
<div data-controller="phem-carousel" role="region" aria-roledescription="carousel" aria-label="Photos">
    <div data-phem-carousel-target="viewport" class="viewport">
        <div class="track">
            <div data-phem-carousel-target="item" role="group" aria-roledescription="slide">...</div>
            <div data-phem-carousel-target="item" role="group" aria-roledescription="slide">...</div>
            <div data-phem-carousel-target="item" role="group" aria-roledescription="slide">...</div>
        </div>
    </div>
    <button type="button" data-phem-carousel-target="previous" aria-label="Previous photo">‹</button>
    <button type="button" data-phem-carousel-target="next" aria-label="Next photo">›</button>
    <p>Photo <span data-phem-carousel-target="current">1</span> of <span data-phem-carousel-target="count">3</span></p>
</div>
```

The `viewport` is the element that scrolls, and each `item` is a slide. The scroll and the snap come from your CSS:

```css
.viewport {
    overflow-x: auto;
    scroll-snap-type: x mandatory;
    scroll-behavior: smooth;
    scrollbar-width: none;
}

.viewport[data-dragging] {
    scroll-snap-type: none;
    scroll-behavior: auto;
    user-select: none;
}

.track {
    display: flex;
}

.track > * {
    flex: 0 0 100%;
    scroll-snap-align: center;
}

@media (prefers-reduced-motion: reduce) {
    .viewport {
        scroll-behavior: auto;
    }
}
```

A click on the `previous` or `next` part scrolls one stop back or forward. The viewport's `scroll-behavior` decides whether that scroll is animated. The `current` part shows the number of the selected stop (from 1) and the `count` part the number of stops, so render them on the server with the right text.

A stop is a scroll position where a slide rests. When several slides fit in the viewport, the last ones share a stop: five slides that are each a third of the viewport have three stops. The controller computes the stops the way the browser does, from the boxes of the items, their `scroll-margin` and the `align` value.

Dragging with the mouse scrolls the slides too. A press and a move of 5px start the drag: the viewport gets `data-dragging` and follows the pointer, which is why the CSS above turns the snap and the smooth scroll off for it. The release scrolls to the nearest stop, or to the next one in the direction of a fast move, and `data-dragging` goes when that scroll ends. A press on a field, a button, a link or an element with `data-phem-swipe-ignore` doesn't start a drag. Touch and pen scroll natively.

| Value | Default | Description |
| --- | --- | --- |
| `index` | `0` | The selected stop, from 0. The controller keeps it up to date |
| `orientation` | `horizontal` | `horizontal` or `vertical`: the axis of the scroll and of the arrow keys |
| `align` | `center` | Where a slide rests in the viewport: `start`, `center` or `end`. Use the same `scroll-snap-align` on the items |
| `loop` | `false` | "Next" on the last stop goes to the first, and "previous" on the first goes to the last |
| `autoplay` | `0` | The time between two slides, in milliseconds. `0` turns it off |

Set `data-phem-carousel-index-value` from the server to choose the slide. A render with a new value scrolls there. A render with the same value keeps the slide the user is on, like the `open` value of a dialog.

For a vertical carousel, set the `orientation` value, give the viewport a height, and swap the axis in the CSS (`overflow-y`, `scroll-snap-type: y mandatory`, `flex-direction: column`). For a right-to-left carousel, set `dir="rtl"`: there's no direction option.

If you've used Embla, three things differ. `loop` wraps around instead of looping endlessly: "next" on the last slide scrolls back through the slides to the first one, because an endless loop needs clones of the slides and the morph can't keep them. A vertical carousel scrolls with the wheel, like any scroll container. And there's no plugin system: `autoplay` is a value.

The `Carousel` [Base UI component](ui.md) renders this markup and its CSS for you.

### Carousel Keyboard

ArrowLeft and ArrowRight go to the previous and the next stop of a horizontal carousel, and swap in a right-to-left one. A vertical carousel uses ArrowUp and ArrowDown. The keys work from anywhere inside the carousel, except in a field of a slide, and a key with a modifier is left alone.

### Carousel Accessibility

The roles are yours to write, as in the example: `role="region"` and `aria-roledescription="carousel"` on the root, `role="group"` and `aria-roledescription="slide"` on each slide, and a label on the root and on the two buttons. A `previous` or `next` part that can't move gets `aria-disabled="true"` and `data-disabled` instead of `disabled`, so it keeps the focus when a keyboard user reaches the last slide. With `loop`, the buttons always move, unless there's only one stop.

### Play the Slides Automatically

With the `autoplay` value, the carousel goes to the next stop every that many milliseconds, and from the last stop back to the first:

```html
<div data-controller="phem-carousel" data-phem-carousel-autoplay-value="4000">
```

It waits while the pointer is over the carousel, while the focus is inside it, and while the page is hidden. It stops for good once the user takes over: a click on a button, an arrow key, a drag, or a scroll to another slide. It never starts for a user who asks for reduced motion.

### Carousel Events

Each change of the selected stop dispatches `phem-carousel:select` on the root, with `index`, `count` (the number of stops) and `source` in its detail:

```js
document.addEventListener('phem-carousel:select', (event) => {
    console.log(event.detail.index, event.detail.count, event.detail.source) // 1 5 "mouse"
})
```

A script can call `previous()`, `next()` and `scrollTo(index)` on the controller.
## Select Days in a Calendar

The server renders the first month. With `phem-calendar`, users can select a day and navigate the grid by keyboard without a request. The controller can also [show other months in the browser](#show-the-months-in-the-browser).

```html
<div data-controller="phem-calendar" data-phem-calendar-selected-value="2026-12-01">
    <table role="grid" aria-label="December 2026">
        <tr>
            <td role="gridcell" data-outside>
                <button type="button" data-phem-calendar-target="day" data-phem-calendar-date="2026-11-30">30</button>
            </td>
            <td role="gridcell" aria-selected="true" data-selected>
                <button type="button" data-phem-calendar-target="day" data-phem-calendar-date="2026-12-01" data-selected>1</button>
            </td>
            <td role="gridcell">
                <button type="button" data-phem-calendar-target="day" data-phem-calendar-date="2026-12-02" disabled>2</button>
            </td>
            ...
        </tr>
        ...
    </table>
    <input type="hidden" name="date" value="2026-12-01" data-phem-calendar-target="hiddenInput" />
</div>
```

Each `day` part is a button with its day in `data-phem-calendar-date`, as `2026-12-18`. A click selects the day, and a click on the selected day clears it. A day with the `disabled` attribute can't be selected and never gets the focus.

The selected day and its cell, the element with `role="gridcell"` around it, get `data-selected`, and the cell gets `aria-selected="true"`. Render the same attributes on the server for the first selection, so nothing changes when the controller starts.

| Value | Default | Description |
| --- | --- | --- |
| `selected` | none | The selection: a day, or the two days of a range with a `/` between them (`2026-12-08/2026-12-18`) |
| `mode` | `single` | `single` or `range` |
| `required` | `false` | A click never clears the selection |
| `optimistic` | `false` | The server owns the selection, see [Save Each Choice on the Server](#save-each-choice-on-the-server) |
| `min` | none | The first day of the calendar. A move of the keyboard stops there |
| `max` | none | The last day of the calendar. A move of the keyboard stops there |
| `weekStartsOn` | `0` | The first day of the week: `0` is Sunday, `1` is Monday |
| `month` | none | The first month of the calendar (`2026-12`). With it, the browser shows the months, see [Show the Months in the Browser](#show-the-months-in-the-browser) |
| `today` | the user's day | The day marked as today in the months the browser shows |
| `disabled` | `[]` | The days that a new month disables |
| `modifiers` | `{}` | The marks of the days of a new month: `{"booked": ["2026-12-24"]}` gives the cell of the day `data-booked` |
| `outsideDays` | `true` | With `false`, a new month hides the days of the months around it |
| `fixedWeeks` | `false` | A new month always has 6 weeks |
| `locale` | `en-US` | The locale of the texts of a new month |

The selection belongs to the browser, like the value of a field. The morph of an event keeps it, so the server can show another month and the user's day stays selected when it comes back into view. A render with a new `selected` value sets it.

### Select a Range

With `data-phem-calendar-mode-value="range"`, the first click starts a range of one day. A later click moves the start when the day is before the range, and the end otherwise. A click on the start or on the end keeps only that day, and a click on a range of one day clears it.

The days of the range and their cells also get `data-range-start`, `data-range-end` or `data-range-middle`. A range of one day has both `data-range-start` and `data-range-end`.

### Send the Selection to the Server

The `hiddenInput` part keeps the selection in a field, for a form or for [`phem:bind`](forms.md#bind-a-field-to-state-without-a-handler). An `<input>` gets the text of the `selected` value. For a range, use a `<select multiple>` to bind a list, or two inputs with the `from` and `to` parts:

```php
<input type="hidden" phem:bind={{ date }} data-phem-calendar-target="hiddenInput" />

<select multiple hidden phem:bind={{ range }} data-phem-calendar-target="hiddenInput"></select>

<input type="hidden" name="stay[from]" data-phem-calendar-target="from" />
<input type="hidden" name="stay[to]" data-phem-calendar-target="to" />
```

A bound field sends the selection with the next event, like any bound field. Each change also dispatches `phem-calendar:change` on the root, with `value` (the `selected` text), `from`, `to` and `source` in its detail, and sends `input` and `change` on the fields:

```js
document.addEventListener('phem-calendar:change', (event) => {
    console.log(event.detail.from, event.detail.to, event.detail.source) // "2026-12-08" "2026-12-18" "mouse"
})
```

### Show the Date Outside the Calendar

In a date picker, the calendar sits in a popup and the date sits in the button that opens it. Give the calendar an `id`, and put that `id` in `data-phem-calendar-for` on any element in the page. The element shows the selected date, and a click on a day changes it right away, with no request:

```html
<div data-controller="phem-popover">
    <button type="button" data-phem-popover-target="trigger">
        <span data-phem-calendar-for="due" placeholder="Pick a date" data-placeholder>Pick a date</span>
    </button>
    <div data-phem-popover-target="popup" popover="manual" hidden>
        <div id="due" data-controller="phem-calendar" data-phem-calendar-month-value="2026-12">...</div>
    </div>
</div>
```

After a click on December 24, the button says `December 24, 2026`. With no selection, the element shows its `placeholder` and gets `data-placeholder`. A range shows its two days, like `December 8, 2026 - December 18, 2026`.

Add `data-phem-calendar-date-style` to choose the text. The calendar's `locale` value sets the language:

| Style | Text |
| --- | --- |
| `short` | `12/18/2026` |
| `medium` | `Dec 18, 2026` |
| `long` (the default) | `December 18, 2026` |
| `full` | `Friday, December 18, 2026` |

If the calendar has a first selection, render its text on the server too, so the button doesn't change when the controller starts.

When the server owns the selection, the text also changes on the click, and the server's answer has the last word.

### Select a Date With a Button

Add `data-phem-calendar-select` to a button to make it a preset. A click selects the date and shows its month:

```html
<button type="button" data-phem-calendar-for="due" data-phem-calendar-select="0">Today</button>
<button type="button" data-phem-calendar-for="due" data-phem-calendar-select="7">In a week</button>
<button type="button" data-phem-calendar-for="due" data-phem-calendar-select="2026-12-24">Christmas Eve</button>
```

The value is a day, or a number of days from today. For a range, write two of them with a `/` between: `-6/0` is the last 7 days.

A button never selects what a click in the calendar can't: a disabled day, or a day before `min` or after `max`. A range only checks its first and last days.

### Type a Date in a Field

An `<input>` with `data-phem-calendar-for` has the text of the date, and the user can type another one:

```html
<input data-phem-calendar-for="due" value="December 18, 2026" />
```

The calendar follows while the user types. `march 9, 2027` selects March 9 and shows its month. The case, extra spaces and commas don't matter, but the text must have the style and the language of the field. A text that isn't a date, like `February 31, 2027`, selects nothing and stays in the field. When the user leaves the field, a valid date gets its usual text back: `March 9, 2027`. With `required`, the last valid date comes back instead.

The field has the text, so send the calendar's [hidden input](#send-the-selection-to-the-server) to the server. It has the date as `2027-03-09`.

> [!NOTE]
> The buttons and the field need a selection that belongs to the browser. When [the server saves each choice](#save-each-choice-on-the-server), change its state in your own handlers instead.

A script can do the same with the controller's `select()` method: `select('2026-12-24')`, `select('2026-12-08/2026-12-18')`, or `select('')` to clear the selection.

### Save Each Choice on the Server

To run a handler on each choice, put an `onClick` handler on the days and add `data-phem-calendar-optimistic-value="true"`. The selection then belongs to the server. A click shows the choice at once and sends the event, and the render after it wins: the server can accept the day, or keep its own. If the event fails or is never sent, the choice is undone. The handler of a day carries its day as an argument, so [the server has to render each month](#show-the-month-of-a-day-that-is-not-in-the-grid): leave the `month` value out.

```php
<div data-controller="phem-calendar" data-phem-calendar-optimistic-value="true" data-phem-calendar-selected-value={{ date }}>
    ...
    <button type="button" data-phem-calendar-target="day" data-phem-calendar-date={{ day }} onClick={{ pick(day) }}>...</button>
</div>
```

### Show the Months in the Browser

With the `month` value, the controller shows the other months itself, so a calendar needs no request at all. The server renders the first month, and the controller builds the weeks of a new month from a copy of a week and of a day of that render. Your classes stay in your markup, and the controller only changes the dates, the texts and the state attributes:

```html
<div data-controller="phem-calendar" data-phem-calendar-month-value="2026-12" data-phem-calendar-today-value="2026-12-18">
    <button type="button" data-phem-calendar-target="previous" aria-label="Previous month">‹</button>
    <button type="button" data-phem-calendar-target="next" aria-label="Next month">›</button>

    <div data-phem-calendar-target="month" data-month="2026-12">
        <span data-phem-calendar-target="title" role="status">December 2026</span>
        <table role="grid" data-phem-calendar-target="grid" aria-label="December 2026">
            <tbody data-phem-calendar-target="weeks">
                <tr>
                    <td role="gridcell" data-day="2026-11-29" data-outside>
                        <button type="button" data-phem-calendar-target="day" data-phem-calendar-date="2026-11-29" aria-label="Sunday, November 29, 2026">29</button>
                    </td>
                    ...
                </tr>
                ...
            </tbody>
        </table>
    </div>
</div>
```

| Part | Role |
| --- | --- |
| `month` | The element of a month. It gets the month in `data-month`. A second `month` part shows the month after the first one, and so on |
| `weeks` | The element of the weeks of a month. Its children are the weeks, and each week has its days in `role="gridcell"` elements |
| `weekNumber` | In a week, the element that gets the number of the week |
| `title` | Gets the title of the month, like `December 2026` |
| `grid` | Gets the title of the month as its `aria-label` |
| `previous`, `next` | The buttons that show the month before and after. At `min` and `max`, they get `aria-disabled="true"` and `data-disabled`, and keep the focus |
| `monthSelect`, `yearSelect` | A `<select>` of the month (1 to 12) and one of the year. A year that isn't in the list gets an option, with the years up to it |
| `monthName`, `yearName` | Get the text of the selected month and year |

In a new month, the cell of a day gets `data-outside` for a day of another month, `data-today` for today, `data-disabled` for a day out of `min` and `max` or in the `disabled` value, and a `data-<name>` for each of the `modifiers`. The button gets `disabled`, `aria-current="date"`, and the name of the day as its `aria-label`, in the `locale`. Because one copy serves every state, style the states with these attributes, like `data-disabled:opacity-50`, and not with different classes for each day.

The month belongs to the browser, like the selection: the morph of an event keeps it, with the focus on its day, and a render with a new `month` value sets it. The calendar is the Gregorian one.

The server doesn't know the user's time zone, so it can mark yesterday or tomorrow as today. Without a `today` value, the controller moves the mark to the user's day when it starts. Set the value when your app knows better, for example the day of a hotel in another country.

Leave the `month` value out when only your PHP can render a day, for example with a price under each number or [a handler on each day](#save-each-choice-on-the-server), or when a parent component owns the month. The buttons then call your handlers, as any button does.

### Calendar Keyboard

Only one day is in the tab order. It's the day that had the focus last, else the selected day, else the day with `aria-current="date"`, else the first day of the month.

| Key | Moves the focus |
| --- | --- |
| ArrowLeft, ArrowRight | One day back or forward, and the other way in a right-to-left calendar |
| ArrowUp, ArrowDown | One week back or forward |
| Home, End | To the first or the last day of the week |
| PageUp, PageDown | One month back or forward |
| Shift+PageUp, Shift+PageDown | One year back or forward |

Enter and Space select the day, as a click does. A move that lands on a disabled day goes on in the same direction until it finds an enabled one. A move of a month keeps the day of the month, or takes the last day of a shorter month. When the grid shows a day twice, as the last days of one month and the first cells of the next, the focus goes to the one that isn't in a `data-outside` cell.

A key can move to a day the grid doesn't show, like PageDown or ArrowDown on the last week. With the `month` value, the controller shows the month of the day and focuses it.

### Show the Month of a Day That Is Not in the Grid

With no `month` value, the server shows the months. When a key moves to a day the grid doesn't show, the controller calls the element's [`onCall` handler](events.md#call-a-handler-from-your-javascript) with the day in the detail, and waits for the render:

```php
<div data-controller="phem-calendar" onCall={{ reach }}>
```

```php
public function reach(Event $e): void
{
    // The browser makes the detail: check it.
    $day = $e->detail['day'] ?? null;
    if (!\is_string($day) || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
        return;
    }

    $this->month = substr($day, 0, 7);
}
```

When a render shows the day, the controller focuses it. If the render shows it disabled, the move goes on from it. The move waits until the event is done, so it works when a parent component owns the month and renders after the calendar. If no render shows the day, the focus stays where it was. The focus also stays put when the user moved it out of the calendar while the request was in flight.

The `Calendar` [Base UI component](ui.md) renders this markup and has this handler. The [Date Picker](https://phem.dev/ui/date-picker/) examples put it in a popover, with presets, a range or a text field.

## Select a Value From a List

Use `phem-select` for a button that opens a list of options. You can style the button and each option separately.

```html
<div data-controller="phem-select" data-phem-select-value-value="fuji">
    <button data-phem-select-target="trigger" aria-label="Apple">
        <span data-phem-select-target="value" placeholder="Select apple"></span>
        <span data-phem-select-target="icon">▾</span>
    </button>
    <input data-phem-select-target="input" name="apple" hidden />
    <div data-phem-select-target="popup" popover="manual" hidden>
        <div data-phem-select-target="scrollUpArrow">▴</div>
        <div data-phem-select-target="list">
            <div data-phem-select-target="group">
                <div data-phem-select-target="groupLabel">Red</div>
                <div data-phem-select-target="item" data-value="gala">
                    <span data-phem-select-target="itemIndicator">✓</span>
                    <span data-phem-select-target="itemText">Gala</span>
                </div>
                <div data-phem-select-target="item" data-value="fuji">...</div>
            </div>
            <div data-phem-select-target="separator"></div>
            <div data-phem-select-target="item" data-value="granny" aria-disabled="true">...</div>
        </div>
        <div data-phem-select-target="scrollDownArrow">▾</div>
    </div>
</div>
```

Pressing the trigger opens the popup over it, with the selected item's text right on top of the trigger's text. Clicking an item selects it, closes the popup and returns focus to the trigger. The user can also press the trigger, drag to an item and release. A press outside or moving focus away closes the popup.

The `value` value holds the selected item's value (its `data-value`, its `key`, or its position). With `multiple`, it's a JSON array like `data-phem-select-value-value='["gala","fuji"]'`, and clicking an item toggles it while the popup stays open.

The `value` part shows the selected label: the item's `data-label`, its `itemText`, or its text. With `multiple`, it lists the labels separated by commas. Without a value, it shows its `placeholder` and gets `data-placeholder`. Leave the part empty: the controller writes its text. Two attributes change what it shows:

- `data-phem-select-template`: the text for two values or more. `{first}` is the first label, `{others}` the number of other values, `{count}` the number of values and `{labels}` all the labels. `{first} (+{others} more)` shows `Gala (+2 more)`.
- `data-phem-select-markup`: shows a copy of the selected item's `itemText` markup, for items with more than text, like a name and a price.

A `label` part names the trigger, and clicking it focuses the trigger without opening the popup. A mouse click shows no focus ring on the trigger, and a click from the keyboard, a screen reader or a script keeps it.

| Value | Default | Description |
| :-- | :-- | :-- |
| `value` | | The selected value, or a JSON array with `multiple` |
| `multiple` | `false` | The user can select several items |
| `align-item-with-trigger` | `true` | The popup opens over the trigger and gets `data-side="none"`. It falls back to opening next to the trigger when there isn't room, or after a touch |
| `modal` | `true` | While open, the page doesn't scroll and only the popup reacts to the pointer |
| `disabled` | `false` | The select doesn't open, and the trigger and input are disabled |
| `read-only` | `false` | The select doesn't open and the value doesn't change |
| `required` | `false` | The input gets `required` |
| `loop-focus` | `true` | The arrow keys wrap from the last item to the first |
| `highlight-item-on-hover` | `true` | Hovering an item focuses it |
| `open` | `false` | The popup is open on load |
| `side`, `align`, `side-offset`, `align-offset`, `collision-padding`, `arrow-padding` | `bottom`, `center`, `0`, `0`, `5`, `5` | The popup's position when it opens next to the trigger, as for a [popover](#show-a-popover) |

### Select Keyboard and Focus

| Key | Where | Action |
| :-- | :-- | :-- |
| ArrowDown, Enter, Space | trigger | Opens the popup on the selected item, or the first |
| ArrowUp | trigger | Opens the popup on the selected item, or the last |
| A letter | trigger | Selects the next matching item without opening (not with `multiple`) |
| ArrowDown, ArrowUp | popup | Moves to the next or previous item |
| Home, End | popup | Moves to the first or last item |
| Letters | popup | Moves to the next item that starts with them |
| Enter, Space | popup | Selects the focused item |
| Escape | popup | Closes the popup and returns focus to the trigger |
| Tab | popup | Closes the popup and moves on from the trigger |

The keys skip disabled items (`disabled` or `aria-disabled="true"`).

### Select Form Field

The `input` target is the form field. An `<input>` stores the value as text, with commas between multiple selections. A `<select>` marks the matching options as selected. For multiple choices, use `<select multiple name="apples[]" hidden>` with one `<option>` per item.

Changing the selection fires `input` and `change` on the field. The controller also emits `phem-select:change` with `value`, an array when `multiple` is set.

An unbound field keeps its selection across server updates. With `phem:bind`, each choice is compared with the latest server value. Returning to the original choice counts as a change if the server now has a different value. If the server rejects an edit, the field and the component both restore its value.

> [!WARNING]
> For `required`, hide the input visually (`class="sr-only"`), not with `hidden`: the browser doesn't validate a field it doesn't show.

### Scroll a Long List

The scroll arrows scroll the list while the pointer rests on them, and show only when the list can scroll that way (or always, with `data-keep-mounted`). The `list` part (or the popup, without a list) is what scrolls, so give it a `max-height`, like `var(--available-height)`. Or make the open popup a flex column and let the list scroll:

```css
[data-phem-select-target="popup"]:not([hidden]) {
    display: flex;
    flex-direction: column;
}

[data-phem-select-target="list"] {
    overflow-y: auto;
    min-height: 0;
}
```

Don't set `display` in the popup's `style` attribute: it would show the popup while it has `hidden`.

### Style the Parts

| Part | Attributes |
| :-- | :-- |
| trigger | `role="combobox"`, `aria-haspopup="listbox"`, `aria-expanded`, `data-popup-open` and `data-pressed` while open, `data-popup-side`, `data-placeholder`, `data-disabled`, `data-readonly`, `data-required` |
| value | `data-placeholder` |
| icon | `data-popup-open` |
| popup | `data-open`, `data-closed`, the [animation](#animations) attributes, `data-side` (`none` over the trigger), `data-align`, and the [position](#position) variables |
| list (or popup) | `role="listbox"`, and `aria-multiselectable` with `multiple` |
| item | `role="option"`, `aria-selected`, `data-selected`, `data-highlighted`, `data-disabled` |
| itemIndicator | `hidden` while its item isn't selected (unless `data-keep-mounted`), and the animation attributes |
| group, groupLabel | `role="group"`, named by its label |
| separator | `role="separator"`, `data-orientation` |
| scrollUpArrow, scrollDownArrow | `data-direction` (`up` or `down`), `data-side`, `data-visible` |
| arrow | `data-side`, `data-align`, `data-uncentered` |
| backdrop | `data-open`, `data-closed`, and the animation attributes |

A popup over the trigger doesn't grow from it in Base UI. Skip the scale animation there with `[data-side="none"]`:

```css
[data-phem-select-target="popup"][data-starting-style]:not([data-side="none"]) {
    opacity: 0;
    transform: scale(0.98);
}
```

## Show the Numbers of a Chart

You draw the chart on the server, as SVG or HTML. `phem-chart` shows the numbers next to the pointer. It reads them from a table, which also makes the chart accessible to screen readers.

```html
<div data-controller="phem-chart" style="position: relative">
    <table class="sr-only">
        <caption>Visitors by month</caption>
        <tr data-phem-chart-target="row" data-phem-chart-x="25" data-phem-chart-y="40">
            <th>January</th><td>186</td><td>80</td>
        </tr>
        <tr data-phem-chart-target="row" data-phem-chart-x="75" data-phem-chart-y="10">
            <th>February</th><td>305</td><td>200</td>
        </tr>
    </table>

    <div data-phem-chart-target="plot" role="img" aria-label="Visitors by month"><svg>...</svg></div>

    <div data-phem-chart-target="popup" aria-hidden="true" hidden style="position: absolute; top: 0; left: 0; pointer-events: none">
        <strong data-phem-chart-target="label"></strong>
        <p data-phem-chart-target="item" data-phem-chart-series="0">Desktop <span data-phem-chart-target="value"></span></p>
        <p data-phem-chart-target="item" data-phem-chart-series="1">Mobile <span data-phem-chart-target="value"></span></p>
    </div>
    <span data-phem-chart-target="status" role="status" class="sr-only"></span>
</div>
```

Each `row` gives its position in the plot as percentages from the start and the top. Move the pointer over the plot, and the nearest row fills the popup: its `<th>` goes in the `label`, and each `<td>` in the `value` of the `item` with the same index. An item whose cell is empty is hidden.

The popup is placed with the CSS `translate` property and stays inside the controller element. In a right-to-left page, positions count from the right, except with the `angle` and `none` axes: a circle isn't mirrored.

### Highlight the Row

Add a `cursor` target for a line or a band behind the values, and `dot` targets for the points. The controller shows them with the popup and sets their position in `--chart-x` and `--chart-y`:

```html
<div data-phem-chart-target="cursor" hidden style="position: absolute; inset-block: 0; inset-inline-start: var(--chart-x); border-left: 1px solid"></div>
<i data-phem-chart-target="dot" data-phem-chart-series="0" hidden class="dot"></i>
```

A dot takes its height from the `data-phem-chart-y` of its cell, such as `<td data-phem-chart-y="40">186</td>`. It sits above its row, unless the cell also has a `data-phem-chart-x`, as the corners of a radar need. The popup opens beside the cursor, so a wide band stays visible.

### Choose How Rows Are Found

| `axis` value | The active row |
|---|---|
| `x` (default) | The nearest one across, for columns, lines and areas |
| `y` | The nearest one down, for horizontal bars |
| `angle` | The nearest one around the center of the plot, for a radar |
| `none` | The one of the `mark` under the pointer, for a pie or for rings |

A mark names its row with `data-phem-chart-index`, starting at 0, and gets `data-active` while its row is active. It can be a group, such as an SVG `<g>` with a bar and its background. To color the popup like the slice, put `data-phem-chart-color` on the row: the items receive it in `--chart-color`.

### Use the Keyboard

When the chart has a popup, the plot takes the focus. The arrow keys move between rows, <kbd>Home</kbd> and <kbd>End</kbd> go to the first and last, and <kbd>Escape</kbd> hides the popup. The `status` element then gets the numbers as text, so a screen reader announces them.

Every change dispatches `phem-chart:change` with the `index` of the row (-1 for none), its `label` and a `source`. Set `data-phem-chart-index-value` to show a row from the start.

The [Chart component](https://phem.dev/ui/chart/) draws the chart and builds this markup for you.

## Mark the Section in View

`phem-scrollspy` marks the link of the section in view, for a table of contents:

```html
<nav data-controller="phem-scrollspy" aria-label="On this page">
    <a href="#install" data-phem-scrollspy-target="link">Install</a>
    <a href="#configure" data-phem-scrollspy-target="link">Configure</a>
</nav>

<h2 id="install">Install</h2>
...
<h2 id="configure">Configure</h2>
...
```

Each link points to the section with its hash's `id`. The current link is the one whose section's top last scrolled past its `scroll-margin-top`. It gets `data-active` during the scroll and `aria-current="true"` when the scroll stops, so screen readers don't announce every section the scroll passes. At the bottom of the page, the last section is current even if it's short, and a clicked link stays current until the user scrolls.

With a sticky header, give the sections a `scroll-margin-top`, so a click doesn't hide the heading under the header:

```css
h2, h3 {
    scroll-margin-top: 80px;
}
```

When the current section changes, the controller dispatches `phem-scrollspy:change` with the `link` and the `section` (both `null` above the first section). Use it, for example, to keep the current link in view in a long table of contents:

```html
<nav data-controller="phem-scrollspy" data-action="phem-scrollspy:change->toc#follow">...</nav>
```

## Switch Between a Light and a Dark Theme

`phem-theme` remembers whether the user prefers a light or a dark theme. The choice goes in `localStorage`, and `<html>` gets the theme. First put `theme_script()` in the document's `<head>`. This inline script sets the theme before the first paint, so a dark page doesn't flash white:

```php
#[Component]
function Document(Html $children, string $title = 'My app'): Node
{
    return (
        <html lang="en">
            <head>
                <Head>
                    <title>{{ title }}</title>
                </Head>
                {{ head() }}
                {{ theme_script() }}
                {{ importmap('app') }}
            </head>
            <body>
                <Root>{{ children }}</Root>
            </body>
        </html>
    );
}
```

Then add the switch. The `choose` action stores the button's `theme` param: `light`, `dark` or `system`:

```html
<div data-controller="phem-theme" role="group" aria-label="Theme">
    <button data-phem-theme-target="option" data-action="phem-theme#choose" data-phem-theme-theme-param="light">Light</button>
    <button data-phem-theme-target="option" data-action="phem-theme#choose" data-phem-theme-theme-param="dark">Dark</button>
    <button data-phem-theme-target="option" data-action="phem-theme#choose" data-phem-theme-theme-param="system">System</button>
</div>
```

After a click on **Dark**, `<html>` gets `data-theme="dark"` and `color-scheme: dark`, and the **Dark** button gets `aria-pressed="true"`. `data-theme` is always `light` or `dark`, so your CSS needs one rule per theme:

```css
:root { --bg: white; --text: #111; }
:root[data-theme="dark"] { --bg: #111; --text: #eee; }
```

With Tailwind, point the `dark:` variant at the attribute:

```css
@custom-variant dark (&:where([data-theme="dark"], [data-theme="dark"] *));
```

With `system`, or no choice, the theme follows the system's `prefers-color-scheme`, even when it changes.

### Other Switches

- **One button:** the `toggle` action stores the opposite of the current theme: `<button data-controller="phem-theme" data-action="phem-theme#toggle">Theme</button>`.
- **A `<select>` or radio buttons:** without a `theme` param, `choose` stores the element's value. Make each `<option>` or radio an `option` target, and the controller selects the current one:

```html
<select data-controller="phem-theme" data-action="phem-theme#choose" aria-label="Theme">
    <option data-phem-theme-target="option" value="system">System</option>
    <option data-phem-theme-target="option" value="light">Light</option>
    <option data-phem-theme-target="option" value="dark">Dark</option>
</select>
```

- **A dark mode switch:** make a [`phem-toggle`](#toggle-a-button-a-switch-or-a-checkbox) switch, such as a `SwitchRoot` from [Phem\Ui](ui.md), a `switch` target. Put `phem-theme` on an element around it, like its `<label>`:

```phem
<label data-controller="phem-theme">
    <SwitchRoot data-phem-theme-target="switch">
        <SwitchThumb />
    </SwitchRoot>
    Dark mode
</label>
```

The switch is on whenever the page is dark, and that includes a dark system theme when the user hasn't chosen one. Turning it on stores `dark`, and turning it off stores `light`, so a click always leaves an explicit choice. It follows the other switches and tabs like any other switch, and it keeps its state when an event re-renders it.

The root gets `data-theme` (the current theme) and `data-preference` (the choice), to show a sun or a moon icon, for example. The chosen `option` gets `aria-pressed="true"` (a button), `checked` (a radio) or `selected` (an `<option>`). A `switch` target gets the `checked` value of `phem-toggle`.

### Change the Default and Listen for Changes

Without a choice, the theme is `system`. Pass another default to the script:

```twig
{{ theme_script(default: 'light') }}
```

If your Content Security Policy blocks inline scripts, pass the response's nonce: `{{ theme_script(nonce: csp_nonce('script')) }}` (NelmioSecurityBundle).

A choice updates the other switches on the page and the other tabs. Each change dispatches one `phem-theme:change` on `<html>`, with the `theme` and `preference` in its detail. Listen on the document:

```html
<div data-controller="chart" data-action="phem-theme:change@document->chart#redraw">...</div>
```

## Let the User Pick a Palette

`phem-palette` remembers the user's choice among named palettes, sets of colors that combine with the light and dark themes. The choice goes in `localStorage`, and `<html>` gets `data-palette`. Put `palette_script()` in the `<head>` with your palette names. The first name is the default:

```twig
<head>
    {{ theme_script() }}
    {{ palette_script(['base', 'contrast']) }}
</head>
```

Then add a picker. The `choose` action stores a button's `palette` param, or the value of a `<select>` or radio:

```html
<select data-controller="phem-palette" data-action="phem-palette#choose" aria-label="Palette">
    <option data-phem-palette-target="option" value="base">Base</option>
    <option data-phem-palette-target="option" value="contrast">Contrast</option>
</select>
```

Give each palette its CSS variables. A palette rule needs a higher specificity than the theme rules, so the two settings combine:

```css
:root[data-palette="contrast"] { --text: #000; --link: #00e; }
:root[data-palette="contrast"][data-theme="dark"] { --text: #fff; --link: #9cf; }
```

Only names passed to `palette_script()` count, and they may contain only lowercase letters, digits and dashes. Pass another default as the second argument: `{{ palette_script(['base', 'contrast'], 'contrast') }}`. The `nonce` argument works as in `theme_script()`.

The root gets `data-palette`, and the chosen `option` is marked like a theme option. A choice updates the other pickers and tabs, and `<html>` dispatches `phem-palette:change` with the `palette`.

## Show Toast Messages

Add `phem-toast` to your layout once. It displays short messages that disappear after a few seconds.

```html
<div data-controller="phem-toast"></div>
```

The controller displays handler messages, failed events (`phem:error`) and rate limits (`phem:rate-limited`). To show a message from a handler, use `$reply->toast`.

```php
use Phem\Reply;

public function save(Reply $reply): void
{
    $this->orders->save($this->order);
    $reply->toast->success('Saved');
}
```

`$reply->toast` has a method per type: `info()`, `success()`, `warning()` and `error()`. For a toast with no type, call `show()`: the toast gets no `data-type`. `show()` also takes a `ToastType` as its second argument, for a type you have in a variable: `$reply->toast->show($message, $type)`.

The second argument of a type method sets the duration in milliseconds, and `0` keeps the toast until the user closes it:

```php
$reply->toast->error('The order has no stock.', 0);
```

A component or service the handler calls can inject `Phem\Toasts`. It has the same methods as `$reply->toast`:

```php
use Phem\Toasts;

public function __construct(
    private readonly Toasts $toasts,
) {
}

$this->toasts->error('The schedule starts before it ends.');
$this->toasts->success('Saved', 8000);
```

An empty message, or a duration below 0 or above `Toast::MAX_DURATION` (2147483647 ms), throws an `InvalidArgumentException`.

A successful handler sends its toasts with the response. If two toasts have the same type, title and message, the second restarts the first one's timer. A failed handler sends none of its queued toasts.

You can also show a toast [when the page loads](pages.md#show-a-toast-when-the-page-loads), [after a redirect](#show-a-toast-after-a-redirect), [from a Symfony flash](#show-symfony-flashes-as-toasts) or [in other browsers](real-time.md#show-a-toast-in-other-browsers).

In JavaScript, a toast is a [`phem:toast` event](events.md#send-events-to-your-javascript) with a detail such as `{"message": "Saved", "type": "success"}`. To display the detail of another event, use `data-action="phem:saved@window->phem-toast#show"`.

**Positioning toasts**

A fixed `phem-toast` element uses a manual popover in the browser's top layer. This keeps it above the layout regardless of `z-index`, even when a modal opens later.

If you position toasts yourself, set all four sides, using `auto` for unused sides. Otherwise the default popover styles can move the element. Phem then leaves it out of the top layer and logs the reason in the console.

`phem.css` resets the popover border, padding and background only on elements without a `class`. If you add classes, include those resets yourself. For Tailwind, use `p-0 border-0 bg-transparent text-inherit overflow-visible`. The Base UI `ToastViewport` already includes them.

**Toasts in a modal**

To let users dismiss toasts while a modal is open, put a `phem-toast` element inside the dialog. Give it the same `name` as the one on the page. It receives new toasts while the timers on the page pause. Once the dialog closes, the page receives toasts again, including those from a redirect that closed a [route modal](pages.md#open-a-page-in-a-modal).

Without a matching element inside the dialog, fixed toasts outside it remain visible and expire normally. The modal makes them inert, so users can't click or swipe them. Clicking one won't close a `phem-dialog` or `phem:modal`. A non-fixed toast stays behind the dialog and its timer pauses until the dialog closes.

| Value | Default | Description |
|---|---|---|
| `duration` | `5000` | The default duration (ms) |
| `limit` | `3` | How many toasts show at once. Older ones get `data-limited` and `inert` |
| `label` | `Notifications` | The region's `aria-label` |
| `close-label` | `Close` | The close button's label |
| `error-message`, `rate-limited-message` | | The texts for failed and rate-limited events |
| `swipe-direction` | `down right` | See [Close a toast with a swipe](#close-a-toast-with-a-swipe) |
| `name` | | See [Show the toasts in more than one place](#show-the-toasts-in-more-than-one-place) |
| `side`, `side-offset` | `top`, `0` | The position of anchored toasts |

For example, `data-phem-toast-duration-value={{ 8000 }}`.

### Show a Toast After a Redirect

A handler that changes data often sends the user to another page. Its toasts go with it and show on the next page:

```php
use Phem\Attribute\Transactional;
use Phem\RedirectTo;
use Phem\Reply;

#[Transactional]
public function delete(Reply $reply): RedirectTo
{
    $this->scientists->remove($this->scientist);
    $reply->toast->success('The scientist is deleted.');

    return new RedirectTo(ScientistsPage::class);
}
```

When a handler redirects to `/scientists`, Phem stores the toast in `sessionStorage` for that visit. The destination needs its own `phem-toast` element. It shows the toast once, even on a `#[Cache]` page. Going back, reloading or restoring a cached copy won't repeat it. The same applies to announcements and other [browser events](events.md#redirect-after-a-handler).

A [redirect from `mount()`](pages.md#redirect-before-a-page-renders) uses HTTP 302, so Symfony carries the toasts in its flash bag. Enable `framework.session` to keep them across redirects. A short-lived `phem_flash` cookie tells Phem when to check the session.

A chain of redirects keeps each toast. A stateless route or a page with `#[Cache]` drops them because it doesn't read the session.

> [!NOTE]
> Turbo prefetches a link when the user hovers it. A prefetch of a page whose `mount()` redirects drops the toasts, and the click then shows the prefetched page without them. Add `phem:prefetch={{ false }}` to links to such a page (see [Prefetch the linked page](pages.md#prefetch-the-linked-page)).

A redirect to another site drops the toasts. If a download or a canceled visit prevents a page from rendering, the next visit to a different URL discards them.

For a local destination outside Phem, such as a Symfony controller rendering Twig, Phem puts the toasts in the flash bag and drops other browser events. Relative URLs without a leading slash, such as `?tab=2`, count as Phem pages.

### Show Symfony Flashes as Toasts

Phem keeps its toasts in Symfony's flash bag, so the flashes of your Symfony code and the toasts of Phem are the same thing. A controller, an authenticator or an event listener that calls `addFlash()` and redirects to a Phem page gets its message shown as a toast:

```php
// src/Controller/ProfileController.php
$this->addFlash('success', 'Your profile is saved.');

return $this->redirectToRoute('dashboard'); // a Phem page
```

The root element of the dashboard gets the toast, and the browser shows it once:

```html
<div id="phem-root" data-controller="phem" … data-phem-flash="[{&quot;name&quot;:&quot;toast&quot;,&quot;detail&quot;:{&quot;message&quot;:&quot;Your profile is saved.&quot;,&quot;type&quot;:&quot;success&quot;}}]">
```

Phem shows the flashes of the `info`, `success`, `warning` and `error` types, with that toast type. A flash can be the message, or an array with the other options of a toast:

```php
$this->addFlash('success', ['message' => 'Import done', 'title' => 'CSV', 'duration' => 0]);
```

If your app uses other names, like `notice` or `danger`, map them in [`toast.flashes`](configuration.md#toasts):

```yaml
# config/packages/phem.yaml
phem:
    toast:
        flashes:
            notice: info
            danger: error
```

Phem leaves flashes of any other type in the bag for Twig. It takes its flashes after the page renders, so a layout that shows `app.flashes` itself keeps them, and no message shows twice.

The other direction works too. A Twig page that you haven't moved to Phem yet shows the toasts of a Phem `mount()` redirect, or of a handler that redirects to it, with the usual loop. A toast prints as its message:

```twig
{% for type, messages in app.flashes(['info', 'success', 'warning', 'error']) %}
    {% for message in messages %}
        <div class="alert alert-{{ type }}">{{ message }}</div>
    {% endfor %}
{% endfor %}
```

Only toasts go in the flash bag. The other browser events of a `mount()` redirect, like an announcement, wait in the session for the next Phem page, so a Twig page never lists them.

A service that a handler calls can use `addFlash()` as well. The toast then shows in the event's response, like a `$reply->toast`, and it doesn't wait for a later page. Only an event of the user takes it: a poll, a refresh or a `<Suspense>` load leaves it for the next page, so a background event in one tab can't take a flash that another tab is about to show.

Phem reads the flash bag only when the `phem_flash` cookie says a toast is waiting, or when the request already used the session (a logged-in user, say). Every response that leaves a toast in the bag sets that cookie for 60 seconds. After that, the toast waits in the bag like any flash, and the next page that reads the bag shows it. The other browser events of a `mount()` redirect don't wait: Phem drops them after 60 seconds, so they never fire on an unrelated page. A `phem:prefetch="mount"` preload never takes toasts or events, since the user may never see that response.

### Keyboard and Accessibility

The element is a landmark and a polite live region, so screen readers announce new toasts. Each toast is a focusable `role="dialog"` named by its title and described by its message. The newest toast comes first in the DOM, so Tab reaches it first, and `phem.css` shows it at the bottom.

| Key | Action |
|---|---|
| F6 | Moves the focus to the toasts and expands the stack |
| Tab | Moves through the toasts, newest first, and their buttons. After the last one, returns focus to where it was before F6 |
| Escape | Closes the focused toast |

### Use Your Own Markup

Put a `<template>` part in the element with the toast's parts:

```html
<div data-controller="phem-toast">
    <template data-phem-toast-target="template">
        <div class="toast">
            <div class="toast-content" data-phem-toast-content>
                <strong data-phem-toast-title></strong>
                <p data-phem-toast-description></p>
            </div>
            <button data-phem-toast-close aria-label="Close">×</button>
        </div>
    </template>
</div>
```

The parts are the root, the content (`[data-phem-toast-content]`), the title (`[data-phem-toast-title]`), the message (`[data-phem-toast-description]`) and the close button (`[data-phem-toast-close]`). The content and title are optional, and a toast without a title drops its title part.

The root, title, message and close button get `data-type`. The root gets `--toast-index` (0 for the newest). The content gets `data-behind` when a newer toast is in front of it, and `data-expanded` with the stack, so you can hide the text of the toasts behind: `.toast-content[data-behind]:not([data-expanded]) { opacity: 0; }`. Toasts open and close with the [animation](#animations) attributes.

The default styles in `phem.css` use `:where()`, so your rules win. A part with a `class` attribute gets no default style at all, so Tailwind utilities work on template parts. In that case, hide `data-limited` toasts yourself (`data-limited:hidden`) and move toasts with the [swipe variables](#close-a-toast-with-a-swipe).

### Add a Title to a Toast

Pass a `title` for a short heading above the message:

```php
$reply->toast->success('The file is in your downloads.', title: 'Export complete');
$this->toasts->error('The card was declined.', title: 'Payment failed');
```

The event detail includes it: `{"message": "The file is in your downloads.", "type": "success", "title": "Export complete"}`. An empty title throws an `InvalidArgumentException`.

### Show the Stack on Hover

Hovering or keyboard-focusing the element expands the stack: the element and each toast get `data-expanded`, and the timers pause until it collapses. Each toast gets `--toast-height` and `--toast-offset-y` (the heights of the newer toasts), and the element gets `--toast-frontmost-height` (the newest toast's height). Use them for a stack that shows only the newest toast until the pointer arrives:

```css
[data-controller~="phem-toast"] { display: block; height: var(--toast-frontmost-height); }
[data-phem-toast] {
    position: absolute;
    inset: auto 0 0;
    transform: translateY(calc(var(--toast-index) * -10px)) scale(calc(1 - var(--toast-index) * 0.05));
    transition: transform 200ms;
}
[data-phem-toast][data-expanded] {
    transform: translateY(calc(-1 * var(--toast-offset-y) - var(--toast-index) * 8px));
}
```

### Close a Toast With a Swipe

Swiping a toast right or down closes it. Set `data-phem-toast-swipe-direction-value` to other directions (`up`, `down`, `left`, `right`, space-separated), or to an empty string to turn swiping off. During a swipe, the toast gets `data-swiping`, `data-swipe-direction`, and the distance in `--toast-swipe-movement-x` and `--toast-swipe-movement-y` (both `0px` at rest). A 40 px swipe closes it, and its `[data-ending-style]` transition can continue in that direction:

```css
[data-phem-toast][data-ending-style][data-swipe-direction="right"] {
    transform: translateX(calc(var(--toast-swipe-movement-x) + 100%));
    opacity: 0;
}
```

A shorter swipe snaps the toast back. Pressing its close button, a link or a field doesn't start a swipe.

### Update a Toast With Its Id

Give a toast an `id`, and a later toast with the same id replaces its message, title, type, action and data, and restarts its timer:

```php
$reply->toast->show('Click again while it is visible to replay the pulse.', title: 'Draft saved', id: 'save-status');
```

The root gets `data-update-key` (`1`, `2`, … per update) and `data-updated`, which is re-added on each update so a CSS animation replays:

```css
@keyframes pulse { 50% { scale: 1.04; } }
[data-phem-toast][data-updated] { animation: pulse 0.28s ease; }
```

The browser-only `loading` type is for a toast that waits for the server. Show it at the click (see [Show a toast at the click](#show-a-toast-at-the-click)), and give the handler's toast the same `id`:

```php
<button onClick={{ run }} data-phem-toast-show={{ {message: 'Loading data…', type: 'loading', id: 'job', duration: 0}|json_encode }}>Run</button>
```

```php
public function run(Reply $reply): void
{
    $this->jobs->run();
    $reply->toast->success('Success: operation completed', id: 'job');
}
```

The loading toast shows at the click, and the response turns it into the success toast.

### Show a Toast at the Click

Clicking an element with `data-phem-toast-show` shows its toast at once, before the server answers the same click. The value is a `phem:toast` detail in JSON: a message, or an object with the toast's options.

### Add an Action to a Toast

The `action` option sets the label of an action button. Put a `[data-phem-toast-action]` part in the template. Clicking it closes the toast and dispatches `phem:call`, so the [`onCall` handler](events.md#call-a-handler-from-your-javascript) around the `phem-toast` element runs with the `action`, the `id` and the `data` in `$e->detail`:

```php
public function delete(Reply $reply): void
{
    $this->items->delete($this->id);
    $reply->toast->success('You can undo this action.', 10000, 'Action performed', id: 'delete-'.$this->id, action: 'Undo', data: ['item' => $this->id]);
}

public function undo(Event $e, Reply $reply): void
{
    $this->items->restore($e->detail['data']['item']);
    $reply->toast->show('Action undone');
}
```

```php
<div data-controller="phem-toast" onCall={{ undo }}>
    <template data-phem-toast-target="template">
        <div>
            <p data-phem-toast-description></p>
            <button data-phem-toast-action></button>
        </div>
    </template>
</div>
```

> [!WARNING]
> The browser builds the detail (`{"action": "Undo", "id": "delete-7", "data": {"item": 7}}`), so validate it in your handler as you would `$e->value`, or map it to a class with `#[MapDetail]` (see [Map the Detail to an Object](events.md#map-the-detail-to-an-object)).

### Show Data in a Toast

The `data` option is an array of names and scalar values (text, number, boolean or `null`); nested arrays and objects throw an `InvalidArgumentException`. Each `[data-phem-toast-data="name"]` part of the template shows its value, and a part without a value is removed:

```php
$reply->toast->show('Toast with custom data', data: ['userId' => '123']);
```

```html
<p>
    data.userId is
    <span data-phem-toast-data="userId"></span>
</p>
```

### Anchor a Toast to an Element

The `anchor` option takes an element's `id` and shows the toast next to it, for feedback like "Copied" by a copy button. The toast gets `data-anchored` and is positioned like a popover (see [Position](#position)), using the element's `side` (`top` by default) and `side-offset` values. A `[data-phem-toast-arrow]` part points to the anchor:

```php
$reply->toast->show('Copied', duration: 1500, anchor: 'copy-button', viewport: 'anchored');
```

```html
<div data-controller="phem-toast" data-phem-toast-name-value="anchored" data-phem-toast-side-offset-value="10">
    <template data-phem-toast-target="template">
        <div class="tip">
            <span data-phem-toast-arrow></span>
            <span data-phem-toast-description></span>
        </div>
    </template>
</div>
```

### Show the Toasts in More Than One Place

A page can have several `phem-toast` elements, like a stack at the bottom and one for anchored toasts. Give an element a `data-phem-toast-name-value`, and pass that name as a toast's `viewport` option. A named element shows only its toasts. The unnamed one shows the toasts without a `viewport`, plus those from `phem:error` and `phem:rate-limited`.

## Copy Text to the Clipboard

`phem-clipboard` copies text to the clipboard and shows brief feedback:

```html
<div data-controller="phem-clipboard">
    <code data-phem-clipboard-target="source">{{ token }}</code>
    <button data-action="phem-clipboard#copy">Copy</button>
    <span data-phem-clipboard-target="feedback"></span>
</div>
```

It copies the `text` value, or the `source` target's text when there's no value. It removes the whitespace around the text, but a source in a `<pre>` keeps the indentation of its first line. The `feedback` targets show the `label` value ("Copied" by default) for the `duration` value (2000 ms), and the root gets `data-copied` for the same time. The controller dispatches `phem-clipboard:copied` (with `text`), or `phem-clipboard:error` (with `error`) when the copy fails. Browsers only allow copying on HTTPS or `localhost`.

The [Code Block component](https://phem.dev/ui/code-block/) has a copy button that uses this controller.

## Count the Characters of a Field

`phem-count` shows how many characters a text field holds while the user types:

```html
<div data-controller="phem-count">
    <textarea phem:bind={{ bio }} maxlength="160" aria-label="Bio" data-phem-count-target="field"></textarea>
    <span data-phem-count-target="output">{{ bio|length }}/160</span>
</div>
```

After the user types "Hello", the output reads `5/160` and gets `data-count="5"` and `data-max="160"`. Render the count on the server too, for the moment before the controller connects.

The maximum is the field's `maxlength`, or the `max` value (`data-phem-count-max-value={{ 140 }}`). The `max` value is a soft limit: the user can type more, and the root and the outputs get `data-over`. Change the text with `data-phem-count-template`, using `{count}`, `{max}` and `{remaining}`. The default is `{count}/{max}`, or `{count}` without a maximum:

```html
<span data-phem-count-target="output" data-phem-count-template="{remaining} characters left"></span>
```

When the `field` targets are checkboxes, the count is the number checked, for a "3 selected" text. The output has no `aria-live`, since announcing every key is noisy; add `aria-live="polite"` if your users need it.

## Select Images With a Preview

`phem-image-input` previews the images of a file input before the upload, and shrinks large images in the browser:

```html
<div data-controller="phem-image-input"
     data-phem-image-input-max-width-value={{ 1600 }}
     data-phem-image-input-preview-class="h-20 w-20 object-cover">
    <input type="file" name="photos[]" multiple accept="image/*" data-phem-image-input-target="input" />
    <div data-phem-image-input-target="preview"></div>
</div>
```

When the user selects `beach.jpg`, the preview gets an `<img alt="beach.jpg">` with the `preview-class` classes.

| Part | Attribute | Effect |
|---|---|---|
| Input | `data-phem-image-input-target="input"` | The file input |
| Preview | `data-phem-image-input-target="preview"` | Gets an `<img>` per image. An `<img>` target shows the first image, or its own `src` without a file |
| Root | `data-phem-image-input-preview-class` | The classes of each preview `<img>` |
| Root | `data-phem-image-input-max-width-value`, `-max-height-value` | The maximum size in pixels (`0`, the default, means no limit) |
| Root | `data-phem-image-input-type-value` | The media type of the resized images, such as `image/webp` |
| Root | `data-phem-image-input-quality-value` | The JPEG or WebP quality, from `0` to `1` (`0.85`) |

The root has `data-resizing` while the browser resizes, and a submit waits until it's done. The previews survive updates until the handler calls `$reply->clearFiles()`. The controller dispatches `phem-image-input:resized` with the new `files`. For the resize rules, see [Make the images smaller before the upload](forms.md#make-the-images-smaller-before-the-upload).

## Show the Text of a Password

`phem-reveal` shows and hides the text of a password field:

```html
<div data-controller="phem-reveal">
    <input type="password" name="password" aria-label="Password" data-phem-reveal-target="field" />
    <button type="button" data-phem-reveal-target="trigger">Show</button>
</div>
```

Clicking the trigger switches the field to `type="text"`, and clicking again hides it. The `toggle`, `show` and `hide` actions do the same from another element, and keep the field's focus and selection. The root, field and trigger get `data-revealed`, so you can swap the label or icon in CSS, and the trigger gets `aria-pressed` (and `aria-controls` when the field has an `id`). The server can hide the text again with `data-phem-reveal-revealed-value={{ false }}`.

## Select All the Rows

Use `phem-checkbox-group` to add a **Select all** checkbox to a list or table.

```html
<table data-controller="phem-checkbox-group phem-count">
    <tr>
        <th>
            <input type="checkbox" aria-label="All" data-phem-checkbox-group-target="parent" />
        </th>
        <th>
            <span data-phem-count-target="output" data-phem-count-template="{count} selected"></span>
        </th>
    </tr>
    {% for row in rows %}
        <tr key={{ row.id }}>
            <td><input type="checkbox" phem:bind={{ selected }} value={{ row.id }} aria-label={{ row.name }}
                       data-phem-checkbox-group-target="item" data-phem-count-target="field" /></td>
            <td>{{ row.name }}</td>
        </tr>
    {% endfor %}
</table>
```

Clicking the parent, or its `<label>`, checks every item, or unchecks them all when they're all checked. The parent gets the focus, without a focus ring after a mouse click. When only some are checked, the parent remembers them: the next clicks cycle through all, none, and the original selection. Disabled and read-only items keep their state. Each item that changes fires `input` and `change`, so `phem:bind`, `phem:live` and `phem-count` see it.

The parent reflects its items: checked when all are, and indeterminate when some are. It gets `data-checked`, `data-unchecked` or `data-indeterminate`, and `aria-controls` for items with an `id`. Each user change dispatches `phem-checkbox-group:change` with `{ value }`.

Items and the parent can also be [`phem-toggle`](#toggle-a-button-a-switch-or-a-checkbox) checkboxes:

```html
<div data-controller="phem-checkbox-group" data-phem-checkbox-group-value-value='["pear"]'>
    <label>
        <span role="checkbox" data-controller="phem-toggle" data-phem-checkbox-group-target="parent"></span>
        All
    </label>
    <label>
        <span role="checkbox" data-controller="phem-toggle" data-value="apple" data-phem-checkbox-group-target="item">
            <input type="checkbox" name="fruits[]" value="apple" hidden data-phem-toggle-target="input">
        </span>
        Apple
    </label>
    ...
</div>
```

An item's value is its `data-value`, its `value` (a native checkbox's attribute, or a `phem-toggle`'s value), its `key`, or its position.

When the items have no input of their own to bind, bind a hidden `<select multiple>` with the `input` target instead. The group writes the checked values into it and fires `input` and `change`, so the next event sends the list. A value in the select that no item has (a row of another page) stays in the list.

[CheckboxGroup](https://phem.dev/ui/checkbox-group/#bind-to-state) renders this select for you when you use `phem:bind`. The [row selection example](https://phem.dev/ui/table/#row-selection) shows how to use it in a table.

```html
<div data-controller="phem-checkbox-group" data-phem-checkbox-group-value-value='["pear"]'>
    <select multiple hidden phem:bind={{ fruits }} data-phem-checkbox-group-target="input">
        <option value="pear" selected></option>
    </select>
    ...the items, as above...
</div>
```

| Value | Default | Effect |
|---|---|---|
| `value` | | The checked items' values. When the server renders it, the group owns the items' state, and a new value from the server resets them. Without it, the items' own state (for example `phem:bind`) wins |
| `all-values` | all the items | The values the parent checks and unchecks |

### Nest Groups

A group can be an item of an outer group, for a tree of permissions. Give the inner group's element a `data-value`:

```html
<div data-controller="phem-checkbox-group">
    <label>
        <input type="checkbox" data-phem-checkbox-group-target="parent">
        User permissions
    </label>
    <label>
        <input type="checkbox" value="view-dashboard" data-phem-checkbox-group-target="item">
        View dashboard
    </label>
    <div data-controller="phem-checkbox-group" data-value="manage-users">
        <label>
            <input type="checkbox" data-phem-checkbox-group-target="parent">
            Manage users
        </label>
        <label>
            <input type="checkbox" value="create-user" data-phem-checkbox-group-target="item">
            Create user
        </label>
        <label>
            <input type="checkbox" value="edit-user" data-phem-checkbox-group-target="item">
            Edit user
        </label>
    </div>
</div>
```

The inner group counts as checked when all its items are, and makes the outer parent indeterminate when only some are. The outer parent checks and unchecks every item of the inner group.

## Show a Time in the Time Zone of the User

The server has no session, so it doesn't know the user's time zone. `phem-time` shows a `<time>` element's `datetime` in the browser's time zone and language:

```html
<time datetime={{ comment.createdAt|date('c') }} data-controller="phem-time">{{ comment.createdAt|date('Y-m-d H:i') }} UTC</time>
```

The browser shows a relative time, with the full date in the `title`:

```html
<time datetime="2026-11-11T13:57:00+00:00" data-controller="phem-time" data-past title="November 11, 2026 at 2:57 PM">3 minutes ago</time>
```

| Value | Default | Effect |
|---|---|---|
| `format` | `relative` | `relative` ("3 minutes ago", "in 30 seconds"), `date`, `time` or `datetime` |
| `date-style`, `time-style` | | The style of `date`, `time` and `datetime`: `short`, `medium`, `long` or `full` |

The language comes from the element's or the page's `lang` (a Symfony locale like `fr_FR` works). A relative time keeps updating. Render text that's correct in every time zone, like the UTC time, for the moment before the controller connects.

The element gets `data-past` or `data-future`. When a future time arrives, it switches to `data-past` and dispatches `phem-time:reached`, which bubbles. Use `data-future` for a countdown:

```html
<p class="resend">
    <span>
        You can ask for a new code
        <time datetime={{ resendAt|date('c') }} data-controller="phem-time">soon</time>.
    </span>
    <button onClick={{ resend }}>Send a new code</button>
</p>
```

```css
.resend:has(time[data-future]) button,
.resend:not(:has(time[data-future])) span { display: none; }
```

## Focus a Field After an Event

`phem-autofocus` focuses its element when it connects. The native `autofocus` attribute only works on page load, but this controller also works when an event adds the element:

```twig
{% if editing %}
    <input name="title" data-controller="phem-autofocus" />
{% endif %}
```

To focus a child, put the controller on a parent and add `data-phem-autofocus-target="focus"` to the child.

The focus moves on page load and after an event the user started. A server push or refresh doesn't move it, and it never steals the focus from a field the user is editing. To scroll to a new element without focusing it, see [Scroll to a new item after an event](events.md#scroll-to-a-new-item-after-an-event).

### Open the iOS Keyboard After a Round Trip

iOS only opens the keyboard for a focus during a tap. After a round trip, like a Turbo visit or an event, the field gets the focus but no keyboard. Add `data-phem-autofocus-keyboard` to the link or the event element that shows the field:

```html
<a href="/search" data-phem-autofocus-keyboard>Search</a>

<button onClick={{ edit }} data-phem-autofocus-keyboard>Edit</button>
```

During the tap, a hidden field takes the focus so the keyboard opens, and the keyboard stays open when the `phem-autofocus` field takes over. If no field takes the focus, or the visit fails or is cancelled, the keyboard closes. The link must start a Turbo Drive visit: a link loaded in a `<turbo-frame>` doesn't open the keyboard.

## Ask for Confirmation Before an Event

Add `phem-confirm` to ask for confirmation before sending an event to the server.

```html
<button onClick={{ delete }} data-controller="phem-confirm"
        data-phem-confirm-message-value="Delete this item?">Delete</button>
```

Without a `message` value, the question is "Are you sure?". If the user cancels, no event is sent, and the element gets `phem:drop`, so a [`phem-optimistic`](client-side.md#update-the-page-before-the-server-answers) change on the same button is reverted.

### Ask in a Dialog of the Page

By default, `window.confirm()` asks. To ask in a `<dialog>` of your page instead, pass its selector in the `dialog` value:

```html
<button onClick={{ clear }} data-controller="phem-confirm"
        data-phem-confirm-message-value="Empty the bag?"
        data-phem-confirm-accept-value="Empty bag"
        data-phem-confirm-dialog-value="#confirm">Empty bag</button>

<dialog id="confirm" aria-describedby="confirm-message">
    <form method="dialog">
        <p id="confirm-message" data-phem-confirm-message></p>
        <button value="cancel">Back</button>
        <button value="confirm" data-phem-confirm-accept>Yes</button>
    </form>
</dialog>
```

When the user clicks **Empty bag**, the controller holds the event, puts the `message` value in the dialog's `[data-phem-confirm-message]` elements and the `accept` value in its `[data-phem-confirm-accept]` elements, and opens the dialog. If the dialog closes with the return value `confirm`, the held event goes. Any other close (**Back**, Escape, a backdrop click) sends nothing.

Afterwards, the dialog gets its original texts back, so one dialog in your layout can serve every `phem-confirm` on the page, and the `data-phem-guard` elements too (see [Unsaved changes](forms.md#warn-about-unsaved-changes)). Give the dialog an accessible description, such as `aria-describedby` on the message, so screen readers read the question.

If an update replaces or removes the element of the event while the dialog is open, the event is dropped and the dialog closes, so the user has to click again. If the selector doesn't find a usable `<dialog>`, the browser logs an error and falls back to `window.confirm()`.

### Load It Lazily

`phem-confirm` is safe with `"fetch": "lazy"`. If the user clicks before the controller's file has loaded, Phem holds the event, and the controller asks as soon as it connects. Another click on the same button in the meantime replaces the first one, so the user gets one question for it, for the last click. Clicks on different buttons each get their own question.

If the controller doesn't connect within 5 seconds, for example because `confirm` isn't enabled in `assets/controllers.json`, the browser logs an error and `window.confirm()` asks with the `message` value. This fallback ignores the `dialog` value. Either way, the event never goes without a question. Use `"fetch": "eager"` only to skip the short wait on a very fast first click.

Only events of the user wait. An `onVisible` or `onPoll` event under a `phem-confirm` that hasn't connected yet is dropped, as if the user said no. If the controller still hasn't connected after 5 seconds, the browser logs an error for these events too.

## Controller Reference

Each controller has its own key in `assets/controllers.json`, under `@phem/phem`. Enable it with `{ "enabled": true, "fetch": "lazy" }`.

| Key | Controller | Section |
|---|---|---|
| `accordion` | `phem-accordion` | [Accordion](#open-one-item-of-an-accordion-at-a-time) |
| `autofocus` | `phem-autofocus` | [Focus after an event](#focus-a-field-after-an-event) |
| `avatar` | `phem-avatar` | [Avatar](#show-an-avatar-with-a-fallback) |
| `button` | `phem-button` | [Button keyboard](#give-an-element-the-keyboard-of-a-button) |
| `calendar` | `phem-calendar` | [Calendar](#select-days-in-a-calendar) |
| `carousel` | `phem-carousel` | [Carousel](#scroll-through-slides-in-a-carousel) |
| `chart` | `phem-chart` | [Chart](#show-the-numbers-of-a-chart) |
| `checkbox-group` | `phem-checkbox-group` | [Select all](#select-all-the-rows) |
| `clipboard` | `phem-clipboard` | [Clipboard](#copy-text-to-the-clipboard) |
| `collapsible` | `phem-collapsible` | [Show and hide](#show-and-hide-a-section) |
| `combobox` | `phem-combobox` | [Combobox](#suggest-values-while-the-user-types) |
| `confirm` | `phem-confirm` | [Confirmation](#ask-for-confirmation-before-an-event) |
| `context-menu` | `phem-context-menu` | [Context menu](#open-a-menu-on-a-right-click) |
| `count` | `phem-count` | [Character count](#count-the-characters-of-a-field) |
| `depends` | `phem-depends` | [Dependent section](#show-a-section-from-the-value-of-a-field) |
| `dialog` | `phem-dialog` | [Dialog and drawer](#open-a-modal-dialog) |
| `drawer-provider` | `phem-drawer-provider` | [Indent the page](#indent-the-page-behind-a-drawer) |
| `field` | `phem-field` | [Field validation](#validate-a-field-in-the-browser) |
| `form` | `phem-form` | [Field validation](#submit-the-form) |
| `image-input` | `phem-image-input` | [Image preview](#select-images-with-a-preview) |
| `install` | `phem-install` | [Add an install button](pwa.md#add-an-install-button) |
| `menu` | `phem-menu` | [Menu](#build-a-menu-of-actions) |
| `menubar` | `phem-menubar` | [Menu bar](#build-a-menu-bar) |
| `message-scroller` | `phem-message-scroller` | [Messages](#scroll-a-conversation) |
| `navigation-menu` | `phem-navigation-menu` | [Navigation menu](#build-a-navigation-menu) |
| `number-field` | `phem-number-field` | [Number field](#edit-a-number-with-steps) |
| `optimistic` | `phem-optimistic` | [Update the page before the server answers](client-side.md#update-the-page-before-the-server-answers) |
| `otp-field` | `phem-otp-field` | [One-time code](#enter-a-one-time-code) |
| `palette` | `phem-palette` | [Palette](#let-the-user-pick-a-palette) |
| `popover` | `phem-popover` | [Popover](#show-a-popover) |
| `questionnaire` | `phem-questionnaire` | [Questionnaire](#ask-one-question-at-a-time) |
| `radio-group` | `phem-radio-group` | [Radio group](#choose-one-option-in-a-radio-group) |
| `resizable` | `phem-resizable` | [Resizable panels](#resize-panels) |
| `reveal` | `phem-reveal` | [Password](#show-the-text-of-a-password) |
| `scroll-area` | `phem-scroll-area` | [Scrollbars](#show-custom-scrollbars) |
| `scrollspy` | `phem-scrollspy` | [Section in view](#mark-the-section-in-view) |
| `select` | `phem-select` | [Select](#select-a-value-from-a-list) |
| `sidebar` | `phem-sidebar` | [Sidebar](#collapse-a-sidebar) |
| `slider` | `phem-slider` | [Slider](#select-a-value-on-a-slider) |
| `sortable` | `phem-sortable` | [Drag and drop](#sort-a-list-with-drag-and-drop) |
| `tabs` | `phem-tabs` | [Tabs](#switch-between-tabs) |
| `theme` | `phem-theme` | [Theme](#switch-between-a-light-and-a-dark-theme) |
| `time` | `phem-time` | [Local time](#show-a-time-in-the-time-zone-of-the-user) |
| `toast` | `phem-toast` | [Toasts](#show-toast-messages) |
| `toggle` | `phem-toggle` | [Toggle, switch, checkbox](#toggle-a-button-a-switch-or-a-checkbox) |
| `toggle-group` | `phem-toggle-group` | [Toggle group](#press-one-button-of-a-group) |
| `toolbar` | `phem-toolbar` | [Toolbar](#group-controls-in-a-toolbar) |
| `tooltip` | `phem-tooltip` | [Tooltip](#show-a-tooltip) |
