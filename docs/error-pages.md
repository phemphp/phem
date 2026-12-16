# Show Custom Error Pages

When a request fails with a 404 or a 500, Symfony renders an error page. Add `#[ErrorPage]` to a function, and Phem renders that page instead, with your components and your app's document.

Error pages are for requests that fail. When one part of a page fails, use an [`<ErrorBoundary>`](resilience.md#show-a-fallback-when-part-of-the-page-fails). When an event fails, see [Failed events](failed-events.md#an-event-fails-and-the-page-doesnt-change).

An HTTP exception that the page or any of its components throws in `mount()`, such as a `NotFoundHttpException`, fails the request with its status, so the error page of that status shows (see [Fail a page with an HTTP status](pages.md#fail-a-page-with-an-http-status)).

## Add One Page for Every Error

Add `#[ErrorPage]` to a function in a `.phem` file. Like a `#[Page]` function, it doesn't need `#[Component]`:

```php
<?phem

namespace App\Ui\Errors;

use App\Ui\HomePage;
use Phem\Attribute\ErrorPage;
use Phem\Node;

use function App\Ui\Layout\Document;

#[ErrorPage]
function ErrorPage(int $status): Node
{
    $title = 404 === $status ? 'Page not found' : 'Something went wrong';

    return (
        <Document title={{ title }}>
            <main>
                <h1>{{ title }}</h1>
                <a href={{ path(HomePage) }}>Back to the home page</a>
            </main>
        </Document>
    );
}
```

Run `phemc build`. Now a URL with no route gets this page, with a `404 Not Found` status. Any other error gets it too, with that error's status.

## Add a Page for a Specific Status

Pass a status or a list of statuses. A page without a status handles all the others:

```php
use Phem\Attribute\ErrorPage;
use Symfony\Component\HttpFoundation\Request;

#[ErrorPage(404)]
function NotFoundPage(): Node
{
    return (
        <Document title="Page not found">
            …
            <h1>Page not found</h1>
            …
        </Document>
    );
}

#[ErrorPage([401, 403])]
function DeniedPage(int $status): Node
{
    return (
        <Document title="Access denied">
            …
            <h1>You cannot see this page</h1>
            …
        </Document>
    );
}

// All the other statuses: 429, 500, 503…
#[ErrorPage]
function ErrorPage(int $status, Request $request): Node
{
    // The URL that failed, for a "Try again" link.
    $retry = $request->getRequestUri();

    return (
        <Document title="Error {{ status }}">
            …
            <a href={{ retry }}>Try again</a>
            …
        </Document>
    );
}
```

A status must be between 400 and 599. Symfony constants work too: `#[ErrorPage(Response::HTTP_NOT_FOUND)]`.

## Add Pages for a Section of the App

Give a section its own error pages with `path`. The attribute is repeatable, so one function can cover several sections:

```php
// The admin: all the statuses, with a link to the dashboard.
#[ErrorPage(path: '/admin')]
function AdminErrorPage(int $status): Node
{
    return (
        <AdminLayout>
            …
            <a href={{ path(DashboardPage) }}>Back to the dashboard</a>
            …
        </AdminLayout>
    );
}

// The same page for the shop and for the blog.
#[ErrorPage(path: '/shop')]
#[ErrorPage(path: '/blog')]
function SiteErrorPage(int $status): Node { … }
```

A path matches whole segments: `/admin` matches `/admin` and `/admin/users`, but not `/administration`.

### How Phem Picks the Page

The page with the longest matching path wins. Among those, a page for the exact status beats a page for every status. With the pages above:

| Request | Status | Page |
|---|---|---|
| `GET /missing` | 404 | `NotFoundPage` |
| `GET /cart` (a bug) | 500 | `ErrorPage` |
| `GET /admin/missing` | 404 | `AdminErrorPage` (its path is longer) |
| `GET /admin/orders/9` (a bug) | 500 | `AdminErrorPage` |
| `GET /administration` | 404 | `NotFoundPage` |

### Fix Invalid Error Page Attributes

Phem checks the attributes when the container builds (after `phemc build` in debug mode, and during `cache:warmup`). The build stops on a status outside 400–599, a path that doesn't start with `/`, an unknown argument, or two pages for the same status and path:

```text
"App\Ui\Errors\NotFoundPage" and "App\Ui\Errors\MissingPage" are both the error page of the
status 404 at "/". Remove one #[ErrorPage], or give it another status or path.
```

## Read the Error in the Page

An error page takes the same arguments as a function page (the `Request`, services, `#[Autowire]`, `#[CurrentUser]`, and so on), plus these, by parameter name:

| Parameter | Value |
|---|---|
| `int $status` | The HTTP status, after Symfony maps it (`framework.exceptions`, `#[WithHttpStatus]`) |
| `FlattenException $exception` | The error: `getStatusText()`, `getHeaders()` (`Retry-After`, `Allow`), `getClass()` |
| `\Throwable $exception` | The exception itself, when the parameter has an exception type (`HttpExceptionInterface`, `\Throwable`) |

This page reads the `Retry-After` header of a 429:

```php
use Symfony\Component\ErrorHandler\Exception\FlattenException;

#[ErrorPage(429)]
function SlowDownPage(FlattenException $exception): Node
{
    $seconds = $exception->getHeaders()['Retry-After'] ?? 60;

    return (
        <Document title="Too many requests">
            …
            <p>Try again in {{ seconds }} seconds.</p>
            …
        </Document>
    );
}
```

The response keeps the exception's headers, so a 429 still sends `Retry-After` and a 405 still sends `Allow`.

> [!WARNING]
> Don't show `$exception->getMessage()` to visitors. It can contain private data.

## What an Error Page Can Do

An error page renders at the URL that failed, so it can't do everything a page does:

- **It's static HTML.** It has no state and no handlers, because no event could work at that URL, and returning a `RedirectTo` throws a `LogicException`. Links, plain HTML forms and Stimulus controllers work. `<Suspense>` boundaries render inline, without a fallback.
- **It has no route.** Controller attributes like `#[IsGranted]` and `#[Cache]` don't apply.
- **There's no user on unrouted URLs.** The firewall didn't run for a URL with no route, so `app.user` is null, `is_granted()` returns false and `logout_path()` throws. A 404 or 403 thrown from a page still has the user.
- **Don't read the database.** A 500 can come from the database itself, so keep queries out of the error page and its document. A plain document like `<html><body><h1>Down</h1></body></html>` works too, and needs none of your document component's services.
- **Only the app has error pages.** A package doesn't know where its pages live in the app. To reuse a package's error page, render its component inside one of your app's error pages.

A Turbo visit to a failing URL shows the error page too.

phemc reports these errors:

| Code | Error |
|---|---|
| E053 | `#[Broadcast]` on an error page: an error page has no connection to the Mercure hub |
| E056 | An error page used as a tag (`<NotFoundPage />`): an error page isn't a component of other pages |
| E059 | `#[ErrorPage]` on a class: an error page has no state, so it must be a function |
| E060 | `#[ErrorPage]` in a package: only the app has error pages |
| W004 | `#[ErrorPage]` without `use Phem\Attribute\ErrorPage;` |

## Find Out Why Your Error Page Doesn't Show

Phem hands the error back to Symfony when:

- **No page matches** the status and path. Symfony then tries its [Twig template](https://symfony.com/doc/current/controller/error_pages.html) (`templates/bundles/TwigBundle/Exception/error404.html.twig`), then its own page.
- **The request is a Phem event.** The browser doesn't show the body of a failed event; it dispatches `phem:error` (see [Failed events](failed-events.md#an-event-fails-and-the-page-doesnt-change)).
- **`phem.show_exceptions` is on,** which it is in debug mode. See [the next section](#preview-an-error-page-in-debug-mode).
- **The error page itself throws.** In debug mode you see that exception. In production, Phem logs it and falls back to the Symfony page.

## Preview an Error Page in Debug Mode

In debug mode, you get Symfony's exception page with its trace instead of your error page. `phem.show_exceptions` controls this, and defaults to `%kernel.debug%`. End-to-end tests usually want the real error pages:

```yaml
# config/packages/phem.yaml
when@test:
    phem:
        # The e2e tests (Playwright, Behat) see the error pages of the application.
        show_exceptions: false
```

You can also read it from an environment variable: `show_exceptions: '%env(bool:SHOW_EXCEPTIONS)%'`.

To look at an error page while you develop, open Symfony's preview at `/_error/404` or `/_error/500`. It always shows your error page, even in debug mode. To preview a section's page, pass its path: `/_error/404?path=/admin`. The FrameworkBundle recipe adds the route:

```yaml
# config/routes/framework.yaml
when@dev:
    _errors:
        resource: '@FrameworkBundle/Resources/config/routing/errors.php'
        prefix: /_error
```

The preview has your session's user, while a real 404 on a URL with no route has none.

## Test an Error Page

`errorPage()` renders the error page for an error at a URL, the same way the preview does. See [Test an error page](testing.md#test-an-error-page).

## Serve Error Pages When PHP Is Down

When PHP doesn't answer, during a crash or a deploy, your web server or proxy shows its own error. `error:dump` writes your error pages to static files that it can serve instead. Run it with debug mode off, or the files contain the exception page:

```sh
APP_ENV=prod APP_DEBUG=0 php bin/console error:dump public/errors 502 503 504 --force
```

There's no real request, so each page renders for a GET of `/`. Set `framework.router.default_uri` (for example `https://shop.example`) so links use your host instead of `localhost`. Only pages without a `path` (or with `path: '/'`) are written.

Then point your web server at the files. They only show for errors the server produces itself; a 500 from your app still shows the app's own error page. With nginx:

```nginx
# nginx in front of PHP-FPM or of the application server
error_page 502 /errors/502.html;
error_page 503 /errors/503.html;
error_page 504 /errors/504.html;

location /errors/ {
    root /app/public;
    internal;
}
```

With Caddy as a proxy:

```caddyfile
# Caddy as a proxy in front of the application
example.com {
    reverse_proxy app:8080

    handle_errors {
        root * /srv/errors
        rewrite * /{err.status_code}.html
        file_server
    }
}
```

In a Docker image, run the command after `cache:warmup`. See [Add static error pages for the web server](deployment.md#add-static-error-pages-for-the-web-server).

## How It Works

Phem uses Symfony's normal error flow and only changes the last step: it decorates Symfony's HTML error renderer. When a request fails, the renderer finds the matching `#[ErrorPage]`, renders it without state, and keeps the error's status and headers. The preview at `/_error/{code}`, `error:dump` and `errorPage()` all go through the same renderer, so they show the same page as a real failed request.
