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
 * Marks a class or a function as a component. A class must have a `render()` method; its #[Prop]
 * properties are the props. The parameters of a function are its props.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_FUNCTION)]
final class Component
{
    /**
     * @param string|null $replaces   the class name of the component that this component replaces
     * @param bool        $persistent keep the state and the element of the component between the
     *                                visits of pages that render it (a layout inside `<Root>`)
     */
    public function __construct(
        public readonly ?string $replaces = null,
        public readonly bool $persistent = false,
    ) {
    }
}
