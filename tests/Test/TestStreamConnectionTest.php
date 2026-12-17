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

namespace Phem\Tests\Test;

use Phem\Http\StreamConnection;
use Phem\Test\Internal\TestStreamConnection;
use PHPUnit\Framework\TestCase;

final class TestStreamConnectionTest extends TestCase
{
    public function testATestInItsOwnProcessHasNoConnection(): void
    {
        $server = self::server();
        $connection = new TestStreamConnection($server, inProcess: true);
        $server->open = false;
        $connection->flush();

        self::assertSame(0, $server->flushes, 'the output stays in the buffer of the test');
        self::assertTrue($connection->isOpen());
    }

    public function testAWebServerOfTheTestEnvironmentUsesItsConnection(): void
    {
        $server = self::server();
        $connection = new TestStreamConnection($server, inProcess: false);
        $connection->flush();

        self::assertSame(1, $server->flushes);
        self::assertTrue($connection->isOpen());

        $server->open = false;

        self::assertFalse($connection->isOpen(), 'the browser left');
    }

    public function testClosesAfterTheFramesOfCloseAfter(): void
    {
        $connection = new TestStreamConnection(self::server(), inProcess: true);
        $connection->closeAfter(2);
        $connection->flush();

        self::assertTrue($connection->isOpen());
        self::assertTrue($connection->isOpen(), 'a check is not a frame');

        $connection->flush();

        self::assertFalse($connection->isOpen());
        self::assertTrue($connection->isClosed());

        $connection->closeAfter(null);

        self::assertTrue($connection->isOpen());
    }

    private static function server(): ServerConnection
    {
        return new ServerConnection();
    }
}

/**
 * The connection of a web server, which the test closes.
 */
final class ServerConnection implements StreamConnection
{
    public bool $open = true;
    public int $flushes = 0;

    public function flush(): void
    {
        ++$this->flushes;
    }

    public function isOpen(): bool
    {
        return $this->open;
    }
}
