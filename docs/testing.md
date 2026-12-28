# Test Components and Pages

Use Phem's PHPUnit helpers to click a button, submit a form and check the result without a browser. This example tests a counter on its own and then on a page.

```php
use Phem\Test\InteractsWithPhem;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CounterTest extends KernelTestCase
{
    use InteractsWithPhem;

    public function testIncrement(): void
    {
        $this->mount(Counter::class, ['label' => 'Clicks'])
            ->click('button')
            ->assertSee('Clicks 1 times')
            ->assertState('count', 1);
    }

    public function testCountersPage(): void
    {
        $this->visit('/counters')
            ->click('button')
            ->assertSee('Clicked 1 times');
    }
}
```

## Set Up the Test Helpers

1. Install PHPUnit with `composer require --dev phpunit/phpunit`.
2. Check that the `test` environment sets `framework.test: true`. The Symfony recipe does this for you.
3. Run `vendor/bin/phemc build src` before the tests so they use the latest compiled components.
4. Add `InteractsWithPhem` to a `KernelTestCase` or `WebTestCase`.

For a component package without its own Symfony app, use [`Phem\Test\TestKernel`](package-authoring.md#test-a-package).

## Choose Between mount() and visit()

Use `mount()` for component behavior. Use `visit()` when routing, page security or the surrounding document matters.

| | `mount(Component::class, $props)` | `visit('/url')` |
|---|---|---|
| What it renders | One component, with its props | A page, with its document |
| How events run | In the test process | As HTTP requests through the kernel |
| Page access rules (firewall, `access_control`, `#[IsGranted]` and `#[RateLimit]` on the page) | Don't apply | Apply |
| `#[IsGranted]` on a handler or a component class | Applies | Applies |
| Session | A new one for the test | The browser's cookies, sent with each request |
| Signed-in user | `mount(..., user: $user)` signs them in for the first render and every event | `visit(..., user: $user)` starts the browser with the user's session |
| Redirect from a handler | `assertRedirect()` | `assertRedirect()`, then `followRedirect()` |

Both helpers sign and verify state as they would in a browser. During `visit()`, server exceptions propagate to your test.

With `mount()`, each component keeps its own [signed-in user](#sign-a-user-in) across events. Pass props as the second argument. Use `Phem\Html` for slots such as `children`.

```php
$this->mount(Card::class, ['title' => 'Hello', 'children' => new Html('<p>Body</p>')]);
```

For a function component, pass the function's name, for example `'App\Ui\Common\Badge'`.

If the component's `mount()` method accepts a `Request`, it receives a `GET` for `/` on the first render and a `POST` during test events.

## Simulate User Actions

Target an element with a CSS selector. The helper sends the event to the nearest matching handler and updates the HTML before the next assertion.

| Action | Event | Example |
|---|---|---|
| `click($selector)` | `onClick`. A submit button also submits its form (`onSubmit`), or sends a form with no handler to its `action` | `->click('button.add')` |
| `doubleClick($selector)` | `onDoubleClick` | `->doubleClick('li')` |
| `change($selector, $value)` | `onChange`, `onInput`, or `phem:live` | `->change('[name=q]', 'Curie')` |
| `fill($selector, $value)` | None: the next event sends the bound field (`phem:bind`) | `->fill('[name=q]', 'Curie')->click('button')` |
| `submit($selector, $fields)` | `onSubmit`, or, for a form with no handler, the form's request to its `action` (returns the next page) | `->submit('form', ['name' => 'Ada'])` |
| `upload($selector, $paths)` | None: the next submit of its form sends the files | `->upload('[name=photo]', __DIR__.'/ada.jpg')->submit()` |
| `visible($selector)` | `onVisible` | `->visible('#more')->assertSee('Item 40')` |
| `poll($selector)` | One `onPoll`. Fails when the element has no `phem:poll` interval | `->poll('#status')->assertSee('Done')` |
| `call($selector, $detail)` | `onCall`, with the detail in `$e->detail` | `->call('ul.board', ['card' => 'c', 'index' => 0])` |
| `drop($selector, $paths)` | `onDrop`, with the files | `->drop('.dropzone', [__DIR__.'/ada.jpg'])` |
| `paste($selector, $paths)` | `onPaste`, with the files | `->paste('textarea', __DIR__.'/shot.png')` |
| `keyDown($selector, $key, $modifiers)`, `keyUp(...)` | `onKeyDown`, `onKeyUp`, or nothing for a key that `phem:key` doesn't list | `->keyDown('textarea', 'Enter', ['ctrl'])` |
| `shortcut($key, $modifiers)` | The `onClick` of the first usable element with this `phem:shortcut` | `->shortcut('k', ['mod'])` |
| `focus($selector)`, `blur($selector)` | `onFocus`, `onBlur` | `->focus('input')` |
| `fire($selector, $type, $event)` | Any DOM event, like `contextmenu` or `scroll` | `->fire('div', 'contextmenu')` |
| `load($selector)` | The load of a `<Suspense>` boundary | `->load()`, `->load('#report')` |
| `visit($uri, $cookies)` | None: opens a page in the same browser | `$customer->visit('/bag')` |
| `receive()` | Pushes from other requests | `$other->receive()->assertSee('Hi')` |
| `hear($event)` | The `#[On]` listeners of a `mount()` test (see [Test a Listener](#test-a-listener)) | `->hear(new CartChanged(1))` |

An action fails the test when it couldn't work in a browser either: no element matches, the element is disabled, no handler gets the event (a form with no `onSubmit` handler is fine: it goes to its `action`), the form has no such field or the select no such option, or there's nothing to `load()` or `receive()`.

### Fill Fields and Submit Forms

`change()` and `fill()` take a value that fits the field:

- **Text field** (`<input>`, `<textarea>`): a string
- **Checkbox**: `true` or `false`
- **Radio button**: `true`, or the value of a button in its group
- **`<select>`**: an option's value, or a list of values for `<select multiple>`

`submit()` takes a form, or the button that submits it, and sets the field values first. For a group of checkboxes (`tags[]`), pass the list of values to check.

For a form without `onSubmit`, such as Symfony's `form_login`, `submit()` sends a regular request to the form's `action`. The submit button can override the destination, method or encoding with `formaction`, `formmethod` or `formenctype`.

- A `GET` puts the fields in the query string. A `POST` sends them in the body. Both include hidden inputs such as `_csrf_token` and the submit button.
- File uploads require a `POST` with `enctype="multipart/form-data"`. Other submissions send only the filenames.
- With `enctype="text/plain"`, each field uses a `name=value` line with CRLF line breaks. An image button sends `name.x` and `name.y`.

`submit()` returns a new tester for the response. Chain `assertRedirect()` or `followRedirect()` on that tester.

```php
$this->visit('/search')
    ->submit('form', ['q' => 'Curie'])
    ->assertSee('Results for Curie');
```

A `click()` on the submit button of such a form does the same. If the button has an `onClick` handler, the click event goes first and then the form, as in the browser, unless `phem:prevent` cancels the click. It only works on a page from `visit()`: a mounted component has no browser to send the form, so the test fails. A form with `method="dialog"` sends no request, so `submit()` fails on it too.

A required field with no value fails the test, because the browser blocks that submit too. Fill the field, or test the form as sent with `novalidate` on the form or `formnovalidate` on the button. Only `required` is checked, not `pattern`, `minlength` or the input type.

Since a form with no handler is a normal browser submit, a forgotten `onSubmit` no longer fails the test: the form goes to its `action`, often the same page, and comes back with a 200. Check the result of the submit (`assertState()`, `assertSee()`, `url()`), not only its status.

### Upload Files

`upload()` takes a path, or a list of paths for `<input type="file" multiple>`. An empty list removes the files. The handler gets a temporary copy of each file, so it can move it. As in a browser, the files stay in the input after an event, until the handler calls `$reply->clearFiles()`.

`drop()` and `paste()` send their files with the event at once, in `$e->files`. Pass `text` to set `$e->text`: `->paste('input', text: 'https://example.com')`.

Inputs with `data-phem-upload` upload before the event, as in the browser. With `chunked`, the handler gets a file from `upload_dir`. With `direct`, the test doesn't send anything to storage and the handler gets the `DirectFile`, so give the test a `DirectUploader` that doesn't need storage. If the server refuses an upload (a `413`, a `507`), the event fails with that status.

### Load Suspense Boundaries

A page's first render shows its `<Suspense>` boundaries the way the browser has them after the stream ends: regular boundaries show their children, `lazy` ones show their fallback. `load()` loads every boundary that still shows its fallback, or only the one you select. Call it again for boundaries inside the loaded content:

```php
$this->visit('/dashboard')
    ->assertSee('Loading the chart')
    ->load()
    ->assertSee('North: 1200 €');
```

## Check the HTML and State

Every assertion returns the tester, so you can keep chaining. After a handler that redirects, `assertToast()`, `assertDispatched()` and `assertAnnounced()` check the browser events that the next page gets:

```php
$this->visit('/scientists/7')
    ->click('#delete')
    ->assertRedirect('/scientists')
    ->assertToast('The scientist is deleted.', ToastType::Success);
```

Right after `visit()` or `followRedirect()`, the same assertions check the browser events that the page shows when it loads: the toasts of its own `mount()`, of a `mount()` that redirected to it, and of the flash bag (see [Show a Toast When the Page Loads](pages.md#show-a-toast-when-the-page-loads)):

```php
$this->visit('/checkout')
    ->followRedirect()
    ->assertToast('Your cart is empty.', ToastType::Warning);
```

| Assertion | Checks |
|---|---|
| `assertSee($text)`, `assertDontSee($text)` | The body text (white space collapses) |
| `assertSeeHtml($html)`, `assertDontSeeHtml($html)` | The HTML |
| `assertSelectorExists($selector)`, `assertSelectorNotExists($selector)` | An element |
| `assertSelectorCount($count, $selector)` | The number of elements |
| `assertSelectorTextContains($selector, $text)` | The text of the first match |
| `assertState($name, $value)` | A `#[State]` property of the page or the mounted component |
| `assertState($name, $value, in: $selector)` | A `#[State]` property of a child component |
| `assertStatus($status)` | The HTTP status of the last response |
| `assertRedirect($url)`, `assertNoRedirect()` | A redirect from a handler (`RedirectTo`, `RedirectResponse`) or from the page |
| `assertReload()` | The last event got a `409`, so the browser reloads |
| `assertQuery($key, $value)` | A query string key (`#[Url]`) after the last action: a string, a list, or `null` |
| `assertDispatched($name)`, `assertDispatched($name, $detail)`, `assertNotDispatched($name)` | A browser event from `$reply->dispatch()` |
| `assertToast($message)`, `assertToast($message, ToastType::Error)`, `assertToast($message, title: 'Export complete')` | A toast from `$reply->toast`, `Phem\Toasts` or an `addFlash()` (or a pushed toast, after `receive()`), with its type and title. After `visit()`, the toasts that the page shows when it loads |
| `assertAnnounced($message)` | A screen reader message from `$reply->announce()`, `Phem\Announcements`, or a `phem:announce` element |
| `assertStreamed($target, $text)`, `assertNotStreamed($target)` | The text that a `#[Streamed]` handler sent to a `phem:stream` element, before the morph (see [Test a Streamed Handler](#test-a-streamed-handler)) |

To read values directly, use `html()`, `text()`, `state()`, `url()`, `cookies()` (pages only), and `document()` (a `Dom\HTMLDocument`). `url()` returns the URL the browser shows, with the `#[Url]` query string.

### Check the State of a Child Component

Pass a selector in `in`. The tester finds the closest component around that element that has `#[State]` properties:

```php
$this->visit('/')
    ->click('#toggle')
    ->assertState('on', true, in: '#toggle')   // the Toggle component around the button
    ->assertState('count', 0);                 // the page
```

`state(in: '#toggle')` returns all of that component's properties.

> [!NOTE]
> The lookup uses the DOM, and slot content sits inside the component that renders the slot. A selector inside a slot finds that component, not the one that passed the slot.

### Check a Handler's Reply Without the Tester

A unit test can call a handler directly. Pass it a `Reply`, then check what it asked for with `refreshes()`, `clearsFiles()` and `calls()`, the methods it passed to `$reply->then()`:

```php
$reply = new Reply(new BrowserEventDispatcher());
new TodoList($todos)->add($reply);

self::assertTrue($reply->refreshes());
self::assertFalse($reply->clearsFiles());
```

For toasts and browser events, use the tester's `assertToast()` and `assertDispatched()`.

### Test a Streamed Handler

A [`#[Streamed]` handler](events.md#stream-a-handlers-output) sends chunks before its answer, and the morph usually empties the `phem:stream` element again. `assertStreamed()` checks the text the element showed just before the morph, with all the chunks of the last action applied:

```php
$this->mount(ChatBox::class)
    ->submit('form', ['question' => 'Who was Marie Curie?'])
    ->assertStreamed('answer', 'Marie Curie was a physicist')
    ->assertSee('Marie Curie was a physicist');
```

The text must match the whole content, with the white space collapsed. When several components have the same target name, pass a selector of an element in the right one, or of the `phem:stream` element itself: `assertStreamed('answer', 'Hi', in: '#support-chat')`. A chunk to a name that the component doesn't have fails the test.

To test a Stop button, or a user who closes the tab, call `closeStreamAfter()` before the action. The browser closes the stream after that many chunks: the `append()` that sends the last of them throws `Phem\StreamClosed`, and the page gets no answer, so it keeps its state from before the event:

```php
$this->mount(ChatBox::class)
    ->closeStreamAfter(1)
    ->submit('form', ['question' => 'Who was Marie Curie?'])
    ->assertStreamed('answer', 'Marie')
    ->assertDontSee('was a physicist');
```

It applies to the next streamed event only.

### Test an Async Handler

An action on an [`#[Async]` handler](events.md#keep-the-page-usable-during-a-slow-handler) also runs the methods it passed to `$reply->then()`, so you can check the final page right away:

```php
$this->mount(SalesReport::class)
    ->click('#generate')
    ->assertSee('Sales rose by 12%');
```

To test what happens when the user clicks something else in the meantime, call `holdCalls()` first. The methods then wait for `runCalls()`, as they would for a slow handler in the browser:

```php
$this->mount(SalesReport::class)
    ->holdCalls()
    ->click('#generate')
    ->click('#previous')
    ->runCalls()
    ->assertSee('Sales in 2025')
    ->assertDontSee('Sales rose by 12%');
```

`assertStreamed()` and `closeStreamAfter()` work for an [`#[Async, Streamed]` handler](events.md#take-other-events-while-it-streams) too, also when another handler started it with `$reply->then()`:

```php
$this->mount(ChatBox::class)
    ->fill('textarea', 'Who was Marie Curie?')
    ->submit('form')
    ->assertStreamed('answer', 'Marie Curie was a physicist')
    ->assertSelectorTextContains('li:last-child', 'Marie Curie was a physicist');
```

### Test a Listener

A component with [`#[On]`](events.md#update-other-components-with-events) changes when another component's handler dispatches an event. In a `mount()` test, give it the event with `hear()`. The listeners run as after a handler that dispatched it:

```php
$counter = $this->mount(CartCounter::class)->assertSee('Cart (0)');
$cart->add($book);

$counter->hear(new CartChanged($cart->id))->assertSee('Cart (1)');
```

In a `visit()` test, click the button whose handler dispatches the event, and check the whole page: `hear()` throws a `LogicException` there.

## Test Real-Time Updates

On a page with `#[Broadcast]` (on the page or on one of its components), `receive()` applies the pushes of `Phem\Stream\Streams` since the render or the last `receive()`. With `framework.test: true`, streams go to memory instead of a Mercure hub.

To see a push, open the page twice, like two tabs:

```php
$other = $this->visit('/guestbook');
$this->visit('/guestbook')->fill('[name=message]', 'Hi')->click('button');

$other->receive()->assertSee('Hi');
```

Pushes behave as in the browser: a stream marks its component as stale for the next event, a `refresh()` renders the page again, and [feeds](feeds.md#test-a-feed) keep their items across a morph. A pushed toast (`->toast->success()`) counts for `assertToast()` after `receive()`, except in the page whose event pushed it:

```php
$other = $this->visit('/projects/PHEM/board');
$this->visit('/projects/PHEM/board')->click('#move-12')->assertToast('PHEM-12 moved to Review');

$other->receive()->assertToast('Ana moved PHEM-12 to Review', title: 'Board');
```

## Sign a User In

Pass `user:` to `mount()` or `visit()` to run the test as that user. It works like `KernelBrowser::loginUser()`: the user can be any `UserInterface`, and `firewall:` (default `main`) names the firewall of their token.

Take a component whose handler checks a voter:

```php
#[Component]
final class QuickAdd
{
    #[Prop] public Project $project;
    #[State] public int $added = 0;

    #[IsGranted('PROJECT_EDIT', subject: 'project')]
    public function add(): void
    {
        ++$this->added;
    }

    public function render(): Node
    {
        return (
            <form onSubmit={{ add }}>
                <input name="title" />
                <button>Add ({{ added }})</button>
            </form>
        );
    }
}
```

A member can add a task, and a viewer gets an `AccessDeniedException`:

```php
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

public function testAMemberAddsATask(): void
{
    $this->mount(QuickAdd::class, ['project' => $project], user: $member)
        ->submit('form', ['title' => 'A task'])
        ->assertSee('Add (1)');
}

public function testAViewerCannotAddATask(): void
{
    $this->expectException(AccessDeniedException::class);

    $this->mount(QuickAdd::class, ['project' => $project], user: $viewer)
        ->submit('form', ['title' => 'A task']);
}
```

The user is signed in before the first render, so `#[CurrentUser]` in a `mount()` method, `Security::getUser()`, `app.user` in Twig and your voters all see them, in the first render and in every event.

Before each event, the tester loads the user again, as a request does. See [Replace a Service in a Test](#replace-a-service-in-a-test) for the details.

Each mounted component keeps its own user, as if it had its own browser. Mounting a component without `user:` gives an anonymous one, even when another component of the same test has a user, so you can compare two users side by side:

```php
$asMember = $this->mount(QuickAdd::class, ['project' => $project], user: $member);
$asGuest = $this->mount(QuickAdd::class, ['project' => $project]);

$asMember->submit('form', ['title' => 'A task'])->assertSee('Add (1)');
$asGuest->submit('form', ['title' => 'A task']); // AccessDeniedException
```

A handler that calls `Security::login()` or `Security::logout()` changes the user of that component's next events, and of no other component. To run the same component as another user, mount it again with that user.

With `visit()`, the token goes into a new session, and the browser starts with that session's cookie. The firewall reads it on every request, and pages you open from the same browser with `$page->visit()` have the same user:

```php
$this->visit('/projects/PHEM/board', user: $member)
    ->submit('form.quick-add', ['title' => 'A task'])
    ->assertSee('Add (1)');
```

This needs `framework.session` with a storage the test can write, like the `session.storage.factory.mock_file` that the `test` environment uses, and only a stateful firewall reads the session. If your firewall isn't `main`, pass its name, or its `context` option if it has one, as `firewall:`. The user is serialized into the session, so a user that can't be serialized (with Doctrine relations, for example) fails, as it does with `loginUser()`.

## Open Pages in the Same Browser

Each `$this->visit()` starts a new browser. To open another page in the same browser, with its session (a signed-in user, for example), call `visit()` on the page instead. Pages of one browser share cookies, like tabs, and each gets its own pushes. A relative URL resolves against the page's URL, like a link.

### Sign In Users and Watch Their Pages

Give each browser its user with `user:`, then open their pages:

```php
$bag = $this->visit('/bag', user: $customer);
$this->visit('/admin/products/5', user: $staff)->click('#hide');

$bag->receive()->assertSee('The bag changed');
```

To test the login itself, submit the login page. Here it's the `form_login` page from [Sign In With a Login Form](security.md#sign-in-with-a-login-form). Its form has no `onSubmit` handler, so `submit()` sends it to the firewall's `check_path`, just like the browser, and the firewall answers with a redirect to the target path:

```php
$customer = $this->visit('/login')
    ->submit('form', ['_username' => 'ada@example.com', '_password' => 'secret'])
    ->followRedirect();

$customer->visit('/bag')->assertSee('Your bag');
```

### Send Cookies

Pass cookies as name-to-value strings. The two `visit()` methods take them differently:

- **`$this->visit($uri, $server, $cookies)`**: the second argument is server values and headers, like `['HTTP_ACCEPT_LANGUAGE' => 'fr']`, so pass cookies by name: `$this->visit('/shop', cookies: [...])`.
- **`$page->visit($uri, $cookies)`**: the second argument is the cookies.

Cookies follow browser rules for host, `Path` and `Secure`. A cookie you pass replaces a response cookie with the same name, and the next response that sets it replaces yours. `cookies()` returns what the browser would send to the page's URL now:

```php
$page = $this->visit('/shop', cookies: ['currency' => 'EUR'])->assertSee('0,00 €');

$page->visit('/shop?set-currency=USD');
self::assertSame(['currency' => 'USD'], $page->cookies());

$page->visit('/bag', ['coupon' => 'SPRING'])->assertSee('Coupon SPRING');
self::assertSame(['coupon' => 'SPRING', 'currency' => 'USD'], $page->cookies());
```

A mounted component has no browser, so `cookies()` and `visit()` fail on it.

## Test an Error Page

In a `KernelTestCase`, `errorPage()` renders the [error page](error-pages.md) for an error at a URL, like the preview at `/_error/{code}`, so the test's debug mode doesn't get in the way. An `int` stands for an `HttpException` with that status:

```php
use Phem\Test\InteractsWithPhem;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

final class ErrorPageTest extends KernelTestCase
{
    use InteractsWithPhem;

    public function testAPageOfTheAdminThatIsNotThereLinksToTheDashboard(): void
    {
        $this->errorPage(404, '/admin/missing')
            ->assertStatus(404)
            ->assertSee('Back to the dashboard');
    }
```

Pass an exception to test other statuses, and check that the page doesn't leak its message:

```php
    public function testAServerErrorOffersToTryAgain(): void
    {
        $this->errorPage(new \RuntimeException('Boom.'), '/cart?page=2')
            ->assertStatus(500)
            ->assertSelectorExists('a[href="/cart?page=2"]')
            ->assertDontSee('Boom.');
    }

    public function testATooManyRequestsErrorShowsTheWait(): void
    {
        $this->errorPage(new TooManyRequestsHttpException(60), '/verify')
            ->assertStatus(429)
            ->assertSee('Try again in 60 seconds.');
    }
}
```

When no error page matches, `errorPage()` returns the Symfony page. Error pages have no events, so actions like `click()` don't work on them.

To see error pages through `visit()` and in end-to-end tests, set `show_exceptions: false` in the `test` environment (see [Preview an error page in debug mode](error-pages.md#preview-an-error-page-in-debug-mode)):

```php
$this->visit('/admin/missing')->assertStatus(404)->assertSee('Back to the dashboard');
```

## Replace a Service in a Test

Components get their services from the test container, so a change you make there applies to the next event. Say `Counter` stops at a maximum from a `Limits` service:

```php
final class Limits
{
    public int $max = 10;
}

// In Counter:
public function __construct(
    private readonly Limits $limits,
) {
}

public function increment(): void
{
    $this->count = min($this->count + 1, $this->limits->max);
}
```

Set the maximum to 1, and the second click doesn't change the count:

```php
$counter = $this->mount(Counter::class);
self::getContainer()->get(Limits::class)->max = 1;
$counter->click('button')->click('button')->assertState('count', 1);
```

Services reset (`kernel.reset`) before each event, as they do between two requests. The component's signed-in user is the exception: they stay signed in, as the session keeps them.

The reset clears the Doctrine entity managers, so the entities you passed as props would be detached. To keep your handler working as it does on a real request, the tester finds each entity prop again by its identifier before each event, including the entities in an array prop or a Doctrine `Collection` prop. The handler gets a managed entity, and it can save a new entity related to it:

```php
$order = new Order();
$entityManager->persist($order);
$entityManager->flush();

$this->mount(AddOrderLine::class, ['order' => $order])
    ->click('#add')
    ->click('#add')
    ->assertState('added', 2);
```

A new entity that has no identifier yet, a value that isn't an entity, and an entity that your test removed stay the same object.

Before each event, the tester reloads the signed-in user through the firewall's user provider. This lets voters compare users with `===` even when a handler loads an entity again.

The tester uses the `firewall:` passed to `mount()` or the firewall that signed the user in. If the firewall names no provider, the tester tries all providers. An unknown firewall fails on the first event.

Users that no provider recognizes and new, unsaved user entities stay as you supplied them. The tester also preserves roles passed through `user:`.

## Test With a Real Browser

The tester runs no JavaScript, so your Stimulus controllers don't run in it. For that, use a real browser such as Playwright. When the test process's kernel handles the browser's requests (as playwright-symfony does), streams go to memory and there's no Mercure hub, so `Phem\Test\BrowserHub` stands in for it. A browser with its own server process, like Panther, doesn't work with it.

1. Add `BrowserHub::initScript()` to each page before its scripts (Playwright's `addInitScript()`). It replaces `EventSource` with a fake.
2. Get the hub with `$this->browserHub()`. It collects updates from that point on.
3. After each step that can publish, evaluate `$hub->deliverScript()` in each page.
4. Wait until the root element loses its `data-phem-push-pending` attribute, which means the page has rendered the pushes and shown their toasts. Wait for it instead of sleeping.

With a Playwright client for PHP (method names depend on the client):

```php
$hub = $this->browserHub();
$customer->addInitScript(BrowserHub::initScript());
$staff->addInitScript(BrowserHub::initScript());
$customer->goto('/bag');
$staff->goto('/admin/products/5');

// The staff hides a product: a listener of the application pushes a refresh of the bags.
$staff->click('#hide');

foreach ([$customer, $staff] as $page) {
    $page->evaluate($hub->deliverScript());
    $page->waitForSelector('[data-controller~="phem"]:not([data-phem-push-pending])');
}

$customer->assertSee('The bag changed');
```

A step that publishes outside a request, like a command or a data fixture, must call `Streams::flush()` itself, because a request's streams only go out when it ends.

The fake hub doesn't check subscriber keys, so pages get private updates the real hub might refuse: test topic access against a real hub. It also compares update times, so the browser and the test must run on the same machine.
