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

use Phem\Attribute\Page;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Marks the responses that the service worker of the PWA must not keep (`cache.pages`): a page
 * that used the session (a logged-in user), unless it has `#[Page(offline: true)]`, and a page
 * with `#[Page(offline: false)]`.
 */
final class PwaPageCacheListener
{
    public const HEADER = 'X-Phem-Pwa-Cache';

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $offline = $request->attributes->get(Page::OFFLINE);

        if (true === $offline || (false !== $offline && !self::usedSession($request))) {
            return;
        }

        $event->getResponse()->headers->set(self::HEADER, 'no');
    }

    // The rule of the session listener of Symfony (AbstractSessionListener).
    private static function usedSession(Request $request): bool
    {
        if (!$request->hasSession()) {
            return false;
        }

        $session = $request->getSession();

        return $session instanceof Session ? 0 !== $session->getUsageIndex() : $session->isStarted();
    }
}
