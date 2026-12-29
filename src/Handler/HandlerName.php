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

namespace Phem\Handler;

/**
 * The name of an event handler, for a person who reads it (the profiler, a warning).
 */
final class HandlerName
{
    /**
     * `Counter::add()`, or `Counter closure` for a closure in render().
     */
    public static function of(\ReflectionFunction $function): string
    {
        $class = $function->getClosureScopeClass()?->getShortName();
        $closure = str_starts_with($function->getName(), '{closure');
        $name = $closure ? 'closure' : $function->getName().'()';

        return null !== $class ? $class.($closure ? ' ' : '::').$name : $name;
    }
}
