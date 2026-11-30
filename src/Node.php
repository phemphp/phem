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
 * Markup: the return type of a component (`function MyButton(): Node`). A markup literal is an
 * Element (not rendered yet), and Html is markup that rendered. Use `?Node` for a component
 * that can render nothing.
 */
interface Node
{
}
