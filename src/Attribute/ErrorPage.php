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

/**
 * Marks a function as the page of an HTTP error (`#[ErrorPage([401, 403], path: '/admin')]`): the
 * document that the browser gets when a request fails. With no status, the page is for all the
 * statuses. Its parameters get the arguments of a function page and, by name, `int $status` and
 * `$exception`.
 */
#[\Attribute(\Attribute::IS_REPEATABLE | \Attribute::TARGET_FUNCTION)]
final class ErrorPage
{
    /**
     * @param int|list<int>|null $status the HTTP statuses (400 to 599), or null for all of them
     * @param string             $path   the path of the section of the application: `/` for all
     */
    public function __construct(
        public readonly int|array|null $status = null,
        public readonly string $path = '/',
    ) {
    }
}
