# Cache pages in an HTTP cache

A shared HTTP cache, such as the Souin cache of FrankenPHP or a CDN, can keep the response of a page and send it again with no PHP. Phem tells the cache which responses to keep, and removes them from the cache when their data changes. This guide shows you how to cache a page, purge it after a Doctrine flush, set up Souin, use another cache, and test it.

## Add `#[Cache]` to a page

Add `#[Cache]` to a page (a class or a function). `maxAge` is the number of seconds that the shared cache keeps the response:

```php
use App\Entity\{Comment, Post};
use Phem\Attribute\{Cache, Page, Path};
use Phem\{Node, Suspense};

use function App\Ui\Layout\Document;

#[Page('/posts/{slug:post}'), Cache(maxAge: 1800, on: [Post::class, Comment::class])]
final class PostPage
{
    #[Path] public Post $post;

    public function render(): Node
    {
        return (
            <Document>
                <h1>{{ post.title }}</h1>
                <article>{{ post.body }}</article>
                <Suspense>
                    <Suspense.fallback><p>Loading the comments…</p></Suspense.fallback>
                    <CommentList post={{ post }} />
                </Suspense>
            </Document>
        );
    }
}
```

The response of `GET /posts/hello-world` gets two headers:

```http
HTTP/1.1 200 OK
Cache-Control: public, s-maxage=1800
Surrogate-Key: phem:Xq3o0R4aYc1vB2nK8mTzLw, phem:4bJd8e2FAc9bD1e2f3A4bQ
```

