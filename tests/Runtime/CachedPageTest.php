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

namespace Phem\Tests\Runtime;

use Phem\Http\FlashedEvents;
use Phem\PhemBundle;
use Phem\Stream\Topics;
use Phem\Tests\Fixtures\RecordingLogger;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The pages with #[Cache] of tests/Fixtures/app/src/Ui/Cache (see Phem\EventListener\CachedPageListener).
 */
final class CachedPageTest extends TestCase
{
    use FixtureApp;

    public function testACachedPageIsPublicWithItsTags(): void
    {
        $response = $this->request('GET', '/cache/items/7');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('public, s-maxage=120', $response->headers->get('Cache-Control'));
        self::assertStringContainsString('data-phem-stream-value', (string) $response->getContent(), 'public updates: the shared cache keeps the subscription');
        self::assertSame([], $response->headers->getCookies());

        $topics = $this->service('phem.topics', Topics::class);
        // The page, its URL, and its component with #[Broadcast].
        self::assertSame(['phem:App\Ui\Cache\CachedItemPage', 'phem:App\Ui\Cache\CachedItemPage?id=7', 'phem:App\Ui\Cache\CacheBadge'], array_map($topics->name(...), explode(', ', (string) $response->headers->get('Surrogate-Key'))));
    }

    public function testAClassPageWithNoRouteValuesHasOneTag(): void
    {
        $response = $this->request('GET', '/cache/report');

        $topics = $this->service('phem.topics', Topics::class);
        self::assertSame(['phem:App\Ui\Cache\CachedReportPage'], array_map($topics->name(...), explode(', ', (string) $response->headers->get('Surrogate-Key'))));
        self::assertSame('public, s-maxage=60', $response->headers->get('Cache-Control'));
    }

    public function testTheCacheKeepsTheFallbackOfASuspense(): void
    {
        $response = $this->request('GET', '/cache/report');
        self::assertNotInstanceOf(StreamedResponse::class, $response);

        $html = (string) $response->getContent();
        // The browser loads the boundary with an event at once, not when it comes into view.
        self::assertMatchesRegularExpression('#<section id="notes">\s*<phem-suspense data-phem-load="[^"]+" data-phem-c="phem\w+"><p id="notes-fallback">#', $html);
        self::assertStringNotContainsString('cache-notes', $html);
        self::assertStringNotContainsString('data-phem-streaming', $html);
        self::assertStringNotContainsString('<template data-phem-for', $html);
        self::assertSame('public, s-maxage=60', $response->headers->get('Cache-Control'));
        // A lazy boundary waits until it comes into view.
        self::assertStringContainsString('later-fallback', $html);
        self::assertMatchesRegularExpression('/<phem-suspense data-phem-load="[^"]+" data-phem-lazy[ >]/', $html);
    }

    public function testATurboVisitOfACachedPageKeepsTheFallbackOfASuspense(): void
    {
        $html = (string) $this->request('GET', '/cache/report', server: ['HTTP_X_TURBO_REQUEST_ID' => 'abc'])->getContent();

        self::assertStringContainsString('notes-fallback', $html);
        self::assertStringNotContainsString('cache-notes', $html);
    }

    public function testTheLoadEventOfACachedPageRendersTheDataOfTheUser(): void
    {
        $this->kernel = new TestKernel('cache', true);
        $this->kernel->boot();

        $page = $this->request('GET', '/cache/cart');
        self::assertSame(200, $page->getStatusCode(), 'no exception in debug: the page did not read the session');
        self::assertSame('public, s-maxage=60', $page->headers->get('Cache-Control'));
        self::assertStringContainsString('cart-fallback', (string) $page->getContent());
        self::assertStringNotContainsString('Cart of', (string) $page->getContent());

        $response = $this->loadEvent('/cache/cart', (string) $page->getContent());

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertStringContainsString('Cart of guest', (string) $response->getContent());
        self::assertFalse($response->headers->has('Surrogate-Key'));
        self::assertStringNotContainsString('public', (string) $response->headers->get('Cache-Control'));
    }

    public function testASuspenseWhoseChildrenThrowFailsItsLoadEvent(): void
    {
        $page = $this->request('GET', '/cache/broken');

        // The page does not render the children: the cache keeps the fallback.
        self::assertSame(200, $page->getStatusCode());
        self::assertStringContainsString('broken-fallback', (string) $page->getContent());
        self::assertSame('public, s-maxage=60', $page->headers->get('Cache-Control'));

        $response = $this->loadEvent('/cache/broken', (string) $page->getContent());

        self::assertSame(500, $response->getStatusCode());
        self::assertFalse($response->headers->has('Surrogate-Key'));
    }

