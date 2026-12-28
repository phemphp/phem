<?php

/*
 * This file is part of the Phem package.
 *
 * (c) Yonel Ceruto <open@yceruto.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Phem\Http;

use Phem\Attribute\Header;
use Phem\BrowserEventDispatcher;
use Phem\Cache\PageCacheTags;
use Phem\HotReload\HotPage;
use Phem\Metadata\CacheMetadata;
use Phem\Metadata\PageMetadata;
use Phem\Path\PathResolver;
use Phem\Rendering\PageRedirect;
use Phem\Rendering\Renderer;
use Phem\Rendering\RootElement;
use Phem\Rendering\SuspenseLoad;
use Phem\Rendering\Tree;
use Phem\Root;
use Phem\Routing\PageName;
use Phem\Routing\PageUrlGenerator;
use Phem\State\PersistedState;
use Phem\State\StateAccessor;
use Phem\State\StateCache;
use Phem\State\StateCodec;
use Phem\State\StateSizeLimit;
use Phem\State\UrlQuery;
use Phem\Stream\Subscription;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Renders a page component (server-side) with its signed state. The page renders its document:
 * a component of the application with a `<Root>` (see Phem\Root).
 */
final class PageRenderer
{
    public function __construct(
        private readonly Renderer $renderer,
        private readonly StateCodec $codec,
        private readonly PageUrlGenerator $urls,
        private readonly CacheMetadata $caches = new CacheMetadata(),
        private readonly PageMetadata $pages = new PageMetadata(),
        private readonly PathResolver $paths = new PathResolver(),
        private readonly StateAccessor $state = new StateAccessor(),
        private readonly UrlQuery $url = new UrlQuery(),
        private readonly StateCache $cache = new StateCache(),
        private readonly ?Subscription $subscription = null,
        private readonly ?PageStream $stream = null,
        private readonly StateSizeLimit $limit = new StateSizeLimit(),
        private readonly ?PageCacheTags $cacheTags = null,
        private readonly BrowserEventDispatcher $dispatcher = new BrowserEventDispatcher(),
        private readonly ?FlashedEvents $flash = null,
        private readonly ?PersistedState $persisted = null,
        private readonly HeaderValues $headers = new HeaderValues(),
        private readonly ?HotPage $hot = null,
    ) {
    }

    /**
     * The response of the page: its HTML with the `<!DOCTYPE html>`, streamed when it has
     * `<Suspense>` boundaries to load (see PageStream). The request gets the hints of the `<link>`
     * tags of its `<Head>` tags (see PreloadLinks). A page with #[Cache] renders its
     * boundaries in the page, and the request gets its cache tags (see PageCacheTags). A 302 when
     * the `mount()` of the page, or the function page, returns a Phem\RedirectTo: its browser
     * events go to the next page in the flash bag (see FlashedEvents), unless the next page has
     * #[Cache]. The root element of a page has its browser events in `data-phem-flash`: the
     * events of the flash bag, and the events of its own render (a toast of its `mount()`). The
     * #[Header] props of the page come from the request, and the response varies on their
     * headers.
     *
     * @throws NotFoundHttpException when a #[Path] prop gets no value (for example no entity)
     */
    public function response(string $page, Request $request): Response
    {
        $values = array_intersect_key(RouteValues::fromRequest($request), $this->pages->pathProps($page));

        try {
            $props = $this->paths->resolve($page, $values);
        } catch (\UnexpectedValueException $e) {
            throw new NotFoundHttpException($e->getMessage(), $e);
        }

        $props += $this->headers->resolve($page, $request);

        $tree = new Tree($page, props: $props, values: $values, query: $request->query->all(), suspense: $this->suspenseLoad($page, $request), persisted: $this->persistedStates($page, $request));

        try {
            $html = $this->renderer->render($tree);
        } catch (PageRedirect $e) {
            $response = $this->urls->redirect($e->redirect);
            $this->headers->vary($page, $response);

            // A page with #[Cache] does not read the session: its events would show on a later page.
            if (null === $this->caches->cache(PageName::of($e->redirect->page))) {
                $this->flash?->keep($request, $this->dispatcher->dispatched());
            }

            return $response;
        }

        if (null === $tree->rootFiber) {
            throw new \LogicException(\sprintf('The page "%s" renders no <Root>: render it in a document component with `<Root>{{ children }}</Root>` (see "%s").', $page, Root::class));
        }

        $this->cacheTags?->tag($tree, $request);
        PreloadLinks::keep($request, $tree->head->links());

        $flash = RootElement::flash($this->browserEvents($page, $request));

        if (null === $this->stream || !$tree->hasDeferred()) {
            $response = new Response("<!DOCTYPE html>\n".str_replace($tree->rootToken(), $this->stateAttributes($tree, $request, $html).$flash, $html));
        } else {
            // The cookie of the hub goes with the headers, before the boundaries render.
            $this->subscription?->renew($page, $values, $request, $this->subscription->components($tree), $props);

            $response = $this->stream->response($tree, $request, "<!DOCTYPE html>\n".str_replace($tree->rootToken(), 'data-phem-streaming'.$flash, $html), fn (): string => $this->stateAttributes($tree, $request, $html));
        }

        $this->flash?->forget($request, $response);

        // A page with a persistent component renders the states of the header, also when the
        // request has none: a cache keeps a response for each one. A page with #[Cache] ignores them.
        if ($tree->persistent && null === $this->caches->cache($page)) {
            $response->setVary(PersistedState::HEADER, false);
        }

        $this->headers->vary($page, $response);

        return $response;
    }

