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
 * Sends requests at the same time, then waits for all the answers: a server that does not answer
 * takes the time of one timeout, and not of one for each request.
 *
 * @internal
 */
final class ParallelRequests
{
    public function __construct(
        private readonly HttpClientInterface $client,
    ) {
    }

    /**
     * @template TKey of array-key
     *
     * @param array<TKey, array{0: string, 1: string, 2: array<string, mixed>}> $requests the method, the URL and the options of each request
     * @param float                                                             $timeout  the seconds to wait for all the answers
     *
     * @return array<TKey, \Throwable> the errors of the requests that failed
     */
    public function send(array $requests, float $timeout): array
    {
        if ($timeout <= 0) {
            return array_map(static fn (): \Throwable => self::late(), $requests);
        }

        $end = microtime(true) + $timeout;
        $responses = [];
        $errors = [];
        foreach ($requests as $key => [$method, $url, $options]) {
            try {
                $responses[$key] = $this->client->request($method, $url, ['timeout' => $timeout, 'max_duration' => $timeout] + $options);
            } catch (\Throwable $e) {
                $errors[$key] = $e;
            }
        }

        foreach ($responses as $key => $response) {
            // The client with no curl extension sends a request only here.
            if (microtime(true) >= $end && 0 === $response->getInfo('http_code')) {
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

        return $errors;
    }

    private static function late(): TimeoutException
    {
        return new TimeoutException('No time is left for the request.');
    }
}
