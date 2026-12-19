# Build a Task List With Phem

Check off **Build a page** and watch **1 left** become **0 left**. We'll build that interaction at `/tasks`, add a form for new tasks, and test both changes in PHP.

## Before You Begin

Start with the app from [Create your first Phem app](quickstart.md). Leave `symfony serve` running so the watcher compiles your `.phem` files as you save them. Allow about 20 minutes.

## Create the Tasks Page

Let's start with two tasks and a count. The first task is already done, so we can write the whole checklist in HTML.

Create `src/Ui/Task/TasksPage.phem`. The [`Document` component](pages.md#wrap-the-pages-in-a-document) comes from the quickstart. `#[Page('/tasks')]` gives this page its Symfony route.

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
                <li><label><input type="checkbox" checked /> Read the tutorial</label></li>
                <li><label><input type="checkbox" /> Build a page</label></li>
            </ul>
            <p>1 left</p>
        </Document>
    );
}
```

Open `/tasks` and click **Build a page**. Both boxes are checked. How many tasks does the page say you have left?

**1 left.** The browser changed the checkbox. The paragraph still says exactly what we typed into the file.

If you only need the answers when someone submits a form, I'd keep the plain checkboxes. Here we want the count to follow each click.

## Render the Tasks as a List

Try marking **Build a page** as done in the file. You'd have to add `checked` to the input and change the paragraph to `0 left`. Let's give PHP the two tasks and let it work out the count.

In `TasksPage.phem`, replace the function, including its `#[Page]` attribute. Keep the imports.

```php title="src/Ui/Task/TasksPage.phem"
#[Page('/tasks')]
function TasksPage(): Node
{
    $tasks = [
        1 => ['title' => 'Read the tutorial', 'done' => true],
        2 => ['title' => 'Build a page', 'done' => false],
    ];
    $left = count(array_filter($tasks, fn (array $task): bool => !$task['done']));

    return (
        <Document title="Tasks">
            <h1>My tasks</h1>
            <ul>
                {% for id, task in tasks %}
                    <li key={{ id }}>
                        <label>
                            <input type="checkbox" checked={{ task.done }} />
                            {{ task.title }}
                        </label>
                    </li>
                {% endfor %}
            </ul>
            <p>{{ left }} left</p>
        </Document>
    );
}
```

