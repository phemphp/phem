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

use Phem\Cache\CachePurge;
use Phem\Cache\MemoryCachePurger;
use Phem\EventListener\CachePurgeFlushListener;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;

final class CachePurgeFlushListenerTest extends TestCase
{
    public function testTheMainResponsePurges(): void
    {
        [$listener, $purger] = self::listener(['phem:a']);

        $listener->onKernelResponse(self::event(HttpKernelInterface::MAIN_REQUEST));

        self::assertSame([['phem:a']], $purger->purges());
    }

    public function testASubRequestDoesNotPurge(): void
    {
        [$listener, $purger] = self::listener(['phem:a']);

        $listener->onKernelResponse(self::event(HttpKernelInterface::SUB_REQUEST));

        self::assertSame([], $purger->purges());
    }

    public function testTheEndOfAProcessPurges(): void
    {
        [$listener, $purger] = self::listener(['phem:a', 'phem:b']);

        $listener->onProcessEnd();
        $listener->onProcessEnd();

        self::assertSame([['phem:a', 'phem:b']], $purger->purges(), 'once');
    }

    public function testThePurgeRunsBeforeTheStreamsPublish(): void
    {
        $container = self::config();

        // The streams publish at the end of the response, and again at the end of a process.
        self::assertSame([-50], self::priorities($container, 'phem.listener.stream', 'kernel.response'));
        self::assertSame([0], self::priorities($container, 'phem.listener.stream', 'kernel.terminate'));
        self::assertSame([-40], self::priorities($container, 'phem.listener.cache_purge_flush', 'kernel.response'));
    }

    public function testTheEndOfEachProcessPurgesBeforeAndAfterTheOtherListeners(): void
    {
        $container = self::config();

        // Again after the other listeners of the end: their flushes purge too. A message that
        // failed after a flush purges too: the changes of the flush are in the database.
        foreach (['kernel.terminate', 'console.terminate', WorkerMessageHandledEvent::class, WorkerMessageFailedEvent::class] as $event) {
            self::assertSame([8, -1024], self::priorities($container, 'phem.listener.cache_purge_flush', $event), $event);
        }
    }

    /**
     * @param list<string> $tags
     *
     * @return array{0: CachePurgeFlushListener, 1: MemoryCachePurger}
     */
    private static function listener(array $tags): array
    {
        $purger = new MemoryCachePurger();
        $purge = new CachePurge($purger);
        $purge->add($tags);

        return [new CachePurgeFlushListener($purge), $purger];
    }

    private static function config(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $loader = new PhpFileLoader($container, new FileLocator(\dirname(__DIR__, 2).'/config'));
        $loader->load('services.php');
        $loader->load('doctrine.php');

        return $container;
    }

    /**
     * The priorities of the kernel.event_listener tags of a service for an event, in their order.
     *
     * @return list<int>
     */
    private static function priorities(ContainerBuilder $container, string $id, string $event): array
    {
        $priorities = [];
        foreach ($container->getDefinition($id)->getTag('kernel.event_listener') as $tag) {
            if ($event === $tag['event']) {
                $priorities[] = $tag['priority'] ?? 0;
            }
        }

        return $priorities;
    }

    private static function event(int $type): ResponseEvent
    {
        return new ResponseEvent(new class implements HttpKernelInterface {
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response();
            }
        }, Request::create('/'), $type, new Response());
    }
}
