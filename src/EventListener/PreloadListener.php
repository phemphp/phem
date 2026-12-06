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

use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * The response of a preload of a `phem:prefetch="mount"` link sets no cookie. The browser loads
 * the page of the link when the link is in the page, and shows it only as a preview: a click gets
 * the page again. A cookie of the preload would change the browser in the background: a new
 * session cookie (a page with a CSRF token starts a session) makes the state of the current page
 * invalid with `phem.state_bind_session`, so its next event loads the page again.
 *
 * It runs after the session listener (-1000), which sets the session cookie on the response.
 */
final class PreloadListener
{
    /**
     * The header of a preload (see phem_prefetch.js).
     */
    public const HEADER = 'X-Phem-Preload';

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || !$event->getRequest()->headers->has(self::HEADER)) {
            return;
        }

        $event->getResponse()->headers->remove('Set-Cookie');
    }
}
