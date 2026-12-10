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

use Phem\Http\FlashedEvents;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Marks the browser that has toasts in the flash bag with the cookie of FlashedEvents, after any
 * request of the application: a Symfony controller, an authenticator or a listener that calls
 * `addFlash()`, and the `mount()` of a page that redirects. The next Phem page then reads the
 * flash bag, and the pages with no toasts waiting do not use the session. It runs before the
 * session listener of Symfony (-1000), which saves the session.
 */
final class FlashMarkListener
{
    public function __construct(
        private readonly FlashedEvents $flash,
    ) {
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $this->flash->mark($event->getRequest(), $event->getResponse());
    }
}
