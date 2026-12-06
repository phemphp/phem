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

use Phem\EventListener\EarlyHintsListener;
use Phem\Http\EarlyHints;
use Phem\Http\PreloadLinks;
use Phem\Http\StatelessAuthentication;
use Phem\PhemBundle;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TraceableAdapter;
use Symfony\Component\Cache\Adapter\TraceableAdapterEvent;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\EventListener\ControllerAttributesListener;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\EventListener\IsGrantedAttributeListener;

/**
 * The hints of the `<link>` tags of the `<Head>` tags of a page: the `Link` header of its
 * response, and the `103 Early Hints` of the next request to its route
 * (app/src/Ui/Head/HeadPage.phem, see Phem\Http\PreloadLinks and Phem\EventListener\EarlyHintsListener).
 */
final class EarlyHintsTest extends TestCase
{
    use FixtureApp;

    /**
     * A render changes the hints only with trusted hosts (`framework.trusted_hosts`).
     */
    #[Before]
    public function trustTheHost(): void
    {
        Request::setTrustedHosts(['^localhost$']);
    }

    #[After]
    public function forgetTheTrustedHosts(): void
    {
        Request::setTrustedHosts([]);
    }

    private const FONT = '</fonts/inter.woff2>; rel="preload"; as="font"; type="font/woff2"; crossorigin';

    private const CDN = '<https://cdn.example.com>; rel="preconnect"';

    private const HEADER = self::FONT.', '.self::CDN;

    public function testThePageHasTheHintsOfItsComponentsInALinkHeader(): void
    {
        $response = $this->request('GET', '/head/preload');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(self::HEADER, $response->headers->get('Link'), 'the hints of the two heroes are once in the header, and the canonical link is not a hint');
        self::assertSame(self::HEADER, $this->service('phem.early_hints', EarlyHints::class)->find('app_ui_head_preloadheadpage'), 'a route with no route values: the next request sends them');
    }

    public function testAPageWithNoHintsHasNoLinkHeader(): void
    {
        $response = $this->request('GET', '/head');

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($response->headers->has('Link'));
    }

    public function testAnEventHasNoLinkHeader(): void
    {
        $html = (string) $this->request('GET', '/head/preload')->getContent();
        self::assertSame(1, preg_match('/data-phem-state-value="([^"]*)" data-phem-signature-value="([^"]*)"/', $html, $m));

        $response = $this->event('/head/preload', ['state' => html_entity_decode($m[1]), 'signature' => $m[2], 'handler' => 'unknown']);

        self::assertFalse($response->headers->has('Link'));
    }

    /**
     * @param list<array<string, string>> $links
     */
    #[DataProvider('provideLinks')]
    public function testTheHeaderOfTheLinks(array $links, ?string $expected): void
    {
        self::assertSame($expected, PreloadLinks::header(PreloadLinks::values($links)));
    }

    /**
     * @return iterable<string, array{list<array<string, string>>, string|null}>
     */
    public static function provideLinks(): iterable
    {
        yield 'no links' => [[], null];
        yield 'not a hint' => [[['rel' => 'canonical', 'href' => '/'], ['rel' => 'stylesheet', 'href' => '/app.css']], null];
        yield 'preload' => [[['rel' => 'preload', 'href' => '/app.css', 'as' => 'style']], '</app.css>; rel="preload"; as="style"'];
        yield 'modulepreload' => [[['rel' => 'modulepreload', 'href' => '/app.js']], '</app.js>; rel="modulepreload"'];
        yield 'the hint rels of a rel list, in lower case' => [[['rel' => 'Preload  stylesheet', 'href' => '/a.css', 'as' => 'style']], '</a.css>; rel="preload"; as="style"'];
        yield 'the attributes in their order, and not the others' => [[['href' => '/hero.avif', 'id' => 'x', 'fetchpriority' => 'high', 'as' => 'image', 'rel' => 'preload', 'media' => '(min-width: 40em)']], '</hero.avif>; rel="preload"; as="image"; media="(min-width: 40em)"; fetchpriority="high"'];
        yield 'an escaped quote' => [[['rel' => 'preload', 'href' => '/a.css', 'as' => 'style', 'media' => 'a"b\\']], '</a.css>; rel="preload"; as="style"; media="a\"b\\\\"'];
        yield 'no href' => [[['rel' => 'preload', 'as' => 'font']], null];
        yield 'a > in the href' => [[['rel' => 'preload', 'href' => '/a>; rel=x']], null];
        yield 'a new line in the href' => [[['rel' => 'preload', 'href' => "/a\r\nSet-Cookie: x=1"]], null];
        yield 'a new line in an attribute' => [[['rel' => 'preload', 'href' => '/a', 'as' => "font\r\nSet-Cookie: x=1"]], null];
        yield 'the same hint twice' => [[['rel' => 'preconnect', 'href' => 'https://cdn.example.com'], ['rel' => 'preconnect', 'href' => 'https://cdn.example.com']], '<https://cdn.example.com>; rel="preconnect"'];
    }