The markup uses Twig. The loop reads the PHP variable `$tasks` as `tasks`, and `{{ left }}` prints `$left`. Each array key is a task ID. Using it as the [list key](syntax.md#lists-and-keys) lets the browser recognize the same row even if we move it.

Try setting `'done' => true` for task 2 in PHP. Save the file and reload `/tasks`. Both boxes are checked and the count reads **0 left**. Set it back to `false`, save and reload.

Now check **Build a page** in the browser. Still **1 left**. We've taught PHP how to count, but the click never reaches PHP.

## Toggle a Task

If all I wanted was a live count, I'd use [Stimulus](client-side.md) to count the unchecked boxes without a request. We're about to let people add tasks in PHP, too. Let's have both actions update the same array.

### Create the Task List Component

Every call to `TasksPage()` starts with the same two tasks. How do we keep the first change when the second click comes in?

Create `src/Ui/Task/TaskList.phem` as a class. A [`#[State]` property](components.md#keep-state-between-events) holds the tasks between clicks. A method handles the change. The count stays local to `render()`.

```php title="src/Ui/Task/TaskList.phem"
<?phem

namespace App\Ui\Task;

use Phem\Attribute\{Component, State};
use Phem\{Event, Node};

#[Component]
final class TaskList
{
    #[State]
    public array $tasks = [
        1 => ['title' => 'Read the tutorial', 'done' => true],
        2 => ['title' => 'Build a page', 'done' => false],
    ];

    public function setDone(int $id, Event $event): void
    {
        $this->tasks[$id]['done'] = (bool) $event->checked;
    }

    public function render(): Node
    {
        $left = count(array_filter($this->tasks, fn (array $task): bool => !$task['done']));

        return (
            <section>
                <ul>
                    {% for id, task in tasks %}
                        <li key={{ id }}>
                            <label>
                                <input
                                    type="checkbox"
                                    checked={{ task.done }}
                                    onChange={{ setDone(id) }}
                                />
                                {{ task.title }}
                            </label>
                        </li>
                    {% endfor %}
                </ul>
                <p>{{ left }} left</p>
            </section>
        );
    }
}
```

Read `onChange={{ setDone(id) }}` as “when this box changes, call `setDone()` for this task.” Phem remembers the ID `2` when it renders the second row. It calls the method only when the checkbox changes.

Phem supplies the second argument, the [event](events.md#read-the-event). For this checkbox, `$event->value` is `"on"` either way. It's `$event->checked` that tells us whether you checked or unchecked it.

### Show the Task List on the Page

Replace the function in `TasksPage.phem` again. The page and the list share a namespace, so you can use `<TaskList />` directly.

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

Open `/tasks` again. Check **Build a page**, then uncheck **Read the tutorial**. Watch which task is still open after the second click.

| What you do | Unfinished task | What you see |
| --- | --- | --- |
| Open the page | Build a page | 1 left |
| Check **Build a page** | None | 0 left |
| Uncheck **Read the tutorial** | Read the tutorial | 1 left |

Why does the last row say **1 left**? If the second click started from the original array, unchecking the first box would leave **both** tasks open.

Each change costs one request. The browser sends the event and the list's signed state. On the second click, Phem restores `$tasks` with task 2 already done, runs `setDone()` for task 1 and calls `render()`. The browser applies the new HTML in place.

Notice that `setDone()` never touches `$left`. If we kept the count in another `#[State]` property, we'd have to remember to update it on every check, uncheck and addition. Here we just count the unfinished tasks each time we render.

## Extract a Task Component

We're about to put a form above the list. Before `render()` gets longer, let's give the checkbox and its label a name.

Create `src/Ui/Task/TaskItem.phem`. A row needs a title, a checked flag and a handler to call when the box changes. Those inputs are its [props](syntax.md#component-props). In a function component, they're the parameters.

```php title="src/Ui/Task/TaskItem.phem" sandbox="tasks"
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

In `TaskList.phem`, replace the entire `<li>…</li>` inside the loop with this tag.

```php title="src/Ui/Task/TaskList.phem"
<TaskItem
    key={{ id }}
    title={{ task.title }}
    done={{ task.done }}
    onToggle={{ setDone(id) }}
/>
```

Reload `/tasks` and try the same two clicks. You should get the same counts. The list still chooses the task ID. The row passes the handler it received as `onToggle` straight to the checkbox's `onChange`.

If each row kept its own `done` flag, we'd need a way to tell the list about every change. Keeping [the state in the list](components.md#share-state-between-two-components) lets the rows and the total read the same values.

## Add Tasks With a Form

So far, adding **Write a test** means opening `TaskList.phem` and editing the array. Let's do it from the page instead.

We don't need to send a request for every letter. [`phem:bind`](forms.md#bind-a-field-to-state-without-a-handler) links the input to `$title` and lets the next event carry what you've typed.

Here's the complete `TaskList.phem`. The additions are the `$title` property, the `add()` method and the form above the list.

```php title="src/Ui/Task/TaskList.phem" sandbox="tasks"
<?phem

namespace App\Ui\Task;

use Phem\Attribute\{Component, State};
use Phem\{Event, Node};

#[Component]
final class TaskList
{
    #[State]
    public array $tasks = [
        1 => ['title' => 'Read the tutorial', 'done' => true],
        2 => ['title' => 'Build a page', 'done' => false],
    ];

    #[State]
    public string $title = '';

    public function setDone(int $id, Event $event): void
    {
        $this->tasks[$id]['done'] = (bool) $event->checked;
    }

    public function add(): void
    {
        $title = trim($this->title);
        if ('' === $title) {
            return;
        }

        $this->tasks[] = ['title' => $title, 'done' => false];
        $this->title = '';
    }

    public function render(): Node
    {
        $left = count(array_filter($this->tasks, fn (array $task): bool => !$task['done']));

        return (
            <section>
                <form onSubmit={{ add }}>
                    <label>
                        New task
                        <input name="title" phem:bind={{ title }} />
                    </label>
                    <button type="submit">Add</button>
                </form>
                <ul>
                    {% for id, task in tasks %}
                        <TaskItem
                            key={{ id }}
                            title={{ task.title }}
                            done={{ task.done }}
                            onToggle={{ setDone(id) }}
                        />
                    {% endfor %}
                </ul>
                <p>{{ left }} left</p>
            </section>
        );
    }
}
```

Open `/tasks` in a fresh tab. Type a title, but **check a box before you submit**. Watch the requests in your browser's Network panel.

| What you do | What reaches PHP | What you see |
| --- | --- | --- |
| Type **Write a test** | Nothing yet | Two tasks, **1 left** |
| Check **Build a page** | The new title and the checkbox change | Two tasks, **0 left**, the title still in the field |
| Return to the field and press Enter | The submit event | Three tasks, **1 left**, an empty field |

Why didn't checking the box add the task? Phem sets `$this->title` **before** it runs `setDone()`. The draft survives the update. Only submitting the form calls `add()`, which appends the task and clears the field.

PHP gives the new task the next integer key, `3`. Check **Write a test** to bring the count back to **0 left**. Try submitting just spaces, too. The early return in `add()` keeps an empty row out of the list.

## Do Two Lists Share Their Tasks?

Remember the two counters in the quickstart? Imagine Ada and Grace are working through this tutorial together. Can they each check off **Build a page** on the same screen?

On the docs site, select **Run the example** below. To try it locally, temporarily replace `src/Ui/HomePage.phem` and open `/`. Leave `TasksPage.phem` as it is.

```php title="src/Ui/HomePage.phem" sandbox="tasks"
<?phem

namespace App\Ui;

use App\Ui\Task\TaskList;
use Phem\Attribute\Page;
use Phem\Node;

use function App\Ui\Layout\Document;

#[Page('/')]
function HomePage(): Node
{
    return (
        <Document title="Two checklists">
            <h1>Two checklists</h1>
            <h2>Ada</h2>
            <TaskList />
            <h2>Grace</h2>
            <TaskList />
        </Document>
    );
}
```

Check **Build a page** under **Ada**. Ada has **0 left**. Grace still has **1 left**. Even though both lists have a task with ID `2`, each `<TaskList />` has its own state. If you changed your home page, you can restore it now.

What about the task you added earlier? Open `/tasks` in a new tab. **Write a test** is gone. The browser carries the signed state between events on the page. A fresh visit starts from the defaults in `TaskList`.

## Test the Task List

Let's test the moment when you typed **Write a test** and checked a box. The title should still be in the field, and the list should still have just two tasks.

Phem's [test helpers](testing.md) let us replay those steps in PHP without a browser. If you don't have PHPUnit yet, run `composer require --dev phpunit/phpunit`. Create `tests/Ui/Task/TaskListTest.php`.

```php title="tests/Ui/Task/TaskListTest.php"
<?php

namespace App\Tests\Ui\Task;

use App\Ui\Task\TaskList;
use Phem\Test\InteractsWithPhem;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class TaskListTest extends KernelTestCase
{
    use InteractsWithPhem;

    public function testAddAfterCheckingATask(): void
    {
        $this->mount(TaskList::class)
            ->assertSee('1 left')
            ->fill('[name=title]', 'Write a test')
            ->change('[data-phem-key="2"] input', true)
            ->assertSee('0 left')
            ->assertState('title', 'Write a test')
            ->assertSelectorCount(2, 'li')
            ->submit('form')
            ->assertSee('Write a test')
            ->assertSee('1 left')
            ->assertState('title', '')
            ->change('[data-phem-key="3"] input', true)
            ->assertSee('0 left');
    }

    public function testBlankTitle(): void
    {
        $this->mount(TaskList::class)
            ->fill('[name=title]', '   ')
            ->submit('form')
            ->assertSelectorCount(2, 'li')
            ->assertSee('1 left');
    }

    public function testTasksPage(): void
    {
        $this->visit('/tasks')
            ->assertSee('My tasks')
            ->assertSee('Build a page')
            ->change('[data-phem-key="2"] input', true)
            ->assertSee('0 left');
    }
}
```

`fill()` types without sending an event. `change()` sends the checkbox change, so we can inspect the draft **before** submitting. The selector uses the `data-phem-key` that Phem puts on the row for `key={{ id }}`.

[`mount()` renders one component](testing.md#choose-between-mount-and-visit). The last test uses `visit()` to load the page through Symfony. If you accidentally remove `<TaskList />` from the page, the first two tests will still pass. The third will fail.

### Run the Tests

Run these commands from the app directory. PHPUnit uses the compiled files, so build them first.

```sh
vendor/bin/phemc build src
vendor/bin/phpunit tests/Ui/Task/TaskListTest.php
```

All three tests should pass. For one more check, try removing `$this->title = '';` from `add()`. Rebuild and run the tests again. The new row still appears, but the assertion about the empty title fails. Put the line back and rerun both commands.

## Next Steps

I'd keep this version for a checklist someone uses while working through a page. For a list they expect to find tomorrow, I'd [inject a repository into `TaskList`](components.md#use-services-in-a-component). Load the tasks in `mount()` and save changes in `add()` and `setDone()`.

[Signed state](principles.md#treat-state-as-ui-state-not-trusted-data) can come back from an older tab. When saving a task, check that the current user can edit it. Then add a test that opens `/tasks` a second time and finds **Write a test** still there.
