# Let an AI Agent Use the Page

Phem's agent bridge lets a browser agent read the controls on a page and use them by name. For example, it can select a region, turn on notifications and press **Save**.

## Load the Bridge

The Phem client includes the bridge. To enable it, add this entry to `importmap.php`.

```php
'@phem/phem/agent' => [
    'path' => 'phemjs/phem_agent.js',
],
```

Import `createAgent` in your JavaScript and call it once.

```js
import { createAgent } from '@phem/phem/agent'

const agent = createAgent()
```

Only pages that import the bridge load it. You don't need to change `phem.yaml`.

## Read the Page

This settings page uses [Base UI components](ui.md) for a region selector and a notification switch.

```php
#[Page('/settings')]
final class SettingsPage
{
    #[State] public string $region = 'europe';
    #[State] public bool $notifications = false;

    public array $regions = ['europe' => 'Europe', 'north-america' => 'North America', 'asia' => 'Asia'];

    public function save(): void { /* ... */ }

    public function delete(): void { /* ... */ }

    public function render(): Node
    {
        return (
            <Document>
                <Select phem:bind={{ region }}>
                    <SelectLabel>Region</SelectLabel>
                    <SelectTrigger><SelectValue placeholder="Select a region" /></SelectTrigger>
                    <SelectPopup>
                        <SelectList>
                            {% for value, name in regions %}
                                <SelectItem key={{ value }} value={{ value }}><SelectItemText>{{ name }}</SelectItemText></SelectItem>
                            {% endfor %}
                        </SelectList>
                    </SelectPopup>
                </Select>
                <label><SwitchRoot phem:bind={{ notifications }}><SwitchThumb /></SwitchRoot> Notifications</label>
                <Button onClick={{ save }}>Save</Button>
                <Button data-agent-confirm="Deletes the project" onClick={{ delete }}>Delete</Button>
            </Document>
        );
    }
}
```

Call `agent.snapshot()` to list the controls, their current values and the actions available on each one.

```json
[
  { "ref": "c1", "component": "select", "label": "Region", "value": "europe", "open": false, "actions": ["setValue", "clear", "setOpen"],
    "items": [{ "value": "europe", "label": "Europe" }, { "value": "north-america", "label": "North America" }, { "value": "asia", "label": "Asia" }] },
  { "ref": "c2", "component": "switch", "label": "Notifications", "checked": false, "actions": ["setChecked"] },
  { "ref": "c3", "component": "button", "label": "Save", "actions": ["press"] },
  { "ref": "c4", "component": "button", "label": "Delete", "actions": ["press"], "confirm": "Deletes the project" }
]
```

Each control has a `ref` that stays valid while the same element remains on the page. Its accessible label comes from `<label>`, `aria-labelledby`, `aria-label` or the element's text.

- Hidden elements, closed panels and inactive tabs are omitted. This includes `hidden`, `display: none` and `aria-hidden`.
- Controls behind a modal or inside an `inert` region appear with `"disabled": true` and no actions.
- Fields marked `aria-invalid="true"` include `"invalid": true` and the error message.

A snapshot includes up to 100 components. For lists with more than 10 items, `more` gives the count.

## Change the Page

Use `agent.act()` to run steps in order. Identify each control by its label or `ref`. This example selects North America, turns on notifications and saves the changes.

```js
const result = await agent.act({ steps: [
  { ref: 'Region', action: 'setValue', args: ['North America'] },
  { ref: 'Notifications', action: 'setChecked', args: [true] },
  { ref: 'Save', action: 'press' },
] })
```

```json
{
  "ok": true,
  "steps": [
    { "ref": "c1", "action": "setValue", "ok": true, "changed": { "value": "north-america" } },
    { "ref": "c2", "action": "setChecked", "ok": true, "changed": { "checked": true } },
    { "ref": "c3", "action": "press", "ok": true, "changed": {} }
  ],
  "values": { "Region": "north-america", "Notifications": true }
}
```

Selecting a region triggers the same `input` and `change` events as a click. Pressing **Save** sends both bound values to the server.

When a step sends an event, `act()` waits for the response and page update before starting the next step. The returned `values` reflect the server's changes. This includes follow-up events, such as a combobox search for the selected label.

For a field with `phem:debounce="blur"`, the bridge triggers `focusout` after the step so the pending event runs.

