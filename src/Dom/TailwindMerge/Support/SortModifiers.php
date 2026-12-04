<?php

/*
 * This file is a copy of tales-from-a-dev/tailwind-merge-php v0.5.1
 * (https://github.com/tales-from-a-dev/tailwind-merge-php). Phem changed the namespace.
 *
 * (c) Sandro Gehri <sandrogehri@gmail.com>
 * (c) Tales from a Dev <romain@talesfroma.dev>
 *
 * For the full copyright and license information, please view the LICENSE file in
 * src/Dom/TailwindMerge (MIT).
 */

declare(strict_types=1);

namespace Phem\Dom\TailwindMerge\Support;

/**
 * @internal
 */
final class SortModifiers
{
    /**
     * @var array<string, int>
     */
    private array $modifierWeights = [];

    /**
     * @param list<string> $sensitiveModifiers
     */
    public function __construct(array $sensitiveModifiers)
    {
        foreach ($sensitiveModifiers as $index => $modifier) {
            $this->modifierWeights[$modifier] = 1000000 + $index;
        }
    }

    /**
     * @param array<array-key, string> $modifiers
     *
     * @return array<array-key, string>
     */
    public function sort(array $modifiers): array
    {
        $sortedModifiers = [];
        $unsortedModifiers = [];

        foreach ($modifiers as $modifier) {
            $isPositionSensitive = '[' === $modifier[0] || isset($this->modifierWeights[$modifier]);

            if ($isPositionSensitive) {
                sort($unsortedModifiers);
                array_push($sortedModifiers, ...$unsortedModifiers);

                $sortedModifiers[] = $modifier;
                $unsortedModifiers = [];
            } else {
                $unsortedModifiers[] = $modifier;
            }
        }

        sort($unsortedModifiers);

        return [...$sortedModifiers, ...$unsortedModifiers];
    }
}
