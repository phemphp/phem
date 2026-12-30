# Changelog

The changes of the `phem/phem` package, its client (`assets/`) and the `phemc` compiler. The
editor extensions have their own changelogs (for example `editors/vscode/CHANGELOG.md`).

The project has no stable release yet: a minor version can break the public API. The entries
that break the code of an application start with **Breaking**.

## Unreleased

- **Breaking**: A handler middleware has one method with one call object: `handle(HandlerCall $call, \Closure $next)`
  in place of `handle(\Closure $handler, Event $event, Reply $reply, \Closure $next)`. The new
  `Phem\Handler\HandlerCall` has `$call->handler`, `$call->event` and `$call->reply`, and also `$call->component`,
  `$call->name()`, `$call->attributes(Audited::class)` and `$call->arguments()`, the arguments of the call in the
  markup by parameter name. So the `HandlerCallMiddleware` interface is removed: implement `HandlerMiddleware`, and
  read `$call->arguments()`. See "Run Code Around Every Handler" in `docs/events.md`.
- `make lint` runs the static checks of the repository: PHPStan, the code style and Clippy. A new workflow runs them on
  each pull request, and `make test` runs them too.
- Fix: a `#[MapForm]` form whose class has a `#[DiscriminatorMap]` failed with a 500 when the type was missing or
  unknown. Now the handler does not run, and the type field shows "This value is not valid.", as for the other invalid
  values. See "Map a Form to an Object" in `docs/forms.md`.

## 0.42.0 (2026-12-29)

- An `#[Async, Streamed]` handler can use the session. Before, the handler failed with an error, because PHP does not
  open a session after the headers. The session is closed until the handler uses it, so the other clicks of the user do
  not wait. The handler still cannot sign the user in, or start a session for a visitor with none. The toasts of a
  handler that redirects to a URL that is not a Phem page now go in the flash bag too. See "Take Other Events While It
  Streams" in `docs/events.md`.

## 0.41.0 (2026-12-29)

- Fix: a toast that an `#[Async]` handler pushed (`$streams->toPage(...)->toast->info()`) could be lost for the user who
  started the handler. When they opened another page that gets the toast while the handler ran, that page did not show
  it, but the pages of the other users did. Now it shows there too. See "Know What an Async Handler Can Do" in
  `docs/events.md`.
- Fix: after a visit that keeps a persistent layout, an event of the page before left its marks on the layout. A
  `phem:lock` button or a form that ran its handler stayed locked, and a `<Suspense>` boundary could keep `aria-busy` and
  `phem-loading` after its new load failed, or lose them before the load ended. Now the locks and the loading states of
  the page before end with the visit. The Back button had the same problem on any page: a button that was locked when the
  user left the page stayed locked in the page that Turbo restored. See "Keep a Layout Between Visits" in `docs/pages.md`.
- Each page loads less JavaScript: the two files of the `phem` controller are 33 KB with gzip instead of 38 KB. The code
  of the `phem:modal` links, of the uploads, of the `phem:stream` elements and of the offline queue is in files of its
  own, and a page loads them only when its markup needs them. An app has nothing to change. See "Client Assets" in
  `docs/installation.md`.
- In debug mode, Phem warns about a slow handler: when a handler with no `#[Async]` takes 500 ms or more, the other
  events of the page wait for it, and the console of the browser, the Phem panel of the profiler and the log name it
  and tell how to fix it. The new `phem.slow_handler_threshold` option changes the limit, and `0` turns the warning
  off. See "Find Slow Handlers" in `docs/debugging.md`.
- Fix: the Phem panel of the profiler showed an event with an `#[Async]` handler as an error. It shows "Async" now, and
  "Dropped" for a method of `$reply->then()` whose component is not in the page any more.
- One command creates an app that runs: `composer create-project phem/starter my-app`. It has Phem, Tailwind CSS, the
  Phem components, tests and a small shop where one click updates three components. It needs only PHP and Composer:
  `composer dev` starts the server, `phemc watch` and the Tailwind watcher. The app is in `starter/`, and each release
  publishes it. See `docs/quickstart.md`.
- A component with `#[On]` on its class updates its child components. Before, the browser kept the old content of a
  child class component whose props came from the `mount()` of the listener: the total of a cart changed, but not a
  `<Price value={{ total }} />` in it.
- In debug mode, the console does not warn any more that a component "did not render again after the event" when the
  component is in one that hears the event with `#[On]`.
- A click in a long list takes less time on the server. Phem renders the page down to the handler before it runs it,
  and this render now ends at the handler: the rows after it do not render only to be thrown away. In a list of 200
  rows, a click on the row 100 takes 5.3 ms instead of 8.4 ms when one component renders all the rows, and 2.6 ms
  instead of 3.5 ms when each row is a component. It does not end early when the component gets a closure or markup
  as a prop, or reads a context, and for an `#[Async]` handler. The first load of a page with many components is about 20% faster too. See "The
  Server Renders Only What Changed" in `docs/architecture.md` and "A Click in a Long List Is Slow" in
  `docs/failed-events.md`.

## 0.40.0 (2026-12-28)

- An event around a `<Suspense>` boundary that loaded keeps its content. Before, a click in the component that has the
  boundary in its markup rendered the content again, also when it got the same props: a chart that takes two seconds
  to render held the page for two seconds after each click. Now a component in the content renders again only when
  its props change, as any other child. Two things to check in the content: a component with a `mount()` and no
  `#[State]` still reads its data in each render, and an object that a handler changes in place counts as the same
  prop. See "Keep the Content After It Loads" in `docs/resilience.md`.
- The load of a `<Suspense>` boundary does not block the page any more: the clicks, the submits and the fields
  answer while the server renders the content of a `lazy` boundary, of a page with `#[Cache]` or of a Turbo visit.
  The content shows the state that the page has when it comes in. A boundary with a `key` (`<Suspense lazy
  key={{ year }}>`) loads the new content beside the page when its key changes. Up to four loads and `#[Async]`
  handlers run at the same time, and a boundary that comes into view later does not wait for the others. Phem
  closes the session before it renders the content. The browser can send one more request for a load, when the page
  changed in the meantime: a `#[RateLimit]` counts it. See "Use the Page While It Loads" in `docs/resilience.md`.
- Fix: a `<Suspense>` boundary that loaded, left the page and came back (a panel that closes and opens again) kept
  its fallback and did not load again.
- A handler with `#[Async, Streamed]` shows its output while it runs, and the page takes other events in the
  meantime: the user of a chat can write the next question while the answer comes in. The streamed text stays when
  another event renders the component, with the selection of the user, until the methods of `$reply->then()` ran.
  `phem:cancel` stops such a handler. In a test, `closeStreamAfter()` closes the next event that streams, also one
  that `$reply->then()` starts. See "Take Other Events While It Streams" in `docs/events.md`.
- A slow handler with the new `#[Async]` attribute does not block the page: the other events answer while it runs.
  It hands its result to a method of a component with the new `$reply->then($this->show(...), $result)`, which runs
  after it on the current state. Phem closes the session before the handler, so the other requests of the user do
  not wait. Any handler can call `then()`. In a test, `holdCalls()` and `runCalls()` of the component tester keep
  the result back. See "Keep the Page Usable During a Slow Handler" in `docs/events.md`.
- `phemc` reports two new errors: E074 for `#[Async]` on something that the page cannot call that way, and E075 for
  an `#[Async]` handler that assigns a `#[State]` property.
- Security fix: a form with an `onSubmit` handler has `method="post"` when the markup gives it no `method`. Before
  the JavaScript of the page loads, the browser submits the form itself: it put the fields in the URL, also a
  password. Now the URL stays the same, and the page loads again with an empty form. When its route does not accept
  `POST`, the page answers a form with a redirect to itself, and answered with a 405 before.
- Fix: a click, a submit or a changed field was lost while the page streamed its `<Suspense>` boundaries.
  The browser keeps these events now, and calls their handlers when the stream ends. Until then, the clicked
  button or the submitted form has `aria-busy="true"` and the `phem-loading` class.
- Security fix: when the stream of a page failed, or on a preview of Turbo, the browser submitted a form with a
  handler itself. A form with no `method` puts its fields in the URL of the page then, also a password. Phem stops
  this submit now, and shows the error message when the stream failed. A form or a button with its own `action` or
  `method` submits as before.
- An event of a field (`phem:live`) or a form no longer renders all the children of the component that has the
  bound properties, only to find the field. On a page with 200 row components, the server answers a search in
  about 3 ms, and took 10 to 16 ms before. When the field is in a child (a `Bound` prop), the children still render.
- Phem finds the root element of the HTML of a component in about 60% of the time. The first load of a page with
  200 row components is about 10% faster.
- `phemc` reports the new error E073 for `#[Path]`, `#[Prop]`, `#[State]`, `#[Url]` or `#[Header]` on a parameter:
  they mark properties. `phemc check` found no error before, and a page function with `#[Path]` on a parameter
  answered with a 500.

## 0.39.0 (2026-12-28)

- A page is faster when an `<ErrorBoundary>` drops many components, or when it streams many `<Suspense>`
  boundaries. With 1,600 components, the first takes 43 ms, and took 198 ms before. The second takes 132 ms, and
  took 456 ms before.
- A Doctrine flush of thousands of entities is faster when `#[Broadcast(on: ...)]` or `#[Cache(on: ...)]` has
  their class. For 20,000 orders, the work of Phem for one of them takes 0.3 seconds, and took 7 seconds before.
- The services of the bundle whose arguments the config or a compiler pass sets have named arguments
  (`$secret`), not positions. **Breaking** for a compiler pass of an app that changes one of them by its
  position: `getArgument(0)` of `phem.state_codec` is `getArgument('$secret')` now.
- `make fuzz` gives broken `.phem` files to the compiler, the formatter and the language server, and fails when
  one of them crashes, hangs or breaks a file more. See "Test the Compiler with Broken Files" in
  `docs/contributing.md`.
- `make bench` has three slow cases more: rows of different lengths, a page with much markup next to a long
  component, and a table of orders with the components of `Phem\Ui`. `make bench-browser` has a list of 1,000
  rows that an event does not change (`ListBench`).
- The client is minified. The `phem` controller of a page is 2 files of 35 KB (with gzip), and was 27 files of
  99 KB. The optional controllers are smaller too: a page with a dialog, a menu, a select, a toast and a tooltip
  loads 76 KB of Phem, and loaded 190 KB before. The sources are in `assets/src/` of the repository.
- **Breaking**: `phemjs` has only the files of the controllers and `phem_agent.js`, `phem_agent_members.js` and
  `phem_source.js`. An import of another module of the client (`phemjs/phem_client_state.js`) does not work.
- Fix: the language server knows the parts and the values of all the built-in controllers that a controller of the
  app extends (`@phem/phem/dist/phem_context_menu_controller.js`).

## 0.38.0 (2026-12-28)

- Fix: a change that the browser shows before the answer stayed on the screen when the server did not take it and
  the HTML of the component did not change: an item of a `phem-sortable` list, a day of a `phem-calendar` with
  `optimistic`, and a chosen item of a `phem-combobox`. It goes back now. An item of a `phem-sortable` list also
  goes back when its event fails, or when the user cancels its confirmation.
- Fix: a component in the children of a parent that read them and did not print them (a closed panel with
  `{% if children is not empty and open %}`) was missing in the page when the parent printed them after an event.
  An event sends the ids of the components that the page does not have (`missing`).
- Fix: `phemc` and the language server crashed with a stack overflow on markup with about 800 nested tags. More
  than 100 levels of nested tags are the new error E072 now, with the line of the first tag that is too deep.
- **Breaking**: a `/` in a tag that is not in its `/>` is an error (E001). `<Chart/ >` was an open tag with an
  attribute with the name `/`, and `phemc fmt` changed it to `<Chart/>`, which broke the file.
- Fix: a component whose root element has thousands of attributes got a `<phem-c>` around it, because PHP could
  not read the tag.
- Fix: a field name of an uploaded file with more than 64 keys (`a[b][c]…`) gets a 400. Thousands of keys could
  use all the memory of the request.
- Fix: a form with more fields than the `max_input_vars` of PHP (1,000 by default) lost the fields after it, with
  only a warning in the log. `$request->request` and `#[MapForm]` get all the fields of an event now.
- Fix: a request that pushes to many topics waited up to 2 seconds for each one when the Mercure hub (with its
  HTTP API) did not answer: 3 topics took 6 seconds. Up to 6 pushes go at the same time now, and after 2 seconds
  with no answer, the hub gets no more pushes of the request. The same for a purge of more than 100 cache tags.
- **Breaking**: `StreamPublisher::publish()` takes groups of `StreamUpdate` objects: the updates of a group can go
  at the same time.
- `phem_controller.js` finds the elements of all the components that the server did not send with one search of
  the page. It searched the page for each one. An event of a page with 2,000 such components takes 1.7 s in the
  browser, and took 3.8 s.
- The answer of an event has only the components whose HTML changed. When a component changes, each component in
  it that renders the same HTML as before is a short placeholder, and the browser keeps its element. A click that
  changes one text of a page with a table of 50 orders sends 1.7 KB, and sent 397 KB before. An attribute that a
  script changed in such a component stays, for example the `open` of a `<details>`: the morph reset it before.
  The text that the user typed in a field with no `phem:bind` stays too, but not after an event of a form or of a
  field: then the field gets the value of the server, as before.
- Fix: a component whose `#[BroadcastKey]` changed and whose HTML did not change kept its old key in the browser,
  so it missed the pushes for the new key.
- Fix: in a test (`mount()` and `visit()`), an event with an `#[On]` listener that renders a component again
  applies all the updates of the component in their order, as the browser does. It applied only the last one.
- A page with much markup next to a long component renders faster: its time grows with the size of its HTML,
  not with the square of it. A table of 1,600 rows next to a list of 1,600 items took 870 ms, and takes 5 ms now.
- The Zed extension (`editors/zed`) is removed, and Zed is no longer a supported editor. It was never
  in Zed's extension registry. The Tree-sitter grammar stays, for Neovim and Helix.
- Fix: the Tree-sitter grammar (Neovim, Helix) read a heredoc or a nowdoc of a `.phem` file with a memory
  error, and it could crash the editor.
- The Grammar workflow runs `make test-grammar` when a `.phem` file or the grammar changes.
  `make test-grammar` now fails when the parser crashes. It passed before.
- `Chart` has two new types. `type="radar"` draws a web with a corner for each row, and `type="radial"` draws a
  ring for each row. Both use the same parts as the other charts: `ChartXAxis` puts the names around a radar and
  the numbers around the rings, `ChartYAxis` shows the numbers of a radar and the names of the rings, and
  `ChartGrid` has a `shape` (`polygon` or `circle`) for a radar. `startAngle` and `endAngle` open the rings, for a
  gauge. A series of a radar with the type `line` has no area.
- **Breaking**: the `innerRadius` of a `Chart` is `null` by default: `0` for a pie, and `30` for a radial chart.
- `phem-chart`: the `axis` value `angle` finds the row in the direction of the pointer, for a radar. A cell can
  have a `data-phem-chart-x` for its dot, and a `mark` can be a group of elements.
- The Base UI components (`Phem\Ui`) follow `<html dir="rtl">`, or a `dir` on one part of the page: the
  padding, the text, the switch, the slider, the buttons of a combobox and the `shimmer` light are mirrored.
  See "Support Right-to-Left Languages" in `docs/ui.md`. A part with `dir="ltr"` in a right-to-left page
  keeps its icons from left to right.
- Fix: a `Drawer` with the `swipeDirection` `left` or `right` stays on that side in a right-to-left page.
- An `OTPField`, a `KbdGroup` and a `CommandShortcut` are always from left to right. An `OTPField` is as wide
  as its inputs, not as its container: for the full width, add `className="w-full"`.
- Fix: in a right-to-left page, the `alignOffset` of a popup moves it the right way, the text of the selected
  item of a `Select` opens on the value, and a context menu that the keyboard opens is at the start of its
  element. A swipe of a left or right `Drawer` starts only when its content cannot scroll that way.
- Fix: the arrow of a `NavigationMenu` points to the center of its trigger. It was 1 px to the side.
- The close button of a modal route (`phem:modal`) is on the left in a right-to-left page.
- Docs: `Drawer` is also the Sheet of shadcn/ui. The Base UI guide (`docs/ui.md`) shows how to open a sheet
  from each side with `swipeDirection`, and the Drawer page has a new "Sides" example with one sheet for each
  side.
- Docs: the classes for headings, paragraphs, lists, quotes and other text, in "Style Your Text" of the Base UI
  guide. They follow the Typography page of shadcn/ui. There is no Typography component.
- Fix: a `Drawer` at the top or at the bottom with no `DrawerViewport` is as high as its content. It took almost
  the full height of the screen.

## 0.37.0 (2026-12-27)

- A `Questionnaire` component in the Base UI components (`Phem\Ui\Questionnaire`): a form that asks one
  question at a time. Base UI has none, so it follows the Questionnaire of shadcn/ui. The other parts are
  `QuestionnaireProgress`, `QuestionnaireCurrent`, `QuestionnaireCount`, `QuestionnaireItem`,
  `QuestionnaireTitle`, `QuestionnaireDescription`, `QuestionnaireChoices`, `QuestionnaireChoice`,
  `QuestionnaireChoiceDescription`, `QuestionnaireInput`, `QuestionnaireError`, `QuestionnaireActions`,
  `QuestionnairePrevious`, `QuestionnaireSkip`, `QuestionnaireNext` and `QuestionnaireSubmit`. The form sends
  all the answers in one submit, for `#[MapForm]`, or `phem:bind` on a `QuestionnaireItem` keeps the answer in
  the state. Unlike in shadcn/ui, an optional question with no answer does not stop the user, and the answers
  at the start go in the `defaultValue` of the item.
- A `phem-questionnaire` controller (the `questionnaire` key of `assets/controllers.json`): it shows one
  `<fieldset>` of a form at a time, checks the answer before it goes on, opens the first question with an
  error of the browser or of the server, and has keys for the answers.
- Fix: a text field or a button in a `<fieldset>` keeps the focus while its form submits. The submit disabled
  the `<fieldset>`, and with it all its controls. Now it locks only the controls, as in a form with no
  `<fieldset>`.
- **Breaking**: `phem:stream="answer"` renders `data-phem-stream="<component id>.answer"`, not
  `data-phem-stream="answer"`. To find the element in a test or in CSS, use its `id` or
  `[data-phem-stream$=".answer"]`. Run `phemc build` again.
- Fix: a `phem:stream` element in the children of another component gets its text, for example in a `Bubble`,
  also when more components are around it. It belongs to the component that writes the markup. The same is
  true for `phem:stream` on the tag of a component (`<BubbleContent phem:stream="answer" />`) and in markup
  that goes to a prop.
- Fix: a `phem:stream` element in the markup of a page gets its text in the browser, and shows its server
  render again after the event.
- `phemc` checks the name of `phem:stream` on the tag of a component (E032).
- `ComponentTester` streams into a `phem:stream` element that comes in the markup of a chunk, as the browser
  does. The `in:` of `assertStreamed()` also takes the `phem:stream` element itself.
- A `Trace` component in the Base UI components (`Phem\Ui\Trace`): the steps of an agent run, one on each
  line. Base UI has none, so it follows the Trace of shadcn/ui. The other parts are `TraceLine`,
  `TraceIcon`, `TraceTitle`, `TraceDescription`, `TraceCollapsible`, `TraceCollapsibleTrigger` and
  `TraceCollapsibleContent`. `status` is `done`, `running`, `pending` or `error`. The details of a step open
  and close with the `phem-collapsible` controller. Unlike in shadcn/ui, a line is a link or a button with
  `tag`, and the trigger is the line itself, with no `TraceLine` in it. With `phem:stream` on the
  `TraceCollapsibleContent`, the reasoning of an assistant goes in an open step while it comes.
- Fix: `loop` works in the children and the slots of a component in a `{% for %}`. `loop.last`, `loop.index`
  and the other values failed with "Variable "loop" does not exist" when only a slot read them, and in two
  nested loops, a slot could read the `loop` of the outer one.
- Fix: with Twig 4, a component that renders alone after an event, or in a streamed `<Suspense>`, keeps the
  `loop` of its slot. It got the values of the end of the loop.
- A `MessageScroller` component in the Base UI components (`Phem\Ui\MessageScroller`): the scroll of a
  conversation. Base UI has none, so it follows the Message Scroller of shadcn/ui. The other parts are
  `MessageScrollerViewport`, `MessageScrollerContent`, `MessageScrollerItem` and `MessageScrollerButton`. The
  new messages stay in view while the user is at the end, and a user who reads an old message keeps their
  place. `scrollAnchor` puts a new question at the top, with the answer below it, and
  `defaultScrollPosition` is `end`, `start` or `last-anchor`. Unlike in shadcn/ui, `autoScroll` is on by
  default. An `ArrowDownIcon` in the icons.
- A `phem-message-scroller` controller: the scroll of a conversation, with the events, the streamed
  handlers, the feeds and the pushes. Enable `message-scroller` in `assets/controllers.json`.
- `phem:queue` gives the `type` of its event in `detail.type`, for example `click`, or `poll`, `load` and
  `visible` for an event that the browser sends with no action of the user.
- Fix `phem:keep-scroll` when a render hides the item in view: the list does not scroll to another place.
- A `Message` component in the Base UI components (`Phem\Ui\Message`): one message of a conversation, with
  the avatar of its sender. Base UI has none, so it follows the Message of shadcn/ui, with no controller.
  The other parts are `MessageAvatar`, `MessageContent`, `MessageHeader`, `MessageFooter`, `MessageAction`
  and `MessageGroup`. `align` puts the message on the side of the user (`end`), with all its parts. Unlike in
  shadcn/ui, the footer is after the content and not in it, so the avatar stays next to the bubble with a
  footer of any height.
- A `Bubble` with no `align` and the attachments of an `AttachmentGroup` are on the side of their `Message`.
- `phemc search` ranks a component higher for its `@aliases`: an alias counts as much as the name, and a long
  doc does not make the names less important. A search for "date picker" now gives `Calendar` in the
  second place, not after all its examples.
- An `Attachment` component in the Base UI components (`Phem\Ui\Attachment`): a file or an image of a
  message or of a form. Base UI has none, so it follows the Attachment of shadcn/ui, with no controller.
  The other parts are `AttachmentMedia`, `AttachmentContent`, `AttachmentTitle`, `AttachmentDescription`,
  `AttachmentActions`, `AttachmentAction`, `AttachmentTrigger` (a link or a button over the attachment) and
  `AttachmentGroup` (a row that scrolls). `state` is `idle`, `uploading`, `processing`, `error` or `done`,
  `size` is `default`, `sm` or `xs`, and `orientation` puts the media next to the text or above it. A
  `FileIcon` in the icons.
- The `shimmer` and `scroll-fade-x` classes in the theme: a light that moves over a text for work in
  progress, and a row that fades at the side that has more content.
- A `Bubble` component in the Base UI components (`Phem\Ui\Bubble`): a message of a conversation in a
  colored box, with `BubbleContent`, `BubbleReactions` and `BubbleGroup`. Base UI has none, so it follows
  the Bubble of shadcn/ui, with no controller. `variant` is `default`, `secondary`, `muted`, `tinted`,
  `outline`, `ghost` or `destructive`, and `align` is the side of the conversation. With `tag="a"` or
  `tag="button"` on the content, the bubble is a link or a button. Unlike in shadcn/ui, the reactions take
  their own space, so they do not cover the next message and do not go out of a short bubble.
- A `Chart` component in the Base UI components (`Phem\Ui\Chart`): bars, lines, areas or a pie (`type`).
  Base UI has none, so it follows the Chart of shadcn/ui, but the server draws it: the page loads no chart
  library. The series can stack (`stack`), the bars can be horizontal (`orientation`), and a series can be
  a line over bars. The parts are `ChartGrid`, `ChartXAxis`, `ChartYAxis`, `ChartTooltip`, `ChartLegend`,
  `ChartLabels` and `ChartOverlay`. A screen reader reads a table with the numbers.
- A `phem-chart` controller: shows the numbers of a chart at the pointer and with the arrow keys. Enable
  `chart` in `assets/controllers.json`.
- The `--chart-1` to `--chart-8` variables of the theme: the colors of the series of a `Chart`.
- The examples of the **Date Picker** page work in the browser, with no request: the trigger shows the
  new date at once, and the presets and the input change the date too. Only the natural language example
  needs the server, because PHP reads its text.
- A `CalendarValue` component in the Base UI components: the text of the selected date of a `Calendar`,
  anywhere in the page. Give the two the same `handle` (a new prop of `Calendar`), for example a
  `CalendarValue` in the trigger of a date picker. `dateStyle` is `short`, `medium`, `long` or `full`.
- Parts out of the `phem-calendar` controller: an element with `data-phem-calendar-for` and the `id` of the
  calendar shows the selected date. An `<input>` with this attribute also selects the date that the user
  types, and a button with `data-phem-calendar-select` selects a day (`2026-12-24`), a number of days from
  today (`7`) or a range (`-6/0`). A script calls `select()` on the controller.
- With no `today` value, `phem-calendar` marks the day of the user, not the day of the server: the two
  are different for a user in another time zone. `Calendar` uses it when it has no `today` prop.
- A `CodeBlock` component in the Base UI components (`Phem\Ui\CodeBlock`): code, terminal output or a diff,
  with a copy button. Base UI has none, so it follows the Code Block of shadcn/ui. The other parts are
  `CodeBlockHeader`, `CodeBlockTitle`, `CodeBlockActions`, `CodeBlockCopyButton`, `CodeBlockContent`,
  `CodeBlockLine` and `CodeBlockFooter`. With a `language`, the server colors the code, and the page loads
  no script for it: this needs `composer require tempest/highlight`. `lineNumbers`, `startLine`,
  `lineVariants` (`added`, `removed`, `highlighted`) and `wrap` change the lines. A `CopyIcon` in the icons.
- The `--syntax-keyword`, `--syntax-string`, `--syntax-number`, `--syntax-type`, `--syntax-property` and
  `--syntax-comment` variables of the theme: the colors of the code in a `CodeBlock`.
- `phem-clipboard` keeps the indentation of the first line when it copies a source in a `<pre>`. It removed
  it before.
- A `Resizable` component in the Base UI components (`Phem\Ui\ResizablePanelGroup`, `ResizablePanel` and
  `ResizableHandle`): panels in a row or in a column that the user resizes. Base UI has none, so it
  follows the Resizable of shadcn/ui. A size is a percent or a length (`defaultSize="25%"`,
  `minSize="160px"`), and a panel with a `collapsedSize` collapses. The `cookie` prop keeps the sizes
  between the pages, with no layout shift.
- A `phem-resizable` controller: resizes panels with a handle between them, with the pointer, the arrow
  keys, Home, End and Enter. Enable `resizable` in `assets/controllers.json`.

## 0.36.0 (2026-12-26)

- A `Sidebar` component in the Base UI components (`Phem\Ui\Sidebar`): the side navigation of an app
  layout. Base UI has none, so it follows the Sidebar of shadcn/ui. A `SidebarProvider` holds the
  `Sidebar` and the page (`SidebarInset`), and a `SidebarTrigger`, the `SidebarRail` or Command+B (Ctrl+B)
  collapses the sidebar: out of the window, or to its icons with `collapsible="icon"`. On a small screen,
  it is a drawer. The `cookie` prop keeps the state between the pages, with no flash. The other parts are
  `SidebarHeader`, `SidebarContent`, `SidebarFooter`, `SidebarGroup`, `SidebarGroupLabel`,
  `SidebarGroupAction`, `SidebarGroupContent`, `SidebarMenu`, `SidebarMenuItem`, `SidebarMenuButton`,
  `SidebarMenuAction`, `SidebarMenuBadge`, `SidebarMenuSkeleton`, `SidebarMenuSub`,
  `SidebarMenuSubItem`, `SidebarMenuSubButton`, `SidebarInput` and `SidebarSeparator`. In a `Menu` or a
  `Collapsible` of an item, the button of the item is the trigger.
- A `phem-sidebar` controller: collapses the panel of a layout, keeps the state in a cookie, and opens
  the panel as a `phem-dialog` drawer on a small screen. Enable `sidebar` in `assets/controllers.json`.
- The `--sidebar`, `--sidebar-foreground`, `--sidebar-accent`, `--sidebar-accent-foreground`,
  `--sidebar-border` and `--sidebar-ring` variables of the theme, with the names of shadcn/ui. By
  default, they come from the colors of the page. A `SidebarIcon` in the icons.
- A `Collapsible` in a `Sidebar` has the width of the sidebar and no minimum height.
- Fixed the Back button between two pages with the same persistent layout: when the state of the layout
  did not change, it showed the content of the page before it, at the URL of the old page.
- Fixed a dialog in a closed `<dialog>` that the CSS shows in the page: `phem-dialog` does not count it
  as a nested dialog. An inline `phem-combobox` list in such a `<dialog>` keeps its highlight.

## 0.35.0 (2026-12-26)

- A `Command` component in the Base UI components (`Phem\Ui\Command`): a command palette, a search field
  over a list of actions. Base UI has none, so it follows the Command of shadcn/ui, on the
  `phem-combobox` controller. The parts are `CommandInput`, `CommandList`, `CommandEmpty`,
  `CommandGroup`, `CommandItem`, `CommandShortcut` and `CommandSeparator`. A `CommandItem` runs its
  `onClick` handler or opens its `href`. `CommandDialog` puts the palette in a dialog that a
  `DialogTrigger` with the same `handle` opens, with `phem:shortcut="mod+k"` for example. Its page has
  the examples dialog, actions, links, scrollable, server search and RTL.
- `data-phem-combobox-keep-text-value="true"` in the `phem-combobox` controller: a choice does not write
  the label of the item in the input. The text, the filter and the highlight stay.
- A `separator` part in the `phem-combobox` controller: the filter of the browser hides a line that is
  not between two visible items. `ComboboxSeparator` uses it.
- `data-phem-combobox-aside` on an element of an item of `phem-combobox`: the filter and the label of the
  item skip its text.
- Fixed the scroll of a `phem-combobox` list: after a scroll and a new text, the highlighted first item
  could be out of view. The first item of a group also shows the label of the group. A list in a dialog
  that opens again starts at its top.
- Fixed `autoHighlight` of a `phem-combobox` with a list of the server: the first item of the new results
  gets the highlight, not the first item of the old ones when it is still in the list.
- Fixed a `phem:bind` input of an inline `phem-combobox` list in a dialog: after the dialog closed, the
  input kept a text of the last search. It now gets its first text, and the bound state too.

## 0.34.0 (2026-12-26)

- A **Date Picker** page in the Base UI components: a recipe, with no `DatePicker` component. Put a
  `Calendar` in the popup of a `Popover`, and show the date in the trigger, as in shadcn/ui. The page
  has the examples field, range, date of birth, presets, input, date and time, natural language and
  RTL (`examples/ui/DatePicker.phem`). The page of a recipe links to the API reference of the
  components that it combines.
- `live` of `Calendar`: with `phem:bind`, each choice sends the selection to the state right away, as
  `phem:live` does on a field. Without it, the state gets the selection with the next event.
