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

namespace Phem\State;

/**
 * A value that fits its type (see ValueConverter). It can be null.
 *
 * @internal
 */
final class ConvertedValue
{
    public function __construct(public readonly mixed $value)
    {
    }
}
