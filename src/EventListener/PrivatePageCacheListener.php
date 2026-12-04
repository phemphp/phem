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
use Phem\Http\SessionUse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;

/**
 * Adds `no-store` to the `Cache-Control` of a page that used the session (a logged-in user).
 *
 * Symfony makes the response `private, max-age=0, must-revalidate`, but a browser ignores this
 * on Back and shows its copy of the page from its HTTP cache, also after a logout. Only
 * `no-store` stops it. The listener adds the directive, so the order with the session listener
 * of Symfony does not matter (`phem.private_pages_no_store`).
 *
 * A page with `#[Page(offline: true)]` keeps its copies: the service worker of the PWA keeps no
 * `no-store` page. A response with the `Symfony-Session-NoAutoCacheControl` header keeps its own
 * `Cache-Control`, as with the session listener of Symfony.
 */
final class PrivatePageCacheListener
{
    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $page = $request->attributes->get('_phem_page');
        if (!\is_string($page) || '' === $page || true === $request->attributes->get(Page::OFFLINE) || !SessionUse::used($request)) {
            return;
        }

        $response = $event->getResponse();
        if ($response->headers->has(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER)) {
            return;
        }

        $response->headers->addCacheControlDirective('no-store');
    }
}
