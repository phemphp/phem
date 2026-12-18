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

namespace Phem\Test\Internal;

/**
 * A driver that gives an event to the #[On] of the components, as if a handler dispatched it
 * (see Phem\Test\ComponentTester::hear()).
 *
 * @internal
 */
interface HearingDriver
{
    /**
     * The next event of dispatch() hears this event after its handlers.
     */
    public function hear(object $event): void;
}
