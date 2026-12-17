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

use Phem\Attribute\Component;
use Phem\Attribute\On;
use Phem\Attribute\State;
use Phem\Attribute\Streamed;

// Components with an #[On] that is not correct (see ListenerMetadataTest).

#[Component]
final class PrivateListener
{
    // @phpstan-ignore method.unused
    #[On(CartChanged::class)]
    private function reload(): void
    {
    }
}

#[Component]
final class StaticListener
{
    #[On(CartChanged::class)]
    public static function reload(): void
    {
    }
}

#[Component]
final class StreamedListener
{
    #[On(CartChanged::class), Streamed]
    public function reload(): void
    {
    }
}

#[Component]
final class EmptyListener
{
    #[On(' ')]
    public function reload(): void
    {
    }
}

#[Component, On(CartChanged::class)]
final class StatefulClassListener
{
    #[State] public int $count = 0;
    public function mount(): void
    {
    }
}

#[Component, On(CartChanged::class)]
final class MountedClassListener
{
    public int $count = 0;

    public function mount(): void
    {
    }

    #[On(CartRelayed::class), On('cart.cleared')]
    public function relayed(): void
    {
    }

    #[On(CartChanged::class)]
    public function changed(): void
    {
    }
}

#[Component, On(CartChanged::class)] // @phpstan-ignore attribute.target
function FunctionListener(): string
{
    return '';
}
