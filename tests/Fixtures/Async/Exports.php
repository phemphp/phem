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

namespace Phem\Tests\Fixtures\Async;

use Phem\Attribute\Async;
use Phem\Reply;

/**
 * The parent class of a component: its handler calls a private method, which only this class has.
 */
abstract class Exports
{
    #[Async]
    public function export(Reply $reply): void
    {
        $reply->then($this->exported(...), 'sales.csv');
    }

    private function exported(string $file, Reply $reply): void
    {
        $reply->announce('Exported '.$file);
    }
}
