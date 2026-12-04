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

namespace Phem\Dom;

use TalesFromADev\TailwindMerge\TailwindMergeInterface;

/**
 * The default ClassMerger, for Tailwind CSS v4 (`tales-from-a-dev/tailwind-merge-php`): a later
 * class removes the earlier classes of the same group, so `px-2` and then `px-4` gives `px-4`. It
 * also removes the duplicates of the other classes, and keeps the place of the first one.
 */
final class TailwindClassMerger implements ClassMerger
{
    public function __construct(private readonly TailwindMergeInterface $tailwind)
    {
    }

    public function merge(array $classes): string
    {
        // TailwindMerge keeps the classes that are not Tailwind classes, also the duplicates.
        $merged = explode(' ', $this->tailwind->merge($classes));

        return implode(' ', array_unique($merged));
    }
}
