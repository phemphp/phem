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

use Phem\Async\TimeLimit;
use Phem\Attribute\Async;
use PHPUnit\Framework\TestCase;

/** The time limit of PHP while an #[Async] handler runs (see Phem\Async\TimeLimit). */
final class TimeLimitTest extends TestCase
{
    private string $limit;

    protected function setUp(): void
    {
        $this->limit = (string) \ini_get('max_execution_time');
    }

    protected function tearDown(): void
    {
        set_time_limit((int) $this->limit);
    }

    public function testAHandlerGetsItsTimeoutWhenTheLimitOfPhpIsLower(): void
    {
        set_time_limit(30);

        self::assertSame('120', self::limitDuring(new Async()));
        self::assertSame('0', self::limitDuring(new Async(timeout: 0)), 'no limit');
        self::assertSame('30', \ini_get('max_execution_time'), 'the rest of the request has the limit of PHP again');
    }

    public function testALimitThatIsHighEnoughStays(): void
    {
        set_time_limit(300);
        self::assertSame('300', self::limitDuring(new Async()));

        set_time_limit(0);
        self::assertSame('0', self::limitDuring(new Async()));
    }

    public function testAnErrorOfTheHandlerRestoresTheLimit(): void
    {
        set_time_limit(30);

        $error = null;
        try {
            new TimeLimit()->during(new Async(), static fn () => throw new \RuntimeException('Failed'));
        } catch (\RuntimeException $error) {
        }

        self::assertSame('Failed', $error->getMessage());

        self::assertSame('30', \ini_get('max_execution_time'));
    }

    public function testATimeoutIsNotNegative(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The timeout of #[Async] is a number of seconds, or 0 for no limit: -1 given.');

        new Async(timeout: -1);
    }

    private static function limitDuring(Async $async): string
    {
        return new TimeLimit()->during($async, static fn (): string => (string) \ini_get('max_execution_time'));
    }
}
