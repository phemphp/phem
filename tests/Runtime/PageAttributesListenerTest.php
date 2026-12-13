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
use Phem\EventListener\PageAttributesListener;
use Phem\Tests\Fixtures\PathPages\Paged;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Attribute\Route;

require_once \dirname(__DIR__).'/Fixtures/PathPages.php';

final class PageAttributesListenerTest extends TestCase
{
    public function testThePageGivesItsControllerAttributesButNotItsRoutes(): void
    {
        $event = self::event(Paged::class);

        (new PageAttributesListener())->onKernelController($event);

        $cache = $event->getAttributes(Cache::class);
        self::assertCount(1, $cache);
        self::assertSame(30, $cache[0]->maxage);
        self::assertSame([], $event->getAttributes(Page::class));
        self::assertSame([], $event->getAttributes(Route::class));
    }

    public function testAFunctionPageGivesItsControllerAttributes(): void
    {
        $event = self::event('Phem\\Tests\\Fixtures\\PathPages\\FunctionPage');

        (new PageAttributesListener())->onKernelController($event);

        $cache = $event->getAttributes(Cache::class);
        self::assertCount(1, $cache);
        self::assertSame(60, $cache[0]->maxage);
        self::assertSame([], $event->getAttributes(Page::class));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedCachePages(): iterable
    {
        yield 'public: true on a class' => ['Phem\\Tests\\Fixtures\\PathPages\\SharedPublic'];
        yield 'smaxage on a class' => ['Phem\\Tests\\Fixtures\\PathPages\\SharedMaxAge'];
        yield 'public: true on a function' => ['Phem\\Tests\\Fixtures\\PathPages\\SharedFunction'];

        // The $target argument of #[Cache] is new in Symfony 8.2.
        if (property_exists(Cache::class, 'target')) {
            yield 'a target (CDN-Cache-Control)' => ['Phem\\Tests\\Fixtures\\PathPages\\SharedTarget'];
        }

        yield 'next to the #[Cache] of Phem' => ['Phem\\Tests\\Fixtures\\PathPages\\MixedCache'];
    }

    /**
     * The #[Cache] of Symfony for a shared cache skips the checks of the #[Cache] of Phem
     * (CachedPageListener), and the state of the page stays bound to the session cookie: a shared
     * cache would serve the signed state of one visitor to the next one. Next to the #[Cache] of
     * Phem, its directives would be lost.
     */
    #[DataProvider('refusedCachePages')]
    public function testThePageRefusesTheCacheOfSymfonyInDebugMode(string $page): void
    {
        $event = self::event($page);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage($page);

        (new PageAttributesListener(debug: true))->onKernelController($event);
    }

    public function testEachRequestOfTheWorkerRefusesTheSharedCache(): void
    {
        $listener = new PageAttributesListener(debug: true);
        $refusals = 0;

        for ($i = 0; $i < 2; ++$i) {
            try {
                $listener->onKernelController(self::event('Phem\\Tests\\Fixtures\\PathPages\\SharedPublic'));
            } catch (\LogicException) {
                ++$refusals;
            }
        }

        self::assertSame(2, $refusals);
    }

    public function testInProductionThePageDropsTheSharedCacheAndLogsAnErrorOnEachRequest(): void
    {
        $logger = new BufferingLogger();
        $listener = new PageAttributesListener(logger: $logger);

        $first = self::event('Phem\\Tests\\Fixtures\\PathPages\\SharedPublic');
        $listener->onKernelController($first);
        $listener->onKernelController(self::event('Phem\\Tests\\Fixtures\\PathPages\\SharedPublic'));

        self::assertSame([], $first->getAttributes(Cache::class));

        $logs = $logger->cleanLogs();
        self::assertCount(2, $logs);
        self::assertSame('error', $logs[0][0]);
        self::assertStringContainsString('SharedPublic', $logs[0][1]);
    }

    public function testThePageKeepsThePrivateDirectivesOfTheCacheOfSymfony(): void
    {
        $event = self::event('Phem\\Tests\\Fixtures\\PathPages\\PrivateCache');

        (new PageAttributesListener(debug: true))->onKernelController($event);

        $cache = $event->getAttributes(Cache::class);
        self::assertCount(1, $cache);
        self::assertFalse($cache[0]->public);
        self::assertSame(['Accept'], $cache[0]->vary);
    }

    public function testNoStoreSupersedesThePublicDirective(): void
    {
        $event = self::event('Phem\\Tests\\Fixtures\\PathPages\\NoStoreCache');

        (new PageAttributesListener(debug: true))->onKernelController($event);

        self::assertCount(1, $event->getAttributes(Cache::class));
    }

    private static function event(string $page): ControllerEvent
    {
        $kernel = new class implements HttpKernelInterface {
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response();
            }
        };

        return new ControllerEvent($kernel, static fn (): Response => new Response(), new Request(attributes: ['_phem_page' => $page]), HttpKernelInterface::MAIN_REQUEST);
    }
}