    public function testAPageWithNoCacheHasNoCacheHeaders(): void
    {
        $response = $this->request('GET', '/items/7');

        self::assertFalse($response->headers->has('Surrogate-Key'));
        self::assertStringNotContainsString('public', (string) $response->headers->get('Cache-Control'));
    }

    public function testARedirectAndANotFoundHaveNoCacheHeaders(): void
    {
        $redirect = $this->request('GET', '/cache/redirect');
        self::assertSame(302, $redirect->getStatusCode());
        self::assertFalse($redirect->headers->has('Surrogate-Key'));
        self::assertStringNotContainsString('public', (string) $redirect->headers->get('Cache-Control'));

        $missing = $this->request('GET', '/cache/scientists/99');
        self::assertSame(404, $missing->getStatusCode());
        self::assertFalse($missing->headers->has('Surrogate-Key'));
    }

    public function testAnEventOfACachedPageHasNoCacheHeaders(): void
    {
        [$state, $signature, $click] = $this->page('/cache/report');

        $response = $this->event('/cache/report', ['state' => $state, 'signature' => $signature, 'handler' => $click, 'event' => ['type' => 'click']]);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertStringContainsString('Clicks 1', (string) $response->getContent());
        self::assertFalse($response->headers->has('Surrogate-Key'));
        self::assertStringNotContainsString('public', (string) $response->headers->get('Cache-Control'));
    }

    public function testTheStateOfACachedPageIsValidInAnotherSession(): void
    {
        $this->kernel = new TestKernel('cache', true);
        $this->kernel->boot();

        [$state, $signature, $click] = $this->page('/cache/report', ['HTTP_COOKIE' => 'MOCKSESSID=visitor1']);
        $response = $this->event('/cache/report', ['state' => $state, 'signature' => $signature, 'handler' => $click, 'event' => ['type' => 'click']], ['HTTP_COOKIE' => 'MOCKSESSID=visitor2']);

        self::assertSame(200, $response->getStatusCode(), 'no reload: '.$response->getContent());
        self::assertStringContainsString('Clicks 1', (string) $response->getContent());
    }

    public function testTheTagsHeaderIsAnOption(): void
    {
        $this->kernel = new TestKernel('cache', true);
        $this->kernel->boot();

        $response = $this->request('GET', '/cache/report');

        self::assertFalse($response->headers->has('Surrogate-Key'));
        self::assertMatchesRegularExpression('/^phem:[A-Za-z0-9_-]{22}$/', (string) $response->headers->get('Cache-Tag'));
        self::assertSame('public, s-maxage=60', $response->headers->get('Cache-Control'));
    }

    public function testACachedPageThatReadsTheSessionThrowsInDebug(): void
    {
        $this->kernel = new TestKernel('cache', true);
        $this->kernel->boot();

        $response = $this->request('GET', '/cache/session');

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('The page "App\Ui\Cache\CachedSessionPage" has #[Cache], but it read the session, so Symfony made its response private.', (string) $response->getContent());
    }

    public function testARedirectToACachedPageDropsItsBrowserEvents(): void
    {
        $this->kernel = new TestKernel('cache', true);
        $this->kernel->boot();

        // The mount() of the guard shows a toast, but the cached page does not read the session:
        // the toast must not show on a later page.
        $guard = $this->kernel->handle(Request::create('/flash/guard?to=cached'));
        self::assertSame(302, $guard->getStatusCode());

        $cookies = [];
        foreach ($guard->headers->getCookies() as $cookie) {
            $cookies[$cookie->getName()] = (string) $cookie->getValue();
        }

        self::assertArrayNotHasKey(FlashedEvents::COOKIE, $cookies);

        $response = $this->kernel->handle(Request::create('/flash/cached', cookies: $cookies));

        self::assertSame(200, $response->getStatusCode(), 'no exception in debug: the page did not read the session');
        self::assertSame('public, s-maxage=60', $response->headers->get('Cache-Control'));
        self::assertStringNotContainsString('data-phem-flash', (string) $response->getContent());
        self::assertStringNotContainsString('data-phem-flash', (string) $this->kernel->handle(Request::create('/flash/shop', cookies: $cookies))->getContent(), 'a later page');
    }

