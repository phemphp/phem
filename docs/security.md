# Secure Events and State

An event is just an HTTP request to your app, and a page's state comes back from the browser. So treat both the way you'd treat any request: check access on the server, and don't trust what the browser sends.

## Protect Events With Your Access Rules

An event is a `POST` request to its page's URL, so the page's access rules cover its events too: the firewall, `access_control` and `#[IsGranted]`. Each event also carries the page's route name (`_route`), so a rule on a route name works as well:

```yaml
# config/packages/security.yaml
security:
    access_control:
        - { route: '^admin_', roles: ROLE_ADMIN } # admin pages and their events
```

This holds for pages imported with a prefix, a host or a name prefix, localized or not, and for pages in your route files (see [Route a page from a route file](pages.md#route-a-page-from-a-route-file)). Phem adds the event routes after all imports, with their final names.

Phem only accepts events from the same origin, so another site can't send one.

## Protect One Handler With `#[IsGranted]`

A page's `#[IsGranted]` protects the page and all its events. To protect a single handler, put Symfony's `#[IsGranted]` on the method, as you would on a controller action:

```php
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Page('/posts/{id:post}')]
final class PostPage
{
    #[Path] public Post $post;

    public function like(): void
    {
        // Every user who can open the page.
    }

    #[IsGranted('ROLE_EDITOR')]
    public function delete(): RedirectTo
    {
        // Only editors.
    }

    #[IsGranted('POST_EDIT', subject: 'post')]
    public function rename(string $title): void
    {
        // Only users the POST_EDIT voter accepts for $this->post.
    }
}
```

When access is denied, the handler doesn't run and Phem throws an `AccessDeniedException`. The firewall then answers with a 403 or sends the user to the login page. With `statusCode: 404`, the event gets a 404 with the attribute's `message`.

The check needs `symfony/security-bundle`. It runs before `#[RateLimit]`, so a denied event doesn't use up a rate limit.

### Where the Attribute Goes

- **A handler method** of a page or a component.
- **A closure** in `render()`: `#[IsGranted('ROLE_ADMIN')] fn () => ...`.
- **A component class**: every handler of the component needs the role, including static closures and methods inherited from a parent class. As with controllers, Phem reads the attribute of the component's own class, not of its parents.
- **A page class**: it's a page rule, so it protects the page and its events. Its subject can name a `#[Path]` property (see [The Subject of a Page](#the-subject-of-a-page)). If you also render that page component as a tag inside another page, its handlers still check the class attribute.

When the class and the method both have the attribute, the user needs both:

```php
#[IsGranted('ROLE_USER')]
#[Page('/posts/{id:post}')]
final class PostPage
{
    #[IsGranted('ROLE_EDITOR')]
    public function delete(): RedirectTo
    {
        // Only users with ROLE_USER and ROLE_EDITOR.
    }
}
```

> [!WARNING]
> On a component that isn't a page, `#[IsGranted]` on the class protects its handlers, not its HTML. A user without the role still sees the component, and gets a 403 when they use it. To hide it, check the role where you render it (`{% if is_granted('ROLE_ADMIN') %}`), or put the attribute on the page.

### Pass a Subject to the Voter

The subject comes from the arguments of the call in the markup, the same way a controller's subject comes from its arguments:

```php
#[Component]
final class TodoList
{
    /** @var list<Todo> */
    public array $todos = [];

    #[IsGranted('TODO_DELETE', subject: 'todo')]
    public function delete(Todo $todo): void
    {
        // onClick={{ delete(todo) }}: the voter gets the button's todo.
    }
}
```

When the handler has no parameter with that name, the subject is the component property with that name (private ones too). Services, `#[MapForm]` and `#[MapDetail]` objects and `#[MapUploadedFile]` files are resolved after the access check, so a subject can't name one of them; that's an error.

| `subject` | What the voter gets |
|---|---|
| `'todo'` | The call's `$todo` argument, or else the component's `todo` property |
| `['todo', 'list' => 'owner']` | An array: `todo`, and `list` from the `owner` argument or property |
| `new Expression('args["todo"].list')` | The expression's value. It has `args` (the call's arguments), `request` and `this` (the component) |
| A closure | The return value of `fn (array $args, Request $request, object $component)` |

To test a protected handler as a given user, pass `user:` to `mount()` or `visit()` (see [Sign a User In](testing.md#sign-a-user-in)).

### The Subject of a Page

A page's `#[IsGranted]` runs before the page is created, for the page itself and for every one of its events. So its subject names a `#[Path]` property (or a [`#[Header]`](pages.md#read-request-headers) property), and the voter gets the value the page gets, after the route value is converted:

```php
#[IsGranted('PROJECT_VIEW', subject: 'project')]
#[Page('/p/{key:project}')]
final class BoardPage
{
    #[Path] public Project $project;
}
```

The URL `/p/acme` gives the voter the `Project` with the key `acme`, not the string. A user the voter accepts sees the board; anyone else gets a 403, or goes to the login page when they aren't logged in. The board's events get the same check, so a click on a project you can't see never reaches its handler. If no project has that key, the page is a 404 and the voter isn't called. An event of a page whose project was deleted gets no check either: the page reloads and shows its 404 (see [The Page Reloads After an Event](failed-events.md#the-page-reloads-after-an-event)).

On a function page, the subject names a parameter with a route value (`function BoardPage(Project $project)`). The other properties of a page don't have their values yet when the check runs, so a subject can't name a `#[State]` or `#[Prop]` property; that's an error. A name that isn't a `#[Path]` or `#[Header]` property falls back to the controller's arguments (`request`) and then to the request attributes, as for a controller. An `Expression` or a closure gets the `#[Path]` and `#[Header]` values and the `request` argument as `args`, with no component. With `statusCode`, a denied request gets the exception of that status, such as a `NotFoundHttpException` for a 404.

## A Disabled Element Has No Handler

Browsers don't send clicks to a disabled button, so a click on one can only come from a hand-crafted request. Phem doesn't register handlers on disabled form controls or inert elements, so such a request does nothing and the page stays as it is:

```php
<button onClick={{ publish }} disabled={{ not post.ready }}>Publish</button>
```

While `post.ready` is false, an event for this button doesn't run `publish`. Once it's true, the next render registers the handler again. This also stops double clicks: if the first click disables the button (`disabled={{ sent }}`), the second click arrives after the update and runs nothing.

The rule covers `disabled` on `<button>`, `<input>`, `<select>` and `<textarea>`, and `inert` on any element, including when they come from a spread (`{{ ...attrs }}`). It only blocks the events the browser never sends to those elements: `onClick`, `onKeyDown`, `onKeyUp`, `onFocus` and `onPaste`. Other handlers, such as `onPointerDown`, `onBlur`, `onVisible`, `onPoll` or an `onChange` that a controller triggers, keep working.

The server can't see everything that disables an element in the browser, so these aren't covered:

- elements hidden with CSS, or inside a closed dialog
- controls inside a `<fieldset disabled>` or an `inert` parent
- `aria-disabled="true"` (the browser still sends the click)
- `disabled` on a `<Dynamic>` element, since phemc doesn't know its tag (`inert` still works)

> [!WARNING]
> A control that the server renders disabled and a script enables later does nothing when clicked, because the server never registered its handler. Render it enabled, or enable it from an event so the server renders it again.

This rule doesn't replace a check in the handler. A user can resend an older state in which the button was enabled (see [Keep Security Decisions Out of the State](#keep-security-decisions-out-of-the-state)), so check the condition again with data from the database:

```php
#[IsGranted('ROLE_EDITOR')]
public function publish(): void
{
    // From the database, not from the state.
    if (!$this->posts->isReady($this->post->id)) {
        throw new BadRequestHttpException();
    }

    // ...
}
```

## Keep Security Decisions Out of the State

> [!WARNING]
> State is UI state, not trusted data. Phem signs it, so the browser can't forge a new one, but it can send back any older state the server signed. Keep limits and security decisions, such as attempt counts, votes and roles, in the database or the session.

Two options limit how long and where a state can be reused:

```yaml
# config/packages/phem.yaml
phem:
    state_max_age: 3600       # seconds a state stays valid; 0 turns the limit off
    state_bind_session: true  # a state only works in its user's session
```

These are the defaults. With them, a state that leaks, say in a log or a shared HAR file, works for an hour at most and only in its user's session. They don't stop users from replaying their own older states; only a check in the handler does that.

The same rule applies to a persistent layout (see [Keep a layout between visits](pages.md#keep-a-layout-between-visits)). The browser sends its signed state with each visit, and it can send an older one.

`state_bind_session` doesn't start a session, so visitors without one get unbound states. A state rendered with a session that the page only reads, and that holds no data, also works without a session: Symfony sends no cookie for it, or clears the cookie of a session that expired on the server. It keeps working in that session if something fills it before the response ends, such as the security token of a remember-me login. When the session id changes, for example at login or logout, the user's older states stop working and open pages reload on their next event. Set it to `false` if states must work across sessions. Pages with `#[Cache]` never bind their state, because a shared cache gives the same state to every visitor (see [Know the Limits](caching.md#know-the-limits)).

A page left open longer than `state_max_age` reloads on its next event. A page with real-time updates also reloads when its hub token expires, even with no event (see [Set Up the Mercure Hub in FrankenPHP](real-time.md#set-up-the-mercure-hub-in-frankenphp)). Raise `state_max_age` for pages users keep open.

## Sign In With a Login Form

Use Symfony's `form_login` for a password login. The login page is a Phem page with a plain form, and the firewall does the rest: it checks the password, runs `login_throttling`, dispatches `LoginFailureEvent`, keeps the last error for `AuthenticationUtils`, and redirects to the target path. Don't rebuild that in a handler.

```php
<?phem

namespace App\Ui\Auth;

use Phem\Attribute\Page;
use Phem\Node;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

use function App\Ui\Layout\Document;

#[Page('/login')]
final class LoginPage
{
    public ?string $error = null;
    public string $lastUsername = '';

    public function mount(AuthenticationUtils $auth): void
    {
        $this->error = $auth->getLastAuthenticationError()?->getMessageKey();
        $this->lastUsername = $auth->getLastUsername();
    }

    public function render(): Node
    {
        return (
            <Document title="Sign in">
                <form method="post" action={{ path('login_check') }}>
                    <input type="email" name="_username" value={{ lastUsername }} />
                    <input type="password" name="_password" />
                    <input type="hidden" name="_csrf_token" value={{ csrf_token('authenticate') }} />
                    {% if error %}
                        <p role="alert">{{ error|trans({}, 'security') }}</p>
                    {% endif %}
                    <button type="submit">Sign in</button>
                </form>
            </Document>
        );
    }
}
```

Then point the firewall at the page, and give it a route of its own to check the password:

```yaml
# config/packages/security.yaml
security:
    firewalls:
        main:
            lazy: true
            provider: app_user_provider
            form_login:
                login_path: App\Ui\Auth\LoginPage # the page class works as a route name
                check_path: login_check
                enable_csrf: true
            login_throttling: ~
            logout:
                path: app_logout
```

```yaml
# config/routes.yaml
login_check:
    path: /login_check
```

The `login_check` route needs no controller, because the firewall answers `/login_check` before one runs. The form has no `onSubmit` handler, so Turbo sends it like any form and follows the firewall's redirect. A wrong password redirects back to `/login`, where `mount()` reads the error and the last username.

The page's own events keep working, as long as `check_path` isn't the page. Every event is a `POST` to the page's URL, so a firewall that checks the password there takes each event as a login attempt, and the event fails with a 400. `check_path` accepts a route name or a path, and the page class is a route name too, so `/login`, the page's route name and `App\Ui\Auth\LoginPage` all have this problem. That's also the config `make:security:form-login` writes, with the same route for `login_path` and `check_path`.

Phem catches it when the routes load, and throws an error that names the firewall and the page:

```
The "check_path" "/login" of the form_login of the firewall "main" is the path of the page
"App\Ui\Auth\LoginPage". The firewall takes the events of the page, because each event is a JSON
POST to its path. Give "check_path" a route of its own, such as "login_check", or set
"form_only: true".
```

There are two fixes:

- Give `check_path` a route of its own, as above. This is the one to pick.
- Keep the page as `check_path` and add `form_only: true`. Then the firewall only takes form posts, and an event is JSON, so it goes through. The exception is an event that uploads files: it's sent as `multipart/form-data`, which is a form post too, so the firewall still takes it. Don't use this fix on a login page with an upload.

```yaml
form_login:
    login_path: App\Ui\Auth\LoginPage
    check_path: App\Ui\Auth\LoginPage
    form_only: true
```

`json_login` has the same check, and only the first fix: it takes every JSON `POST` to `check_path`, and every event is one.

For a sign-in that isn't a password form, such as right after a sign-up or from a magic link, call [`Security::login()`](https://symfony.com/doc/current/security.html#login-programmatically) in the handler.

To test the login, `submit()` sends the plain form to `check_path` the way the browser does, and returns the firewall's redirect:

```php
$this->visit('/login')
    ->submit('form', ['_username' => 'ada@example.com', '_password' => 'secret'])
    ->assertRedirect()
    ->followRedirect()
    ->assertSee('Hello Ada');
```

See [Fill Fields and Submit Forms](testing.md#fill-fields-and-submit-forms) for the details.

## Clear the History at Logout

After a user logs out, the Back button shouldn't bring their pages back. A browser keeps old pages in two places, and Phem clears both:

- **Turbo's cache.** Turbo keeps the last pages you visited in memory and shows them on Back without asking the server. When a Symfony firewall logs the user out, Phem tells every open tab to drop that cache. Back then requests the page again, and your access rules send the user to the login page.
- **The browser's HTTP cache.** Symfony marks a page that used the session as `private, max-age=0, must-revalidate`, but browsers ignore that on Back and show their stored copy. So Phem adds `no-store` to every page that used the session, and the browser keeps no copy at all.

A firewall logout needs no code:

```yaml
# config/packages/security.yaml
security:
    firewalls:
        main:
            logout:
                path: app_logout
```

When the user changes without a logout, such as after deleting their account or switching teams, call `$reply->clearHistory()` in the handler:

```php
public function deleteAccount(Reply $reply): RedirectTo
{
    $this->accounts->delete($this->user);
    $reply->clearHistory();

    return new RedirectTo(GoodbyePage::class);
}
```

Outside a handler, in a controller or a page's `mount()`, inject `Phem\BrowserHistory` and call `clear()`.

The response sets a short-lived `phem_clear_history` cookie. It survives the logout's redirect and a full page load, so the next page that loads the phem client sees it and clears the cache in every tab of the browser. A tab in the background clears its cache too, as soon as the browser tells it about the change or it becomes visible again. Each tab dispatches `phem:history-cleared` on `document` when it clears its cache. A handler that throws doesn't clear anything.

This also works with `clear_site_data` on the firewall's logout. When the logout response drops the cookies (`Clear-Site-Data: "cookies"` or `"*"`), Phem adds the token to the URL of a redirect to your own site, and the client removes it from the address bar right away. The answer of an event also carries the token in an `X-Phem-Clear-History` header.

> [!TIP]
> Turbo prefetches a link when the pointer rests on it, so a plain `GET` logout link can log the user out on hover. Add `phem:prefetch={{ false }}` to the link (see [Prefetch the linked page](pages.md#prefetch-the-linked-page)), or log out with a form.

A page with `#[Page(offline: true)]` doesn't get `no-store`, because the service worker must keep its copy. Neither does a response with Symfony's `Symfony-Session-NoAutoCacheControl` header: it keeps its own `Cache-Control`. Turn `no-store` off everywhere with `private_pages_no_store: false`. It has a cost: Chromium doesn't keep a `no-store` page in its back/forward cache, so a full page load back to it asks the server again. Turbo visits don't use that cache. A form with a CSRF token uses the session too, so a page with such a form gets `no-store` even for an anonymous visitor.

For an installed app, also clear the service worker's copies at logout (see [Keep Private Data Out of the Cache](pwa.md#keep-private-data-out-of-the-cache)).

## Rate Limit Events

Use Symfony's `#[RateLimit]` attribute to limit a page's events. It needs Symfony 8.1 or later; on older versions it does nothing. Install `symfony/rate-limiter` and configure your limiters:

```yaml
# config/packages/rate_limiter.yaml
framework:
    rate_limiter:
        phem_events:
            policy: sliding_window
            limit: 30
            interval: '1 minute'
        phem_search:
            policy: sliding_window
            limit: 10
            interval: '10 seconds'
```

Then put the attribute on the page, on a handler, or both:

```php
use Symfony\Component\HttpKernel\Attribute\RateLimit;

#[RateLimit('phem_events', methods: 'POST')]
#[Page('/search')]
final class SearchPage
{
    #[RateLimit('phem_search')]
    public function search(Event $e): void
    {
        // ...
    }
}
```

Events are `POST` requests, so `methods: 'POST'` counts events and not page views. On a method, the limit applies to that handler only. A closure in `render()` can't have its own limit; only the page's limit applies to it.

Over the limit, the server returns a `429`, and the browser dispatches `phem:rate-limited` with `retryAfter` in its detail.
