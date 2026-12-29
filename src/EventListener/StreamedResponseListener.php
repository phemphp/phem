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

use Phem\Http\LateRequestScope;
use Phem\Http\SessionRelease;
use Symfony\Component\HttpFoundation\Session\SessionUtils;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * A streamed response: a page that streams its `<Suspense>` boundaries (see
 * Phem\Http\PageStream), or an event with a #[Streamed] handler (see Phem\Http\EventStream). After
 * the session listener of Symfony: no cache keeps it, and the session starts again before the
 * headers, but not for an #[Async] handler, which opens it only when it uses it (see
 * SessionRelease).
 */
final class StreamedResponseListener
{
    public function __construct(
        private readonly SessionRelease $release = new SessionRelease(),
    ) {
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || true !== $request->attributes->get(LateRequestScope::ATTRIBUTE)) {
            return;
        }

        $event->getResponse()->headers->set('Cache-Control', 'no-store, private');
        $this->release->onHeaders($request, $event->getResponse());

        if (!$request->hasSession(true) || SessionRelease::isReleased($request)) {
            return;
        }

        $session = $request->getSession();
        $session->start();
        // The session listener set the cookie on the response: PHP does not send it again.
        SessionUtils::popSessionCookie($session->getName(), $session->getId());
    }
}