    public function testTheFirstRequestToARouteSendsNoHints(): void
    {
        [$listener, $sent] = self::listener(new EarlyHints(new ArrayAdapter()));

        $listener->onKernelControllerArguments(self::controllerEvent(self::pageRequest()));

        self::assertSame([], $sent->getArrayCopy());
    }

    public function testARouteWithNoRouteValuesSendsTheHintsOfItsLastRender(): void
    {
        $hints = new EarlyHints(new ArrayAdapter());
        [$listener, $sent] = self::listener($hints);

        $response = self::render($listener, self::pageRequest(), [self::FONT, self::CDN]);
        self::assertSame(self::HEADER, $response->headers->get('Link'));

        $listener->onKernelControllerArguments(self::controllerEvent(self::pageRequest()));
        $listener->onKernelControllerArguments(self::controllerEvent(self::pageRequest('app_other')));
        self::assertSame([self::HEADER], $sent->getArrayCopy(), 'only the route of the render');

        self::render($listener, self::pageRequest(), [self::FONT]);
        self::assertSame(self::FONT, $hints->find('app_home'), 'the last render');

        self::render($listener, self::pageRequest(), []);
        self::assertNull($hints->find('app_home'));
    }

    /**
     * The defaults that start with `_`, such as the page, are the same for all the URLs.
     */
    public function testTheDefaultsOfTheRouteAreNotRouteValues(): void
    {
        $hints = new EarlyHints(new ArrayAdapter());
        [$listener] = self::listener($hints);

        self::render($listener, self::pageRequest(values: ['_phem_page' => 'App\Ui\HomePage', '_canonical_route' => 'app_home']), [self::FONT]);

        self::assertSame(self::FONT, $hints->find('app_home'));
    }

    public function testARouteWithRouteValuesSendsTheHintsThatItsUrlsShare(): void
    {
        $hints = new EarlyHints(new ArrayAdapter());
        [$listener, $sent] = self::listener($hints);
        $abc = '</share/abc/preview.jpg>; rel="preload"; as="image"';

        self::render($listener, self::share('abc'), [self::FONT, $abc]);
        self::render($listener, self::share('abc'), [self::FONT, $abc]);
        $listener->onKernelControllerArguments(self::controllerEvent(self::share('xyz')));
        self::assertSame([], $sent->getArrayCopy(), 'one URL: its hints wait for another URL');

        self::render($listener, self::share('xyz'), [self::FONT, self::CDN, '</share/xyz/preview.jpg>; rel="preload"; as="image"']);
        $listener->onKernelControllerArguments(self::controllerEvent(self::share('abc')));
        self::assertSame([self::FONT], $sent->getArrayCopy(), 'the hints of the two URLs');

        self::render($listener, self::share('evil'), [self::FONT, self::CDN, '<https://tracker.example>; rel="preconnect"']);
        self::assertSame(self::FONT, $hints->find('app_share'), 'a render adds no hint');

        self::render($listener, self::share('new'), []);
        self::assertNull($hints->find('app_share'), 'each render keeps only the hints that it has');
    }

