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
 * Marks a property of a class component, or a parameter of a function component, as the stable
 * id of the component instance (`function Hint(string $text, #[Id] string $id): Node`). The id
 * comes from the position of the instance in the tree (or its `key`), so it is the same in each
 * render and in each event, and two instances get different ids. Use it to link elements with
 * `id`, `for` and `aria-*` attributes.
 *
 * With #[Prop] on a `?string` property, a value from the parent wins: the property gets the stable
 * id only when the parent gives no value.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_PARAMETER)]
final class Id
{
}
