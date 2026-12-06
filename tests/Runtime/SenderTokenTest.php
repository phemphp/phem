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

namespace Phem\Tests\Runtime;

use Phem\Stream\SenderToken;
use PHPUnit\Framework\TestCase;

/** The token of the refreshes and the toasts of an event (see Phem\Stream\SenderToken). */
final class SenderTokenTest extends TestCase
{
    public function testARefreshAndAToastOfOneEventHaveTheSameToken(): void
    {
        $sender = new SenderToken();
        $sender->startEvent();

        $token = $sender->forToast();
        self::assertNotNull($token);
        self::assertFalse($sender->refreshes(), 'a toast is not a refresh');

        self::assertSame($token, $sender->forRefresh());
        self::assertTrue($sender->refreshes());

        $sender->endEvent();
        self::assertSame($token, $sender->issued());
    }

    public function testThereIsNoTokenOutsideAnEvent(): void
    {
        $sender = new SenderToken();

        self::assertNull($sender->forToast());
        self::assertNull($sender->forRefresh());
        self::assertFalse($sender->refreshes());
        self::assertNull($sender->issued());
    }

    public function testResetForgetsTheToken(): void
    {
        $sender = new SenderToken();
        $sender->startEvent();
        $sender->forRefresh();
        $sender->reset();

        self::assertNull($sender->issued());
        self::assertFalse($sender->refreshes());
    }
}
