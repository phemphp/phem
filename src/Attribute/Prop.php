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
 * Marks a property of a class component as a prop: the parent gives its value in the markup
 * (`<Counter label="Likes" />`). The property must be public, not static, not promoted, and not
 * #[State]. A rest prop (`#[Prop(rest: true)] public array $attrs = [];`) collects the props that
 * no other prop takes.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class Prop
{
    public function __construct(
        public readonly bool $rest = false,
    ) {
    }
}