    /**
     * The states of the persistent components that the browser sent with a visit, or with a Turbo
     * form and its redirect (see PersistedState). A modal route and a page with #[Cache] ignore
     * them: a shared cache keeps one response for all the visitors.
     *
     * @return array<string, array<string, mixed>>
     */
    private function persistedStates(string $page, Request $request): array
    {
        if (null === $this->persisted || $request->headers->has(Header::MODAL) || null !== $this->caches->cache($page)) {
            return [];
        }

        return $this->persisted->fromRequest($request);
    }

    /**
     * The browser events that the page shows when it loads: the events of the flash bag (a
     * redirect to this page, see FlashedEvents), then the events of its render. A page with
     * #[Cache] shows none: it does not read the session, and a shared cache would keep the
     * events of one visitor. The service worker does not keep a page with events (see
     * Phem\EventListener\PwaPageCacheListener).
     *
     * @return list<array{name: string, detail: mixed}>
     */
    private function browserEvents(string $page, Request $request): array
    {
        if (null !== $this->caches->cache($page)) {
            return [];
        }

        $events = [...$this->flash?->take($request) ?? [], ...$this->dispatcher->dispatched()];
        if ([] !== $events) {
            $request->attributes->set(FlashedEvents::ATTRIBUTE, true);
        }

        return $events;
    }

    /**
     * The state attributes of the root element, after the render of the tree. In debug mode, the
     * attribute of the hot reload goes with them (see HotPage).
     *
     * @param string $html the HTML of the page, with the token of the root element
     */
    private function stateAttributes(Tree $tree, Request $request, string $html): string
    {
        $subscribed = $this->subscription?->components($tree) ?? [];
        [$state, $signature] = $this->codec->encode($this->state->snapshot($tree, $subscribed)->toArray(), $tree->page, $request);
        $this->limit->check($state, $tree);
        $this->cache->save($signature, $state);

        $stream = $this->subscription?->attribute($tree->page, $tree->values, $request, $subscribed, $tree->props) ?? '';

        return RootElement::state($state, $signature, $this->url->of($tree), $this->cache->inlineSize()).('' !== $stream ? ' '.$stream : '').($this->hot?->attribute($html, $tree->rootToken()) ?? '');
    }

    private function suspenseLoad(string $page, Request $request): SuspenseLoad
    {
        // A shared cache keeps the shell of the page with the fallbacks, and each browser loads the
        // boundaries with its own event: the data of each user stays out of the cache.
        if (null !== $this->caches->cache($page)) {
            return SuspenseLoad::Event;
        }

        if (null === $this->stream) {
            return SuspenseLoad::Event;
        }

        // Turbo reads the full response of a visit, a frame or a prefetch before it shows it: the
        // page shows the fallbacks at once, and the browser loads the boundaries with an event.
        return $request->headers->has('X-Turbo-Request-Id') ? SuspenseLoad::Event : SuspenseLoad::Stream;
    }
}
