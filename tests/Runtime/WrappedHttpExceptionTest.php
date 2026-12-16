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

use Phem\Rendering\WrappedHttpException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Error\RuntimeError;

/**
 * The HTTP exception that Twig wrapped (see ChildHttpExceptionTest for the render of a page).
 */
final class WrappedHttpExceptionTest extends TestCase
{
    public function testTheHttpExceptionOfATwigError(): void
    {
        $missing = new NotFoundHttpException('No item.');

        self::assertSame($missing, WrappedHttpException::in(self::twig($missing)));
    }

    public function testTheHttpExceptionUnderNestedTwigErrors(): void
    {
        $denied = new AccessDeniedHttpException('No access.');

        self::assertSame($denied, WrappedHttpException::in(self::twig(self::twig($denied))), 'a template in a template');
    }

    public function testAnotherExceptionIsNotAnHttpException(): void
    {
        self::assertNull(WrappedHttpException::in(self::twig(new \RuntimeException('Broken.'))));
    }

    public function testAnHttpExceptionUnderAnExceptionOfTheApplicationStaysWrapped(): void
    {
        $domain = new \DomainException('No stock.', 0, new NotFoundHttpException('No item.'));

        self::assertNull(WrappedHttpException::in(self::twig($domain)), 'as in a controller: a 500');
    }

    public function testATwigErrorWithNoCause(): void
    {
        self::assertNull(WrappedHttpException::in(new RuntimeError('Unknown variable.')));
    }

    private static function twig(\Throwable $previous): RuntimeError
    {
        return new RuntimeError('An exception has been thrown during the rendering of a template.', -1, null, $previous);
    }
}
