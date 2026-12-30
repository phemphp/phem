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

use App\Ui\ChildErrors\LaterChildErrorPage;
use Phem\Test\InteractsWithPhem;
use Phem\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * An HTTP exception from the mount() of a child component (app/src/Ui/ChildErrors) in the tests of
 * an app: visit() has its status, as the HTTP kernel, and mount() throws it, as for the mount()
 * of the component.
 */
final class ChildHttpExceptionTest extends KernelTestCase
{
    use InteractsWithPhem;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    /** @return iterable<string, array{int}> */
    public static function statuses(): iterable
    {
        yield 'not found' => [404];
        yield 'access denied' => [403];
    }

    /** @return iterable<string, array{int, class-string<\Throwable>}> */
    public static function exceptions(): iterable
    {
        yield 'not found' => [404, NotFoundHttpException::class];
        yield 'access denied' => [403, AccessDeniedHttpException::class];
    }

    #[DataProvider('statuses')]
    public function testVisitHasTheStatusOfTheChild(int $status): void
    {
        $this->visit('/child-errors/'.$status)->assertStatus($status);
    }

    /**
     * @param class-string<\Throwable> $exception
     */
    #[DataProvider('exceptions')]
    public function testMountThrowsTheExceptionOfTheChild(int $status, string $exception): void
    {
        $this->expectException($exception);
        $this->expectExceptionMessage('No item.');

        $this->mount('App\Ui\ChildErrors\ChildErrorPage', ['status' => $status]);
    }

    /**
     * @param class-string<\Throwable> $exception
     */
    #[DataProvider('exceptions')]
    public function testAnEventThrowsTheExceptionOfTheChild(int $status, string $exception): void
    {
        $page = $this->mount(LaterChildErrorPage::class, ['status' => $status]);

        $this->expectException($exception);
        $this->expectExceptionMessage('No item.');

        $page->click('button');
    }
}
