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

namespace Phem\Attribute;

use Symfony\Component\Routing\Attribute\DeprecatedAlias;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Marks a component as a page: a Symfony route to the component
 * (`#[Page('/scientists/{id}', name: 'scientist')]`). A page with no state can be a function: its
 * parameters get the route values by name, the Request, and the services. It has the options of
 * `#[Route]`, and `offline`.
 */
#[\Attribute(\Attribute::IS_REPEATABLE | \Attribute::TARGET_CLASS | \Attribute::TARGET_FUNCTION)]
final class Page extends Route
{
    /**
     * The route default of `offline`: a route file or a `#[Route]` controller sets it in its
     * defaults.
     */
    public const OFFLINE = '_phem_offline';

    /**
     * @param string|array<string,string>|null                  $path
     * @param array<string|\Stringable>                         $requirements
     * @param array<string, mixed>                              $options
     * @param array<string, mixed>                              $defaults
     * @param string|string[]                                   $methods
     * @param string|string[]                                   $schemes
     * @param string|null                                       $firewall     the firewall that matches the route (the `firewall` argument of `#[Route]` in Symfony 8.2)
     * @param string|string[]|null                              $env
     * @param string|DeprecatedAlias|(string|DeprecatedAlias)[] $alias
     * @param bool|null                                         $offline      whether the service worker of the PWA keeps a copy of the page (`cache.pages`): true keeps it, also when the request used the session; false never keeps it; null keeps it only when the request did not use the session
     */
    public function __construct(
        string|array|null $path = null,
        ?string $name = null,
        array $requirements = [],
        array $options = [],
        array $defaults = [],
        ?string $host = null,
        array|string $methods = [],
        array|string $schemes = [],
        ?string $condition = null,
        ?int $priority = null,
        ?string $locale = null,
        ?string $format = null,
        ?bool $utf8 = null,
        ?bool $stateless = null,
        ?string $firewall = null,
        string|array|null $env = null,
        string|DeprecatedAlias|array $alias = [],
        ?bool $offline = null,
    ) {
        parent::__construct(
            path: $path,
            name: $name,
            requirements: $requirements,
            options: $options,
            defaults: $defaults,
            host: $host,
            methods: $methods,
            schemes: $schemes,
            condition: $condition,
            priority: $priority,
            locale: $locale,
            format: $format,
            utf8: $utf8,
            stateless: $stateless,
            env: $env,
            alias: $alias,
        );

        // Symfony 7.4 and 8.1 have no `firewall` argument: set its default as Symfony 8.2 does.
        if (null !== $firewall) {
            $this->defaults['_firewall'] = $firewall;
        }

        if (null === $offline) {
            return;
        }

        // A page with no path gets its routes from the route files, which do not read this attribute.
        if (null === $path || [] === $path) {
            throw new \InvalidArgumentException('A page with no path cannot set "offline": set the "_phem_offline" default in its route file.');
        }

        $this->defaults[self::OFFLINE] = $offline;
    }
}