For a list whose choices are fixed (a select, a radio group, tabs, an accordion, a menu), the agent can pass an item's label or its value: `'North America'` and `'north-america'` both work. Labels match without case, accents or punctuation.

### Read the Errors

A step that fails stops the steps after it. The steps before it stay done, and the result says why the step failed, in a sentence the agent can act on:

```json
{ "ok": false, "error": "Step 1 failed: No item \"Antarctica\" in Region (c1). Its items: Europe, North America, Asia." }
```

The bridge also fails a step when the label names no component (the error lists the labels on the page), when it names more than one (use a ref), when the component is disabled, when it doesn't take that action, and when the server's answer is an error.

## Ask a Person First

Some actions should never run without a person's approval. Mark them with `data-agent-confirm` and a sentence that says what happens:

```php
<Button data-agent-confirm="Deletes the project" onClick={{ delete }}>Delete</Button>
```

The mark applies to everything inside the element too, so you can put it on a form or a section. With no `allow` function, the bridge refuses the step and tells the agent to hand it over:

```json
{ "ok": false, "error": "Step 1 failed: Needs a person: \"Deletes the project\". Ask them to press \"Delete\" themselves." }
```

A menu item can carry the mark too. Only a `press` on that item needs a person; the menu's other items stay free:

```php
<MenuItem onClick={{ rename }}>Rename</MenuItem>
<MenuItem data-agent-confirm="Deletes the project" onClick={{ delete }}>Delete</MenuItem>
```

The snapshot shows the sentence on the item, `{ "value": "Delete", "label": "Delete", "confirm": "Deletes the project" }`, so the agent knows before it tries.

To ask the person instead, pass `allow` to `createAgent()`. It gets each step and returns `true`, `false`, or a promise of one:

```js
const agent = createAgent({
  allow: (step) => !step.confirm || confirm(step.confirm),
})
```

`step` has the `ref`, the `component`, the `label`, the `action`, the `args` (item labels already turned into values) and the `confirm` sentence, or `null`. With an `allow` function, the bridge calls it for every step, marked or not, so it's also where you put your own rules. You can pass another `allow` for one call: `agent.act({ steps }, { allow })`. Both have to approve.

`act()` gives up when an `allow` or the server takes longer than `timeout` (5 minutes by default, in milliseconds). Pass a `signal` to cancel it yourself: `agent.act({ steps }, { signal })`.

## Hide Parts of the Page

Two more marks keep things away from the agent:

- `data-agent-hidden` removes an element and everything inside it from the snapshot, `act()` and `query()`.
- `data-agent-secret` keeps a component listed but replaces its value, and the text typed in a combobox, with `"[redacted]"`. Password inputs, `autocomplete="one-time-code"` inputs and the OTP field are secret without the mark.

```php
<section data-agent-hidden>…internal tools…</section>
<Input type="text" name="iban" data-agent-secret />
```

An empty secret value stays empty, so the agent can still tell whether the field is filled.

## Find Items and Components

`agent.query()` searches when the snapshot isn't enough: a list with more than 10 items, or a page with many components. Pass `within` (a ref or a label) to list one component's items, and `text` to keep the ones that match:

```js
await agent.query({ within: 'Country', text: 'land' })
// [{ ref: "c5", component: "select", label: "Country", items: [{ value: "fi", label: "Finland" }, { value: "is", label: "Iceland" }, …] }]
```

Without `within`, it returns the components whose label or items match the text. `kind` keeps one kind of component, and `from` skips the first items when there are more than 50.

## Give the Tools to a Browser Agent

`agentTools` describes `snapshot`, `act` and `query` as tools, each with a description and a JSON Schema for its input. Send them to a model you call yourself, run the tool calls with the agent, and return the results.

