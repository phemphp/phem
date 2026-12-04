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
use Phem\Http\FlashedEvents;
use Phem\Http\SessionUse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Marks the responses that the service worker of the PWA must not keep (`cache.pages`): a page
 * that used the session (a logged-in user), unless it has `#[Page(offline: true)]`, a page
 * with `#[Page(offline: false)]`, and a page that shows the browser events of a redirect (see
 * FlashedEvents), also with `#[Page(offline: true)]`.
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
        $flashed = true === $request->attributes->get(FlashedEvents::ATTRIBUTE);

        if (!$flashed && (true === $offline || (false !== $offline && !SessionUse::used($request)))) {
            return;
        }

        $event->getResponse()->headers->set(self::HEADER, 'no');
    }
}
