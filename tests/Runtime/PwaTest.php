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

use Phem\Attribute\Page;
use Phem\EventListener\PwaPageCacheListener;
use Phem\Http\FlashedEvents;
use Phem\PhemBundle;
use Phem\Pwa\OfflineRoutesLoader;
use Phem\Pwa\PwaHead;
use Phem\Pwa\ServiceWorkerScript;
use Phem\Pwa\WebAppManifest;
use Phem\Pwa\WebAppRoutesLoader;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\AssetMapper\MappedAsset;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Attribute\Route as RouteAttribute;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;
use Twig\Environment;

final class PwaTest extends TestCase
{
    use FixtureApp;

    private const OPTIONS = [
        'name' => 'Acme Notes',
        'short_name' => null,
        'description' => null,
        'lang' => null,
        'start_url' => '/',
        'scope' => '/',
        'display' => 'standalone',
        'theme_color' => null,
        'background_color' => null,
        'icons' => [],
    ];

    private const WORKER = [
        'scope' => '/',
        'offline_page' => '/offline',
        'manifest_path' => '/manifest.webmanifest',
        'service_worker_path' => '/sw.js',
        'cache' => ['pages' => false, 'max_pages' => 50, 'assets' => true, 'assets_prefix' => '/assets/', 'precache' => ['/', '/offline']],
    ];

    public function testIsOffByDefault(): void
    {
        $container = self::load([]);

        self::assertFalse($container->hasDefinition('phem.pwa.manifest'));
        self::assertFalse($container->hasDefinition('phem.route_loader.pwa'));
        self::assertSame(['$manifest' => null], $container->getDefinition('phem.twig.pwa_head')->getArguments());
        self::assertSame('', (string) new PwaHead(null)->render());
    }

    public function testTheServicesWhenEnabled(): void
    {
        $container = self::load(['pwa' => ['name' => 'Acme Notes', 'manifest_path' => '/app.webmanifest']]);

        self::assertSame(WebAppManifest::class, $container->getDefinition('phem.pwa.manifest')->getClass());
        self::assertSame(['routing.loader', null, 0], $container->getDefinition('phem.route_loader.pwa')->getDecoratedService());
        self::assertSame('/app.webmanifest', $container->getDefinition('phem.route_loader.pwa')->getArgument(1));
        self::assertEquals(new Reference('phem.pwa.manifest'), $container->getDefinition('phem.twig.pwa_head')->getArgument('$manifest'));
        self::assertTrue($container->getDefinition('phem.controller.pwa_service_worker')->isPublic());
    }

    public function testTheNameIsRequired(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The phem.pwa.name option is required: the name of the application, as a string.');

        self::load(['pwa' => true]);
    }

    public function testTheNameIsAString(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The phem.pwa.name option is required: the name of the application, as a string.');

        self::load(['pwa' => ['name' => 2048]]);
    }

    public function testThePathsStartWithASlash(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The phem.pwa options must be paths that start with "/": "offline", "home" given.');

        self::load(['pwa' => ['name' => 'Acme', 'offline_page' => 'offline', 'cache' => ['precache' => ['/', 'home']]]]);
    }

    public function testAnUnknownDisplay(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The value "window" is not allowed for path "phem.pwa.display"');

        self::load(['pwa' => ['name' => 'Acme', 'display' => 'window']]);
    }

    public function testTheManifestHasNoNullMember(): void
    {
        $manifest = new WebAppManifest([...self::OPTIONS, 'theme_color' => '#4f46e5']);

        self::assertSame(['name' => 'Acme Notes', 'start_url' => '/', 'scope' => '/', 'display' => 'standalone', 'theme_color' => '#4f46e5'], $manifest->members());
    }

