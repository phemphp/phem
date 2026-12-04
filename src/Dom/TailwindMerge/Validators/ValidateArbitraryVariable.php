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

namespace Phem\Dom\TailwindMerge\Validators;

/**
 * @internal
 */
trait ValidateArbitraryVariable
{
    /**
     * @param string|array<array-key, string> $labels
     */
    protected static function getIsArbitraryVariable(string $value, string|array $labels, bool $shouldMatchNoLabel = false): bool
    {
        if ('(' !== ($value[0] ?? '')) {
            return false;
        }

        if (1 !== preg_match(self::ARBITRARY_VARIABLE_REGEX, $value, $matches, \PREG_UNMATCHED_AS_NULL)) {
            return false;
        }

        // See ValidatesArbitraryValue.
        if (null !== $matches[1]) {
            return \in_array($matches[1], \is_string($labels) ? [$labels] : $labels);
        }

        return $shouldMatchNoLabel;
    }
}
