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

namespace Phem\Rendering;

use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Twig\Error\Error as TwigError;

/**
 * Finds the HTTP exception that Twig wrapped: Twig wraps an exception of a child component in a
 * Twig\Error\RuntimeError of the template of its parent.
 *
 * @internal
 */
final class WrappedHttpException
{
    /**
     * The HTTP exception under the Twig errors of the exception, or null. An exception of the
     * application that wraps an HTTP exception is not a Twig error: it stays as it is, as in a
     * controller.
     */
    public static function in(TwigError $e): ?HttpExceptionInterface
    {
        $cause = $e->getPrevious();
        while ($cause instanceof TwigError) {
            $cause = $cause->getPrevious();
        }

        return $cause instanceof HttpExceptionInterface ? $cause : null;
    }
}