    public function testTheHintsOfOneUrlDoNotWaitForTheSameUrl(): void
    {
        $hints = new EarlyHints(new ArrayAdapter());
        [$listener] = self::listener($hints);

        self::render($listener, self::share('abc'), [self::FONT, self::CDN]);
        self::render($listener, self::share('abc'), [self::FONT]);
        self::assertNull($hints->find('app_share'));

        self::render($listener, self::share('xyz'), [self::FONT, self::CDN]);
        self::assertSame(self::FONT, $hints->find('app_share'), 'the same URL keeps only the hints that it has too');
    }

    public function testTheLocaleMakesAnotherUrl(): void
    {
        $hints = new EarlyHints(new ArrayAdapter());
        [$listener] = self::listener($hints);

        self::render($listener, self::pageRequest(values: ['_locale' => 'en']), [self::FONT, '</fonts/en.woff2>; rel="preload"; as="font"']);
        self::assertNull($hints->find('app_home'));

        self::render($listener, self::pageRequest(values: ['_locale' => 'ja']), [self::FONT, '</fonts/ja.woff2>; rel="preload"; as="font"']);
        self::assertSame(self::FONT, $hints->find('app_home'));
    }

    public function testARenderWithTheSameHintsDoesNotSaveThemAgain(): void
    {
        $pool = new TraceableAdapter(new ArrayAdapter());
        [$listener] = self::listener(new EarlyHints($pool));
        self::render($listener, self::pageRequest(), [self::FONT]);
        $pool->clearCalls();

        self::render($listener, self::pageRequest(), [self::FONT]);

        self::assertSame(['getItem', 'getItem'], array_map(static fn (TraceableAdapterEvent $call): string => $call->name, $pool->getCalls()), 'the 103 and the render read the hints, and do not save them');
    }

    public function testTheLinkHeaderOfTheApplicationStays(): void
    {
        [$listener] = self::listener(new EarlyHints(new ArrayAdapter()));

        $response = self::render($listener, self::pageRequest(), [self::FONT, self::CDN], new Response(headers: ['Link' => '</app.css>; rel="preload"; as="style"']));

        self::assertSame(['</app.css>; rel="preload"; as="style"', self::HEADER], $response->headers->all('link'));
    }

    /**
     * @param \Closure(Request): void $change
     */
    #[DataProvider('provideOtherRequests')]
    public function testAnotherRequestGetsNoHints(\Closure $change, int $type = HttpKernelInterface::MAIN_REQUEST): void
    {
        $hints = self::homeHints();
        [$listener, $sent] = self::listener($hints);

        $request = self::pageRequest();
        $change($request);
        $response = self::render($listener, $request, ['</other.css>; rel="preload"; as="style"'], type: $type);

        self::assertSame([], $sent->getArrayCopy());
        self::assertFalse($response->headers->has('Link'));
        self::assertSame(self::HEADER, $hints->find('app_home'));
    }

    /**
     * @return iterable<string, array{0: \Closure(Request): void, 1?: int}>
     */
    public static function provideOtherRequests(): iterable
    {
        yield 'an event' => [static fn (Request $r) => $r->attributes->set('_controller', 'phem.controller.event')];
        yield 'a POST' => [static fn (Request $r) => $r->setMethod('POST')];
        yield 'a controller of the application' => [static fn (Request $r) => $r->attributes->set('_controller', 'App\Controller\HomeController')];
        yield 'no route' => [static fn (Request $r) => $r->attributes->remove('_route')];
        yield 'a sub-request' => [static fn (Request $r) => null, HttpKernelInterface::SUB_REQUEST];
    }

    public function testARenderThatReadTheSessionDoesNotChangeTheHints(): void
    {
        $hints = self::homeHints();
        [$listener] = self::listener($hints);

        $request = self::pageRequest();
        $request->setSession(new Session(new MockArraySessionStorage()));
        $request->getSession()->get('user');
        $response = self::render($listener, $request, ['</avatars/ada.jpg>; rel="preload"; as="image"']);

        self::assertSame('</avatars/ada.jpg>; rel="preload"; as="image"', $response->headers->get('Link'), 'the user gets the hints of their own render');
        self::assertSame(self::HEADER, $hints->find('app_home'), 'the other visitors do not get them');
    }

