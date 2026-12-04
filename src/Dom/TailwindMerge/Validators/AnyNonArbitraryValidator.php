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
final class AnyNonArbitraryValidator implements ValidatorInterface
{
    public static function validate(string $value): bool
    {
        $firstCharacter = $value[0] ?? '';

        if ('[' === $firstCharacter) {
            return 1 !== preg_match(self::ARBITRARY_VALUE_REGEX, $value);
        }

        if ('(' === $firstCharacter) {
            return 1 !== preg_match(self::ARBITRARY_VARIABLE_REGEX, $value);
        }

        return true;
    }
}
