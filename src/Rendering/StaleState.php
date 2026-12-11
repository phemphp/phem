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
 * The state that the browser sent does not fit the class of its component any more (an enum
 * case or the type of a #[State] property changed in a deploy): the browser loads the page
 * again.
 *
 * @internal
 */
final class StaleState extends \RuntimeException
{
    public function __construct(string $component, \Throwable $previous)
    {
        parent::__construct(\sprintf('The state of <%s> that the browser sent does not fit the class: %s', $component, $previous->getMessage()), 0, $previous);
    }

    /**
     * The StaleState of the exception, or of an exception that it wraps (Twig wraps the exception
     * of a component in its template), or null.
     */
    public static function in(\Throwable $e): ?self
    {
        for ($cause = $e; null !== $cause; $cause = $cause->getPrevious()) {
            if ($cause instanceof self) {
                return $cause;
            }
        }

        return null;
    }
}