    public function testTheIconsGetTheirTypeAndTheirUrl(): void
    {
        $assets = $this->createStub(AssetMapperInterface::class);
        $assets->method('getAsset')->willReturnCallback(static fn (string $path): ?MappedAsset => 'images/icon-192.png' === $path ? new MappedAsset($path, publicPath: '/assets/images/icon-192-3f2a1c.png') : null);

        $manifest = new WebAppManifest([...self::OPTIONS, 'icons' => [
            ['src' => 'images/icon-192.png', 'sizes' => '192x192', 'type' => null, 'purpose' => null],
            ['src' => 'images/missing.webp', 'sizes' => '512x512', 'type' => null, 'purpose' => 'maskable'],
            ['src' => '/icon.svg?v=2', 'sizes' => 'any', 'type' => null, 'purpose' => null],
            ['src' => 'https://cdn.example/icon', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => null],
        ]], $assets);

        self::assertSame([
            ['src' => '/assets/images/icon-192-3f2a1c.png', 'sizes' => '192x192', 'type' => 'image/png'],
            ['src' => '/images/missing.webp', 'sizes' => '512x512', 'type' => 'image/webp', 'purpose' => 'maskable'],
            ['src' => '/icon.svg?v=2', 'sizes' => 'any', 'type' => 'image/svg+xml'],
            ['src' => 'https://cdn.example/icon', 'sizes' => '512x512', 'type' => 'image/png'],
        ], $manifest->icons());
    }

    public function testTheHeadTags(): void
    {
        $manifest = new WebAppManifest([...self::OPTIONS, 'theme_color' => '#4f46e5', 'icons' => [
            ['src' => '/icon.svg', 'sizes' => 'any', 'type' => null, 'purpose' => null],
            ['src' => '/maskable.png', 'sizes' => '512x512', 'type' => null, 'purpose' => 'maskable'],
            ['src' => '/icon-192.png', 'sizes' => '192x192', 'type' => null, 'purpose' => 'any maskable'],
        ]]);

        $html = (string) new PwaHead($manifest, '/app.webmanifest', '/app/sw.js', '/app/')->render('a"b');

        self::assertStringStartsWith(<<<'HTML'
            <link rel="manifest" href="/app.webmanifest" crossorigin="use-credentials">
            <meta name="theme-color" content="#4f46e5">
            <link rel="apple-touch-icon" href="/icon-192.png">
            <script nonce="a&quot;b">
            HTML, $html);
        self::assertStringContainsString('w.register("/app/sw.js",{scope:"/app/"})', $html);
        self::assertStringContainsString('window.phemInstallPrompt=e;f("phem:installable"', $html);
        self::assertStringContainsString('f("phem:pwa-updated")', $html);
        self::assertStringEndsWith('})()</script>', $html);
    }

    public function testTheServiceWorkerHasItsOptions(): void
    {
        $source = new ServiceWorkerScript(self::WORKER)->source();

        self::assertSame(1, preg_match('/^const PHEM_PWA = (\{.*\});\n/', $source, $line));
        self::assertSame([
            'version' => json_decode($line[1], true)['version'],
            'scope' => '/',
            'offlinePage' => '/offline',
            'precache' => ['/offline', '/'],
            'cachePages' => false,
            'maxPages' => 50,
            'cacheAssets' => true,
            'assetsPrefix' => '/assets/',
            'exclude' => ['/manifest.webmanifest', '/sw.js'],
        ], json_decode($line[1], true));
        self::assertStringContainsString('self.addEventListener("fetch"', $source);
    }

    public function testTheVersionChangesWithTheOptions(): void
    {
        $version = static fn (ServiceWorkerScript $script): string => 1 === preg_match('/"version":"([0-9a-f]{16})"/', $script->source(), $match) ? $match[1] : '';
        $fewer = self::WORKER;
        $fewer['cache']['max_pages'] = 10;

        self::assertSame($version(new ServiceWorkerScript(self::WORKER)), $version(new ServiceWorkerScript(self::WORKER)));
        self::assertNotSame($version(new ServiceWorkerScript(self::WORKER)), $version(new ServiceWorkerScript($fewer)));
    }

    public function testTheServiceWorkerGetsItsFileAgainWhenTheFileChanges(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'sw');
        file_put_contents($file, '"v1"');
        $script = new ServiceWorkerScript(self::WORKER, $file);

