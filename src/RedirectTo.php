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

namespace Phem;

/**
 * A redirect to a page: the page component (a class name, or the first-class callable of a
 * function page) and its route values. An event handler, the `mount()` of a page, or a function
 * page returns it: `return new RedirectTo(ScientistPage(...), ['id' => $scientist->id]);`.
 */
final class RedirectTo
{
    /**
     * @param string|\Closure                    $page    the page: `CounterPage::class`, or
     *                                                    `ScientistPage(...)` for a function page
     * @param array<string, mixed>               $values  the route values, and the query string
     *                                                    (`_fragment` sets the fragment)
     * @param array<string, string|list<string>> $headers the headers of the response
     */
    public function __construct(
        public readonly string|\Closure $page,
        public readonly array $values = [],
        public readonly array $headers = [],
    ) {
    }
}
