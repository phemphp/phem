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

namespace Phem\Test\Internal;

use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Keeps the first exception of a request, so that a test throws it with its trace (see
 * PageDriver). A listener of the container, before all the other listeners of
 * `kernel.exception`: a listener added at run time changes the compiled event dispatcher of
 * Symfony 8.2.
 *
 * @internal
 */
final class ServerErrors implements ResetInterface
{
    private ?\Throwable $first = null;

    public function __invoke(ExceptionEvent $event): void
    {
        $this->first ??= $event->getThrowable();
    }

    public function first(): ?\Throwable
    {
        return $this->first;
    }

    public function reset(): void
    {
        $this->first = null;
    }
}
