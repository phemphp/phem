# Build a Task List With Phem

Let's build a small task list, one Phem idea at a time: a page, a component with props, a list, state and events, a form, and a test. It takes about 20 minutes.

## Before You Begin

Start from the app in [Create your first Phem app](quickstart.md), with `symfony serve` running. The `phemc` watcher recompiles your `.phem` files on save, so you can reload the browser after each step.

Here's the page you'll have at `/tasks` when you're done:

```text
My tasks

[ A new task          ] [Add]

[x] Read the tutorial
[ ] Build a page

1 left
```

## Create the Tasks Page

Start with a page that shows two fixed tasks. Create `src/Ui/Task/TasksPage.phem`:

```php title="src/Ui/Task/TasksPage.phem"
<?phem

namespace App\Ui\Task;

use Phem\Attribute\Page;
use Phem\Node;

use function App\Ui\Layout\Document;

#[Page('/tasks')]
function TasksPage(): Node
{
    return (
        <Document title="Tasks">
            <h1>My tasks</h1>
            <ul>
                <li>Read the tutorial</li>
                <li>Build a page</li>
            </ul>
        </Document>
    );
}
```

Save the file and open `/tasks`. You'll see the heading and the two tasks.

`#[Page('/tasks')]` is the route, so there's no controller or routes file to add. The page has no state, so it's a function. Its markup must close every tag (`<br />`) and have a single root element. The parentheses around multi-line markup are optional, but they help readability.

