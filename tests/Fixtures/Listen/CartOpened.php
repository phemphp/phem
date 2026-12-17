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

namespace Phem\Tests\Fixtures\Listen;

/**
 * An event that only an #[On] of its interface hears, dispatched with a name of its own.
 */
final class CartOpened implements CartEvent
{
}
