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
 * The `<Root>` tag: the root element of a page, around the content that the events update. The
 * document of the application is a component that renders it once:
 * `<body><Root>{{ children }}</Root></body>`. `tag` is its tag name (`div` by default), and the
 * other props are its attributes.
 */
final class Root
{
    private function __construct()
    {
    }
}