`Document` is your app's HTML document from `src/Ui/Layout/Document.phem`, and its `title` prop sets the page's title (see [Wrap the pages in a document](pages.md#wrap-the-pages-in-a-document)). A page and its components share one directory per feature, here `src/Ui/Task/`.

> [!TIP]
> Run `bin/console phem:render /tasks` to print a page's HTML in the terminal, without a browser.

## Extract a Task Component

Move one task's markup into its own component. Only the tasks page uses it, so it goes in the same directory. A function component receives its props as parameters.

Create `src/Ui/Task/TaskItem.phem`:

```php title="src/Ui/Task/TaskItem.phem"
<?phem

namespace App\Ui\Task;

use Phem\Attribute\Component;
use Phem\Node;

#[Component]
function TaskItem(string $title, bool $done = false): Node
{
    return (
        <li className={{ done ? 'done' }}>
            {{ title }}
        </li>
    );
}
```

The markup is Twig, so `{{ title }}` prints the prop without a `$`. `className` sets the `class` attribute, and the default value makes `$done` optional.

You use a component as a tag: `<TaskItem title="Read the tutorial" done={{ true }} />`. A string prop can use quotes; any other value goes inside `{{ }}`.

## Render the Tasks as a List

Put the tasks in an array and render a `TaskItem` for each one. In `src/Ui/Task/TasksPage.phem`, replace the `TasksPage()` function:

```php title="src/Ui/Task/TasksPage.phem"
#[Page('/tasks')]
function TasksPage(): Node
{
    $tasks = [
        ['id' => 1, 'title' => 'Read the tutorial', 'done' => true],
        ['id' => 2, 'title' => 'Build a page', 'done' => false],
    ];

    return (
        <Document title="Tasks">
            <h1>My tasks</h1>
            <ul>
                {% for task in tasks %}
                    <TaskItem key={{ task.id }} title={{ task.title }} done={{ task.done }} />
                {% endfor %}
            </ul>
        </Document>
    );
}
```

The markup can read the function's local variables, so `tasks` is `$tasks`. `TaskItem` lives in the same namespace, so you don't import it.

Reload the page, and the list renders as:

```html
<ul>
    <li data-phem-key="1" class="done">Read the tutorial</li>
    <li data-phem-key="2" class="">Build a page</li>
</ul>
```

Give every list item a `key`. After an event, the browser uses it to match each item with its new HTML.

## Toggle a Task

Now let the user check off a task. Data that changes is state, and a component with state is a class.

### Add a Checkbox to the Task

Give `TaskItem` a checkbox and an `onToggle` prop. An event handler prop has the `Closure` type. Replace `src/Ui/Task/TaskItem.phem`:

```php title="src/Ui/Task/TaskItem.phem"
<?phem

namespace App\Ui\Task;

use Closure;
use Phem\Attribute\Component;
use Phem\Node;

#[Component]
function TaskItem(string $title, bool $done, Closure $onToggle): Node
{
    return (
        <li>
            <label>
                <input type="checkbox" checked={{ done }} onChange={{ onToggle }} />
                {{ title }}
            </label>
        </li>
    );
}
```

### Create the Task List Component

The `TaskList` class owns the tasks, and its `toggle()` method flips one task's `done` flag. Create `src/Ui/Task/TaskList.phem`:

```php title="src/Ui/Task/TaskList.phem"
<?phem

namespace App\Ui\Task;

use Phem\Attribute\{Component, State};
use Phem\Node;

#[Component]
final class TaskList
{
    #[State]
    public array $tasks = [
        ['id' => 1, 'title' => 'Read the tutorial', 'done' => true],
        ['id' => 2, 'title' => 'Build a page', 'done' => false],
    ];

    public function toggle(int $id): void
    {
        foreach ($this->tasks as $i => $task) {
            if ($task['id'] === $id) {
                $this->tasks[$i]['done'] = !$task['done'];
            }
        }
    }
}
```

Then add a `render()` method after `toggle()`:

```php title="src/Ui/Task/TaskList.phem"
public function render(): Node
{
    $left = count(array_filter($this->tasks, fn (array $task): bool => !$task['done']));

    return (
        <section>
            <ul>
                {% for task in tasks %}
                    <TaskItem key={{ task.id }} title={{ task.title }} done={{ task.done }} onToggle={{ toggle(task.id) }} />
                {% endfor %}
            </ul>
            <p>{{ left }} left</p>
        </section>
    );
}
```

The markup reads `#[State]` properties by name, so `tasks` is `$this->tasks`. PHP computes `$left`, and the markup only prints it.

`toggle(task.id)` doesn't run during the render. It hands `onToggle` the `toggle()` handler bound to that task's id, so clicking the second checkbox runs `toggle(2)`.

> [!NOTE]
> Phem calls `render()` for you. A class component can also have a constructor for services and a `mount()` method for first values, but `TaskList` doesn't need them because its tasks have defaults. `mount` and `render` are reserved, so the compiler rejects a handler with either name. See [Methods that Phem calls for you](introduction.md#methods-that-phem-calls-for-you).

### Show the Task List on the Page

The page still has no state of its own, so it stays a function. Replace `TasksPage()`:

```php title="src/Ui/Task/TasksPage.phem"
#[Page('/tasks')]
function TasksPage(): Node
{
    return (
        <Document title="Tasks">
            <h1>My tasks</h1>
            <TaskList />
        </Document>
    );
}
```

Reload the page and click the second checkbox. The counter changes to "0 left".

The click sent the component's state to the server along with the event. The server ran `toggle(2)`, rendered `TaskList` again, and sent back only the HTML that changed, which the browser morphed into the page.

> [!NOTE]
> The browser keeps the state, and the server signs it so nobody can change it. Use state for UI, and keep data you must trust in your database.

## Add Tasks With a Form

Next, add a field to create tasks. `phem:bind` links a field to a `#[State]` property. Typing doesn't send a request: the next event, here the form submit, carries the field's value, and the server sets the property before it runs the handler.

Add a `title` state and an `add()` handler to `TaskList`:

```php title="src/Ui/Task/TaskList.phem"
#[State]
public string $title = '';

public function add(): void
{
    $title = trim($this->title);

    if ('' === $title) {
        return;
    }

    $id = max(array_column($this->tasks, 'id')) + 1;
    $this->tasks[] = ['id' => $id, 'title' => $title, 'done' => false];
    $this->title = '';
}
```

In `render()`, add the form at the top of the `<section>`:

```php title="src/Ui/Task/TaskList.phem"
return (
    <section>
        <form onSubmit={{ add }}>
            <input name="title" phem:bind={{ title }} placeholder="A new task" />
            <button type="submit">Add</button>
        </form>
        <ul>
            {% for task in tasks %}
                <TaskItem key={{ task.id }} title={{ task.title }} done={{ task.done }} onToggle={{ toggle(task.id) }} />
            {% endfor %}
        </ul>
        <p>{{ left }} left</p>
    </section>
);
```

Type a title and press Enter. The task appears in the list, and the field clears because `add()` resets `$this->title`.

> [!TIP]
> To save tasks for real, inject a Doctrine repository into the `TaskList` constructor and use it in the handlers. Every component is a Symfony service. See [Use services in a component](components.md#use-services-in-a-component).

## Test the Task List

Phem tests components without a browser: a test clicks, types and submits, then checks the HTML and the state. If your app doesn't have PHPUnit yet, install it:

```sh
composer require --dev phpunit/phpunit
```

### Test the Checkbox

Create `tests/Ui/Task/TaskListTest.php`:

```php title="tests/Ui/Task/TaskListTest.php"
<?php

namespace App\Tests\Ui\Task;

use App\Ui\Task\TaskList;
use Phem\Test\InteractsWithPhem;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class TaskListTest extends KernelTestCase
{
    use InteractsWithPhem;

    public function testToggle(): void
    {
        $this->mount(TaskList::class)
            ->assertSee('1 left')
            ->change('[data-phem-key="2"] input', true)
            ->assertSee('0 left')
            ->assertState('tasks', [
                ['id' => 1, 'title' => 'Read the tutorial', 'done' => true],
                ['id' => 2, 'title' => 'Build a page', 'done' => true],
            ]);
    }
}
```

`mount()` renders a single component, and `change()` sends an `onChange` event to the element that matches the selector.

### Test the Form and the Page

Add two more methods to `TaskListTest`:

```php title="tests/Ui/Task/TaskListTest.php"
public function testAdd(): void
{
    $this->mount(TaskList::class)
        ->fill('[name=title]', 'Write a test')
        ->submit('form')
        ->assertSee('Write a test')
        ->assertSee('2 left')
        ->assertState('title', '');
}

public function testTasksPage(): void
{
    $this->visit('/tasks')
        ->assertSee('My tasks')
        ->assertSee('Build a page');
}
```

`fill()` sets a bound field, and the next event sends its value. `visit()` renders a whole page through the Symfony kernel, security rules included.

### Run the Tests

Tests use the compiled files, so build first, then run PHPUnit:

```sh
vendor/bin/phemc build src
vendor/bin/phpunit tests/Ui
```

All three tests pass:

```text
OK (3 tests, 10 assertions)
```

## Next Steps

You've used Phem's main ideas. Go deeper with:

- [Philosophy and conventions](principles.md): the rules to keep in mind when you design components
- [The `.phem` syntax](syntax.md): markup, props, slots, lists, directives and attributes
- [Components and state](components.md): state, `mount()`, context and URL state
- [Pages and routes](pages.md): the document, routes, route values and redirects
- [Handle events](events.md) and [Handle forms](forms.md)
- [Client-side behavior](client-side.md): Stimulus and the built-in controllers
- [Security](security.md): access rules, state reuse and rate limits
- [Testing components and pages](testing.md): every test helper
- [Deployment](deployment.md): build for production and package a Docker image
