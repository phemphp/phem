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

namespace Phem\Cache;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Purges the Souin cache of FrankenPHP (the `cache` directive of Caddy) with its API: a `PURGE`
 * request with the tags in the `Surrogate-Key` header.
 */
final class SouinCachePurger implements CachePurger, CacheTagsFormat
{
    /**
     * @param string $url     the URL of the Souin API on the Caddy admin endpoint (`http://localhost:2019/souin-api/souin`)
     * @param int    $size    the maximum number of tags in one request, so the header stays small
     * @param float  $timeout the seconds to wait for the API: the purge runs before the response
     */
    public function __construct(
        private readonly HttpClientInterface $client,
        private readonly string $url = 'http://localhost:2019/souin-api/souin',
        private readonly ?LoggerInterface $logger = null,
        private readonly int $size = 100,
        private readonly float $timeout = 2.0,
    ) {
    }

    public static function tagsHeader(): string
    {
        return 'Surrogate-Key';
    }

    /**
     * Souin splits the tags at the commas.
     */
    public static function tagsSeparators(): array
    {
        return [', ', ','];
    }

    /**
     * An error does not fail the work that changed the data: the logger gets it.
     */
    public function purge(array $tags): void
    {
        foreach (array_chunk($tags, max(1, $this->size)) as $chunk) {
            try {
                $this->client->request('PURGE', $this->url, [
                    'headers' => [self::tagsHeader() => implode(', ', $chunk)],
                    'timeout' => $this->timeout,
                    'max_duration' => $this->timeout,
                ])->getContent();
            } catch (\Throwable $e) {
                $this->logger?->error('Phem could not purge the cache tags {tags} with the Souin API at {url}: {message}', ['tags' => implode(', ', $chunk), 'url' => $this->url, 'message' => $e->getMessage(), 'exception' => $e]);
            }
        }
    }
}