- Fixed a `Calendar` with `onSelect` that selected a wrong day in another month: the browser made the
  days of this month with the handler of a day of the first one. The server now shows the months of a
  calendar with `onSelect`, as it does with `onMonth`. The same rule applies to your own markup of the
  `phem-calendar` controller: leave the `month` value out when each day has an `onClick` handler.
- Fixed the focus in the `phem-calendar` controller: after an event in a month that the browser
  shows, the focus went to the page. It now stays on its day.
- Fixed the bound fields that a handler changes, when they have more than one element: a `<select>`, a
  group of radio buttons, a group of checkboxes, and the bound range of a `Calendar`. The state had the
  new value, but the browser kept a part of the old one: a radio group had no checked button, and a
  range kept its old last day. The fields of a form with no `phem:bind` had the same problem.
- Fixed the state that the browser keeps (an open section, the month of a calendar, a checked menu
  item) after an event that does not render its component again: the next render of the component
  went back to the first state.
- Fixed the hidden inputs of a bound `Calendar` with a `name`: they kept the choice of the user when a
  handler gave the calendar the same date as before.
- Fixed the select of the years of a `Calendar` (`captionLayout="dropdown"`): it skipped the years
  between its last year and a later year that the keyboard shows.

## 0.33.0 (2026-12-26)

- A `Marker` component in the Base UI components (`Phem\Ui\Marker`): a status, a system note or a
  labeled separator between the messages of a conversation or the rows of a log, with `MarkerIcon` and
  `MarkerContent`. Base UI has none, so it follows the Marker of shadcn/ui, with no controller.
  `variant` is `default`, `border` (a line below it) or `separator` (its text between two lines). With
  `tag="a"` or `tag="button"`, the full marker is a link or a button. Its page has the examples
  variants, icon, status, border, link and button, collapsible and RTL.
- The Tests workflow runs the e2e tests (`e2e/`) in Chromium, in four jobs, also for a pull request
  that changes only these tests. `e2e/bin/shard 1/4` prints the test files of a part. A failed job
  uploads the screenshots and the HTML of its pages.
- An `InputGroup` component in the Base UI components (`Phem\Ui\InputGroup`): an input with an icon, a
  text or a button in its box, with `InputGroupInput`, `InputGroupTextarea`, `InputGroupAddon`,
  `InputGroupButton` and `InputGroupText`. Base UI has none, so it follows the Input Group of
  shadcn/ui, with no controller. `align` puts an addon at the start or at the end of the control, or on
  a line above or below it. With `tag="label"` and `htmlFor`, a click on the addon goes to the control.
  The control is the control of its `Field`, and an `InputGroup` can be a child of a `ButtonGroup`. Its
  page has the examples align, text, button, key, menu, spinner, textarea, field, button group,
  disabled and RTL.
- A `ButtonGroup` component in the Base UI components (`Phem\Ui\ButtonGroup`): buttons that share
  their borders, with `ButtonGroupText` and `ButtonGroupSeparator`. Base UI has none, so it follows
  the Button Group of shadcn/ui: a native `<div role="group">` with no controller. An `Input`, a
  `NativeSelect`, a `Select`, a `Menu`, a `Popover` or a `Dialog` can also be a child. `orientation` is
  `horizontal` or `vertical`, and the separator follows it. A `ButtonGroup` with groups in it puts a
  space between them. `tag="label"` renders a `ButtonGroupText` as the label of a control. Its page has
  the examples orientation, groups in a group, separator, split button, input, text, select, popover
  and RTL.
- A `NativeSelect` component in the Base UI components (`Phem\Ui\NativeSelect`): a native `<select>`
  with the look of the other controls, with `NativeSelectOption` and `NativeSelectOptGroup`. Base UI
  has none, so it follows the Native Select of shadcn/ui: the browser shows its own list, and there
  is no controller. It is the control of its `Field`, and it takes `defaultValue`, `phem:bind` (with
  `live`), `disabled` and `size` (`default` or `sm`). `className` goes on the box around the
  `<select>`, and the other attributes go on the `<select>`. Its page has the examples groups, sizes,
  field, disabled, invalid, binding to a state and RTL.
- An `Item` component in the Base UI components (`Phem\Ui\Item`): a row with a media, a title, a
  description and actions, with `ItemMedia`, `ItemContent`, `ItemTitle`, `ItemDescription`,
  `ItemActions`, `ItemHeader`, `ItemFooter`, `ItemGroup` and `ItemSeparator`. Base UI has none, so it
  follows the Item of shadcn/ui: native elements with no controller. `variant` is `default`, `outline`
  or `muted`, and `size` is `default`, `sm` or `xs`. `tag="a"` renders the row as a link. `variant` of
  `ItemMedia` is `default`, `icon` or `image`. An `ItemGroup` is a list: give each item
  `role="listitem"`. Its page has the examples variants, sizes, icon, group, header and footer, link,
  in a menu and RTL.
- An `EmptyRoot` component in the Base UI components (`Phem\Ui\EmptyRoot`): a message for a place
  that has no content yet, with `EmptyHeader`, `EmptyMedia`, `EmptyTitle`, `EmptyDescription` and
  `EmptyContent`. Base UI has none, so it follows the Empty of shadcn/ui: native `<div>` elements
  with no controller. Its name is not `Empty`, because `empty` is a reserved word in PHP. `variant` of
  `EmptyMedia` is `default` or `icon`, a muted square around an `<svg>`. `className="border"` gives
  the empty state a dashed border. Its page has the examples outline, background, avatar, search, in
  a table and RTL.
- The tabs of an example on the docs website (**Preview** and **Code**, and the files of a sandbox)
  do not scroll up and down by one pixel anymore. The wheel over them scrolls the page.

## 0.32.0 (2026-12-25)

- An `AspectRatio` component in the Base UI components (`Phem\Ui\AspectRatio`): a box that keeps the
  ratio of its width to its height, for an image, a video or an `<iframe>`. Base UI has none, so it
  follows the Aspect Ratio of shadcn/ui: a native `<div>` with no controller. `ratio` is required:
  `<AspectRatio ratio={{ 16 / 9 }}>`. The box takes the width of its parent, and `ratio` gives the
  height with the CSS `aspect-ratio`. Its page has the examples square, portrait and RTL.
- A `Card` component in the Base UI components (`Phem\Ui\Card`): a box for related content, with
  `CardHeader`, `CardTitle`, `CardDescription`, `CardAction`, `CardContent` and `CardFooter`. Base UI
  has none, so it follows the Card of shadcn/ui: native `<div>` elements with no controller. `size` is
  `default` or `sm`. It sets `--card-spacing`, the space between the parts and around them, and a class
  sets another value: `[--card-spacing:--spacing(6)]`. An `<img>` that is the first or the last child
  touches the edges of the card. Its page has the examples small, spacing, edge to edge, image and
  RTL.
- An `Alert` component in the Base UI components (`Phem\Ui\Alert`): a message that calls for the
  attention of the user, with `AlertTitle`, `AlertDescription` and `AlertAction`. Base UI has none,
  so it follows the Alert of shadcn/ui: native `<div>` elements with no controller. `variant` is
  `default` or `destructive`. An `<svg>` directly in the alert is its icon: the title and the
  description go in a column next to it. The alert has `role="alert"`, so a screen reader reads it
  at once when it appears. Give it `role="status"` for a message that is not urgent. The action is
  in the top corner at the end of the line, so it goes to the left in a right-to-left text. Its page
  has the examples basic, destructive, action, status role, custom colors and RTL.
- The theme of the Base UI components (`assets/ui/theme.css`) has two new variables, `--card` and
  `--card-foreground`, with the names of shadcn/ui: the colors of an `Alert` and a `Card`. They give
  the classes `bg-card` and `text-card-foreground`.
- A `Textarea` component in the Base UI components (`Phem\Ui\Textarea`): a multi-line input that
  grows with its text. Base UI has none, so it follows the Textarea of shadcn/ui: a native
  `<textarea data-slot="textarea">`, with the colors and the states of `Input`. It is the control
  of its `Field`, and it takes `defaultValue`, `phem:bind` and `disabled`. Its page has the
  examples field, disabled, invalid, button and RTL. See "Names" in `docs/ui.md`.
- A `<textarea>` bound to an optional `Bound` prop (`?Bound $value = null`) can have its own text,
  as an `<input>` can have its own `value`:
  `<textarea phem:bind={{ value }}>{{ defaultValue }}</textarea>`. The text shows only when the tag
  of the component has no `phem:bind`. On any other bound `<textarea>`, a text is still error E033.
  See "Bind a Parent Property From a Child Component" in `docs/forms.md`.
- Fix: a bound `<textarea>` keeps a line break at the start of its value. The browser removed it,
  because HTML ignores a line break directly after the start tag.

## 0.31.0 (2026-12-23)

- A `Label` component in the Base UI components (`Phem\Ui\Label`): a label for a control outside a
  `Field`. Base UI has none, so it follows the Label of shadcn/ui: a native
  `<label data-slot="label">`, with the `id` of the control in `htmlFor` or with the control in it.
  It looks disabled with a disabled control directly in it, after a disabled control with the `peer` class, and
  in a parent with the `group` class and `data-disabled`. It shares its text classes with
  `FieldLabel` (`Style::LABEL`), and the HTML of `FieldLabel` does not change. Its page has the
  examples checkbox, sibling control, disabled, in a field and RTL. See "Names" in `docs/ui.md`.
- Fix: the fallback of an avatar with a delay (`phem-avatar`, and `Avatar` in the Base UI
  components) always shows after its delay. When the timer fired a little before the clock showed
  the full delay, the fallback stayed hidden. A fallback that connects later with its own
  `data-phem-avatar-delay` also shows now, after the delay from the connection of the controller.
- A `Spinner` component in the Base UI components (`Phem\Ui\Spinner`): a loading indicator. Base
  UI has none, so it follows the Spinner of shadcn/ui: one `<svg data-slot="spinner">` that turns,
  with `role="status"` and the name "Loading". It has the color of the text around it, and a
  `size-*` class changes its size. Next to a text that says what loads, give it
  `aria-hidden="true"`. Its page has the examples size, color, button, event, badge, input and
  RTL. Its icon is the new `SpinnerIcon`, and the spinners of `ComboboxClear`,
  `ComboboxChipRemove` and `ComboboxStatus` use this icon too: they are an `<svg>` now, not a
  `<span>` with a border. See "Names" in `docs/ui.md`.
- A `Kbd` component in the Base UI components (`Phem\Ui\Kbd`): a keyboard key, with `KbdGroup`
  for the keys of a shortcut. Base UI has none, so they follow the Kbd of shadcn/ui: a
  `<kbd data-slot="kbd">` with a muted background, and a `<kbd data-slot="kbd-group">` around the
  keys (`<KbdGroup><Kbd>Ctrl</Kbd><span>+</span><Kbd>K</Kbd></KbdGroup>`). A key takes no pointer
  events, so a click on a key in a `Button` clicks the button. Three things differ from shadcn:
  the radius is `rounded-control`, the text is `text-foreground` (the muted text is too faint on
  the muted background of the default theme), and a key and a group have the font of the text
  around them (`font-[family-name:inherit]`, not `font-sans`). There are no tooltip colors: a key
  keeps its colors in a `TooltipPopup`. Its page has the examples group, button, tooltip, input,
  icon and RTL. See "Names" in `docs/ui.md`.
- `phemc components` (and the `phem_component` tool of the MCP server) shows a description for
  two more kinds of props. A parameter of a function component takes the first sentence of its
  `@param` tag (`@param bool $disabled The user can't press the button.`). A prop that a class
  inherits from a parent class or a trait takes the docblock of the property there. The function
  components of `Phem\Ui` have these tags, so the Components pages of the docs website show a
  description below each of their props.
- `phemc search` (and the `phem_search` tool of the MCP server) also reads the descriptions of the
  props of a component, so a search for what a prop does finds the component.
- A `@param` tag with a callable type that names its parameters
  (`@param \Closure(string $value): void $onChange`) gives its type and its text to the right
  parameter (`$onChange`), in `phemc components` and in the language server.
- The Components pages of the docs website are easier to read. The heading, the paragraphs and
  the table of each example and of each part have space between them. The props table shows the
  description of a prop (the docblock of its property) on a line below the prop. A long group of
  `use function` imports is on lines that fit the code block. Each prop of a class
  component of `Phem\Ui` has a description (the docblock of its property), also in
  `phemc components <name>`, and the docblocks of these components are shorter.
- A `Badge` component in the Base UI components (`Phem\Ui\Badge`): a label for a status or a
  count. Base UI has none, so it follows the Badge of shadcn/ui: one
  `<span data-slot="badge" data-variant="…">` with the `variant` prop (`default`, `secondary`,
  `destructive`, `outline`). `tag="a"` with `href` renders a link with a hover color, in place of
  the `render` prop of shadcn (`<Badge tag="a" href="/orders" variant="outline">Orders</Badge>`).
  The radius is `rounded-control`: add `rounded-full` for a pill. The theme
  (`assets/ui/theme.css`) gets the shadcn variables `--secondary` and `--secondary-foreground`.
  Its page has the examples of shadcn: variants, icon, link, count, custom colors and RTL. See
  "Names" in `docs/ui.md`.

## 0.30.0 (2026-12-18)

- A `Calendar` in the Base UI components (`Phem\Ui\Calendar`), with the anatomy and the sizes of
  the Calendar of shadcn/ui (React DayPicker), and no JS dependency. The server renders the first
  months, and the browser does the rest: a click selects a day, and the buttons, the selects and
  the keys show the other months, with no request. A calendar with no handler of its own has no
  server handler at all. A day is a string (`2026-12-18`). It is a form component:
  `defaultSelected` is the first selection, `name` adds the hidden inputs of a form, and
  `phem:bind` links the selection to a state (a string for a day, a list for a range), which gets
  it with the next event. With `selected` and `onSelect`, the server owns the selection: a click
  shows the choice at once, calls the handler, and the render after it wins. `defaultMonth` is the
  first month. With `month` and `onMonth` (the parent owns the month), or with children (your own
  days), the server shows the months. Its props are `mode` (`single` or `range`), `months`,
  `captionLayout="dropdown"`, `showOutsideDays`, `fixedWeeks`, `showWeekNumber`, `weekStartsOn`,
  `required`, `min`, `max`, `disabled`, `modifiers` (`{booked: days}` gives the cells
  `data-booked`), `today` and `locale` (it needs the `intl` extension), and `--cell-size` sets the
  size of the days. Its parts (`CalendarMonths`, `CalendarNav`, `CalendarMonth`,
  `CalendarCaption`, `CalendarGrid`, `CalendarWeekdays`, `CalendarWeeks`, `CalendarWeek`,
  `CalendarDay`) and `MonthGrid::of()` write a custom month, for example a price under each day.
  It runs on the new `phem-calendar` controller (the `calendar` key of
  `assets/controllers.json`). Its values are `selected`, `mode`, `required`, `optimistic`, `min`,
  `max`, `weekStartsOn`, `month`, `today`, `disabled`, `modifiers`, `outsideDays`, `fixedWeeks`
  and `locale`. Its parts are `day`, `hiddenInput`, `from`, `to`, `month`, `weeks`, `weekNumber`,
  `title`, `grid`, `previous`, `next`, `monthSelect`, `yearSelect`, `monthName` and `yearName`,
  and it dispatches `phem-calendar:change` (`value`, `from`, `to`, `source`). With the `month`
  value, it builds the weeks of a new month from a copy of a week and of a day of the server
  render. It also gives the days the keyboard of React DayPicker: one tab stop, the arrow keys (a
  day, a week), Home and End (the ends of the week), PageUp and PageDown (a month, and a year
  with Shift). A move goes over the disabled days and stops at `min` and `max`. With no `month`
  value, it calls the `onCall` handler of its element with `{ day }` for a day that is not in the
  grid, and focuses the day when a render shows it. See "Select Days in a Calendar" in
  `docs/controllers.md`. The calendar is Gregorian only. Its page has the examples of shadcn:
  basic, range, month and year selector, presets, date and time picker, booked dates, custom cell
  size, week numbers and RTL. See "Names" in `docs/ui.md`.
- `$e->value()` gives the value of an event in the type that the handler expects
  (`Phem\EventValue`): `toString()` (a `UnicodeString` of symfony/string, so
  `$e->value()->toString()->trim()` works), `toInt()`, `toFloat()`, `toBool()` and `toDateTime()`
  (a `DateTimeImmutable` from the value of a `date`, `datetime-local`, `month`, `week` or `time`
  input, or from a format). An empty value gives the default (`toInt(default: 1)`), or `null` for
  `toDateTime()`, and `isEmpty()` tells it. A value that is not of the type throws
  `Phem\InvalidValue`, so the event gets a 400. For the text that a user types, `toIntOrNull()`,
  `toFloatOrNull()`, `toBoolOrNull()` and `toDateTimeOrNull()` give `null` and do not throw.
  `$e->value` stays the value as the browser sent it. `symfony/string` is now a requirement. See
  "Read the Value in a Type" in `docs/events.md`.

- New `Breadcrumb` component in `Phem\Ui`, with the anatomy of shadcn/ui: `BreadcrumbList`,
  `BreadcrumbItem`, `BreadcrumbLink`, `BreadcrumbPage`, `BreadcrumbSeparator` and
  `BreadcrumbEllipsis`. It renders native elements and needs no controller. A `MenuTrigger` in a
  `Breadcrumb` has the look of a link of the breadcrumb, for a dropdown of levels. The new
  `DotsIcon` is the icon of the ellipsis. See "Names" in `docs/ui.md`.
- The items of a `Menu` of `Phem\Ui` start on the right in a right-to-left text (`dir="rtl"`):
  the padding and the alignment of `MenuItem`, `MenuLinkItem`, `MenuCheckboxItem`, `MenuRadioItem`
  and `MenuSubmenuTrigger` follow the direction of the text, in a `Menubar` too, and the caret of
  a `MenuSubmenuTrigger` points to the left. See "Right-to-Left Text" in `docs/ui.md`.
- A `Skeleton` component in the Base UI components (`Phem\Ui\Skeleton`): a placeholder that
  shows while content loads, for example in the fallback of a `<Suspense>`. Base UI has none, so
  it follows the Skeleton of shadcn/ui: one `<div data-slot="skeleton">` with
  `animate-pulse rounded-control bg-muted`, sized with `className`
  (`<Skeleton className="h-4 w-[250px]" />`, or `size-12 rounded-full` for an avatar). Unlike
  shadcn/ui, the pulse stops for a user who prefers reduced motion (`motion-reduce:animate-none`).
  Its page has the examples of shadcn: avatar, card, text, form, table and RTL. See "Show a
  Skeleton While Content Loads" in `docs/ui.md`.
- A `Carousel` in the Base UI components (`Phem\Ui\Carousel`), with the anatomy of shadcn/ui:
  `CarouselContent`, `CarouselItem`, `CarouselPrevious` and `CarouselNext`, plus `CarouselCurrent`
  and `CarouselCount` for a "Slide 2 of 5" status. It runs on the new `phem-carousel` controller
  (the `carousel` key of `assets/controllers.json`), which replaces Embla and adds no JS
  dependency: the slides sit in a native scroll container with CSS scroll snap, and the controller
  adds the buttons, the arrow keys, a mouse drag, the selected slide and an autoplay. Its values
  are `index`, `orientation`, `align`, `loop` and `autoplay`, and it dispatches
  `phem-carousel:select` (`index`, `count`, `source`). Embla's options become props
  (`align={{ Align.Start }}`, `loop`, `autoplay={{ 2000 }}`, `index={{ 2 }}`, `dir="rtl"`), and the
  space between the slides is the `--carousel-gap` variable. Unlike Embla, `loop` wraps around
  (the last slide scrolls back to the first) instead of looping endlessly, a vertical carousel
  scrolls with the wheel, and there are no plugins. Its page has the examples of shadcn: sizes,
  spacing, orientation, options, API, autoplay and RTL. See "Scroll Through Slides in a Carousel"
  in `docs/controllers.md`.

## 0.29.0 (2026-12-18)

