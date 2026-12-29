# Build a Task List With Phem

Build a page where you can add tasks, check them off and see how many are left. Then test both actions with PHPUnit.

## Before You Begin

Start with the app from the [quickstart](quickstart.md). Leave `composer dev` running so Phem rebuilds your files when you save.

## Create the Tasks Page

Create `src/Ui/Task/TasksPage.phem` with two tasks. Start with plain list items so you can check the route before adding any behavior.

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

Open `/tasks`. You should see **My tasks** and two items. The `#[Page('/tasks')]` attribute registers the route, and [`Document`](pages.md#wrap-the-pages-in-a-document) gives the browser tab the title **Tasks**.

The page doesn't need to remember anything yet, so a function is enough.

> [!TIP]
> Run `bin/console phem:render /tasks` to print a page's HTML in the terminal, without a browser.

## Extract a Task Component

Both tasks use the same markup. Move it into `src/Ui/Task/TaskItem.phem` next to the page. Each function parameter is a prop the page can pass to `TaskItem`.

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

Use `<TaskItem title="Read the tutorial" done={{ true }} />` to render a completed task. You can omit `done` for an unfinished task because it defaults to `false`.

Twig reads `$title` as `{{ title }}`. When `done` is true, `className` adds the CSS class `done`.

## Render the Tasks as a List

In `TasksPage.phem`, replace the page function and its `#[Page]` attribute with this version. Keep the namespace and imports.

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

The page loops over `$tasks` and passes each row to `TaskItem`. Both components share a namespace, so there's nothing to import. Inspect the list in your browser to see the keys and the `done` class.

```html
<ul>
    <li data-phem-key="1" class="done">Read the tutorial</li>
    <li data-phem-key="2" class="">Build a page</li>
</ul>
```

Use the task ID as the `key`. If the order changes, Phem can still match each row to the same task.

## Toggle a Task

The checkbox and the number of unfinished tasks both depend on the same list. Keep that list in one component so the two stay in sync.

### Add a Checkbox to the Task

Replace `TaskItem.phem` with this version. Each item displays the checkbox and calls the `onToggle` handler supplied by the list. You'll connect the list to the page in the next two steps.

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

Create `src/Ui/Task/TaskList.phem`. The list needs to remember changes between clicks, so use a class with a `#[State]` property.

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

Inside `TaskList`, add `render()` after `toggle()`, before the class's closing brace.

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

`tasks` refers to `$this->tasks`. Each time the list renders, PHP counts the unfinished tasks and Twig displays the result as `{{ left }}`.

`onToggle={{ toggle(task.id) }}` tells Phem which task to change later. Checking the second box calls `toggle(2)`. Rendering the list alone never toggles a task.

### Show the Task List on the Page

Replace the function and its attribute in `TasksPage.phem`. The page can stay a function because `TaskList` now owns the state.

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

Open `/tasks`. You should see **1 left**. Check **Build a page** and the count drops to **0 left**. Uncheck it and the count returns to **1 left**.

The browser sends the change to Symfony. Phem restores the list, runs `toggle(2)` and renders the new checkbox and count. The browser updates the list in place.

## Add Tasks With a Form

Add a `$title` property and an `add()` method to `TaskList`. The method ignores blank titles and clears the field after adding a task.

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

In `render()`, keep the line that calculates `$left` and replace the `return` statement. The form binds the field to `$title` and calls `add()` on submit.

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

Type **Write a test** and press Enter. The task appears, the count increases by one and the field clears.

`phem:bind` collects what you type without sending a request for each keystroke. When you submit the form, Phem sets `$this->title` before it calls `add()`.

These changes last only for the current page. Reloading starts with the original two tasks. To keep them across visits, [inject a repository](components.md#use-services-in-a-component) and save changes in the handlers.

## Test the Task List

You can test these interactions without opening a browser. The starter app already has PHPUnit. In another app, install it with `composer require --dev phpunit/phpunit`.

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

You should see three passing tests. Each test starts with a fresh list, so adding a task takes the count from **1 left** to **2 left**.

## Next Steps

- [Share state between components](components.md#share-state-between-two-components) if you want to display the count elsewhere on the page.
- [Validate form input](forms.md) to show a message when the title is empty.
- [Test components and pages](testing.md) to check more interactions.
