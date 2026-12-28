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

use Symfony\Component\HttpClient\Exception\TimeoutException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Sends requests to a server, some at the same time. A server that does not answer takes the time of
 * one timeout, and not of one for each request: it gets no more requests. A server that answers gets
 * all of them, also when it is slow.
 *
 * @internal
 */
final class ParallelRequests
{
    /**
     * The HTTP client opens this number of connections to a server: more requests would only wait
     * for a connection, and their time would pass.
     */
    private const BATCH = 6;

    /**
     * The server did not answer all the requests of a batch in time.
     */
    private bool $late = false;

    /**
     * @var \Closure(): float the time in seconds
     */
    private readonly \Closure $now;

    /**
     * @param float                    $timeout the seconds to wait for the answers of the requests that go at the same time
     * @param (\Closure(): float)|null $now     the time in seconds, for the tests
     */
    public function __construct(
        private readonly HttpClientInterface $client,
        private readonly float $timeout,
        ?\Closure $now = null,
    ) {
        $this->now = $now ?? static fn (): float => microtime(true);
    }

    /**
     * @template TKey of array-key
     *
     * @param array<TKey, array{0: string, 1: string, 2: array<string, mixed>}> $requests the method, the URL and the options of each request
     *
     * @return array<TKey, \Throwable> the errors of the requests that failed
     */
    public function send(array $requests): array
    {
        $errors = [];
        foreach (array_chunk($requests, self::BATCH, true) as $batch) {
            $errors += $this->late ? array_map(static fn (): \Throwable => self::late(), $batch) : $this->batch($batch);
        }

        return $errors;
    }

    /**
     * @template TKey of array-key
     *
     * @param array<TKey, array{0: string, 1: string, 2: array<string, mixed>}> $requests
     *
     * @return array<TKey, \Throwable>
     */
    private function batch(array $requests): array
    {
        $end = ($this->now)() + $this->timeout;
        $responses = [];
        $errors = [];
        foreach ($requests as $key => [$method, $url, $options]) {
            try {
                $responses[$key] = $this->client->request($method, $url, ['timeout' => $this->timeout, 'max_duration' => $this->timeout] + $options);
            } catch (\Throwable $e) {
                $errors[$key] = $e;
            }
        }

        foreach ($responses as $key => $response) {
            // The client with no curl extension sends a request only here.
            if (($this->now)() >= $end && 0 === $response->getInfo('http_code')) {
                $response->cancel();
                $errors[$key] = self::late();

                continue;
            }

            try {
                $response->getContent();
            } catch (\Throwable $e) {
                $errors[$key] = $e;
            }
        }

        $this->late = ($this->now)() >= $end;

        return $errors;
    }

    private static function late(): TimeoutException
    {
        return new TimeoutException('The server did not answer in time.');
    }
}
