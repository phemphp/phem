# Let an AI Agent Use the Page

The agent bridge lets an AI agent in the browser read your page and change it through the components themselves, not through clicks and screenshots. The agent asks for a short list of the fields, buttons and widgets with their names and values, then calls actions like `setValue` on a select or `press` on a button. The server gets each change as if a person had made it.

## Load the Bridge

The bridge ships in the `phem/phem` client, but it isn't loaded by default. Add it to `importmap.php`:

```php
'@phem/phem/agent' => [
    'path' => 'phemjs/phem_agent.js',
],
```

Then create an agent in your JavaScript:

```js
import { createAgent } from '@phem/phem/agent'

const agent = createAgent()
```

There's no option in `phem.yaml`: a page that never imports the bridge doesn't pay for it.

## Read the Page

Take this settings page, built with the [Base UI components](ui.md):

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

`agent.snapshot()` returns what a person can see and use:

```json
[
  { "ref": "c1", "component": "select", "label": "Region", "value": "europe", "open": false, "actions": ["setValue", "clear", "setOpen"],
    "items": [{ "value": "europe", "label": "Europe" }, { "value": "north-america", "label": "North America" }, { "value": "asia", "label": "Asia" }] },
  { "ref": "c2", "component": "switch", "label": "Notifications", "checked": false, "actions": ["setChecked"] },
  { "ref": "c3", "component": "button", "label": "Save", "actions": ["press"] },
  { "ref": "c4", "component": "button", "label": "Delete", "actions": ["press"], "confirm": "Deletes the project" }
]
```

Each entry has a `ref`, the kind of `component`, its accessible `label` (from its `<label>`, `aria-labelledby`, `aria-label` or its text), its state, and the actions it takes right now. A ref belongs to its element: it stays the same while the element stays in the page, and the morph keeps the elements it can.

The snapshot skips anything a person can't see: an element that's `hidden`, `display: none` or `aria-hidden`, the content of a closed `<details>`, dialog or popover, and the fields of an inactive tab. A component in an `inert` region, or behind an open modal dialog, shows up with `"disabled": true` and no actions. An invalid field (`aria-invalid="true"`, which `phem:bind` and `phem-field` set) gets `"invalid": true` and its `error`.

A list with more than 10 items shows only its count in `more`. The snapshot lists up to 100 components.

## Change the Page

`agent.act()` runs steps in order. A step names a component by its ref or by its label, an action, and the action's arguments:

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

An action takes the same path as a person: the select picks the item as a click on it would, so the bound input fires its `input` and `change` events, `phem:bind` keeps the value, and pressing Save sends both values to the server with the event. When a step sends an event, `act()` waits for the server's answer and the morph before it runs the next step, so `values` always shows the page after the server ran. That includes an event a controller sends right after the step, like the search a combobox sends with the picked label. A field with `phem:debounce="blur"` gets a `focusout` after the step, as if the person had left it, so its event goes out too.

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

Each change has the state keys that changed, with their old values in `before` and their new values in `changed`, and the `source`: `keyboard`, `mouse`, `touch` or `pen` for a person, `server` for the server's render (the answer to a person's event, or a push such as a Mercure update), and `programmatic` for a script. A key that went away, like the `error` of a field that's valid again, is `null` in `changed`. The bridge compares the components after each key, click or field change, and after each event's answer, so a change shows up in the next task. A click on a component that updates its own bound input, like a switch or a radio group, keeps the person's source. You can subscribe as soon as the page loads: a component whose controller connects later still reports its first change. Secret values stay `"[redacted]"`. Pass `{ agent: true }` to get the agent's own steps too, with the source `agent`, which includes the server's answer to the events of those steps. While the agent waits for an `allow` or the server, a person can keep working: their changes keep the person's source.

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

An undo runs through `act()`: the old `value` goes back with `setValue` (or `clear`, or a `toggle` of each item of a multiple combobox), `checked` with `setChecked`, `open` with `setOpen`, and so on. A native radio goes back by checking the old radio. So the bridge's `allow` approves it, and the change events carry the source `agent`. An undo only changes the page: when the server already got a change (a field with its own `onChange` handler, a pressed button), undoing sends the old value but doesn't undo what the handler did. The history only records what an action can put back: not a secret value (the bridge never sees it), not an error, not an indeterminate checkbox (it follows its group's items), and not a radio group going back to no choice. The history keeps the last 100 changes; pass `{ limit }` to change that, and call `history.stop()` when you're done.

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

A staged component gets `data-agent-staged`, so you can highlight it with CSS (`[data-agent-staged] { outline: 2px dashed gold }`). `commit()` keeps the changes and removes the mark. `revert()` puts each component back the same way an undo does; a component whose step fails, say because `allow` refused it, stays staged, and a component the person changed after the agent keeps the person's change and leaves the stage. A staged step can't `press` anything, because the server would get the press at once: commit or revert first. Staging fits bound fields best, since their values stay in the browser until the next event.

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
