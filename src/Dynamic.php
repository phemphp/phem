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
 * The `<Dynamic>` tag: an element whose tag name is a value, so a component can render as
 * another element (`<Dynamic tag={{ tag }} {{ ...rest }}>{{ children }}</Dynamic>`). `tag` is
 * required. It cannot be `script`, `style`, or an element whose attributes load a document or a
 * resource, such as `iframe` (see Phem\Dom\DynamicTag).
 */
final class Dynamic
{
    private function __construct()
    {
    }
}