    public function testACachedPageThatReadsTheSessionStaysPrivateInProduction(): void
    {
        $this->kernel = new TestKernel('cache_nodebug', false);
        $this->kernel->boot();
        $logger = $this->service('logger', RecordingLogger::class);

        $response = $this->request('GET', '/cache/session');

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        self::assertFalse($response->headers->has('Cache-Tag'));
        self::assertContains('error: The page "App\Ui\Cache\CachedSessionPage" has #[Cache], but it read the session, so Symfony made its response private. Remove the session read: show the data of the user in a <Suspense>.', $logger->logs);
    }

    public function testACachedPageWithPrivateUpdatesThrowsInDebug(): void
    {
        $this->kernel = new TestKernel('cache', true);
        $this->kernel->boot();

        $response = $this->request('GET', '/cache/live');

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('has #[Cache] and gets updates (#[Broadcast] on the page or on a component), but the updates are private (phem.mercure.subscriber_key)', (string) $response->getContent());
    }

    public function testACachedPageWithPublicUpdatesKeepsItsSubscription(): void
    {
        $response = $this->request('GET', '/cache/live');

        self::assertSame('public, s-maxage=60', $response->headers->get('Cache-Control'));
        self::assertStringContainsString('data-phem-stream-value', (string) $response->getContent());
        self::assertSame([], $response->headers->getCookies());
    }

    public function testAMaxAgeOverTheStateMaxAgeThrowsInDebug(): void
    {
        $response = $this->request('GET', '/cache/long');

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('has #[Cache(maxAge: 86400)], but a state is valid for 3600 seconds (phem.state_max_age)', (string) $response->getContent());
    }

    public function testTheOptionsOfTheCache(): void
    {
        $container = self::load([]);
        self::assertSame('phem.cache.souin_purger', $container->getParameter('phem.cache.purger'));
        self::assertSame('Surrogate-Key', $container->getParameter('phem.cache.tags_header'));
        self::assertSame('phem.cache.souin_purger', (string) $container->getAlias('phem.cache.purger'));
        self::assertSame('http://localhost:2019/souin-api/souin', $container->getDefinition('phem.cache.souin_purger')->getArgument('$url'));
        self::assertSame('Surrogate-Key', $container->getDefinition('phem.listener.cached_page')->getArgument('$header'));
        self::assertSame(', ', $container->getDefinition('phem.listener.cached_page')->getArgument('$separator'));
        self::assertSame(3600, $container->getDefinition('phem.listener.cached_page')->getArgument('$stateMaxAge'));

        $container = self::load(['cache' => ['purger' => 'app.cdn_purger', 'tags_header' => 'Cache-Tag', 'souin' => ['url' => 'http://cache:2019/souin-api/souin']]]);
        self::assertSame('app.cdn_purger', (string) $container->getAlias('phem.cache.purger'));
        self::assertSame('Cache-Tag', $container->getDefinition('phem.listener.cached_page')->getArgument('$header'));
        self::assertSame('http://cache:2019/souin-api/souin', $container->getDefinition('phem.cache.souin_purger')->getArgument('$url'));

        $container = self::load(['cache' => ['purger' => null]]);
        self::assertFalse($container->hasAlias('phem.cache.purger'));
    }

    public function testTheTagsHeaderIsNotEmpty(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The path "phem.cache.tags_header" cannot contain an empty value');

        self::load(['cache' => ['tags_header' => '']]);
    }

    /**
     * The state, the signature and the click handler of a page.
     *
     * @param array<string, string> $server
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function page(string $uri, array $server = []): array
    {
        $html = (string) $this->request('GET', $uri, server: $server)->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m), $html);
        self::assertSame(1, preg_match('/data-phem-on-click="([^"]+)"/', $html, $h), $html);

        return [html_entity_decode($m[1]), $m[2], $h[1]];
    }

    /**
     * Sends the load event of the boundaries of a page that are not lazy, as the browser does after
     * the page.
     */
    private function loadEvent(string $uri, string $html): Response
    {
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m), $html);
        self::assertGreaterThan(0, preg_match_all('/data-phem-load="([^"]+)"(?! data-phem-lazy)/', $html, $loads), $html);

        return $this->event($uri, [
            'state' => html_entity_decode($m[1], \ENT_QUOTES | \ENT_HTML5),
            'signature' => html_entity_decode($m[2], \ENT_QUOTES | \ENT_HTML5),
            'handler' => $loads[1],
            'event' => ['type' => 'load', 'value' => null, 'checked' => null, 'key' => null, 'form' => null],
            'bound' => new \stdClass(),
        ]);
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.debug', false);
        $container->setParameter('kernel.bundles', []);
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());

        $extension = new PhemBundle()->getContainerExtension();
        self::assertNotNull($extension);
        $extension->load([$config], $container);

        return $container;
    }
}
