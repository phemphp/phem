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

/**
 * The classes of Twig 4 that phem uses, for PHPStan with Twig 3 (see Phem\Twig\LoopSnapshot). No
 * code loads this file.
 */

namespace Twig\Runtime;

final class LoopContext
{
}

final class LoopIterator
{
    public function hasNext(): bool
    {
        return false;
    }
}