The second header has the cache tags of the response. Its name is the `phem.cache.tags_header` option (see [Set up Souin in FrankenPHP](#set-up-souin-in-frankenphp)). The tags are the Mercure topics of the page (see [Push updates to other browsers](real-time.md)), with an HMAC of their names:

- the topic of all the URLs of the page;
- the topic of the URL of the response (`/posts/hello-world` is Post 42);
- the topic of each component of the render with `#[Broadcast]`.

Only a `200` response of a `GET` or `HEAD` request gets the headers. A redirect, an error page and the response of an event don’t.

The Phem `#[Cache]` is not the `#[Cache]` attribute of Symfony (`Symfony\Component\HttpKernel\Attribute\Cache`). Don’t put both on one page.

## Purge the cache when the data changes

`on:` names the Doctrine entities that the page shows. It has the format of `#[Broadcast(on:)]`: a class, a list of classes, or a class with a list of its fields. After each Doctrine flush that inserts, updates or deletes one of these entities, Phem finds the tags of the pages that show it, and purges them from the cache. It needs DoctrineBundle.

A handler adds a comment to Post 42:

```php
#[Transactional]
public function comment(): void
{
    $this->entityManager->persist(new Comment($this->post, $this->text));
}
```

`Comment` has a `ManyToOne` association to `Post`, so the comment selects the URL of Post 42. At the end of the request, the default purger sends one request to the Souin API:

```http
PURGE /souin-api/souin HTTP/1.1
Host: localhost
Surrogate-Key: phem:4bJd8e2FAc9bD1e2f3A4bQ
```

The next `GET /posts/hello-world` is a cache miss, and PHP renders the page again.

The tags follow the rules of [Refresh the pages that show an entity](real-time.md#refresh-the-pages-that-show-an-entity):

- **A `#[Path]` property with the entity** selects one URL. A change of Post 42 purges `/posts/hello-world` only.
- **A related entity** follows its to-one association, as the comment above.
- **With no such property**, the change purges all the URLs of the page.
- **A list of fields** purges after an update of these fields only. An insert and a delete always purge: `#[Cache(maxAge: 1800, on: [Post::class => ['title', 'body']])]`.
- **The `#[Broadcast(on:)]` of the page** purges it too, so you don’t write the same `on:` two times.
- **A component with `#[Broadcast(on:)]`** purges all the cached pages that render it. Its instance keys are not in the tags.

A `maxAge` that isn’t over 0 or a class of `on:` that doesn’t exist fails the container build with a `LogicException`. Phem checks the Doctrine mapping of `on:` at the first flush: a class that isn’t a Doctrine entity, a field that the entity doesn’t have, or the inverse side of an association throws a `LogicException`.

Phem collects the tags of all the flushes of a request, and purges them at the end of the request, before it publishes the refreshes of `#[Broadcast]`. A browser that refreshes gets the new page from the cache. A flush in a `kernel.terminate` listener purges too. A command and a Messenger handler purge at the end of the command or of the message, also when the message fails after a flush. A purge that fails doesn’t fail the request: the purger logs an error.

A page with no `on:`, no `#[Broadcast(on:)]` and no component with `#[Broadcast(on:)]` has no purge. The cache keeps it for `maxAge` seconds.

## Set up Souin in FrankenPHP

The default purger uses the API of [Souin](https://github.com/darkweak/souin), the cache module of Caddy. Build FrankenPHP with the cache module (`github.com/caddyserver/cache-handler`), and turn on the cache and its `souin` API in the Caddyfile:

```caddyfile
{
    cache {
        api {
            souin
        }
    }
}

example.com {
    cache
    php_server
}
```

Souin reads the tags of a response in the `Surrogate-Key` header, the default of `phem.cache.tags_header`. Set the URL of the API for the server:

```yaml
# config/packages/phem.yaml
phem:
    cache:
        souin:
            url: 'http://localhost/souin-api/souin'
```

With the Souin purger, a page with `#[Cache]` and any other header, or with `tags_separator: ' '`, fails the container build with a `LogicException`, because Souin would not find the tags. Souin reads the tags with a comma between them. The Souin purger needs `symfony/http-client`. Without it, a page with `#[Cache]` fails the container build: install the package, or set `phem.cache.purger` to `null`.

The purge runs before the response of the request that changed the data, so the next page that the browser loads is fresh. The Souin purger waits 2 seconds for the API at most.

Protect the API: anyone that can send a `PURGE` to it can empty your cache. Turn on the `security` option of the Souin API, or make the API reachable only from the server.

## Use another cache

To purge another cache, such as a CDN or a Varnish server, write a service that implements `Phem\Cache\CachePurger`:

```php
use Phem\Cache\CachePurger;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class CdnCachePurger implements CachePurger
{
    public function __construct(private readonly HttpClientInterface $cdn)
    {
    }

    public function purge(array $tags): void
    {
        try {
            $this->cdn->request('POST', '/purge', ['json' => ['tags' => $tags]])->getContent();
        } catch (\Throwable) {
            // A purge must not fail the request: log the error.
        }
    }
}
```

To make the container build check the options, also implement `Phem\Cache\CacheTagsFormat`. It gives the header and the separators that the cache reads:

```php
use Phem\Cache\{CachePurger, CacheTagsFormat};

final class CdnCachePurger implements CachePurger, CacheTagsFormat
{
    public static function tagsHeader(): string
    {
        return 'Cache-Tag';
    }

    public static function tagsSeparators(): array
    {
        return [', ', ','];
    }

    // ...
}
```

With another `tags_header` or `tags_separator`, a page with `#[Cache]` fails the container build with a `LogicException`. The Souin purger implements it too. A `purger` that isn’t a service also fails the build.

Then give its service id and the header of the CDN:

```yaml
# config/packages/phem.yaml
phem:
    cache:
        purger: App\Cache\CdnCachePurger
        tags_header: Cache-Tag   # Cloudflare. Fastly uses Surrogate-Key.
```

The header has the tags with a comma between them, as Souin and Cloudflare read them. Fastly and the `xkey` module of Varnish read the tags with a space between them: set `tags_separator: ' '` (not with the Souin purger).

Set `purger: null` to turn off the purge. The pages still get their `Cache-Control` and tags headers.

## Use `<Suspense>` on a cached page

The cache keeps the full page, so a `<Suspense>` on a page with `#[Cache]` renders its children in the page. The response doesn’t stream, and it has no fallback (see [Load slow content after the page](resilience.md#load-slow-content-after-the-page)). A slow child makes the cache miss slow, but the cache hits are fast.

When the children throw, the page shows the error slot, or the fallback that the browser loads with an event. This response gets no cache headers, so the cache doesn’t keep the error. The next request renders the page again.

A `<Suspense lazy>` keeps its fallback in the cached page. Each browser loads it with an event, so it can show data for each user, for example the cart.

## Know the limits

- **No session.** A page that reads the session (the user, a flash message, a CSRF token) gets `Cache-Control: private` from Symfony. In debug mode, a page with `#[Cache]` that reads the session throws a `LogicException`. In production, Phem logs an error and the response stays private. Don’t read the user on the page: read the data of the user in a `<Suspense lazy>`.
- **No stateless firewall.** A stateless firewall authenticates each request with no session, for example with an API token, so its response can show the data of one user, and Symfony doesn’t make it private. A cached page that a stateless firewall authenticated throws in debug mode. In production, Phem logs an error and the response gets no cache headers. Keep the cached pages out of the stateless firewalls. An `Authorization` header alone, such as the basic auth of a proxy in front of a staging server, doesn’t count.
- **No private updates.** A cached page that gets updates (`#[Broadcast]` on the page or on a component) needs public updates, with no `phem.mercure.subscriber_key`. With private updates, the response sets the cookie of the hub for one visitor: in debug mode, the page throws. In production, Phem logs an error and the response gets no cache headers.
- **No cookies.** A shared cache must not keep a cookie of one visitor. A cached page whose response sets a cookie (for example a remember-me cookie or a locale cookie) throws in debug mode. In production, Phem logs an error and the response gets no cache headers.
- **`maxAge` not over half of `state_max_age`.** The cached page has a signed state, as old as the copy. A visitor that gets the last copy has `state_max_age - maxAge` seconds to send an event before the server rejects the state and the page reloads. With the default `state_max_age` of 3600, give a `maxAge` of 1800 or less. In debug mode, a page with a longer `maxAge` throws. In production, Phem logs an error and the response gets no cache headers.
- **The state isn’t bound to the session.** The cache gives the same state to all the visitors, so `state_bind_session` doesn’t apply to a page with `#[Cache]` (see [Keep security decisions out of the state](security.md#keep-security-decisions-out-of-the-state)).
- **Only a flush purges.** A DQL `UPDATE` or `DELETE`, plain SQL, and a push with `Streams::toPage()` or `Streams::toComponent()` don’t purge.
- **Only a page.** `#[Cache]` on a component fails the container build with a `LogicException`. Put it on the pages that render the component.

## Test it

With `framework.test: true`, the purges go to a `Phem\Cache\MemoryCachePurger` (the public service `phem.test.cache_purger`), not to the cache:

```php
use Phem\Cache\MemoryCachePurger;

$this->visit('/posts/hello-world')->click('#comment');

$purger = static::getContainer()->get('phem.test.cache_purger');
self::assertInstanceOf(MemoryCachePurger::class, $purger);
self::assertNotSame([], $purger->tags());
```

`purges()` gives the tags of each purge, in their order, and `tags()` gives the tags of all the purges, once each.