        try {
            self::assertStringEndsWith('"v1"', $script->source());

            file_put_contents($file, '"v2"');
            touch($file, time() + 10);

            self::assertStringEndsWith('"v2"', $script->source());
        } finally {
            unlink($file);
        }
    }

    public function testTheRoutesComeBeforeACatchAllPage(): void
    {
        $app = new RouteCollection();
        $app->add('page', new Route('/{slug}'));
        $loader = $this->createStub(LoaderInterface::class);
        $loader->method('load')->willReturn($app);

        $routes = new WebAppRoutesLoader($loader, '/manifest.webmanifest', '/sw.js')->load('kernel::loadRoutes');

        self::assertInstanceOf(RouteCollection::class, $routes);
        self::assertSame([WebAppRoutesLoader::MANIFEST_ROUTE, WebAppRoutesLoader::SERVICE_WORKER_ROUTE, 'page'], array_keys($routes->all()));
    }

    public function testTheApplicationServesTheManifest(): void
    {
        $this->pwaKernel();

        $response = $this->request('GET', '/manifest.webmanifest');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/manifest+json', $response->headers->get('Content-Type'));
        self::assertSame('{"name":"Fixture Shop","short_name":"Shop","start_url":"/","scope":"/","display":"standalone","theme_color":"#4f46e5","icons":[{"src":"/icons/icon-192.png","sizes":"192x192","type":"image/png"},{"src":"/icons/icon.svg","sizes":"any","type":"image/svg+xml"}]}', $response->getContent());
    }

    public function testTheApplicationServesTheServiceWorker(): void
    {
        $this->pwaKernel();

        $response = $this->request('GET', '/sw.js');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/javascript; charset=UTF-8', $response->headers->get('Content-Type'));
        self::assertSame('/', $response->headers->get('Service-Worker-Allowed'));
        self::assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('"offlinePage":"/offline","precache":["/offline","/"],"cachePages":true', (string) $response->getContent());

        $etag = (string) $response->getEtag();
        $kernel = $this->fixtureKernel();
        $again = $kernel->handle(Request::create('/sw.js', server: ['HTTP_IF_NONE_MATCH' => $etag]));
        self::assertSame(304, $again->getStatusCode(), 'the browser checks the worker at each navigation');
    }

    public function testTheRoutesAreOnlyInTheApplicationWithPwa(): void
    {
        self::assertNull($this->service('router', RouterInterface::class)->getRouteCollection()->get(WebAppRoutesLoader::MANIFEST_ROUTE));
        $this->tearDown();

        $this->pwaKernel();
        $routes = $this->service('router', RouterInterface::class)->getRouteCollection();

        self::assertSame('/manifest.webmanifest', $routes->get(WebAppRoutesLoader::MANIFEST_ROUTE)?->getPath());
        self::assertSame(['GET', 'HEAD'], $routes->get(WebAppRoutesLoader::SERVICE_WORKER_ROUTE)?->getMethods());
    }

    public function testPwaHeadInATemplate(): void
    {
        $this->pwaKernel();

        $twig = $this->service('twig', Environment::class);
        $html = $twig->createTemplate('{{ pwa_head() }}')->render();

        self::assertStringStartsWith("<link rel=\"manifest\" href=\"/manifest.webmanifest\" crossorigin=\"use-credentials\">\n<meta name=\"theme-color\" content=\"#4f46e5\">\n<link rel=\"apple-touch-icon\" href=\"/icons/icon-192.png\">\n<script>", $html);
    }

    public function testPwaHeadRendersNothingWithNoPwa(): void
    {
        $twig = $this->service('twig', Environment::class);

        self::assertSame('', $twig->createTemplate('{{ pwa_head() }}')->render());
    }

    public function testThePageCacheListenerIsOnlyWithCachePages(): void
    {
        self::assertFalse(self::load([])->hasDefinition('phem.listener.pwa_page_cache'));
        self::assertFalse(self::load(['pwa' => ['name' => 'Acme']])->hasDefinition('phem.listener.pwa_page_cache'));

        $definition = self::load(['pwa' => ['name' => 'Acme', 'cache' => ['pages' => true]]])->getDefinition('phem.listener.pwa_page_cache');

        self::assertSame(PwaPageCacheListener::class, $definition->getClass());
        self::assertSame([['event' => 'kernel.response', 'method' => 'onKernelResponse', 'priority' => -999]], $definition->getTag('kernel.event_listener'));
        self::assertSame(['routing.loader', null, 0], self::load(['pwa' => ['name' => 'Acme', 'cache' => ['pages' => true]]])->getDefinition('phem.route_loader.pwa_offline')->getDecoratedService());
        self::assertFalse(self::load(['pwa' => ['name' => 'Acme']])->hasDefinition('phem.route_loader.pwa_offline'));
    }

    public function testAPageWithNoSessionHasNoHeader(): void
    {
        $response = self::pageCache(new Request());

        self::assertFalse($response->headers->has(PwaPageCacheListener::HEADER));
    }

    public function testAPageThatDidNotUseTheSessionHasNoHeader(): void
    {
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));

        self::assertFalse(self::pageCache($request)->headers->has(PwaPageCacheListener::HEADER));
    }

    public function testAPageThatUsedTheSessionGetsTheHeader(): void
    {
        $request = new Request();
        $request->setSession($session = new Session(new MockArraySessionStorage()));
        $session->get('user');

        self::assertSame('no', self::pageCache($request)->headers->get(PwaPageCacheListener::HEADER));
    }

    public function testAnOfflinePageKeepsItsCopyWithTheSession(): void
    {
        $request = new Request(attributes: [Page::OFFLINE => true]);
        $request->setSession($session = new Session(new MockArraySessionStorage()));
        $session->get('user');

        self::assertFalse(self::pageCache($request)->headers->has(PwaPageCacheListener::HEADER));
    }

    public function testAPageThatIsNeverOfflineGetsTheHeader(): void
    {
        $request = new Request(attributes: [Page::OFFLINE => false]);

        self::assertSame('no', self::pageCache($request)->headers->get(PwaPageCacheListener::HEADER));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideOfflineStrings(): iterable
    {
        yield 'true' => ['true', true];
        yield '1' => ['1', true];
        yield 'false' => ['false', false];
        yield '0' => ['0', false];
    }

    #[DataProvider('provideOfflineStrings')]
    public function testTheOfflineDefaultOfARouteFileBecomesABoolean(string $value, bool $offline): void
    {
        // A route file in XML gives a string.
        $routes = self::offlineRoutes(new Route('/notes', [Page::OFFLINE => $value]));

        self::assertSame($offline, $routes->get('page')?->getDefault(Page::OFFLINE));
    }

    public function testTheOfflineDefaultMustBeABoolean(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The "_phem_offline" default of the route "page" must be a boolean (string given).');

        self::offlineRoutes(new Route('/notes', [Page::OFFLINE => 'sometimes']));
    }

    public function testARouteWithNoOfflineDefaultDoesNotChange(): void
    {
        $routes = self::offlineRoutes(new Route('/notes', ['_controller' => 'x']));

        self::assertSame(['_controller' => 'x'], $routes->get('page')?->getDefaults());
    }

    public function testASessionThatIsNotASessionOfSymfonyUsesIsStarted(): void
    {
        $started = self::createStub(SessionInterface::class);
        $started->method('isStarted')->willReturn(true);
        $request = new Request();
        $request->setSession($started);

        self::assertSame('no', self::pageCache($request)->headers->get(PwaPageCacheListener::HEADER));

        $idle = self::createStub(SessionInterface::class);
        $idle->method('isStarted')->willReturn(false);
        $request = new Request();
        $request->setSession($idle);

        self::assertFalse(self::pageCache($request)->headers->has(PwaPageCacheListener::HEADER));
    }

    public function testAPageWithNoPathCannotSetOffline(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('A page with no path cannot set "offline"');

        new Page(offline: true);
    }

    public function testASubRequestHasNoHeader(): void
    {
        $request = new Request(attributes: [Page::OFFLINE => false]);

        self::assertFalse(self::pageCache($request, HttpKernelInterface::SUB_REQUEST)->headers->has(PwaPageCacheListener::HEADER));
    }

    public function testPageOfflineSetsTheRouteDefault(): void
    {
        self::assertSame([Page::OFFLINE => true], new Page('/notes', offline: true)->defaults);
        self::assertSame([Page::OFFLINE => false], new Page('/inbox', offline: false)->defaults);
        self::assertArrayNotHasKey(Page::OFFLINE, new Page('/notes')->defaults);
        self::assertSame('name', new Page('/x', 'name')->name, 'the order of the arguments of #[Route] stays');
        self::assertSame(['_stateless' => true], new Page('/x', stateless: true)->defaults);
        self::assertSame(['_firewall' => 'admin'], new Page('/x', firewall: 'admin')->defaults, 'also with Symfony 7.4 and 8.1');
        self::assertNull(new Page()->path, 'a page with its routes in the route files');
    }

    public function testPageHasTheArgumentsOfRoute(): void
    {
        // A new argument of #[Route] in Symfony must also be an argument of #[Page].
        $names = static fn (string $class): array => array_map(
            static fn (\ReflectionParameter $parameter): string => $parameter->getName(),
            new \ReflectionMethod($class, '__construct')->getParameters(),
        );

        // Symfony 7.4 and 8.1 have no `firewall` argument: #[Page] has it after `stateless`.
        $route = $names(RouteAttribute::class);
        if (!\in_array('firewall', $route, true)) {
            array_splice($route, array_search('stateless', $route, true) + 1, 0, ['firewall']);
        }

        self::assertSame([...$route, 'offline'], $names(Page::class));
    }

    public function testTheApplicationMarksAPageThatUsedTheSession(): void
    {
        $this->pwaKernel();

        $private = $this->request('GET', '/pwa/private');
        $notes = $this->request('GET', '/pwa/notes');
        $home = $this->request('GET', '/');

        self::assertSame(200, $private->getStatusCode());
        self::assertStringContainsString('>Private</h1>', (string) $private->getContent());
        self::assertSame('no', $private->headers->get(PwaPageCacheListener::HEADER));
        self::assertSame(200, $notes->getStatusCode());
        self::assertFalse($notes->headers->has(PwaPageCacheListener::HEADER), 'the page has offline: true');
        self::assertSame(200, $home->getStatusCode());
        self::assertFalse($home->headers->has(PwaPageCacheListener::HEADER), 'the page did not use the session');

        $inbox = $this->request('GET', '/pwa/inbox');

        self::assertSame(200, $inbox->getStatusCode());
        self::assertSame('no', $inbox->headers->get(PwaPageCacheListener::HEADER), 'the page has offline: false');
    }

    public function testAPageThatShowsFlashedEventsIsNotKept(): void
    {
        $request = new Request(attributes: [Page::OFFLINE => true, FlashedEvents::ATTRIBUTE => true]);

        self::assertSame('no', self::pageCache($request)->headers->get(PwaPageCacheListener::HEADER));
    }

    public function testTheApplicationMarksAnOfflinePageThatShowsFlashedEvents(): void
    {
        $this->pwaKernel();

        $guard = $this->kernel?->handle(Request::create('/flash/guard?to=offline'));
        self::assertInstanceOf(Response::class, $guard);
        self::assertSame(302, $guard->getStatusCode());

        $cookies = [];
        foreach ($guard->headers->getCookies() as $cookie) {
            $cookies[$cookie->getName()] = (string) $cookie->getValue();
        }

        $offline = $this->kernel?->handle(Request::create('/flash/offline', cookies: $cookies));
        self::assertInstanceOf(Response::class, $offline);

        self::assertStringContainsString('data-phem-flash', (string) $offline->getContent());
        self::assertSame('no', $offline->headers->get(PwaPageCacheListener::HEADER), 'the page has offline: true, but it shows the events of the session');

        $again = $this->kernel?->handle(Request::create('/flash/offline', cookies: $cookies));
        self::assertInstanceOf(Response::class, $again);

        self::assertFalse($again->headers->has(PwaPageCacheListener::HEADER), 'the page shows no events');
    }

    private static function offlineRoutes(Route $route): RouteCollection
    {
        $app = new RouteCollection();
        $app->add('page', $route);
        $loader = self::createStub(LoaderInterface::class);
        $loader->method('load')->willReturn($app);

        $routes = new OfflineRoutesLoader($loader)->load('kernel::loadRoutes');
        self::assertInstanceOf(RouteCollection::class, $routes);

        return $routes;
    }

    private static function pageCache(Request $request, int $type = HttpKernelInterface::MAIN_REQUEST): Response
    {
        $response = new Response();
        $event = new ResponseEvent(self::createStub(HttpKernelInterface::class), $request, $type, $response);

        new PwaPageCacheListener()->onKernelResponse($event);

        return $response;
    }

    private function pwaKernel(): void
    {
        $this->kernel = new TestKernel('pwa', true);
        $this->kernel->boot();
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
