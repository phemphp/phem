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

namespace Phem\Stream;

use Phem\Http\ParallelRequests;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Publishes to a Mercure hub with its HTTP API: a POST with a publisher token, for a process
 * with no FrankenPHP request (see SapiPublisher).
 */
final class HubPublisher implements StreamPublisher
{
    private const DETAIL = 'https://mercure.rocks/authorization-detail';

    /**
     * @param string $url     the URL of the hub for the server (`http://localhost:8080/.well-known/mercure`)
     * @param string $key     the publisher key of the hub
     * @param string $issuer  the issuer of the hub configuration
     * @param float  $timeout the seconds to wait for the hub, for all the updates: the publish runs before the response
     */
    public function __construct(
        private readonly HttpClientInterface $client,
        private readonly string $url,
        private readonly string $key,
        private readonly string $issuer = 'phem',
        private readonly ?LoggerInterface $logger = null,
        private readonly float $timeout = 2.0,
    ) {
    }

    /**
     * The updates of a group go at the same time: a hub that does not answer does not keep the
     * request of the user (and a worker) longer than the timeout, also with many topics.
     */
    public function publish(array $groups): void
    {
        $requests = new ParallelRequests($this->client);
        $end = microtime(true) + $this->timeout;

        foreach ($groups as $updates) {
            foreach ($requests->send(array_map($this->request(...), $updates), $end - microtime(true)) as $i => $e) {
                $this->logger?->error('Phem could not publish the streams to {topics} with the hub at {url}: {message}', ['topics' => implode(', ', $updates[$i]->topics), 'url' => $this->url, 'message' => $e->getMessage(), 'exception' => $e]);
            }
        }
    }

    /**
     * @return array{0: string, 1: string, 2: array<string, mixed>}
     */
    private function request(StreamUpdate $update): array
    {
        $body = implode('&', [
            ...array_map(static fn (string $topic): string => 'topic='.rawurlencode($topic), $update->topics),
            'data='.rawurlencode($update->data),
            ...($update->private ? ['private=on'] : []),
        ]);

        return ['POST', $this->url, [
            'headers' => ['Authorization' => 'Bearer '.$this->token(), 'Content-Type' => 'application/x-www-form-urlencoded'],
            'body' => $body,
        ]];
    }

    private function token(): string
    {
        $header = self::encode(['alg' => 'HS256', 'typ' => 'at+jwt']);
        $claims = self::encode([
            'iss' => $this->issuer,
            'aud' => $this->url,
            'sub' => 'phem',
            'client_id' => 'phem',
            'iat' => time(),
            'exp' => time() + 60,
            'jti' => bin2hex(random_bytes(16)),
            'authorization_details' => [[
                'type' => self::DETAIL,
                'actions' => ['publish'],
                'topics' => [['match' => '*']],
            ]],
        ]);
        $signature = rtrim(strtr(base64_encode(hash_hmac('sha256', $header.'.'.$claims, $this->key, true)), '+/', '-_'), '=');

        return $header.'.'.$claims.'.'.$signature;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function encode(array $data): string
    {
        return rtrim(strtr(base64_encode(json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE)), '+/', '-_'), '=');
    }
}