In a browser with [WebMCP](https://github.com/webmachinelearning/webmcp), `registerTools()` gives the same three tools to the browser's own agent:

```js
import { createAgent, registerTools } from '@phem/phem/agent'

const unregister = registerTools(createAgent(), {
  allow: (step) => !step.confirm || confirm(step.confirm),
})
```

`snapshot` and `query` are registered as read-only, and `act` as consequential, so the browser can ask the person before it runs. In a browser without WebMCP, `registerTools()` does nothing. Call the returned function to remove the tools.

## Run the Model on Your Server

The model can also live on your server, next to your API keys and your data. The handler that talks to the model sends its tool calls to the page, the browser runs them with the bridge, and an `onCall` handler gets the results. Turn this on in the browser with `serveTools()`:

```js
import { createAgent, serveTools } from '@phem/phem/agent'

serveTools(createAgent(), {
  allow: (step) => !step.confirm || confirm(step.confirm),
})
```

On the server, `Phem\Agent\PageTools` gives you the same three tools for the model, sends the calls, and reads the results:

```php
use Phem\Agent\{PageToolCall, PageTools};

#[Component]
final class Assistant
{
    #[State] public array $messages = [];
    #[State] public array $pending = [];
    #[State] public string $answer = '';

    public function __construct(private readonly MyModel $model) {}

    public function ask(Event $e, Reply $reply): void
    {
        $this->messages[] = ['role' => 'user', 'content' => $e->form['question']];
        $this->next($reply);
    }

    public function results(Event $e, Reply $reply): void
    {
        foreach (PageTools::results($e, $this->pending) as $result) {
            $this->messages[] = ['role' => 'tool', 'id' => $result->id, 'content' => $result->content, 'error' => $result->isError];
        }

        $this->next($reply);
    }

    private function next(Reply $reply): void
    {
        $answer = $this->model->complete($this->messages, tools: PageTools::definitions());
        $this->messages[] = $answer->message;
        $this->answer = $answer->text;

        $calls = array_map(fn ($call) => new PageToolCall($call->id, $call->name, $call->input), $answer->toolCalls);
        $this->pending = array_map(fn (PageToolCall $call) => $call->id, $calls);
        PageTools::call($reply, ...$calls);
    }

    public function render(): Node
    {
        return (
            <section onCall={{ results }}>
                <output>{{ answer }}</output>
                <form onSubmit={{ ask }}><input name="question" aria-label="Question" /></form>
            </section>
        );
    }
}
```

`MyModel` stands for the SDK of your model. `PageTools::definitions()` returns each tool's `name`, `description` and `inputSchema`; rename the keys if your SDK wants `input_schema` or `parameters`. `PageTools::call()` sends the calls in an `agent-tools` browser event with the handler's reply. After the morph, the browser runs them in order and dispatches `phem:call` on the component's `onCall` handler with `{ results: [{ id, content, isError }] }`, where `content` is the tool's result as JSON. The bridge looks for that handler on the component's root, then inside the component (not in a child component), then around it, and it finds the root again when the morph replaced it. The loop goes on until the model answers without tool calls.

`PageTools::results()` returns one result for each id in `$pending`, in that order. The browser builds the detail, so a result with an unknown id doesn't count, and a call the browser didn't answer gets an error result. The model still gets a result for every call it made. The page's text reaches the model as data: the tool descriptions tell it not to follow instructions it finds there.

## Follow the Person's Changes

`agent.subscribe()` tells you what changed on the page that the agent didn't do: a person typing or picking an option, or the server's render. Use it to keep a model up to date between its turns:

```js
const unsubscribe = agent.subscribe((changes) => {
  console.log(changes)
  // [{ ref: "c1", component: "select", label: "Region", before: { value: "europe" }, changed: { value: "asia" }, source: "mouse" }]
})
```

Each change includes the previous values in `before`, the new values in `changed` and a `source`. A removed key appears as `null` in `changed`. For example, correcting a field clears its `error`. Secret values stay `"[redacted]"`.

| Source | What caused the change |
|---|---|
| `keyboard`, `mouse`, `touch` or `pen` | A person used a control, including a switch or radio group that updates its own bound input. |
| `server` | A server response or a push such as a Mercure update. |
| `programmatic` | A script updated the page. |
| `agent` | The agent ran a step or received its response. Pass `{ agent: true }` to include these changes. |

Subscribe as soon as the page loads. The bridge compares components after each key press, click, field change and server response. It reports changes in the next task, even for controllers that connected after you subscribed.

A user can keep working while the agent waits for `allow` or a server response. Those changes keep the user's source.

A component keeps its ref while it stays on the page. Give it an `id` and it also keeps its ref when a morph replaces its element, so a change and its undo still find it. Another component that reuses the id later (a different kind or label) gets a new ref.

## Undo the Agent's Changes

`createHistory()` records every change it sees and can put them back:

```js
import { createAgent, createHistory } from '@phem/phem/agent'

const agent = createAgent()
const history = createHistory(agent)

await agent.act({ steps: [{ ref: 'Region', action: 'setValue', args: ['Asia'] }] })
await history.undoSource('agent')
// Region is "europe" again
```

`undoSource('agent')` puts back the agent's changes, newest first. When the person changed the same part of that component afterward, say its value, the person's change stays; only opening and closing it doesn't count. `undo()` puts back the last change, whatever its source, and `seek(index)` goes back to the state right after the change at `index` in `history.list()` (`-1` for before all of them; a lower index rejects with a `RangeError`).

Undo restores controls through `act()`, so `allow` still applies and changes have the `agent` source. The bridge uses `setValue` or `clear` for values, `setChecked` for checkboxes and `setOpen` for open panels. It toggles individual choices in a multiple combobox and rechecks the previous native radio.

> [!WARNING]
> Undo restores the page. If a handler already saved a change, sending the old field value doesn't reverse the handler's side effects.

History skips values it can't restore, including secrets, errors, indeterminate checkboxes and a radio group with no previous selection. It keeps the last 100 changes by default. Pass `{ limit }` to change that number and call `history.stop()` when you're done.

## Preview Changes Before Keeping Them

`stageChanges()` lets the person look at the agent's changes before keeping them:

```js
import { createAgent, stageChanges } from '@phem/phem/agent'

const stage = stageChanges(createAgent())

await stage.act({ steps: [{ ref: 'Region', action: 'setValue', args: ['Asia'] }] })
stage.changes()
// [{ ref: "c1", component: "select", label: "Region", before: { value: "europe" }, after: { value: "asia" } }]

await stage.revert() // or stage.commit()
```

Use staging for bound fields that stay in the browser until the next event. Highlight pending changes with `[data-agent-staged]` in your CSS.

- `commit()` keeps the changes and removes the marker.
- `revert()` restores each field through the same actions as undo. A failed step stays staged. If a user edited the field after the agent did, the bridge keeps the user's value and removes the marker.

A button press would reach the server immediately. Commit or revert staged changes before calling `press`.

## Tell Agent Changes Apart

Every change event of the controllers carries a `source` in its detail: `"agent"` for a bridge step, `"keyboard"`, `"mouse"`, `"touch"` or `"pen"` for a person, and `"programmatic"` for your own scripts. Use it to log or highlight what the agent did:

```js
document.addEventListener('phem-select:change', (event) => {
  if (event.detail.source === 'agent') event.target.animate([{ outline: '2px solid gold' }, { outline: 'none' }], 1000)
})
```

## Supported Components

The bridge reads the native fields and buttons, and the controllers listed below. A button with an `onClick` handler is a `press` action with no extra work.

| Component | State | Actions |
|---|---|---|
| `<input>`, `<textarea>` | `value` | `setValue`, `clear` |
| `<input type="checkbox">`, `<input type="radio">` | `checked` | `setChecked` |
| `<input type="range">` | `value` | `setValue` |
| `<select>` | `value` | `setValue` |
| `<button>`, `role="button"`, an element with `onClick` | | `press` |
| `phem-toggle` (toggle) | `pressed` | `setPressed` |
| `phem-toggle` (checkbox, switch) | `checked` | `setChecked` |
| `phem-select` | `value`, `open` | `setValue`, `clear`, `setOpen` |
| `phem-combobox` | `text`, `value`, `open` | `setText`, `setValue` (`toggle` with `multiple`), `clear` |
| `phem-radio-group`, `phem-checkbox-group` | `value` | `setValue` |
| `phem-tabs` | `value` | `setValue` |
| `phem-accordion` | `value` | `open`, `close`, `toggle`, `setValue` |
| `phem-collapsible`, `phem-dialog`, `phem-popover` | `open` | `setOpen` |
| `phem-menu` | `open` | `setOpen`, `press` |
| `phem-number-field` | `value` | `setValue`, `increment`, `decrement`, `clear` |
| `phem-slider` | `value` | `setValue` (an array for a range) |
| `phem-otp-field` | `value` (secret) | `setValue`, `clear` |

The combobox's items are the ones in the list right now. With a list from the server, the agent calls `setText` first, waits for the new items, then picks one with `setValue`. A combobox whose input is disabled or read-only is disabled for the agent too. `press` on a menu clicks the item, so its handler runs or its link opens; items of a submenu aren't listed.

The fields inside an open dialog, popover, collapsible, accordion panel or tab panel are listed on their own, after the component that holds them.

## Add Your Own Controller

A Stimulus controller of your app joins the bridge with `joinAgent()` and describes itself in an `agent` getter:

```js
import { Controller } from '@hotwired/stimulus'
import { joinAgent } from 'phemjs/phem_agent_members.js'
import { changeSource } from 'phemjs/phem_source.js'

export default class extends Controller {
  static values = { rating: Number }

  connect() {
    this.leaveAgent = joinAgent(this)
  }

  disconnect() {
    this.leaveAgent()
  }

  get agent() {
    return {
      kind: 'rating',
      state: { value: this.ratingValue },
      actions: {
        setValue: (value) => {
          if (![1, 2, 3, 4, 5].includes(value)) throw new Error('A rating is 1 to 5.')
          this.ratingValue = value
          this.dispatch('change', { detail: { value, source: changeSource() } })
        },
      },
    }
  }
}
```

Add `'phemjs/phem_agent_members.js'` and `'phemjs/phem_source.js'` to `importmap.php` with the same paths, like the bridge itself. An action throws an `Error` with a message for the agent when it can't do the change. The bridge calls every action inside `withSource('agent')`, so `changeSource()` returns `"agent"` there.

The getter can also return these keys:

| Key | Meaning |
|---|---|
| `element` | The element that gives the name and the visibility (the trigger of a select). By default, the controller's element. |
| `name` | The name to use when `element` has no accessible name. |
| `visible` | Whether a person can see the component. By default, whether `element` is shown. |
| `disabled` | The component takes no change now. |
| `items` | A function that returns the choices, as `{ value, label, disabled?, checked?, confirm? }`. A step on an item with a `confirm` sentence needs a person; `confirmsOf([item], { within: this.element })` from `phem_agent_members.js` reads the item's marks. |
| `closed` | The first argument of the item actions must be one of the items. The agent can pass a label or a value. |
| `itemActions` | The actions that take an item. By default, `["setValue"]`. |
| `secret` | The agent reads `"[redacted]"` for the `value` and the `text`. |
| `contains` | The component holds other components (a dialog). Only the elements in `parts` belong to it. Without it, every element inside the controller belongs to it. |
| `parts` | With `contains`, the elements that belong to the component (its triggers). |

## Agent Reference

`createAgent(options)` returns an agent:

| Option | Default | Meaning |
|---|---|---|
| `allow` | `null` | `(step, { signal }) => boolean \| Promise<boolean>`, called before each step. |
| `timeout` | `300000` | Milliseconds to wait for `allow` and for the server. |
| `root` | `document` | The element whose components the agent sees. |

| Method | Returns |
|---|---|
| `snapshot()` | The list of components, as shown in [Read the Page](#read-the-page). |
| `act({ steps }, { signal, allow, onChange })` | A promise of `{ ok, steps, values, error? }`. `onChange(changes)` gets the changes of the page while this call runs, as a `subscribe()` listener with `agent`. |
| `query({ within, text, from, kind })` | A promise of a list of `{ ref, component, label, items?, more? }`. |
| `subscribe(listener, { agent })` | A function that removes the listener. See [Follow the Person's Changes](#follow-the-persons-changes). |
| `elementOf(ref)` | The element of a ref, or `null`. |
| `actionsOf(ref)` | The actions the component of a ref takes now, also past the snapshot's limit. Empty for a disabled component or an unknown ref. |

The module also exports `agentTools`, `registerTools(agent, { allow })`, `serveTools(agent, { allow })`, `createHistory(agent, { limit })` and `stageChanges(agent)`.

| `Phem\Agent\PageTools` | Does |
|---|---|
| `PageTools::definitions()` | Returns the tools for the model: `name`, `description` and `inputSchema`. |
| `PageTools::call($reply, ...$calls)` | Sends `PageToolCall`s to the browser in the `agent-tools` event. |
| `PageTools::results($event, $pending)` | Returns a `PageToolResult` (`id`, `content`, `isError`) for each pending id. |
