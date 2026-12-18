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

namespace Phem\Listener;

/**
 * An #[On] of a component: the event that it listens to, and its method, or null for an #[On] on
 * the component itself (it only renders again).
 *
 * @internal
 */
final class Listener
{
    public function __construct(
        public readonly string $event,
        public readonly ?string $method = null,
    ) {
    }

    public function hears(HeardEvent $heard): bool
    {
        return $heard->matches($this->event);
    }
}
