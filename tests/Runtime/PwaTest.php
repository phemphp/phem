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

use Phem\PhemBundle;
use Phem\Pwa\PwaHead;
use Phem\Pwa\ServiceWorkerScript;
use Phem\Pwa\WebAppManifest;
use Phem\Pwa\WebAppRoutesLoader;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\AssetMapper\MappedAsset;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Request;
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
        self::assertSame([null], $container->getDefinition('phem.twig.pwa_head')->getArguments());
        self::assertSame('', (string) new PwaHead(null)->render());
    }

    public function testTheServicesWhenEnabled(): void
    {
        $container = self::load(['pwa' => ['name' => 'Acme Notes', 'manifest_path' => '/app.webmanifest']]);

        self::assertSame(WebAppManifest::class, $container->getDefinition('phem.pwa.manifest')->getClass());
        self::assertSame(['routing.loader', null, 0], $container->getDefinition('phem.route_loader.pwa')->getDecoratedService());
        self::assertSame('/app.webmanifest', $container->getDefinition('phem.route_loader.pwa')->getArgument(1));
        self::assertEquals(new Reference('phem.pwa.manifest'), $container->getDefinition('phem.twig.pwa_head')->getArgument(0));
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
