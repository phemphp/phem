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

namespace Phem\Routing;

use Phem\Dom\UrlScheme;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Exception\ExceptionInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;

/**
 * Whether the URL of a redirect leaves the Phem pages for another URL of the application: a
 * Symfony controller, often with a Twig page. Its toasts go in the flash bag, because the next
 * page has no Phem root to show them (see Phem\Controller\EventController).
 *
 * @internal
 */
final class PageMatcher
{
    public function __construct(
        private readonly RouterInterface $router,
    ) {
    }

    /**
     * True for a URL of the host of the request that matches no page route (a route of a
     * controller, or no route). False for a page, for the URL of another site, and for a
     * relative URL with no leading slash (`?tab=2`, `items/7`): the browser resolves it against
     * the URL of the current page, so it stays with the pages.
     */
    public function leavesPages(string $url, Request $request): bool
    {
        if (!str_starts_with($url, '/') && null === UrlScheme::of($url)) {
            return false;
        }

        // The GET request of the visit, with the base path of the application.
        $server = array_intersect_key($request->server->all(), array_flip(['SCRIPT_NAME', 'SCRIPT_FILENAME', 'PHP_SELF', 'HTTP_HOST', 'SERVER_NAME', 'SERVER_PORT', 'HTTPS']));

        try {
            $visit = Request::create($url, 'GET', server: $server);
        } catch (BadRequestException) {
            return false;
        }

        if ($visit->getHttpHost() !== $request->getHttpHost()) {
            return false;
        }

        // The router matches with its context: the context of the visit, not of the event (POST).
        $context = $this->router->getContext();
        $this->router->setContext(new RequestContext()->fromRequest($visit));

        try {
            $route = $this->router->match($visit->getPathInfo());
        } catch (ExceptionInterface) {
            return true;
        } finally {
            $this->router->setContext($context);
        }

        return !isset($route['_phem_page']);
    }
}
