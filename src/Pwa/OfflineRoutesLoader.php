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

namespace Phem\Pwa;

use Phem\Attribute\Page;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Config\Loader\LoaderResolverInterface;
use Symfony\Component\Routing\RouteCollection;

/**
 * Decorates the `routing.loader` service when `phem.pwa.cache.pages` is enabled: it checks the
 * `_phem_offline` default of each route when the routes load. A string of a route file in XML or
 * of a parameter ("true", "0") becomes a boolean. Another value stops the load with the name of
 * the route, not with an error at the first request.
 */
final class OfflineRoutesLoader implements LoaderInterface
{
    public function __construct(
        private readonly LoaderInterface $routes,
    ) {
    }

    public function load(mixed $resource, ?string $type = null): mixed
    {
        $routes = $this->routes->load($resource, $type);

        if (!$routes instanceof RouteCollection) {
            return $routes;
        }

        foreach ($routes->all() as $name => $route) {
            if (!$route->hasDefault(Page::OFFLINE) || \is_bool($value = $route->getDefault(Page::OFFLINE))) {
                continue;
            }

            $offline = \is_scalar($value) ? filter_var($value, \FILTER_VALIDATE_BOOL, \FILTER_NULL_ON_FAILURE) : null;

            if (null === $offline) {
                throw new \InvalidArgumentException(\sprintf('The "%s" default of the route "%s" must be a boolean (%s given).', Page::OFFLINE, $name, get_debug_type($value)));
            }

            $route->setDefault(Page::OFFLINE, $offline);
        }

        return $routes;
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return $this->routes->supports($resource, $type);
    }

    public function getResolver(): LoaderResolverInterface
    {
        return $this->routes->getResolver();
    }

    public function setResolver(LoaderResolverInterface $resolver): void
    {
        $this->routes->setResolver($resolver);
    }
}