- A built-in `<Image>` (`Phem\Image`) renders an `<img>` with everything a fast page needs (#68).
  For an AssetMapper asset (`src="images/hero.jpg"`), Phem reads the `width` and `height` from the
  file (cached in the `cache.phem.images` pool, and swapped for a JPEG that its EXIF orientation
  turns sideways), so the page doesn't shift when the image loads; a URL needs both sizes. The URL
  of an asset is the URL of `asset()` when symfony/asset is installed. Every image gets
  `loading="lazy"` and `decoding="async"`. With `priority`, the image loads eagerly with
  `fetchpriority="high"`, and a `<link rel="preload" as="image">` goes in the page's `<head>`, its
  `Link` header and the `103 Early Hints` of its route. Set `phem.images.url` to a URL template of a
  CDN or an image server (`/cdn-cgi/image/width={width},quality={quality},format=auto{src}`), or
  `phem.images.urls` to your own `Phem\Image\ImageUrls` service, and each image also gets a `srcset`
  and a `sizes` from its `layout` (`constrained`, `fixed` or `full-width`, see `Phem\ImageLayout`),
  with `phem.images.widths` and `phem.images.quality`. An SVG gets no `srcset`, and a `data:` image
  no preload. phemc compiles the tag to an `<img>` in the template of its parent, and reports a
  missing `src` or `alt` (E011), a `layout` that doesn't exist (E018), and a literal URL without
  both sizes, a size that isn't a positive integer, a quoted `priority`, a prop with no value, or
  children (E032).
- `#[On]` updates other components of the page after a handler (#67). A handler dispatches a
  domain event, with the Symfony EventDispatcher or a Messenger bus, and each component of the
  page with `#[On(CartChanged::class)]` hears it in the same request: the method runs, then the
  component renders again, and the answer morphs all of them. `#[On]` on a class component with a
  `mount()` and no `#[State]` renders it again. A listener gets the event by its type, and
  services, `Reply` and the handler middleware work as for a handler. Phem hears an instance of
  the class or interface, or an EventDispatcher event name (`#[On('cart.cleared')]`), only while
  a handler or a listener of an event runs, after the commit of `#[Transactional]`: a handler
  that throws drops its events. Phem decorates the `event_dispatcher` service, and each Messenger
  bus gets a middleware after `dispatch_after_current_bus`; a message that a transport sends to a
  worker is not heard. A listener parameter with a union type gets the event too. A listener that
  dispatches an event starts the next round, and more than 10 rounds throw a `LogicException`.
  The tester has `hear($event)` for a `mount()` test. A wrong `#[On]` (a private or static
  method, `#[Streamed]`, an empty event, a class-level `#[On]` on a component with state or on a
  function) fails when the container builds.

## 0.28.0 (2026-12-17)

- A handler with `#[Streamed]` sends its output to the browser while it runs (#56). Each
  `$reply->stream->append('answer', $text)` (or `replace()`, or a `Node` for markup) goes at once
  to the `phem:stream="answer"` element of the handler's component, and the event's answer morphs
  the page at the end, as for any handler (each element that got a chunk shows its server render
  again). The response is a `text/event-stream`; an error after a chunk gives the elements their
  old content back and shows the usual error. An event with files streams too. The session stays
  open (and locked, with PHP's file sessions) until the stream ends.
  `data-phem-timeout-value` counts the time between two chunks for such an event. A
  `phem:cancel={{ ask }}` button stops the stream in the browser, with no request: the next
  `append()` throws `Phem\StreamClosed`, which the handler can catch to keep a partial result.
  The browser dispatches `phem:chunk` on each element that gets a chunk, so `chunk` is a reserved
  browser event name now. The tester has `assertStreamed()`, `assertNotStreamed()` and
  `closeStreamAfter()`. phemc checks the name of `phem:stream` (E032).
- Hot reload in debug mode: save a `.phem` file, and the open pages update with their state. An
  open panel stays open, typed text stays, and a counter keeps its count. `phemc watch` serves a
  small Server-Sent Events stream (`--hot`, `--hot-url`, `--no-hot`), and the pages render again
  with their state after each build. A change of the `Document` morphs the body around `<Root>`
  and keeps what scripts added (an open modal route, the web debug toolbar), a stylesheet swaps
  with no flash, and a JavaScript change loads the page again. The tabs share one connection. A
  state that doesn't fit the changed class loads the page, and the console says why. The
  `hot_reload` option (default `true`) turns it off; without the kernel's debug mode it's always
  off. See `docs/hot-reload.md`.
- `phemc watch` now also watches `.php` and `.twig` files (in the source dir and `--code` dirs,
  default `templates/`) and the asset dirs (`--assets`, default `assets/` and `var/tailwind/`).
  A `.php` or `.twig` change restarts `--exec` once a build has passed, so FrankenPHP's workers
  get the new classes. `--no-hot` refuses `--hot`, `--hot-url`, `--assets` and `--code`.
- A component inside a keyed element (`<li key={{ todo.id }}><TodoTimer /></li>`), or in the
  markup or the slot of a keyed component tag (`<TodoRow key={{ todo.id }} />`), now keeps its
  state with its item. Its fiber id came from its position, so when an earlier item went away, it
  took the state of the component before it, and the morph moved its element into another item
  (the focus went with it). Its fiber id now has the key of the item and the place of the keyed
  element, so two lists with the same keys stay apart. phemc emits
  `{% do phem_key_scope(key, site) %}` in a keyed element that can render a component: run
  `phemc build` again. A `key` inside a spread array keys the element, but opens no scope.
- New `Table` and `Pagination` components in `Phem\Ui`, for a list that the server sorts, searches
  and pages with `#[State, Url]` state. A `TableHead` with a `sortKey` sorts with the `onSort`
  handler of its `Table`, and `Pagination` calls `onPage` with the page of the clicked button.
  `Phem\Ui\Sort` parses a sort from the URL against the keys that the query accepts, and
  `Phem\Ui\PageRange` gives the pages to show. See "Build a Data Table" in `docs/ui.md`.
- `CheckboxGroup` of `Phem\Ui` binds a list state with `phem:bind`: a parent checkbox in the head
  of a table selects its rows. The `phem-checkbox-group` controller has an `input` target for it:
  a hidden `<select multiple>` that it keeps in sync with the checked items, and that sets the
  items after the morph of an event.
- `mount()` now sees the `#[Url]` values of the first render. Phem read the query string after
  `mount()`, so a component that loads its data in `mount()` loaded page 1 for `?page=3`. Phem
  now reads it before `mount()` too, and again after it, so a value from the URL still wins over
  a value that `mount()` sets.

## 0.27.0 (2026-12-16)

- Fix: a click on an element under `phem-confirm` before its lazy controller loaded sent the event
  with no question. Now the event waits for the controller, and it asks when it connects. If the
  controller doesn't connect within 5 seconds (for example, `confirm` isn't enabled in
  `assets/controllers.json`), the browser logs an error and `window.confirm()` asks with the
  `message` value. An `onVisible` or `onPoll` event under a `phem-confirm` that didn't connect yet
  is dropped, as if the user said no, and the browser logs an error when the controller doesn't
  connect within 5 seconds.
- An HTTP exception from the `mount()` of a child component, such as a `NotFoundHttpException`,
  now gives its status, as from the `mount()` of the page. Twig wrapped it in a `RuntimeError`, so
  the response was a 500. This applies to the page request, to an event (a refresh that a child
  can't render now loads the page again), and to `visit()` and `mount()` in the tests. A
  `<Suspense>` boundary that streams renders after the response started, so it keeps the `200`.
- With no `--src`, `phemc check <file>` and the `phem_check` tool of `phemc mcp` compile a file
  with the source root of `autoload.psr-4` in `composer.json` (or `src`) that has it (the outer
  one, when one dir is in another), else with `src`. An app with one source root for each kernel
  (`"Admin\\": "apps/admin/src/"`) got a false E010 for each component of a root that is not
  `src`. `phemc components`, `phemc examples`, `phemc search`, `phemc docs` and the lists of
  `phemc mcp` read all the PSR-4 dirs with `.phem` files. With no `sourceDir`, the language
  server checks each of these dirs as a build of its own. `--src` and `sourceDir` still give one
  source root. Open Compiled Template and Open Compiled PHP check the source path of the build
  output, so a file of another source root with the same path gets an error, not the output of
  the other file. The Claude Code plugin (0.3.0) no longer sends `sourceDir: src` to the language
  server.
- The close of a `phem:modal` route gives the page under the modal its `<Head>` tags back, also
  while the dialog fades out. Before, the `<Head>` tags of the page in the modal still counted
  during the fade: its `<title>` and `<meta>` tags won over the same tags of the page with the same
  depth or a larger one, and its other tags (a `<link>`, or a `<meta>` that only the modal page
  had) stayed in `<head>`. So the tab kept the title of the modal. Fixes #48.

## 0.26.0 (2026-12-13)

- **Breaking** phemc compiles a component tag to `{% phem_component %}` /
  `{% endphem_component %}`, not `{% component %}`. Symfony UX TwigComponent has a `component`
  tag too, and Twig keeps only the last one, so an app with both packages broke. Change
  `{% component ... %}` to `{% phem_component ... %}` in your plain Twig templates, and run
  `phemc build` again: Twig can't parse the templates of an older build.
- **Breaking** Symfony's `#[Cache]` with `public: true`, `smaxage` or `target` on a page is now an
  error (E070). A shared cache kept the state of one visitor, bound to their session, and served
  it to the next one, with none of the checks of Phem's `#[Cache]`. A page that phemc doesn't
  check throws a `LogicException` in debug mode, and in production Phem logs an error and drops
  the attribute. Use Phem's `#[Cache(maxAge: ...)]`, or keep the private directives (`maxage`,
  `etag`, `lastModified`, `vary`).
- **Breaking** Phem's `#[Cache]` and Symfony's `#[Cache]` on one page is now an error (E071), and
  the page refuses Symfony's attribute when it runs, as for E070. Phem's `#[Cache]` sets the whole
  `Cache-Control` header, so Symfony's directives were lost with no message. Keep one of them.

## 0.25.0 (2026-12-13)

- **Breaking** A draft object of `#[State]` that keeps objects in an array
  (`/** @var list<LineDraft> */ public array $lines`) now fails with a `LogicException` when the
  next event would not get the same objects back: no `@var` tag or no docblock parser (the items
  came back as arrays), another class or a subclass in the list, an interface with no
  `#[DiscriminatorMap]`, or an object in an array shape. Before, this lost the objects with no
  error: `#[Assert\Valid]` found no object, so the items were not validated, and a bound date
  stayed a string. Phem restores the state once for each layout of the objects to check it. Add
  the `@var list<...>` tag and install `symfony/property-info`, `phpstan/phpdoc-parser` and
  `phpdocumentor/type-resolver` (or `phpdocumentor/reflection-docblock`) with `composer require`.
  The docs now show the bound path of an item (`draft.lines[i].qty`) and its error.
- `Validation::without($path)` drops the touched fields and the errors of a field and of all the
  fields under it (`draft.lines` or `draft.lines[0]`), for a handler that removes an item of a list:
  `$this->validation = $this->validation->without('draft.lines');`.
- **Breaking** `Reply::toast()` is replaced by the `Reply::$toast` property, with a method for
  each toast type, as `Phem\Toasts` has. `$reply->toast('Saved', ToastType::Success)` becomes
  `$reply->toast->success('Saved')`, and `$reply->toast('Saved')` (no type) becomes
  `$reply->toast->show('Saved')`. `show()` still takes a `ToastType` for a type in a variable.
- **Breaking** `PageStreams::toast()` is replaced by the `PageStreams::$toast` property
  (`Phem\Stream\PageToasts`), with the same methods and `toSender`. Each method returns the
  streams, so the chain goes on:
  `$streams->toPage(BoardPage::class)->refresh()->toast('Task moved', ToastType::Success, title: 'Board')`
  becomes `$streams->toPage(BoardPage::class)->refresh()->toast->success('Task moved', title: 'Board')`.
- `Toasts::info()`, `success()`, `warning()` and `error()` take all the options of `show()`, in
  the same order: the duration, the title, the `id`, the `action`, the `data`, the `anchor` and
  the `viewport`. Before, they took only the duration and the title.

## 0.24.2 (2026-12-11)

- A click on the trigger of a menu or a popover that just opened on hover (`openOnHover`) no
  longer closes it. When the pointer rested on the trigger for the `delay`, the menu opened, and
  the click right after closed it again, also in a menubar with no other menu open. Now a press
  or a click within 500 ms of the hover open keeps the menu or the popover open, as the
  `stickIfOpen` of Base UI. A later one closes it. The click also stops a close that the
  pointer started when it left before the click (with a `closeDelay`).
- A menu or a popover with `openOnHover` that a press or a click on its trigger opened (or kept
  open) stays open when the pointer leaves it, as in Base UI. Before, it closed after the
  `closeDelay`, as if the hover had opened it. A menu that the hover or a key opened still
  closes when the pointer leaves.

## 0.24.1 (2026-12-11)

- A morph no longer slows down with the number of menus, dialogs, popovers and tooltips on the
  page. Each of these controllers added its own listeners of the morph events on `document`, and
  each listener ran for each morphed element and attribute of the page. Now one listener of the
  document for each morph event finds the controller of a detached trigger, with one `closest()`
  for each kind of trigger, and the other controllers add no listener of the document. On a
  board with 68 cards (`make bench-browser`), the longest frame of a move goes from about 1.5 s
  to 170 ms.
- The browser that sent an event sends no refresh for its own push of the components on the
  way to the handler. When a handler refreshes its page, or a component that the event rendered
  on the way to the handler (`Streams::toPage()->refresh()`, `Streams::toComponent()->refresh()`,
  `#[Broadcast]` on a handler, or `#[Broadcast(on: ...)]` after a flush in the handler), the
  event renders it with all the components in it, as the refresh would. Before, the browser sent
  the refresh when the event kept a child component, so it waited for a second request and a
  second morph. Another refreshed component of the page, a refresh of an element id, and a
  refresh after the handlers still go through the browser.
- `make bench-browser` runs the browser benchmarks (`e2e/tests/Bench/`) in Chromium. `BoardBench`
  measures the move of a card on a board with many menus and dialogs: the event requests, the
  morph events, the long animation frames and the time until the page is done.

## 0.24.0 (2026-12-11)

- A click on the trigger of `phem-select` in an iframe (the previews of the docs website) does
  not select the item under the pointer. After the popup opens in the top layer, Chromium gives
  the release in the iframe the client position of the top page, so the click looked like a
  drag from the trigger. The controller now measures the drag with the screen position.
- The `--transform-origin` of a positioned popup (`phem-combobox`, `phem-menu`,
  `phem-popover`, `phem-tooltip` and the others of `phem_position.js`) is the center of the
  anchor, also for a popup with `align` `start` or `end` and no arrow, as in Base UI. It stays
  `arrowPadding` px from the corners of the popup. Before, such a popup grew from its aligned
  corner: the popup of `phem-combobox` came from its left corner.
- **Breaking** The element id of a feed item has the short name of the item class and a hash of
  its full name: `phem12c0dd1e70d1-messages-Message-da6187-3`, not
  `phem12c0dd1e70d1-messages-3`. Two items of different classes with the same identifier had
  the same id, so one item replaced the other. A Doctrine proxy of an entity gets the id of the
  entity. Change the selectors and the tests that use the old id.
- A `#[Url]` value or a bound value that the state cannot keep is ignored, as a value that does
  not fit the type: a text that is not valid UTF-8 (`?q=%FF`), an infinite float
  (`?min=1e999`), and an array with such a value. Before, the request failed with a 500 error.
- A value of a style object (`style={{ {top: value} }}`) with a CSS comment, a control
  character or a backslash that is not a hex escape is left out. The browser reads
  `red\" ; position: fixed` as two declarations, so a value of the user could add a
  declaration. A hex escape stays (`{'--icon': '"\f101"'}`).
- Phem finds its markers (`data-phem-c`, `data-phem-on-*`, `id`) only in the attribute names of
  a tag, not in the text or the attribute values. Before, a push with the text
  `data-phem-bind` (a chat message) failed, and an `id=` text in an attribute value of a feed
  item failed as an item with its own id.
- A state that does not fit the class of its component after a deploy (for example a value of
  an enum case that you removed) loads the page again with a 409, as a state with an old
  signature. Phem logs a warning with the cause. Before, the event failed with a 500 error, or
  an error boundary showed its fallback.
- The quota of the chunked uploads (`upload_dir_max_size`) counts the bytes that the uploads in
  progress wrote, not their declared size. Each upload still counts at least one chunk. So
  uploads that start and send no bytes do not fill the quota for a long time. Each chunk checks
  the quota too: a chunk that goes over it gets a 507, so uploads that start at the same time
  cannot fill the disk over the quota.
- The new `upload_rate_limiter` option gives the name of a `framework.rate_limiter` limiter. It
  limits the chunked uploads that each client IP starts. A start over the limit gets a 429.
  Only the start counts, not each chunk.
- A push to a standalone Mercure hub waits 2 seconds at most. Before, a hub that did not answer
  kept the request of the user (and its worker) for the timeout of the HTTP client. Phem logs
  the error, and the push is lost.
- The topics of a prefetched link go last in the Mercure cookie, in the place of the oldest
  topics, and the next prefetch takes their place. Turbo can show the prefetched page with no
  new request, so its topics always fit. Before, the prefetches of many links pushed the topics
  of the open tabs out of the cookie, and these tabs got no more updates after a reconnection.
- The browser sends no event while the page leaves after a redirect of an event, also an event
  that waited in the queue for the event that redirected. Before, a second click on the button
  during the load of the next page ran the handler again (a second order). A redirect to
  another site keeps the events off until the browser leaves. When the page stays (the redirect
  is a file download, a `turbo:before-visit` listener cancels the visit, or a morph refresh of
  Turbo keeps the page), its events and its `data-phem-guard` work again.
- An event waits 30 seconds at most for the answer of the server. After this time, the event
  fails with `phem:error`, and the next events of the page run. The browser does not try it
  again, because the server can still run the handler. The new `data-phem-timeout-value` of
  `<Root>` changes the time in milliseconds (`0` for no limit). An event with files has no
  limit.
- A `Retry-After` of more than 30 seconds (a maintenance page) fails the event at once. Before,
  the queue of the page waited for the full time.
- `onKeyDown` and `onKeyUp` send no key while an input method composes a word (Japanese,
  Chinese, Korean). Before, the Enter that chose a word sent the message.
- The new `phem:drop` browser event tells that an event is not sent: a listener dropped a held
  event, or the element left the page while its event waited (a debounce). The
  `phem:before-queue` detail has the new `drop()` function: call it when the user says no.
  `phem-confirm` calls it, so `phem-optimistic` reverts its change at once when the user says
  no. Before, the change stayed until the next render.
- `phem-select` with `data-phem-select-markup` does not fail for a value with no item.
- `phem-slider` and `phem-number-field` follow one pointer. A second finger does not start a
  second drag, and its moves do not change the value.
- The number format of `phem-slider` and `phem-number-field`, the client filter of
  `phem-combobox` and `phem-menu`, and `phem-time` accept a Symfony locale (`pt_BR`). A locale
  or a number format option that `Intl` refuses gives the language of the browser and an error
  in the console. Before, the controller failed.
- A built-in controller that did not connect completely does not fail in its `disconnect()`.
- `phemc` reports an unclosed heredoc for `<<<"EOT` or `<<<'EOT` with no closing quote at the
  end of a file. Before, the compiler stopped with a panic.

## 0.23.3 (2026-12-10)

- `mount()` in the tests finds each entity prop again by its identifier before each event (also
  the entities of an array or a `Collection` prop), and loads the signed-in user again with the
  user provider of their firewall, as a request does. The reset of the services before each event
  clears the Doctrine entity managers, so a handler that saved an entity related to a prop failed
  with an `ORMInvalidArgumentException` (cascade persist), and a voter that compares users with
  `===` denied the access. A `firewall:` that the app does not have now fails at the first event.

## 0.23.0 (2026-12-10)

- **Breaking** The toasts of a page-load redirect (a `mount()` that returns a `RedirectTo`) wait
  in the flash bag of Symfony, not in a session attribute of Phem (`_phem_flash`). The other
  browser events of the redirect (an announcement, a custom event) stay in a session attribute
  (`_phem_events`), so `app.flashes` never lists them, and they are dropped after 60 seconds,
  as before. A preload of a `phem:prefetch="mount"` link does not take them. So the toasts and the flashes meet in
  both directions:
  - A Phem page shows the flashes of the `info`, `success`, `warning` and `error` types as
    toasts: an `addFlash()` of a controller, an authenticator or a listener before a redirect to
    the page. A flash is a message, or an array with the options of a toast. The new
    `toast.flashes` option maps other flash types to a toast type (`notice: info`). Phem leaves
    the other types for Twig, and it takes its flashes after the render. Fixes #20.
  - A Twig page shows the toasts of a Phem `mount()` redirect with `app.flashes`.
    `Phem\Toast` is a string of its message (`{{ message }}`). Before, the string had the type
    and the title.
  - A handler that redirects to a URL of the app that is not a page (`RedirectResponse`) puts
    its toasts in the flash bag, so the Twig page shows them, and drops its other events.
    Before, they were lost. A relative URL with no leading slash counts as a page.
  - A toast that a service adds with `addFlash()` during an event of the user shows in the
    answer of the event. A poll, a refresh and a `<Suspense>` load leave the flashes for the
    next page.
  - A new response listener sets the `phem_flash` cookie when the flash bag has a toast, so a
    page still reads the session only when a toast waits, or when the request started the
    session. A toast no longer expires after 60 seconds: after the cookie expires, it waits in
    the flash bag as any flash does.
- The toasts of a `mount()` that renders (no redirect) show on the page when it loads, in
  `data-phem-flash`, and `ComponentTester` sees them after `visit()`. Before, they were lost. A
  page with `#[Cache]` shows none.
- An image submit button (`<input type="image" name="go">`) sends `go.x` and `go.y` in the
  fields of the form, as `new FormData(form, submitter)` does in the browser, in the events of
  `ComponentTester` too. Before, the tester sent `go` with the value of the button.
- **Breaking** A `form_login` or `json_login` whose `check_path` is a page (its path, its route
  name or its class) now fails when the routes load. The firewall took each event of the page
  as a login attempt, and the event failed with a 400. The error names the firewall, the page and
  the fixes: give `check_path` a route of its own, or set `form_only: true` on a `form_login`.
  Fixes #14.
- `ComponentTester::submit()` sends a form with no `onSubmit` handler to its `action` with its
  `method`, as a browser does: the fields, the submitter and the hidden inputs (`_csrf_token`) go
  in the query of a `GET` or the body of a `POST`, and the files only with
  `multipart/form-data`. It returns the next page, so `->submit('form', [...])->followRedirect()`
  tests a Symfony `form_login`. A `click()` on the submit button of such a form does the same.
  As in the browser, a required field with no value fails the test (unless `novalidate` or
  `formnovalidate`), `enctype="text/plain"` sends one line per field, a form that is not
  multipart sends the name of each file, and the line breaks go as CRLF. Before, the test failed
  with "The form has no onSubmit handler". The security docs show `form_login` as the login of a
  Phem app. Fixes #15.
- `agent.subscribe()` gives a person's click on a controller with a bound input (a switch, a
  radio group, a select…) the person's source, such as `mouse`. Before, the `input` and `change`
  events that the controller sends on its bound input turned the source into `programmatic`. A
  component whose controller joins the bridge after `subscribe()` (a lazy controller that connects
  after the page loaded) now reports its first change too: before, the bridge only learned its
  state in that change, and the change was lost.
- Add the `#[MapDetail]` attribute: it maps the detail of a `phem:call` event (`onCall`) to a
  typed object with the Serializer, and checks it with the Validator, as `#[MapForm]` does for a
  form. A detail that is not valid stops the handler with a 400, and the log and the profiler
  show the violations.
- A pointer click on the `<label>` of a `phem-radio-group` radio, on the `label` part of a
  `phem-select`, or on the `<label>` of the parent checkbox of a `phem-checkbox-group` focuses the
  radio, the trigger or the parent without the focus ring, as a click on the element itself (in
  browsers that support the `focusVisible` option of `focus()`). The element matched
  `:focus-visible` when the page had no focus before the click. A click with no pointer (a key, a
  screen reader or a script) keeps the ring, as for `phem-toggle` (#27).
- A handler parameter with `#[MapUploadedFile]` (`Phem\Attribute\MapUploadedFile`) gets the
  files of the event, validated against the constraints of the attribute: a flat list for an
  `array` parameter, one `UploadedFile` for an `UploadedFile` parameter. The `name` option takes
  the name of the input (`doc[file]`); a drop or a paste gives all its files. When a file is not
  valid, the handler does not run, and the error goes to the `Validation` of the component with
  the `#[MapForm]` errors, or to an error toast. Fixes #19.
- **Breaking** (internal names): `MapFormMiddleware` is now `MappedArgumentsMiddleware` and
  `MapFormValueResolver` is now `MappedArgumentValueResolver`; their service ids changed
  (`phem.handler_middleware.mapped_arguments`, `phem.argument_resolver.mapped`). A Symfony
  `#[MapRequestPayload]`, `#[MapQueryString]` or `#[MapUploadedFile]` on a handler parameter now
  throws a `LogicException` that names the Phem attribute.
- `mount()` and `visit()` take a `user:` argument (and `firewall:`, default `main`) to sign a
  user in, as `KernelBrowser::loginUser()`. `#[IsGranted]` on a handler, `#[CurrentUser]` and
  the voters see the user in the first render and in each event. Each mounted component keeps its
  own user, as its own browser would: a handler that calls `Security::login()` or
  `Security::logout()` changes the user of that component only, and a component mounted without
  `user:` is anonymous. Before, the reset of the services before each event removed the token, so
  each protected handler was denied for every user. Fixes #24.
- The `mount()` of a class component gets its parameters as a handler or a function page: the
  `Request`, services, `#[Autowire]`, `#[CurrentUser]` and the other value resolvers of Symfony.
  A page that needs the user in `mount()` no longer injects `Security` or `RequestStack` in its
  constructor: `public function mount(#[CurrentUser] User $user): void`. During an event, the
  `Request` is the event request. Route values stay in `#[Path]` properties: a `mount()` parameter
  with the name of a route value does not get it. A `mount()` with no parameters is called as
  before. Fixes #16.
- A handler that a class component inherits from a parent class gets its services. Phem looked
  for the services of the parent class, so the event failed with "requires the argument".

## 0.22.1 (2026-12-09)

- A `Select` (`phem-select`) or a `RadioGroup` (`phem-radio-group`) bound with `phem:bind` sends
  a choice of the value that it had in the first render of the page. The controller kept the
  `value` attribute of its input, so after another choice the browser saw the first value as
  unchanged and did not send it: a `live` filter stayed on "Cache" when the user chose "Any"
  again. A bound input now gets the value of each server render, and a value that the server does not
  take goes back to the server value, in the input and in the component. An input with no
  `phem:bind` keeps the value of the client. Fixes #28.

- A pointer click on the `<label>` of a `phem-toggle` switch or checkbox focuses it without the
  focus ring, as a click on the element itself (in browsers that support the `focusVisible` option
  of `focus()`). The element matched `:focus-visible` when the page had no focus before the click.
  A label click with no pointer (a key, a screen reader or a script) keeps the ring. Fixes #27.

- `phem-menu`: a menu that opened on hover no longer gives the focus back to its trigger when
  the pointer leaves it. The focus goes to the body, as in Base UI, so the trigger shows no
  focus ring after a mouse-only use. Escape, the keys and a submenu still return the focus to
  the trigger (#26).

## 0.22.0 (2026-12-08)

- A page gets a request header in a `#[Header]` property: `#[Header('Save-Data')] public bool
  $saveData = false;`. A `bool` property is true when the request has the header, and a `string`
  or `?string` property gets its value, or keeps its default (the property needs one). The
  property can be the subject of `#[IsGranted]`. Phem reads the header again in each event of
  the page, and adds the header to the `Vary` header of the response. A page in a `phem:modal`
  reads the modal header with `#[Header(Header::MODAL)] public bool $modal = false;`, with no
  `RequestStack` and no `Vary: X-Phem-Modal` by hand. See [Pages](docs/pages.md#read-request-headers).

- `phem:stop`, `phem:prevent`, `phem:lock`, `phem:scroll-into-view`, `phem:announce`,
  `phem:modal` and `phem:live` with a value other than `true` (`phem:announce={{ false }}`)
  render no attribute, as in a spread. They rendered `data-phem-announce="false"`, and the
  browser turned the directive on. With `true`, they render the bare attribute
  (`data-phem-announce`, was `data-phem-announce="true"`). Fixes #13.

- The trigger of a submenu in a context menu gets `role="menuitem"`, its `tabindex` and its
  `data-disabled`, and the popup of the submenu gets `data-nested`, as in a menu. With lazy
  controllers (the default), `phem-menu` loads before `phem-context-menu`, so the submenu
  connected before the menu around it and rendered as a root menu. A menu now renders again the
  submenus in its popup when it connects. When a menu loses its controller and stays in the page
  (a morph removes its `data-controller`), its submenus render again as root menus.

## 0.21.2 (2026-12-08)

- Go to definition of the language server works on the built-in Twig filters, functions and
  tests: it opens their `new TwigFilter()` declaration in `vendor/` (`{{ s|upper }}` opens
  Twig's `CoreExtension`, `path()` opens Symfony's `RoutingExtension`). The language server also
  reads the `getFilters()`, `getFunctions()` and `getTests()` extensions of the app: their items
  complete, show their signature (also with a method of a runtime class or of a parent class), and
  go to their declaration. See [Editors](docs/editors.md#what-the-language-server-does).

## 0.21.1 (2026-12-07)

- The default of `phem.cache.souin.url` is `http://localhost:2019/souin-api/souin`, the Caddy
  admin endpoint. Caddy's cache-handler serves the Souin API there, not on the site, so the old
  default `http://localhost/souin-api/souin` reached PHP, and each purge failed with a 404. Remove
  the old URL from the config of an app, or set the URL of the admin endpoint.

## 0.21.0 (2026-12-07)

- A redirect of a handler of a page in a `phem:modal` to the page under the modal (the same path,
  with no query or the same query) closes the modal, as Back does. The page under keeps its state
  and its query, shows the toasts of the handler, and renders again. A "Save and close" button returns a `RedirectTo` to the list,
  and it works in the modal and on the full page.

- A press in a `<dialog>` or a popover inside a `phem-sortable` item (an open alert dialog, a menu)
  no longer starts a drag of the item.

- A `phem-toast` element with a fixed position is a manual popover in the top layer: its toasts
  show above every `z-index` and above a modal `<dialog>` that opens later, and their timers keep
  running while the dialog is open. A `phem-toast` element in the open modal dialog takes the
  toasts of an element with the same name outside it, so the user can dismiss them without
  closing the dialog; the element outside stays under the dialog and pauses its timers. An element
  in a closed dialog takes no toasts. A click on a toast above a modal dialog does not close a
  `phem-dialog` or a `phem:modal` (its backdrop is under the toast). An element that you place
  yourself needs a value for each side, because the popover styles set `inset: 0` and
  `margin: auto`: an element that they would move stays out of the top layer, with a console
  warning. The element becomes a popover when its position is fixed, also when its styles load
  after its connect. `phem.css` removes the popover look only on an element with no `class`; the
  Base UI `ToastViewport` removes it with its classes.

- `Select` has a `live` prop: with `phem:bind`, each choice sends the value to the state right
  away, as `phem:live` on a field. A bound `Select` that filters a list no longer waits for the
  next event.

- `Feed::delete()` works after the handler removes the entity: the feed keeps the identifier of
  the item of the event, and of a deleted item, when it gets them. Before, the response failed
  with "Phem cannot identify it" for an entity with a generated id, because Doctrine clears the
  id at the flush of the removal. A push (`->feed()->delete()`) still reads the identifier at
  once: push it before the removal.

- A bound date field whose `type` comes from a spread, such as
  `<FieldControl type="date" phem:bind={{ dueAt }} />`, renders the date in the format of its
  type (`2027-03-15`). Before, it rendered the full date and time, and the browser showed an
  empty field after each update of the server.

## 0.20.0 (2026-12-07)

- **Breaking** The `phem` controller keeps the state of the page and its signature in memory: it
  reads the `data-phem-state-value` and `data-phem-signature-value` attributes of the root when
  the page starts, then removes them. Code that reads these attributes from the live DOM gets
  `null` after the page starts. An event does not write the new state or signature to the DOM.
  The snapshot of the Turbo cache gets the attributes back, so the Back button restores the page
  with its state.

- The agent bridge reports, undoes and stages changes, and a model on the server can use it:
  `agent.subscribe()` gives the changes of the page that the agent did not make (a person, the
  server) with their old and new state and their source, `createHistory()` records the changes and
  puts them back (`undo()`, `seek()`, `undoSource("agent")`), and `stageChanges()` runs the steps of
  an agent as staged changes (`data-agent-staged`) that `commit()` keeps and `revert()` puts back (a
  component whose revert fails stays staged, and one that the person changed keeps the person's
  change). A person's change while the agent waits keeps the person's source, the server's answer to
  a person's event and a push (a Turbo Stream) have the source `server`, an undo only records what
  an action can put back (a native radio goes back by checking the old one, a multiple combobox with
  a `toggle` of each item), `undoSource()` skips a change only when the person changed the same
  keys, `seek()` rejects an index below -1, a key that goes away (the error of a valid field) is
  `null` in `changed`, and a component with an `id` keeps its ref when a morph replaces it (with the
  same kind and label). `act()` takes an `onChange` listener for the changes of its call, and
  `agent.actionsOf(ref)` gives the actions of a component. `serveTools()` runs the tool calls that a
  handler sends with `Phem\Agent\PageTools::call()` (the `agent-tools` browser event), and sends the
  results to the `onCall` handler of the component (its root, an element in it, else the closest one
  around it), where `PageTools::results()` reads them. `PageTools::definitions()` gives the tools to
  the model.
- `act()` of the agent bridge also waits for the events that a controller sends in the next task
  (the search of a combobox after a pick), and a field with `phem:debounce="blur"` gets a
  `focusout` after a step, so its event goes. Before, the wait ended too soon, or lasted until
  the timeout.

- An agent bridge lets an AI agent in the browser use the page through its components
  (`phemjs/phem_agent.js`, imported as `@phem/phem/agent`): `createAgent()` gives `snapshot()`
  (the fields, buttons and controllers that a person can see, with their accessible names, state
  and actions), `act({ steps })` (actions such as `setValue`, `setChecked`, `setOpen` and
  `press`, which take the path of a person and wait for the answer of the server) and `query()`.
  `agentTools` describes the three tools, and `registerTools()` gives them to a browser agent with
  WebMCP. `data-agent-confirm` needs a person (or an `allow` function) for a step, also for a
  `press` on a marked menu item, `data-agent-hidden` hides a region, and `data-agent-secret` (and
  the password and one-time-code inputs) redacts a value and the text of a combobox. A combobox
  with a disabled or read-only input takes no step. The controllers toggle, select, combobox, radio group, checkbox group,
  tabs, accordion, collapsible, number field, slider, OTP field, dialog, popover and menu join the
  bridge, and an app controller can join with `joinAgent()` and an `agent` getter.
- The change events of the controllers have a `source` in their detail: `keyboard`, `mouse`,
  `touch`, `pen`, `agent` or `programmatic`.

- `phem-sortable` has a `marker` value: with `gap`, a drag with the pointer keeps the item as a
  hole at its place (`data-sortable-hole`), a copy follows the pointer (`data-sortable-ghost`),
  and the list opens a gap of the size of the item at the drop place (`data-sortable-gap` and
  `--sortable-gap`, a margin with a transition in `phem.css`). The default is still the line.
- A press on a link in a `phem-sortable` item starts a drag when it moves: a card whose title is
  a link drags, and a click with no move opens the link. Before, a press on a link never started
  a drag.

- The modal of a `phem:modal` link fades and zooms in when it opens, and out when it closes, with
  a fade of its backdrop (CSS transitions in `phem.css`, none with `prefers-reduced-motion`). A
  closed dialog stays until its transitions end: it is inert, has `data-phem-modal-closing`, its
  `<Head>` tags no longer count, and its elements lose their `id`. Before, the dialog showed and
  went away at once.

- The modal of a `phem:modal` link stays in the center of the screen when the CSS of the app
  resets the margins (the preflight of Tailwind CSS sets `margin: 0`): the default rule of
  `phem.css` sets `margin: auto` on the dialog. Before, the modal showed at the top left.

## 0.19.0 (2026-12-07)

- The events of a page in a `phem:modal` send the `X-Phem-Modal: 1` header too, as the request
  that opens it. A page that renders less in a modal (it checks the header) renders the same
  tree in its events, so its components keep their state: before, a bound field got its old
  value back.
- The page under a modal no longer shows a pushed toast of an event of the page in the modal
  (`$streams->toPage(...)->toast()`) when the push arrives before the answer of the event. A
  pushed toast of an event waits while an event of another root of the document runs.
- Pushed toasts show in the order they arrive: a toast that waits (for a refresh, or for the
  event of a modal) holds the toasts after it. `data-phem-push-pending` stays on the root until
  the pushed toasts showed.
- The offline queue keeps the events of a page in a `phem:modal` apart: only the same page in a
  modal sends them again, not the full page of its URL, which can render another tree.

- The `Slider` and the `Combobox` with `multiple` of `Phem\Ui` take `phem:bind`: a `Slider` binds
  a number (one thumb) or a list (a range), and a multiple `Combobox` binds the `list<string>` of
  the chosen values, in the order of the choices. A bound multiple `Combobox` gets the `multiple`
  selection mode, also with a list of the server, and a hidden `<select multiple>` keeps the
  values. The `phem-slider` controller has a `hiddenInput` target (an `<input>` for one value, a
  `<select multiple>` for a range), and the `phem-combobox` controller gives the chosen values to
  a `value` target that is a `<select multiple>`. Such a list field is dirty only when its values
  are not the values of the server. A value that the server does not take puts the slider and the
  chips back on the server value. The bound `<select>` gives the first values of the combobox, so
  a bound value with no chip is not lost. A bound multiple `Combobox` keeps the choices in the
  browser: its choices show no pending chip. An `<input>` `hiddenInput` keeps only the first value
  of a range, and `phem-slider` warns in the console.

## 0.18.0 (2026-12-07)

- `data-phem-guard-unsaved={{ expr }}` on a `data-phem-guard` element makes the guard ask while
  the value is true, even when no field is dirty: with `phem:live`, or after another event of the
  page, the server has every bound value, but the changes are not saved. All the questions of the
  guard use it: a Turbo link or visit, the close of a modal page, `beforeunload`, and the `409` of
  a refresh. The value `"false"` (`data-phem-guard-unsaved={{ false }}`) asks nothing.
- A layout component can stay between the pages: `#[Component(persistent: true)]` on a
  component inside `<Root>`. A Turbo visit to a page that renders the same component keeps its
  `#[State]` (the browser sends it, signed, in the `X-Phem-Persist` header) and morphs the
  `<body>`, so the layout keeps its element, its inner scroll, its open menus and a playing
  `<audio>`. The props and the page part are new. Back and Forward keep the current layout
  state. A state above 4 KB is not sent: the layout starts fresh. Each event signs the state
  again, and a Turbo form and its redirect send it too. The response of a page with a persistent
  layout has `Vary: X-Phem-Persist`. A layout with no `#[State]` or with a feed runs `mount()` on
  each page. After the morph, `phem:layout-kept` fires on `document`. In that morph, a
  `data-phem-ignore` element of the layout stays only when the old and the new element have the
  same `id`. The compiler does not make a persistent function component a template component:
  it needs a fiber. The kept elements need Turbo 8.0.14 or later (`Turbo.morphBodyElements`):
  an older Turbo replaces the `<body>`, and the layout keeps only its state (also on Back and
  Forward). The signature
  covers the names and types of the `#[State]` properties, so a deploy that changes them starts
  the layout fresh. A request of a `<turbo-frame>` does not send the state, but a `_top` link or
  form in a frame does. A state that the class cannot take any more (an enum case that is gone)
  starts the layout fresh, and the server reads the class of an identity only after it checks the
  signature. A visit that starts while Back or Forward gets the page with the current
  layout state cancels that request. An event of the page before the visit does not run, try
  again or show an error after the morph.
- `phemc build` writes the Xdebug map (`.xdebug/phem.map`) only when the `PHEM_XDEBUG`
  environment variable is on. A project that does not use Xdebug gets no `.xdebug/` directory.
  To keep the breakpoints in `.phem` files, set `PHEM_XDEBUG=1` where you run `phemc build`.
  When the variable is missing or is `0`, `false`, `off` or `no`, the build removes the map of
  an earlier build (and the `.xdebug/` directory when it is then empty), and prints a note that
  says to set `PHEM_XDEBUG=1`. The new `--no-xdebug`
  option of `phemc build` leaves the map as it is. The test kernel (`Phem\Test\TestKernel`)
  uses it, so a test build does not replace the map of the app.

## 0.17.0 (2026-12-06)

- A push can show a toast in the other browsers: `$streams->toPage(BoardPage::class,
  ['project' => $project])->toast('Ana moved PHEM-12 to Review', title: 'Board')`. It takes the
  arguments of `Reply::toast()` and shows in the `phem-toast` element of each page, with no
  JavaScript. Phem publishes the toasts of a request after its other updates, so a toast shows
  after the refreshes of the request on every topic (also those of `#[Broadcast(on: ...)]`). The
  page that sent the event does not show it, as it has its own reply: also the page under a modal
  and a page that the handler redirects from. Pass `toSender: true` to show it there too. With
  `toComponent()`, only the pages with an instance of the component (of its key) after the
  refresh show it. `ComponentTester::receive()` collects the pushed toasts for `assertToast()`.
- **Breaking** `Toasts::MAX_DURATION` moved to `Toast::MAX_DURATION`, and the checks of a toast
  to `Toast::create()`.

## 0.16.3 (2026-12-06)

- The subject of an `#[IsGranted]` on a page can name a `#[Path]` property:
  `#[IsGranted('PROJECT_VIEW', subject: 'project')]` on `#[Page('/p/{key:project}')]` with
  `#[Path] public Project $project` gives the voter the `Project` entity, for the render of the
  page and for its events. Before, the render failed with "Could not find the subject" because
  the listener of Symfony looked only at the controller arguments and the request attributes.
  Phem now checks the `#[IsGranted]` of a page itself, at the priority of the listener of
  Symfony (before `#[RateLimit]` and the 103 Early Hints). On a function page, the subject names
  a parameter with a route value. A name that is not a `#[Path]` prop is an argument of the
  controller (`request`) or a request attribute, as before. An `Expression` or a closure gets the
  `#[Path]` values and the `request` argument as `args`. An event of a page whose entity was
  deleted still loads the page again (409): no check and no handler run. A page with `#[IsGranted]` and no
  `symfony/security-bundle` is now an error, as a handler with it already was.
- An event compares the route values of its URL with the values of its state strictly: the
  state of `/items/1` no longer runs at `/items/01` (`'01' == '1'` in PHP), so an access rule
  that sees another value in the URL cannot let an older state through. The page loads again (409).
- With `statusCode`, a denied `#[IsGranted]` of an event handler throws the exception of the
  status, as Symfony does (`HttpException::fromStatusCode()`): a `NotFoundHttpException` for a
  404, not a plain `HttpException`.

## 0.16.2 (2026-12-06)

- A `phem-toggle` switch (a `Phem\Ui\SwitchRoot`) can be the `switch` target of `phem-theme`:
  `<label data-controller="phem-theme"><SwitchRoot data-phem-theme-target="switch"><SwitchThumb /></SwitchRoot> Dark mode</label>`.
  It is on when the current theme is dark (also with `system`), after a change in another switch
  or tab and after a morph. Turning it on stores `dark`, and turning it off stores `light`. The
  Switch examples of `Phem\Ui` have a dark mode switch.

## 0.16.0 (2026-12-06)

- A `<title>` written directly in the `<head>` of a document is its default title, as in a
  `<Head>`: `phemc` no longer reports W005 for it, and the `<Head>` of a page replaces it. When
  that `<head>` does not print `{{ head() }}`, `phemc` adds it at the end of the `<head>`, so the
  document of the Flex recipe (`<head><meta charset="utf-8" /><title>{{ title }}</title></head>`)
  works as it is. A `<title>` in an element of the `<head>` (such as `<noscript>`) is still W005.
- With `state_bind_session`, the state of a page that reads the session in its render but leaves
  it empty (a visitor with no session cookie, or a session that expired on the server) is valid
  with no session and in that session. Symfony sends no cookie for a new empty session and clears
  the cookie of an empty one, so the next event of the page loaded the page again (409). A
  listener of the response can still fill the session (the security token of a remember-me
  login), so the state stays valid in it too. Its signature then has two HMACs. An event also
  accepts the session of its cookie when a listener of the request changed the session id.
- A link sets when the browser loads its page with `phem:prefetch`: `phem:prefetch="mount"`
  (`data-phem-prefetch="mount"`) loads the page when the link is in the page (after a page load or
  a visit, in a modal, and when an event or a push adds the link), and puts it in the Turbo cache
  as the preview of a click. `phem:prefetch={{ false }}` turns the prefetch on hover off, and
  `"hover"` is the default of Turbo. After an event of the user runs a handler, the browser drops
  the prefetched pages and the loads that did not end, and the `"mount"` links load their pages
  again one second after the last event. A redirect or an error is not kept. The response of a
  `"mount"` load (with the `X-Phem-Preload` header) does not start or end the session of the
  browser: Phem removes a new session cookie, and a cookie that clears the session, so it cannot
  make the state of the current page invalid. Its other cookies stay (for example a remember-me
  login). When the Back button restores a loaded page from the Turbo cache, the browser gets the
  page again, also with the morph refresh of Turbo: the loaded copy is only a preview. `phemc` reports a wrong value (E032), and a
  `phem:prefetch` that is not on a link with an `href` (W006).
- A Turbo preview (a page from the Turbo cache, shown until the new page renders) sends no event:
  its phem root starts only on the rendered page. Before, a preview could load its `<Suspense>`
  boundaries and send its `onVisible` and `onPoll` events, and the new page sent them again.

## 0.15.0 (2026-12-06)

- A component gets a stable id with `#[Id]`, on a string property or on a parameter of a function
  component (`#[Id] public string $id;`). The id comes from the position of the instance in the
  tree (or its `key`), so it is the same in each request and after each event, and two instances
  get different ids: use it for `for` and `aria-*` links. An `#[Id]` parameter is not a prop. With
  `#[Prop, Id] public ?string $id = null;`, or with an `id` in the rest props of a function
  component, the value of the parent wins. A component in a Twig template or in a push gets an id
  that is unique in the document, and a push that replaces or updates its target gets the same
  ids each time. A function page cannot have an `#[Id]` parameter. The Base UI
  `Field` links its parts with its stable id when it has no `id`, and its control keeps its own
  `id`.
- A page sends the hints of its resources in HTTP. The `<link rel="preload">`,
  `<link rel="modulepreload">` and `<link rel="preconnect">` tags of the `<Head>` tags of a
  page go in a `Link` header of its response. Phem keeps the hints of each page route in the new
  `cache.phem.early_hints` pool, and the next requests to the route get them in a
  `103 Early Hints` before the page renders. A route with route values gets only the hints that
  its URLs share: Phem waits for two different URLs, and each later render keeps only the hints
  that it has too. Only FrankenPHP sends the 103, only over HTTP/2 and HTTP/3, and after the
  controller attributes of the page, such as `#[IsGranted]`. A render that read the session,
  that a stateless firewall authenticated, or that has a query string keeps its `Link` header
  but does not change the hints. A render changes them only when `framework.trusted_hosts` is
  set, so a visitor cannot put another host in them with the `Host` header. The new option `phem.early_hints` (default `true`) turns off
  the header and the 103.

- **Breaking**: a page with `#[Cache]` now caches only its shell. Its `<Suspense>` boundaries
  keep their fallbacks in the cached page. The browser loads them with one event after the
  page. A cache miss no longer waits for the boundaries. A boundary can show the data of each
  user, such as a cart, without `lazy`. Its load event can read the session. The response of
  this event is never cached. The content of a boundary is no longer in the cached HTML, so put
  the content that search engines must see outside the boundaries. A PWA copy of the page
  holds the fallbacks.

## 0.14.0 (2026-12-04)

- The Back button no longer shows a private page after a logout. A logout of a Symfony firewall
  (`LogoutEvent`), `$reply->clearHistory()` in a handler, or `Phem\BrowserHistory::clear()`
  sets the short-lived `phem_clear_history` cookie, and the client clears the Turbo cache in
  every tab of the browser: the tab of the next page at once, the other open tabs with a
  `storage` event, and a tab that missed it when it becomes visible, on `pageshow` and on
  `popstate`. Each tab dispatches `phem:history-cleared` on `document`. A logout response with
  `Clear-Site-Data: "cookies"` drops the cookie, so a redirect to the same site also gets the
  token in its URL (the client removes it), and the answer of an event gets it in the
  `X-Phem-Clear-History` header. An error response clears nothing. A page that used the
  session now gets `no-store` in its `Cache-Control`, so the browser keeps no copy of it in its
  HTTP cache, except a page with `#[Page(offline: true)]` and a response with the
  `Symfony-Session-NoAutoCacheControl` header. The new option
  `phem.private_pages_no_store` (default `true`) turns this off.
- The browser events of a handler that redirects (`RedirectTo`, `RedirectResponse`) now show on
  the next page: toasts, announcements and `$reply->dispatch()` events, one time, for a Turbo
  visit and a full page load. The answer of the event has `events` next to `redirect`, and the
  browser keeps them in `sessionStorage` until the next page connects. The toasts of a `mount()`
  that redirects on a page load go in the session (not in the flash bag of the application), and
  the next page renders them in `data-phem-flash` on its root element. A short-lived
  `phem_flash` cookie marks the browser that has events waiting, so the other pages do not read
  the session. A chain of redirects keeps the events of each one, and events older than 60
  seconds are dropped. A redirect to a page with `#[Cache]` or on a stateless route drops them,
  and the service worker of the PWA does not keep a page that shows them. A redirect to another
  site drops the events, and so does a Turbo visit to another URL before a page shows them.
  `assertToast()`, `assertDispatched()` and `assertAnnounced()` see the events of a redirect.
- The examples of `Phem\Ui` describe Phem, not the React library of Base UI: the Accordion
  answers, the Performance text of the Dialog (`<Suspense>`, not `keepMounted`) and the links of
  the Navigation Menu (no `/react/` prefix).
- The Promise and Varying heights examples of `Phem\Ui` Toast have their own `ToastViewport`
  (`promise`, `varying`), as the other examples: they show their toasts on their own page too.
- The `NavigationMenuPositioner` of `Phem\Ui` shows in the top layer (`popover="manual"`), as the
  popups of the other components: the `overflow` of an element around the menu does not cut its
  popup.
- `Phem\Test\TestKernel::examplesOf()` gives the packages whose examples phemc compiles too
  (`phemc build --examples-of`), so the tests of a package can render its examples. The default
  is no package.
- **Breaking**: the Base UI components of `phem/ui-base` 0.8.5 are now part of `phem/phem`, in
  the `Phem\Ui` namespace (was `Phem\Ui\Base`): `use Phem\Ui\Dialog;`. Remove `phem/ui-base`
  from `composer.json` (phem conflicts with it) and `PhemUiBaseBundle` from
  `config/bundles.php`. The theme is `vendor/phem/phem/assets/ui/theme.css` (AssetMapper:
  `@phem/ui/theme.css`), the examples are in `examples/ui/` (`Phem\Ui\Examples`), and the guide
  is `docs/ui.md`. `phemc components` lists the components under `phem/phem`. The `format` and
  `locale` props of `Meter` and `Progress` need `ext-intl`. See `docs/ui.md`.
- Fix: a `Checkbox` with `nativeButton`, or a `SwitchRoot` with `nativeButton` or
  `uncheckedValue`, bound with `phem:bind` to a bool state now updates the state. It keeps a
  hidden checkbox input for the binding, not an `<input type="hidden">`, which sent a string. A
  `CheckboxGroup` with `disabled` now disables its checkboxes, the `parent` checkbox included.
- **Breaking**: the Tailwind CSS v4 class merger is on by default, and phem requires
  `tales-from-a-dev/tailwind-merge-php`. It also removes the duplicates of the other classes.
  With no `phem.class_merger.tailwind.css`, it reads the theme of the components, so it knows
  `rounded-control`, `rounded-popup` and `shadow-popup`. `class_merger.tailwind: false` gives the
  merger that only removes the duplicates. `class_merger.service` replaces the Tailwind merger.
  With an option of `class_merger.tailwind` (`prefix`, `cache`, `css`, `theme`) too, the container
  build fails: "Configure phem.class_merger.service or the options of phem.class_merger.tailwind,
  not both".
- A class of `#[Broadcast(on:)]` that does not exist fails the container build, not each Doctrine
  flush.
- A page with `#[Cache(maxAge: 1800, on: [Post::class])]` gets `Cache-Control: public,
  s-maxage=1800` and a header with its cache tags: the topics of its URL and of its components
  with `#[Broadcast]`. After a Doctrine flush that changes an entity of `on:` (or of the
  `#[Broadcast(on:)]` of the page or of a component that it renders), Phem purges these tags at
  the end of the request through a `Phem\Cache\CachePurger`, before it publishes the refreshes.
  The default purger uses the surrogate keys API of Souin, the Caddy cache of FrankenPHP, and
  needs `symfony/http-client`. The options are `phem.cache.purger`, `phem.cache.tags_header`
  (default `Surrogate-Key`), `phem.cache.tags_separator` (default `', '`, `' '` for Fastly) and
  `phem.cache.souin.url`. A `<Suspense>` on a cached page renders its children in the page,
  with no stream; a lazy boundary still loads with an event. When its children throw, the
  response gets no cache headers. A cached page that reads the
  session, whose request a stateless firewall authenticated, that sets a cookie, that gets
  private updates, or whose `maxAge` is over half of `state_max_age` throws in debug mode, and
  stays out of the cache with an error in the log in production. `#[Cache]` on a component, a
  `maxAge` that is not positive, a class of `on:` that does not exist, and a purger that
  implements `Phem\Cache\CacheTagsFormat` (the Souin purger does) with another header or
  separator, and a purger that is not a service fail the container build. The state of a
  cached page is not bound to the session. The tests get a `Phem\Cache\MemoryCachePurger`
  (`phem.test.cache_purger`). See [Caching](docs/caching.md).
- A link with `phem:modal` opens its page in a modal over the current page, and the URL becomes
  the URL of the link (Next.js intercepting routes). The browser fetches the page with the
  `X-Phem-Modal: 1` header and shows its `<Root>` in a `<dialog data-phem-modal-route>`, with no
  document around it. Each root sends its events to its own page: the page in the modal to the
  URL of the link, and the page under the modal to its URL. Back closes the modal, Forward opens
  it again, and Escape, the backdrop and the close button go back in the history to the page
  under the modal, after the question of a `data-phem-guard` with changed fields. The `<Head>`
  tags of the page in the modal win while it is open, and its scripts and the stylesheets and
  `<style>` blocks of its `<head>` load. A reload, a new tab and a shared link show the
  full page. `data-phem-modal-close-label` on the `<Root>` gives the label of the close button.
  W006 reports `phem:modal` on an element that is not a link with an `href`. `phem.css` gives the modal a default look in
  `:where()`. The language server completes `phem:modal`. See
  [Pages](docs/pages.md#open-a-page-in-a-modal).
- The `phem` controller has a `url` value: the URL of the page of the root. Its events, its
  offline queue, its tab sync, its reload and its `#[Url]` properties use this URL in place of the
  URL of the browser. While a page has two roots, the streams, the pushes and the feed changes of
  each root find their targets in that root, never in the other root. Only the root under the
  modal changes the elements out of the roots (the layout). An answer that comes after its root
  left the page changes nothing, and shows no error.

## 0.13.0 (2026-12-03)

- A page and its components set the `<title>`, `<meta>` and `<link>` tags of the page with the
  built-in `<Head>` (`Phem\Head`). A `<Head>` renders an inert `<template data-phem-head>` with
  its tags where it stands, and the document prints the winning tags with `{{ head() }}` in its
  `<head>`. When two tags are duplicates, the deepest tag wins: all the `<title>` tags, and the
  `<meta>` tags with the same `name`, `property`, `http-equiv` or `charset`. The page wins over
  its document and its layouts, and a component in the page wins over the page. The templates
  change with the morph of an event, a streamed `<Suspense>` boundary and a push, and the `phem`
  controller then puts the winning tags in `<head>` again: `document.title` becomes "(2) Inbox",
  and when a component goes away, the title of the page comes back. A `<Head>` can have only
  `<title>`, `<meta>` and `<link>` tags, a component tag in it is an error (E069), and it takes
  no props (E011). A page with `<Head>` tags and no `{{ head() }}` in its document throws a
  `\LogicException`. The language server completes `<Head>` and `head()`. See
  [Pages](docs/pages.md#set-the-title-and-the-meta-tags).
- **Breaking**: the document has no `title` prop in the docs and the examples any more, and W005
  reports a `<title>` in the `<head>` of a document too. Move the title of each page to a `<Head>`
  (`<Document><Head><title>Home</title></Head>…</Document>`), put the default title of the
  document in a `<Head>`, and print `{{ head() }}` in the `<head>` of the document, in place of
  `<title>{{ title }}</title>`. A component that renders a `<Head>` next to its root element gets
  a `<phem-c>` around its HTML: put the `<Head>` inside the root element to keep it. See
  [Pages](docs/pages.md#wrap-the-pages-in-a-document).
- The docs website runs live examples in the browser, with no server. A reader clicks **Run the
  example** under the code, and the app of the example runs with PHP 8.5 in the browser
  (php-wasm), with working events. The counter of the [quickstart](docs/quickstart.md) is the
  first example. The code blocks of a doc with the same `sandbox="<name>"` are an example, and
  `make sandbox` compiles them with phemc. See
  [Contribute to Phem](docs/contributing.md#add-a-live-example-to-the-docs).
- A date field of `#[MapForm]` (`<input type="date">`) and a bound date (`phem:bind`) do not
  trigger the Symfony Serializer 8.1 deprecation of the loose date parser any more. Symfony 9
  will throw an exception for these values. Phem now sets `datetime_format: null` in the context
  of the Serializer, so it reads the format of each date input (`2026-12-24`, `2026-12-24T09:30`,
  `2026-12`, `2026-W52`), after its default format. A `datetime_format` in
  `serializationContext` still sets one format. See [Forms](docs/forms.md).
- `visit()` of `Phem\Test\InteractsWithPhem` does not trigger the Symfony 8.2 deprecations of
  `CompiledEventDispatcher::addListener()` and `removeListener()` any more. A listener of the
  container keeps the exception of a server error, so a test still throws it with its trace.
  Before, `visit()` added a listener to the event dispatcher for each request.
- Find references, document highlight and the rename of the language server work on a global
  constant (`const LIMIT = 10;` or `define('LIMIT', 10)`): its PHP names (`LIMIT`,
  `\App\Ui\LIMIT`, a `use const` import) and the string of `constant('App\\Ui\\LIMIT')` in the
  Twig code. `{{ LIMIT }}` is a Twig variable, not the constant. The move of a `.phem` file
  changes the names of its `const` constants, and a file that declares or uses a constant of its
  old namespace does not keep its namespace any more. The name of
  `define('App\\Ui\\FLAG', 1)` is `App\Ui\FLAG`: before, the server kept the `\\` of the
  string. Go to definition and the hover also work on the string of
  `constant('App\\Ui\\LIMIT')`. See [Editors](docs/editors.md#what-the-language-server-does).
- The Twig code in a quoted attribute value (`href="/en{{ path('home') }}"`) gets all the
  features of the language server: the completion, the hover, go to definition, the signature
  help, find references and the semantic tokens. Before, the server read the value as text, so
  the route names, the translation keys and the asset paths had no completion there. See
  [Editors](docs/editors.md#what-the-language-server-does).
- Go to definition of the language server works on a global constant: it goes to the name in
  `const LIMIT = 10;` or in `define('LIMIT', 10)`, also from a `use const` import. Find
  references on a PHP built-in function, class or method (`mb_strlen($s)`,
  `new \DateTimeImmutable()`) gives its usages in the project. See
  [Editors](docs/editors.md#what-the-language-server-does).
- Go to definition of a declaration in another open file with unsaved changes goes to its name
  in the text of the editor, not to the place of the name in the file on disk.
- The signature help of the language server shows each overload of a PHP built-in function,
  and it selects the overload that takes the arguments: `session_set_save_handler($handler, |`
  shows `session_set_save_handler(\SessionHandlerInterface $sessionhandler, bool
  $register_shutdown = true)`, not the overload with 9 callables. The hover shows each overload.
  A namespace that only PHP declares (`Dom`) comes after the namespaces and the classes of the
  project in the completion. See [Editors](docs/editors.md#what-the-language-server-does).
- The language server knows 18 more PHP extensions: Reflection, PDO, tokenizer, session, dom,
  SimpleXML, xmlwriter, xmlreader, xml, libxml, curl, sodium, openssl, zip, zlib, fileinfo, iconv
  and bcmath. Their functions, classes and constants get the completion, the hover and the
  signature help (`new \PDO(|`, `$class->getShortName()` of `ReflectionClass`). See
  [Editors](docs/editors.md#what-the-language-server-does).
- The diagnostics of the language server come faster after a change in a large project. The
  check lexes only the changed files again, and generates the code again only for the files
  whose input changed: the changed files, and the files that use a component, a parent class or
  a trait whose declaration changed. In a project of 500 files of 7 kB, a change gets its
  diagnostics in 28 ms, not 115 ms (VS Code). See
  [Editors](docs/editors.md#what-the-language-server-does).
- The language server completes the paths of `{{ asset('images/|') }}`: the AssetMapper paths
  (from the `dev` container cache, with the paths of the bundles) and the files of `public/`.
  Go to definition opens the file, the hover shows the image, and a path with no file gets the
  warning `unknown-asset`. See [Editors](docs/editors.md#what-the-language-server-does).
- The language server completes the translation keys in `{{ 'cart.|'|trans }}` and
  `{{ t('cart.|') }}`, with the text of each locale. It reads the YAML, XLIFF, PHP and JSON files
  of `translations/`, and the domain of the call or of `{% trans_default_domain %}`. See
  [Editors](docs/editors.md#what-the-language-server-does).
- `#[Page]` takes the `firewall` argument of `#[Route]` (Symfony 8.2): the firewall that matches
  the route. It also works with Symfony 7.4 and 8.1, where `#[Route]` has no `firewall` argument.
- The language server has two refactors of the markup. **Wrap with Element** puts the selected
  markup in a new `<div>`, and the linked edit of the tag names changes the two names of the new
  tag together. **Extract Component** moves the selected markup to a new function component in a
  new file of the same directory (`NewComponent.phem`), and a tag of the new component replaces
  the markup. Each variable that the markup reads becomes a parameter with its type, a handler
  becomes a `\Closure` parameter, and the `key` of a list item goes to the new tag.
- The focus that the user moves while the answer of an event or a push renders stays. Before,
  Turbo gave the focus back to the element that had it when the render started, one animation
  frame later: a fast second arrow key in a radio group with `phem:live` lost its focus. See
  [Add client-side behavior](docs/client-side.md#keep-stimulus-changes-through-the-morph).
- Neovim and Helix can use the Phem Tree-sitter grammar: its `queries/` directory has their
  highlights, injections and indents (and the folds of Neovim). nvim-treesitter installs the
  parser and the queries from the repository. In Neovim, an autocmd adds the closing tag as you
  type, with the `phem/closingTag` request of the server. See
  [Editor support](docs/editors.md#neovim).
- The Zed extension uses the Phem Tree-sitter grammar instead of the PHP grammar. The markup and
  the Twig code get their colors without the semantic tokens, and Zed adds the closing tag when
  you type the `>` of a start tag. See `docs/editors.md`.
- A Tree-sitter grammar for the `.phem` files, in `editors/tree-sitter-phem/`. It extends the PHP
  grammar of tree-sitter-php, and it parses the markup literals and their Twig code: the
  elements, the fragments, the attributes, `{{ }}`, `{% %}` and `{# #}`, with markup inside a Twig
  expression. It has no highlight queries yet. See
  [its README](editors/tree-sitter-phem/README.md).
- The editors complete the Stimulus controllers of the app (`assets/controllers/`) and of the
  packages that `assets/controllers.json` enables, after the built-in controllers: the names in
  `data-controller`, the `data-<controller>-target` attributes and their parts, and the
  `data-<controller>-<name>-value` attributes. The hover shows the doc comment and the file of a
  controller, and go to definition opens the controller file. See
  [Editor support](docs/editors.md#what-the-language-server-does).
- The move of a `.phem` file or a folder to another directory in the editors changes the
  namespace of the moved files to the PSR-4 namespace of the new directory. It also changes the
  imports, the qualified names and the default route names of the moved functions and classes in
  the `.phem` and the `.php` files of the project, and adds the imports that the old namespace
  made unnecessary. See [Editor support](docs/editors.md#what-the-language-server-does).
- The rename of a function or a class in the editors also renames its file, when the file has its
  name and declares nothing else: `Card` to `Panel` moves `src/Ui/Card.phem` to
  `src/Ui/Panel.phem`. See [Editor support](docs/editors.md#what-the-language-server-does).
- Hint H002: a `use` import that the file does not use. The editors fade it, and its quick fix
  removes the import, or only its name in a group use. The editors also get **Organize
  Imports**, which removes the unused imports and sorts the other imports. `phemc build` and
  `phemc check` do not print the hint. See [Diagnostic codes](docs/compiler.md#diagnostic-codes).

## 0.12.0 (2026-12-01)

- PWA: with `cache.pages`, the service worker keeps no copy of a page that used the session (a
  logged-in user, a flash message, a CSRF token). Phem sends `X-Phem-Pwa-Cache: no` with these
  responses. `#[Page('/notes', offline: true)]` keeps the copy of such a page, and
  `offline: false` keeps no copy, also with no session. `Cache-Control: no-store` still wins.
  When the server refuses the new copy of a page, the worker also removes the older copy, and
  the precache keeps no private page (except the offline page). An invalid `_phem_offline` route
  default stops the load of the routes.
  See [Keep private data out of the cache](docs/pwa.md#keep-private-data-out-of-the-cache).
- PWA: the `phem.pwa` option makes the app a Progressive Web App. It is off by default, and it
  needs no other PHP package. Phem serves a web app manifest (`/manifest.webmanifest`) and a
  service worker (`/sw.js`), and the new `pwa_head()` Twig function renders the manifest link,
  the theme color, the iOS icon and the script that registers the worker. The worker shows the
  `offline_page` when the network fails, keeps a copy of each page with `cache.pages`, and keeps
  the versioned assets in the cache. It sends the events, the uploads and the Mercure stream to
  the network with no change. The new `phem-install` controller shows the install dialog of the
  browser, and `document` gets the `phem:installable`, `phem:installed` and `phem:pwa-updated`
  events. See [Make your app a Progressive Web App](docs/pwa.md).
- Language server: generic types of a variable and of a method. A variable with a generic type
  binds the `@template` names of its class: with `/** @var Box<int, Scientist> $box */`,
  `$box->get()->` completes the members of `Scientist`. The `@template` names of a method or a
  function get the types of the arguments of the call (`@param class-string<T>`, `@param T`), so
  `$em->getRepository(Scientist::class)->find(1)->` completes the members of `Scientist`.
- Language server: generic types. The `@template` tags of a class get the type arguments of the
  `@extends`, `@implements` and `@use` tags of its child class. With
  `/** @extends ServiceEntityRepository<Scientist> */`, `$repo->find(1)->` completes the members
  of `Scientist`, and `{% for s in repo.findAll %}` gives `s` the type `Scientist`. A template
  name with no type argument is no longer read as a class of the namespace (`App\Repository\T`).
- Language server: the completion, the hover and the signature help of the PHP built-in
  functions, classes, methods and constants (`str_contains()`, `mb_strlen()`,
  `DateTimeImmutable::format()`, `PHP_EOL`), from the JetBrains phpstorm-stubs, for the
  extensions Core, standard, date, SPL, pcre, json, mbstring, ctype, random, filter, hash and
  intl. The symbols of the project and of `vendor/` come first. A global constant of the
  project (`const LIMIT = 10;`) also has a hover now. The rename of a built-in function or
  class, and of a method that a PHP interface declares (`count()` of `Countable`), now stops
  with an error.

## 0.11.2 (2026-12-01)

- Docs: the new [Use Phem in your editor](docs/editors.md) page has the setup of VS Code,
  PhpStorm, Zed, Neovim and Helix, a table of what each editor supports, and the features of the
  language server. The [Compiler](docs/compiler.md) page is now only about the compiler: it keeps
  a short entry for `phemc lsp`, `phemc mcp` and the commands for the coding agents. The Claude
  Code plugin and the reference of `phemc docs`, `phemc components`, `phemc examples` and
  `phemc search` moved to [Use Phem with coding agents](docs/ai-agents.md#command-reference), and
  the tools of `phemc mcp` to [Connect a coding agent to the MCP server](docs/mcp-server.md#tool-reference).
  The build of the Composer packages moved from [Packages](docs/packages.md) to
  [Build the Composer packages](docs/compiler.md#build-the-composer-packages), and the Tailwind
  classes in VS Code from [Style components](docs/styling.md) to
  [VS Code](docs/editors.md#vs-code).

- Editors: the Zed extension (`editors/zed`). It adds the `Phem` language with the PHP
  highlighting, and it starts `vendor/bin/phemc lsp` of the project. The Zed settings give the
  initialization options and enable the semantic tokens of the server:

  ```json
  {
    "languages": { "Phem": { "semantic_tokens": "combined" } },
    "lsp": { "phem": { "initialization_options": { "sourceDir": "src", "buildDir": "var/phem" } } }
  }
  ```

- Language server: `path('` and `url('` complete, hover and go to definition the routes of
  `config/routes/` and of the bundles, from the router cache of the `dev` environment
  (`var/cache/dev/url_generating_routes.php`). Go to definition goes to the controller method
  of the app (also `__invoke()`) or to the page. A localized route shows its name once
  (`about`, not `about.en`). `phem:warmup` (run by `phemc build` and `phemc watch`) now also
  dumps the router cache, and prints a second line:

  ```text
  phem: compiled 24 template(s) into the Twig cache in 250 ms
  phem: dumped the router cache in 12 ms
  ```

  ```yaml
  # config/routes.yaml
  blog_feed:
      path: /blog/feed.xml
      controller: App\Controller\FeedController::rss
  ```

  `path('bl` in a `.phem` file completes `blog_feed` (`/blog/feed.xml`).
- Fix: the language server shows no route for a `#[Page]` with no path. Before, it showed a
  route with an empty path, and with the default name of the page.
- Docs: [Use another editor](docs/editors.md#use-another-editor) shows the config of
  `vendor/bin/phemc lsp` for Neovim and Helix, with the PHP highlighting, and the features that
  need a plugin.

## 0.11.1 (2026-12-01)

- Fix: a `__Host-` Mercure cookie has the path `/`. Before, it had the path of the hub
  (`/.well-known/mercure`), and the browser rejected it, also on HTTPS: the private updates
  never arrived. A `__Secure-` cookie keeps the path of the hub. The warning of a prefixed
  cookie on plain HTTP now names its prefix:

  ```yaml
  # config/packages/phem.yaml
  phem:
      mercure:
          cookie_name: '__Host-mercure_access_token'
  ```

- `phemc fmt` formats the markup of the `.phem` files, and the language server gives the same
  formatting (`textDocument/formatting`, with the indent options of the editor). It indents
  the markup from the line of each literal, adds the spaces in `{{ x }}` and `{% if a %}`,
  puts one space between the attributes and in `<input />`, and makes a row of blank lines
  one blank line. It never adds a line break. The PHP code, the text, `<pre>`, `<textarea>`,
  `<script>`, `<style>`, `{% verbatim %}`, the body of `{% set %}`, `{% trans %}` and
  `{% apply %}` (a filter such as `nl2br` gets the text with its whitespace), the comments, the
  quoted values and the Twig code stay as written. `--check` fails when a file is not
  formatted. A file that does not parse stays as written (see
  [`phemc fmt`](docs/compiler.md#phemc-fmt)).

- The language server gives the semantic tokens (`textDocument/semanticTokens/full`) of the
  markup: a tag that resolves to a component, a prop or a slot of a component tag, an event
  attribute, and the Twig names that are props, states, methods, parameters, variables,
  constants, enum cases, classes, functions and Twig filters, functions or tests. The editor
  colors them with its theme. An unknown tag, the HTML and the PHP code keep the colors of the
  TextMate grammar (see [`phemc lsp`](docs/compiler.md#phemc-lsp)). The hover, the references
  and the rename are also faster on a file with many component tags.

- The language server gives the folding ranges (`textDocument/foldingRange`) of the elements,
  the components, the slot tags, the Twig blocks (`{% for %}` to `{% endfor %}`), the classes,
  the methods, the functions, the `use` imports, the block comments and the regions
  (`// region` to `// endregion`). The last line of an element, a block or a body stays visible
  (see [`phemc lsp`](docs/compiler.md#phemc-lsp)).

- The language server gives the document highlight (`textDocument/documentHighlight`): the
  cursor on a component, a function, a method, a property, a prop, a constant or an enum case
  highlights its names in the current file, in the PHP code, the markup and the Twig code. The
  declaration and an assignment in the PHP code (`++$this->count`) write the value (see
  [`phemc lsp`](docs/compiler.md#phemc-lsp)).

- The language server gives the compiled files of a `.phem` file: the new `phem/compiledFiles`
  request returns its compiled PHP and its Twig templates, with the template of the markup at
  the cursor. The new `buildDir` initialization option (default `var/phem`) is the build
  directory of `phemc build`. The VS Code extension and the PhpStorm plugin use it for the new
  commands **Open Compiled Template** and **Open Compiled PHP** (see
  [Open the compiled output](docs/debugging.md#open-the-compiled-output)).

- Fix: the Mercure cookie on plain HTTP with Symfony 8.2. On a plain HTTP host that is not
  `localhost`, a page with `#[Broadcast]` sends no `__Secure-` or `__Host-` cookie and logs a
  warning. Before, Symfony 8.2 threw an exception there, also with the default
  `phem.mercure.cookie_name`. The browser rejects such a cookie on plain HTTP, so set a name with
  no prefix for this host:

  ```yaml
  # config/packages/phem.yaml
  phem:
      mercure:
          cookie_name: 'mercure_access_token'
  ```

- Twig 4. `phem/phem` requires `twig/twig` `^3.31.1|^4.0`, so an app can install Twig 3 or Twig
  4. A new GitHub Actions workflow (`Tests`) runs PHPUnit with each version:

  ```json
  "require": {
      "twig/twig": "^3.31.1|^4.0"
  }
  ```

- Tailwind CSS in `.phem` files in VS Code. The VS Code extension adds `phem` to
  `tailwindCSS.includeLanguages`, so the Tailwind CSS IntelliSense extension completes, shows
  and checks the classes in `className`, also in `className={{ classes('px-4 py-2') }}`:

  ```php
  <button className={{ classes('px-4 py-2 bg-│') }} {{ ...rest }}>
  ```

  The README of the extension shows how to turn on Emmet.

- Breakpoints in `.phem` files. `phemc build` writes `.xdebug/phem.map` in the project root: the
  `.phem` file of each compiled PHP file, for the native path map of Xdebug 3.5. With
  `xdebug.path_mapping=1`, a breakpoint in the PHP code of a `.phem` file stops in its compiled
  PHP, and the debugger shows the `.phem` file:

  ```text
  ./var/phem/php/Ui/Counter.php = ./src/Ui/Counter.phem
  ```

  The build also writes `.xdebug/.gitignore` when the directory has none, so Git ignores the map.
  The VS Code extension accepts breakpoints in `.phem` files, and the PhpStorm plugin reads the
  map to set them.

- Twig extensions and routes of the app in the language server. The completion, the hover, go
  to definition and the signature help of the Twig filters, functions and tests also show the
  methods with `#[AsTwigFilter]`, `#[AsTwigFunction]` and `#[AsTwigTest]`, and go to the method.
  `path('` and `url('` also complete the routes of the `#[Route]` controllers:

  ```php
  #[AsTwigFilter('money')]
  public function formatMoney(int $cents, string $currency = 'EUR'): string
  ```

  `{{ price|mo` completes `money`, and `{{ price|money(` shows `money(currency = 'EUR')`. The
  server reads only the `.php` files of the `autoload` PSR-4 directories of `composer.json`, not
  the `autoload-dev` directories.

- Workspace symbols in the language server (`workspace/symbol`). **Go to Symbol in Workspace**
  in VS Code (`Cmd+T`) and **Navigate > Symbol** in PhpStorm find the components and the pages
  of the `.phem` files. A query finds a page by its name or by its path:

  ```php
  #[Page('/team')]
  class TeamPage
  ```

  The query `team` shows `TeamPage` (with `/team`) and `/team` (with `TeamPage`). The query
  `/team` shows `/team`.

- Skeletons of a new file in the language server. In an empty `.phem` file, the completion shows
  `component`, `class component` and `page`. Each skeleton writes the `<?phem` tag, the
  namespace of the PSR-4 directory of the file, the imports, and the name of the file:

  ```php
  <?phem

  namespace App\Ui\Common;

  use Phem\Attribute\Component;
  use Phem\Node;

  #[Component]
  function Counter(): Node
  {
      return (
          <div>|</div>
      );
  }
  ```

  A page gets the `Page` suffix and a path in kebab case (`TeamMembers.phem` gives
  `#[Page('/team-members')] final class TeamMembersPage`).
- The language server gives the tag editing. It links the name of an open tag and the name of
  its closing tag (`textDocument/linkedEditingRange`), also for a component (`<Card>`) and a
  slot tag (`<Card.footer>`): a change of one name also changes the other. The new
  `phem/closingTag` request gives the closing tag to add after the user types the `>` of an open
  tag (`<div>` becomes `<div>|</div>`). It gives nothing in PHP code (`->`), in Twig code, in an
  attribute value and after a void element (`<br>`).
- The language server gives the signature help (`textDocument/signatureHelp`): in the arguments
  of a call, the editor shows the parameters and marks the parameter of the argument at the
  cursor. It works for a PHP call (`$this->remove(`, `new Scientist(`), a Twig handler call
  (`onClick={{ remove(1, |) }}`), a method of a Twig variable, and a Twig function or filter
  (`path('app_home', |)`). A named argument marks its parameter.
- The language server finds the references in the `.php` files of the project too, and the
  rename changes them. A call of a function of a `.phem` file in a controller
  (`Initials('Ada')`) is a usage. The declaration must still be in a `.phem` file, and a `.php`
  class that overrides a method refuses the rename of the method.
- The language server finds the references of the properties, the props, the slots, the class
  constants and the enum cases, and renames them. A prop has its PHP names (`$this->title`), its
  Twig names (`{{ title }}`) and the attributes of the tags (`<Card title="Hello" />`). A slot
  also has its slot tags (`<Layout.footer>`). The server refuses a new name that a
  `{% for %}` or a `{% set %}` of the markup declares: this Twig variable hides the prop in its
  block.

## 0.11.0 (2026-11-30)

- The language server resolves a name in a group import to its own symbol: in
  `use function App\Ui\Cards\{BigCard, Card};`, go to definition and hover on `Card` open `Card`,
  not `BigCard`. The label of a named argument (`currency: Currency::Eur`) and the name of an
  enum case (`case Card;`) are not class names any more.
- The language server completes the value of a backed enum prop: `<Button variant="|" />` shows
  the values of the cases. The prop item writes `variant=""`.
- The language server has quick fixes for an unknown component (E010, add the import), an
  attribute without its `use` import (W004), the old slot syntax `<Card:footer>` (E013), and a
  void element that is not self-closed (E004).
- The language server renames components, functions, classes and methods. It changes the tags,
  the closing tags, the slot tags, the imports, the PHP names and the Twig handlers in the
  `.phem` files.
- The language server has completion and hover for the built-in controllers: the
  `data-controller` values, the `data-phem-<controller>-target` attributes and their parts, and
  the `data-phem-<controller>-<name>-value` attributes. The hover also shows on the tag of a
  component.

## 0.10.2 (2026-11-24)

- phem requires `twig/twig` 3.31.1 or higher, the security release of Twig. Twig 3.31 also
  refuses a spread (`...`) outside a sequence, a mapping and the arguments of a call. phemc
  compiles a spread of attributes to a call, so the templates of phem do not change.

## 0.10.1 (2026-11-23)

- A required `phem-toggle` with an `<input type="hidden">` (a native `<button>`, or an
  `unchecked-value`) stops the submit of a `phem-form` while it is not checked. The browser does
  not validate a hidden input, so the toggle gives `phem-form` and `phem-field` a `valueMissing`
  error with the message of the browser for a required checkbox.

## 0.10.0 (2026-11-23)

- **Breaking** `phem-tabs` no longer supports a tab that is a link (`<a href>`). A bar of links to
  pages is not a tab list: use a `<nav>` with `aria-current="page"`, or `phem-navigation-menu`.
- **Breaking** `phem-sortable` no longer moves the item while the pointer moves. The list of the
  drop place gets `data-drop`, `phem.css` draws a drop marker (`--sortable-drop-color`,
  `--sortable-drop-thickness`), and the item moves one time on release, with `moveBefore()` when
  the browser has it. Escape removes the marker.
- **Breaking** `phem.css` sets `touch-action: none` only on the `phem-sortable` handles. A touch on
  an item with no handle scrolls the page, and a hold of 250 ms starts its drag.
- **Breaking** A required `phem-radio-group` gives `required` to its inputs and stops the submit
  with no checked radio. Use `<input hidden>` for its input: the browser does not validate an
  `<input type="hidden">`. The focus goes to the radio of the tab stop.
- **Breaking** A modal `phem-dialog` keeps the page scroll with `overscroll-behavior: contain` in
  `phem.css`, not with `overflow: hidden` on `<html>`. Only a browser with no `closedby` (Safari)
  still gets the `<html>` lock. Load `phem.css`, or add the rules yourself.
- Add a mode with one input for the whole code to `phem-otp-field`: a `codeInput` target in place
  of the `input` targets gets `autocomplete="one-time-code"`, `inputmode`, `maxlength` and a
  `pattern` of the full code. Optional `slot` targets (`aria-hidden`) show each character, with
  `data-filled` and `data-active` at the caret. A paste removes the spaces and the dashes.
- `phem-tabs` has the `hiddenUntilFound` value and `data-phem-tabs-hidden-until-found`: the search
  of the browser finds the text of a hidden panel and selects its tab.
- `phem-tabs` gives `tabindex="0"` only to a panel with no focusable element.
- Tab and Shift+Tab close a `phem-context-menu`. The focus goes back to the element that had it
  before the open, and the Tab moves on from it. The menu does not trap the focus.
- A modal `phem-dialog` gets `closedby` (`closerequest`, or `none` when `dismiss` is false). The
  controller still closes it on a tap on the backdrop, one time. A second Escape that the browser does not let the page cancel
  closes the dialog and sets the state.
- The pointer can cross the gap between a `phem-tooltip` trigger and its tooltip.
- A `phem-tooltip` whose text is not the name of its trigger gets `role="tooltip"`, and the trigger
  gets `aria-describedby`.
- The time of the `phem-toast` toasts stops while a modal dialog makes them inert. After the
  close, each toast stays for the rest of its time, and the user can get to it.
- The controls of `phem-field` get `aria-invalid="false"` until the field is invalid. Before, the
  attribute was not set.
- In the `onBlur` mode, `phem-field` validates on blur only after a change by the user, after a
  submit, or when the field is invalid. A Tab through an empty required field shows no error now.
- `phem-field` announces an error that shows on a blur, a change or Enter in the polite live region
  of the page, 500 milliseconds later. A submit announces nothing.
- `phem-form` and `phem-field` give the focus to the switch or the checkbox of `phem-toggle`, not
  to its hidden input. In a `phem-field`, the element gets `aria-invalid` and `aria-describedby`.
- `phem-sortable` sets `aria-pressed="true"` on the handle during a keyboard drag, announces the
  drop and the cancel of a pointer drag, and sends each announcement 500 ms after its step.
- `phem-scroll-area` renders a scroll once per frame, and removes `data-scrolling` at `scrollend`
  (500 ms after the last scroll in a browser with no `scrollend`).
- `phem-scrollspy` uses an IntersectionObserver, and sets `aria-current` when the scroll stops.
- The stand-in field of `data-phem-autofocus-keyboard` has no `aria-hidden`. It gets the name of
  the element of the tap and `aria-busy="true"`.

- A part with an animation that runs forever (a spinner in a toast, a dialog or a popup) closes
  when its other animations end. Before, its close waited forever: a `loading` toast stayed on the
  page, and a dialog with a spinner did not close.
- The keys of an IME composition (a Japanese or a Chinese word that the user confirms with Enter)
  go to the IME in Safari too. Before, the Enter that ends the composition chose the highlighted
  item of `phem-combobox`. In the filter input of `phem-menu`, Enter clicked the highlighted item
  and the arrow keys moved the highlight during a composition in all browsers. `phem-select`,
  `phem-field`, `phem-number-field`, Escape and `phem:shortcut` use the same check.
- A view transition (`data-phem-transition`) that the browser skips, for example in a hidden tab,
  no longer logs an unhandled promise rejection.

- **Breaking** The defaults of the state options are safer: `phem.state_bind_session` is `true`
  (it was `false`), and `phem.state_max_age` is `3600` seconds, one hour (it was `86400`). A state
  that leaks (a log, a shared HAR file) is valid only in the session of its user, and only for one
  hour. A login, a logout or a new session id reloads the open pages on their next event, and a
  page that stays open for more than one hour reloads on its next event. The Mercure token of a
  page lives as long as a state, so a page with real-time updates and no event for one hour
  reloads when the hub closes its connection. The default of
  `data-phem-offline-queue-max-age-value` is `3600` too. Set the old values in
  `config/packages/phem.yaml` to keep the old behavior, for example for a dashboard that users
  leave open. See "Keep security decisions out of the state" in `docs/security.md`.
- The server does not register the handler of a disabled form control (`disabled` on a
  `<button>`, an `<input>`, a `<select>` or a `<textarea>`) or of an inert element (`inert`) for
  the events that the browser never sends to it: `onClick`, `onKeyDown`, `onKeyUp`, `onFocus` and
  `onPaste`. The element keeps its handler id, but an event for it runs no handler, and the page
  stays as it is. Before, a user could send the id of
  `<button onClick={{ publish }} disabled={{ not ready }}>` by hand and run `publish`, and the
  second click of a double click on a button that the first click disabled ran its handler again.
  phemc evaluates `disabled` and `inert` once, in a Twig variable, and gives them to `phem_on()`
  (`{% set _phem_off_0 = (not ready) %}` and `phem_on('click', publish, _phem_off_0)`). A form
  control with a spread uses the new `phem_control_attrs()`. A click on a control that the server
  rendered disabled and that a script enabled does nothing. See "A disabled element has no
  handler" in `docs/security.md`.

## 0.9.0 (2026-11-23)

- New `phem-palette` controller and `palette_script()` Twig function: the user picks a named palette (a set of colors) next to the light and the dark theme. `{{ palette_script(['base', 'contrast']) }}` in the `<head>` gives `<html>` the stored palette before the first paint (`data-palette`), and a `phem-palette#choose` picker stores the choice in `localStorage`. See "Let the user pick a palette" in `docs/controllers.md`. The language server completes `palette_script()`.

## 0.8.0 (2026-11-22)

- **Breaking** The `#[Async]` event handlers are removed: `Phem\Attribute\Async`, the
  `Phem\Async\*` classes (`Promise`, `AsyncHandlerMessage` and the others), the Messenger handler
  of the worker and `ComponentTester::settle()`. phemc does not report E054 and E055 any more.
  `symfony/messenger` is no longer a suggested package. Run the slow work in your own Messenger
  message handler, and push its result with `Streams`.

## 0.7.0 (2026-11-21)

- An inline `phem-combobox` list (no `popup` part) in a `<dialog>` starts again when the dialog
  closes (its `close` event, after the close animation of `phem-dialog`), as Base UI unmounts the
  popup: the input gets its default value, the filter shows the items of that text, the highlight
  goes and the list scrolls to its top. With `autoHighlight="always"`, the first item gets the
  highlight at the next open. The focus that leaves an inline list keeps its text, its filter and
  its highlight, as in Base UI: a close button of the dialog shows no change of the highlight
  during the close animation.
- A `phem-combobox` grid with a filter of the browser fills its rows again after each filter: the
  visible items of each group go into its rows in their order, with as many items in each row as
  the first row has. A row with no visible item gets `hidden`. An empty text, a morph and the
  Turbo cache put the items back in their first rows. The new `data-phem-combobox-insert-into-value` (the id of a text
  field) inserts the `data-value` of a chosen item into the field at its caret, closes the popup
  and gives the field the focus. phem/ui-base: the `insertInto` prop of Combobox and Autocomplete.
- `phem-combobox` has a `fuzzy` filter of the browser
  (`data-phem-combobox-filter-value="fuzzy"`): the characters of the text are in the label in the
  same order, as the `MATCHES` rank of match-sorter. The lines of the `data-keywords` attribute of
  an item are more keys of the filter (all the modes): each key matches alone. A `highlight`
  target shows the text of the user in `mark` elements. phem/ui-base: `filter="fuzzy"`, the
  `keywords` prop of ComboboxItem, and the new ComboboxHighlight part.
- A `status` part of a `phem-combobox` opens the popup only when it shows something: a part of
  its state, or a text that is not hidden. The new `results` part shows when items show, and the
  new `more` part shows with it when the `limit` value hides matches of the filter of the browser.
  An element with `data-phem-combobox-text` is a text template: `{count}` is the number of hidden
  matches, and `{query}` is the text of the input. The morph keeps its text. The ComboboxStatus
  of `phem/ui-base` has the `results` and `more` props, and the ComboboxEmpty has a `text` prop.
  The state of a filter of the browser does not wait for the server.
- **Breaking**: The items of a `phem-combobox` with no selection (an Autocomplete) get no
  `aria-selected` now, as in Base UI: the highlight is `data-highlighted` and
  `aria-activedescendant`. A CSS rule on `[aria-selected="true"]` for the highlight must use
  `[data-highlighted]`. The input gets `aria-controls` only while the popup is open (an inline
  list keeps it), and `spellcheck="false"`, `autocorrect="off"` and `autocapitalize="none"` unless
  the markup gives them. A `groupLabel` part gets `aria-hidden="true"`. The items of a closed popup
  lose `data-highlighted` at the end of the close animation.
- A `phem-combobox` popup with nothing to show (a text with no match, no `empty` part, and no
  `status` part that shows something) closes on the first Escape, and the text stays, as in Base
  UI. The second Escape clears the text. Before, the first Escape cleared the text and opened the
  popup with all the items.
- An input of a `phem-combobox` that the user empties closes the popup, as in Base UI. The next
  ArrowDown opens it with all the items. With `openOnInputClick`, or with the input in the
  popup, the popup stays open.
- With `autoHighlight: true`, a `phem-combobox` gives the highlight to the first item only after
  the user types a text, or when an arrow key opens the popup. The pointer that leaves the items
  removes the highlight, as in Base UI, and the next ArrowDown goes to the first item. Before, the
  first item got the highlight again at each render.
- A choice in a `phem-combobox` with a list of the server and no selection (an Autocomplete)
  writes the label of the item in the input. The `input` and `change` events go after the event
  of the click, so the server searches the label. An `onClick` handler of the item does not have
  to set the text of the input.

## 0.6.1 (2026-11-21)

- `phemc mcp` has the `--project <dir>` option: the project root, for an agent that starts the
  server in another directory (for example Cursor and VS Code, with `${workspaceFolder}`). The new
  doc "Connect a coding agent to the MCP server" (`docs/mcp-server.md`) shows the setup for Claude
  Code, Cursor, VS Code, Codex and a container.

## 0.6.0 (2026-11-20)

- The website has `/llms-full.txt`: all the docs in one file, in the order of the navigation,
  without the changelog. `/llms.txt` links to it.
- The check hook of the Claude Code plugin checks only the files of the project of the session:
  a file in another directory could come with its own `vendor/bin/phemc`, and the hook never runs
  it.
- `make eval-agents` runs the agent eval of the Claude Code plugin: real `claude -p` sessions on
  eight UI tasks, with and without the plugin, scored with `phemc check` and the tags of each
  task (`editors/claude-code/evals/`).
- The Claude Code plugin (0.2.0) starts `phemc mcp` of the project, has a `phem` skill (the
  workflow, the new cheatsheet and the list of the docs) and a `phem-ui` skill (the components of
  the installed packages), and runs `phemc check` after each write or edit of a `.phem` file: an
  error goes back to Claude, which corrects the file. New doc: "Phem cheatsheet"
  (`docs/cheatsheet.md`, `phemc docs cheatsheet`), the syntax on one page and the rules that are
  easy to break.
- New `phemc mcp` command: a Model Context Protocol server on stdin and stdout for the coding
  agents. Its tools give the texts of `phemc search`, `docs`, `components` and `examples`
  (`phem_search`, `phem_doc`, `phem_components`, `phem_component`, `phem_examples`), and
  `phem_check` checks a file of the project or a code in place of it, with the diagnostics of
  this file only. The server reads the project again for each call, and its tools write nothing.
  See "Connect the agent to the MCP server" in `docs/ai-agents.md`.
- `phemc examples <key>` shows the code of an example as a complete file: the `use` statements
  that it needs, the top-level constants and the classes that it uses, the example without its
  docblock (the text is above it), then its helpers. A component of the examples that another
  example uses (an icon, a part of a demo, also in another file) is a helper: it is not an
  example of its own.
- Fix: a comma separates the words of an `@aliases` docblock tag, so an alias can have more than
  one word (`@aliases popup window`). Before, each word was an alias of its own.
- `phemc search` does not score the list of the components that an example uses (it stays in
  the context of the result), so an example does not rank above a component that it only uses.
- New `phemc docs`, `phemc components`, `phemc examples` and `phemc search` commands give a
  coding agent the texts that it needs, with the installed versions: the docs of Phem (in the
  `phemc` binary), the components of the app and of the packages (docblocks, props with their
  defaults and enum cases, and the parts of each family from `#[Context]` and `#[Provide]`), and
  the examples and the guide of a package. Each text has a stable key (`events#poll-the-server`,
  `Acme\Ui\Dialog`, `acme/ui#naming`). The search is lexical (BM25) and gives the same result
  each time. `phemc search --eval <file>` runs a retrieval eval and fails under 100 % recall.
  `--format json` prints JSON for the tools. The new doc "Use Phem with coding agents" shows the
  workflow and a text to copy into `AGENTS.md` or `CLAUDE.md`.
- A package can give examples (`extra.phem.examples`) and a guide for agents
  (`extra.phem.guide`), and the other names of a component in an `@aliases` docblock tag. An app
  build never compiles the examples. `phemc build`, `check` and `watch` compile them with
  `--examples-of <package>`, for the demo of a package.
- `phemc check <file>` and `phemc check -` (stdin, with `--stdin-path`) check one file: the
  project compiles with it, and only its diagnostics show.
- Fix: the first focus of a `phem-dialog` does not scroll the dialog and the content of its
  popup, as in Base UI. Before, a viewport that scrolls (the "outside scroll" layout) opened at the
  bottom of a tall popup: the browser gave the focus while the start transition moved the popup
  out of the screen, and scrolled to it. Only a drawer went back to the top.
- Fix: a `phem-combobox` with `multiple` and a list of the server removes a kept item from the
  list when its chip goes, also when the morph of the answer changes only the chips. Before, the
  item stayed with `aria-selected="true"` when the chips were in a component of their own (for
  example a class component around them), because phem morphs only the components that changed,
  and the list did not change.
- `phem:error` gives the ids of the DOM events of the request in `detail.ids`, as `phem:send`,
  `phem:receive` and `phem:done` do, and `phem:queue` gives the id of its DOM event in
  `detail.id`. A listener can tell which DOM event failed.
- A choice of `phem-combobox` that shows before the answer hides only the error message of its
  own event: the failure of another event of the same handler shows the message. The chip of the
  `chipTemplate` part keeps a `$` and a `{value}` of the label as they are. A choice ends also
  when a morph moves the combobox before the answer: its chip loses `data-pending`.
- The `multiple` selection mode of `phem-combobox` also works with a list of the server, for a
  form that sends the choices on submit: the server searches, and the browser keeps the chosen
  items. A click on an item with no handler adds a chip from the `chipTemplate` part, where
  `{value}` in the attributes is the value of the item (for example
  `<input type="hidden" name="reviewers" value="{value}">`). The chips that the browser made stay
  through the morph, until a chip of the server for the same value replaces them. A chip that the
  server renders with no `hidden` is a first value, and a server render that removes it removes
  the value. The form fields of a hidden chip get `disabled`, so a form sends only the chosen
  values. In phem/ui-base, `selectionMode="single"` or `"multiple"` gives the selection to the
  browser also with a list of the server, and with a `name` each `ComboboxChip` with a `value`
  (and the chip of a `ComboboxChipTemplate`) has a hidden input with its value.
- A `phem-combobox` with a list of the server shows a choice before the `onClick` handler of the
  item answers. With `multiple`, a click on an item that is not chosen adds a chip from the new
  `chipTemplate` part (a `<template>`: `{label}` is the label of the item), and the item gets
  `aria-selected="true"`. With the `single` selection mode, the browser selects the item, as
  before. While the handler runs, the chip (or the `clear` parts of the `single` selection mode)
  gets `data-pending`, and the chip stays through the morph of another event. The answer shows the
  server render. When the handler fails, the part gets `data-failed`, phem shows no error message,
  and after one second the choice goes: the chip leaves, or the selection is cleared.
- Fix: a click on an item of a `phem-combobox` with the `single` selection mode and a list of the
  server sends the `input` and `change` events of the label after the event of the click, as with
  `multiple`. Before, the search went first: its server render did not have the item, so the
  `onClick` handler of the item did not run (the server answered 409, and the page loaded again).
  The input still shows the label at once.
- Fix: the highlight of the keyboard in a `phem-combobox` stays when the pointer leaves the items,
  also on an item that the pointer highlighted before. Before, the item lost the highlight, for
  example the first chosen item of a `multiple` combobox after the user emptied the input, when
  the list changed under the pointer.
- Fix: a `phem-combobox` with the `single` selection mode and a list of the server keeps the text
  that the user types when the server render marks the item that the browser already selected
  (for example with a bound value). Before, the answer of the search wrote the label of the item
  in the input again, for example `Lindsay Walton` after the user deleted a letter.
- Fix: a `phem-combobox` with the `single` selection mode and a list of the server keeps a new
  selection when the next server render removes the item of the old selection. Before, the input,
  the `value` part and the selection went empty, for example after a choice with Enter in a
  search that still showed the old selected item.
- Escape on the closed popup of a `phem-combobox` clears the selected item and the chips too, as
  in Base UI, not only the text: a shown `clear` part gets the click (with its handler), and with
  `multiple` and a list of the server, the `chipRemove` of each chip gets a click. When the
  selection goes, the item that the browser kept for it leaves the list at once, and the `status`
  parts with no text to search do not wait for the server.
- The `single` selection mode of `phem-combobox` removes the selection when the user deletes all
  the text of the input, as in Base UI: the `value` part gets `""`, the `clear` part hides, and
  the input stays empty when the popup closes. An input in the popup (a search) keeps the
  selection.
- The `single` selection mode of `phem-combobox`
  (`data-phem-combobox-selection-mode-value="single"`) also works with a list of the server, as
  the Async search of Base UI: the server searches, and the browser keeps the selection. A click
  on an item selects it, writes its label in the input and sends the `input` and `change` events,
  so a bound `value` part sends the value of the item. The label of the selection is not a
  search: the event of the input gives `""` in `$e->value` (and a `phem:bind` input gets `""`).
  The browser keeps the selected item in the list: a server render that does not have it keeps
  it at the end of the list. When the popup closes, the input gets the label of the selection
  again. The `clear` part shows only while an item is selected, and a popup that opens has the
  highlight on the selected item. In `phem/ui-base`, `phem:bind` on `Combobox` (with no
  `multiple`) gives the `single` selection mode, with a hidden input of the selected value,
  `ComboboxItem` is selected when its `value` is the bound value, and the new `label` prop of
  `ComboboxItem` gives its `data-label`. The Async search (single) demo searches in the
  `onChange` handler of the input with a repository service.
- A `phem-combobox` with `multiple` has no free text, as in Base UI: when the popup closes, the
  text of the input goes (with its `input` event), and the chips stay. A popup that opens before
  the user types has the highlight on the first chosen item, and so does an input that the user
  empties. With a list of the server, a choice while the input has a text closes the popup, and
  then the text goes: the event of the click goes first. The browser keeps the chosen items in
  the list while their `chip` part (with the `data-value` of the item) shows. In `phem/ui-base`,
  a `Combobox` with `multiple` opens on a click on the input. The Async search (multiple) demo
  searches in the `onChange` handler of the input with a repository service.
- The `status` part of `phem-combobox` shows the state of a search of the server with its parts
  (the elements with `data-phem-combobox-status`): `pending` while the event of the input runs,
  `error` when it failed (the items get `hidden`, and phem shows no error message), `idle` with no
  text and no item, and `empty` when no item matches the text. The text of an input with no
  `phem:bind` stays through the morph. In `phem/ui-base`, `ComboboxStatus` takes the `idle`,
  `pending` (with a spinner), `empty` and `error` texts, and hides when it has no text to show.
- The `value` of an event (`$e->value`) is the text of the user when a controller shows another
  text in the field (`phemValue`, for example the inline completion of `phem-combobox`), as the
  value of a bound field already was.
- A `phem-combobox` with its input in the popup (a searchable select) gives the popup
  `role="dialog"`, as in Base UI. The trigger gets `aria-haspopup="dialog"`, `aria-controls` to
  the popup while it is open, and `data-placeholder` while no item is selected. In
  `phem/ui-base`, `ComboboxIcon` gets the icon color of Base UI.
- A `phem-combobox` with a client filter and the new `multiple` selection mode
  (`data-phem-combobox-selection-mode-value="multiple"`) keeps the chosen items in the browser,
  as the Combobox of Base UI with `multiple`. A choice sends no event to the server. A click on
  an item adds or removes its value, and the `chip` parts with a `data-value` show only for the
  chosen values, in the order of the choices. A `chipRemove` and the `clear` part remove the
  values. A choice clears the text of the input, and closes the popup when the input had a text.
  The controller dispatches `phem-combobox:change` with the array of the values. While a value is
  chosen, the input has no `placeholder` and gets the `aria-description` of its
  `data-phem-combobox-description` attribute (`{count}`), and the new `chips` part keeps its
  `aria-label`. As in Base UI, the `chips` part gets `role="toolbar"` while a chip shows, the
  focus on a chip closes the popup, a press on an `inputGroup` out of the input and its parts
  gives the focus to the input, and an `inputGroup` gets `data-placeholder` while no item is
  selected (also in the `single` selection mode).
- **Breaking**: In `phem/ui-base`, a `Combobox` with `multiple` and a `filter` keeps the chosen
  items in the browser (the `multiple` selection mode). Render a `ComboboxChip` with the `value`
  of its item for each item, and give no handler to the items and to the `ComboboxChipRemove`.
  A handler that toggles the item on the server now runs after the choice of the browser. Set
  `selectionMode="none"` to keep the choice on the server. `defaultValue` can be a list, and
  `ComboboxInput` has a `selectedDescription` prop for the `aria-description` of the chosen items.
  `ComboboxChips` is now the row of the chips, as the Chips of Base UI: put it in a
  `ComboboxInputGroup`, the box around it. `ComboboxChip` (now a `<div>`) and
  `ComboboxChipRemove` get the classes of the Multiple select demo of Base UI.
- A `phem-combobox` with a client filter keeps its items and its highlight while its popup
  closes, as in Base UI. Before, a choice wrote the label of the item in the input, and the
  closing popup showed all the items again, with no highlight. Escape after a text with no match
  also showed all the items. The next open filters again. An item that the filter hid also gets
  its `data-selected` and `aria-selected` now.

## 0.5.0 (2026-11-18)

- **Breaking**: The reply of a handler moves from `Phem\Event` to the new `Phem\Reply` class. A
  handler declares `Reply $reply`, at any position, alone or with `Event $e`, and calls
  `$reply->toast()`, `$reply->announce()`, `$reply->refresh()`, `$reply->clearFiles()` and
  `$reply->dispatch('saved', ['id' => 1])`. `Phem\Event` has only the input of the event now:
  `toast()`, `announce()`, `refresh()`, `refreshes()`, `clearFiles()`, `clearsFiles()` and the
  `dispatcher` property are removed, and `Event::fromArray()` has no `$dispatcher` parameter.
  `HandlerMiddleware::handle()` and `HandlerCallMiddleware::handleCall()` get the `Reply` after
  the event: `handle(\Closure $handler, Event $event, Reply $reply, \Closure $next)`. A unit test
  of a handler checks `$reply->refreshes()` and `$reply->clearsFiles()`. The work of an
  `#[Async]` handler logs a warning for a `$reply->refresh()` or a `$reply->clearFiles()`, as for
  a toast. `phemc` gives the error E047 for a handler call in the markup that gives an argument
  to a `Reply` parameter, as for an `Event` parameter.
- A `phem-navigation-menu` in a content of another navigation menu (a nested menu) gives its
  arrow keys to that content, as in Base UI. The arrow keys in the content move the focus
  between its links and the triggers and the links of the nested menu, from the last one to the
  first one. Before, ArrowRight on the trigger of a vertical nested menu opened it, and the
  arrow keys in the content skipped that trigger. Enter, Space, a click and the pointer still
  open the nested menu. The docs no longer say that a nested menu is not supported.
- The pointer that leaves the trigger of a hover popup (`phem-popover` and `phem-menu` with
  `openOnHover`, and a submenu) away from the popup closes it at once, as the `safePolygon` of
  Base UI. The safe space is now the triangle from the point where the pointer left the trigger
  to the popup, and the gap between them. Before, it was the shape around the trigger and the
  popup: with a tall submenu, it covered the items below the trigger, so a move down over the
  triggers of several submenus kept them all open for a time.
- In a `phem-menu` with a filter (`input` part), the highlight on another item (with the pointer
  or the arrow keys) closes an open submenu, as the focus does in a menu with no filter. Before,
  the input kept the focus, so the submenu stayed open while the pointer was on other items.
- In a `phem-menu` with a filter, the arrow keys open and close a submenu, as in Base UI.
  ArrowRight in the input opens the submenu of the item with the highlight, when the caret is at
  the end of the text: the input of the submenu gets the focus (or else its first item). ArrowLeft
  in the input of a submenu closes it, when the caret is at the start of the text. A submenu that
  closes gives the focus back to the input of the menu, and its trigger keeps the highlight.
  Before, only Enter opened the submenu, and Escape gave the focus to the trigger of the submenu.
- A popup of `phem-popover`, `phem-tooltip`, `phem-menu`, `phem-context-menu`, `phem-combobox`,
  `phem-select` and `phem-navigation-menu` goes to its place at once, also with a CSS transition
  of `top` and `left`.
  The transition animates only the move of an open popup to another trigger, as in Base UI.
  Before, the transition also moved the popup from the corner of the viewport on the open, and
  delayed the popup behind its trigger on a scroll.
- A popup in the top layer (an open `popover`) gets `position: absolute` and a place in the
  page, as in Base UI. A scroll of the page moves it with its anchor in the same frame. Before,
  it had `position: fixed`, and the client moved it after the scroll, so a fast scroll showed
  the popup behind its trigger. A popup with an anchor in a `fixed` or `sticky` box, or at the
  point of the pointer, keeps `position: fixed`.
- Nested drawers of `phem-dialog` work as in Base UI:
  - Each dialog around an open dialog counts the open dialogs at all levels in
    `--nested-dialogs` and `--nested-drawers`. With three open drawers, the first one gets `2`
    and the second one gets `1`. Before, only the dialog directly around it changed, so the
    first drawer did not go back in the stack.
  - The count changes when the close of a dialog starts. Before, it changed at the end of the
    close animation, so the dialogs behind moved only after it.
  - The popup of a drawer gets `--drawer-height` (its own height) while a drawer in it is open
    or closes, and while it closes. With `height: var(--drawer-height, auto)`, the drawer behind
    gets its own height back with an animation. A drawer in a drawer gets
    `--drawer-height: initial` when it keeps no height, so it does not inherit the value of the
    drawer around it. Before, only a drawer with snap points got `--drawer-height`.
- A dialog of `phem-dialog` in an open dialog gets its own `--nested-dialogs` (and
  `--nested-drawers` for a drawer): `0` when no dialog is open in it, as in Base UI. Before, it
  inherited the value of the dialog around it, so a stack style moved and scaled the two dialogs
  in the same way, and the dialog in front covered the dialog behind.

## 0.4.11 (2026-11-18)

- `phem:lock` disables the element of a handler while its event runs:
  `<button onClick={{ submit }} phem:lock>`. At the event, the browser gives the element
  `aria-disabled="true"` at once, before the request goes. The element keeps the focus and sends
  no other event until the answer. The server keeps no loading state. `phemc` warns about
  `phem:lock` on an element with no handler (W006).
- A panel of `phem-collapsible` and `phem-accordion` that the search of the browser (Ctrl+F)
  finds opens with no animation, as in Base UI. It gets `data-instant` and the `auto` size at
  once. Before, the height animation moved the text that the browser scrolled to.
- A closed panel of `phem-collapsible` and `phem-accordion` gets `0px` in its
  `--<name>-panel-height` and `--<name>-panel-width` variables at the end of the close. Before,
  a panel with `hidden="until-found"` kept its size in px, and got its open height again as an
  empty block after the close.

## 0.4.10 (2026-11-17)

- Fixes of the popups, the menu and the toasts:
  - The morph of an event keeps the `trigger-id` value of `phem-popover`, `phem-menu`,
    `phem-tooltip` and `phem-dialog`, and the attributes of a detached trigger
    (`data-popup-open`, `aria-expanded`). Before, the popup lost its active trigger.
  - The payload of a `<span>` viewport is in a `<span>`: before, a `<div>` put the text on a new
    line.
  - A `phem-dialog` that opens with its `open` value shows the payload of the trigger of its
    `trigger-id` value.
  - The filter of `phem-menu` shows again only the items that it hid: an item that the server
    hides stays hidden. The reset of the query at the close dispatches an `input` event.
  - The update of a toast with its id makes its parts again from the template: it can add a
    title or an action. A toast with an anchor gets its place after it shows, so its size is not
    zero.
  - `Toasts::show()` and `$e->toast()` throw an `InvalidArgumentException` for `data` that is a
    list or that has an array or an object as a value. `Toast::fromDetail()` keeps only the
    names with a scalar value or `null`.
- A toast has the options of `toastManager.add()` of Base UI: `$e->toast()` and `Toasts::show()`
  take an `id` (a toast with the same id updates the toast on the screen, with `data-update-key`
  and `data-updated`), an `action` (a `[data-phem-toast-action]` button that calls the `onCall`
  handler around the toasts), `data` (the `[data-phem-toast-data]` parts), an `anchor` (the toast
  shows next to the element, with the `side` and `side-offset` values and a
  `[data-phem-toast-arrow]` part) and a `viewport` (the `name` value of the `phem-toast` element
  that shows it). A click on a `data-phem-toast-show` element shows its toast at once. The
  `loading` type is new. `Phem\Toast` has the new options. See docs/controllers.md.
- A drawer of `phem-dialog` opens with a swipe from the edge of the screen: the new `swipeArea`
  part. The new `virtual-keyboard` value gives the popup the height of the keyboard of the device
  in `--drawer-keyboard-inset`. The new `phem-drawer-provider` controller gives the page an indent
  while a drawer in it is open (`data-active` and `--drawer-swipe-progress`). `phem-dialog`
  dispatches `phem-dialog:open`, `phem-dialog:close` and `phem-dialog:swipe`, and the `viewport`
  and `backdrop` parts get `--drawer-swipe-progress` during a swipe. A drawer that opens scrolls
  its viewport and its content back to the top: before, the first focus of the browser scrolled
  them to the last button. A swipe that the close confirmation stops gives the drawer its place
  again. See docs/controllers.md.
- `phem-menu` has several triggers, as `phem-popover`: the `trigger` parts and the detached
  triggers with `data-phem-menu-for`. While a menu that is not modal is open, a press on another
  trigger moves it there. The `viewport` part shows a copy of the `<template data-payload>` of the
  `data-phem-menu-payload` of the trigger, the `trigger-id` value is the `id` of the active
  trigger, and the `open` action takes a `triggerId` param. Each trigger gets its own
  `aria-expanded`. A menu with an `input` part filters the items of its `list` part, with the new
  `empty` and `clear` parts, the `data-label` attribute of an item, and the new `auto-highlight`
  and `filter` values. The arrow keys move the highlight while the input keeps the focus. See
  docs/controllers.md.
- `phem-dialog` has several triggers, as `phem-popover`: the `trigger` parts and the detached
  triggers with `data-phem-dialog-for`, for example an item of a menu. Each trigger gets its own
  `aria-expanded`, the `payload` part shows the `data-phem-dialog-payload` of the trigger, the
  `trigger-id` value is its `id`, and the `open` action takes a `triggerId` param. The new
  `confirm-close` value opens another dialog on a request to close when the user changed a field,
  and a `[data-phem-dialog-discard]` element in it closes the two dialogs and resets the fields.
  The new `final-focus` value gives the focus to an element after the close. See
  docs/controllers.md.
- A preview card of `phem-popover` (`open-on-hover` with link triggers) moves at once to the next
  link that gets the keyboard focus, and the focus out to that link does not close it. Before, the
  card closed and opened again after the delay. The `open` action does not move the focus into a
  preview card. See docs/controllers.md.
- `phem-popover` has several triggers, as `phem-tooltip`: the `trigger` parts and the detached
  triggers with `data-phem-popover-for`. A click on another trigger moves the open popup. The
  `viewport` part shows a copy of the `<template data-payload>` of the `data-phem-popover-payload`
  of the trigger, so a payload can have markup (also in a tooltip). The `trigger-id` value is the
  state of the active trigger, and the `open` action takes a `triggerId` param. Each trigger gets
  its own `aria-expanded`. See docs/controllers.md.
- `phem-tooltip` has several triggers, as the detached triggers of a Base UI tooltip: the
  `trigger` parts, and the elements anywhere in the page with `data-phem-tooltip-for` and the `id`
  of the controller element. The popup moves to the trigger under the pointer or with the focus,
  and its `viewport` part shows the `data-phem-tooltip-payload` of that trigger, with
  `data-current`, `data-previous` and `data-activation-direction` for an animation. The popup
  gets `--popup-width` and `--popup-height`. The `open` and `trigger-id` values are the state, and
  the `show` action takes a `triggerId` param. See docs/controllers.md.
- `phem-combobox` has the highlight values of the Base UI Autocomplete: `auto-highlight` takes
  `always` (an open list always has a highlight), `keep-highlight` keeps the highlight when the
  pointer leaves the items, and `highlight-item-on-hover="false"` stops the highlight on hover.
  A combobox with no `popup` part has an inline list that is always open (a command palette).
  The `grid` value makes the list a grid of `row` parts, with the arrow keys of a grid. See
  docs/controllers.md.
- `phemc` passes a variable with the name of a Twig word operator (`matches`, `in`, `and`…) to
  its template when it is in the place of an operand: `{% for id, name in matches %}`. Before, it
  read the word as the operator, and the template had no variable.
- The input of `phem-combobox` can be in the popup, as the Input inside the Popup of a Base UI
  combobox: a `trigger` opens the popup with the focus in the input, a `value` part that is not an
  input shows the label of the selection or its `placeholder`, and a choice gives the focus back
  to the trigger. See docs/controllers.md.
- A `group` of `phem-combobox` gets the name of its new `groupLabel` part (`aria-labelledby`), as
  the GroupLabel of a Base UI combobox. Before, a group had no name.
- The `value` part of `phem-select` takes a `data-phem-select-template` for two values or more
  (`{first} (+{others} more)`), and `data-phem-select-markup` to show a copy of the markup of the
  selected item, as the `children` function of a Base UI `Select.Value`. See docs/controllers.md.
- `phem-otp-field` has a `normalize` value (`uppercase` or `lowercase`) that changes the
  accepted characters before the state, as the `normalizeValue` prop of a Base UI OTP field.
- A fallback of `phem-avatar` with `data-phem-avatar-delay` uses its own delay, as the `delay`
  prop of a Base UI `Avatar.Fallback`. Render it with `hidden`: it does not show before the
  controller connects. See docs/controllers.md.
- A link tab (`<a href>`) of `phem-tabs` opens its link on Enter and on Space, as the link tabs of
  Base UI. Before, Enter and Space selected the tab and did not open the link.
- A `phem-checkbox-group` with a `data-value` inside another group is an item of that group, as
  the Nested parent checkbox of Base UI: it is checked when all its items are checked, the outer
  parent is indeterminate when some of them are checked, and the outer parent checks and
  unchecks all of them. See docs/controllers.md.
- A panel of `phem-accordion` with `data-phem-accordion-hidden-until-found`, or of
  `phem-collapsible` with `data-phem-collapsible-hidden-until-found`, has `hidden="until-found"`
  when it is closed, as the `hiddenUntilFound` prop of a Base UI panel. Before, only the
  `hiddenUntilFound` value of the root did this.

## 0.4.9 (2026-11-17)

- **Breaking**: `$e->toast()`, `Toasts::show()` and `new Toast()` give a toast with no type by
  default, as in Base UI: the toast gets no `data-type`. Before, the default was
  `ToastType::Info`. Give `ToastType::Info`, or call `Toasts::info()`, for an info toast.
- **Breaking**: `phem-context-menu`: a release of the right button on an item clicks it at once
  on macOS (more than 1 px from the point of the open), not after 500 ms. On the other systems,
  which send `contextmenu` after the release, the release does not click an item, as in Base UI.
- `phem-tooltip`: a focus that moves from one trigger to the next (Tab) ends the close of the
  other tooltip at once, so the page shows one tooltip at a time, as for the pointer.
- `phem-menu`: when a submenu closes before the 150 ms of the pointer on a sibling item, the
  item gets the highlight at once, and the trigger of the submenu loses it.
- `phem-select`: the text of the selected item is on the text of the value also when the popup
  has a margin or a transform (`translate: 0 1px`). A popup over the trigger that gets smaller
  gives its list the height of its content box in `--available-height`, so a list with
  `max-height: var(--available-height)` scrolls, and the popup stays over the trigger.
- `phem-number-field`: a space goes in the input only when the format has one (for example the
  group separator of `fr-FR`): in `en-US`, "1 2" gives "12", as in Base UI.
- **Breaking**: Home and End do not move the focus in a `phem-toolbar`, as in Base UI. Before, they
  went to the first and to the last item.
- The tab stop of `phem-tabs` is the tab with the last focus, also after the morph of an event.
  Before, Tab into the list went to the selected tab. An arrow key with Shift does not move the
  focus.
- The `indicator` of `phem-tabs` keeps the fractions of a pixel, and does not count the border of
  the list. Before, the line was up to 0.5px off, and moved by the width of the border.
- A press on a `phem-slider` gives the focus to the thumb with no focus ring. A single thumb gets
  `z-index: 1` only during the press. In a range, the thumb of the press gets `z-index: 2` and the
  thumb of the last change `z-index: 1`.
- `phem-scroll-area` removes `data-scrolling` at the end of a drag of a thumb, not 500 ms after it.
  The size and the offset of a thumb keep the fractions of a pixel.
- **Breaking**: `phem-number-field` does not handle PageUp and PageDown, as in Base UI. Use Shift
  with an arrow key for the large step.
- **Breaking**: Enter in a `phem-number-field` does not format the text. Only a blur does. Enter
  puts the value of the hidden input in the limits, so a form submit gets a valid value, and
  sends `phem-number-field:commit` with the reason `keyboard`. Before, the reason was
  `input-blur`.
- **Breaking**: the input of a `phem-number-field` gets `inputmode="numeric"` (on iOS `decimal`
  with a `min` of 0 or more, else `text`). Before, it was `decimal`.
- **Breaking**: the first step of a `phem-number-field` with no value goes to 0 in the limits
  (`min` when `min` is more than 0, `max` when `max` is less than 0). This is one step, also for
  a wheel step or a scrub of many steps. Before, the step started from 0 (or from `min`), so
  ArrowUp gave 1 and ArrowDown gave -1.
- `phem-number-field` takes one sign, one decimal separator, one currency sign and one percent
  sign, and a minus sign only when the value can be negative. It reads the digits of other
  scripts (Arabic-Indic, Persian, fullwidth, Han), and the Arabic and fullwidth separators.
- The scrub area of `phem-number-field` locks the pointer on the body, and not on WebKit. A press
  with no movement is a click, so a click on the label focuses the input. The controller sends
  this click only when the pointer was locked: else the browser sends it. A touch press on a
  button waits 50 ms before the repeat, so a scroll does not change the value.
- **Breaking**: the slots of a `phem-otp-field` get `type="text"` (or `password` with `mask`).
  `phem-otp-field:complete` comes when a typed character fills the code, and at each paste of a
  full code (also the same code). Before, a change of a character in a complete code sent it,
  and a paste of the same code did not.
- `phem-otp-field` waits for the end of an IME composition, and a slot with two characters fills
  two slots, in the order of the text of the slot (as in Base UI). The root gets `role="group"`
  and `aria-labelledby`, and the slots get `autocorrect`, `enterkeyhint` and `maxlength` on the
  first slot.
- **Breaking** An open panel of `phem-collapsible` and `phem-accordion` has the `auto` size in
  `--collapsible-panel-height` and `--collapsible-panel-width` (`--accordion-panel-height` and
  `--accordion-panel-width`) at the end of its open animation, and on load. Before, the size
  stayed in px, so content that grew after the open was cut. A close measures the panel again, so
  the close starts from the real height. CSS that uses the variables in `calc()`, in `max-height`
  or in a keyframe of an open panel must change: use them only in `height` (or `width`), and put
  the closed size on `[data-starting-style]` and `[data-ending-style]`.
- The header of a closed `phem-accordion` item gets `data-closed`, also after the morph of an
  event. Before, it got only `data-open` when its item was open.
- **Breaking**: `phem-toast` puts a new toast first in the DOM, as Base UI. Tab goes to the newest
  toast first, and `--toast-index` is 0 for the first toast. `phem.css` shows the stack with
  `flex-direction: column-reverse`, so the newest toast stays at the bottom. A stack style of an
  application that uses the DOM order (`flex-direction: column`, `:last-child`) shows the toasts in
  the other order: use `--toast-index` and `--toast-offset-y`.
- **Breaking**: A `phem-toast` toast with no type, or with a type that is not `info`, `success`,
  `warning` or `error`, has no `data-type`. Before, it had `data-type="info"`. A toast of
  `$e->toast()` and `Phem\Toasts` still has `data-type="info"` by default.
- **Breaking**: `Phem\Toast::$type` is nullable. `Toast::fromDetail()` gives a `null` type for a
  detail with no type, or with a type that the controller does not know, as the `phem-toast`
  controller does. Before, it gave `ToastType::Info`. So `assertToast($message, ToastType::Info)`
  fails for such a toast, and `Toast::detail()` has no `type` key for a toast with no type.
- The time of a `phem-toast` toast goes on after a hover, a keyboard focus or a short swipe.
  Before, the full time started again. The time also stops while the browser window does not have
  the focus.
- A swipe of a `phem-toast` toast keeps the axis of its first move, and the toast follows the
  pointer with no transition. The toast gets `data-swipe-direction` at the first move in a
  direction of the swipe. Before, a diagonal swipe moved the toast on two axes.
- The focus does not move to another toast after a mouse click on the close button of a
  `phem-toast` toast. Escape still moves the focus, also after a mouse click on the toast. The
  close button gets `aria-hidden="true"` while the stack is not expanded and the button has no
  focus.
- **Breaking**: `phem-combobox` with no selection (the default `selectionMode` `none`, an
  Autocomplete) and no `autoHighlight` opens on ArrowDown or ArrowUp with no highlighted item, as
  in Base UI. The next key highlights the first or the last item. Before, the key that opened the
  popup highlighted an item. The `single` selection mode and the `multiple` value keep the
  highlight at the open.
- **Breaking**: in all the modes of `phem-combobox`, Enter on an open popup with no highlighted
  item closes the popup, and the form still submits. The `single` selection mode shows the label
  of the selected item again. Before, Enter left the popup open.
- **Breaking**: in all the modes of `phem-combobox`, the highlight of the pointer goes when the
  pointer leaves the items, and the `both` and `inline` modes show the text of the user again. A
  highlight of the keyboard stays. Before, the last item under the pointer kept the highlight.
- A clear of a closed `phem-combobox` (a click on the `clear` part, or the second Escape) keeps
  the popup closed. Before, the `input` event of the clear opened it.
- `phem-combobox` gives `aria-haspopup="listbox"` and `data-list-empty` to the input. A `trigger`
  part gets `aria-haspopup="listbox"`, `aria-expanded`, `data-popup-open`, and `aria-controls`
  while the popup is open. An `inputGroup` part gets `role="group"` and `data-popup-open`. The
  attributes stay through the morph.
- **Breaking**: the popup of a preview card (`phem-popover` with `open-on-hover` and a link
  trigger) no longer gets `aria-hidden="true"`, as in Base UI. A screen reader can read the card
  in the reading order of the page. Its links and fields keep `tabindex="-1"`. Put
  `aria-hidden="true"` in the markup of the popup to keep the old behavior.
- **Breaking**: `phem-tooltip` closes at the press of the pointer on its trigger
  (`pointerdown`), before the click, as in Base UI. Enter and Space still close it at the click. A
  test that clicks the trigger and expects the open tooltip in the click handler must change.
- `phem-tooltip`: when a tooltip of a group opens, the tooltip that closed before it gets
  `data-instant="delay"` while its close animation runs, so a `[data-instant]` rule shows one
  tooltip at a time.
- `phem-popover`: a click outside on an element that takes no focus gives the focus back to the
  trigger, as in Base UI. A popover that the hover opened and a preview card keep the focus where
  it is. Each focus return to the trigger (Escape, a `close` part, a click outside) now uses
  `preventScroll`, so the page does not scroll to the trigger.
- **Breaking**: `phem-navigation-menu`: a click on a trigger that the pointer opened 500 ms or
  more before closes the menu, as in Base UI. Before, the first click always kept it open.
- **Breaking**: `phem-navigation-menu`: Escape, a link with `close-on-click` and the `close` action
  give the focus back to the trigger only when the focus is in the content, in the popup, on that
  trigger or on the page body, as in Base UI. Before, Escape with the focus on another trigger
  moved the focus to the trigger of the open item. The pointer out, a click outside and the focus
  out never move the focus.
- **Breaking**: `phem-navigation-menu`: the `--popup-width`, `--popup-height`,
  `--positioner-width` and `--positioner-height` variables are `auto` at rest. They have px values
  only during the size transition from one item to another, and go back to `auto` when the `width`
  or `height` transition of the popup ends. The positioner gets the new size at once. Before, they
  kept the px size of the content, and content that grew in the open popup was cut.
- `phem-navigation-menu` gives `data-open` to the `nav`, the lists and the arrow while an item is
  open, `data-side` and `data-align` to the popup in a positioner, and `tabindex="-1"` to the
  popup. It keeps them after the morph of an event.
- `phem-navigation-menu`: the first move from one trigger to another animates the position of the
  popup. Before, only the next moves animated it.
- `phem-navigation-menu`: the arrow is at its place at the first open. Before, it slid in from the
  place of the last content.
- `phem_position.js`: `place()` and `unposition()` take `mirror` elements, which get the
  `data-side` and the `data-align` of the popup. `Popup` (phem_popup.js) takes a `mirror` option.
- `phem-menu`, `phem-context-menu` and `phem-select`: a touch outside closes the popup at the end
  of the touch (in 1 s), or when the touch moves more than 10 px, as in Base UI. Before, the popup
  closed at the start of the touch. A long touch does not close it.
- **Breaking**: `phem-select`: a popup over the trigger stays over it when it is too tall for the
  viewport: it gets smaller and its list scrolls. Give the list `overflow-y: auto` and
  `min-height: 0` in a popup with `display: flex; flex-direction: column` (in a
  `:not([hidden])` rule, not in the `style` attribute). The popup goes next to the trigger only
  near an edge of the viewport, or when it would be less than 100 px high (or less than the full
  height of a list that is shorter than 100 px). A popup over the trigger stays 5 px from the left
  and the right of the viewport, not `collisionPadding`. The trigger of a popup over it gets
  `data-popup-side="bottom"`, not `none`. A press of the mouse outside closes the popup at the
  press, and the focus goes back to the trigger.
- `phem-select`: the text of the selected item is exactly on the text of the value: the controller
  does not round the top of the popup. A mouse open with no value highlights the first item, and
  the highlight goes away when the pointer leaves the items. The typed text stays for 750 ms, and
  a new text starts after the selected item. The scroll arrows scroll one item each 40 ms, and the
  item with the focus does not go under an arrow. The highlighted item gets `tabindex="0"`, and
  the other items `tabindex="-1"`. A key move keeps the highlight when the list scrolls under a
  pointer that does not move.
- `phem-select`: a mouse selection gives the focus back to the trigger with no focus ring. The
  press on the trigger gives it a focus of the mouse, as in Base UI, and does not select text.
- **Breaking**: `phem-menu` opens at the press of the mouse on its trigger, as in Base UI, and a
  release on an item 200 ms after the press clicks the item. A touch, Enter and Space still use
  the click. A `click` listener that calls `preventDefault()` on the trigger no longer stops the
  open: cancel the `pointerdown`. ArrowUp on a closed trigger no longer opens the menu on its last
  item. A closed trigger has no `aria-controls`: the trigger has it only while the menu is open.
- `phem-menu`: a press outside closes the menu at once, also with the right button, and the focus
  goes back to the trigger. A drag from the trigger to outside the menu keeps it open. Shift+Tab
  gives the focus to the trigger. The highlighted item gets `tabindex="0"`, and the popup of a
  submenu gets `data-nested`. A submenu that the pointer
  entered stays open when the pointer goes to empty space, and closes when the pointer gets to
  another item. Its trigger loses the highlight while the pointer is in the submenu.
- `phem-context-menu` keeps its side near an edge of the viewport and flips its align, as in Base
  UI. Tab does nothing in an open context menu. A release of the right button on an item, 500 ms
  after the open, clicks the item. The popup gets `data-instant="click"` at the open.
- `phem-menubar`: ArrowLeft and ArrowRight in an open menu open the next menu with the focus on
  its popup, and no item highlighted. Shift+Tab gives the focus to the trigger, and the menu stays
  open.
- **Breaking**: the submit of a form locks its buttons with `aria-disabled="true"` in place of
  `disabled`, and a click on a locked button does nothing. The focused submit button keeps the
  focus, as in Base UI. Before, the focus went to `<body>`. Replace a `:disabled` style or a test
  of `button.disabled` for the lock with `[aria-disabled="true"]`.
- `phem-form` selects the text of the first invalid control on a submit. After the submit event of
  the form, the first control with a server error gets the focus and its text is selected. An error
  of the browser, another event of the form and a redirect do not move the focus.
- A link that changes only the hash of the page (`href="#"`) starts no Turbo visit: the browser
  does its native jump. With `data-turbo-action="replace"`, the jump replaces the history entry.
  Before, Turbo loaded the page again and the focus went to `<body>`.
- `phem:poll` keeps its period: the interval starts at the start of the last poll, not at its end.
  A 1000 ms poll with a 200 ms answer sent a poll every 1.2 s. The polls still never overlap.
- **Breaking** `data-instant` gives only the cause of a change of a popup (`click`, `dismiss`,
  `focus`, `delay`, `group`). The CSS stops the animation: add `[data-instant] { transition:
  none }`. Before, a popup with `data-instant` changed at once with no animation. Now a keyboard
  open, a focus open and an Escape close of a menu, a menubar, a popover and a tooltip animate
  when the CSS has no such rule.
- A popup with `align` `start` or `end` and no arrow gets `--transform-origin` at its aligned
  edge (`0%` or `100%`, the other way in a right-to-left page), as in Base UI. Before, the origin
  was the center of the anchor.
- The typeahead of `phem-menu`, `phem-context-menu` and `phem-select` starts a new text after a
  letter that matches no item, as in Base UI. Before, the letters stayed until the timeout, and
  the next letter found no item.
- A press that starts in a popup, a dialog that is not a modal or a navigation menu and ends
  outside it (for example a text selection) does not close it, as in Base UI. Before, the click
  of the press closed it.
- The shared client modules get new options for the next popup changes: the `event` option of
  `dismissable()` and `Popup` (`"pointerdown"` closes a popup at the pointerdown outside, with
  each button), `collision: "context"` in `place()`, the `resetMs` and `from` options of
  `Typeahead`, the `leaveList()` helper and the `settle()` export of `phem_transition.js`. No
  controller uses them yet.
- Tab in a modal `phem-dialog` goes from the last element of the dialog to the first one, and
  Shift+Tab goes back, as in Base UI. Before, only `modal="trap-focus"` kept the focus in the
  dialog: Tab in a `showModal()` dialog went from its last element to the browser.
- A drawer (`phem-dialog` with `swipeDirection`) gives the focus to its popup on open, unless an
  element in it has `autofocus`. Before, the first button got the focus and showed a focus ring.
- The trigger of an open `phem-dialog` gets `aria-controls`.
- A press on the backdrop of a `phem-dialog` does not move the focus to the page. After an open
  with the keyboard, the trigger gets the focus back with its focus ring.

## 0.4.8 (2026-11-16)

- Escape on a `phem-popover` gives the focus back to the trigger only when the focus is in the
  popup. Before, Escape on a preview card that the pointer opened focused the link, and the
  keyboard focus then opened the card again after its delay.
- The tab stop of a `phem-otp-field` is the slot with the focus. Before, Tab from a filled slot
  went to the first empty slot, not out of the field.
- Tab on the last trigger or link of a `phem-navigation-menu` list goes to the next element of the
  page, and the menu closes. Before, the focus went into the content of the viewport again.
- `phem-field` shows a server error again when an event sends the same value again and the answer
  has no new HTML for the field: a submit of the form, an event of the control, or each event for
  a control with `phem:bind`. Before, the field showed as valid.
- The `error` part of the server in a `phem-field` shows the errors of the browser after the user
  changes the value. Before, a cleared control showed no `valueMissing` message after a server
  error. In a field with a part of the server, an `error` part with no `data-match` no longer
  shows, so a message does not show two times.

## 0.4.7 (2026-11-16)

- A field of the application in the popup of a `phem-combobox` (an input, a textarea, a select,
  editable content) gets the focus of a mouse press again. v0.4.6 kept the focus in the input of
  the combobox for each press in the popup.

## 0.4.6 (2026-11-16)

- `phem-combobox` keeps the focus in the input on each press in the popup: on the space around the
  items, on a group label, and on a list with `tabindex="-1"`. Before, only a press on an item kept
  the focus, so the text that the user typed after the press did not go into the input.
- The arrow of a popup with a border points at the center of the anchor. `phem_position.js` gives
  the `left` or the `top` of the arrow from the padding box of the popup. Before, the value was
  from the border box, so a border of 1 px moved the arrow 1 px.

## 0.4.5 (2026-11-16)

- The open animation of a popup in the top layer runs. `phem-popover`, `phem-tooltip`, `phem-menu`,
  `phem-select`, `phem-combobox` and `phem-dialog` give the popup `data-open` and
  `data-starting-style` before `showPopover()` and `showModal()`. Before, the browser computed the
  open styles first, so the popup (and the `::backdrop` of a dialog) showed with no animation.
- `phem-collapsible` and `phem-accordion` measure the content of a panel with no alignment
  (`justify-content`, `align-items`, `align-content`, `justify-items`), as Base UI. Before, a
  panel with `justify-content: flex-end` got `--collapsible-panel-height: 0px`, and showed nothing.
- `phem-toast` measures the height of the content of a toast (its height with `height: auto`) for
  `--toast-height` and `--toast-frontmost-height`, and removes `--toast-frontmost-height` from the
  element when no toast remains, as Base UI. Before, with the CSS
  `height: var(--toast-frontmost-height, var(--toast-height))`, the first toast after the last
  dismiss had a height of 0.

## 0.4.4 (2026-11-16)

- **Breaking** `phem-tooltip` is only visual, as the Tooltip of Base UI v1.9.0: the popup gets no
  `role="tooltip"`, and the trigger gets no `aria-describedby`. For a description that a screen
  reader reads, give the popup an `id` and `role="tooltip"`, and give the trigger
  `aria-describedby`, in the markup.
- **Breaking** The `empty` part of `phem-combobox` is a live region that stays in the page, as the
  Empty part of Base UI: it gets `role="status"`, `aria-live="polite"` and `aria-atomic="true"`,
  and it has its content only when the list has no item. The controller does not set `hidden` on
  it: remove `hidden` from the markup of the part, and use `:empty` to remove its padding.
- **Breaking** In `phem-menu`, the keys and the pointer go to an item with `aria-disabled="true"`,
  which gets the highlight, as in Base UI. A click or Enter on it does nothing: its handler does
  not run. The keys still skip an item with `disabled`, and the first focus of a menu skips the
  two kinds. An item loses the highlight when the pointer goes out of it, and not to another
  item: the focus goes to the popup.
- **Breaking** In `phem-navigation-menu`, ArrowDown, Enter and Space on a trigger open the content
  with the focus on the trigger, as in Base UI. Tab on the last element of the content goes to
  the next trigger with the menu open. The arrow keys of the list stop at the last trigger (the
  `loopFocus` value is `false` by default), and Home and End do not move the focus. The four
  arrow keys move the focus between the links of a content.
- **Breaking** In `phem-number-field`, a scrub changes the value by one step for each pixel of the
  last movement, after a movement of `pixelSensitivity` pixels, as in Base UI. Before, it was one
  step for each `pixelSensitivity` pixels. The virtual cursor has its center at the pointer, and
  a new `teleportDistance` value keeps it near the scrub area. The scrub area gets
  `role="presentation"`, and `phem.css` stops the scroll of a touch in it. The repeat of a button
  stops at the limit, and while the pointer is out of the button.
- **Breaking** In `phem-otp-field`, Backspace on a slot with a character moves the focus to the
  slot before, as in Base UI. Ctrl+Backspace removes all the characters, ArrowUp and ArrowDown go
  to the first and to the last slot, Ctrl with an arrow key does the same, and a press of the
  mouse selects the character of a slot.
- **Breaking** `phem-popover` gives the focus to the first element of the popup that Tab goes to
  (after `[autofocus]`), and to the popup after an open with a touch. The pointer out of a
  popover or a menu with `openOnHover` closes it after the `closeDelay` value with no minimum of
  100 ms (0 ms by default): the popup stays open while the pointer is in the space between the
  trigger and the popup. A preview card closes at once on the focus out, and gets
  `data-instant="focus"` (an open by the focus) and `data-instant="dismiss"` (Escape).
- **Breaking** `phem-toast` makes its element a landmark and each toast a dialog, as in Base UI.
  The element gets `role="region"`, `aria-label` (the new `label` value, "Notifications"),
  `tabindex="-1"`, `aria-atomic` and `aria-relevant`. A toast gets `role="dialog"`,
  `tabindex="0"`, `aria-modal="false"`, `aria-labelledby` and `aria-describedby`. F6 moves the
  focus to the element, Escape closes the toast with the focus, and only the focus of the
  keyboard expands the stack. Each toast always has `--toast-swipe-movement-x` and
  `--toast-swipe-movement-y` (`0px` with no swipe). The mark `data-phem-toast-live` is now
  `data-phem-toast-owned`.
- New `phem-button` controller: Enter and Space click an element that is not a `<button>`, as a
  Base UI button with `nativeButton={false}`. A button with `aria-disabled="true"` does nothing.
- More behavior of the Base UI v1.9.0 components. A modal `phem-menu` that the pointer opened does
  not lock the page. A menu popup gets `data-instant="click"` (Enter or Space) and
  `data-instant="dismiss"` (Escape), and a menu of a `phem-menubar` gets `data-instant="group"`
  for an arrow key, the focus out and the open of another menu. `phem-combobox` with the `single`
  selection mode gives the input and the `value` part the selection of the server render, and
  opens with the highlight on the selected item, in view. `phem-dialog` gives the focus to the
  popup after an open with a touch. A drawer gets `--drawer-frontmost-height`, and
  `data-nested-drawer-swiping` during the swipe of a drawer in it, which does not move the drawer
  around it. `phem-accordion` gives `data-disabled` to the parts of an item with a disabled
  trigger, and `data-orientation` to its element and its panels. The element of
  `phem-collapsible` gets `data-starting-style` and `data-ending-style`. Enter toggles a switch
  of `phem-toggle`. The viewport of `phem-scroll-area` gets `tabindex="0"` only when it scrolls.
  See docs/controllers.md.

## 0.4.3 (2026-11-15)

- **Breaking** `phem-accordion` does not move the focus between the triggers with the arrow keys
  by default, as the accordion pattern of the ARIA Authoring Practices says now (and Base UI
  v1.9.0). Set `data-phem-accordion-roving-focus-value="true"` for the arrow keys, Home and End.
- **Breaking** In `phem-combobox`, an arrow key after the last item goes back to the input (no
  highlight), and the next key goes to the first item. A `clear` part has `hidden` when there is
  nothing to clear. A press on a `clear` part keeps the focus in the input.
- Behavior of the Base UI v1.9.0 components that the controllers did not have, from an audit of
  the `phem/ui-base` kit. `phem-combobox` has a `selectionMode` value (`single`: one selected
  item with `data-selected`, a `value` part for a form, no free text, and all the items when the
  popup opens with the label of the selection), an `openOnInputClick` value, and an `inputGroup`
  part that is the anchor of the popup. A modal `phem-dialog` locks the scroll of the page. A
  mouse press in a `content` part of a drawer selects its text, and `data-phem-swipe-ignore`
  stops a swipe. `phem-accordion` has a `header` part with `data-open`, and its parts get
  `data-index`. The triggers of `phem-popover` and `phem-context-menu` get `data-pressed`.
  `phem-menubar` gives `data-instant="group"` to the popups when it goes from one menu to
  another. `phem-select` has a `label` part that names the trigger and gives it the focus on a
  click. The position has the `collision-padding-inline` and `flip` values. `phem-field`
  validates on Enter in an `<input>` control. A limited toast gets `inert`, and the title, the
  description and the close button of a toast get `data-type`. See docs/controllers.md.

## 0.4.2 (2026-11-15)

- **Breaking** The default markup of a toast has a content part (`[data-phem-toast-content]`)
  around its text: the description is not a child of the toast root now. A CSS rule such as
  `[data-phem-toast] > [data-phem-toast-description]` does not match. A template of the app does
  not change.
- A toast can have a title: `$e->toast('The file is in your downloads.', title: 'Export complete')`,
  the `title` argument of the `Phem\Toasts` methods, and `title` in the detail of the
  `phem:toast` event. `phem-toast` shows it in a new title part (`[data-phem-toast-title]`), and
  removes this part from a toast with no title. A new content part (`[data-phem-toast-content]`)
  gets `data-behind` and `data-expanded`, as the `Toast.Title` and `Toast.Content` of Base UI.
  `assertToast()` takes a `title` argument. See docs/controllers.md.
- `phem-menu` and `phem-context-menu` keep the state of a checkbox item and of a radio item with
  no handler in the browser, as Base UI does. A click on an item with `role="menuitemcheckbox"`
  changes its `aria-checked`. A click on an item with `role="menuitemradio"` checks it and
  unchecks the other radio items of its group. The item gets `data-checked` or `data-unchecked`,
  and sends `phem-menu:change` with `{ checked, value }`. The state stays after the morph of an
  event, unless the server render gives a new `aria-checked`. An item with an `onClick` handler
  takes its state from the server, as before. See docs/controllers.md.

## 0.4.1 (2026-11-15)

- Accessibility fixes of the controllers, from the browser tests of a Base UI kit. `phem-toggle`
  links a `<span role="checkbox">` or `role="switch"` to the `<label>` around it
  (`aria-labelledby`, or `ariaLabelledByElements` when the label has no id), so a screen reader
  names it. `phem-popover` links a `title`, a `description` and a popup with no id with element
  references, as `phem-dialog` does. A `phem-toggle-group` in a `phem-toolbar` leaves the arrow
  keys and the tab order to the toolbar, when its items are toolbar items. `phem-select`,
  `phem-menu`, `phem-context-menu` and `phem-combobox` highlight an item on a move of the pointer
  (`pointermove`), not when it comes under a pointer that does not move: a popup that opens over
  the pointer keeps the highlight of the keyboard, and a pointer highlight in a combobox does not
  scroll the list. The indicators of a switch and of a checkbox get `aria-hidden="true"`, so the
  check mark is not in the name. A popover keeps the `aria-label` of its popup. In a toolbar, a
  toggle group takes the `data-orientation` of the toolbar. See docs/controllers.md.
- The ARIA links of the controllers do not use the temporary id that the morph gives an element
  with a `key` or a bound field with no id (`phem_ids.js`). Before, after the morph of an event,
  the label of a bound field pointed to an id that was gone (`for="phem-key:bind:…"`), and so did
  the `aria-controls` of the number field buttons and the `aria-activedescendant` of a combobox
  with keyed items. `phem_number.js` uses the `link()` of `phem_aria.js`. See docs/controllers.md.

## 0.4.0 (2026-11-15)

- Fixes after a review of the new controllers. `phem-combobox` with an inline `mode` sends the
  text of the user for a bound input, not the label of the highlighted item (a field can give
  phem its value in `phemValue`). A state that a controller changes in the click of an event is
  a change before the request, and each answer renders with the time of its own request, also
  when two answers render at the same time. A drawer with snap points lets a touch scroll its
  content at its full height, and places its snap point again after a resize. A bound hidden
  input gets `data-phem-value` (the server value), so a reset gives it back. `trap-focus` skips
  the hidden fields. A drawer with snap points takes the `style` of the server after the morph.
  The controllers share the ARIA links in `phem_aria.js`.
- `phemc` gives E068 for a class or a function with a reserved name of PHP, such as
  `class Switch` or `function List()`. PHP cannot declare it, so the error came only when PHP
  loaded the file. See docs/compiler.md.
- A field with an optional `Bound` prop (`?Bound $value = null`) can have its own `value`, or
  `checked` for a checkbox or a radio button, next to `phem:bind`. The field renders it only when
  the prop is null, as the `defaultValue` of a UI kit input. A bound field ignores it. Before,
  `phemc` gave E033. See docs/forms.md.
- `phem-navigation-menu` gives `data-instant` to the positioner (or to the popup, with no
  positioner) on the first open, and removes it when the open item changes. So a CSS transition
  of the position moves the popup only from one trigger to another, and the first open does not
  slide in from the corner of the page. See docs/controllers.md.
- `phem-checkbox-group` and `phem-toggle-group` give their `value` to a `phem-toggle` item that
  connects after them. Before, the item took its first state from its input or its
  `aria-checked` when it connected, and the group lost a checked value of the server render.
- `phem-menu`, `phem-context-menu`, `phem-tooltip`, `phem-combobox` and `phem-collapsible` give
  no `id` to a part. Before, they gave an `id` to a popup, a group label, a list, an option or a
  panel with no `id`. The morph of an event removed this id, because the server render did not
  have it, so `aria-controls`, `aria-labelledby`, `aria-describedby` and `aria-activedescendant`
  pointed to an id that was not on the page. Now the controller uses the element references of
  ARIA (`ariaControlsElements`, `ariaLabelledByElements`, `ariaDescribedByElements` and
  `ariaActiveDescendantElement`) for a part with no `id`. A part with an `id` from the markup
  still gets its id in the attribute. The highlight of a combobox stays on the same item through
  the morph, or on an item with the same `id`. See docs/controllers.md.
- The state value of a built-in controller (for example the `open` value of `phem-dialog`, or
  the `value` of `phem-radio-group`) keeps the value of the client through the morph of an
  answer when the client changed it after the request of the event left, as a bound field does.
  Before, the answer of an event that left before the last change of the user gave the old
  value back. A bound `<input type="hidden">` that a script changes (with an `input` or `change`
  event) is now dirty, so `phem:bind` and `phem:live` send its value. See docs/controllers.md.
- New `phem-field` and `phem-form` controllers, as Base UI Field, Fieldset, Form and Input. A
  field links its `label`, `control`, `description` and `error` parts, and validates the control
  with the constraint validation of the browser in the `onSubmit`, `onBlur` or `onChange` mode
  (`validationDebounceTime`). An `error` part with `data-match` shows for one `ValidityState`
  key, and an error with no text gets the `validationMessage`. All the parts get `data-valid`,
  `data-invalid`, `data-dirty`, `data-touched`, `data-filled`, `data-focused` and
  `data-disabled`. A server error (a control that the server renders with `aria-invalid="true"`,
  as `phem:bind` does) stays until the user changes the value. `phem-form` adds `novalidate`,
  stops an invalid submit before its `onSubmit` handler sends the event, and focuses the first
  invalid control.
- New `phem-otp-field` controller, as Base UI OTPField: one input for each character of a code,
  with a hidden input that has the full value. Typing moves to the next slot, Backspace removes a
  character and goes back, the arrow keys, Home and End move, and a paste fills the slots. The
  `validationType` (`numeric`, `alpha`, `alphanumeric`, `none`), `mask`, `autoSubmit`,
  `disabled`, `readOnly` and `required` values, `autocomplete="one-time-code"` on the first slot,
  and `data-complete` when all the slots have a value.
- Add the `phem-toggle` controller: a toggle button (`aria-pressed`, `data-pressed`), a switch or
  a checkbox (`role="switch"` or `role="checkbox"`, `aria-checked`, `data-checked`,
  `data-unchecked`), with the `checked`, `indeterminate`, `disabled`, `readOnly` and `required`
  values. A click, a label and Space toggle it. The `input` target keeps a checkbox or a hidden
  input for forms (`name`, `value`, `uncheckedValue`, `form`), and the `indicator` target gets the
  state and the open and close animations. See docs/controllers.md.
- `phem-checkbox-group` works with `phem-toggle` checkboxes, for the items and the parent. It has
  a `value` value (the values of the checked items) and an `allValues` value (the items of the
  parent). The third click on the parent gives back the items that were checked, as Base UI
  CheckboxGroup does. A disabled or read-only item keeps its state. Each change dispatches
  `phem-checkbox-group:change`. See docs/controllers.md.
- Add the `phem-toggle-group` controller: a group of toggle buttons with one `value` state (the
  values of the pressed items), `multiple`, `orientation`, `loopFocus` and `disabled`, and a roving
  focus with the arrow keys, Home and End. An item can be a `phem-toggle` button. Each change
  dispatches `phem-toggle-group:change`. See docs/controllers.md.
- The new `phem-toolbar` controller gives a row of `item` parts (buttons, links, inputs) one tab
  stop. The arrow keys of the `orientation` value, Home and End move the focus, with the
  `loopFocus` value. In a text input, the arrow keys move the caret until it is at the edge of
  the text. An item with `aria-disabled="true"`, an item of a disabled `group`, or an item of a
  toolbar with the `disabled` value stays in the focus order, but a click on it does nothing.
  The parts get `role="toolbar"`, `role="group"`, `role="separator"`, `aria-orientation` and
  `data-orientation`. See docs/controllers.md.
- The new `phem-radio-group` controller makes a radio group from elements that are not native
  inputs: `role="radiogroup"`, `role="radio"` items with `aria-checked`, `data-checked` and
  `data-unchecked`, and an `indicator` part with the animations. The `value` value is the
  state, and it stays through the morph. A click, a click on a `<label>`, Space and the arrow
  keys check a radio, and the arrow keys skip a disabled radio. The `disabled`, `readOnly` and
  `required` values set the ARIA and the data attributes. An `input` part (a hidden input or
  native radio inputs) gets the value and sends `input` and `change`, and the controller
  dispatches `phem-radio-group:change`. See docs/controllers.md.
- The new `phem-avatar` controller hides the `image` part until it loads, and shows the
  `fallback` part while the image is not loaded, after the `delay` value. An image in the cache
  shows at once, and a new `src` loads the image again. The image gets `data-loading` and
  `data-error`, and each change of the status (`idle`, `loading`, `loaded`, `error`) dispatches
  `phem-avatar:status`. See docs/controllers.md.
- The new `phem-number-field` controller edits a number in a text input, as the NumberField of
  Base UI. It has increment and decrement buttons that repeat the step while the user holds
  them, the arrow keys (Alt for `smallStep`, Shift for `largeStep`), PageUp, PageDown, Home and
  End, the mouse wheel (`allowWheelScrub`), and a scrub area with the pointer lock and a virtual
  cursor. It reads and shows the value in the format of the `locale` and `format` values
  (`Intl.NumberFormat`). A hidden input gets the raw value. The value stays after the morph. See
  docs/controllers.md.
- The new `phem-slider` controller selects one value or a range on a track, as the Slider of
  Base UI. A press on the control moves the nearest thumb, and a drag moves it. The keys of the
  native range input in each thumb step the value. The thumbs do not cross
  (`minStepsBetweenValues`, `thumbCollisionBehavior`). The positions are inline styles, as in Base
  UI, and the `value` part shows the values with `Intl.NumberFormat`. The values stay after the
  morph. See docs/controllers.md.
- New `phem-scroll-area` controller: custom scrollbars over a native scroll container, as the
  ScrollArea of Base UI. A drag of a thumb and a press on a scrollbar scroll the viewport. A
  scrollbar with no overflow on its axis gets `hidden`, unless it has `data-keep-mounted`. The
  parts get `data-has-overflow-x`/`-y`, `data-overflow-x-start`/`-end`,
  `data-overflow-y-start`/`-end`, `data-scrolling` and `data-hovering`, and the
  `--scroll-area-thumb-*`, `--scroll-area-corner-*` and `--scroll-area-overflow-*` CSS variables.
  The `overflowEdgeThreshold` value sets the distance before an edge attribute shows. The scroll
  position and the state stay after the morph. See docs/controllers.md.
- New `phem-select` controller: a button that opens a list of options, as the Select of Base
  UI. The `value` value is the state (a JSON array with `multiple`), and the `value` part shows
  the label of the selected item or its `placeholder` (`data-placeholder`). With
  `alignItemWithTrigger` (the default), the selected item goes over the trigger
  (`data-side="none"`). The controller has the keyboard of a listbox (the arrow keys, Home, End,
  a typeahead, Enter, Space, Escape and Tab), a select on a release after a drag from the
  trigger, scroll arrows, groups, an item indicator, the `modal`, `disabled`, `readOnly`,
  `required` and `loopFocus` values, and `data-popup-open`/`data-pressed` on the trigger. An
  `input` part (an `<input>` or a `<select>`) gets the value and sends `input` and `change`
  events, and the controller dispatches `phem-select:change`. The value and the open popup stay
  after the morph. See docs/controllers.md.
- `phem-menu` sends `phem-menu:open` and `phem-menu:close`, and its trigger gets `data-pressed`
  while the menu is open, as in Base UI (not the trigger of a submenu). `open("first")` and
  `open("last")` open the menu with the focus on the first or on the last item. In a vertical
  `phem-menubar`, ArrowRight opens the menu and its popup goes on the `inline-end` side. See
  docs/controllers.md.
- New `phem-menubar` controller (Base UI Menubar): a bar of `phem-menu` menus with one tab stop.
  The arrow keys of the `orientation` value move between the triggers, Home and End go to the
  first and to the last trigger, and `loopFocus` goes from the last trigger to the first one.
  While a menu is open, ArrowLeft and ArrowRight open the menu before or after it on its first
  item, and the pointer on another trigger opens its menu at once. The `modal` value (the default)
  locks the page and keeps the pointer events of the menubar. The `disabled` value opens no menu.
  The menubar gets `role="menubar"`, `aria-orientation`, `data-orientation`, `data-modal` and
  `data-has-submenu-open`. See docs/controllers.md.
- New `phem-navigation-menu` controller (Base UI NavigationMenu): the triggers of a list open
  their content in one shared popup, with the pointer (`delay` and `closeDelay`, 50 ms) and with
  a click. With a `viewport` part, the open content moves into the viewport, and goes back to its
  item when it closes and before a morph. The popup gets `--popup-width` and `--popup-height`
  (the positioner `--positioner-width` and `--positioner-height`) for a transition of the size,
  and the contents get `data-activation-direction`. The arrow keys move between the triggers
  and the links of the list, ArrowDown opens a content, and Escape closes it. The `value` value
  is the state. A link with `aria-current="page"` gets `data-active`. See docs/controllers.md.
- A `phem-popover` with `openOnHover` and a link trigger (`<a href>`) is a preview card, as the
  PreviewCard of Base UI. A click on the link opens the link, not the popup. The keyboard focus
  on the link opens the popup after the `delay`, and the focus out closes it after the
  `closeDelay`. The link stays the only part for the keyboard and a screen reader: it gets no
  `aria-haspopup` and `aria-expanded`, the popup gets `aria-hidden="true"` and no role, and its
  links and fields get `tabindex="-1"`. See docs/controllers.md.
- `phem-dialog` has the parts and the values of Base UI Dialog, AlertDialog and Drawer. The
  `disablePointerDismissal` value keeps an alert dialog open on a tap on the backdrop: only Escape
  closes it. The `modal` value: `false` opens the dialog with `show()` (the page stays active, and
  Escape and a press outside close it), and `trap-focus` also keeps Tab in the dialog. The
  `backdrop` part opens and closes with the dialog, and a `<dialog>` as the `viewport` part holds
  the `popup` part (a press on the viewport outside the popup closes it). A title or a
  description with no id links with the element references of ARIA. A drawer stops at the
  heights of the `snapPoints` value: the `snapPoint` value is the state, and the popup gets
  `--drawer-snap-point-offset`, `--drawer-height` and `data-expanded`. See docs/controllers.md.
- **Breaking** The swipe variables of a drawer are now the variables of Base UI:
  `--drawer-swipe-movement-x`, `--drawer-swipe-movement-y` and `--drawer-swipe-progress` (before
  `--dialog-swipe-*`), and the new `--drawer-swipe-strength`. The popup of a drawer always has
  `data-swipe-direction`, and a swipe that closes it gives `data-swipe-dismiss`. A drawer in a
  drawer gives `data-nested-drawer-open` and `--nested-drawers`.
- In the markup of a class component, a call of a name that is a method of the class calls the
  method: `aria-valuetext={{ text(10) }}` compiles to `this.text(10)`. Before, it compiled to a
  Twig function `text()`, and the render failed with `Unknown "text" function`. A method hides a
  Twig function with the same name, except `render()`. A handler call (`onClick={{ remove(item) }}`)
  does not change. `phemc` gives E067 for a call of a private method. See docs/syntax.md.
- A `Bound` prop can be optional: `?Bound $value = null`. When the tag of the child has no
  `phem:bind`, `phem:bind={{ value }}` binds nothing, and the field is a plain field. Before, the
  render failed with a `TypeError` in `PhemRuntime::bind()`. `phem:error={{ value }}` renders
  nothing for a null prop. See docs/forms.md.
- **Breaking** The default toast styles of `phem.css` apply only to a part with no `class`
  attribute: the `phem-toast` container, `[data-phem-toast]`, `[data-phem-toast-description]`
  and `[data-phem-toast-close]`. A part with classes gets all its look from them. Before, a
  Tailwind utility could not replace a default style, because the utilities are in a cascade
  layer and `phem.css` is not. A toast with a class now hides with `data-limited` and moves with
  the swipe variables only with the styles of the app. See docs/styling.md.
- **Breaking** The state of `phem-tabs` is now the `active` value: the value of the selected tab,
  not its index. Replace `data-phem-tabs-index-value="1"` with the value of the tab. The value
  of a tab and of a panel is its `data-value`, its key, or its position, and a tab shows the
  panel with the same value, so the panels can be in another order. With no `active` value, the
  first tab that is not disabled is selected. A tab and its panel need no `id` now: with no id,
  the controller links them with `ariaControlsElements` and `ariaLabelledByElements`, so a
  function component can render the tabs with no id. See docs/controllers.md.
- `phem-combobox` can filter in the browser a list that the server renders one time: set the
  `filter` value to `contains` or `starts-with`. The match ignores the case and the accents
  (`Intl.Collator`, with the `locale` value). An item that does not match gets `hidden`, a
  `group` part with no visible item too, and the `limit` value shows only the first matches. The
  new `mode` value (`list`, `both`, `inline`, `none`) is the `aria-autocomplete` of the input:
  with `both` and `inline`, the arrow keys write the label of the highlighted item in the input,
  and Escape gives back the text of the user. With a client list, a choice writes the label of
  the item in the input and sends its `input` and `change` events, and the text stays through
  the morph. The popup gets `aria-busy` while an event of the input runs. The server filter does
  not change. See docs/controllers.md.

## 0.3.26 (2026-11-14)

- **Breaking** A named slot tag is now `<Card.footer>`, not `<Card:footer>`. `phemc` gives E013
  for the old form, with the new name in the hint. The compiled Twig does not change.
- A named slot can be a prop with markup: `<Card footer={{ <em>Saved</em> }} />` is the same as
  `<Card><Card.footer><em>Saved</em></Card.footer></Card>`. The value follows the rules of markup
  in `{{ }}` (one literal, a branch of `?:`, or markup after `and`). `children={{ <p>Body</p> }}`
  also works. The compiler checks a slot prop as a slot tag (variables, feeds, `phem:error`). A
  slot that the tag gives two times, or a slot tag outside its component tag, is E013. Markup in
  a prop that is not an `Html` slot stays E031. See docs/syntax.md.

## 0.3.24 (2026-11-13)

- `phem:announce` on an element tells a screen reader its new text after the morph of an event
  of the user, also in a component with no handler, such as a grid with no `#[State]` that loads
  its data in `mount()`. The browser announces each text of these elements that the answer
  renders and that was not there before, in the live region of `$e->announce()`. The same text
  again, the page load, a boundary that loads, a poll, `onVisible`, a push and a refresh announce
  nothing. The text is what a screen reader reads: hidden content is not in it, and an element
  in another `phem:announce` element is part of the outer text.
  `ComponentTester::assertAnnounced()` also sees these texts. `phemc` gives E032 for a text value
  of `phem:announce`. See docs/events.md.

## 0.3.22 (2026-11-13)

- **Security** The `#[IsGranted]` on the class of a component now applies to a handler method
  of a parent class. A subject of `#[IsGranted]` that names a parameter of the handler must come
  from the call in the markup: before, it fell back to a component property with the same name,
  and the voter checked another object than the handler used.

## 0.3.21 (2026-11-12)

- The `#[IsGranted]` attribute of Symfony protects one event handler: on a handler method, on a
  closure in `render()`, or on the class of a component for all its handlers. The attribute of
  the class and of the method both apply. The subject is the argument of the call in the markup
  (`delete(todo)`), or else a property of the component. Before, Phem ignored the attribute on
  a handler, and the handler ran for every user. See docs/security.md.
- The new `HandlerCallMiddleware` interface gives a middleware the arguments of the call in the
  markup. A Closure or an Expression key of `#[RateLimit]` now gets them in `args`.
- A route file can route a page, as a controller: `controller: App\Ui\BlogPage`. The route gets
  the route values, the events and the access rules of the page. A `#[Page]` with no path has no
  route of its own, and its first route in a route file has the name of the page as an alias.
  A page of the application with no path and no route is an error. See docs/pages.md.
- The events of a page under an import with a localized prefix or a localized host now have the
  route name of the page (`_route`), so the `access_control` rules on route names cover them.
  Phem adds the event routes after all the imports. The event route of a page under a name
  prefix is now `phem_event.acme_blog`, not `acme_phem_event.blog`.
- **Breaking** The default value of a `#[Path]` property or of a parameter of a function page
  makes its route value optional, as for a Symfony controller: `#[Page('/blog/{page}')]` and
  `#[Path] public int $page = 1` match `/blog`. Only the last route values of a path can be
  optional. A requirement without a placeholder name is an error. See docs/pages.md.

## 0.3.20 (2026-11-12)

- `data-phem-sync-tabs-value="true"` on the `<Root>` element refreshes the other tabs of the same
  page in the browser after an event of the user, with a `BroadcastChannel`: no `#[Broadcast]`
  and no Mercure hub. A hidden tab refreshes when it becomes visible. A page that comes back from
  the Turbo cache refreshes when a message came for it, and a page from the back/forward cache
  always refreshes. A refresh, a `phem:live` update, a load, a poll, an `onVisible` event and an
  event that pushed a `refresh()` through an open hub connection send no message. See
  docs/real-time.md.
- The new `phem-theme` controller keeps the choice of the user between a light, a dark and the
  system theme in `localStorage`, and gives `<html>` `data-theme="light"` or `data-theme="dark"`.
  The new `theme_script()` Twig function goes in the `<head>`: it sets the theme before the first
  paint, so a dark page does not flash white, and gives its `default` to the switches. See
  docs/controllers.md.
- More upload work in the browser. The new `phem-image-input` controller shows a preview of the
  images of a file input, and makes the large images smaller before the submit (`maxWidth`,
  `maxHeight`, `type`, `quality`). `data-phem-upload="chunked"` on a file input (or on the element
  of a drop or a paste) sends the files in chunks before the event: a file can be larger than
  `post_max_size`, a chunk goes again after a network error, and the upload continues after a
  reload. `data-phem-upload="direct"` sends the files to a storage, such as a presigned URL of S3,
  from a `Phem\Upload\DirectUploader` service, which autoconfiguration finds; the handler gets a
  `Phem\Upload\DirectFile`. The browser uploads up to 3 files at the same time, with the retries
  of the events. A chunked upload continues only for a file with the same fingerprint. The files
  of `data-phem-upload` count in `max_upload_size`. The pending chunked uploads have a maximum
  size (each one counts at least one chunk) and a maximum number, and an upload with no chunk
  goes after 15 minutes. New options: `upload_chunk_size`, `upload_dir`, `upload_dir_max_size`
  and `upload_dir_max_files`. `ComponentTester` sends the files of
  `data-phem-upload` as the browser does. `clear-files` is a reserved name of a browser event.
  See docs/forms.md.
- The new `phem-scrollspy` controller marks the link of the section in view, for a table of
  contents: the link gets `aria-current="true"` and `data-active`. A section is current from its
  `scroll-margin-top`, so a click on a link marks the clicked link. The controller dispatches
  `phem-scrollspy:change`. See docs/controllers.md.
- `phem-collapsible` takes a `persist` value: a key for the state in `localStorage`. A banner
  that the user closed stays closed after a reload. Only a click or an action of the user stores
  the state, and the other collapsibles with the same key, also in the other tabs, get it. See
  docs/controllers.md.
- More parts for the built-in controllers. A `phem-menu` in the popup of a menu is a submenu,
  which opens on hover, with a click and with ArrowRight. `data-phem-menu-modal-value="true"`
  locks the scroll and the pointer events of the page while the menu is open. The new
  `phem-context-menu` controller opens a menu at the pointer on a right click or a long press.
  `phem-combobox` takes `multiple`, with `chip` and `chipRemove` parts and their keys.
  `phem-toast` expands the stack on hover (`data-expanded`, `--toast-offset-y`) and closes a
  toast with a swipe (`swipeDirection`). `phem-dialog` takes `swipeDirection` for a drawer that
  closes with a swipe. A touch swipe needs no `touch-action`: a touch in another direction
  scrolls. `phem-sortable` tells each step of a keyboard drag to a screen reader. See
  docs/controllers.md.
- A positioned popup (`phem-popover`, `phem-tooltip`, `phem-menu`, `phem-combobox`) has its
  right place at once: the first place measured a block popup as wide as its container, and only
  a later resize gave it its place.
- **Breaking** The pointer or the focus on the `phem-toast` element stops the time of all the
  toasts, not only of the toast under the pointer.
- Keyboard shortcuts of the page: `phem:shortcut="mod+k"` on an element clicks it, or focuses it
  when it is a field, when the user presses the keys where the focus is. A shortcut runs a
  server handler, a link, or a trigger of a built-in controller. A key with no modifier does not
  run while the user types in a field, and only the shortcuts of an open modal dialog run. The
  tester has `shortcut($key, $modifiers)`. See docs/events.md.
- `phem:key` and `phem:shortcut` take the `mod+` modifier: the Command key on a Mac, an iPhone
  and an iPad, and Ctrl on other systems.
- Built-in controllers for state that belongs to the browser, with no round trip. `phem-count`
  shows the number of characters of a field (`{count}/{max}`, `data-over` above the max) or of
  checked boxes. `phem-reveal` shows and hides the text of a password field. `phem-checkbox-group`
  adds a "select all" box that is checked or indeterminate from its items. `phem-accordion` opens
  one item at a time, with the arrow keys between the triggers. `phem-depends` shows a panel from
  the value of a field, and disables the controls of a hidden panel. `phem-time` shows a
  `<time datetime>` in the time zone and the language of the user, as a relative time that
  updates, and dispatches `phem-time:reached` when a future time comes. See
  docs/controllers.md.
- The morph keeps the value of a touched password field of a Symfony form also when the client
  shows it as a text field.
- The `phem:live` events of the fields of one `phem:bind` property that wait in the queue go in
  one event: a "select all" of 100 checkboxes queues one event, with one `phem:done`, not 100.
- After the morph, a bound field that gets the server value again (a value that the server did
  not take) dispatches `phem:reset`, so the built-in controllers show the new value.

## 0.3.18 (2026-11-10)

- Scroll and screen-reader support after a morph. `phem:scroll-into-view` on an element that an
  event adds (a new comment) scrolls the browser to it after the morph of an event of the user,
  but not on page load, for a boundary that loads, a poll, `onVisible`, a push or a refresh.
  `phem:keep-scroll` on an element that scrolls keeps the element in view at its place in each
  render, also in a push and when the render replaces the element. `phem:keep-scroll="end"` also
  keeps a chat at its end. `$e->announce('3 results')` and the `Phem\Announcements` service put
  a message in a hidden live region for screen readers, with no toast.
  `ComponentTester::assertAnnounced()` checks it in a test. `phemc` gives E032 for a text value of
  `phem:scroll-into-view`, and for a text other than `"end"` of `phem:keep-scroll`.
- Built-in controllers for complex input, with the design of Base UI: no CSS, named parts, and the
  state in data attributes and CSS variables. `phem-popover` shows a popup next to its trigger,
  `phem-tooltip` a short text on hover and on the focus of the keyboard, `phem-menu` a list of
  actions with the keyboard of a menu (roving focus, typeahead), and `phem-combobox` a list of
  suggestions that the server gives, with the keyboard in the input. `phem-sortable` moves items
  with the pointer and with the keyboard, also to another list of the same `group`, and calls the
  `onCall` handler of the list with `{ id, index, list }`. The popups go next to their anchor with
  `side`, `align`, the offsets and `collision-padding`, flip and shift in the viewport, and get
  `data-side`, `data-align`, `--anchor-width`, `--available-height` and `--transform-origin`.
  A popup with `popover="manual"` shows in the top layer. See docs/controllers.md.
- **Breaking:** the built-in controllers use the conventions of Base UI. `phem-toggle` is now
  `phem-collapsible`, with the `trigger` and `panel` targets, and no Escape or click outside (use
  `phem-popover` or `phem-menu` for a dropdown). The `dialog` target of `phem-dialog` is now
  `popup`, and its `trigger` and `close` targets need no `data-action`. `phem-tabs` moves the focus
  with the arrow keys and selects with Enter or Space (`activate-on-focus` gives the old
  behavior), and takes the orientation from its `orientation` value in place of
  `aria-orientation`. The toasts have the `data-phem-toast`, `data-type`,
  `data-phem-toast-description` and `data-phem-toast-close` attributes in place of the
  `phem-toast-*` classes, a `template` target for the markup of the app, and a `limit` value.
  `phem-clipboard` sets `data-copied` in place of the `copied` class. The parts get `data-open`,
  `data-closed`, `data-starting-style` and `data-ending-style`, and a close waits for the end of
  its animations.
- Load more on view, and polling. `onVisible={{ more }}` runs the handler when the element comes
  into view, and again each time it comes back into view: the trigger of an infinite scroll. An
  element that is still in view after the update of its event sends it again, but only when the
  update moved it (new items before it). `phem:poll={{ 30000 }} onPoll={{ refresh }}` runs
  the handler every 30 seconds while the tab is visible, and `phem:poll={{ null }}` stops it.
  `ComponentTester::visible()` and `poll()` send the events in a test. `phemc` checks the interval
  (E032), and warns about `phem:poll` with no `onPoll` and `onPoll` with no `phem:poll` (W006).
- Call a handler from JavaScript. `onCall={{ move }}` runs the handler when JS code dispatches
  a `phem:call` event on the element or in it, with its own data:
  `el.dispatchEvent(new CustomEvent("phem:call", { detail: { card: 12, index: 0 } }))`. The
  handler gets the detail in `$e->detail`, and must check it. The event needs no `bubbles`.
  `ComponentTester::call()` sends it in a test, and `BrowserEventDispatcher` rejects the name
  `call`.
- Key filters and event modifiers. `phem:key="ctrl+Enter Escape"` sends the `onKeyDown` or
  `onKeyUp` event only for these keys, and the other keys keep their default action.
  `phem:stop` keeps the events of an element and its content from the handlers around it.
  `phem:prevent` cancels the default action of the event of a handler, such as the visit of a
  link. `phemc` checks the keys (E032), and W006 now also warns about `phem:key` with no key
  handler and `phem:prevent` with no handler. `ComponentTester::keyDown()` and `keyUp()` take the
  modifiers, and send no event for a key that `phem:key` does not list.

## 0.3.17 (2026-11-10)

- Feeds for long lists: a public `Phem\Feed` property of a class component, shown with
  `phem:feed={{ messages }}`, keeps its items in the browser. The items are not in the state, and
  an event does not load them again. A handler calls `append()`, `prepend()`, `update()`,
  `delete()` or `reset()`, and the response has a Turbo Stream for each change, after the morph of
  the component. A handler in an item gets the item again: the browser sends its signed item, bound
  to the instance of the component (the page, its route values and the fiber id), and
  the server loads it with `EntityFinder`. A component with a feed runs `mount()` on its first
  render only. `Streams::toComponent(...)->feed('messages')->append($item)` pushes a change to the
  other browsers, and each one renders the item itself, so its handlers work. A feed element
  renders in each render of its component. `phemc` checks the
  feed element: E065 (not a `Feed` property, or another place) and E066 (other content than one
  loop on the feed with one element for each item). `ComponentTester` applies the streams of the
  feeds and the pushes of a feed.
- The internal `Phem\Stream\Stream` class is now `Phem\Stream\TurboStream`.
- `Validation::hasError($field)`: `true` when the field has an error. A template checks it before
  it shows the error: `{% if validation.hasError('email') %}`.
- **Breaking** The `Phem\Component` trait (`setState()`) is removed. No code used it. Set the
  state properties directly.
- A new doc, `docs/configuration.md`, lists all the options of the bundle.
- The client sends 100 `<Suspense>` boundaries in one load event at most, the limit of the
  server. With more boundaries, the server answered `400`, and the client loaded each boundary
  alone.
- The language server completes `onFocusIn` and `onFocusOut`.

## 0.3.16 (2026-11-09)

- Class names in markup: a capitalized name that the file imports with `use` (or a component or
  an enum of the namespace) is the class, not a variable. `OrderStatus.Cancelled` reads a case or
  a constant, `OrderStatus.cases()` the cases of an enum, and `path(ProductPage, {product:
  product})` or `url(...)` links to a page. `phemc` checks the names: E062 (no such case of an
  enum of the sources), E063 (not a page with a route) and E064 (a class name in another
  place). Twig checks the cases of the other classes when it compiles the template
  (`phem:warmup`). The editors complete the cases after `OrderStatus.` and the pages in
  `path(`, with their import.
- `PageUrlGenerator` and `RedirectTo` take the values by prop: a prop gives its route value, an
  entity the value of its mapped field (`['product' => $product]` for `/products/{id:product}`),
  and a backed enum its value. `PageUrlGenerator::url()` gives an absolute URL. The route
  values of each page are in a cache file (`cache:warmup` writes it), so a link doesn't load the
  routes.
- Toast messages from a handler: `$e->toast('Saved')`, or `$e->toast('No stock',
  ToastType::Error, 0)` with a type and a duration in ms. A component or a service injects
  `Phem\Toasts` (`$this->toasts->error('…')`), with a method for each type. An empty message,
  or a duration below 0 or above `Toasts::MAX_DURATION` (2147483647 ms), throws an
  `InvalidArgumentException`. `ComponentTester::assertToast()` checks a toast of the last action,
  as the `phem-toast` controller shows it. The error toast of a `#[MapForm]` without a
  `Validation` property uses it too, with the first error that has a message.
- The worker of an `#[Async]` handler logs a warning when its work dispatches a browser event (a
  toast): the worker has no response, so the browser does not get it.
- Entity broadcasts: `#[Broadcast(on: [Order::class, OrderLine::class])]` on a page or a
  component names the Doctrine entities that it shows. After each flush that inserts, updates
  or deletes one of them, Phem refreshes the page or the component in every browser. A `#[Path]`
  entity selects the URL of a page, and a `#[BroadcastKey]` entity selects the instances of a
  component. A related entity follows its to-one association. With no such prop, all the URLs or
  all the instances refresh. A field list (`[Order::class => ['status']]`) limits the refresh
  after an update. `toPage()` takes the entity of a `#[Path]`. The streams go out at the end of a
  console command and of a Messenger message too.
- Hint H001: a variable that only copies a property for the markup (`$rows = $this->lines;`).
  The markup reads the properties of the class, also the private ones. The editors fade the copy,
  and the quick fix removes it and uses the name of the property in the markup. A copy that can
  keep an older value of the property isn't a hint. `phemc build` and `phemc check` don't print
  hints.

## 0.3.15 (2026-11-08)

- The error of a handler on a field: `Validation::withError()` adds an error that no constraint
  finds, for example a name that the database has already
  (`$this->validation = $this->validation->withError('name', 'This name is taken.')`). The field
  shows it as the error of a constraint: `phem:bind`, `phem:error`, `error()`, `errors()` and
  `valid()` see it, and it goes before the error of a constraint on the same field. The state
  keeps it for the next events. It goes when the user changes the field, on the next submit of a
  handler, or with `new Validation()`. The error of the whole component (`''`) goes only on a
  submit or with `new Validation()`. A path (`draft.name`) and a `Bound` prop work too.
- `data-phem-guard` asks in a `<dialog>` of the page: `data-phem-guard-dialog="#confirm"` gives
  the selector of the dialog, and `data-phem-guard-accept` the label of its accept button. The
  dialog is the same as for `phem-confirm`. The guard cancels the click of a Turbo link, and
  after a confirm it visits the link with its `data-turbo-action` and no second question. Escape,
  a tap on the backdrop and `turbo:before-cache` close the dialog. A visit of a script or of a
  Turbo form, no dialog, or a dialog that cannot ask, asks with `window.confirm()`. The question
  of `beforeunload` stays the question of the browser.
- Fix: a guard whose confirmed visit another `turbo:before-visit` listener cancels asks again.
  Before, the guard and `beforeunload` asked no more on that page.
- **Breaking**: phemc: an `aria-invalid` on a bound field is the error E033, so the build of an
  app with one fails. `phem:bind` sets `aria-invalid` from the `Validation` property: remove the
  attribute, and show the error with `phem:error`. For an error that no constraint finds, use
  `Validation::withError()`.

## 0.3.14 (2026-11-08)

- Fix: the `phem-confirm` dialog closes on a tap on the backdrop, with no event (`phem-dialog`
  too), and on `turbo:before-cache`: a visit back shows no old question.

## 0.3.13 (2026-11-08)

- Draft objects in `#[State]`: a `#[State]` property can keep an object of a plain class (a
  draft of a form, a date). The Serializer encodes it in the state, and `phem:bind` binds its
  public properties with a path (`phem:bind={{ draft.name }}`). A handler can change the
  object in place: a child that gets it renders again only when it changed. A Doctrine entity in
  `#[State]`, also in a property of a draft, throws a `LogicException`.
- A bound date field shows the date in the format of the `type` of the input (`Y-m-d` for
  `<input type="date">`), in the timezone of the date. The server reads the new text in the
  same timezone.
- Redirect before a page renders: a function page, or the `mount()` of a class page, can
  return a `RedirectTo`. The GET of the page ends with a 302, and the page does not render
  (`function VerifyLink(string $token): RedirectTo`). A function page, or a page with no
  `#[State]`, can also redirect in an event. The `mount()` of a component that is not a page
  throws a `LogicException`.
- `RedirectTo` gets a `headers` argument: the headers of the redirect response
  (`new RedirectTo(AccountPage(...), headers: ['Referrer-Policy' => 'no-referrer'])`).
- Fix: the answer of an event that redirects drops the headers and the cookies of the redirect
  response no more. A handler that returns a `RedirectResponse` with a cookie now sets it.
- Typed form data in a handler: `#[MapForm]` on a parameter maps the form fields of the event
  to an object (`addClosed(#[MapForm] ClosedDates $dates)`). The Serializer converts the
  strings to the types of the properties, and the Validator checks the object. When it is not
  valid, the handler does not run: the errors go to the `Validation` property of the component,
  or the first error goes to an error toast. The map runs before the transaction of a
  `#[Transactional]` handler. Each submit replaces the errors of the last one, and a valid
  submit removes them. Options: `name` (a prefix of the fields), `validationGroups` and
  `serializationContext`. A call in the markup can't give a value to a `#[MapForm]` parameter.
  It needs `symfony/serializer`.
- The errors of a bound field. A bound field with a validation error gets `aria-invalid="true"`
  and the id of the error in `aria-describedby`, after its own ids. The new `phem:error={{ email }}`
  directive renders an element only when the field has an error, with the id of the error and
  the message: `<p phem:error={{ email }} className="error" />`. On a component tag, the
  component gets the `id` and `children` props. The id is `<component id>-<field>-error`, so the
  field needs no `id`. A `Bound` prop works too: the error is the error of the parent property.
- phemc: an invalid `phem:error` is the error E061 (not a `#[State]` property or a `Bound` prop,
  a component with no `Validation` property, an element with an `id` or content).
- Handler arguments in the markup: `onClick={{ pickReason(r) }}` runs `pickReason($r)` when the
  user clicks. The arguments are values of the render: the handler id has their fingerprint, so
  the browser can't change them. They go to the first parameters, and the other parameters get
  the event and the services as before. A closure prop works too: `onPick={{ pick('menu') }}`,
  and the child adds its arguments (`onClick={{ onPick(size) }}`). `phem:loading` and
  `phem:progress` accept a call.
- phemc: a handler call whose arguments don't fit the method of the class component is the
  error E047. **Breaking**: the warning W001 ("calls the handler during render") is gone, because
  a call in an `on*` attribute is now a handler call.

## 0.3.12 (2026-11-08)

- phemc: `mount` or `render` passed as a handler (`onClick={{ mount }}`, `phem:loading={{ render }}`)
  in a class component or a page is the error E046. Phem calls these methods itself: they are
  not handlers. A PHP or Twig variable, a prop or a property of the same name is still a value.

## 0.3.11 (2026-11-08)

- Security: an event has the route name of its page (`_route`), not `phem_event.<name>`. An
  `access_control` rule on a route name (`route: ^admin_`) now applies to the events of the page
  and to a `POST` to its URL. Before, a client that the rule denied could send them.
- Security: `$e->form` takes linear time for many fields of the same name. Before, one small
  gzip event with many fields of one name used seconds of CPU.
- `data-phem-autofocus-keyboard` on a link or on the element of an event opens the keyboard of
  iOS for the field that `phem-autofocus` focuses after the visit or the morph. Before, the field
  got the focus, and no keyboard opened. It works in an open `<dialog>`, and gives the focus back
  to the element of the tap when no field gets the focus.

## 0.3.10 (2026-11-07)

- Error pages: `#[ErrorPage]` on a function of a `.phem` file renders the page of the HTTP
  errors (a 404, a 500), in the document of the application. A status (`#[ErrorPage(404)]`,
  `#[ErrorPage([401, 403])]`) and a path (`#[ErrorPage(path: '/admin')]`) choose the page: the
  longest path wins, then the status. The page gets `int $status`, the
  `FlattenException $exception` of Symfony (or the exception itself for `\Throwable $exception`)
  and the arguments of a function page. It has no state and no events, and it can be a plain
  HTML document with no `<Root>`. The status and the headers of the error stay. The preview at
  `/_error/{code}` shows it (`?path=/admin` for a section), and `error:dump` writes it to static
  files at the host of the router. The container build checks the attributes.
- The option `phem.show_exceptions` (the debug mode of the kernel by default) shows the page of
  the exception in place of the error pages. Set `false` in the e2e tests.
- `errorPage()` in the tests renders the error page of an error at a URL, with a session.
- `visit()` in the tests runs Symfony in the web mode, as `WebTestCase`: an HTTP error renders
  the error page of the application, not the output of the CLI error renderer.
- phemc reports E059 for `#[ErrorPage]` on a class, E060 for `#[ErrorPage]` in a package, and
  E053 for `#[Broadcast]` on an error page. An error page used as a tag is E056. The hover of
  the editors shows the statuses and the paths of an error page.

## 0.3.9 (2026-11-07)

- Fix: phemc did not pass a local to the template when only a tag (`{% if missing %}`) used it
  and its name was `missing`, `ignore`, `only`, `key` or `sandboxed`. The page failed at runtime
  with `Variable "missing" does not exist`, and `phemc check` gave no error. The words
  `ignore missing`, `with` and `only` are now keywords only after the expression in
  `{% include %}`, `{% embed %}` and `{% with %}`, as in Twig: `{% with a ~ only %}` reads `only`.
- Fix: phemc did not pass a local named `with`, `if`, `starts`, `ends`, `has`, `some` or `every`.
  These words are keywords only in the operators `starts with`, `ends with`, `has some` and
  `has every`: `{{ with }}` reads `$with`.
- Fix: in `{% if flags b-and 4 %}`, phemc read `b` as a variable and gave an error. It now reads
  `b-and`, `b-or` and `b-xor` as operators.

## 0.3.8 (2026-11-07)

- Fix: after an event, a kept component with slots showed old HTML when its owner rendered again
  and the slots read an object that the handler changed in place (an entity). The slots now
  belong to the component that gives them: a component with slots renders again each
  time that its owner renders. A component with props only is still kept when it gets the same
  objects. Before, only a function component with a body of one `return <markup>;` (a template
  component) rendered its slots again: a statement in the body, for example `$x = ...;`, made the
  page show old HTML.

## 0.3.7 (2026-11-05)

- Fix: in the tests, the browser kept a cookie with an empty `Domain` (for example the session
  cookie of PHP, with the default `session.cookie_domain`) on no host, so it did not send the
  cookie. As a browser, it now ignores an empty `Domain`: the cookie goes to the host of the page.

## 0.3.6 (2026-11-05)

- The `visit()` of the tests takes cookies for the browser (`cookies: ['currency' => 'EUR']`),
  on `InteractsWithPhem` and on a page. `cookies()` gives the cookies that the browser of a page
  sends to its URL, sorted by name.
- Fix: in the tests, `visit()` and `followRedirect()` of a page opened a relative URL on
  `localhost`. They now open it from the URL of the page, as a link does.

## 0.3.5 (2026-11-05)

- **Breaking** The file extension of the components is now `.phem` (before: `.phpm`). The open
  tag is now `<?phem` (before: `<?phpm`), and the Twig namespace of the compiled templates is now
  `@phemc` (before: `@phpm`). Rename your files, and change each `<?phpm` tag to `<?phem`: an
  old `<?phpm` tag is now an error (E006).

## 0.3.1 (2026-11-03)

- Phem needs PHP 8.4 or later (before: 8.5). A `.phpm` file can use the syntax of PHP 8.5 (the
  `|>` operator, a closure in an attribute such as the key of `#[RateLimit]`) only when the
  application runs on PHP 8.5.

## 0.3.0 (2026-11-03)

- No change in the code. The Flex recipe of `phem/phem` starts at this version
  (`phem/phem/0.3/` in symfony/recipes-contrib): it enables `PhemBundle`, adds the document of
  the pages, the first page at `/`, and the `phemc` worker of `symfony serve`.

## 0.2.7 (2026-11-03)

- Fix: the morph kept the files of a file input, so the next submit sent them again. A handler
  calls `$e->clearFiles()` when it takes the files, and the controller empties the file inputs
  that sent them. A handler that shows a validation error does not call it, so the user does not
  select the files again. A file input with files makes its form dirty (`phem-dirty`, and
  `data-phem-guard`).

## 0.2.6 (2026-11-03)

- Fix: the Tailwind merger removed the custom values of the theme. For example, with
  `--text-caption` in `@theme`, a class list with `text-caption` and then `text-ink-muted` gave
  `text-ink-muted`: tailwind-merge put the size with the text colors. The new
  `phem.class_merger.tailwind.css` option reads the custom names of the `@theme` blocks of the
  Tailwind entry CSS, and the new `phem.class_merger.tailwind.theme` option gives them in the
  configuration (`theme: { text: [caption, price-lg] }`).
- Live validation of a Symfony form. A handler of `onChange` on the `<form>` calls
  `handleRequest()`, and the view of the form shows the errors of the fields that the user
  touched only. The form keeps all its errors, so `isValid()` checks all the fields. The server
  marks the touched fields with `data-phem-touched`, and a submit touches all of them.
  `TouchedFields::touchAll($request)` does the same for a handler of another event (a save with
  a click). Phem decorates the request handler of the forms when `symfony/form` is installed.
- **Breaking:** `onChange` on a `<form>` gets each key of its text fields. Before, it
  got the native `change` event only (when the user left the field). Add
  `phem:debounce={{ 'blur' }}` to keep the old behavior. A `phem:live` field still sends its own
  events.
- **Breaking:** a submit, a change or a click of an element in a form sends the fields of the
  form (`$e->form` and the POST data of the `Request`), also for a control with the `form`
  attribute. The fields go with their values when the event leaves. Only the submit sends the
  files: before, a change of a form sent them too.
- The morph keeps the values of the form fields with no `phem:bind` that the user changes while
  an event runs. For a field that the server marks as touched, it also keeps the value of the
  focused text field and of a password field.
- Fix: a change that `phem:before-queue` cancels (for example with `phem-confirm`) gives the old
  value back to the field that changed, also when the handler is on its form.
- `phem:debounce={{ 'blur' }}` on a `<form>` sends the event when the user leaves one of its
  fields. Before, the event waited for another event.
- Fix: a morph after an event or a push no longer replaces a bound field that the user edits.
  Before, when a component before the field went away (for example the `<FieldError>` of a
  field that became valid), the next component of the same class got its fiber id. The morph then
  matched the parent of the field with another element, and built the field again: the typed
  value and the focus were lost. While a morph runs, each bound field now has an id from its
  `phem:bind` key (and from its value, for a checkbox or a radio button), so the morph matches the
  field and its parents.

## 0.2.5 (2026-11-02)

- Live validation of the `#[State]` properties. A `#[State]` property of the type
  `Phem\Validation` turns it on for a class component. The bound values of an event touch their
  fields, and the errors of the touched fields go into the `Validation`.
- `#[Validated]` on a handler method or a closure touches all the fields and validates before
  the transaction. When there are errors, the handler does not run. It takes validation groups.

## 0.2.4 (2026-11-02)

- Install Phem in 3 commands: `symfony new --webapp`, `composer require phem/phem` and
  `symfony serve`. The page routes go into the `routing.controllers` resource (Symfony 7.4+),
  so an application needs no routes file. The `type: phem` import still works.
- `config/preload.php` needs no change: the container preload file includes
  `phem-preload.php` from the build directory. `symfony/stimulus-bundle` is now required.
- **Breaking:** `phemc` does not write a `preload.php` file any more.
- Compile the `.phpm` components of the Composer packages with the application, and show them
  in the editor.
- `#[Component(replaces: ...)]`: a component of the application replaces a component of a
  package in all the tags of the project. `phemc` reports E016 for a replacement that does not
  keep the props and the slots of the original, and E017 for a replacement that it cannot use.
- Theme packages: a base package has abstract classes (the props, the state, the handlers and
  `#[Provide]`), and each theme extends them. `#[Provide]` on a parent class applies to its
  children. `#[Component]` or `#[Page]` on an abstract class is E045.
- `<Dynamic>` renders an element with a tag name from a value. It refuses the unsafe elements.
- Merge the classes of a component with the classes of its caller: `classes()` gives a
  `Phem\ClassList`. Set `phem.class_merger.tailwind` to remove the conflicting Tailwind classes.
- Convert a string or an int prop to a case of its backed enum.
- Publish to a standalone Mercure hub (for example with PHP-FPM): set
  `phem.mercure.publisher_key` and `phem.mercure.publish_url`. A page with `#[Broadcast]` and no
  hub logs a warning.
- The client stops after the hub refuses 3 connections in a row, with a warning in the console.
  Before, a page with no hub sent a refresh every 5 seconds.

## 0.2.3 (2026-10-28)

- New Stimulus controllers: `phem-optimistic` (optimistic changes, matched to their events by
  DOM event id), `phem-toggle`, `phem-dialog`, `phem-tabs`, `phem-toast`, `phem-clipboard`,
  `phem-autofocus` and `phem-confirm`.
- Stream the `<Suspense>` boundaries in the response of the page.
- The fiber id goes on the root element of a component. A component that renders a text, more
  than one element or another component still gets a `<phem-c>`.
- Send one placeholder for a run of kept components, and a patch of the render shape.
- Send a patch of each state entry that changed only a bit.
- Check that the browser can send the state of a page back in an event. In debug mode, a state
  larger than `phem.max_event_size` throws. In production, the server logs an error.
- **Breaking:** `phemc` writes its output to `var/phem`, not to `var/cache/phem`, so
  `rm -rf var/cache` keeps it.
- Fix: the markup values render one time in each render pass. Before, a consumer in a slot of
  a component that rendered alone could keep the old value of its context.
- Performance: the fibers of a request are freed with no run of the cycle collector, and the
  loaded templates of the markup literals stay for the request.

## 0.2.2 (2026-10-26)

- After a handler of a component with `#[Broadcast]`, the other browsers render the component
  again. `#[Broadcast]` on some handler methods limits this to these handlers.
- `#[BroadcastKey]` marks the props that identify an instance: the refresh goes only to the
  instances with the same values. `phemc` reports E057 for a `#[BroadcastKey]` that is not on a
  prop of a component that broadcasts.
- **Breaking:** `Streams::toComponent()` takes the values of the key props, and `refresh()`
  takes no target.
- The browser that sent the event does not render the component of the handler again.

## 0.2.1 (2026-10-25)

- **Breaking:** rename the `#[Subscribe]` attribute to `#[Broadcast]`.
- Renew the hub topic of a broadcast component only when it renders in the event. A viewer who
  loses access to a component stops to get its pushes when the topic expires.

## 0.2.0 (2026-10-24)

- `#[Subscribe]` can mark a component.
- **Breaking:** `Streams::to()` is now two methods: `toPage()` and `toComponent()`.

## 0.1.3 (2026-10-24)

- `#[Subscribe]` can mark a function page. `Streams::to()` takes the first-class callable of a
  function page (`Guestbook(...)`).
- The language server finds the references of a component, a function or a method, and shows
  a usage count above each one.

## 0.1.2 (2026-10-24)

- The `<Suspense>` boundaries that start to load together send one load event. After a failed
  load, each boundary loads alone.
- A state smaller than `phem.state_cache_min_size` (4096 bytes) goes with each event and is not
  cached.

## 0.1.1 (2026-10-24)

- No change in the package. The repository has no quickstart app any more, and the dev Docker
  image moved to `docker/`.

## 0.1.0 (2026-10-24)

The first release.

- `.phpm` components: class and function components with JSX-like markup and Twig, compiled by
  `phemc` to PHP and Twig. Props (`#[Prop]`, rest props), slots, `#[State]` and `Phem\Node`.
- Pages: `#[Page]` on a class or a function, the route values as `#[Path]` props (also
  entities), and `#[Url]` properties in the query string.
- Event handlers with the arguments of a Symfony controller, `RedirectTo` and a
  `RedirectResponse`. The client morphs the page with Turbo Streams.
- Form fields bound to `#[State]` properties with `phem:bind` and `phem:live`, also in an array
  path and from a child component. File uploads, with `phem:progress`.
- Loading states (`phem:loading`, `aria-busy`), form locks, `phem:debounce`, `phem:throttle`,
  retries, an offline class and view transitions.
- Render only the components that can change after an event. The signed state goes into a
  cache, and an event sends only its signature.
- `<Suspense>`, `<ErrorBoundary>`, contexts (`#[Provide]` and `#[Context]`) and Stimulus client
  code, with list items morphed by `key`.
- Real-time pushes with `#[Subscribe]` and the Mercure hub of FrankenPHP.
- `#[Transactional]`, `#[RateLimit]` and `#[Async]` handlers, and server-to-browser events.
- Test helpers for components and pages, and a Phem panel in the Symfony profiler.
- The `phemc lsp` language server, used by the VS Code and PhpStorm plugins and by the Claude
  Code plugin.
