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

namespace Phem\EventListener;

use Phem\Cache\CachePurge;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Purges the cache tags of the flushes (see Phem\Cache\CachePurge) at the end of a request, a
 * command or a message of a Messenger worker.
 */
final class CachePurgeFlushListener
{
    public function __construct(
        private readonly CachePurge $purge,
    ) {
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->purge->flush();
        }
    }

    /**
     * The end of a request (`kernel.terminate`), of a command (`console.terminate`), or of a
     * message of a Messenger worker.
     */
    public function onProcessEnd(): void
    {
        $this->purge->flush();
    }
}
