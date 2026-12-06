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
 * The response of a preload of a `phem:prefetch="mount"` link does not start or end the session of
 * the browser. The browser loads the page of the link when the link is in the page, and shows it
 * only as a preview: a click gets the page again.
 *
 * - A new session cookie (a page with a CSRF token starts a session) would make the state of the
 *   current page invalid with `phem.state_bind_session`, so its next event would load the page
 *   again.
 * - A cookie that clears the session (the page left it empty, for example when its layout shows
 *   the last flash message) would end the session of the browser in the background.
 *
 * The other cookies stay: the server already keeps the change that they are for. A remember-me
 * login rotates its token, and a session that changes its id destroys the old one, so the browser
 * must get the new cookies.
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
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->headers->has(self::HEADER) || !$request->hasSession()) {
            return;
        }

        $name = $request->getSession()->getName();
        // The browser has no session: a session cookie of the response starts one.
        $newSession = !$request->cookies->has($name);
        $headers = $event->getResponse()->headers;

        foreach ($headers->getCookies() as $cookie) {
            if ($name === $cookie->getName() && ($newSession || $cookie->isCleared())) {
                $headers->removeCookie($name, $cookie->getPath(), $cookie->getDomain());
            }
        }
    }
}
