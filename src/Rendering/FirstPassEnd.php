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

/**
 * Ends the first pass of an event when it has what the event needs (see HandlerSearch).
 *
 * @internal
 */
final class FirstPassEnd extends \RuntimeException
{
    /**
     * Whether the exception is the end of the pass, or wraps it (Twig wraps the exception of a
     * component in its template).
     */
    public static function in(\Throwable $e): bool
    {
        for ($cause = $e; null !== $cause; $cause = $cause->getPrevious()) {
            if ($cause instanceof self) {
                return true;
            }
        }

        return false;
    }
}