    public function testARenderOfAStatelessFirewallDoesNotChangeTheHints(): void
    {
        $hints = new EarlyHints(new ArrayAdapter());
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser('ada', null), 'api'));
        [$listener] = self::listener($hints, new StatelessAuthentication($tokens));

        $request = self::pageRequest();
        $request->attributes->set('_stateless', true);
        self::render($listener, $request, [self::FONT]);

        self::assertNull($hints->find('app_home'));
    }

    public function testARenderWithNoTrustedHostsDoesNotChangeTheHints(): void
    {
        Request::setTrustedHosts([]);
        $hints = self::homeHints();
        [$listener] = self::listener($hints);

        $request = self::pageRequest();
        $request->headers->set('Host', 'evil.example');
        $response = self::render($listener, $request, ['<https://evil.example/fonts/inter.woff2>; rel="preload"; as="font"']);

        self::assertSame('<https://evil.example/fonts/inter.woff2>; rel="preload"; as="font"', $response->headers->get('Link'), 'the response has the hints of its own render');
        self::assertSame(self::HEADER, $hints->find('app_home'), 'any Host header: the other visitors do not get them');
    }

    public function testARenderWithAQueryStringDoesNotChangeTheHints(): void
    {
        $hints = self::homeHints();
        [$listener, $sent] = self::listener($hints);

        $response = self::render($listener, self::pageRequest(uri: '/?q=https://tracker.example'), ['<https://tracker.example>; rel="preconnect"']);

        self::assertSame([self::HEADER], $sent->getArrayCopy(), 'the request gets the hints of the route');
        self::assertSame('<https://tracker.example>; rel="preconnect"', $response->headers->get('Link'), 'and the hints of its own render');
        self::assertSame(self::HEADER, $hints->find('app_home'), 'the other visitors do not get them');
    }

    /**
     * Symfony 8.1 runs #[IsGranted] in its ControllerAttributesListener, at priority -10000.
     */
    public function testA403SendsNoHints(): void
    {
        if (!class_exists(ControllerAttributesListener::class)) {
            self::markTestSkipped('Symfony 8.1 runs the controller attributes in ControllerAttributesListener.');
        }

        [$listener, $sent] = self::listener(self::homeHints());
        $tag = self::load([])->getDefinition('phem.listener.early_hints')->getTag('kernel.event_listener')[0];
        $denied = self::createStub(AuthorizationCheckerInterface::class);
        $denied->method('isGranted')->willReturn(false);

        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new ControllerAttributesListener([KernelEvents::CONTROLLER_ARGUMENTS => [IsGranted::class => true]]));
        $dispatcher->addSubscriber(new IsGrantedAttributeListener($denied));
        $dispatcher->addListener($tag['event'], $listener->onKernelControllerArguments(...), $tag['priority']);

        $controller = #[IsGranted('ROLE_ADMIN')] static fn (): Response => new Response();
        $event = new ControllerArgumentsEvent(self::createStub(HttpKernelInterface::class), $controller, [], self::pageRequest(), HttpKernelInterface::MAIN_REQUEST);

        try {
            $dispatcher->dispatch($event, KernelEvents::CONTROLLER_ARGUMENTS);
            self::fail('#[IsGranted] denies the request.');
        } catch (AccessDeniedException) {
        }

        self::assertSame([], $sent->getArrayCopy());
    }

    public function testHttp1GetsNoEarlyHints(): void
    {
        [$listener, $sent] = self::listener(self::homeHints());

        $response = self::render($listener, self::pageRequest(protocol: 'HTTP/1.1'), [self::FONT, self::CDN]);

        self::assertSame([], $sent->getArrayCopy());
        self::assertSame(self::HEADER, $response->headers->get('Link'), 'the response still has the Link header');

        $listener->onKernelControllerArguments(self::controllerEvent(self::pageRequest(protocol: 'HTTP/3.0')));
        self::assertSame([self::HEADER], $sent->getArrayCopy(), 'HTTP/3 gets them');
    }

    public function testARedirectKeepsTheHintsOfTheRoute(): void
    {
        $hints = self::homeHints();
        [$listener] = self::listener($hints);

        $response = self::render($listener, self::pageRequest(), [], new Response('', 302));

        self::assertFalse($response->headers->has('Link'));
        self::assertSame(self::HEADER, $hints->find('app_home'));
    }

    public function testTheServices(): void
    {
        $container = self::load([]);

        self::assertSame(EarlyHints::class, $container->getDefinition('phem.early_hints')->getClass());
        self::assertSame(EarlyHintsListener::class, $container->getDefinition('phem.listener.early_hints')->getClass());
        self::assertSame([
            ['event' => 'kernel.controller_arguments', 'method' => 'onKernelControllerArguments', 'priority' => -10100],
            ['event' => 'kernel.response', 'method' => 'onKernelResponse'],
        ], $container->getDefinition('phem.listener.early_hints')->getTag('kernel.event_listener'));
    }

    public function testTheBundlePrependsThePool(): void
    {
        $builder = new ContainerBuilder();
        $extension = new PhemBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($builder);

        $pools = array_merge(...array_map(static fn (array $c): array => $c['cache']['pools'] ?? [], $builder->getExtensionConfig('framework')));
        self::assertSame(['adapter' => 'cache.app', 'default_lifetime' => 86400], $pools[EarlyHints::POOL] ?? null);
        self::assertSame(EarlyHints::POOL, (string) self::load([])->getDefinition('phem.early_hints')->getArgument(0));
    }

    public function testEarlyHintsFalseRemovesTheListener(): void
    {
        $container = self::load(['early_hints' => false]);

        self::assertFalse($container->hasDefinition('phem.listener.early_hints'));
        self::assertFalse($container->hasDefinition('phem.early_hints'));
    }

    /**
     * @return array{EarlyHintsListener, \ArrayObject<int, string>}
     */
    private static function listener(EarlyHints $hints, StatelessAuthentication $stateless = new StatelessAuthentication()): array
    {
        /** @var \ArrayObject<int, string> $sent */
        $sent = new \ArrayObject();

        return [new EarlyHintsListener($hints, $stateless, static function (string $header) use ($sent): void {
            $sent->append($header);
        }), $sent];
    }

    /**
     * The hints of the `app_home` route, a route with no route values: FONT and CDN.
     */
    private static function homeHints(): EarlyHints
    {
        $hints = new EarlyHints(new ArrayAdapter());
        $hints->add('app_home', null, [self::FONT, self::CDN]);

        return $hints;
    }

    /**
     * Runs the listener on a request whose page renders the hints.
     *
     * @param list<string> $hints the hints of the render (see PreloadLinks::values())
     */
    private static function render(EarlyHintsListener $listener, Request $request, array $hints, Response $response = new Response(), int $type = HttpKernelInterface::MAIN_REQUEST): Response
    {
        $listener->onKernelControllerArguments(self::controllerEvent($request, $type));
        $request->attributes->set(PreloadLinks::ATTRIBUTE, $hints);
        $listener->onKernelResponse(self::responseEvent($request, $response, $type));

        return $response;
    }

    private static function share(string $secret): Request
    {
        return self::pageRequest('app_share', ['_phem_page' => 'App\Ui\SharePage', 'secret' => $secret], '/share/'.$secret);
    }

    /**
     * @param array<string, string> $values the route values
     */
    private static function pageRequest(string $route = 'app_home', array $values = [], string $uri = '/', string $protocol = 'HTTP/2.0'): Request
    {
        $request = Request::create($uri, server: ['SERVER_PROTOCOL' => $protocol]);
        $request->attributes->add(['_route' => $route, '_route_params' => $values, '_controller' => 'phem.controller.page', '_phem_page' => 'App\Ui\HomePage']);

        return $request;
    }

    private static function controllerEvent(Request $request, int $type = HttpKernelInterface::MAIN_REQUEST): ControllerArgumentsEvent
    {
        return new ControllerArgumentsEvent(self::createStub(HttpKernelInterface::class), static fn (): Response => new Response(), [], $request, $type);
    }

    private static function responseEvent(Request $request, Response $response, int $type = HttpKernelInterface::MAIN_REQUEST): ResponseEvent
    {
        return new ResponseEvent(self::createStub(HttpKernelInterface::class), $request, $type, $response);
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
