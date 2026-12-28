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

namespace Phem\Async;

use Phem\Attribute\Async;

/**
 * Gives an #[Async] handler its timeout when the `max_execution_time` of PHP is lower. A web server
 * can count the time that the handler waits too (FrankenPHP does).
 */
final class TimeLimit
{
    /**
     * @template T
     *
     * @param \Closure(): T $handler
     *
     * @return T
     */
    public function during(Async $async, \Closure $handler): mixed
    {
        $limit = (int) \ini_get('max_execution_time');
        if (0 === $limit || (0 !== $async->timeout && $async->timeout <= $limit)) {
            return $handler();
        }

        set_time_limit($async->timeout);

        try {
            return $handler();
        } finally {
            set_time_limit($limit);
        }
    }
}
