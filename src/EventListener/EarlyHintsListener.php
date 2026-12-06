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

use Phem\Http\EarlyHints;
use Phem\Http\PreloadLinks;
use Phem\Http\SessionUse;
use Phem\Http\StatelessAuthentication;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Sends the hints that the renders of a page route share in a `103 Early Hints`, before the page
 * renders, so the browser loads the fonts and opens the connections while PHP renders the page.
 * The response of the page gets the hints of its own render in a `Link` header (see EarlyHints
 * and PreloadLinks).
 *
 * The 103 goes after the controller attributes of the page, such as #[IsGranted], and only over
 * HTTP/2 and HTTP/3: the browsers ignore it over HTTP/1.1, and some HTTP/1.1 clients read it as
 * the final response. Only a SAPI with `headers_send()` (FrankenPHP) sends it.
 *
 * The 103 goes to all the visitors of the route, so the renders for one visitor do not change
 * the hints: a render that read the session, that a stateless firewall authenticated, or that
 * has a query string (a visitor can put any value in it). With no trusted hosts
 * (`framework.trusted_hosts`), no render changes them: a visitor can send any `Host` header, and
 * an absolute URL of the page, such as `absolute_url()`, would send the next visitors to it.
 */
final class EarlyHintsListener
{
    private const PAGE_CONTROLLER = 'phem.controller.page';

    /**
     * The route values that start with `_` and still make another URL.
     */
    private const URL_VALUES = ['_locale', '_format'];

    /**
     * @var \Closure(string): void
     */
    private readonly \Closure $send;

    /**
     * @param (\Closure(string): void)|null $send sends a `Link` header in a 103, null for the SAPI
     */
    public function __construct(
        private readonly EarlyHints $hints,
        private readonly StatelessAuthentication $stateless = new StatelessAuthentication(),
        ?\Closure $send = null,
    ) {
        $this->send = $send ?? self::sendInformational(...);
    }

    public function onKernelControllerArguments(ControllerArgumentsEvent $event): void
    {
        $request = $event->getRequest();
        $route = $event->isMainRequest() ? self::route($request) : null;
        if (null === $route || 1 !== preg_match('#^HTTP/[2-9]#', (string) $request->server->get('SERVER_PROTOCOL'))) {
            return;
        }

        $header = $this->hints->find($route);
        if (null !== $header) {
            ($this->send)($header);
        }
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $route = $event->isMainRequest() ? self::route($request) : null;
        if (null === $route || 200 !== $event->getResponse()->getStatusCode()) {
            return;
        }

        $hints = PreloadLinks::fromRequest($request);
        $header = PreloadLinks::header($hints);
        if (null !== $header) {
            $event->getResponse()->headers->set('Link', $header, false);
        }

        // The hints of a render for one visitor stay out of the 103 of the other visitors.
        if ([] === Request::getTrustedHosts() || '' !== (string) $request->getQueryString() || SessionUse::used($request) || $this->stateless->authenticated($request)) {
            return;
        }

        $this->hints->add($route, self::url($request), $hints);
    }

    /**
     * The route of the request of a page, or null for another request.
     */
    private static function route(Request $request): ?string
    {
        $route = $request->attributes->get('_route');
        if (!\is_string($route) || self::PAGE_CONTROLLER !== $request->attributes->get('_controller') || !\in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return null;
        }

        return $route;
    }

    /**
     * A key of the route values of the request, or null when the route has none (its defaults
     * that start with `_`, such as the page, are the same for all the requests).
     */
    private static function url(Request $request): ?string
    {
        $values = $request->attributes->get('_route_params');
        $values = array_filter(\is_array($values) ? $values : [], static fn (int|string $name): bool => !str_starts_with((string) $name, '_') || \in_array($name, self::URL_VALUES, true), \ARRAY_FILTER_USE_KEY);
        if ([] === $values) {
            return null;
        }

        ksort($values);

        return hash('xxh128', serialize($values));
    }

    private static function sendInformational(string $header): void
    {
        if (!\function_exists('headers_send') || headers_sent()) {
            return;
        }

        header('Link: '.$header, false);
        headers_send(103);

        // The response of the page sends the `Link` header of its own render.
        header_remove('Link');
    }
}
