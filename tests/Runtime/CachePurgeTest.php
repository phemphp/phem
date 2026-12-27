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
use Phem\Cache\SouinCachePurger;
use Phem\Tests\Fixtures\RecordingLogger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class CachePurgeTest extends TestCase
{
    public function testAFlushPurgesTheTagsOnceWithOneCall(): void
    {
        $purger = new MemoryCachePurger();
        $purge = new CachePurge($purger);

        $purge->add(['phem:a', 'phem:b']);
        $purge->add(['phem:b', 'phem:c']);
        $purge->flush();
        $purge->flush();

        self::assertSame([['phem:a', 'phem:b', 'phem:c']], $purger->purges());
    }

    public function testNoTagsNoPurge(): void
    {
        $purger = new MemoryCachePurger();

        new CachePurge($purger)->flush();

        self::assertSame([], $purger->purges());
    }

    public function testAResetForgetsTheTags(): void
    {
        $purger = new MemoryCachePurger();
        $purge = new CachePurge($purger);

        $purge->add(['phem:a']);
        $purge->reset();
        $purge->flush();

        self::assertSame([], $purger->purges());
    }

    public function testTheMemoryPurgerKeepsTheTagsOfAllThePurges(): void
    {
        $purger = new MemoryCachePurger();

        $purger->purge(['phem:a', 'phem:b']);
        $purger->purge(['phem:b']);

        self::assertSame(['phem:a', 'phem:b'], $purger->tags());

        $purger->reset();
        self::assertSame([], $purger->tags());
    }

    public function testSouinGetsAPurgeWithTheSurrogateKeysOnTheCaddyAdminEndpoint(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['normalized_headers']['surrogate-key'] ?? []];

            return new MockResponse('', ['http_code' => 204]);
        });

        new SouinCachePurger($client)->purge(['phem:a', 'phem:b']);

        self::assertSame([['PURGE', 'http://localhost:2019/souin-api/souin', ['Surrogate-Key: phem:a, phem:b']]], $requests);
    }

    public function testSouinGetsTheTagsInChunks(): void
    {
        $keys = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$keys): MockResponse {
            $keys[] = $options['normalized_headers']['surrogate-key'][0];

            return new MockResponse('', ['http_code' => 204]);
        });

        new SouinCachePurger($client, size: 2)->purge(['phem:a', 'phem:b', 'phem:c']);

        self::assertSame(['Surrogate-Key: phem:a, phem:b', 'Surrogate-Key: phem:c'], $keys);
    }

    public function testTheRequestsOfThePurgeGoAtTheSameTime(): void
    {
        /** @var \ArrayObject<int, string> $steps */
        $steps = new \ArrayObject();
        $client = new MockHttpClient(static function () use ($steps): MockResponse {
            $steps[] = 'request';

            return new MockResponse((static function () use ($steps): \Generator {
                $steps[] = 'answer';

                yield 'OK';
            })());
        });

        new SouinCachePurger($client, size: 1)->purge(['phem:a', 'phem:b']);

        self::assertSame(['request', 'request', 'answer', 'answer'], $steps->getArrayCopy());
    }

    public function testAnErrorOfSouinIsLoggedAndDoesNotThrow(): void
    {
        $logger = new RecordingLogger();
        $client = new MockHttpClient([new MockResponse('down', ['http_code' => 500]), new MockResponse('', ['http_code' => 204])]);

        new SouinCachePurger($client, 'http://localhost:2019/souin-api/souin', $logger, 1)->purge(['phem:a', 'phem:b']);

        self::assertCount(1, $logger->logs);
        self::assertStringStartsWith('error: Phem could not purge the cache tags phem:a with the Souin API at http://localhost:2019/souin-api/souin: ', $logger->logs[0]);
        self::assertSame(2, $client->getRequestsCount(), 'the next chunk goes on');
    }
}
