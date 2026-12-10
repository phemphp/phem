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

use Symfony\Component\Routing\Exception\ExceptionInterface;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;

/**
 * Checks the `check_path` of each `form_login` and `json_login` of the firewalls against the page
 * routes. The event route of a page is a `POST` to the path of the page, so a `check_path` that
 * is the path of a page, its route name or its class (the alias of its route) takes the events of
 * the page: the firewall compares a route name with the path that it generates. A `form_login`
 * with `form_only: true` gets only the form posts, and an event is JSON.
 *
 * The logins come from LoginCheckPathPass.
 */
final class LoginCheckPaths
{
    /**
     * @param list<array{firewall: string, login: string, check_path: string, form_only: bool}> $logins
     */
    public function __construct(
        private readonly array $logins = [],
    ) {
    }

    /**
     * @throws \InvalidArgumentException when the `check_path` of a login takes the events of a page
     */
    public function check(RouteCollection $routes): void
    {
        foreach ($this->logins as $login) {
            if ('form_login' === $login['login'] && $login['form_only']) {
                continue;
            }

            $checkPath = $login['check_path'];
            $isPath = str_starts_with($checkPath, '/');
            $page = $isPath ? self::pageOfPath($routes, $checkPath) : $routes->get($checkPath)?->getDefault('_phem_page');
            if (!\is_string($page)) {
                continue;
            }

            $fix = 'form_login' === $login['login'] ? ', or set "form_only: true"' : '';

            throw new \InvalidArgumentException(\sprintf('The "check_path" "%s" of the %s of the firewall "%s" is the %s of the page "%s". The firewall takes the events of the page, because each event is a JSON POST to its path. Give "check_path" a route of its own, such as "login_check"%s.', $checkPath, $login['login'], $login['firewall'], $isPath ? 'path' : 'route', $page, $fix));
        }
    }

    /**
     * The page that a `POST` to a path gets, or null: the first route that matches it, as the
     * router finds it. A route of its own before a page route with a value (`/{slug}`) wins.
     */
    private static function pageOfPath(RouteCollection $routes, string $path): ?string
    {
        try {
            $match = new UrlMatcher($routes, new RequestContext(method: 'POST'))->match($path);
        } catch (ExceptionInterface|\LogicException) {
            return null;
        }

        $page = $match['_phem_page'] ?? null;

        return \is_string($page) ? $page : null;
    }
}
