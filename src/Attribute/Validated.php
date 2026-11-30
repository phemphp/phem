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
 * Validates the component before an event handler (a submit), with the live validation of its
 * Validation property (see Phem\Validation). When there are errors, the handler does not run, and
 * the component renders with its errors. It marks a handler method, or a closure of `render()`:
 * `#[Validated] fn () => $this->save()`.
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::TARGET_FUNCTION)]
final class Validated
{
    /**
     * @param list<string> $groups the validation groups of Symfony
     */
    public function __construct(
        public readonly array $groups = [],
    ) {
    }
}
