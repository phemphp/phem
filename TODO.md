# TODO: shadcn/ui components for Phem UI

This file tracks the shadcn/ui components that Phem UI (`src/Ui/`) does not have.
The source list is <https://ui.shadcn.com/docs/components> (66 components, read on 2026-12-21).

## How to use this file

- Do one component in one session. Use the order below: it goes from simple to complex.
- Use one worktree for each session: `.claude/worktrees/<slug>`, branch `claude/<slug>`.
- Start each session with the shadcn page of the component:
  `https://ui.shadcn.com/docs/components/base/<slug>`. Read its anatomy, variants and examples.
- Show the `.phem` usage and the rendered HTML before you write the component.
- Mark the item `[x]` when the session is merged. Add the PR link after the name.
- If we decide not to add a component, move it to "Not planned" with the reason.

### Checklist for each session

Each component is done when all these parts are in the same change:

1. `src/Ui/<Name>.phem`: the component and its parts (`data-slot`, `className`, theme variables).
2. `assets/ui/theme.css`: new variables, only if the component needs them.
3. `examples/ui/<Name>.phem`: the examples (inline `className`, no constants).
4. `tests/Ui/`: the render tests.
5. `e2e/tests/BaseUi/`: a browser test, only if a real browser must check the behavior.
6. `docs/ui.md`: the "Names" section (anatomy and differences from shadcn) and the component count.
7. The Components pages of the website (`website/src/ui.ts`).
8. `CHANGELOG.md`: an entry at the top of `## Unreleased`.
9. Run `make test-ui`, `make docs-build`, and `make test-e2e ARGS="tests/BaseUi"` if step 5 applies.

A missing behavior goes into the core (a controller in `assets/`), not into `src/Ui/`.
Then the session also changes `docs/controllers.md` and runs `make test`.

## Progress

26 of 26 done. The 3 items of "To decide" are not in this count.

## Phase 1: static components (no controller)

These components render native elements with classes. Each one is a short session.

- [x] **Badge** (`badge`): a label for a status or a count. Variants: default, secondary, destructive, outline. Must also work as a link.
- [x] **Kbd** (`kbd`): a keyboard key, and `KbdGroup` for a shortcut.
- [x] **Spinner** (`spinner`): a loading indicator. Add the icon to `Icons.phem`. Check if `ComboboxSpinner` can use it.
- [x] **Label** (`label`): a `<label>` for a control outside a `Field`. Share the classes with `FieldLabel`.
- [x] **Textarea** (`textarea`): a multi-line input. Must work in a `Field` and with `phem:bind`.
- [x] **Alert** (`alert`): `Alert`, `AlertTitle`, `AlertDescription`, `AlertAction`, with an icon slot and a destructive variant.
- [x] **Card** (`card`): `Card`, `CardHeader`, `CardTitle`, `CardDescription`, `CardAction`, `CardContent`, `CardFooter`.
- [x] **Aspect Ratio** (`aspect-ratio`): a box with a fixed ratio (CSS `aspect-ratio`).
- [x] **Empty** (`empty`): an empty state: `EmptyRoot` (`empty` is a reserved word in PHP), header, media, title, description, content. Compare with `TableEmpty`.
- [x] **Item** (`item`): a generic row: media, content, title, description, actions, header, footer, group, separator.
- [x] **Native Select** (`native-select`): a styled `<select>` with `<option>` and `<optgroup>` parts.
- [x] **Button Group** (`button-group`): buttons that share their borders, with a separator and a text part. Must accept `Input`, `Select` and `Menu` as children.
- [x] **Input Group** (`input-group`): an input with addons (icon, text, button) at the start or at the end. Compare with `ComboboxInputGroup` and `NumberFieldGroup`.
- [x] **Marker** (`marker`): a status, a system note or a labeled separator between the messages of a conversation: icon, content, and the variants border and separator.

## Phase 2: compositions of existing components

These components use components that Phem UI has. They need examples and docs more than new code.

