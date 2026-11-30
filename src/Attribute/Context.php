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
 * Marks a property of a class component, or a parameter of a function component, as a context
 * (`function Tab(string $name, #[Context] Tabs $tabs): Node`). Its value comes from the nearest
 * component above it that provides its type (see Provide). A context with no default value and a
 * type that does not accept null is required.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_PARAMETER)]
final class Context
{
}
