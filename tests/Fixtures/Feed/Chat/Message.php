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

namespace Phem\Tests\Fixtures\Feed\Chat;

/** An item of a feed with the short name of another class (see FeedTest). A proxy extends it. */
class Message
{
    public function __construct(public int $id = 0)
    {
    }
}