- [x] **Date Picker** (`date-picker`): `Popover` + `Calendar` + a trigger that shows the date: a documented recipe as in shadcn (`examples/ui/DatePicker.phem`), with no `DatePicker` component. Includes the range picker and the picker with an input. A `CalendarValue` shows the date in the trigger, in the browser.
- [x] **Command** (`command`): a command palette on the inline list of `phem-combobox`, and `CommandDialog` for a palette that a shortcut opens. Parts: input, list, empty, group, item, shortcut, separator.
- [x] **Sidebar** (`sidebar`): the app sidebar: provider, header, content, footer, groups, menu, submenu, rail, trigger, inset. The new `phem-sidebar` controller collapses it to its icons or out of the window, and opens it as a `Drawer` on a small screen.

## Phase 3: components that need a new controller

Each of these needs new behavior in the core (`assets/`), with JS tests and e2e tests.

- [x] **Resizable** (`resizable`): panel groups with a drag handle, on the new `phem-resizable` controller: pointer drag, arrow keys, Home, End and Enter, min and max sizes in percent or in px, panels that collapse, horizontal and vertical, nested groups, and the sizes in a cookie.
- [x] **Code Block** (`code-block`): a code display with a copy button on `phem-clipboard`. The syntax highlight runs on the server, with the optional `tempest/highlight` package.
- [x] **Chart** (`chart`): bars, lines, areas and pies that the server draws, with a grid, axes, a legend, labels, and a tooltip on the new `phem-chart` controller. No chart library. Radar and radial charts are not in it.

## Phase 4: chat and AI components

These are new in shadcn. Read each page first, because the anatomy can change. They depend on each other, so use this order.

- [x] **Bubble** (`bubble`): a chat message bubble: content, reactions and group, seven variants, and a side of the conversation (`align`). A bubble can be a link or a button.
- [x] **Attachment** (`attachment`): a file attached to a message or a form: media, content, actions, a trigger over the full card, the states of an upload, three sizes, two orientations, and a group that scrolls.
- [x] **Message** (`message`): a chat message: avatar, content, header, footer, actions and group, on a side of the conversation (`align`). Uses `Bubble`, `Avatar` and `Attachment`.
- [x] **Message Scroller** (`message-scroller`): the scroll of a conversation on the new `phem-message-scroller` controller: it follows the end, keeps the place of a user who reads, puts a new question at the top, opens at the end or at the last turn, and has a button back to the end. Works with the morph, the streams, the feeds and the Mercure pushes.
- [x] **Trace** (`trace`): the steps of an agent run: lines with an icon, a title and a description, four states, links and buttons (`tag`), and details that open and close. `Collapsible` covers the open and close behavior, so there is no new controller.
- [x] **Questionnaire** (`questionnaire`): a form that asks one question at a time, on the new `phem-questionnaire` controller: one or more choices, another answer in a text field, optional questions to skip, questions that depend on an answer, errors of the browser and of the server, and keys for the answers. The choices are native radios and checkboxes, so `RadioGroup`, `Checkbox` and `Field` are not in it.

## To decide

These items are in the shadcn list, but they are possibly not components for Phem UI.

- [ ] **Typography** (`typography`): shadcn gives only classes, no component. Option: a "Typography" section in `docs/ui.md` with the classes.
- [ ] **Direction** (`direction`): a React provider for RTL. Phem UI uses the native `dir` attribute (`Menu`, `Carousel`, `Calendar`). Option: check that all components follow `dir="rtl"`, and document it.
- [ ] **Sheet** (`sheet`): `Drawer` has the alias "sheet" and a `swipeDirection` for each edge. Option: document `Drawer` as the Sheet, with one example for each side.

## Already in Phem UI

These shadcn components have a Phem UI component with a different name. No work is necessary.

| shadcn | Phem UI |
|---|---|
| Dropdown Menu | `Menu` |
| Hover Card | `PreviewCard` |
| Input OTP | `OTPField` |
| Data Table | `Table` + `Pagination` + `CheckboxGroup` (see "Build a Data Table" in `docs/ui.md`) |
| Toggle Group | `ToggleGroup` (in `Toggle.phem`) |

The other 32 shadcn components have the same name in Phem UI: Accordion, Alert Dialog, Avatar,
Breadcrumb, Button, Calendar, Carousel, Checkbox, Collapsible, Combobox, Context Menu, Dialog,
Drawer, Field, Input, Menubar, Navigation Menu, Pagination, Popover, Progress, Radio Group,
Scroll Area, Select, Separator, Skeleton, Slider, Switch, Table, Tabs, Toast, Toggle, Tooltip.

## Not planned

No items.
