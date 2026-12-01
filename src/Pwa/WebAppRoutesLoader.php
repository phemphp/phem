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

use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Config\Loader\LoaderResolverInterface;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Decorates the `routing.loader` service (the loader of the router) when `phem.pwa` is enabled:
 * it adds the routes of the web app manifest and of the service worker, so the application
 * imports no routes file. The two routes have the highest priority: a catch-all page of the
 * application (`/{slug}`) does not hide them.
 */
final class WebAppRoutesLoader implements LoaderInterface
{
    public const MANIFEST_ROUTE = 'phem_pwa_manifest';
    public const SERVICE_WORKER_ROUTE = 'phem_pwa_service_worker';

    private const PRIORITY = \PHP_INT_MAX;

    public function __construct(
        private readonly LoaderInterface $routes,
        private readonly string $manifestPath,
        private readonly string $serviceWorkerPath,
    ) {
    }

    public function load(mixed $resource, ?string $type = null): mixed
    {
        $routes = $this->routes->load($resource, $type);

        if (!$routes instanceof RouteCollection) {
            return $routes;
        }

        $routes->add(self::MANIFEST_ROUTE, self::route($this->manifestPath, 'phem.controller.pwa_manifest'), self::PRIORITY);
        $routes->add(self::SERVICE_WORKER_ROUTE, self::route($this->serviceWorkerPath, 'phem.controller.pwa_service_worker'), self::PRIORITY);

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

    private static function route(string $path, string $controller): Route
    {
        return new Route($path, ['_controller' => $controller], methods: ['GET', 'HEAD']);
    }
}
