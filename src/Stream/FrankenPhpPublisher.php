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

use Psr\Log\LoggerInterface;

/**
 * Publishes to the Mercure hub of FrankenPHP with mercure_publish(): no HTTP request and no
 * publisher token. It needs a request of FrankenPHP, with the `mercure` directive in the same
 * site of the Caddyfile.
 */
final class FrankenPhpPublisher implements StreamPublisher
{
    public function __construct(
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * An error does not fail the request: the logger gets it.
     */
    public function publish(array $groups): void
    {
        // mercure_publish() does not wait for a server: one update after the other.
        foreach (array_merge(...$groups) as $update) {
            $this->publishUpdate($update);
        }
    }

    private function publishUpdate(StreamUpdate $update): void
    {
        if (!\function_exists('mercure_publish')) {
            $this->logger?->error('Phem publishes the streams with the Mercure hub of FrankenPHP, but mercure_publish() does not exist: run the application with FrankenPHP, with the `mercure` directive in its Caddyfile. With another server (PHP-FPM), in a worker or in a command, set the phem.mercure.publisher_key and phem.mercure.publish_url options: Phem then publishes with the HTTP API of the hub. The streams to {topics} are lost.', ['topics' => implode(', ', $update->topics)]);

            return;
        }

        try {
            mercure_publish($update->topics, $update->data, $update->private);
        } catch (\Throwable $e) {
            $this->logger?->error('Phem could not publish the streams to {topics}: {message}', ['topics' => implode(', ', $update->topics), 'message' => $e->getMessage(), 'exception' => $e]);
        }
    }
}
