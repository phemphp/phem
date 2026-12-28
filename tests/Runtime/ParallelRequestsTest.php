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

use Phem\Http\ParallelRequests;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ParallelRequestsTest extends TestCase
{
    /**
     * The time of the server, in seconds.
     */
    private float $time = 0.0;
    /**
     * The requests and the answers, in their order.
     *
     * @var list<string>
     */
    private array $steps = [];

    /**
     * The client opens 6 connections: the time of the next requests starts when these have an answer.
     */
    public function testAServerThatAnswersGetsAllTheRequests(): void
    {
        $requests = $this->requests(0.3);

        self::assertSame([], $requests->send(self::gets(14)));
        self::assertSame([], $requests->send(self::gets(1)));

        $batch = static fn (int $size): array => [...array_fill(0, $size, 'request of 2 s'), ...array_fill(0, $size, 'answer')];
        self::assertSame([...$batch(6), ...$batch(6), ...$batch(2), ...$batch(1)], $this->steps);
    }

    public function testAServerThatDoesNotAnswerGetsNoMoreRequests(): void
    {
        $requests = $this->requests(2.0);

        $errors = $requests->send(self::gets(14));
        self::assertSame('The server did not answer in time.', $errors[13]->getMessage());
        self::assertCount(6, array_filter($this->steps, static fn (string $step): bool => str_starts_with($step, 'request')));

        self::assertCount(1, $requests->send(self::gets(1)));
        self::assertSame(2.0, $this->time);
    }

    /**
     * @param float $seconds the time of each answer: they come one after the other
     */
    private function requests(float $seconds): ParallelRequests
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($seconds): MockResponse {
            $this->steps[] = \sprintf('request of %d s', round($options['max_duration']));

            return new MockResponse((function () use ($seconds): \Generator {
                $this->time += $seconds;
                $this->steps[] = 'answer';

                yield 'ok';
            })());
        });

        return new ParallelRequests($client, 2.0, fn (): float => $this->time);
    }

    /**
     * @return list<array{0: string, 1: string, 2: array<string, mixed>}>
     */
    private static function gets(int $count): array
    {
        return array_fill(0, $count, ['GET', 'http://server/', []]);
    }
}
